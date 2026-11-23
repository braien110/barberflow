<?php
declare(strict_types=1);

// Router for the isolated PHP development server.
if (PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (!is_string($path) || !str_starts_with($path, '/barbearia/')) {
    http_response_code(404);
    exit;
}
$relative = substr($path, strlen('/barbearia/'));
$root = dirname(__DIR__);
if ($relative === '') {
    $relative = 'index.php';
}
if (preg_match('#^([a-z0-9-]+)(?:/([a-z0-9-]+))?/?$#D', $relative, $portal) &&
    !in_array($portal[1], ['assets', 'backend', 'docs', 'scripts', 'tests', 'views'], true)) {
    $_GET['empresa'] = $portal[1];
    $_GET['local'] = $portal[2] ?? '';
    $relative = 'pages/clienteBase/dashboard.php';
}
if (preg_match('#^(?:index|login|logout|compra|pages/(?:login|contratacao|empresa/dashboard|superAdmin/dashboard|barbeiros/dashboard|clienteBase/(?:dashboard|reserva)))\.php$#D', $relative)) {
    require $root . '/' . $relative;
    return;
}
if (preg_match('#^assets/[a-z0-9.-]+\.(css|js|webp)$#D', $relative, $tipo) && is_file($root . '/' . $relative)) {
    header('Content-Type: ' . match ($tipo[1]) {
        'css' => 'text/css',
        'js' => 'text/javascript',
        'webp' => 'image/webp',
    });
    readfile($root . '/' . $relative);
    return;
}
http_response_code(404);
