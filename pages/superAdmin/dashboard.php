<?php
declare(strict_types=1);
require_once __DIR__ . '/../../backend/bootstrap.php';
exigir_papel(['superadmin']);
$erro = '';
$sucesso = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();
    $nome = trim((string)($_POST['nome'] ?? ''));
    $slug = strtolower(trim((string)($_POST['slug'] ?? '')));
    $gestor = trim((string)($_POST['gestor'] ?? ''));
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $senha = (string)($_POST['senha'] ?? '');
    if ($nome === '' || !preg_match('/^[a-z0-9-]{3,60}$/', $slug) || $gestor === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($senha) < 12) {
        $erro = 'Confira os campos. A senha inicial precisa ter pelo menos 12 caracteres.';
    } else {
        try {
            $conn->begin_transaction();
            $stmt = $conn->prepare("INSERT INTO empresas (nome,slug) VALUES (?,?)");
            $stmt->bind_param('ss', $nome, $slug);
            $stmt->execute();
            $empresaId = $conn->insert_id;
            $hash = password_hash($senha, PASSWORD_ARGON2ID);
            $papel = 'gestor';
            $stmt = $conn->prepare('INSERT INTO usuarios (empresa_id,nome,email,senha_hash,papel) VALUES (?,?,?,?,?)');
            $stmt->bind_param('issss', $empresaId, $gestor, $email, $hash, $papel);
            $stmt->execute();
            $conn->commit();
            $sucesso = 'Empresa cadastrada. Portal: /barbearia/' . h($slug) . '/';
        } catch (mysqli_sql_exception $e) {
            $conn->rollback();
            $erro = $e->getCode() === 1062 ? 'Slug ou e-mail já cadastrado.' : 'Não foi possível cadastrar. Verifique o banco de dados.';
        }
    }
}
$stmt = $conn->prepare('SELECT e.id,e.nome,e.slug,e.status,e.created_at,u.email FROM empresas e LEFT JOIN usuarios u ON u.empresa_id=e.id AND u.papel="gestor" ORDER BY e.id DESC');
$stmt->execute();
$empresas = $stmt->get_result();
?>
<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Gestão da plataforma</title><style>body{font:16px system-ui;max-width:1100px;margin:32px auto;padding:0 18px;color:#28231f}form,.box{padding:20px;background:#f5f3ef;border-radius:12px;margin:20px 0}input{padding:10px;margin:6px;border:1px solid #bbb;border-radius:6px}button{padding:11px 18px;background:#28231f;color:white;border:0;border-radius:6px}table{width:100%;border-collapse:collapse}td,th{text-align:left;padding:10px;border-bottom:1px solid #ddd}.error{color:#a21d1d}</style></head><body>
<p>Conectado como <?= h($_SESSION['usuario']['nome']) ?> · <a href="/barbearia/logout.php">Sair</a></p><h1>Gestão da plataforma</h1>
<?php if ($erro): ?><p class="error"><?= h($erro) ?></p><?php endif; ?><?php if ($sucesso): ?><p><?= $sucesso ?></p><?php endif; ?>
<form method="post"><?= campo_csrf() ?><h2>Cadastrar empresa</h2><input name="nome" placeholder="Nome da barbearia" required><input name="slug" placeholder="endereco-da-empresa" pattern="[a-z0-9-]{3,60}" required><input name="gestor" placeholder="Nome do gestor" required><input name="email" type="email" placeholder="E-mail de acesso" required><input name="senha" type="password" minlength="12" placeholder="Senha inicial (12+ caracteres)" required><button>Criar empresa</button></form>
<section class="box"><h2>Empresas</h2><table><thead><tr><th>Empresa</th><th>Portal</th><th>Gestor</th><th>Status</th></tr></thead><tbody><?php while ($empresa = $empresas->fetch_assoc()): ?><tr><td><?= h($empresa['nome']) ?></td><td><a href="/barbearia/<?= rawurlencode($empresa['slug']) ?>/">/<?= h($empresa['slug']) ?></a></td><td><?= h($empresa['email']) ?></td><td><?= h($empresa['status']) ?></td></tr><?php endwhile; ?></tbody></table></section></body></html>
