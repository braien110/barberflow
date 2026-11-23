<?php
declare(strict_types=1);

require_once __DIR__ . '/agenda.php';

const DIAS_SEMANA = ['Domingo', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado'];

function profissionais_ativos(int $empresaId): int
{
    return (int) linha('SELECT COUNT(*) total FROM profissionais WHERE empresa_id=? AND ativo=1', [$empresaId])['total'];
}

function profissional_da_empresa(int $empresaId, int $id): array
{
    return linha('SELECT * FROM profissionais WHERE empresa_id=? AND id=?', [$empresaId, $id])
        ?? throw new RegraNegocio('Profissional não encontrado.');
}

function vaga_profissional(int $empresaId, array $assinatura): void
{
    $limite = (int) $assinatura['limite_profissionais'];
    if (profissionais_ativos($empresaId) >= $limite) {
        throw new RegraNegocio("Limite de profissionais ativos atingido ($limite de $limite). Consulte seu plano para ampliar a equipe.");
    }
}

function profissional_salvar(int $empresaId, array $dados, array $assinatura): string
{
    global $conn;
    $id = inteiro($dados['id'] ?? null);
    $nome = entrada('nome', $dados);
    $telefone = entrada('telefone', $dados);
    $email = strtolower(entrada('email', $dados));
    $senha = entrada('senha', $dados);
    $taxa = entrada('comissao', $dados);
    $comissao = $taxa === '' ? null : valor_decimal($taxa);
    if ($taxa !== '' && ($comissao === null || (float) $comissao > 100)) {
        throw new RegraNegocio('Informe uma comissão entre 0 e 100%.');
    }
    if ($nome === '' || mb_strlen($nome) > 160 || mb_strlen($telefone) > 20) {
        throw new RegraNegocio('Informe um nome válido e confira o telefone.');
    }
    if ($id) {
        $profissional = profissional_da_empresa($empresaId, $id);
        executar('UPDATE profissionais SET nome=?,telefone=? WHERE empresa_id=? AND id=?', [$nome, $telefone ?: null, $empresaId, $id]);
        if (array_key_exists('comissao', $dados)) {
            executar('UPDATE profissionais SET comissao_percentual=? WHERE empresa_id=? AND id=?', [$comissao, $empresaId, $id]);
        }
        if ($profissional['usuario_id']) {
            executar('UPDATE usuarios SET nome=? WHERE empresa_id=? AND id=? AND papel="profissional"', [$nome, $empresaId, $profissional['usuario_id']]);
        }
    } else {
        vaga_profissional($empresaId, $assinatura);
        executar('INSERT INTO profissionais (empresa_id,nome,telefone,comissao_percentual) VALUES (?,?,?,?)', [$empresaId, $nome, $telefone ?: null, $comissao]);
        $id = (int) $conn->insert_id;
        $profissional = ['usuario_id' => null, 'ativo' => 1];
    }
    if (!$profissional['usuario_id'] && ($email !== '' || $senha !== '')) {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190 || strlen($senha) < 12 || strlen($senha) > 72) {
            throw new RegraNegocio('Para habilitar o acesso, informe um e-mail e uma senha de 12 a 72 bytes.');
        }
        executar("INSERT INTO usuarios (empresa_id,nome,email,senha_hash,papel,ativo) VALUES (?,?,?,?,'profissional',?)",
            [$empresaId, $nome, $email, credencial_hash($senha), $profissional['ativo']]);
        executar('UPDATE profissionais SET usuario_id=? WHERE empresa_id=? AND id=?', [$conn->insert_id, $empresaId, $id]);
    }
    return isset($dados['id']) ? 'Profissional atualizado.' : 'Profissional cadastrado.';
}

function gestor_mutacao(int $empresaId, string $acao, array $dados): string
{
    global $conn;
    return transacao(function () use ($conn, $empresaId, $acao, $dados) {
        $empresa = bloquear_empresa($empresaId);
        $assinatura = exigir_assinatura($empresaId);
        $id = inteiro($dados['id'] ?? null);
        switch ($acao) {
            case 'unidade':
            case 'local_principal':
                return editar_local($empresaId, $dados);
            case 'unidade_estado':
                return alternar_local($empresaId, $dados);
            case 'unidade_equipe':
                return vincular_equipe_local($empresaId, $dados);
            case 'profissional':
                return profissional_salvar($empresaId, $dados, $assinatura);
            case 'profissional_estado':
                $profissional = profissional_da_empresa($empresaId, $id ?? 0);
                $ativar = entrada('estado', $dados) === '1';
                if ((bool) $profissional['ativo'] === $ativar) {
                    return 'A situação do profissional já está atualizada.';
                }
                if ($ativar) {
                    vaga_profissional($empresaId, $assinatura);
                } elseif (linha('SELECT id FROM agendamentos WHERE empresa_id=? AND profissional_id=? AND fim_utc>UTC_TIMESTAMP() AND '
                    . RESERVAS_OCUPADAS . ' LIMIT 1', [$empresaId, $id])) {
                    throw new RegraNegocio('Cancele ou conclua os atendimentos em aberto antes de desativar este profissional.');
                }
                executar('UPDATE profissionais SET ativo=? WHERE empresa_id=? AND id=?', [(int) $ativar, $empresaId, $id]);
                if ($profissional['usuario_id']) {
                    executar("UPDATE usuarios SET ativo=? WHERE empresa_id=? AND id=? AND papel='profissional'",
                        [(int) $ativar, $empresaId, $profissional['usuario_id']]);
                }
                auditar($empresaId, $ativar ? 'ATIVAR' : 'DESATIVAR', 'profissionais', $id);
                return $ativar ? 'Profissional reativado.' : 'Profissional desativado.';
            case 'servico':
                $nome = entrada('nome', $dados);
                $descricao = entrada('descricao', $dados);
                $preco = valor_decimal(entrada('preco', $dados));
                $duracao = inteiro($dados['duracao'] ?? null, 1, 1440);
                if ($nome === '' || mb_strlen($nome) > 160 || mb_strlen($descricao) > 1000 || $preco === null || !$duracao) {
                    throw new RegraNegocio('Informe nome, preço e duração válidos.');
                }
                if ($id) {
                    executar('UPDATE servicos SET nome=?,descricao=?,preco_atual=?,duracao_minutos=? WHERE empresa_id=? AND id=?',
                        [$nome, $descricao, $preco, $duracao, $empresaId, $id]);
                    return 'Serviço atualizado.';
                }
                executar('INSERT INTO servicos (empresa_id,nome,descricao,preco_atual,duracao_minutos) VALUES (?,?,?,?,?)',
                    [$empresaId, $nome, $descricao, $preco, $duracao]);
                return 'Serviço cadastrado.';
            case 'servico_estado':
                executar('UPDATE servicos SET ativo=? WHERE empresa_id=? AND id=?',
                    [(int) (entrada('estado', $dados) === '1'), $empresaId, $id]);
                return 'Disponibilidade do serviço atualizada.';
            case 'profissional_servicos':
                profissional_da_empresa($empresaId, $id ?? 0);
                $servicos = array_column(linhas('SELECT id FROM servicos WHERE empresa_id=?', [$empresaId]), 'id');
                $selecionados = $dados['servicos'] ?? [];
                if (!is_array($selecionados)) {
                    throw new RegraNegocio('Selecione os serviços do profissional.');
                }
                executar('DELETE FROM profissionais_servicos WHERE empresa_id=? AND profissional_id=?', [$empresaId, $id]);
                foreach (array_unique(array_map(static fn ($item) => inteiro($item), $selecionados)) as $servico) {
                    if (!$servico || !in_array($servico, $servicos, true)) {
                        throw new RegraNegocio('Um dos serviços selecionados não pertence à barbearia.');
                    }
                    executar('INSERT INTO profissionais_servicos (empresa_id,profissional_id,servico_id) VALUES (?,?,?)', [$empresaId, $id, $servico]);
                }
                return 'Serviços do profissional atualizados.';
            case 'turno':
                $unidadeId = unidade_id($dados);
                if ($unidadeId) {
                    unidade_da_empresa($empresaId, $unidadeId);
                }
                $profissionalId = inteiro($dados['profissional'] ?? null);
                if ($profissionalId && !pertence_unidade($empresaId, $profissionalId, $unidadeId)) {
                    throw new RegraNegocio('O profissional precisa fazer parte desta unidade.');
                }
                $inicio = entrada('inicio', $dados);
                $fim = entrada('fim', $dados);
                $dias = $dados['dias'] ?? [];
                if (!data_local($inicio, new DateTimeZone('UTC'), 'H:i') ||
                    !data_local($fim, new DateTimeZone('UTC'), 'H:i') || $inicio >= $fim || !is_array($dias) || !$dias) {
                    throw new RegraNegocio('Escolha os dias e informe um horário de término posterior ao início.');
                }
                $dias = array_map(static fn ($dia) => inteiro($dia, 0, 6), $dias);
                if (in_array(null, $dias, true)) {
                    throw new RegraNegocio('Dia da semana inválido.');
                }
                foreach (array_unique($dias) as $dia) {
                    if ($profissionalId) {
                        executar('INSERT INTO horarios_profissionais (empresa_id,unidade_id,profissional_id,dia_semana,inicio_local,fim_local)
                            SELECT ?,?,?,?,?,? WHERE NOT EXISTS (
                            SELECT 1 FROM horarios_profissionais WHERE empresa_id=? AND unidade_id <=> ? AND profissional_id=? AND dia_semana=? AND inicio_local=? AND fim_local=? AND ativo=1)',
                            [$empresaId, $unidadeId, $profissionalId, $dia, $inicio, $fim, $empresaId, $unidadeId, $profissionalId, $dia, $inicio, $fim]);
                    } else {
                        executar('INSERT INTO horarios_funcionamento (empresa_id,unidade_id,dia_semana,inicio_local,fim_local)
                            SELECT ?,?,?,?,? WHERE NOT EXISTS (
                            SELECT 1 FROM horarios_funcionamento WHERE empresa_id=? AND unidade_id <=> ? AND dia_semana=? AND inicio_local=? AND fim_local=? AND ativo=1)',
                            [$empresaId, $unidadeId, $dia, $inicio, $fim, $empresaId, $unidadeId, $dia, $inicio, $fim]);
                    }
                }
                return 'Expediente salvo.';
            case 'remover_turno':
                $tabela = entrada('escopo', $dados) === 'profissional' ? 'horarios_profissionais' : 'horarios_funcionamento';
                executar("UPDATE $tabela SET ativo=0 WHERE empresa_id=? AND id=?", [$empresaId, $id]);
                return 'Turno removido. Os agendamentos existentes foram preservados.';
            case 'bloqueio':
                $unidadeId = unidade_id($dados);
                if ($unidadeId) {
                    unidade_da_empresa($empresaId, $unidadeId);
                }
                $profissionalId = inteiro($dados['profissional'] ?? null);
                if ($profissionalId && !pertence_unidade($empresaId, $profissionalId, $unidadeId)) {
                    throw new RegraNegocio('O profissional precisa fazer parte desta unidade.');
                }
                criar_bloqueio($empresa, $dados, $profissionalId, $unidadeId);
                return 'Bloqueio adicionado.';
            case 'remover_bloqueio':
                executar('DELETE FROM bloqueios_agenda WHERE empresa_id=? AND id=?', [$empresaId, $id]);
                return 'Bloqueio removido.';
            case 'empresa':
                $nome = entrada('nome', $dados);
                $telefone = entrada('telefone', $dados);
                if ($nome === '' || mb_strlen($nome) > 160 || ($telefone !== '' && !contato_telefone($telefone))) {
                    throw new RegraNegocio('Informe um nome válido e confira o WhatsApp.');
                }
                executar('UPDATE empresas SET nome=?,telefone_whatsapp=? WHERE id=?', [$nome, contato_telefone($telefone), $empresaId]);
                return 'Dados da barbearia atualizados.';
            default:
                throw new RegraNegocio('Operação inválida.');
        }
    });
}
