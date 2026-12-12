<?php

declare(strict_types=1);

define('MENSUALIDAD_BASE', 200.00);
define('DIAS_VIGENCIA_PAGO', 30);

define('DB_HOST', 'TU_HOST');
define('DB_PORT', '3306');
define('DB_NAME', 'if0_43617401_gym');
define('DB_USER', 'USUARIO');
define('DB_PASS', 'PASSWORD');
define('DB_CHARSET', 'element_gym');
x
function obtenerConexion(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_PORT,
        DB_NAME,
        DB_CHARSET
    );

    $opciones = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    $pdo = new PDO($dsn, DB_USER, DB_PASS, $opciones);
    return $pdo;
}
