<?php
declare(strict_types=1);
require_once __DIR__ . '/backend/bootstrap.php';

$catalogo = [
    'inicial' => ['nome' => 'Inicial', 'preco' => '49,90', 'limite' => 1],
    'equipe' => ['nome' => 'Equipe', 'preco' => '89,90', 'limite' => 3],
    'equipe_plus' => ['nome' => 'Equipe Plus', 'preco' => '129,90', 'limite' => 5],
];
$chave = (string)($_GET['plano'] ?? $_POST['plano'] ?? '');
$plano = $catalogo[$chave] ?? null;
if (!$plano) { http_response_code(404); exit('Plano não encontrado.'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();
    $nome = trim((string)($_POST['nome'] ?? ''));
    $empresa = trim((string)($_POST['empresa'] ?? ''));
    $telefone = preg_replace('/\D+/', '', (string)($_POST['telefone'] ?? ''));
    if ($nome === '' || $empresa === '' || strlen($telefone) < 10 || strlen($telefone) > 15) {
        $erro = 'Preencha seu nome, o nome da barbearia e um WhatsApp válido.';
    } else {
        $mensagem = "Olá! Quero contratar o plano {$plano['nome']} (R$ {$plano['preco']}/mês, {$plano['limite']} profissional(is)).\nNome: {$nome}\nBarbearia: {$empresa}\nMeu WhatsApp: {$telefone}";
        header('Location: https://wa.me/5518996689939?text=' . rawurlencode($mensagem));
        exit;
    }
}
?>
<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Contratar plano · BarberFlow</title><style>body{font:16px system-ui;background:#f4f1ec;color:#28231f;margin:0}.wrap{max-width:620px;margin:5vh auto;padding:20px}.card{background:#fff;padding:30px;border-radius:14px;box-shadow:0 8px 32px #0001}.price{font-size:32px;font-weight:800;color:#916627}input{box-sizing:border-box;width:100%;padding:12px;margin:6px 0 16px;border:1px solid #bbb;border-radius:7px}button{width:100%;padding:13px;background:#28231f;color:#fff;border:0;border-radius:7px;font-weight:700;cursor:pointer}.hint{color:#666;font-size:14px}.error{color:#a21d1d}</style></head><body><main class="wrap"><p><a href="/barbearia/#planos">← Voltar aos planos</a></p><section class="card"><h1>Contratar plano <?= h($plano['nome']) ?></h1><div class="price">R$ <?= h($plano['preco']) ?><small>/mês</small></div><p>Inclui até <?= (int)$plano['limite'] ?> profissional(is) ativo(s).</p><p class="hint">Preencha os dados para continuar a contratação pelo WhatsApp. A equipe confirma as condições e orienta o pagamento.</p><?php if (!empty($erro)): ?><p class="error"><?= h($erro) ?></p><?php endif; ?><form method="post"><?= campo_csrf() ?><input type="hidden" name="plano" value="<?= h($chave) ?>"><label>Seu nome<input name="nome" required maxlength="160" value="<?= h($_POST['nome'] ?? '') ?>"></label><label>Nome da barbearia<input name="empresa" required maxlength="160" value="<?= h($_POST['empresa'] ?? '') ?>"></label><label>Seu WhatsApp<input name="telefone" type="tel" required maxlength="20" value="<?= h($_POST['telefone'] ?? '') ?>"></label><button type="submit">Continuar pelo WhatsApp</button></form></section></main></body></html>
