<?php

// Vercel PHP function entrypoint for the CodeIgniter application.
$writableDirectory = getenv('CI_WRITABLE_DIRECTORY') ?: (getenv('VERCEL') ? '/tmp/jauharpos-writable' : dirname(__DIR__) . '/backend/writable');
putenv('CI_WRITABLE_DIRECTORY=' . $writableDirectory);
if (!is_dir($writableDirectory)) {
    mkdir($writableDirectory, 0775, true);
}
foreach (['cache', 'logs', 'session', 'uploads', 'debugbar'] as $directory) {
    $path = $writableDirectory . DIRECTORY_SEPARATOR . $directory;
    if (!is_dir($path)) {
        mkdir($path, 0775, true);
    }
}

if (!empty($_GET['__vercel_path'])) {
    $requestPath = $_GET['__vercel_path'];
    unset($_GET['__vercel_path']);
    $requestQuery = http_build_query($_GET);
    $_SERVER['REQUEST_URI'] = $requestPath . ($requestQuery !== '' ? '?' . $requestQuery : '');
}

$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';

$autoloadPath = dirname(__DIR__) . '/vendor/autoload.php';
if (!is_file($autoloadPath)) {
    error_log('JInventori API bootstrap failed: Composer autoload file is missing.');
    http_response_code(503);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'error' => 'API dependency belum terpasang. Jalankan Composer install pada deployment.',
    ]);
    exit;
}

require dirname(__DIR__) . '/backend/public/index.php';
