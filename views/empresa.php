<?php
declare(strict_types=1);

if ($tela === 'inicio'):
    $reservas = agendamentos_dia($empresaId, $hoje);
    $agendaHoje = count(array_filter($reservas, static fn ($r) => in_array($r['status'], ['CONFIRMADO', 'CONCLUIDO'], true)));
    $totalClientes = (int) linha('SELECT COUNT(*) total FROM clientes WHERE empresa_id=?', [$empresaId])['total'];
    $totalServicos = (int) linha('SELECT COUNT(*) total FROM servicos WHERE empresa_id=? AND ativo=1', [$empresaId])['total'];
    $volume = linhas("SELECT inicio_utc FROM agendamentos WHERE empresa_id=? AND inicio_utc>=? AND inicio_utc<?
        AND status IN ('CONFIRMADO','CONCLUIDO')", [$empresaId, data_utc($hoje), data_utc($hoje->modify('+7 days'))]);
    $quantidades = array_count_values(array_map(static fn ($item) => data_exibida($item['inicio_utc'], $fuso, 'Y-m-d'), $volume));
    $pico = max([1, ...array_values($quantidades)]);
    $temTurno = linha('SELECT id FROM horarios_funcionamento WHERE empresa_id=? AND ativo=1 LIMIT 1', [$empresaId]);
    ?>
<div class="pilha">
    <section class="cartao chamada-painel">
        <div><h2>Seu dia, <?= h(explode(' ', $_SESSION['usuario']['nome'])[0]) ?></h2><p><?= DIAS_SEMANA[(int) $hoje->format('w')] ?>, <?= $hoje->format('d/m/Y') ?></p></div>
        <a class="botao principal" href="<?= GESTOR ?>?tela=agenda<?= $podeEditar ? '#nova-reserva' : '' ?>"><?= $podeEditar ? 'Novo agendamento' : 'Consultar agenda' ?></a>
    </section>
    <div class="metricas">
        <?php foreach ([['▦', 'Atendimentos hoje', $agendaHoje], ['◎', 'Clientes cadastrados', $totalClientes], ['♙', 'Profissionais ativos', $totalEquipe], ['✂', 'Serviços disponíveis', $totalServicos]] as [$icone, $rotulo, $total]): ?>
        <div class="cartao metrica"><span class="icone-cartao" aria-hidden="true"><?= h($icone) ?></span><p><?= h($rotulo) ?></p><strong><?= $total ?></strong></div>
        <?php endforeach; ?>
    </div>
    <div class="duas-colunas">
        <section class="cartao">
            <div class="cab-cartao"><div><h2>Agenda de hoje</h2><p>Atendimentos de <?= $hoje->format('d/m') ?>.</p></div><a class="botao secundario pequeno" href="<?= GESTOR ?>?tela=agenda">Ver agenda</a></div>
            <?php tabela_agenda($reservas, $fuso); ?>
        </section>
        <div class="pilha">
            <section class="cartao"><div class="cab-cartao"><div><h2>Próximos 7 dias</h2><p>Confirmados e concluídos.</p></div></div>
                <ol class="grafico" aria-label="Atendimentos por dia">
                <?php for ($i = 0; $i < 7; ++$i):
                    $data = $hoje->modify("+$i days");
                    $total = $quantidades[$data->format('Y-m-d')] ?? 0;
                    ?>
                    <li><strong><?= $total ?></strong><div class="grafico-trilho" aria-hidden="true"><span style="height:<?= (int) round($total * 100 / $pico) ?>%"></span></div><span><?= $data->format('d/m') ?></span></li>
                <?php endfor; ?>
                </ol>
            </section>
            <section class="cartao">
                <div class="cab-cartao"><div><h2>Seu plano</h2><p><?= h($assinatura['nome'] ?? 'Sem assinatura ativa') ?></p></div><?php selo($assinatura['status'] ?? ''); ?></div>
                <p><strong><?= $totalEquipe ?><?= $limite ? ' de ' . $limite : '' ?></strong> profissionais ativos</p>
                <?php if ($limite): ?><progress max="<?= $limite ?>" value="<?= $totalEquipe ?>" aria-label="Vagas utilizadas"></progress><?php endif; ?>
                <p><a href="<?= GESTOR ?>?tela=plano">Ver assinatura</a></p>
            </section>
        </div>
    </div>
    <?php if ($podeEditar && (!$totalEquipe || !$totalServicos || !$temTurno)): ?>
    <section class="cartao"><div class="cab-cartao"><div><h2>Preparar reservas online</h2><p>Configure os itens pendentes para publicar horários no portal.</p></div></div>
        <div class="acoes"><?php if (!$totalEquipe): ?><a class="botao secundario" href="<?= GESTOR ?>?tela=equipe">Cadastrar profissional</a><?php endif; ?>
        <?php if (!$totalServicos): ?><a class="botao secundario" href="<?= GESTOR ?>?tela=servicos">Cadastrar serviço</a><?php endif; ?>
        <?php if (!$temTurno): ?><a class="botao secundario" href="<?= GESTOR ?>?tela=horarios">Definir expediente</a><?php endif; ?></div>
    </section>
    <?php endif; ?>
</div>
<?php elseif ($tela === 'unidades'): require __DIR__ . '/unidades.php'; ?>
<?php elseif ($tela === 'avisos'): require __DIR__ . '/notificacoes.php'; ?>
<?php elseif ($tela === 'agenda'):
    $servicos = linhas('SELECT * FROM servicos WHERE empresa_id=? AND ativo=1 ORDER BY nome', [$empresaId]);
    $equipe = $localFormulario['ativo'] ? equipe_local($empresaId, (int) $localFormulario['id'] ?: null) : [];
    ?>
<div class="pilha">
    <section class="cartao"><div class="cab-cartao"><div><h2>Agenda diária</h2><p><?= DIAS_SEMANA[(int) $dia->format('w')] ?>, <?= $dia->format('d/m/Y') ?></p></div><?php filtro_data($dia, 'agenda', $locais, $filtroLocal); ?></div>
        <?php tabela_agenda(agendamentos_dia($empresaId, $dia, null, $unidadeAgenda), $fuso, $podeEditar); ?>
    </section>
    <?php if ($podeEditar): ?>
    <section class="cartao" id="nova-reserva"><div class="cab-cartao"><div><h2>Novo agendamento</h2><p>Unidade selecionada para a reserva: <?= h($localFormulario['nome']) ?>.</p></div>
        <?php if (count($locaisAtivos) > 1): ?><form method="get" class="form-inline" action="<?= GESTOR ?>#nova-reserva">
            <input type="hidden" name="tela" value="agenda"><input type="hidden" name="dia" value="<?= $dia->format('Y-m-d') ?>">
            <label>Unidade<?php seletor_local($locaisAtivos, (string) $localFormulario['id']); ?></label><button class="botao secundario">Selecionar</button>
        </form><?php endif; ?>
    </div>
        <?php if ($servicos && $equipe): ?>
            <?php formulario_reserva($servicos, $equipe, $hoje->format('Y-m-d'), $dadosReserva, $horarios, (int) $localFormulario['id']); ?>
        <?php else: ?>
            <?php estado_vazio('Complete o cadastro da barbearia', 'Adicione pelo menos um profissional e um serviço para agendar.'); ?>
        <?php endif; ?>
    </section>
    <?php endif; ?>
</div>
<?php elseif ($tela === 'clientes'):
    $busca = mb_substr(entrada('busca', $_GET), 0, 160);
    $padrao = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $busca) . '%';
    $clientes = linhas("SELECT c.*, (SELECT COUNT(*) FROM agendamentos a WHERE a.empresa_id=c.empresa_id AND a.cliente_id=c.id AND a.status='CONCLUIDO') visitas,
        (SELECT MAX(a.inicio_utc) FROM agendamentos a WHERE a.empresa_id=c.empresa_id AND a.cliente_id=c.id AND a.status='CONCLUIDO') ultima
        FROM clientes c WHERE c.empresa_id=? AND (nome LIKE ? ESCAPE '!' OR telefone_e164 LIKE ? ESCAPE '!') ORDER BY nome,id LIMIT 100",
        [$empresaId, $padrao, $padrao]);
    ?>
<section class="cartao"><div class="cab-cartao"><div><h2>Carteira de clientes</h2><p>Até 100 registros por busca.</p></div>
    <form class="form-inline"><input type="hidden" name="tela" value="clientes"><label>Nome ou telefone<input name="busca" type="search" maxlength="160" value="<?= h($busca) ?>"></label><button class="botao secundario">Buscar</button></form></div>
    <?php if ($clientes): ?><div class="tabela-wrap"><table><thead><tr><th>Cliente</th><th>Telefone</th><th>Visitas concluídas</th><th>Última visita</th></tr></thead><tbody>
        <?php foreach ($clientes as $cliente): ?><tr><td><strong><?= h($cliente['nome']) ?></strong></td><td><?= h($cliente['telefone_e164']) ?></td><td><?= (int) $cliente['visitas'] ?></td><td><?= $cliente['ultima'] ? h(data_exibida($cliente['ultima'], $fuso, 'd/m/Y')) : '—' ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php else: estado_vazio('Nenhum cliente encontrado', 'Os contatos são cadastrados ao criar o primeiro agendamento.', '◎'); endif; ?>
</section>
<?php elseif ($tela === 'equipe'):
    $equipe = linhas("SELECT p.*,u.email FROM profissionais p LEFT JOIN usuarios u ON u.empresa_id=p.empresa_id AND u.id=p.usuario_id
        WHERE p.empresa_id=? ORDER BY p.ativo DESC,p.nome", [$empresaId]);
    $servicos = linhas('SELECT id,nome,ativo FROM servicos WHERE empresa_id=? ORDER BY ativo DESC,nome', [$empresaId]);
    $vinculos = [];
    foreach (linhas('SELECT profissional_id,servico_id FROM profissionais_servicos WHERE empresa_id=?', [$empresaId]) as $vinculo) {
        $vinculos[$vinculo['profissional_id']][] = (int) $vinculo['servico_id'];
    }
    ?>
<div class="duas-colunas">
    <section class="cartao">
        <div class="cab-cartao"><div><h2>Profissionais</h2><p><?= $totalEquipe ?><?= $limite ? ' de ' . $limite : '' ?> vagas ocupadas.</p></div></div>
        <?php if (!$equipe) estado_vazio('Equipe ainda vazia', 'Cadastre o primeiro profissional para receber agendamentos.', '♙'); ?>
        <ul class="lista">
        <?php foreach ($equipe as $profissional): ?>
            <li><details><summary><strong><?= h($profissional['nome']) ?></strong> <?php selo($profissional['ativo'] ? 'ATIVO' : 'INATIVO'); ?></summary>
                <p class="legenda"><?= h($profissional['email'] ?? 'Sem acesso individual') ?><?= $profissional['comissao_percentual'] !== null ? ' · Comissão ' . h($profissional['comissao_percentual']) . '%' : '' ?></p>
                <?php if ($podeEditar): ?>
                <form method="post" class="formulario">
                    <?= campo_csrf() ?><input type="hidden" name="acao" value="profissional"><input type="hidden" name="id" value="<?= (int) $profissional['id'] ?>">
                    <div class="form-grid"><label>Nome<input name="nome" maxlength="160" required value="<?= h($profissional['nome']) ?>"></label><label>Telefone<input name="telefone" type="tel" maxlength="20" value="<?= h($profissional['telefone']) ?>"></label></div>
                    <label>Comissão (%)<input name="comissao" type="number" min="0" max="100" step="0.01" value="<?= h($profissional['comissao_percentual']) ?>"></label>
                    <?php if (!$profissional['usuario_id']): ?><details><summary>Habilitar acesso ao painel</summary><div class="form-grid"><label>E-mail<input name="email" type="email" maxlength="190"></label><label>Senha inicial<input name="senha" type="password" autocomplete="new-password" minlength="12" maxlength="72"></label></div></details><?php endif; ?>
                    <button class="botao secundario">Salvar profissional</button>
                </form>
                <?php if ($servicos): ?>
                <hr class="divisor">
                <form method="post" class="formulario">
                    <?= campo_csrf() ?><input type="hidden" name="acao" value="profissional_servicos"><input type="hidden" name="id" value="<?= (int) $profissional['id'] ?>">
                    <fieldset><legend>Serviços habilitados</legend><p class="legenda">Deixe a seleção vazia para habilitar todos os serviços ativos.</p>
                    <div class="escolhas"><?php foreach ($servicos as $servico): ?><label class="escolha"><input type="checkbox" name="servicos[]" value="<?= (int) $servico['id'] ?>" <?= in_array((int) $servico['id'], $vinculos[$profissional['id']] ?? [], true) ? 'checked' : '' ?>><span><?= h($servico['nome']) ?><?= $servico['ativo'] ? '' : ' (inativo)' ?></span></label><?php endforeach; ?></div></fieldset>
                    <button class="botao secundario">Salvar serviços</button>
                </form>
                <?php endif; ?>
                <hr class="divisor">
                <form method="post"><?= campo_csrf() ?><input type="hidden" name="acao" value="profissional_estado"><input type="hidden" name="id" value="<?= (int) $profissional['id'] ?>">
                    <button class="botao pequeno <?= $profissional['ativo'] ? 'perigo' : 'secundario' ?>" name="estado" value="<?= $profissional['ativo'] ? '0' : '1' ?>"><?= $profissional['ativo'] ? 'Desativar profissional' : 'Reativar profissional' ?></button>
                </form>
                <?php endif; ?>
            </details></li>
        <?php endforeach; ?>
        </ul>
    </section>
    <?php if ($podeEditar): ?>
    <section class="cartao"><div class="cab-cartao"><div><h2>Novo profissional</h2><p>O cadastro ativo ocupa uma vaga do plano.</p></div></div>
        <?php if ($totalEquipe >= $limite): ?><p class="aviso neutro">Todas as vagas estão ocupadas.</p><a class="botao secundario" href="<?= GESTOR ?>?tela=plano">Ver meu plano</a><?php else: ?>
        <form method="post" class="formulario"><?= campo_csrf() ?><input type="hidden" name="acao" value="profissional">
            <label>Nome<input name="nome" maxlength="160" required></label>
            <label>Telefone (opcional)<input name="telefone" type="tel" maxlength="20"></label>
            <label>Comissão (%)<input name="comissao" type="number" min="0" max="100" step="0.01" placeholder="0"></label>
            <details><summary>Habilitar acesso ao painel</summary><div class="pilha"><label>E-mail<input name="email" maxlength="190" type="email"></label><label>Senha inicial<input name="senha" type="password" autocomplete="new-password" minlength="12" maxlength="72"></label></div></details>
            <button class="botao principal">Adicionar profissional</button>
        </form><?php endif; ?>
    </section>
    <?php endif; ?>
</div>
<?php elseif ($tela === 'servicos'):
    $servicos = linhas('SELECT * FROM servicos WHERE empresa_id=? ORDER BY ativo DESC,nome', [$empresaId]);
    ?>
<div class="duas-colunas">
    <section class="cartao"><div class="cab-cartao"><div><h2>Catálogo</h2><p><?= count($servicos) ?> serviços cadastrados.</p></div></div>
        <?php if (!$servicos) estado_vazio('Catálogo ainda vazio', 'Cadastre os serviços que os clientes podem agendar.', '✂'); ?>
        <ul class="lista"><?php foreach ($servicos as $servico): ?><li><details>
            <summary><strong><?= h($servico['nome']) ?></strong> <?php selo($servico['ativo'] ? 'ATIVO' : 'INATIVO'); ?></summary>
            <p class="legenda"><?= reais($servico['preco_atual']) ?> · <?= (int) $servico['duracao_minutos'] ?> min</p>
            <?php if ($podeEditar): ?>
            <form method="post" class="formulario"><?= campo_csrf() ?><input type="hidden" name="acao" value="servico"><input type="hidden" name="id" value="<?= (int) $servico['id'] ?>">
                <label>Nome<input name="nome" maxlength="160" required value="<?= h($servico['nome']) ?>"></label>
                <div class="form-grid"><label>Preço em reais<input name="preco" inputmode="decimal" required value="<?= h($servico['preco_atual']) ?>"></label><label>Duração em minutos<input name="duracao" type="number" min="1" max="1440" required value="<?= (int) $servico['duracao_minutos'] ?>"></label></div>
                <label>Descrição<textarea name="descricao" maxlength="1000"><?= h($servico['descricao']) ?></textarea></label>
                <button class="botao secundario">Salvar serviço</button>
            </form>
            <hr class="divisor">
            <form method="post"><?= campo_csrf() ?><input type="hidden" name="acao" value="servico_estado"><input type="hidden" name="id" value="<?= (int) $servico['id'] ?>">
                <button class="botao pequeno <?= $servico['ativo'] ? 'perigo' : 'secundario' ?>" name="estado" value="<?= $servico['ativo'] ? '0' : '1' ?>"><?= $servico['ativo'] ? 'Desativar serviço' : 'Reativar serviço' ?></button>
            </form>
            <?php endif; ?>
        </details></li><?php endforeach; ?></ul>
    </section>
    <?php if ($podeEditar): ?>
    <section class="cartao"><div class="cab-cartao"><div><h2>Novo serviço</h2></div></div>
        <form method="post" class="formulario"><?= campo_csrf() ?><input type="hidden" name="acao" value="servico">
            <label>Nome<input name="nome" maxlength="160" required></label>
            <div class="form-grid"><label>Preço em reais<input name="preco" inputmode="decimal" placeholder="0,00" required></label><label>Duração em minutos<input name="duracao" type="number" min="1" max="1440" required></label></div>
            <label>Descrição (opcional)<textarea name="descricao" maxlength="1000"></textarea></label>
            <button class="botao principal">Adicionar serviço</button>
        </form>
    </section>
    <?php endif; ?>
</div>
<?php elseif ($tela === 'horarios'):
    $unidadeHorario = $localHorario ?: null;
    $equipe = equipe_local($empresaId, $unidadeHorario);
    $turnos = linhas("SELECT h.id,h.dia_semana,h.inicio_local,h.fim_local,'empresa' escopo,'Toda a unidade' nome FROM horarios_funcionamento h WHERE empresa_id=? AND unidade_id <=> ? AND ativo=1
        UNION ALL SELECT h.id,h.dia_semana,h.inicio_local,h.fim_local,'profissional',p.nome
        FROM horarios_profissionais h JOIN profissionais p ON p.empresa_id=h.empresa_id AND p.id=h.profissional_id
        WHERE h.empresa_id=? AND h.unidade_id <=> ? AND h.ativo=1 ORDER BY escopo,nome,dia_semana,inicio_local", [$empresaId, $unidadeHorario, $empresaId, $unidadeHorario]);
    $bloqueios = linhas("SELECT b.*,p.nome FROM bloqueios_agenda b LEFT JOIN profissionais p ON p.empresa_id=b.empresa_id AND p.id=b.profissional_id
        WHERE b.empresa_id=? AND (b.unidade_id <=> ? OR (b.unidade_id IS NULL AND b.profissional_id IS NOT NULL))
        AND b.fim_utc>? ORDER BY b.inicio_utc", [$empresaId, $unidadeHorario, $agora]);
    ?>
<?php if (count($locaisAtivos) > 1): ?>
<form class="cartao form-inline filtro-local" method="get"><input type="hidden" name="tela" value="horarios">
    <label>Unidade<?php seletor_local($locaisAtivos, (string) $localHorario); ?></label><button class="botao secundario">Ver expediente</button>
</form>
<?php endif; ?>
<div class="duas-colunas">
    <div class="pilha">
        <section class="cartao"><div class="cab-cartao"><div><h2>Expediente semanal</h2><p><?= h($locaisPorId[$localHorario]['nome']) ?> · <?= h($empresa['timezone']) ?></p></div></div>
            <?php if (!$turnos) estado_vazio('Nenhum expediente configurado', 'Adicione o horário geral para disponibilizar reservas.'); ?>
            <ul class="lista"><?php foreach ($turnos as $turno): ?><li><div><strong><?= DIAS_SEMANA[(int) $turno['dia_semana']] ?> · <?= h(substr($turno['inicio_local'], 0, 5)) ?>–<?= h(substr($turno['fim_local'], 0, 5)) ?></strong><small><?= h($turno['nome']) ?></small></div>
                <?php if ($podeEditar): ?><form method="post"><?= campo_csrf() ?><input type="hidden" name="acao" value="remover_turno"><input type="hidden" name="id" value="<?= (int) $turno['id'] ?>"><input type="hidden" name="escopo" value="<?= h($turno['escopo']) ?>"><button class="botao pequeno perigo" data-confirmar="Remover este turno?">Remover</button></form><?php endif; ?>
            </li><?php endforeach; ?></ul>
        </section>
        <section class="cartao"><div class="cab-cartao"><div><h2>Próximos bloqueios</h2></div></div>
            <?php if (!$bloqueios) estado_vazio('Nenhum bloqueio futuro', 'Use bloqueios para fechar a agenda em feriados, folgas ou períodos específicos.'); ?>
            <ul class="lista"><?php foreach ($bloqueios as $bloqueio): ?><li><div><strong><?= h($bloqueio['motivo'] ?: 'Agenda indisponível') ?></strong><small><?= h($bloqueio['nome'] ?? 'Toda a unidade') ?><?= !$bloqueio['unidade_id'] && $bloqueio['profissional_id'] ? ' · todas as unidades' : '' ?> · <?= h(data_exibida($bloqueio['inicio_utc'], $fuso)) ?> a <?= h(data_exibida($bloqueio['fim_utc'], $fuso)) ?></small></div>
                <?php if ($podeEditar): ?><form method="post"><?= campo_csrf() ?><input type="hidden" name="acao" value="remover_bloqueio"><input type="hidden" name="id" value="<?= (int) $bloqueio['id'] ?>"><button class="botao pequeno perigo" data-confirmar="Remover este bloqueio?">Remover</button></form><?php endif; ?>
            </li><?php endforeach; ?></ul>
        </section>
    </div>
    <?php if ($podeEditar): ?>
    <div class="pilha">
        <section class="cartao"><div class="cab-cartao"><div><h2>Adicionar turno</h2><p>Profissionais sem expediente próprio seguem o horário geral.</p></div></div>
            <form method="post" class="formulario"><?= campo_csrf() ?><input type="hidden" name="acao" value="turno"><input type="hidden" name="unidade" value="<?= $localHorario ?>">
                <label>Aplicar a<select name="profissional"><option value="">Toda a unidade</option><?php foreach ($equipe as $p): ?><option value="<?= (int) $p['id'] ?>"><?= h($p['nome']) ?></option><?php endforeach; ?></select></label>
                <fieldset><legend>Dias da semana</legend><div class="dias-form"><?php foreach (DIAS_SEMANA as $i => $nome): ?><label class="escolha"><input type="checkbox" name="dias[]" value="<?= $i ?>"><?= h($nome) ?></label><?php endforeach; ?></div></fieldset>
                <div class="form-grid"><label>Início<input type="time" name="inicio" required></label><label>Fim<input type="time" name="fim" required></label></div>
                <button class="botao principal">Salvar turno</button>
            </form>
        </section>
        <section class="cartao"><div class="cab-cartao"><div><h2>Bloquear agenda</h2></div></div>
            <form method="post" class="formulario"><?= campo_csrf() ?><input type="hidden" name="acao" value="bloqueio"><input type="hidden" name="unidade" value="<?= $localHorario ?>">
                <label>Aplicar a<select name="profissional"><option value="">Toda a unidade</option><?php foreach ($equipe as $p): ?><option value="<?= (int) $p['id'] ?>"><?= h($p['nome']) ?></option><?php endforeach; ?></select></label>
                <label>Início<input name="inicio" type="datetime-local" required></label><label>Fim<input name="fim" type="datetime-local" required></label>
                <label>Motivo (opcional)<input name="motivo" maxlength="255"></label>
                <button class="botao principal">Salvar bloqueio</button>
            </form>
        </section>
    </div>
    <?php endif; ?>
</div>
<?php elseif ($tela === 'caixa'): require __DIR__ . '/caixa.php'; ?>
<?php elseif ($tela === 'plano'): ?>
<section class="cartao pilha"><div class="cab-cartao"><div><h2><?= h($assinatura['nome'] ?? 'Sem assinatura ativa') ?></h2><p><?= $assinatura ? 'Vigente até ' . h(data_exibida($assinatura['fim_vigencia'], $fuso, 'd/m/Y')) : 'Consulte os planos para retomar as operações.' ?></p></div><?php selo($assinatura['status'] ?? ''); ?></div>
    <p><strong><?= $totalEquipe ?><?= $limite ? ' de ' . $limite : '' ?></strong> profissionais ativos</p>
    <?php if ($limite): ?><progress value="<?= $totalEquipe ?>" max="<?= $limite ?>" aria-label="Vagas utilizadas"></progress><?php endif; ?>
    <div><a class="botao principal" href="<?= BASE ?>#planos">Ver planos e falar com o comercial</a></div>
</section>
<?php elseif ($tela === 'configuracoes'): ?>
<div class="duas-colunas">
    <section class="cartao"><div class="cab-cartao"><div><h2>Dados da barbearia</h2><p>O nome e o contato aparecem no seu portal de reservas.</p></div></div>
        <?php if ($podeEditar): ?>
        <form method="post" class="formulario"><?= campo_csrf() ?><input type="hidden" name="acao" value="empresa">
            <label>Nome<input name="nome" maxlength="160" value="<?= h($empresa['nome']) ?>" required></label>
            <label>WhatsApp (opcional)<input name="telefone" type="tel" maxlength="20" value="<?= h($empresa['telefone_whatsapp']) ?>"></label>
            <button class="botao principal">Salvar alterações</button>
        </form>
        <?php else: ?><p><?= h($empresa['nome']) ?></p><p><?= h($empresa['telefone_whatsapp']) ?></p><?php endif; ?>
    </section>
    <section class="cartao pilha"><div class="cab-cartao"><div><h2>Portal de reservas</h2><p>Compartilhe o endereço com seus clientes.</p></div></div>
        <p><a href="<?= h($portal) ?>"><?= h($portal) ?></a></p>
    </section>
</div>
<?php endif; ?>
