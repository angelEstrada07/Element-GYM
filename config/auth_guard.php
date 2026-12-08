<?php

declare(strict_types=1);

require_once __DIR__ . '/db.php';

function iniciarSesionSegura(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

function responderJson(bool $ok, mixed $data = null, string $message = '', int $status = 200): never
{
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        http_response_code($status);
    }

    echo json_encode([
        'ok'      => $ok,
        'data'    => $data,
        'message' => $message,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function leerJsonBody(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return $_POST ?: [];
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        responderJson(false, null, 'Formato JSON inválido en el cuerpo de la petición.', 400);
    }

    return $decoded;
}

function requireAuth(): array
{
    iniciarSesionSegura();

    if (empty($_SESSION['usuario']['id_usuario'])) {
        responderJson(false, null, 'No autenticado. Inicia sesión para continuar.', 401);
    }

    $pdo = obtenerConexion();
    $stmt = $pdo->prepare(
        'SELECT id_usuario, nombre, username, rol, activo FROM usuarios WHERE id_usuario = ?'
    );
    $stmt->execute([(int) $_SESSION['usuario']['id_usuario']]);
    $usuario = $stmt->fetch();

    if (!$usuario || (int) $usuario['activo'] !== 1) {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        responderJson(false, null, 'Sesión inválida o cuenta desactivada.', 401);
    }

    $_SESSION['usuario'] = [
        'id_usuario' => (int) $usuario['id_usuario'],
        'nombre'     => $usuario['nombre'],
        'username'   => $usuario['username'],
        'rol'        => $usuario['rol'],
    ];

    return $_SESSION['usuario'];
}

function requireAdmin(): array
{
    $usuario = requireAuth();
    if ($usuario['rol'] !== 'ADMIN') {
        responderJson(
            false,
            null,
            'Acceso denegado: esta acción es exclusiva para el rol ADMIN.',
            403
        );
    }
    return $usuario;
}

function validarFechaIso(string $fecha): bool
{
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $fecha);
    return $dt !== false && $dt->format('Y-m-d') === $fecha;
}

function calcularFechaVencimiento(string $fechaPago): string
{
    $dt = new DateTimeImmutable($fechaPago);
    return $dt->modify('+' . DIAS_VIGENCIA_PAGO . ' days')->format('Y-m-d');
}

function calcularMontoConDescuento(float $descuentoPct): float
{
    $factor = max(0.0, 1.0 - ($descuentoPct / 100.0));
    return round(MENSUALIDAD_BASE * $factor, 2);
}

function validarTelefono(string $telefono): ?string
{
    $limpio = preg_replace('/\D+/', '', trim($telefono));
    if ($limpio === null || !preg_match('/^\d{10}$/', $limpio)) {
        return null;
    }
    return $limpio;
}
