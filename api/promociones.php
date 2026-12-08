<?php
/** API de Promociones */

declare(strict_types=1);

require_once __DIR__ . '/../config/auth_guard.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    requireAuth();
    $pdo = obtenerConexion();

    if ($method === 'GET') {
        if (!empty($_GET['id_miembro'])) {
            $idMiembro = (int) $_GET['id_miembro'];
            $stmtM = $pdo->prepare('SELECT id_miembro, nombre, telefono, nivel FROM miembros WHERE id_miembro = ?');
            $stmtM->execute([$idMiembro]);
            $miembro = $stmtM->fetch();
            if (!$miembro) {
                responderJson(false, null, 'Miembro no encontrado.', 404);
            }

            $stmtAct = $pdo->prepare(
                'SELECT mp.id, mp.id_promocion, p.nombre, p.descuento_pct, mp.observaciones, mp.fecha_asignacion
                 FROM miembro_promociones mp
                 INNER JOIN promociones p ON mp.id_promocion = p.id_promocion
                 WHERE mp.id_miembro = ? AND mp.activa = 1
                 ORDER BY mp.id DESC LIMIT 1'
            );
            $stmtAct->execute([$idMiembro]);
            $activa = $stmtAct->fetch() ?: null;

            responderJson(true, [
                'miembro'          => $miembro,
                'promocion_activa' => $activa,
            ], 'Promoción del miembro consultada.', 200);
        }

        $stmtCat = $pdo->query(
            'SELECT id_promocion, nombre, descuento_pct, descripcion, activa
             FROM promociones
             WHERE activa = 1
             ORDER BY id_promocion ASC'
        );
        $catalogo = $stmtCat->fetchAll();

        $stmtAsignados = $pdo->query(
            'SELECT
                mp.id,
                mp.id_miembro,
                m.nombre AS miembro_nombre,
                m.telefono,
                mp.id_promocion,
                p.nombre AS promocion_nombre,
                p.descuento_pct,
                mp.observaciones,
                mp.fecha_asignacion
             FROM miembro_promociones mp
             INNER JOIN miembros m ON mp.id_miembro = m.id_miembro
             INNER JOIN promociones p ON mp.id_promocion = p.id_promocion
             WHERE mp.activa = 1
             ORDER BY mp.fecha_asignacion DESC, mp.id DESC'
        );
        $asignados = $stmtAsignados->fetchAll();

        foreach ($asignados as &$row) {
            $row['monto_mensual'] = calcularMontoConDescuento((float) $row['descuento_pct']);
        }
        unset($row);

        responderJson(true, [
            'catalogo'               => $catalogo,
            'miembros_con_promocion' => $asignados,
            'mensualidad_base'       => MENSUALIDAD_BASE,
        ], 'Catálogo de promociones obtenido.', 200);
    }

    if ($method === 'POST') {
        $body = leerJsonBody();
        $idMiembro = (int) ($body['id_miembro'] ?? 0);
        $aplica = !empty($body['aplica_promocion']);
        $idPromocion = ($aplica && !empty($body['id_promocion'])) ? (int) $body['id_promocion'] : null;
        $observaciones = trim((string) ($body['observaciones'] ?? ''));

        if ($idMiembro <= 0) {
            responderJson(false, null, 'Selecciona un miembro válido.', 400);
        }

        $stmtM = $pdo->prepare('SELECT id_miembro, nombre FROM miembros WHERE id_miembro = ?');
        $stmtM->execute([$idMiembro]);
        $miembro = $stmtM->fetch();
        if (!$miembro) {
            responderJson(false, null, 'El miembro indicado no existe.', 404);
        }

        $promo = null;
        if ($aplica) {
            if ($idPromocion === null) {
                responderJson(false, null, 'Selecciona el tipo de promoción a aplicar.', 400);
            }
            $stmtP = $pdo->prepare('SELECT id_promocion, nombre, descuento_pct FROM promociones WHERE id_promocion = ? AND activa = 1');
            $stmtP->execute([$idPromocion]);
            $promo = $stmtP->fetch();
            if (!$promo) {
                responderJson(false, null, 'La promoción seleccionada no existe o no está activa.', 400);
            }
        }

        $pdo->beginTransaction();

        // Desactivar promociones anteriores activas del miembro
        $stmtDes = $pdo->prepare('UPDATE miembro_promociones SET activa = 0 WHERE id_miembro = ? AND activa = 1');
        $stmtDes->execute([$idMiembro]);

        $montoCalculado = MENSUALIDAD_BASE;
        if ($aplica && $promo) {
            $stmtIns = $pdo->prepare(
                'INSERT INTO miembro_promociones (id_miembro, id_promocion, observaciones, fecha_asignacion, activa)
                 VALUES (?, ?, ?, CURDATE(), 1)'
            );
            $stmtIns->execute([
                $idMiembro,
                $idPromocion,
                $observaciones !== '' ? $observaciones : null,
            ]);
            $montoCalculado = calcularMontoConDescuento((float) $promo['descuento_pct']);
        }

        $pdo->commit();

        responderJson(true, [
            'id_miembro'       => $idMiembro,
            'aplica_promocion' => $aplica,
            'promocion'        => $promo,
            'monto_mensual'    => $montoCalculado,
        ], $aplica ? 'Promoción aplicada al miembro correctamente.' : 'Promoción retirada del miembro.', 200);
    }

    responderJson(false, null, 'Método HTTP no soportado.', 405);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    responderJson(false, null, 'Error interno al procesar promociones.', 500);
}
