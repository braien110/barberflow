<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/bootstrap.php';
require_once __DIR__ . '/../../backend/agenda.php';
require_once __DIR__ . '/../../views/interface.php';

$slug = entrada('empresa', $_GET);
$empresa = linha("SELECT * FROM empresas WHERE slug=? AND status='ATIVA' LIMIT 1", [$slug]);
$slugLocal = entrada('local', $_GET);
$unidade = $empresa && $slugLocal !== '' ? linha('SELECT * FROM unidades WHERE empresa_id=? AND slug=? AND ativo=1', [$empresa['id'], $slugLocal]) : null;
if (!$empresa || ($slugLocal !== '' && !$unidade)) {
    http_response_code(404);
    cabecalho('Barbearia não encontrada', 'publico');
    ?><main class="container pagina-curta"><section class="cartao pilha"><h1>Barbearia não encontrada</h1><p>Confira o endereço ou peça o link de reservas à barbearia.</p><div><a class="botao principal" href="<?= BASE ?>">Voltar ao início</a></div></section></main></body></html><?php
    return;
}
$empresaId = (int) $empresa['id'];
$unidadeId = $unidade ? (int) $unidade['id'] : null;
$portal = portal_local($empresa, $slugLocal);
$locais = locais_empresa($empresa);
$fuso = fuso_empresa($empresa);
$hoje = new DateTimeImmutable('today', $fuso);
$servicos = linhas('SELECT * FROM servicos WHERE empresa_id=? AND ativo=1 ORDER BY nome', [$empresaId]);
$equipe = equipe_local($empresaId, $unidadeId);
$assinatura = assinatura_atual($empresaId);
$temExpediente = linha('SELECT id FROM horarios_funcionamento WHERE empresa_id=? AND unidade_id <=> ? AND ativo=1 LIMIT 1', [$empresaId, $unidadeId]);
$portalAtivo = !empty($assinatura['limite_profissionais']) && $servicos && $equipe && $temExpediente;
$telefone = contato_telefone(($unidade['telefone'] ?? $empresa['telefone_whatsapp']) ?? '');
$horarios = [];
$erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();
    try {
        if (!$portalAtivo) {
            throw new RegraNegocio('A agenda online está indisponível no momento.');
        }
        if (entrada('acao', $_POST) === 'reservar') {
            $reserva = reservar($empresaId, $_POST, 'PORTAL', $unidadeId);
            $_SESSION['reserva_criada'] = $reserva['id'];
            redirecionar(BASE . 'pages/clienteBase/reserva.php?chave=' . $reserva['token']);
        }
        if (entrada('acao', $_POST) !== 'consultar') {
            throw new RegraNegocio('Operação inválida.');
        }
        $profissionalId = inteiro($_POST['profissional'] ?? null) ?? 0;
        $itens = selecao_servicos($empresaId, $profissionalId, $_POST['servicos'] ?? null);
        $horarios = horarios_livres($empresa, $profissionalId, entrada('dia', $_POST), array_sum(array_column($itens, 'duracao_minutos')), null, $unidadeId);
    } catch (RegraNegocio $e) {
        $erro = $e->getMessage();
    } catch (mysqli_sql_exception) {
        $erro = 'Não foi possível concluir a operação. Atualize a página e tente novamente.';
    }
}

cabecalho($empresa['nome'], 'publico', 'Consulte os serviços e reserve seu horário.');
?>
<header class="nav-publica container"><?php marca(); ?><?php if ($telefone): ?><a class="botao secundario" href="https://wa.me/<?= h(substr($telefone, 1)) ?>">Falar com a barbearia</a><?php endif; ?></header>
<main class="container portal">
    <section class="portal-capa">
        <div><p>Reservas online<?= $unidade ? ' · ' . h($empresa['nome']) : '' ?></p><h1><?= h($unidade['nome'] ?? $empresa['nome']) ?></h1>
            <?php if ($endereco = ($unidade ? $unidade['endereco'] : $empresa['endereco'])): ?><p><?= h($endereco) ?></p><?php endif; ?>
            <p>Escolha o serviço, o profissional e o melhor horário para você.</p></div>
    </section>
    <?php if (count($locais) > 1): ?>
    <nav class="seletor-locais" aria-label="Unidades da barbearia">
        <?php foreach ($locais as $local): ?>
            <a class="botao <?= $local['slug'] === $slugLocal ? 'principal' : 'secundario' ?>" href="<?= h(portal_local($empresa, $local['slug'])) ?>" <?= $local['slug'] === $slugLocal ? 'aria-current="page"' : '' ?>><?= h($local['nome']) ?></a>
        <?php endforeach; ?>
    </nav>
    <?php endif; ?>
    <div class="duas-colunas portal-conteudo">
        <section class="cartao" id="agendar">
            <div class="cab-cartao"><div><h2>Reserve seu horário</h2><p>Você pode combinar mais de um serviço no mesmo atendimento.</p></div></div>
            <?php avisos($erro); ?>
            <?php if ($portalAtivo): ?>
                <?php formulario_reserva($servicos, $equipe, $hoje->format('Y-m-d'), $_POST, $horarios); ?>
            <?php else: estado_vazio('Agenda online indisponível', 'Entre em contato com a barbearia para consultar horários.'); endif; ?>
        </section>
        <section class="cartao"><div class="cab-cartao"><div><h2>Menu de serviços</h2></div></div>
            <?php if (!$servicos) estado_vazio('Catálogo ainda vazio', 'A barbearia ainda não publicou serviços.', '✂'); ?>
            <ul class="lista"><?php foreach ($servicos as $servico): ?><li>
                <div><strong><?= h($servico['nome']) ?></strong><small><?= (int) $servico['duracao_minutos'] ?> min</small><?php if ($servico['descricao']): ?><small><?= h($servico['descricao']) ?></small><?php endif; ?></div>
                <strong class="sem-quebra"><?= reais($servico['preco_atual']) ?></strong>
            </li><?php endforeach; ?></ul>
        </section>
    </div>
</main>
<footer class="rodape-publico container"><small>Agendamento online por BarberFlow</small></footer>
</body></html>
