<?php
/**
 * API de Entrenadores Personalizados:
 * - GET (ADMIN y ENTRENADOR): catálogo de entrenadores + miembros que solicitan entrenador.
 * - PUT action=asignar (ADMIN y ENTRENADOR): asigna o cambia entrenador a un miembro.
 * - POST (SOLO ADMIN): crea nuevo entrenador + su cuenta de acceso (rol ENTRENADOR).
 * - PUT action=gestionar (SOLO ADMIN): edita o activa/desactiva entrenador y su usuario.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/auth_guard.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    $usuario = requireAuth();
    $pdo = obtenerConexion();

    if ($method === 'GET') {
        $stmtEnt = $pdo->query(
            'SELECT e.id_entrenador, e.nombre, e.especialidad, e.turno, e.id_usuario, e.activo,
                    u.username,
                    (SELECT COUNT(*) FROM miembros m WHERE m.id_entrenador = e.id_entrenador) AS miembros_asignados
             FROM entrenadores e
             LEFT JOIN usuarios u ON e.id_usuario = u.id_usuario
             ORDER BY e.activo DESC, e.nombre ASC'
        );
        $entrenadores = $stmtEnt->fetchAll();

        $entrenadoresActivos = array_values(array_filter(
            $entrenadores,
            static fn(array $e): bool => (int) $e['activo'] === 1
        ));

        $stmtSolicitudes = $pdo->query(
            "SELECT
                m.id_miembro,
                m.nombre,
                m.telefono,
                m.nivel,
                m.solicita_entrenador,
                m.id_entrenador,
                e.nombre AS entrenador_nombre,
                CASE
                    WHEN (SELECT MAX(p.fecha_vencimiento) FROM pagos p WHERE p.id_miembro = m.id_miembro) >= CURDATE() THEN 'ACTIVO'
                    ELSE 'VENCIDO'
                END AS estado
             FROM miembros m
             LEFT JOIN entrenadores e ON m.id_entrenador = e.id_entrenador
             WHERE m.solicita_entrenador = 1
             ORDER BY (m.id_entrenador IS NULL) DESC, m.nombre ASC"
        );
        $miembrosSolicitudes = $stmtSolicitudes->fetchAll();

        responderJson(true, [
            'entrenadores'         => $entrenadores,
            'entrenadores_activos' => $entrenadoresActivos,
            'miembros_solicitudes' => $miembrosSolicitudes,
        ], 'Datos de entrenadores obtenidos.', 200);
    }

    if ($method === 'POST') {
        // Exclusivo ADMIN
        requireAdmin();

        $body = leerJsonBody();
        $nombre = trim((string) ($body['nombre'] ?? ''));
        $especialidad = trim((string) ($body['especialidad'] ?? ''));
        $turno = trim((string) ($body['turno'] ?? 'Matutino'));
        $username = trim((string) ($body['username'] ?? ''));
        $password = (string) ($body['password'] ?? '');

        if ($nombre === '' || mb_strlen($nombre) > 100) {
            responderJson(false, null, 'El nombre del entrenador es obligatorio.', 400);
        }
        if ($especialidad === '' || mb_strlen($especialidad) > 100) {
            responderJson(false, null, 'La especialidad es obligatoria.', 400);
        }
        if (!in_array($turno, ['Matutino', 'Vespertino', 'Ambos'], true)) {
            responderJson(false, null, 'El turno seleccionado no es válido.', 400);
        }
        if ($username === '' || !preg_match('/^[a-zA-Z0-9_.-]{3,50}$/', $username)) {
            responderJson(false, null, 'El nombre de usuario debe tener entre 3 y 50 caracteres alfanuméricos.', 400);
        }
        if (strlen($password) < 6) {
            responderJson(false, null, 'La contraseña debe tener al menos 6 caracteres.', 400);
        }

        $stmtDup = $pdo->prepare('SELECT id_usuario FROM usuarios WHERE username = ?');
        $stmtDup->execute([$username]);
        if ($stmtDup->fetch()) {
            responderJson(false, null, 'El nombre de usuario "' . $username . '" ya está en uso.', 409);
        }

        $hash = password_hash($password, PASSWORD_BCRYPT);

        $pdo->beginTransaction();

        $stmtUser = $pdo->prepare(
            "INSERT INTO usuarios (nombre, username, password_hash, rol, activo)
             VALUES (?, ?, ?, 'ENTRENADOR', 1)"
        );
        $stmtUser->execute([$nombre, $username, $hash]);
        $idUsuarioNuevo = (int) $pdo->lastInsertId();

        $stmtEnt = $pdo->prepare(
            'INSERT INTO entrenadores (nombre, especialidad, turno, id_usuario, activo)
             VALUES (?, ?, ?, ?, 1)'
        );
        $stmtEnt->execute([$nombre, $especialidad, $turno, $idUsuarioNuevo]);
        $idEntrenadorNuevo = (int) $pdo->lastInsertId();

        $pdo->commit();

        responderJson(true, [
            'entrenador' => [
                'id_entrenador' => $idEntrenadorNuevo,
                'nombre'        => $nombre,
                'especialidad'  => $especialidad,
                'turno'         => $turno,
                'id_usuario'    => $idUsuarioNuevo,
                'username'      => $username,
                'activo'        => 1,
            ],
        ], 'Entrenador y cuenta de acceso creados correctamente.', 201);
    }

    if ($method === 'PUT') {
        $body = leerJsonBody();
        $action = (string) ($_GET['action'] ?? $body['action'] ?? '');

        if ($action === 'asignar') {
            // Permitido para ADMIN y ENTRENADOR
            $idMiembro = (int) ($body['id_miembro'] ?? 0);
            $idEntrenador = !empty($body['id_entrenador']) ? (int) $body['id_entrenador'] : null;

            if ($idMiembro <= 0) {
                responderJson(false, null, 'Se requiere un id_miembro válido.', 400);
            }

            $stmtM = $pdo->prepare('SELECT id_miembro FROM miembros WHERE id_miembro = ?');
            $stmtM->execute([$idMiembro]);
            if (!$stmtM->fetch()) {
                responderJson(false, null, 'Miembro no encontrado.', 404);
            }

            if ($idEntrenador !== null) {
                $stmtE = $pdo->prepare('SELECT id_entrenador FROM entrenadores WHERE id_entrenador = ? AND activo = 1');
                $stmtE->execute([$idEntrenador]);
                if (!$stmtE->fetch()) {
                    responderJson(false, null, 'El entrenador seleccionado no existe o está inactivo.', 400);
                }
            }

            $stmtUpd = $pdo->prepare(
                'UPDATE miembros SET id_entrenador = ?, solicita_entrenador = 1 WHERE id_miembro = ?'
            );
            $stmtUpd->execute([$idEntrenador, $idMiembro]);

            responderJson(true, [
                'id_miembro'    => $idMiembro,
                'id_entrenador' => $idEntrenador,
            ], $idEntrenador ? 'Entrenador asignado correctamente.' : 'Asignación de entrenador removida.', 200);
        }

        // Cualquier otra operación PUT sobre entrenadores/cuentas es exclusiva de ADMIN
        requireAdmin();

        $idEntrenador = (int) ($body['id_entrenador'] ?? 0);
        if ($idEntrenador <= 0) {
            responderJson(false, null, 'Se requiere un id_entrenador válido.', 400);
        }

        $stmtEnt = $pdo->prepare('SELECT * FROM entrenadores WHERE id_entrenador = ?');
        $stmtEnt->execute([$idEntrenador]);
        $actual = $stmtEnt->fetch();
        if (!$actual) {
            responderJson(false, null, 'Entrenador no encontrado.', 404);
        }

        $nombre = array_key_exists('nombre', $body) ? trim((string) $body['nombre']) : $actual['nombre'];
        $especialidad = array_key_exists('especialidad', $body) ? trim((string) $body['especialidad']) : $actual['especialidad'];
        $turno = array_key_exists('turno', $body) ? trim((string) $body['turno']) : $actual['turno'];
        $activo = array_key_exists('activo', $body) ? ((int) (bool) $body['activo']) : (int) $actual['activo'];
        $password = (string) ($body['password'] ?? '');

        if ($nombre === '' || $especialidad === '') {
            responderJson(false, null, 'Nombre y especialidad son obligatorios.', 400);
        }
        if (!in_array($turno, ['Matutino', 'Vespertino', 'Ambos'], true)) {
            responderJson(false, null, 'Turno no válido.', 400);
        }
        if ($password !== '' && strlen($password) < 6) {
            responderJson(false, null, 'La nueva contraseña debe tener al menos 6 caracteres.', 400);
        }

        $pdo->beginTransaction();

        $stmtUpdEnt = $pdo->prepare(
            'UPDATE entrenadores SET nombre = ?, especialidad = ?, turno = ?, activo = ? WHERE id_entrenador = ?'
        );
        $stmtUpdEnt->execute([$nombre, $especialidad, $turno, $activo, $idEntrenador]);

        if (!empty($actual['id_usuario'])) {
            if ($password !== '') {
                $stmtUpdUser = $pdo->prepare(
                    'UPDATE usuarios SET nombre = ?, activo = ?, password_hash = ? WHERE id_usuario = ?'
                );
                $stmtUpdUser->execute([$nombre, $activo, password_hash($password, PASSWORD_BCRYPT), (int) $actual['id_usuario']]);
            } else {
                $stmtUpdUser = $pdo->prepare(
                    'UPDATE usuarios SET nombre = ?, activo = ? WHERE id_usuario = ?'
                );
                $stmtUpdUser->execute([$nombre, $activo, (int) $actual['id_usuario']]);
            }
        }

        $pdo->commit();

        responderJson(true, [
            'id_entrenador' => $idEntrenador,
            'activo'        => $activo,
        ], $activo === 1 ? 'Entrenador actualizado y activo.' : 'Entrenador desactivado correctamente.', 200);
    }

    responderJson(false, null, 'Método HTTP no soportado.', 405);
} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($e->getCode() === '23000') {
        responderJson(false, null, 'El nombre de usuario ya existe.', 409);
    }
    responderJson(false, null, 'Error de base de datos en entrenadores.', 500);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    responderJson(false, null, 'Error interno al procesar entrenadores.', 500);
}
