<?php
declare(strict_types=1);

const BASE = '/barbearia/';
const GESTOR = BASE . 'pages/empresa/dashboard.php';
const PROFISSIONAL = BASE . 'pages/barbeiros/dashboard.php';

function portal_local(array $empresa, string $slugLocal = ''): string
{
    return BASE . rawurlencode($empresa['slug']) . '/' . ($slugLocal === '' ? '' : rawurlencode($slugLocal) . '/');
}


function cabecalho(string $titulo, string $classe = '', string $descricao = ''): void
{
    ?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <meta name="theme-color" content="#241a17">
    <?php if ($descricao): ?><meta name="description" content="<?= h($descricao) ?>"><?php endif; ?>
    <title><?= h($titulo) ?> · BarberFlow</title>
    <link rel="stylesheet" href="<?= BASE ?>assets/painel.css">
    <script src="<?= BASE ?>assets/interface.js" defer></script>
</head>
<body class="<?= h($classe) ?>">
    <?php
}

function marca(): void
{
    ?><a class="marca" href="<?= BASE ?>" aria-label="BarberFlow, início"><span class="marca-icone" aria-hidden="true">✂</span><span>barber<b>flow</b></span></a><?php
}

function avisos(string $erro = ''): void
{
    $sucesso = $_SESSION['sucesso'] ?? '';
    unset($_SESSION['sucesso']);
    if ($erro !== '') {
        ?><p class="aviso erro" role="alert"><?= h($erro) ?></p><?php
    }
    if ($sucesso !== '') {
        ?><p class="aviso" role="status"><?= h($sucesso) ?></p><?php
    }
}

function selo(string $status): void
{
    $rotulo = match ($status) {
        'ATIVA', 'ATIVO' => 'Ativo',
        'TESTE' => 'Em teste',
        'CONFIRMADO' => 'Confirmado',
        'CONCLUIDO' => 'Concluído',
        'CANCELADO', 'CANCELADA' => 'Cancelado',
        'INATIVO' => 'Inativo',
        'SUSPENSA' => 'Suspensa',
        'ENCERRADA' => 'Encerrada',
        'PENDENTE_CONFIRMACAO' => 'Aguardando confirmação',
        'PENDENTE_APROVACAO' => 'Aguardando aprovação',
        'RECUSADO' => 'Recusado',
        'EXPIRADO', 'EXPIRADA' => 'Expirado',
        default => 'Sem assinatura',
    };
    $classe = match ($status) {
        'ATIVA', 'ATIVO', 'CONFIRMADO', 'CONCLUIDO' => 'verde',
        'TESTE', 'PENDENTE_CONFIRMACAO', 'PENDENTE_APROVACAO' => 'ambar',
        'SUSPENSA', 'CANCELADO', 'CANCELADA', 'RECUSADO' => 'vermelho',
        default => '',
    };
    ?><span class="selo <?= $classe ?>"><?= h($rotulo) ?></span><?php
}

function inicio_painel(string $espaco, string $titulo, string $texto, array $navegacao, string $atual, ?string $portal = null): void
{
    cabecalho($titulo, 'app');
    $usuario = $_SESSION['usuario']['nome'];
    $iniciais = mb_strtoupper(mb_substr($usuario, 0, 2));
    ?>
<a class="pular" href="#conteudo">Ir para o conteúdo</a>
<div class="estrutura">
    <aside class="lateral" id="navegacao">
        <?php marca(); ?>
        <div class="espaco"><span aria-hidden="true"><?= h(mb_strtoupper(mb_substr($espaco, 0, 1))) ?></span><div><strong><?= h($espaco) ?></strong><small>Espaço de trabalho</small></div></div>
        <nav aria-label="Navegação do painel">
            <?php foreach ($navegacao as $chave => $item): [$icone, $rotulo, $link] = $item; ?>
                <a href="<?= h($link) ?>" <?= $chave === $atual ? 'aria-current="page"' : '' ?>><span aria-hidden="true"><?= h($icone) ?></span><?= h($rotulo) ?><?php if (!empty($item[3])): ?><strong class="contagem-nav" aria-label="<?= (int) $item[3] ?> não lidas"><?= (int) $item[3] ?></strong><?php endif; ?></a>
            <?php endforeach; ?>
        </nav>
        <div class="lateral-rodape">
            <?php if ($portal): ?><a class="lateral-link" href="<?= h($portal) ?>"><span aria-hidden="true">↗</span> Portal de reservas</a><?php endif; ?>
            <div class="perfil"><span class="avatar"><?= h($iniciais) ?></span><div><strong><?= h($usuario) ?></strong><form method="post" action="<?= BASE ?>logout.php"><?= campo_csrf() ?><button class="sair">Sair da conta</button></form></div></div>
        </div>
    </aside>
    <div class="area-painel">
        <header class="barra-painel"><button type="button" class="botao secundario menu-toggle" aria-expanded="false" aria-controls="navegacao">Menu</button><span><?= h($espaco) ?></span><strong><?= h($titulo) ?></strong></header>
        <main class="conteudo" id="conteudo">
            <div class="titulo-painel"><h1><?= h($titulo) ?></h1><p><?= h($texto) ?></p></div>
    <?php
}

function fim_painel(): void
{
    ?></main></div></div></body></html><?php
}

function estado_vazio(string $titulo, string $texto, string $icone = '◷'): void
{
    ?><div class="vazio"><span class="icone-cartao" aria-hidden="true"><?= h($icone) ?></span><strong><?= h($titulo) ?></strong><p><?= h($texto) ?></p></div><?php
}

function tabela_agenda(array $reservas, DateTimeZone $fuso, bool $acoes = false, bool $podeCancelar = true, bool $cancelarSoFuturos = false): void
{
    if (!$reservas) {
        estado_vazio('Nenhum atendimento nesta data', 'Escolha outro dia ou consulte a disponibilidade para uma nova reserva.');
        return;
    }
    ?>
<div class="tabela-wrap"><table>
    <thead><tr><th>Horário</th><th>Atendimento</th><th>Profissional</th><th>Situação</th><th>Valor</th><?php if ($acoes): ?><th>Ações</th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($reservas as $reserva): ?>
        <tr>
            <td class="sem-quebra"><strong><?= h(data_exibida($reserva['inicio_utc'], $fuso, 'H:i')) ?></strong><small>até <?= h(data_exibida($reserva['fim_utc'], $fuso, 'H:i')) ?></small></td>
            <td><strong><?= h($reserva['cliente']) ?></strong><small><?= h($reserva['servicos'] ?? '') ?></small></td>
            <td><?= h($reserva['profissional']) ?><small><?= h($reserva['unidade'] ?? 'Unidade principal') ?></small></td>
            <td><?php selo($reserva['status']); ?></td>
            <td class="sem-quebra"><?= reais($reserva['valor_total']) ?></td>
            <?php if ($acoes): ?><td>
                <?php if ($reserva['status'] === 'CONFIRMADO'): ?>
                    <form method="post" class="acoes-linha">
                        <?= campo_csrf() ?>
                        <input type="hidden" name="acao" value="atendimento">
                        <input type="hidden" name="id" value="<?= (int) $reserva['id'] ?>">
                        <?php if ($reserva['inicio_utc'] <= gmdate('Y-m-d H:i:s')): ?><button class="botao pequeno secundario" name="status" value="CONCLUIDO">Concluir</button><?php endif; ?>
                        <?php if ($podeCancelar && (!$cancelarSoFuturos || $reserva['inicio_utc'] > gmdate('Y-m-d H:i:s'))): ?><button class="botao pequeno perigo" name="status" value="CANCELADO" data-confirmar="Cancelar este atendimento?">Cancelar</button><?php endif; ?>
                    </form>
                <?php endif; ?>
            </td><?php endif; ?>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table></div>
    <?php
}

function filtro_data(DateTimeImmutable $dia, ?string $tela = null, array $locais = [], string $localAtual = ''): void
{
    ?>
<form method="get" class="form-inline">
    <?php if ($tela): ?><input type="hidden" name="tela" value="<?= h($tela) ?>"><?php endif; ?>
    <label>Data<input type="date" name="dia" value="<?= $dia->format('Y-m-d') ?>" required></label>
    <?php if (count($locais) > 1): ?><label>Unidade<?php seletor_local($locais, $localAtual, true); ?></label><?php endif; ?>
    <button class="botao secundario">Consultar</button>
</form>
    <?php
}

function formulario_reserva(array $servicos, array $equipe, string $padraoDia, array $dados, array $horarios, ?int $unidadeId = null, bool $profissionalFixo = false): void
{
    ?>
<form method="post" class="formulario">
    <?= campo_csrf() ?>
    <?php if ($unidadeId !== null): ?><input type="hidden" name="unidade" value="<?= $unidadeId ?>"><?php endif; ?>
    <fieldset>
        <legend>Serviços</legend>
        <div class="escolhas">
            <?php foreach ($servicos as $servico): ?>
                <label class="escolha">
                    <input type="checkbox" name="servicos[]" value="<?= (int) $servico['id'] ?>" <?= is_array($dados['servicos'] ?? null) && in_array((string) $servico['id'], $dados['servicos'], true) ? 'checked' : '' ?>>
                    <span><strong><?= h($servico['nome']) ?></strong><small><?= (int) $servico['duracao_minutos'] ?> min · <?= reais($servico['preco_atual']) ?></small></span>
                </label>
            <?php endforeach; ?>
        </div>
    </fieldset>
    <div class="form-grid">
        <?php if ($profissionalFixo): ?><input type="hidden" name="profissional" value="<?= (int) $equipe[0]['id'] ?>">
        <?php else: ?>
        <label>Profissional<select name="profissional" required><option value="">Selecione</option>
            <?php foreach ($equipe as $profissional): ?><option value="<?= (int) $profissional['id'] ?>" <?= entrada('profissional', $dados) === (string) $profissional['id'] ? 'selected' : '' ?>><?= h($profissional['nome']) ?></option><?php endforeach; ?>
        </select></label>
        <?php endif; ?>
        <label>Data<input type="date" name="dia" min="<?= h($padraoDia) ?>" value="<?= h(entrada('dia', $dados) ?: $padraoDia) ?>" required></label>
    </div>
    <button class="botao secundario" name="acao" value="consultar" formnovalidate>Buscar horários</button>
    <?php if ($horarios): ?>
        <?php opcoes_horarios($horarios); ?>
        <div class="form-grid">
            <label>Nome do cliente<input name="nome" autocomplete="name" maxlength="160" value="<?= h(entrada('nome', $dados)) ?>" data-reserva></label>
            <label>Telefone<input name="telefone" type="tel" autocomplete="tel" maxlength="20" value="<?= h(entrada('telefone', $dados)) ?>" data-reserva></label>
        </div>
        <button class="botao principal" name="acao" value="reservar" data-confirmar-reserva>Confirmar agendamento</button>
    <?php elseif (entrada('acao', $dados) === 'consultar'): ?>
        <p class="aviso" role="status">Nenhum horário disponível para esta seleção. Tente outra data, profissional ou combinação de serviços.</p>
    <?php endif; ?>
</form>
    <?php
}

function opcoes_horarios(array $horarios): void
{
    ?>
        <fieldset>
            <legend>Horários disponíveis</legend>
            <div class="horarios">
            <?php foreach ($horarios as $utc => $periodo): ?>
                <label><input type="radio" name="horario" value="<?= h($utc) ?>" required><span><?= $periodo['inicio']->format('H:i') ?></span></label>
            <?php endforeach; ?>
            </div>
        </fieldset>
    <?php
}

function seletor_local(array $locais, string $atual, bool $todos = false): void
{
    ?>
<select name="unidade">
    <?php if ($todos): ?><option value="">Todas as unidades</option><?php endif; ?>
    <?php foreach ($locais as $local): ?>
        <option value="<?= (int) $local['id'] ?>" <?= (string) $local['id'] === $atual ? 'selected' : '' ?>><?= h($local['nome']) ?><?= $local['ativo'] ? '' : ' (inativa)' ?></option>
    <?php endforeach; ?>
</select>
    <?php
}
