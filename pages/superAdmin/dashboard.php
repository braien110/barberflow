<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/bootstrap.php';
require_once __DIR__ . '/../../backend/gestao.php';
require_once __DIR__ . '/../../backend/comercial.php';
require_once __DIR__ . '/../../backend/avisos.php';
require_once __DIR__ . '/../../views/interface.php';
exigir_papel(['superadmin']);

$url = BASE . 'pages/superAdmin/dashboard.php';
$tela = entrada('tela', $_GET);
$tela = in_array($tela, ['planos', 'avisos'], true) ? $tela : 'empresas';
$erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();
    $acao = entrada('acao', $_POST) ?: 'empresa';
    try {
        $mensagem = transacao(function () use ($conn, $acao) {
            if ($acao === 'empresa') {
                $nome = entrada('nome', $_POST);
                $slug = strtolower(entrada('slug', $_POST));
                $gestor = entrada('gestor', $_POST);
                $email = strtolower(entrada('email', $_POST));
                $senha = $_POST['senha'] ?? '';
                if ($nome === '' || mb_strlen($nome) > 160 || !preg_match('/^[a-z0-9-]{3,60}$/', $slug) ||
                    in_array($slug, ['assets', 'backend', 'docs', 'pages', 'scripts', 'tests', 'views'], true) ||
                    $gestor === '' || mb_strlen($gestor) > 160 || !filter_var($email, FILTER_VALIDATE_EMAIL) ||
                    strlen($email) > 190 || !is_string($senha) || strlen($senha) < 12 || strlen($senha) > 72) {
                    throw new RegraNegocio('Confira os campos. Use um endereço disponível e uma senha inicial de 12 a 72 bytes.');
                }
                executar('INSERT INTO empresas (nome,slug) VALUES (?,?)', [$nome, $slug]);
                $id = (int) $conn->insert_id;
                executar("INSERT INTO usuarios (empresa_id,nome,email,senha_hash,papel) VALUES (?,?,?,?,'gestor')",
                    [$id, $gestor, $email, credencial_hash($senha)]);
                auditar($id, 'CRIAR', 'empresas', $id);
                return 'Empresa cadastrada. Selecione um plano para habilitar as operações.';
            }
            if ($acao === 'plano') {
                $oferta = OFERTAS[entrada('oferta', $_POST)] ?? null;
                $preco = valor_decimal(entrada('preco', $_POST));
                $ciclo = entrada('ciclo', $_POST);
                $limite = $oferta['limite'] ?? inteiro($_POST['limite'] ?? null, 6, 10000);
                $nome = $oferta && $oferta['limite'] === null ? entrada('nome', $_POST) : ($oferta['nome'] ?? '');
                if (!$oferta || !$limite || $nome === '' || mb_strlen($nome) > 100 || $preco === null || !ciclo_plano($ciclo) ||
                    ($oferta['limite'] === null && in_array(mb_strtolower($nome), ['inicial', 'equipe', 'equipe plus'], true))) {
                    throw new RegraNegocio('Confira as condições do plano. Para um personalizado, informe um nome e ao menos seis vagas.');
                }
                executar('INSERT INTO planos (nome,preco,periodicidade,limite_profissionais) VALUES (?,?,?,?)', [$nome, $preco, $ciclo, $limite]);
                auditar(null, 'PUBLICAR_VERSAO', 'planos', (int) $conn->insert_id);
                return 'Versão de plano criada. Os contratos anteriores mantêm suas condições.';
            }
            if ($acao === 'plano_estado') {
                $id = inteiro($_POST['plano'] ?? null) ?? 0;
                if (!linha('SELECT id FROM planos WHERE id=? FOR UPDATE', [$id])) {
                    throw new RegraNegocio('Plano não encontrado.');
                }
                $ativo = (int) (entrada('estado', $_POST) === '1');
                executar('UPDATE planos SET ativo=? WHERE id=?', [$ativo, $id]);
                auditar(null, $ativo ? 'ATIVAR' : 'DESATIVAR', 'planos', $id);
                return 'Disponibilidade comercial atualizada.';
            }

            $empresaId = inteiro($_POST['empresa'] ?? null) ?? 0;
            $empresa = bloquear_empresa($empresaId, false);
            if ($acao === 'estado') {
                $estado = entrada('estado', $_POST);
                if (!in_array($estado, ['ATIVA', 'SUSPENSA'], true) || $empresa['status'] === 'ENCERRADA') {
                    throw new RegraNegocio('A situação da empresa não permite esta alteração.');
                }
                executar('UPDATE empresas SET status=? WHERE id=?', [$estado, $empresaId]);
                auditar($empresaId, 'ALTERAR_STATUS', 'empresas', $empresaId, ['anterior' => $empresa['status'], 'novo' => $estado]);
                return 'Situação da empresa atualizada.';
            }
            if ($acao !== 'assinatura' || $empresa['status'] === 'ENCERRADA') {
                throw new RegraNegocio('Operação indisponível para esta empresa.');
            }
            $plano = linha('SELECT * FROM planos WHERE id=? AND ativo=1 FOR UPDATE', [inteiro($_POST['plano'] ?? null) ?? 0]);
            $dias = inteiro($_POST['dias'] ?? null, 1, 730);
            $status = entrada('status', $_POST);
            if (!$plano || !$plano['limite_profissionais'] || !$dias || !in_array($status, ['ATIVA', 'TESTE'], true)) {
                throw new RegraNegocio('Selecione um plano com limite definido, a vigência e o tipo de ativação.');
            }
            $ativos = profissionais_ativos($empresaId);
            if ($ativos > (int) $plano['limite_profissionais']) {
                $excesso = $ativos - (int) $plano['limite_profissionais'];
                throw new RegraNegocio("Desative $excesso profissional(is) para aplicar este plano.");
            }
            $anterior = assinatura_atual($empresaId);
            executar("UPDATE assinaturas SET status='CANCELADA' WHERE empresa_id=? AND status IN ('ATIVA','TESTE')
                AND fim_vigencia>UTC_TIMESTAMP()", [$empresaId]);
            executar('INSERT INTO assinaturas (empresa_id,plano_id,status,inicio_vigencia,fim_vigencia)
                VALUES (?,?,?,UTC_TIMESTAMP(),DATE_ADD(UTC_TIMESTAMP(),INTERVAL ? DAY))', [$empresaId, $plano['id'], $status, $dias]);
            auditar($empresaId, 'ATIVAR_ASSINATURA', 'assinaturas', (int) $conn->insert_id,
                ['assinatura_anterior_id' => $anterior['id'] ?? null, 'plano_anterior_id' => $anterior['plano_id'] ?? null, 'plano_id' => $plano['id'], 'dias' => $dias]);
            return 'Assinatura ativada. A nova vigência começa agora.';
        });
        redirecionar($url . (in_array($acao, ['plano', 'plano_estado'], true) ? '?tela=planos' : ''), $mensagem);
    } catch (RegraNegocio $e) {
        $erro = $e->getMessage();
    } catch (mysqli_sql_exception $e) {
        $erro = $e->getCode() === 1062 ? 'Slug ou e-mail já cadastrado.' : 'Não foi possível salvar. Tente novamente.';
    }
}

$navegacao = [
    'empresas' => ['▦', 'Empresas', $url],
    'planos' => ['◇', 'Planos', $url . '?tela=planos'],
    'avisos' => ['◌', 'Vencimentos', $url . '?tela=avisos'],
];
$planos = linhas('SELECT * FROM planos ORDER BY ativo DESC,id DESC');
$descricao = match ($tela) {
    'avisos' => 'Acompanhe as assinaturas próximas do vencimento e o envio dos avisos.',
    'planos' => 'Cadastre as condições comerciais dos novos contratos.',
    default => 'Cadastre barbearias, acompanhe o acesso e gerencie as assinaturas.',
};
inicio_painel('Gestão da plataforma', $navegacao[$tela][1], $descricao, $navegacao, $tela);
avisos($erro);

if ($tela === 'empresas'):
    $empresas = linhas("SELECT e.*,
        (SELECT email FROM usuarios WHERE empresa_id=e.id AND papel='gestor' ORDER BY id LIMIT 1) email,
        (SELECT COUNT(*) FROM profissionais WHERE empresa_id=e.id AND ativo=1) equipe,
        p.nome plano,p.limite_profissionais,a.fim_vigencia,a.status assinatura
        FROM empresas e LEFT JOIN assinaturas a ON a.id=(
            SELECT id FROM assinaturas WHERE empresa_id=e.id AND status IN ('ATIVA','TESTE')
            AND inicio_vigencia<=UTC_TIMESTAMP() AND fim_vigencia>UTC_TIMESTAMP() ORDER BY fim_vigencia DESC,id DESC LIMIT 1)
        LEFT JOIN planos p ON p.id=a.plano_id ORDER BY e.id DESC");
    $ativos = array_filter($planos, static fn ($plano) => $plano['ativo'] && $plano['limite_profissionais']);
    ?>
<div class="duas-colunas">
    <section class="cartao"><div class="cab-cartao"><div><h2>Barbearias cadastradas</h2><p><?= count($empresas) ?> empresas na plataforma.</p></div></div>
        <?php if (!$empresas) estado_vazio('Nenhuma empresa cadastrada', 'Cadastre uma barbearia para liberar o acesso ao gestor.'); ?>
        <ul class="lista"><?php foreach ($empresas as $empresa): ?>
            <li><details>
                <summary><strong><?= h($empresa['nome']) ?></strong> <?php selo($empresa['status']); ?></summary>
                <div class="pilha">
                    <p><?= h($empresa['email'] ?? 'Sem gestor') ?><br><a href="<?= BASE . rawurlencode($empresa['slug']) ?>/">Portal público</a></p>
                    <p><strong><?= h($empresa['plano'] ?? 'Sem assinatura ativa') ?></strong><br><?= (int) $empresa['equipe'] ?> profissionais ativos<?= $empresa['limite_profissionais'] ? ' de ' . (int) $empresa['limite_profissionais'] : '' ?>
                        <?php if ($empresa['fim_vigencia']): ?><br>Vigência até <?= h(data_exibida($empresa['fim_vigencia'], fuso_empresa($empresa), 'd/m/Y')) ?><?php endif; ?></p>
                    <?php if ($empresa['status'] !== 'ENCERRADA'): ?>
                    <?php if ($ativos): ?>
                    <form method="post" class="formulario">
                        <?= campo_csrf() ?><input type="hidden" name="acao" value="assinatura"><input type="hidden" name="empresa" value="<?= (int) $empresa['id'] ?>">
                        <label>Plano<select name="plano" required><option value="">Selecione</option><?php foreach ($ativos as $plano): ?><option value="<?= (int) $plano['id'] ?>"><?= h($plano['nome']) ?> · <?= (int) $plano['limite_profissionais'] ?> vagas · <?= reais($plano['preco']) ?>/<?= h(ciclo_plano($plano['periodicidade'])) ?></option><?php endforeach; ?></select></label>
                        <div class="form-grid"><label>Vigência em dias<input type="number" name="dias" min="1" max="730" required></label><label>Tipo<select name="status"><option value="ATIVA">Ativa</option><option value="TESTE">Em teste</option></select></label></div>
                        <p class="legenda">A ativação começa imediatamente e encerra a assinatura anterior, se houver.</p>
                        <button class="botao principal" data-confirmar="Ativar a nova assinatura agora?">Ativar assinatura</button>
                    </form>
                    <?php else: ?><p><a href="<?= $url ?>?tela=planos">Cadastre um plano para ativar assinaturas.</a></p><?php endif; ?>
                    <form method="post"><?= campo_csrf() ?><input type="hidden" name="acao" value="estado"><input type="hidden" name="empresa" value="<?= (int) $empresa['id'] ?>">
                        <button class="botao pequeno <?= $empresa['status'] === 'ATIVA' ? 'perigo' : 'secundario' ?>" name="estado" value="<?= $empresa['status'] === 'ATIVA' ? 'SUSPENSA' : 'ATIVA' ?>" data-confirmar="Alterar a situação desta empresa?"><?= $empresa['status'] === 'ATIVA' ? 'Suspender empresa' : 'Reativar empresa' ?></button>
                    </form>
                    <?php endif; ?>
                </div>
            </details></li>
        <?php endforeach; ?></ul>
    </section>
    <section class="cartao"><div class="cab-cartao"><div><h2>Nova empresa</h2><p>Cadastre a barbearia e crie o primeiro acesso do gestor.</p></div></div>
        <form method="post" class="formulario">
            <?= campo_csrf() ?><input type="hidden" name="acao" value="empresa">
            <label>Nome da barbearia<input name="nome" maxlength="160" required></label>
            <label>Endereço do portal<input name="slug" pattern="[a-z0-9\-]{3,60}" minlength="3" maxlength="60" placeholder="nome-da-barbearia" required></label>
            <label>Nome do gestor<input name="gestor" maxlength="160" required></label>
            <label>E-mail de acesso<input name="email" type="email" maxlength="190" required></label>
            <label>Senha inicial<input name="senha" type="password" autocomplete="new-password" minlength="12" maxlength="72" required></label>
            <button class="botao principal">Criar empresa</button>
        </form>
    </section>
</div>
<?php elseif ($tela === 'avisos'): require __DIR__ . '/../../views/vencimentos.php'; ?>
<?php else: ?>
<div class="duas-colunas">
    <section class="cartao"><div class="cab-cartao"><div><h2>Catálogo de planos</h2><p>Os contratos mantêm os termos da versão que foi ativada.</p></div></div>
        <?php if (!$planos) estado_vazio('Nenhum plano cadastrado', 'Cadastre as condições comerciais para ativar assinaturas.', '◇'); ?>
        <ul class="lista"><?php foreach ($planos as $plano): ?><li><div><strong><?= h($plano['nome']) ?></strong>
            <small><?= reais($plano['preco']) ?>/<?= h(ciclo_plano($plano['periodicidade'])) ?> · <?= $plano['limite_profissionais'] ? (int) $plano['limite_profissionais'] . ' vagas' : 'Limite pendente' ?></small>
            <?php selo($plano['ativo'] ? 'ATIVO' : 'INATIVO'); ?></div>
            <form method="post"><?= campo_csrf() ?><input type="hidden" name="acao" value="plano_estado"><input type="hidden" name="plano" value="<?= (int) $plano['id'] ?>">
                <button class="botao pequeno <?= $plano['ativo'] ? 'perigo' : 'secundario' ?>" name="estado" value="<?= $plano['ativo'] ? '0' : '1' ?>"><?= $plano['ativo'] ? 'Desativar' : 'Reativar' ?></button>
            </form>
        </li><?php endforeach; ?></ul>
    </section>
    <section class="cartao"><div class="cab-cartao"><div><h2>Nova versão de plano</h2></div></div>
        <form method="post" class="formulario">
            <?= campo_csrf() ?><input type="hidden" name="acao" value="plano">
            <label>Categoria<select name="oferta" required><?php foreach (OFERTAS as $chave => $oferta): ?><option value="<?= h($chave) ?>"><?= h($oferta['nome']) ?><?= $oferta['limite'] ? ' · ' . $oferta['limite'] . ' vagas' : ' · acima de 5 vagas' ?></option><?php endforeach; ?></select></label>
            <label>Preço em reais<input name="preco" inputmode="decimal" required></label>
            <label>Periodicidade<select name="ciclo"><option value="MENSAL">Mensal</option><option value="TRIMESTRAL">Trimestral</option><option value="ANUAL">Anual</option></select></label>
            <details><summary>Condições do plano personalizado</summary><div class="pilha"><label>Nome do contrato<input name="nome" maxlength="100"></label><label>Vagas negociadas<input type="number" name="limite" min="6" max="10000"></label></div></details>
            <button class="botao principal">Criar versão de plano</button>
        </form>
    </section>
</div>
<?php endif; fim_painel(); ?>
