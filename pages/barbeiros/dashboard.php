<?php
declare(strict_types=1);
require_once __DIR__ . '/../../backend/bootstrap.php';
exigir_papel(['profissional']);
?>
<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Painel do profissional</title></head><body><main><p><a href="/barbearia/logout.php">Sair</a></p><h1>Olá, <?= h($_SESSION['usuario']['nome']) ?></h1><p>O painel da agenda do profissional será habilitado nas próximas etapas.</p></main></body></html>
