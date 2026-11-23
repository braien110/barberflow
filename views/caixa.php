<?php
declare(strict_types=1);

$mes = data_local(entrada('mes', $_GET), $fuso, 'Y-m') ?? $hoje->modify('first day of this month');
$inicio = data_utc($mes);
$fim = data_utc($mes->modify('first day of next month'));
$resumo = linha("SELECT COALESCE(SUM(IF(tipo='ENTRADA',valor,0)),0) entradas, COALESCE(SUM(IF(tipo='SAIDA',valor,0)),0) saidas,
    COALESCE(SUM(IF(tipo='ENTRADA',valor,-valor)),0) saldo
    FROM financeiro_movimentacoes WHERE empresa_id=? AND data_movimentacao_utc>=? AND data_movimentacao_utc<?",
    [$empresaId, $inicio, $fim]);
$movimentos = linhas('SELECT * FROM financeiro_movimentacoes WHERE empresa_id=? AND data_movimentacao_utc>=?
    AND data_movimentacao_utc<? ORDER BY data_movimentacao_utc DESC,id DESC LIMIT 100', [$empresaId, $inicio, $fim]);
$pendentes = atendimento_a_receber($empresaId);
$nonce = $_SESSION['caixa_nonce'] ??= bin2hex(random_bytes(24));
?>
<div class="pilha">
    <div class="metricas metricas-caixa">
        <?php foreach (['entradas' => 'Entradas', 'saidas' => 'Saídas', 'saldo' => 'Saldo do período'] as $chave => $rotulo): ?>
        <div class="cartao metrica"><p><?= h($rotulo) ?></p><strong><?= reais($resumo[$chave]) ?></strong><small><?= $mes->format('m/Y') ?></small></div>
        <?php endforeach; ?>
    </div>
    <div class="duas-colunas">
        <section class="cartao">
            <div class="cab-cartao"><div><h2>Movimentações</h2><p>Últimos 100 lançamentos do mês selecionado.</p></div>
                <form method="get" class="form-inline"><input type="hidden" name="tela" value="caixa"><label>Mês<input type="month" name="mes" value="<?= $mes->format('Y-m') ?>" required></label><button class="botao secundario">Consultar</button></form>
            </div>
            <?php if (!$movimentos): estado_vazio('Caixa sem movimentações', 'Registre as entradas e saídas da barbearia.', '＄');
            else: ?><div class="tabela-wrap"><table><thead><tr><th>Data</th><th>Categoria</th><th>Forma</th><th>Valor</th></tr></thead><tbody>
                <?php foreach ($movimentos as $item): ?><tr>
                    <td class="sem-quebra"><?= h(data_exibida($item['data_movimentacao_utc'], $fuso, 'd/m H:i')) ?></td>
                    <td><strong><?= h($item['categoria']) ?></strong><small><?= h($item['descricao']) ?></small></td>
                    <td><?= h(FORMAS_PAGAMENTO[$item['forma_pagamento']] ?? '—') ?></td>
                    <td class="sem-quebra"><?= $item['tipo'] === 'SAIDA' ? '−' : '+' ?> <?= reais($item['valor']) ?></td>
                </tr><?php endforeach; ?>
            </tbody></table></div><?php endif; ?>
        </section>
        <?php if ($podeEditar): ?>
        <section class="cartao"><div class="cab-cartao"><div><h2>Novo lançamento</h2></div></div>
            <form method="post" class="formulario">
                <?= campo_csrf() ?><input type="hidden" name="acao" value="caixa"><input type="hidden" name="lancamento" value="<?= h($nonce) ?>">
                <div class="form-grid">
                    <label>Tipo<select name="tipo"><option value="ENTRADA">Entrada</option><option value="SAIDA">Saída</option></select></label>
                    <label>Valor em reais<input name="valor" inputmode="decimal" placeholder="0,00" required></label>
                </div>
                <label>Categoria<input name="categoria" maxlength="100" required></label>
                <label>Descrição (opcional)<input name="descricao" maxlength="255"></label>
                <label>Forma de pagamento<select name="forma"><?php foreach (FORMAS_PAGAMENTO as $valor => $forma): ?><option value="<?= h($valor) ?>"><?= h($forma) ?></option><?php endforeach; ?></select></label>
                <button class="botao principal">Registrar lançamento</button>
            </form>
        </section>
        <?php endif; ?>
    </div>
    <section class="cartao">
        <div class="cab-cartao"><div><h2>Atendimentos a receber</h2><p>Até 50 atendimentos concluídos com saldo pendente.</p></div></div>
        <?php if (!$pendentes): estado_vazio('Nenhum recebimento pendente', 'Os atendimentos concluídos com saldo em aberto aparecem aqui.', '＄');
        else: ?><ul class="lista"><?php foreach ($pendentes as $item): ?><li>
            <div><strong><?= h($item['nome']) ?> · <?= reais($item['pendente']) ?></strong><small><?= h(data_exibida($item['inicio_utc'], $fuso)) ?></small></div>
            <?php if ($podeEditar): ?><form method="post" action="<?= GESTOR ?>?tela=caixa" class="form-inline">
                <?= campo_csrf() ?><input type="hidden" name="acao" value="recebimento"><input type="hidden" name="id" value="<?= (int) $item['id'] ?>"><input type="hidden" name="lancamento" value="<?= h($nonce) ?>">
                <label>Forma de pagamento<select name="forma"><?php foreach (FORMAS_PAGAMENTO as $valor => $forma): ?><option value="<?= h($valor) ?>"><?= h($forma) ?></option><?php endforeach; ?></select></label>
                <button class="botao pequeno secundario" data-confirmar="Registrar o recebimento deste atendimento?">Registrar recebimento</button>
            </form><?php endif; ?>
        </li><?php endforeach; ?></ul><?php endif; ?>
    </section>
</div>
