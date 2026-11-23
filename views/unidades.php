<?php
declare(strict_types=1);

$equipe = linhas('SELECT id,nome,atende_principal FROM profissionais WHERE empresa_id=? AND ativo=1 ORDER BY nome', [$empresaId]);
$equipesLocais = [];
foreach (linhas('SELECT unidade_id,profissional_id FROM unidades_profissionais WHERE empresa_id=?', [$empresaId]) as $vinculo) {
    $equipesLocais[$vinculo['unidade_id']][] = (int) $vinculo['profissional_id'];
}
$agendados = array_column(linhas("SELECT COALESCE(unidade_id,0) local_id,COUNT(*) total FROM agendamentos
    WHERE empresa_id=? AND inicio_utc>=UTC_TIMESTAMP() AND status='CONFIRMADO' GROUP BY unidade_id", [$empresaId]), 'total', 'local_id');
?>
<div class="duas-colunas">
    <div class="pilha">
        <?php foreach ($locais as $local):
            $id = (int) $local['id'];
            $membros = array_values(array_filter($equipe, static fn ($p) => $id
                ? in_array((int) $p['id'], $equipesLocais[$id] ?? [], true) : (bool) $p['atende_principal']));
            ?>
        <section class="cartao pilha">
            <div class="cab-cartao"><div><h2><?= h($local['nome']) ?></h2><p><?= h($local['endereco'] ?: 'Endereço ainda não cadastrado') ?></p></div><span class="selo <?= $local['ativo'] ? 'verde' : '' ?>"><?= $local['ativo'] ? 'Ativa' : 'Inativa' ?></span></div>
            <?php $totalAgendados = (int) ($agendados[$id] ?? 0); ?>
            <div class="indicadores-local">
                <span><strong><?= count($membros) ?></strong> <?= count($membros) === 1 ? 'profissional' : 'profissionais' ?></span>
                <span><strong><?= $totalAgendados ?></strong> <?= $totalAgendados === 1 ? 'reserva futura' : 'reservas futuras' ?></span>
            </div>
            <div class="acoes">
                <a class="botao secundario pequeno" href="<?= GESTOR ?>?tela=agenda&amp;unidade=<?= $id ?>">Ver agenda</a>
                <?php if ($local['ativo'] && $empresa['status'] === 'ATIVA'): ?>
                <a class="botao secundario pequeno" href="<?= h(portal_local($empresa, $local['slug'])) ?>">Abrir portal</a>
                <a class="botao secundario pequeno" href="<?= GESTOR ?>?tela=horarios&amp;unidade=<?= $id ?>">Expediente</a>
                <?php endif; ?>
            </div>
            <?php if ($podeEditar): ?>
            <details><summary>Editar dados da unidade</summary>
                <form method="post" class="formulario">
                    <?= campo_csrf() ?><input type="hidden" name="acao" value="<?= $id ? 'unidade' : 'local_principal' ?>"><input type="hidden" name="unidade" value="<?= $id ?>">
                    <?php if ($id): ?><label>Nome<input name="nome" value="<?= h($local['nome']) ?>" maxlength="160" required></label><?php endif; ?>
                    <label>Endereço<input name="endereco" value="<?= h($local['endereco']) ?>" maxlength="255"></label>
                    <label>WhatsApp<input name="telefone" type="tel" value="<?= h($id ? $local['telefone'] : $empresa['telefone_whatsapp']) ?>" maxlength="20"></label>
                    <?php if (!$id): ?>
                    <label>Intervalo entre unidades em minutos<input type="number" name="intervalo" min="0" max="120" value="<?= (int) $empresa['intervalo_unidades_minutos'] ?>" required></label>
                    <p class="legenda">A agenda reserva esse tempo quando o mesmo profissional precisa se deslocar entre dois locais.</p>
                    <?php endif; ?>
                    <button class="botao secundario">Salvar dados</button>
                </form>
            </details>
            <?php if ($local['ativo']): ?>
            <details><summary>Distribuir equipe</summary>
                <form method="post" class="formulario">
                    <?= campo_csrf() ?><input type="hidden" name="acao" value="unidade_equipe"><input type="hidden" name="unidade" value="<?= $id ?>">
                    <fieldset><legend>Profissionais desta unidade</legend><div class="escolhas">
                        <?php foreach ($equipe as $p): ?><label class="escolha"><input type="checkbox" name="equipe[]" value="<?= (int) $p['id'] ?>" <?= in_array($p['id'], array_column($membros, 'id'), true) ? 'checked' : '' ?>><span><?= h($p['nome']) ?></span></label><?php endforeach; ?>
                    </div></fieldset>
                    <?php if ($equipe): ?><button class="botao secundario">Salvar equipe</button>
                    <?php else: ?><p><a href="<?= GESTOR ?>?tela=equipe">Cadastre um profissional</a> para distribuir a equipe.</p><?php endif; ?>
                </form>
            </details>
            <?php endif; ?>
            <?php if ($id): ?>
            <form method="post">
                <?= campo_csrf() ?><input type="hidden" name="acao" value="unidade_estado"><input type="hidden" name="unidade" value="<?= $id ?>">
                <button class="botao pequeno <?= $local['ativo'] ? 'perigo' : 'secundario' ?>" name="estado" value="<?= $local['ativo'] ? '0' : '1' ?>"><?= $local['ativo'] ? 'Desativar unidade' : 'Reativar unidade' ?></button>
            </form>
            <?php endif; endif; ?>
        </section>
        <?php endforeach; ?>
    </div>
    <?php if ($podeEditar): ?>
    <section class="cartao">
        <div class="cab-cartao"><div><h2>Nova filial</h2><p>Cadastre o endereço e configure a equipe e o expediente para abrir reservas.</p></div></div>
        <form method="post" class="formulario">
            <?= campo_csrf() ?><input type="hidden" name="acao" value="unidade">
            <label>Nome da unidade<input name="nome" maxlength="160" placeholder="Ex. Unidade Centro" required></label>
            <label>Identificador no link<input name="slug" pattern="[a-z0-9][a-z0-9\-]{1,78}[a-z0-9]" minlength="3" maxlength="80" placeholder="centro" required></label>
            <label>Endereço<input name="endereco" maxlength="255" placeholder="Rua, número e bairro"></label>
            <label>WhatsApp da unidade<input name="telefone" type="tel" maxlength="20"></label>
            <button class="botao principal">Criar unidade</button>
        </form>
    </section>
    <?php endif; ?>
</div>
