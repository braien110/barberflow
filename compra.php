<?php
declare(strict_types=1);

require_once __DIR__ . '/backend/bootstrap.php';
require_once __DIR__ . '/backend/comercial.php';
require_once __DIR__ . '/views/interface.php';

$chave = entrada('plano', $_GET) ?: entrada('plano', $_POST);
$plano = ofertas()[$chave] ?? null;
$whatsapp = whatsapp_comercial();
$erro = '';
if (!$plano) {
    http_response_code(404);
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();
    $nome = entrada('nome', $_POST);
    $empresa = entrada('empresa', $_POST);
    $telefone = contato_telefone(entrada('telefone', $_POST));
    $quantidade = inteiro($_POST['quantidade'] ?? null, 6, 10000);
    $ciclo = entrada('ciclo', $_POST);
    $precos = array_column($plano['precos'], 'preco', 'periodicidade');
    if (!$whatsapp) {
        $erro = 'O atendimento comercial está temporariamente indisponível.';
    } elseif ($nome === '' || $empresa === '' || mb_strlen($nome) > 160 || mb_strlen($empresa) > 160 || !$telefone ||
        ($plano['limite'] === null && !$quantidade) || ($precos && !isset($precos[$ciclo]))) {
        $erro = 'Confira o nome, a barbearia, o WhatsApp e as condições selecionadas.';
    } else {
        $equipe = $plano['limite'] ?? $quantidade;
        $condicao = isset($precos[$ciclo]) ? ' · ' . reais($precos[$ciclo]) . '/' . ciclo_plano($ciclo) : '';
        $mensagem = "Olá! Quero consultar o plano {$plano['nome']} para $equipe profissional(is)$condicao.\nNome: $nome\nBarbearia: $empresa\nWhatsApp: $telefone";
        redirecionar('https://wa.me/' . $whatsapp . '?text=' . rawurlencode($mensagem));
    }
}

cabecalho($plano ? 'Plano ' . $plano['nome'] : 'Plano não encontrado', 'publico');
?>
<header class="nav-publica container"><?php marca(); ?><a class="botao secundario" href="<?= BASE ?>#planos">Voltar aos planos</a></header>
<main class="container pagina-curta">
    <?php if (!$plano): ?>
    <section class="cartao pilha"><h1>Plano não encontrado</h1><p>Consulte os planos disponíveis para sua barbearia.</p><div><a class="botao principal" href="<?= BASE ?>#planos">Ver planos</a></div></section>
    <?php else: ?>
    <section class="cartao pilha">
        <div class="cab-cartao"><div><p class="etiqueta">Contratação</p><h1>Plano <?= h($plano['nome']) ?></h1><p><?= h($plano['perfil']) ?></p></div></div>
        <?php avisos($erro); ?>
        <?php if (!$whatsapp): ?><p class="aviso neutro">O atendimento comercial está temporariamente indisponível.</p>
        <?php else: ?>
        <p>Ao continuar, seus dados serão incluídos numa mensagem que você poderá revisar e enviar pelo WhatsApp.</p>
        <form method="post" class="formulario">
            <?= campo_csrf() ?><input type="hidden" name="plano" value="<?= h($chave) ?>">
            <label>Seu nome<input name="nome" autocomplete="name" maxlength="160" value="<?= h(entrada('nome', $_POST)) ?>" required></label>
            <label>Nome da barbearia<input name="empresa" autocomplete="organization" maxlength="160" value="<?= h(entrada('empresa', $_POST)) ?>" required></label>
            <label>Seu WhatsApp<input name="telefone" type="tel" autocomplete="tel" maxlength="20" value="<?= h(entrada('telefone', $_POST)) ?>" required></label>
            <?php if (!$plano['limite']): ?><label>Quantidade de profissionais<input name="quantidade" type="number" min="6" max="10000" value="<?= h(entrada('quantidade', $_POST)) ?>" required></label><?php endif; ?>
            <?php if ($plano['precos']): ?><label>Periodicidade<select name="ciclo" required><?php foreach ($plano['precos'] as $preco): ?><option value="<?= h($preco['periodicidade']) ?>" <?= $preco['periodicidade'] === entrada('ciclo', $_POST) ? 'selected' : '' ?>><?= reais($preco['preco']) ?> / <?= h(ciclo_plano($preco['periodicidade'])) ?></option><?php endforeach; ?></select></label><?php endif; ?>
            <button class="botao principal">Continuar no WhatsApp</button>
        </form>
        <?php endif; ?>
    </section>
    <?php endif; ?>
</main>
</body></html>
