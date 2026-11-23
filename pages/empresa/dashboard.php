<?php
declare(strict_types=1);
require_once __DIR__ . '/../../backend/bootstrap.php';
exigir_papel(['gestor']);
$empresaId = (int)$_SESSION['usuario']['empresa_id'];
$stmt = $conn->prepare('SELECT nome,slug,status FROM empresas WHERE id=? LIMIT 1');
$stmt->bind_param('i', $empresaId);
$stmt->execute();
$empresa = $stmt->get_result()->fetch_assoc();
$stmt = $conn->prepare('SELECT COUNT(*) total FROM profissionais WHERE empresa_id=? AND ativo=1');
$stmt->bind_param('i', $empresaId);
$stmt->execute();
$total = (int)$stmt->get_result()->fetch_assoc()['total'];
?>
<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Painel da empresa</title></head><body><main><p>Olá, <?= h($_SESSION['usuario']['nome']) ?> · <a href="/barbearia/logout.php">Sair</a></p><h1><?= h($empresa['nome']) ?></h1><p>Status: <?= h($empresa['status']) ?></p><p>Profissionais ativos: <?= $total ?></p><p>Portal de clientes: <a href="/barbearia/<?= h($empresa['slug']) ?>/">/<?= h($empresa['slug']) ?></a></p><p>O painel de agenda, serviços e profissionais será habilitado nas próximas etapas.</p></main></body></html>
