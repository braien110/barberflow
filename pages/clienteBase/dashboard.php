<?php
declare(strict_types=1);
require_once __DIR__ . '/../../backend/bootstrap.php';
$slug = (string)($_GET['empresa'] ?? '');
$stmt = $conn->prepare("SELECT id,nome,slug,telefone_whatsapp,status FROM empresas WHERE slug=? AND status='ATIVA' LIMIT 1");
$stmt->bind_param('s', $slug);
$stmt->execute();
$empresa = $stmt->get_result()->fetch_assoc();
if (!$empresa) { http_response_code(404); exit('Barbearia não encontrada.'); }
$stmt = $conn->prepare('SELECT nome,descricao,preco_atual,duracao_minutos FROM servicos WHERE empresa_id=? AND ativo=1 ORDER BY nome');
$stmt->bind_param('i', $empresa['id']);
$stmt->execute();
$servicos = $stmt->get_result();
?>
<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= h($empresa['nome']) ?></title><style>body{font:16px system-ui;max-width:860px;margin:40px auto;padding:0 18px;color:#28231f}article{padding:18px;margin:14px 0;background:#f5f3ef;border-radius:10px}</style></head><body><h1><?= h($empresa['nome']) ?></h1><p>Serviços disponíveis</p><?php if (!$servicos->num_rows): ?><p>Esta barbearia ainda não publicou serviços.</p><?php endif; ?><?php while ($servico=$servicos->fetch_assoc()): ?><article><h2><?= h($servico['nome']) ?></h2><p><?= h($servico['descricao']) ?></p><p>R$ <?= number_format((float)$servico['preco_atual'],2,',','.') ?> · <?= (int)$servico['duracao_minutos'] ?> min</p></article><?php endwhile; ?></body></html>
