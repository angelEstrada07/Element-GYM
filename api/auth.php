<?php
/* API de Autenticación  */

declare(strict_types=1);

require_once __DIR__ . '/../config/auth_guard.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? '';

try {
    iniciarSesionSegura();

    if ($method === 'GET' && ($action === 'me' || $action === '')) {
        if (empty($_SESSION['usuario']['id_usuario'])) {
            responderJson(false, null, 'Sin sesión activa.', 401);
        }
        $usuario = requireAuth();
        responderJson(true, ['usuario' => $usuario], 'Sesión activa.', 200);
    }

    if ($method === 'POST' && $action === 'logout') {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'] ?? '',
                $params['secure'] ?? false,
                $params['httponly'] ?? true
            );
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        responderJson(true, null, 'Sesión cerrada correctamente.', 200);
    }

    if ($method === 'POST' && ($action === 'login' || $action === '')) {
        $body = leerJsonBody();
        $username = trim((string) ($body['username'] ?? $body['usuario'] ?? ''));
        $password = (string) ($body['password'] ?? '');

        if ($username === '' || $password === '') {
            responderJson(false, null, 'Ingresa tu usuario y contraseña.', 400);
        }

        $pdo = obtenerConexion();
        $stmt = $pdo->prepare(
            'SELECT id_usuario, nombre, username, password_hash, rol, activo
             FROM usuarios
             WHERE username = ?
             LIMIT 1'
        );
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            responderJson(false, null, 'Usuario o contraseña incorrectos.', 401);
        }

        if ((int) $user['activo'] !== 1) {
            responderJson(false, null, 'Esta cuenta se encuentra desactivada.', 403);
        }

        session_regenerate_id(true);
        $datosSesion = [
            'id_usuario' => (int) $user['id_usuario'],
            'nombre'     => $user['nombre'],
            'username'   => $user['username'],
            'rol'        => $user['rol'],
        ];
        $_SESSION['usuario'] = $datosSesion;

        responderJson(true, ['usuario' => $datosSesion], 'Inicio de sesión exitoso.', 200);
    }

    responderJson(false, null, 'Método o acción no soportada.', 405);
} catch (Throwable $e) {
    responderJson(false, null, 'Error en el servidor de autenticación.', 500);
}
