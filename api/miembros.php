<?php
/* API de Miembros */

declare(strict_types=1);

require_once __DIR__ . '/../config/auth_guard.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    $usuario = requireAuth();
    $pdo = obtenerConexion();

    if ($method === 'GET') {
        $idMiembro = isset($_GET['id']) ? (int) $_GET['id'] : 0;

        if ($idMiembro > 0) {
            $miembro = obtenerDetalleMiembro($pdo, $idMiembro);
            if (!$miembro) {
                responderJson(false, null, 'Miembro no encontrado.', 404);
            }
            responderJson(true, $miembro, 'Detalle del miembro obtenido.', 200);
        }

        $q = trim((string) ($_GET['q'] ?? ''));
        $estado = strtoupper(trim((string) ($_GET['estado'] ?? '')));
        $nivel = trim((string) ($_GET['nivel'] ?? ''));
        $entrenadorFiltro = strtolower(trim((string) ($_GET['entrenador'] ?? '')));

        $sql = "
            SELECT
                m.id_miembro,
                m.nombre,
                m.telefono,
                m.fecha_inscripcion,
                m.nivel,
                m.solicita_entrenador,
                m.id_entrenador,
                e.nombre AS entrenador_nombre,
                pag.ultimo_pago,
                pag.fecha_vencimiento,
                CASE
                    WHEN pag.fecha_vencimiento IS NOT NULL AND pag.fecha_vencimiento >= CURDATE() THEN 'ACTIVO'
                    ELSE 'VENCIDO'
                END AS estado,
                mp.id_promocion AS promo_id,
                pr.nombre AS promo_nombre,
                pr.descuento_pct AS promo_descuento_pct,
                (SELECT COUNT(*) FROM lesiones l WHERE l.id_miembro = m.id_miembro AND l.activa = 1) AS lesiones_activas
            FROM miembros m
            LEFT JOIN entrenadores e ON m.id_entrenador = e.id_entrenador
            LEFT JOIN (
                SELECT p1.id_miembro, p1.fecha_pago AS ultimo_pago, p1.fecha_vencimiento
                FROM pagos p1
                INNER JOIN (
                    SELECT id_miembro, MAX(fecha_vencimiento) AS max_venc, MAX(id_pago) AS max_id
                    FROM pagos
                    GROUP BY id_miembro
                ) ult ON p1.id_miembro = ult.id_miembro
                     AND p1.fecha_vencimiento = ult.max_venc
                     AND p1.id_pago = (
                        SELECT MAX(p2.id_pago)
                        FROM pagos p2
                        WHERE p2.id_miembro = ult.id_miembro AND p2.fecha_vencimiento = ult.max_venc
                     )
            ) pag ON m.id_miembro = pag.id_miembro
            LEFT JOIN miembro_promociones mp ON mp.id = (
                SELECT MAX(mp2.id)
                FROM miembro_promociones mp2
                WHERE mp2.id_miembro = m.id_miembro AND mp2.activa = 1
            )
            LEFT JOIN promociones pr ON mp.id_promocion = pr.id_promocion
            WHERE 1 = 1
        ";

        $params = [];

        if ($q !== '') {
            if (ctype_digit($q)) {
                $sql .= ' AND (m.id_miembro = ? OR m.telefono LIKE ? OR m.nombre LIKE ?)';
                $params[] = (int) $q;
                $params[] = '%' . $q . '%';
                $params[] = '%' . $q . '%';
            } else {
                $sql .= ' AND (m.nombre LIKE ? OR m.telefono LIKE ?)';
                $params[] = '%' . $q . '%';
                $params[] = '%' . $q . '%';
            }
        }

        if (in_array($nivel, ['Principiante', 'Intermedio', 'Avanzado'], true)) {
            $sql .= ' AND m.nivel = ?';
            $params[] = $nivel;
        }

        if ($entrenadorFiltro === 'con') {
            $sql .= ' AND m.id_entrenador IS NOT NULL';
        } elseif ($entrenadorFiltro === 'sin') {
            $sql .= ' AND m.id_entrenador IS NULL';
        }

        if ($estado === 'ACTIVO') {
            $sql .= ' AND pag.fecha_vencimiento IS NOT NULL AND pag.fecha_vencimiento >= CURDATE()';
        } elseif ($estado === 'VENCIDO') {
            $sql .= ' AND (pag.fecha_vencimiento IS NULL OR pag.fecha_vencimiento < CURDATE())';
        }

        $sql .= ' ORDER BY m.id_miembro DESC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $lista = $stmt->fetchAll();

        responderJson(true, ['miembros' => $lista, 'total' => count($lista)], 'Listado de miembros obtenido.', 200);
    }

    if ($method === 'POST') {
        $body = leerJsonBody();

        $nombre = trim((string) ($body['nombre'] ?? ''));
        $telefono = validarTelefono((string) ($body['telefono'] ?? ''));
        $fechaInscripcion = trim((string) ($body['fecha_inscripcion'] ?? date('Y-m-d')));
        $nivel = trim((string) ($body['nivel'] ?? 'Principiante'));
        $solicitaEntrenador = !empty($body['solicita_entrenador']) ? 1 : 0;
        $idEntrenador = ($solicitaEntrenador && !empty($body['id_entrenador']))
            ? (int) $body['id_entrenador']
            : null;

        $presentaLesion = !empty($body['presenta_lesion']);
        $tipoLesion = trim((string) ($body['tipo_lesion'] ?? ''));
        $obsLesion = trim((string) ($body['observaciones_lesion'] ?? ''));

        $aplicaPromocion = !empty($body['aplica_promocion']);
        $idPromocion = ($aplicaPromocion && !empty($body['id_promocion']))
            ? (int) $body['id_promocion']
            : null;
        $obsPromo = trim((string) ($body['observaciones_promocion'] ?? ''));

        $fechaPago = trim((string) ($body['fecha_pago'] ?? date('Y-m-d')));
        $metodoPago = trim((string) ($body['metodo_pago'] ?? 'Efectivo'));

        if ($nombre === '' || mb_strlen($nombre) > 100) {
            responderJson(false, null, 'El nombre del miembro es obligatorio (máx. 100 caracteres).', 400);
        }
        if ($telefono === null) {
            responderJson(false, null, 'El teléfono debe contener exactamente 10 dígitos numéricos.', 400);
        }
        if (!validarFechaIso($fechaInscripcion)) {
            responderJson(false, null, 'La fecha de inscripción no es válida.', 400);
        }
        if (!in_array($nivel, ['Principiante', 'Intermedio', 'Avanzado'], true)) {
            responderJson(false, null, 'El nivel seleccionado no es válido.', 400);
        }
        if (!validarFechaIso($fechaPago)) {
            responderJson(false, null, 'La fecha de pago inicial no es válida.', 400);
        }
        if (!in_array($metodoPago, ['Efectivo', 'Transferencia', 'Tarjeta'], true)) {
            responderJson(false, null, 'El método de pago no es válido.', 400);
        }
        if ($presentaLesion && $tipoLesion === '') {
            responderJson(false, null, 'Debes especificar el tipo o zona de lesión.', 400);
        }
        if ($aplicaPromocion && $idPromocion === null) {
            responderJson(false, null, 'Selecciona una promoción válida.', 400);
        }

        // Validar teléfono
        $stmtDup = $pdo->prepare('SELECT id_miembro FROM miembros WHERE telefono = ?');
        $stmtDup->execute([$telefono]);
        if ($stmtDup->fetch()) {
            responderJson(false, null, 'Ya existe un miembro registrado con el teléfono ' . $telefono . '.', 409);
        }

        if ($idEntrenador !== null) {
            $stmtEnt = $pdo->prepare('SELECT id_entrenador FROM entrenadores WHERE id_entrenador = ? AND activo = 1');
            $stmtEnt->execute([$idEntrenador]);
            if (!$stmtEnt->fetch()) {
                responderJson(false, null, 'El entrenador seleccionado no existe o está inactivo.', 400);
            }
        }

        //promocion
        $descuentoPct = 0.0;
        if ($idPromocion !== null) {
            $stmtPromo = $pdo->prepare('SELECT id_promocion, descuento_pct FROM promociones WHERE id_promocion = ? AND activa = 1');
            $stmtPromo->execute([$idPromocion]);
            $promo = $stmtPromo->fetch();
            if (!$promo) {
                responderJson(false, null, 'La promoción seleccionada no existe o no está activa.', 400);
            }
            $descuentoPct = (float) $promo['descuento_pct'];
        }

        if (isset($body['monto']) && $body['monto'] !== '' && $body['monto'] !== null) {
            if (!is_numeric($body['monto'])) {
                responderJson(false, null, 'El monto del pago inicial debe ser un número válido mayor a 0.', 400);
            }
            $monto = round((float) $body['monto'], 2);
            if (!is_finite($monto) || $monto <= 0) {
                responderJson(false, null, 'El monto del pago inicial debe ser un número válido mayor a 0.', 400);
            }
        } else {
            $monto = calcularMontoConDescuento($descuentoPct);
        }

        $fechaVencimiento = calcularFechaVencimiento($fechaPago);

        $pdo->beginTransaction();

        //Insertar miembro
        $stmtMiembro = $pdo->prepare(
            'INSERT INTO miembros (nombre, telefono, fecha_inscripcion, nivel, solicita_entrenador, id_entrenador, activo)
             VALUES (?, ?, ?, ?, ?, ?, 1)'
        );
        $stmtMiembro->execute([
            $nombre,
            $telefono,
            $fechaInscripcion,
            $nivel,
            $solicitaEntrenador,
            $idEntrenador,
        ]);
        $idMiembro = (int) $pdo->lastInsertId();

        // 2) Insertar primer pago
        $stmtPago = $pdo->prepare(
            'INSERT INTO pagos (id_miembro, fecha_pago, fecha_vencimiento, monto, metodo_pago, id_promocion, id_usuario)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmtPago->execute([
            $idMiembro,
            $fechaPago,
            $fechaVencimiento,
            $monto,
            $metodoPago,
            $idPromocion,
            $usuario['id_usuario'],
        ]);

        // 3) Insertar lesión si aplica
        if ($presentaLesion) {
            $stmtLesion = $pdo->prepare(
                'INSERT INTO lesiones (id_miembro, tipo_lesion, observaciones, fecha_registro, activa)
                 VALUES (?, ?, ?, ?, 1)'
            );
            $stmtLesion->execute([
                $idMiembro,
                $tipoLesion,
                $obsLesion !== '' ? $obsLesion : null,
                $fechaInscripcion,
            ]);
        }

        // 4) Insertar promoción asignada si aplica
        if ($aplicaPromocion && $idPromocion !== null) {
            $stmtMP = $pdo->prepare(
                'INSERT INTO miembro_promociones (id_miembro, id_promocion, observaciones, fecha_asignacion, activa)
                 VALUES (?, ?, ?, ?, 1)'
            );
            $stmtMP->execute([
                $idMiembro,
                $idPromocion,
                $obsPromo !== '' ? $obsPromo : null,
                $fechaInscripcion,
            ]);
        }

        $pdo->commit();

        $detalle = obtenerDetalleMiembro($pdo, $idMiembro);
        responderJson(true, ['miembro' => $detalle], 'Miembro y pago inicial registrados correctamente.', 201);
    }

    if ($method === 'PUT') {
        $body = leerJsonBody();
        $idMiembro = (int) ($body['id_miembro'] ?? 0);

        if ($idMiembro <= 0) {
            responderJson(false, null, 'Se requiere un id_miembro válido para actualizar.', 400);
        }

        $stmtExiste = $pdo->prepare('SELECT id_miembro FROM miembros WHERE id_miembro = ?');
        $stmtExiste->execute([$idMiembro]);
        if (!$stmtExiste->fetch()) {
            responderJson(false, null, 'Miembro no encontrado.', 404);
        }

        $nombre = trim((string) ($body['nombre'] ?? ''));
        $telefono = validarTelefono((string) ($body['telefono'] ?? ''));
        $fechaInscripcion = trim((string) ($body['fecha_inscripcion'] ?? ''));
        $nivel = trim((string) ($body['nivel'] ?? ''));
        $solicitaEntrenador = !empty($body['solicita_entrenador']) ? 1 : 0;
        $idEntrenador = ($solicitaEntrenador && !empty($body['id_entrenador']))
            ? (int) $body['id_entrenador']
            : null;

        if ($nombre === '' || mb_strlen($nombre) > 100) {
            responderJson(false, null, 'El nombre del miembro es obligatorio.', 400);
        }
        if ($telefono === null) {
            responderJson(false, null, 'El teléfono debe contener exactamente 10 dígitos numéricos.', 400);
        }
        if (!validarFechaIso($fechaInscripcion)) {
            responderJson(false, null, 'La fecha de inscripción no es válida.', 400);
        }
        if (!in_array($nivel, ['Principiante', 'Intermedio', 'Avanzado'], true)) {
            responderJson(false, null, 'El nivel seleccionado no es válido.', 400);
        }

        // Verificar duplicado de teléfono excluyendo al miembro actual
        $stmtDup = $pdo->prepare('SELECT id_miembro FROM miembros WHERE telefono = ? AND id_miembro <> ?');
        $stmtDup->execute([$telefono, $idMiembro]);
        if ($stmtDup->fetch()) {
            responderJson(false, null, 'Ya existe otro miembro con el teléfono ' . $telefono . '.', 409);
        }

        if ($idEntrenador !== null) {
            $stmtEnt = $pdo->prepare('SELECT id_entrenador FROM entrenadores WHERE id_entrenador = ? AND activo = 1');
            $stmtEnt->execute([$idEntrenador]);
            if (!$stmtEnt->fetch()) {
                responderJson(false, null, 'El entrenador seleccionado no existe o está inactivo.', 400);
            }
        }

        $pdo->beginTransaction();

        $stmtUpd = $pdo->prepare(
            'UPDATE miembros
             SET nombre = ?, telefono = ?, fecha_inscripcion = ?, nivel = ?, solicita_entrenador = ?, id_entrenador = ?
             WHERE id_miembro = ?'
        );
        $stmtUpd->execute([
            $nombre,
            $telefono,
            $fechaInscripcion,
            $nivel,
            $solicitaEntrenador,
            $idEntrenador,
            $idMiembro,
        ]);

        if (array_key_exists('presenta_lesion', $body)) {
            $presentaLesion = !empty($body['presenta_lesion']);
            $tipoLesion = trim((string) ($body['tipo_lesion'] ?? ''));
            $obsLesion = trim((string) ($body['observaciones_lesion'] ?? ''));

            $stmtLesAct = $pdo->prepare('SELECT id_lesion FROM lesiones WHERE id_miembro = ? AND activa = 1 ORDER BY id_lesion DESC LIMIT 1');
            $stmtLesAct->execute([$idMiembro]);
            $lesionActiva = $stmtLesAct->fetch();

            if ($presentaLesion) {
                if ($tipoLesion === '') {
                    $pdo->rollBack();
                    responderJson(false, null, 'Debes indicar el tipo o zona de lesión.', 400);
                }
                if ($lesionActiva) {
                    $stmtUpdLes = $pdo->prepare('UPDATE lesiones SET tipo_lesion = ?, observaciones = ? WHERE id_lesion = ?');
                    $stmtUpdLes->execute([$tipoLesion, $obsLesion !== '' ? $obsLesion : null, (int) $lesionActiva['id_lesion']]);
                } else {
                    $stmtInsLes = $pdo->prepare('INSERT INTO lesiones (id_miembro, tipo_lesion, observaciones, fecha_registro, activa) VALUES (?, ?, ?, CURDATE(), 1)');
                    $stmtInsLes->execute([$idMiembro, $tipoLesion, $obsLesion !== '' ? $obsLesion : null]);
                }
            } elseif ($lesionActiva) {
                $stmtDesLes = $pdo->prepare('UPDATE lesiones SET activa = 0 WHERE id_miembro = ? AND activa = 1');
                $stmtDesLes->execute([$idMiembro]);
            }
        }

        if (array_key_exists('aplica_promocion', $body)) {
            $aplicaPromocion = !empty($body['aplica_promocion']);
            $idPromocion = ($aplicaPromocion && !empty($body['id_promocion'])) ? (int) $body['id_promocion'] : null;
            $obsPromo = trim((string) ($body['observaciones_promocion'] ?? ''));

            $stmtDesPromo = $pdo->prepare('UPDATE miembro_promociones SET activa = 0 WHERE id_miembro = ? AND activa = 1');
            $stmtDesPromo->execute([$idMiembro]);

            if ($aplicaPromocion) {
                if ($idPromocion === null) {
                    $pdo->rollBack();
                    responderJson(false, null, 'Selecciona una promoción válida.', 400);
                }
                $stmtValPromo = $pdo->prepare('SELECT id_promocion FROM promociones WHERE id_promocion = ? AND activa = 1');
                $stmtValPromo->execute([$idPromocion]);
                if (!$stmtValPromo->fetch()) {
                    $pdo->rollBack();
                    responderJson(false, null, 'La promoción seleccionada no es válida.', 400);
                }
                $stmtInsMP = $pdo->prepare(
                    'INSERT INTO miembro_promociones (id_miembro, id_promocion, observaciones, fecha_asignacion, activa)
                     VALUES (?, ?, ?, CURDATE(), 1)'
                );
                $stmtInsMP->execute([$idMiembro, $idPromocion, $obsPromo !== '' ? $obsPromo : null]);
            }
        }

        $pdo->commit();

        $detalle = obtenerDetalleMiembro($pdo, $idMiembro);
        responderJson(true, ['miembro' => $detalle], 'Datos del miembro actualizados correctamente.', 200);
    }

    if ($method === 'DELETE') {
        $body = leerJsonBody();
        $idMiembro = (int) ($_GET['id'] ?? $_GET['id_miembro'] ?? $body['id_miembro'] ?? $body['id'] ?? 0);

        if ($idMiembro <= 0) {
            responderJson(false, null, 'Se requiere un id_miembro válido para eliminar.', 400);
        }

        $stmtExiste = $pdo->prepare('SELECT id_miembro, nombre FROM miembros WHERE id_miembro = ?');
        $stmtExiste->execute([$idMiembro]);
        $miembro = $stmtExiste->fetch();
        if (!$miembro) {
            responderJson(false, null, 'Miembro no encontrado.', 404);
        }

        $pdo->beginTransaction();

        // Eliminar registros dependientes antes de borrar al miembro (pagos tiene ON DELETE RESTRICT)
        $stmtDelPagos = $pdo->prepare('DELETE FROM pagos WHERE id_miembro = ?');
        $stmtDelPagos->execute([$idMiembro]);

        $stmtDelLesiones = $pdo->prepare('DELETE FROM lesiones WHERE id_miembro = ?');
        $stmtDelLesiones->execute([$idMiembro]);

        $stmtDelPromos = $pdo->prepare('DELETE FROM miembro_promociones WHERE id_miembro = ?');
        $stmtDelPromos->execute([$idMiembro]);

        $stmtDelMiembro = $pdo->prepare('DELETE FROM miembros WHERE id_miembro = ?');
        $stmtDelMiembro->execute([$idMiembro]);

        $pdo->commit();

        responderJson(
            true,
            ['id_miembro' => $idMiembro],
            'Miembro "' . $miembro['nombre'] . '" eliminado permanentemente.',
            200
        );
    }

    responderJson(false, null, 'Método HTTP no soportado.', 405);
} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($e->getCode() === '23000') {
        responderJson(false, null, 'El teléfono ingresado ya pertenece a otro miembro.', 409);
    }
    responderJson(false, null, 'Error de base de datos al procesar miembros.', 500);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    responderJson(false, null, 'Error interno al procesar miembros.', 500);
}

function obtenerDetalleMiembro(PDO $pdo, int $idMiembro): ?array
{
    $stmt = $pdo->prepare(
        "SELECT
            m.id_miembro,
            m.nombre,
            m.telefono,
            m.fecha_inscripcion,
            m.nivel,
            m.solicita_entrenador,
            m.id_entrenador,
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
    $stmt->execute([$idMiembro]);
    $miembro = $stmt->fetch();
    if (!$miembro) {
        return null;
    }

    $stmtLes = $pdo->prepare(
        'SELECT id_lesion, tipo_lesion, observaciones, fecha_registro
         FROM lesiones
         WHERE id_miembro = ? AND activa = 1
         ORDER BY id_lesion DESC
         LIMIT 1'
    );
    $stmtLes->execute([$idMiembro]);
    $miembro['lesion_activa'] = $stmtLes->fetch() ?: null;

    $stmtPromo = $pdo->prepare(
        'SELECT mp.id, mp.id_promocion, p.nombre, p.descuento_pct, mp.observaciones, mp.fecha_asignacion
         FROM miembro_promociones mp
         INNER JOIN promociones p ON mp.id_promocion = p.id_promocion
         WHERE mp.id_miembro = ? AND mp.activa = 1
         ORDER BY mp.id DESC
         LIMIT 1'
    );
    $stmtPromo->execute([$idMiembro]);
    $miembro['promocion_activa'] = $stmtPromo->fetch() ?: null;

    return $miembro;
}
