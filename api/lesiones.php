<?php


declare(strict_types=1);

require_once __DIR__ . '/../config/auth_guard.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    requireAuth();
    $pdo = obtenerConexion();

    if ($method === 'GET') {
        $incluirResueltas = !empty($_GET['todas']);
        $sql = '
            SELECT
                l.id_lesion,
                l.id_miembro,
                m.nombre AS miembro_nombre,
                m.telefono,
                m.nivel,
                l.tipo_lesion,
                l.observaciones,
                l.fecha_registro,
                l.activa
            FROM lesiones l
            INNER JOIN miembros m ON l.id_miembro = m.id_miembro
        ';
        if (!$incluirResueltas) {
            $sql .= ' WHERE l.activa = 1';
        }
        $sql .= ' ORDER BY l.activa DESC, l.fecha_registro DESC, l.id_lesion DESC';

        $stmt = $pdo->query($sql);
        $lesiones = $stmt->fetchAll();

        responderJson(true, ['lesiones' => $lesiones, 'total' => count($lesiones)], 'Listado de lesiones obtenido.', 200);
    }

    if ($method === 'POST') {
        $body = leerJsonBody();
        $idMiembro = (int) ($body['id_miembro'] ?? 0);
        $tipoLesion = trim((string) ($body['tipo_lesion'] ?? ''));
        $observaciones = trim((string) ($body['observaciones'] ?? ''));
        $fechaRegistro = trim((string) ($body['fecha_registro'] ?? date('Y-m-d')));

        if ($idMiembro <= 0) {
            responderJson(false, null, 'Selecciona un miembro válido.', 400);
        }
        if ($tipoLesion === '' || mb_strlen($tipoLesion) > 120) {
            responderJson(false, null, 'El tipo o zona de lesión es obligatorio (máx. 120 caracteres).', 400);
        }
        if (!validarFechaIso($fechaRegistro)) {
            responderJson(false, null, 'La fecha de registro no es válida.', 400);
        }

        $stmtM = $pdo->prepare('SELECT id_miembro FROM miembros WHERE id_miembro = ?');
        $stmtM->execute([$idMiembro]);
        if (!$stmtM->fetch()) {
            responderJson(false, null, 'El miembro indicado no existe.', 404);
        }

        $stmtIns = $pdo->prepare(
            'INSERT INTO lesiones (id_miembro, tipo_lesion, observaciones, fecha_registro, activa)
             VALUES (?, ?, ?, ?, 1)'
        );
        $stmtIns->execute([
            $idMiembro,
            $tipoLesion,
            $observaciones !== '' ? $observaciones : null,
            $fechaRegistro,
        ]);
        $idLesion = (int) $pdo->lastInsertId();

        $stmtGet = $pdo->prepare(
            'SELECT l.id_lesion, l.id_miembro, m.nombre AS miembro_nombre, m.telefono, m.nivel,
                    l.tipo_lesion, l.observaciones, l.fecha_registro, l.activa
             FROM lesiones l
             INNER JOIN miembros m ON l.id_miembro = m.id_miembro
             WHERE l.id_lesion = ?'
        );
        $stmtGet->execute([$idLesion]);
        $lesion = $stmtGet->fetch();

        responderJson(true, ['lesion' => $lesion], 'Lesión registrada correctamente.', 201);
    }

    if ($method === 'PUT') {
        $body = leerJsonBody();
        $idLesion = (int) ($body['id_lesion'] ?? 0);

        if ($idLesion <= 0) {
            responderJson(false, null, 'Se requiere un id_lesion válido.', 400);
        }

        $stmtExiste = $pdo->prepare('SELECT id_lesion, tipo_lesion, observaciones, activa FROM lesiones WHERE id_lesion = ?');
        $stmtExiste->execute([$idLesion]);
        $actual = $stmtExiste->fetch();
        if (!$actual) {
            responderJson(false, null, 'Registro de lesión no encontrado.', 404);
        }

        $tipoLesion = array_key_exists('tipo_lesion', $body)
            ? trim((string) $body['tipo_lesion'])
            : $actual['tipo_lesion'];
        $observaciones = array_key_exists('observaciones', $body)
            ? trim((string) $body['observaciones'])
            : (string) ($actual['observaciones'] ?? '');
        $activa = array_key_exists('activa', $body)
            ? ((int) (bool) $body['activa'])
            : (int) $actual['activa'];

        if ($tipoLesion === '' || mb_strlen($tipoLesion) > 120) {
            responderJson(false, null, 'El tipo de lesión no puede quedar vacío.', 400);
        }

        $stmtUpd = $pdo->prepare(
            'UPDATE lesiones SET tipo_lesion = ?, observaciones = ?, activa = ? WHERE id_lesion = ?'
        );
        $stmtUpd->execute([
            $tipoLesion,
            $observaciones !== '' ? $observaciones : null,
            $activa,
            $idLesion,
        ]);

        $msg = $activa === 0
            ? 'Lesión marcada como resuelta.'
            : 'Lesión actualizada correctamente.';

        responderJson(true, ['id_lesion' => $idLesion, 'activa' => $activa], $msg, 200);
    }

    responderJson(false, null, 'Método HTTP no soportado.', 405);
} catch (Throwable $e) {
    responderJson(false, null, 'Error interno al procesar lesiones.', 500);
}
