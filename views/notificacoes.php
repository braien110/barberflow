<?php
declare(strict_types=1);

$avisos = linhas('SELECT id,faixa,fim_vigencia,lido_em_utc,criado_em_utc,email_status,email_tentativas FROM avisos_assinatura
    WHERE empresa_id=? AND usuario_id=? ORDER BY lido_em_utc IS NOT NULL,id DESC LIMIT 100', [$empresaId, $usuarioId]);
?>
<section class="cartao">
    <div class="cab-cartao">
        <div><h2>Caixa de entrada</h2><p><?= $naoLidos ?> <?= $naoLidos === 1 ? 'aviso não lido' : 'avisos não lidos' ?></p></div>
        <?php if ($naoLidos): ?>
        <form method="post"><?= campo_csrf() ?><button class="botao secundario" name="acao" value="ler_todos">Marcar todos como lidos</button></form>
        <?php endif; ?>
    </div>
    <?php if (!$avisos): estado_vazio('Sem notificações', 'Os avisos aparecem quando a assinatura estiver perto de vencer.', '◌'); endif; ?>
    <ul class="lista">
        <?php foreach ($avisos as $aviso): ?>
        <li class="<?= $aviso['lido_em_utc'] ? '' : 'notificacao-nova' ?>">
            <div><strong><?= h(TITULOS_AVISO[$aviso['faixa']]) ?></strong>
                <?php if (!$aviso['lido_em_utc']): ?><span class="selo ambar">Novo</span><?php endif; ?>
                <small>Vigência até <?= h(data_exibida($aviso['fim_vigencia'], $fuso)) ?> · Aviso em <?= h(data_exibida($aviso['criado_em_utc'], $fuso, 'd/m/Y')) ?></small>
                <?php if ($aviso['email_status'] === 'ENVIADO'): ?><small>E-mail encaminhado</small>
                <?php elseif ($aviso['email_status'] === 'FALHOU' && (int) $aviso['email_tentativas'] >= 3): ?><small>E-mail não encaminhado</small><?php endif; ?>
            </div>
            <div class="acoes">
                <a class="botao secundario pequeno" href="<?= GESTOR ?>?tela=plano">Meu plano</a>
                <?php if (!$aviso['lido_em_utc']): ?>
                <form method="post"><?= campo_csrf() ?><input type="hidden" name="id" value="<?= (int) $aviso['id'] ?>"><button class="botao secundario pequeno" name="acao" value="ler_aviso">Marcar como lido</button></form>
                <?php endif; ?>
            </div>
        </li>
        <?php endforeach; ?>
    </ul>
</section>
