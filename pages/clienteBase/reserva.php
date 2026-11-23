<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/bootstrap.php';
require_once __DIR__ . '/../../backend/reserva_publica.php';
require_once __DIR__ . '/../../views/interface.php';

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
$chave = entrada('chave', $_GET);
$hash = hash('sha256', $chave);
$reserva = preg_match('/^[a-f0-9]{64}$/D', $chave) ? reserva_publica($hash) : null;
$erro = '';
$horarios = [];
$acao = entrada('acao', $_POST);
$url = BASE . 'pages/clienteBase/reserva.php?chave=' . $chave;

if (!$reserva) {
    http_response_code(404);
} else {
    $empresa = linha('SELECT * FROM empresas WHERE id=?', [$reserva['empresa_id']]);
    $alteravel = reserva_pode_alterar($reserva);
    $podeRemarcar = $alteravel && $empresa['status'] === 'ATIVA' && !empty(assinatura_atual((int) $empresa['id'])['limite_profissionais']);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        validar_csrf();
        try {
            if ($acao === 'cancelar') {
                cancelar_reserva_publica($reserva, $hash);
                redirecionar($url, 'Agendamento cancelado.');
            }
            if (!$podeRemarcar) {
                throw new RegraNegocio('Esta reserva não pode ser remarcada.');
            }
            if ($acao === 'consultar') {
                $horarios = horarios_remarcacao($empresa, $reserva, entrada('dia', $_POST));
            } elseif ($acao === 'remarcar') {
                if (entrada('inicio_anterior', $_POST) !== $reserva['inicio_utc']) {
                    throw new RegraNegocio('A reserva já foi remarcada. Consulte o novo horário antes de alterar novamente.');
                }
                remarcar_reserva_publica($reserva, $hash, entrada('dia', $_POST), entrada('horario', $_POST));
                redirecionar($url, 'Agendamento remarcado.');
            } else {
                throw new RegraNegocio('Operação inválida.');
            }
        } catch (RegraNegocio $e) {
            $erro = $e->getMessage();
        } catch (mysqli_sql_exception) {
            $erro = 'Não foi possível atualizar a reserva. Tente novamente.';
        }
    }
}

cabecalho('Minha reserva', 'publico');
?>
<header class="nav-publica container"><?php marca(); ?></header>
<main class="container pagina-curta">
    <?php if ($reserva):
        $confirmacao = ($_SESSION['reserva_criada'] ?? null) === (int) $reserva['id'];
        if ($confirmacao) unset($_SESSION['reserva_criada']);
        $fuso = fuso_empresa($reserva);
        ?>
        <section class="cartao pilha">
            <div class="cab-cartao"><div><h1><?= $confirmacao ? 'Reserva confirmada' : 'Minha reserva' ?></h1><p><?= h($reserva['empresa']) ?></p></div><?php selo($reserva['status']); ?></div>
            <?php avisos($erro); ?>
            <ul class="lista">
                <li><span>Data e horário</span><strong><?= h(data_exibida($reserva['inicio_utc'], $fuso)) ?></strong></li>
                <li><span>Unidade</span><div><strong><?= h($reserva['unidade'] ?? 'Unidade principal') ?></strong>
                    <?php if ($endereco = ($reserva['unidade_id'] ? $reserva['unidade_endereco'] : $reserva['principal_endereco'])): ?><small><?= h($endereco) ?></small><?php endif; ?></div></li>
                <li><span>Profissional</span><strong><?= h($reserva['profissional']) ?></strong></li>
                <li><span>Serviços</span><strong><?= h($reserva['servicos'] ?? '') ?></strong></li>
                <li><span>Total</span><strong><?= reais($reserva['valor_total']) ?></strong></li>
            </ul>
            <div class="formulario"><label>Link privado da reserva<input id="link-reserva" readonly value="<?= h($url) ?>"></label><div class="acoes"><button class="botao secundario" data-copiar="link-reserva">Copiar link</button></div><p class="legenda">Guarde este link para consultar sua reserva. Alterações ficam disponíveis antes do horário marcado.</p></div>
            <div class="acoes">
                <a class="botao secundario" href="<?= h(portal_local($reserva, $reserva['unidade_slug'] ?? '')) ?>">Voltar à barbearia</a>
                <?php if ($alteravel): ?>
                    <form method="post"><?= campo_csrf() ?><button class="botao perigo" name="acao" value="cancelar" data-confirmar="Cancelar esta reserva?">Cancelar reserva</button></form>
                <?php endif; ?>
            </div>
            <?php if ($podeRemarcar): ?>
            <details <?= in_array($acao, ['consultar', 'remarcar'], true) ? 'open' : '' ?>>
                <summary>Remarcar com o mesmo profissional</summary>
                <form method="post" class="formulario">
                    <?= campo_csrf() ?>
                    <input type="hidden" name="inicio_anterior" value="<?= h($reserva['inicio_utc']) ?>">
                    <label>Nova data<input type="date" name="dia" value="<?= h(entrada('dia', $_POST) ?: data_exibida($reserva['inicio_utc'], $fuso, 'Y-m-d')) ?>" min="<?= (new DateTimeImmutable('today', $fuso))->format('Y-m-d') ?>" required></label>
                    <button class="botao secundario" name="acao" value="consultar" formnovalidate>Buscar horários</button>
                    <?php if ($horarios): ?>
                    <?php opcoes_horarios($horarios); ?>
                    <button class="botao principal" name="acao" value="remarcar">Confirmar novo horário</button>
                    <?php elseif ($acao === 'consultar' && !$erro): ?>
                    <p class="aviso neutro" role="status">Nenhum outro horário nesta data. Consulte outro dia.</p>
                    <?php endif; ?>
                </form>
            </details>
            <?php endif; ?>
        </section>
    <?php else: ?>
        <section class="cartao pilha"><h1>Reserva indisponível</h1><p>Confira se o link está completo e se a reserva ainda está dentro do prazo de consulta.</p></section>
    <?php endif; ?>
</main></body></html>
