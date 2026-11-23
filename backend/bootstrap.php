<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once __DIR__ . '/conexao.php';

require_once __DIR__ . '/operacao.php';

function csrf_token(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function validar_csrf(): void
{
    $token = $_POST['csrf'] ?? '';
    if (empty($_SESSION['csrf']) || !is_string($token) || !hash_equals($_SESSION['csrf'], $token)) {
        http_response_code(419);
        exit('Sessão expirada. Volte e tente novamente.');
    }
}

function exigir_papel(array $papeis): void
{
    if (empty($_SESSION['usuario']) || !in_array($_SESSION['usuario']['papel'], $papeis, true)) {
        header('Location: /barbearia/index.php');
        exit;
    }
    global $conn;
    $id = (int) $_SESSION['usuario']['id'];
    $stmt = $conn->prepare('SELECT empresa_id, papel, ativo FROM usuarios WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $usuario = $stmt->get_result()->fetch_assoc();
    if (!$usuario || !(int) $usuario['ativo'] || $usuario['papel'] !== $_SESSION['usuario']['papel'] ||
        (string) ($usuario['empresa_id'] ?? '') !== (string) ($_SESSION['usuario']['empresa_id'] ?? '')) {
        $_SESSION = [];
        session_destroy();
        header('Location: /barbearia/index.php');
        exit;
    }
}

function campo_csrf(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}
