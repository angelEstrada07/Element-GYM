<?php
/* API de Control de Pagos
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/auth_guard.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    $usuario = requireAuth();
    $pdo = obtenerConexion();

    if ($method === 'GET') {
        $idMiembro = isset($_GET['id_miembro']) ? (int) $_GET['id_miembro'] : 0;
        $q = trim((string) ($_GET['q'] ?? ''));

        if ($idMiembro <= 0 && $q !== '') {
            if (ctype_digit($q)) {
                $stmtB = $pdo->prepare(
                    "SELECT m.id_miembro, m.nombre, m.telefono, m.nivel,
                            CASE
                                WHEN (SELECT MAX(p.fecha_vencimiento) FROM pagos p WHERE p.id_miembro = m.id_miembro) >= CURDATE() THEN 'ACTIVO'
                                ELSE 'VENCIDO'
                            END AS estado
                     FROM miembros m
                     WHERE m.id_miembro = ? OR m.telefono LIKE ? OR m.nombre LIKE ?
                     ORDER BY (m.id_miembro = ?) DESC, m.nombre ASC
                     LIMIT 15"
                );
                $stmtB->execute([(int) $q, '%' . $q . '%', '%' . $q . '%', (int) $q]);
            } else {
                $stmtB = $pdo->prepare(
                    "SELECT m.id_miembro, m.nombre, m.telefono, m.nivel,
                            CASE
                                WHEN (SELECT MAX(p.fecha_vencimiento) FROM pagos p WHERE p.id_miembro = m.id_miembro) >= CURDATE() THEN 'ACTIVO'
                                ELSE 'VENCIDO'
                            END AS estado
                     FROM miembros m
                     WHERE m.nombre LIKE ? OR m.telefono LIKE ?
                     ORDER BY m.nombre ASC
                     LIMIT 15"
                );
                $stmtB->execute(['%' . $q . '%', '%' . $q . '%']);
            }
            $coincidencias = $stmtB->fetchAll();

            if (count($coincidencias) === 1 || (ctype_digit($q) && !empty($coincidencias) && (int) $coincidencias[0]['id_miembro'] === (int) $q)) {
                $detalle = obtenerEstadoPagosMiembro($pdo, (int) $coincidencias[0]['id_miembro']);
                responderJson(true, array_merge($detalle, ['coincidencias' => $coincidencias]), 'Miembro encontrado.', 200);
            }

            responderJson(true, ['coincidencias' => $coincidencias, 'miembro' => null], 'Resultados de búsqueda.', 200);
        }

        if ($idMiembro <= 0) {
            responderJson(false, null, 'Indica un id_miembro o un criterio de búsqueda.', 400);
        }

        $detalle = obtenerEstadoPagosMiembro($pdo, $idMiembro);
        if (!$detalle) {
            responderJson(false, null, 'Miembro no encontrado.', 404);
        }

        responderJson(true, $detalle, 'Información de pagos obtenida.', 200);
    }

    if ($method === 'POST') {
        $body = leerJsonBody();
        $idMiembro = (int) ($body['id_miembro'] ?? 0);
        $fechaPago = trim((string) ($body['fecha_pago'] ?? date('Y-m-d')));
        $metodoPago = trim((string) ($body['metodo_pago'] ?? 'Efectivo'));
        $idPromocion = !empty($body['id_promocion']) ? (int) $body['id_promocion'] : null;

        if ($idMiembro <= 0) {
            responderJson(false, null, 'Selecciona un miembro válido.', 400);
        }
        if (!validarFechaIso($fechaPago)) {
            responderJson(false, null, 'La fecha de pago no es válida.', 400);
        }
        if (!in_array($metodoPago, ['Efectivo', 'Transferencia', 'Tarjeta'], true)) {
            responderJson(false, null, 'El método de pago no es válido.', 400);
        }

        $stmtMiembro = $pdo->prepare('SELECT id_miembro FROM miembros WHERE id_miembro = ?');
        $stmtMiembro->execute([$idMiembro]);
        if (!$stmtMiembro->fetch()) {
            responderJson(false, null, 'El miembro indicado no existe.', 404);
        }

        $descuentoPct = 0.0;
        if ($idPromocion === null && empty($body['sin_promocion'])) {
            $stmtMP = $pdo->prepare(
                'SELECT mp.id_promocion, p.descuento_pct
                 FROM miembro_promociones mp
                 INNER JOIN promociones p ON mp.id_promocion = p.id_promocion
                 WHERE mp.id_miembro = ? AND mp.activa = 1 AND p.activa = 1
                 ORDER BY mp.id DESC LIMIT 1'
            );
            $stmtMP->execute([$idMiembro]);
            $promoActiva = $stmtMP->fetch();
            if ($promoActiva) {
                $idPromocion = (int) $promoActiva['id_promocion'];
                $descuentoPct = (float) $promoActiva['descuento_pct'];
            }
        } elseif ($idPromocion !== null) {
            $stmtPromo = $pdo->prepare('SELECT id_promocion, descuento_pct FROM promociones WHERE id_promocion = ? AND activa = 1');
            $stmtPromo->execute([$idPromocion]);
            $promoRow = $stmtPromo->fetch();
            if (!$promoRow) {
                responderJson(false, null, 'La promoción seleccionada no existe o no está activa.', 400);
            }
            $descuentoPct = (float) $promoRow['descuento_pct'];
        }

        if (isset($body['monto']) && $body['monto'] !== '' && $body['monto'] !== null) {
            if (!is_numeric($body['monto']) || (float) $body['monto'] < 0) {
                responderJson(false, null, 'El monto debe ser un valor numérico válido mayor o igual a 0.', 400);
            }
            $monto = round((float) $body['monto'], 2);
        } else {
            $monto = calcularMontoConDescuento($descuentoPct);
        }

        $fechaVencimiento = calcularFechaVencimiento($fechaPago);

        $stmtInsert = $pdo->prepare(
            'INSERT INTO pagos (id_miembro, fecha_pago, fecha_vencimiento, monto, metodo_pago, id_promocion, id_usuario)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmtInsert->execute([
            $idMiembro,
            $fechaPago,
            $fechaVencimiento,
            $monto,
            $metodoPago,
            $idPromocion,
            $usuario['id_usuario'],
        ]);

        $detalleActualizado = obtenerEstadoPagosMiembro($pdo, $idMiembro);
        responderJson(true, $detalleActualizado, 'Pago registrado correctamente. Membresía actualizada.', 201);
    }

    responderJson(false, null, 'Método HTTP no soportado.', 405);
} catch (Throwable $e) {
    responderJson(false, null, 'Error interno al procesar pagos.', 500);
}


function obtenerEstadoPagosMiembro(PDO $pdo, int $idMiembro): ?array
{
    $stmtM = $pdo->prepare(
        "SELECT
            m.id_miembro,
            m.nombre,
            m.telefono,
            m.fecha_inscripcion,
            m.nivel,
            m.solicita_entrenador,
            e.nombre AS entrenador_nombre,
            (SELECT MAX(p.fecha_pago) FROM pagos p WHERE p.id_miembro = m.id_miembro) AS ultimo_pago,
            (SELECT MAX(p.fecha_vencimiento) FROM pagos p WHERE p.id_miembro = m.id_miembro) AS fecha_vencimiento,
            CASE
                WHEN (SELECT MAX(p.fecha_vencimiento) FROM pagos p WHERE p.id_miembro = m.id_miembro) >= CURDATE() THEN 'ACTIVO'
                ELSE 'VENCIDO'
            END AS estado
         FROM miembros m
         LEFT JOIN entrenadores e ON m.id_entrenador = e.id_entrenador
         WHERE m.id_miembro = ?
         LIMIT 1"
    );
    $stmtM->execute([$idMiembro]);
    $miembro = $stmtM->fetch();
    if (!$miembro) {
        return null;
    }

    $stmtPromo = $pdo->prepare(
        'SELECT mp.id_promocion, p.nombre, p.descuento_pct, mp.observaciones
         FROM miembro_promociones mp
         INNER JOIN promociones p ON mp.id_promocion = p.id_promocion
         WHERE mp.id_miembro = ? AND mp.activa = 1 AND p.activa = 1
         ORDER BY mp.id DESC
         LIMIT 1'
    );
    $stmtPromo->execute([$idMiembro]);
    $promocionActiva = $stmtPromo->fetch() ?: null;

    $descuento = $promocionActiva ? (float) $promocionActiva['descuento_pct'] : 0.0;
    $montoSugerido = calcularMontoConDescuento($descuento);

    $stmtHist = $pdo->prepare(
        'SELECT
            p.id_pago,
            p.fecha_pago,
            p.fecha_vencimiento,
            p.monto,
            p.metodo_pago,
            p.id_promocion,
            pr.nombre AS promocion_nombre,
            pr.descuento_pct,
            u.nombre AS registrado_por,
            p.created_at
         FROM pagos p
         LEFT JOIN promociones pr ON p.id_promocion = pr.id_promocion
         INNER JOIN usuarios u ON p.id_usuario = u.id_usuario
         WHERE p.id_miembro = ?
         ORDER BY p.fecha_pago DESC, p.id_pago DESC'
    );  
    $stmtHist->execute([$idMiembro]);
    $historial = $stmtHist->fetchAll();

    return [
        'miembro'          => $miembro,
        'promocion_activa' => $promocionActiva,
        'monto_sugerido'   => $montoSugerido,
        'historial'        => $historial,
    ];
}
