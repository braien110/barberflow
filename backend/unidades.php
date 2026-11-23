<?php
declare(strict_types=1);

require_once __DIR__ . '/operacao.php';

function unidade_id(array $dados): ?int
{
    if (!array_key_exists('unidade', $dados) || $dados['unidade'] === '' || $dados['unidade'] === '0') {
        return null;
    }
    return inteiro($dados['unidade']) ?? throw new RegraNegocio('Selecione uma unidade válida.');
}

function unidade_da_empresa(int $empresaId, int $unidadeId, bool $exigirAtiva = true): array
{
    $unidade = linha('SELECT * FROM unidades WHERE empresa_id=? AND id=?', [$empresaId, $unidadeId]);
    if (!$unidade || ($exigirAtiva && !$unidade['ativo'])) {
        throw new RegraNegocio('Unidade indisponível.');
    }
    return $unidade;
}

function locais_empresa(array $empresa, bool $incluirInativas = false): array
{
    return [
        ['id' => 0, 'nome' => 'Unidade principal', 'slug' => '', 'endereco' => $empresa['endereco'], 'ativo' => 1],
        ...linhas('SELECT * FROM unidades WHERE empresa_id=? AND (?=1 OR ativo=1) ORDER BY ativo DESC,nome',
            [$empresa['id'], (int) $incluirInativas]),
    ];
}

function pertence_unidade(int $empresaId, int $profissionalId, ?int $unidadeId): bool
{
    if ($unidadeId !== null) {
        unidade_da_empresa($empresaId, $unidadeId);
    }
    return (bool) linha(
        'SELECT p.id FROM profissionais p WHERE p.empresa_id=? AND p.id=? AND p.ativo=1
         AND ((? IS NULL AND p.atende_principal=1) OR EXISTS (
             SELECT 1 FROM unidades_profissionais u WHERE u.empresa_id=p.empresa_id AND u.profissional_id=p.id AND u.unidade_id=?))',
        [$empresaId, $profissionalId, $unidadeId, $unidadeId]
    );
}

function equipe_local(int $empresaId, ?int $unidadeId): array
{
    return linhas(
        'SELECT p.id,p.nome FROM profissionais p WHERE p.empresa_id=? AND p.ativo=1
         AND ((? IS NULL AND p.atende_principal=1) OR EXISTS (
             SELECT 1 FROM unidades_profissionais u WHERE u.empresa_id=p.empresa_id AND u.profissional_id=p.id AND u.unidade_id=?))
         ORDER BY p.nome',
        [$empresaId, $unidadeId, $unidadeId]
    );
}

function locais_profissional(array $empresa, int $profissionalId): array
{
    $locais = locais_empresa($empresa);
    $vinculos = array_column(linhas('SELECT unidade_id FROM unidades_profissionais WHERE empresa_id=? AND profissional_id=?',
        [$empresa['id'], $profissionalId]), 'unidade_id');
    $principal = linha('SELECT atende_principal FROM profissionais WHERE empresa_id=? AND id=? AND ativo=1',
        [$empresa['id'], $profissionalId]);
    return array_values(array_filter($locais, static fn ($local) => $local['id'] === 0
        ? !empty($principal['atende_principal']) : in_array($local['id'], $vinculos, true)));
}

function editar_local(int $empresaId, array $dados): string
{
    $id = unidade_id($dados);
    $endereco = entrada('endereco', $dados);
    $telefone = entrada('telefone', $dados);
    if (mb_strlen($endereco) > 255 || ($telefone !== '' && !contato_telefone($telefone))) {
        throw new RegraNegocio('Confira o endereço e o WhatsApp da unidade.');
    }
    if (entrada('acao', $dados) === 'local_principal') {
        $intervalo = inteiro($dados['intervalo'] ?? null, 0, 120);
        if ($intervalo === null) {
            throw new RegraNegocio('Defina um intervalo de deslocamento de 0 a 120 minutos.');
        }
        executar('UPDATE empresas SET endereco=?,telefone_whatsapp=?,intervalo_unidades_minutos=? WHERE id=?',
            [$endereco ?: null, contato_telefone($telefone), $intervalo, $empresaId]);
        return 'Unidade principal atualizada.';
    }
    $nome = entrada('nome', $dados);
    $slug = strtolower(entrada('slug', $dados));
    if ($nome === '' || mb_strlen($nome) > 160 || (!$id && !preg_match('/^[a-z0-9][a-z0-9-]{1,78}[a-z0-9]$/D', $slug))) {
        throw new RegraNegocio('Informe o nome e um endereço de portal de 3 a 80 caracteres.');
    }
    if ($id) {
        unidade_da_empresa($empresaId, $id, false);
        executar('UPDATE unidades SET nome=?,endereco=?,telefone=? WHERE empresa_id=? AND id=?',
            [$nome, $endereco ?: null, contato_telefone($telefone), $empresaId, $id]);
        return 'Unidade atualizada.';
    }
    executar('INSERT INTO unidades (empresa_id,nome,slug,endereco,telefone) VALUES (?,?,?,?,?)',
        [$empresaId, $nome, $slug, $endereco ?: null, contato_telefone($telefone)]);
    return 'Unidade criada. Configure a equipe e o expediente para abrir reservas.';
}

function alternar_local(int $empresaId, array $dados): string
{
    $id = unidade_id($dados) ?? throw new RegraNegocio('Selecione uma filial.');
    unidade_da_empresa($empresaId, $id, false);
    $ativo = (int) (entrada('estado', $dados) === '1');
    if (!$ativo && linha('SELECT id FROM agendamentos WHERE empresa_id=? AND unidade_id=? AND fim_utc>UTC_TIMESTAMP() AND '
        . RESERVAS_OCUPADAS . ' LIMIT 1', [$empresaId, $id])) {
        throw new RegraNegocio('Resolva os atendimentos em aberto desta unidade antes de desativá-la.');
    }
    executar('UPDATE unidades SET ativo=? WHERE empresa_id=? AND id=?', [$ativo, $empresaId, $id]);
    auditar($empresaId, $ativo ? 'ATIVAR' : 'DESATIVAR', 'unidades', $id);
    return $ativo ? 'Unidade ativada.' : 'Unidade desativada.';
}

function vincular_equipe_local(int $empresaId, array $dados): string
{
    $unidadeId = unidade_id($dados);
    if ($unidadeId) {
        unidade_da_empresa($empresaId, $unidadeId);
    }
    $equipe = linhas('SELECT id,ativo,atende_principal FROM profissionais WHERE empresa_id=?', [$empresaId]);
    $cadastros = array_column($equipe, null, 'id');
    $selecionados = $dados['equipe'] ?? [];
    if (!is_array($selecionados)) {
        throw new RegraNegocio('Selecione os profissionais da unidade.');
    }
    $selecionados = array_unique(array_map(static fn ($id) => inteiro($id), $selecionados));
    foreach ($selecionados as $id) {
        if (empty($cadastros[$id]['ativo'])) {
            throw new RegraNegocio('Selecione somente profissionais ativos desta barbearia.');
        }
    }
    $anteriores = $unidadeId
        ? array_column(linhas('SELECT profissional_id FROM unidades_profissionais WHERE empresa_id=? AND unidade_id=?', [$empresaId, $unidadeId]), 'profissional_id')
        : array_column(array_filter($equipe, static fn ($p) => $p['atende_principal']), 'id');

    foreach (array_diff($anteriores, $selecionados) as $id) {
        if (!$cadastros[$id]['ativo']) {
            continue;
        }
        if (linha('SELECT id FROM agendamentos WHERE empresa_id=? AND profissional_id=? AND unidade_id <=> ? AND fim_utc>UTC_TIMESTAMP()
            AND ' . RESERVAS_OCUPADAS . ' LIMIT 1', [$empresaId, $id, $unidadeId])) {
            throw new RegraNegocio('Um profissional removido ainda tem atendimentos em aberto nesta unidade.');
        }
        if ($unidadeId) {
            executar('DELETE FROM unidades_profissionais WHERE empresa_id=? AND unidade_id=? AND profissional_id=?', [$empresaId, $unidadeId, $id]);
        } else {
            executar('UPDATE profissionais SET atende_principal=0 WHERE empresa_id=? AND id=?', [$empresaId, $id]);
        }
    }
    foreach (array_diff($selecionados, $anteriores) as $id) {
        if ($unidadeId) {
            executar('INSERT INTO unidades_profissionais (empresa_id,unidade_id,profissional_id) VALUES (?,?,?)', [$empresaId, $unidadeId, $id]);
        } else {
            executar('UPDATE profissionais SET atende_principal=1 WHERE empresa_id=? AND id=?', [$empresaId, $id]);
        }
    }
    return 'Equipe da unidade atualizada.';
}
