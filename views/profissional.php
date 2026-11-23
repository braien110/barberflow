<?php
declare(strict_types=1);

if (!$podeEditar && $tela !== 'perfil'): ?>
<p class="aviso neutro">O histórico pode ser consultado. Fale com o gestor para reabrir as operações da agenda.</p>
<?php endif;

if ($tela === 'agenda'):
    $filtro = $filtroLocal !== '' ? (int) $filtroLocal : null;
    $reservas = agendamentos_dia($empresaId, $dia, $profissionalId, $filtro);
    $contagem = array_count_values(array_column($reservas, 'status'));
    $servicos = linhas('SELECT s.id,s.nome,s.preco_atual,s.duracao_minutos FROM servicos s WHERE s.empresa_id=? AND s.ativo=1
        AND (NOT EXISTS (SELECT 1 FROM profissionais_servicos ps WHERE ps.empresa_id=s.empresa_id AND ps.profissional_id=?)
        OR EXISTS (SELECT 1 FROM profissionais_servicos ps WHERE ps.empresa_id=s.empresa_id AND ps.profissional_id=? AND ps.servico_id=s.id)) ORDER BY s.nome',
        [$empresaId, $profissionalId, $profissionalId]);
    ?>
<div class="pilha">
    <section class="cartao chamada-painel"><div><h2><?= h($profissional['nome']) ?></h2><p><?= $dia->format('d/m/Y') ?> · <?= count($locais) ?> <?= count($locais) === 1 ? 'unidade de atendimento' : 'unidades de atendimento' ?></p></div>
        <?php if ($podeEditar && $locais && $servicos): ?><a class="botao principal" href="#nova-reserva">Novo atendimento</a><?php endif; ?>
    </section>
    <div class="metricas metricas-caixa">
        <?php foreach (['CONFIRMADO' => 'Confirmados', 'CONCLUIDO' => 'Concluídos', 'CANCELADO' => 'Cancelados'] as $status => $rotulo): ?>
        <div class="cartao metrica"><p><?= h($rotulo) ?></p><strong><?= $contagem[$status] ?? 0 ?></strong><small><?= $dia->format('d/m/Y') ?></small></div>
        <?php endforeach; ?>
    </div>
    <section class="cartao">
        <div class="cab-cartao"><div><h2>Atendimentos</h2><p>Agenda de <?= $dia->format('d/m/Y') ?></p></div><?php filtro_data($dia, null, $locais, $filtroLocal); ?></div>
        <?php tabela_agenda($reservas, $fuso, $podeEditar, true, true); ?>
    </section>
    <?php if ($podeEditar): ?>
    <section class="cartao" id="nova-reserva">
        <div class="cab-cartao"><div><h2>Novo atendimento</h2>
            <?php if ($localSelecionado): ?><p>Local da reserva: <?= h($localSelecionado['nome']) ?>.</p><?php endif; ?></div>
            <?php if (count($locais) > 1): ?><form method="get" action="<?= PROFISSIONAL ?>#nova-reserva" class="form-inline">
                <input type="hidden" name="dia" value="<?= $dia->format('Y-m-d') ?>">
                <label>Unidade<?php seletor_local($locais, (string) ($localSelecionado['id'] ?? '')); ?></label><button class="botao secundario">Selecionar</button>
            </form><?php endif; ?>
        </div>
        <?php if ($localSelecionado && $servicos): ?>
            <?php $dadosReserva['profissional'] = (string) $profissionalId; ?>
            <?php formulario_reserva($servicos, [$profissional], $hoje->format('Y-m-d'), $dadosReserva, $horarios, (int) $localSelecionado['id'], true); ?>
        <?php else: estado_vazio('Cadastro incompleto para reservas', 'Peça ao gestor para vincular uma unidade e definir serviços disponíveis.'); endif; ?>
    </section>
    <?php endif; ?>
</div>
<?php elseif ($tela === 'disponibilidade'):
    $pausas = linhas('SELECT b.*,u.nome unidade FROM bloqueios_agenda b LEFT JOIN unidades u ON u.empresa_id=b.empresa_id AND u.id=b.unidade_id
        WHERE b.empresa_id=? AND b.profissional_id=? AND b.fim_utc>UTC_TIMESTAMP() ORDER BY b.inicio_utc',
        [$empresaId, $profissionalId]);
    ?>
<div class="duas-colunas">
    <div class="pilha">
        <section class="cartao"><div class="cab-cartao"><div><h2>Unidades de atendimento</h2><p>O gestor define os locais e o expediente de trabalho.</p></div></div>
            <?php if (!$locais) estado_vazio('Sem unidade ativa', 'Peça ao gestor para definir onde você atende.'); ?>
            <ul class="lista"><?php foreach ($locais as $local): ?><li><div><strong><?= h($local['nome']) ?></strong><small><?= h($local['endereco']) ?></small></div><a class="botao pequeno secundario" href="<?= PROFISSIONAL ?>?unidade=<?= (int) $local['id'] ?>">Ver agenda</a></li><?php endforeach; ?></ul>
        </section>
        <section class="cartao"><div class="cab-cartao"><div><h2>Bloqueios da sua agenda</h2></div></div>
            <?php if (!$pausas) estado_vazio('Nenhum bloqueio futuro', 'Adicione pausas ou folgas que afetam seus próximos horários.'); ?>
            <ul class="lista"><?php foreach ($pausas as $pausa): ?>
            <li><div><strong><?= h($pausa['motivo'] ?: 'Indisponível') ?></strong><small><?= h($pausa['unidade'] ?? 'Todas as suas unidades') ?> · <?= h(data_exibida($pausa['inicio_utc'], $fuso)) ?> a <?= h(data_exibida($pausa['fim_utc'], $fuso)) ?></small></div>
                <?php if ($pausa['criado_pelo_profissional'] && $podeEditar): ?>
                <form method="post"><?= campo_csrf() ?><input type="hidden" name="id" value="<?= (int) $pausa['id'] ?>"><button class="botao perigo pequeno" name="acao" value="remover_bloqueio">Remover</button></form>
                <?php else: ?><span class="selo"><?= $pausa['criado_pelo_profissional'] ? 'Pessoal' : 'Gestor' ?></span><?php endif; ?>
            </li><?php endforeach; ?></ul>
        </section>
    </div>
    <?php if ($podeEditar): ?>
    <section class="cartao"><div class="cab-cartao"><div><h2>Bloquear meu horário</h2><p>O bloqueio vale para seus atendimentos em todas as unidades.</p></div></div>
        <form method="post" class="formulario"><?= campo_csrf() ?>
            <label>Início<input name="inicio" type="datetime-local" required></label>
            <label>Fim<input name="fim" type="datetime-local" required></label>
            <label>Motivo (opcional)<input name="motivo" maxlength="255"></label>
            <button class="botao principal" name="acao" value="bloqueio">Salvar bloqueio</button>
        </form>
    </section>
    <?php endif; ?>
</div>
<?php elseif ($tela === 'comissoes'):
    $mes = data_local(entrada('mes', $_GET), $fuso, 'Y-m') ?? $hoje->modify('first day of this month');
    $comissoes = comissoes_profissional($empresaId, $profissionalId, $mes);
    ?>
<div class="pilha">
    <div class="metricas metricas-caixa">
        <div class="cartao metrica"><p>Minha comissão calculada</p><strong><?= reais(array_sum(array_column($comissoes, 'comissao'))) ?></strong><small><?= $mes->format('m/Y') ?></small></div>
        <div class="cartao metrica"><p>Valor recebido no caixa</p><strong><?= reais(array_sum(array_column($comissoes, 'recebido'))) ?></strong><small>Seus atendimentos</small></div>
        <div class="cartao metrica"><p>Atendimentos com pagamento</p><strong><?= count($comissoes) ?></strong><small><?= $mes->format('m/Y') ?></small></div>
    </div>
    <section class="cartao">
        <div class="cab-cartao">
            <div><h2>Comissões por atendimento</h2><p>O valor mostra a comissão sobre o pagamento registrado no caixa.</p></div>
            <form method="get" class="form-inline"><input type="hidden" name="tela" value="comissoes"><label>Mês<input type="month" name="mes" value="<?= $mes->format('Y-m') ?>" required></label><button class="botao secundario">Consultar</button></form>
        </div>
        <?php if (!$comissoes): estado_vazio('Nenhum recebimento neste mês', 'As comissões aparecem depois que a barbearia registra os pagamentos.', '＄');
        else: ?>
        <div class="tabela-wrap"><table><thead><tr><th>Atendimento</th><th>Unidade</th><th>Recebido</th><th>Comissão</th></tr></thead><tbody>
        <?php foreach ($comissoes as $item): ?><tr>
            <td><strong><?= h($item['cliente']) ?></strong><small><?= h(data_exibida($item['ultimo_pagamento'], $fuso, 'd/m/Y')) ?></small></td>
            <td><?= h($item['unidade'] ?? 'Unidade principal') ?></td><td class="sem-quebra"><?= reais($item['recebido']) ?></td>
            <td class="sem-quebra"><strong><?= reais($item['comissao']) ?></strong><small><?= number_format((float) $item['taxa'], 2, ',', '.') ?>%<?= $item['estimativa'] ? ' · taxa atual' : '' ?></small></td>
        </tr><?php endforeach; ?>
        </tbody></table></div>
        <?php endif; ?>
    </section>
</div>
<?php else: ?>
<div class="duas-colunas">
    <section class="cartao"><div class="cab-cartao"><div><h2>Dados pessoais</h2><p><?= h($_SESSION['usuario']['email']) ?></p></div></div>
        <form method="post" class="formulario"><?= campo_csrf() ?>
            <label>Nome<input name="nome" maxlength="160" value="<?= h($profissional['nome']) ?>" required></label>
            <label>Telefone<input name="telefone" type="tel" maxlength="20" value="<?= h($profissional['telefone']) ?>"></label>
            <button class="botao principal" name="acao" value="perfil">Salvar perfil</button>
        </form>
    </section>
    <section class="cartao"><div class="cab-cartao"><div><h2>Alterar senha</h2><p>Use pelo menos 12 caracteres.</p></div></div>
        <form method="post" class="formulario"><?= campo_csrf() ?>
            <label>Senha atual<input name="senha_atual" type="password" autocomplete="current-password" required></label>
            <label>Nova senha<input name="senha" type="password" minlength="12" maxlength="72" autocomplete="new-password" required></label>
            <label>Confirme a nova senha<input name="confirmar_senha" type="password" minlength="12" maxlength="72" autocomplete="new-password" required></label>
            <button class="botao principal" name="acao" value="senha">Alterar senha</button>
        </form>
    </section>
</div>
<?php endif; ?>
