<?php

// Configuração local do XAMPP.
define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'gerene_local');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');
define('BASE_URL', getenv('BASE_URL') ?: '/gerene');
define('NOME_EMPRESA', 'GERENE');

date_default_timezone_set('America/Sao_Paulo');

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    session_name('gerene');
    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
        'path' => '/'
    ]);
    session_start();
}

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
$paginaDashboardEmbutido = in_array(
    basename($_SERVER['SCRIPT_NAME'] ?? ''),
    ['glpi_relatorio.php', 'zabbix_disponibilidade.php'],
    true
) && (
    ($_GET['embed'] ?? '') === '1'
    || ($_POST['embed'] ?? '') === '1'
);
header('X-Frame-Options: ' . ($paginaDashboardEmbutido ? 'SAMEORIGIN' : 'DENY'));
if ($paginaDashboardEmbutido) {
    header("Content-Security-Policy: frame-ancestors 'self'");
}
