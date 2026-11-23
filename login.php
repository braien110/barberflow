<?php
declare(strict_types=1);

require_once __DIR__ . '/backend/bootstrap.php';
require_once __DIR__ . '/backend/operacao.php';
require_once __DIR__ . '/views/interface.php';

$erro = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();
    $email = entrada('email', $_POST);
    $senha = $_POST['senha'] ?? '';
    $stmt = $conn->prepare('SELECT id, empresa_id, nome, email, senha_hash, papel, ativo FROM usuarios WHERE email = ? LIMIT 1');
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $usuario = $stmt->get_result()->fetch_assoc();
    if ($usuario && (int) $usuario['ativo'] === 1 && is_string($senha) && strlen($senha) <= 4096 && password_verify($senha, $usuario['senha_hash'])) {
        session_regenerate_id(true);
        unset($usuario['senha_hash'], $usuario['ativo']);
        $_SESSION['usuario'] = $usuario;
        unset($_SESSION['csrf']);
        $destino = match ($usuario['papel']) {
            'superadmin' => 'pages/superAdmin/dashboard.php',
            'gestor' => 'pages/empresa/dashboard.php' . (entrada('destino', $_GET) === 'plano' ? '?tela=plano' : ''),
            'profissional' => 'pages/barbeiros/dashboard.php',
            default => 'index.php',
        };
        redirecionar(BASE . $destino);
    }
    $erro = 'E-mail ou senha inválidos.';
}
cabecalho('Entrar', 'publico');
?>
<header class="nav-publica container"><?php marca(); ?><a class="botao secundario" href="<?= BASE ?>">Voltar ao início</a></header>
<main class="container login-layout">
    <div class="login-imagem" aria-hidden="true"></div>
    <section class="login-form">
        <div class="cab-cartao"><div><h1>Entre na sua conta</h1><p>Use o e-mail de acesso ao BarberFlow.</p></div></div>
        <?php avisos($erro); ?>
        <form method="post" class="formulario">
            <?= campo_csrf() ?>
            <label>E-mail<input type="email" name="email" maxlength="190" required autocomplete="username" value="<?= h(entrada('email', $_POST)) ?>"></label>
            <label>Senha<input type="password" name="senha" required autocomplete="current-password"></label>
            <button class="botao principal">Entrar</button>
        </form>
    </section>
</main>
</body></html>
