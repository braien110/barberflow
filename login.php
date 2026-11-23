<?php
declare(strict_types=1);
require_once __DIR__ . '/backend/bootstrap.php';
$erro = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();
    $email = trim((string)($_POST['email'] ?? ''));
    $senha = (string)($_POST['senha'] ?? '');
    $stmt = $conn->prepare('SELECT id, empresa_id, nome, email, senha_hash, papel, ativo FROM usuarios WHERE email = ? LIMIT 1');
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $usuario = $stmt->get_result()->fetch_assoc();
    if ($usuario && (int)$usuario['ativo'] === 1 && password_verify($senha, $usuario['senha_hash'])) {
        session_regenerate_id(true);
        unset($usuario['senha_hash'], $usuario['ativo']);
        $_SESSION['usuario'] = $usuario;
        $destino = match ($usuario['papel']) {
            'superadmin' => 'pages/superAdmin/dashboard.php',
            'gestor' => 'pages/empresa/dashboard.php',
            'profissional' => 'pages/barbeiros/dashboard.php',
            default => 'index.php',
        };
        header('Location: /barbearia/' . $destino);
        exit;
    }
    $erro = 'E-mail ou senha inválidos.';
}
?>
<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Acessar · BarberFlow</title><style>body{font:16px system-ui;background:#f4f1ec;color:#28231f;margin:0}.wrap{max-width:500px;margin:8vh auto;padding:24px}.card{background:white;padding:28px;border-radius:14px;box-shadow:0 8px 32px #0001}input,button{box-sizing:border-box;width:100%;padding:12px;margin:8px 0;border:1px solid #ccc;border-radius:7px}button{background:#28231f;color:white;cursor:pointer}.error{color:#a21d1d}</style></head><body><main class="wrap"><p><a href="/barbearia/">← Voltar ao início</a></p><section class="card"><h1>Acessar painel</h1><?php if ($erro): ?><p class="error"><?= h($erro) ?></p><?php endif; ?><form method="post"><?= campo_csrf() ?><label>E-mail<input type="email" name="email" required autocomplete="username"></label><label>Senha<input type="password" name="senha" required autocomplete="current-password"></label><button type="submit">Entrar</button></form></section></main></body></html>
