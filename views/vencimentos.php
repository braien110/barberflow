<?php
declare(strict_types=1);

$vencimentos = array_values(assinaturas_para_aviso());
usort($vencimentos, static fn ($a, $b) => $a['fim_vigencia'] <=> $b['fim_vigencia']);
$entrega = array_column(linhas(
    'SELECT email_status,COUNT(*) total FROM avisos_assinatura GROUP BY email_status',
), 'total', 'email_status');
?>
<div class="pilha">
    <div class="metricas metricas-caixa">
        <div class="cartao metrica"><p>Assinaturas em atenção</p><strong><?= count($vencimentos) ?></strong><small>Próximas do prazo ou vencidas</small></div>
        <div class="cartao metrica"><p>E-mails pendentes</p><strong><?= (int) ($entrega['PENDENTE'] ?? 0) + (int) ($entrega['ENVIANDO'] ?? 0) ?></strong><small>Fila de envio</small></div>
        <div class="cartao metrica"><p>E-mails encaminhados</p><strong><?= (int) ($entrega['ENVIADO'] ?? 0) ?></strong><small><?= (int) ($entrega['FALHOU'] ?? 0) ?> com falha</small></div>
    </div>
    <section class="cartao"><div class="cab-cartao"><div><h2>Assinaturas em atenção</h2><p>Vigência exibida no fuso de cada barbearia.</p></div></div>
        <?php if (!$vencimentos): estado_vazio('Nenhuma assinatura no período', 'Os registros aparecem aqui quando entram na faixa de aviso.'); else: ?>
            <div class="tabela-wrap"><table><thead><tr><th>Barbearia</th><th>Vigência até</th><th>Aviso</th></tr></thead><tbody>
            <?php foreach ($vencimentos as $vencimento): ?><tr>
                <td><strong><?= h($vencimento['empresa']) ?></strong></td>
                <td><?= h(data_exibida($vencimento['fim_vigencia'], fuso_empresa($vencimento))) ?></td>
                <td><span class="selo <?= $vencimento['faixa'] === 'VENCIDA' ? 'vermelho' : 'ambar' ?>"><?= h(TITULOS_AVISO[$vencimento['faixa']]) ?></span></td>
            </tr><?php endforeach; ?>
            </tbody></table></div>
        <?php endif; ?>
    </section>
</div>
