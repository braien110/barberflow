<?php
declare(strict_types=1);

require_once __DIR__ . '/unidades.php';

const RESERVAS_OCUPADAS = "(status IN ('CONFIRMADO','CONCLUIDO') OR (status='PENDENTE_CONFIRMACAO' AND confirmacao_expira_em_utc>UTC_TIMESTAMP()))";

function selecao_servicos(int $empresaId, int $profissionalId, mixed $ids): array
{
    if (!is_array($ids) || !$ids || count($ids) > 12) {
        throw new RegraNegocio('Escolha de um a doze serviços.');
    }
    $ids = array_unique(array_map(static fn ($id) => inteiro($id), $ids));
    $catalogo = array_column(linhas(
        'SELECT s.* FROM servicos s WHERE s.empresa_id=? AND s.ativo=1
         AND (NOT EXISTS (SELECT 1 FROM profissionais_servicos ps WHERE ps.empresa_id=s.empresa_id AND ps.profissional_id=?)
          OR EXISTS (SELECT 1 FROM profissionais_servicos ps WHERE ps.empresa_id=s.empresa_id AND ps.profissional_id=? AND ps.servico_id=s.id))',
        [$empresaId, $profissionalId, $profissionalId]
    ), null, 'id');
    $itens = [];
    foreach ($ids as $id) {
        if (!isset($catalogo[$id])) {
            throw new RegraNegocio('O profissional não oferece todos os serviços selecionados.');
        }
        $itens[] = $catalogo[$id];
    }
    return $itens;
}

function horarios_livres(array $empresa, int $profissionalId, string $dia, int $duracao, ?int $reservaAtual = null, ?int $unidadeId = null): array
{
    if ($duracao <= 0 || $duracao >= 1440) {
        throw new RegraNegocio('A duração deve caber em um dia de atendimento.');
    }
    $empresaId = (int) $empresa['id'];
    $fuso = fuso_empresa($empresa);
    $data = data_local($dia, $fuso);
    $agora = new DateTimeImmutable('now', $fuso);
    if (!$data || $data < $agora->setTime(0, 0) || $data > $agora->setTime(0, 0)->modify('+60 days')) {
        throw new RegraNegocio('Escolha uma data entre hoje e os próximos 60 dias.');
    }
    if (!pertence_unidade($empresaId, $profissionalId, $unidadeId)) {
        throw new RegraNegocio('Escolha um profissional disponível nesta unidade.');
    }
    $semana = (int) $data->format('w');
    $gerais = linhas('SELECT inicio_local,fim_local FROM horarios_funcionamento WHERE empresa_id=? AND unidade_id <=> ? AND dia_semana=? AND ativo=1', [$empresaId, $unidadeId, $semana]);
    $individuais = linhas('SELECT dia_semana,inicio_local,fim_local FROM horarios_profissionais WHERE empresa_id=? AND profissional_id=? AND unidade_id <=> ? AND ativo=1', [$empresaId, $profissionalId, $unidadeId]);
    $turnos = $individuais ? array_filter($individuais, static fn ($turno) => (int) $turno['dia_semana'] === $semana) : $gerais;
    $inicioDia = data_utc($data);
    $fimDia = data_utc($data->modify('+1 day'));
    $intervalo = (int) $empresa['intervalo_unidades_minutos'];
    $ocupados = linhas(
        'SELECT
            IF(unidade_id <=> ?,inicio_utc,TIMESTAMPADD(MINUTE,-?,inicio_utc)) inicio_utc,
            IF(unidade_id <=> ?,fim_utc,TIMESTAMPADD(MINUTE,?,fim_utc)) fim_utc
         FROM agendamentos WHERE empresa_id=? AND profissional_id=?
         AND inicio_utc<TIMESTAMPADD(MINUTE,?,?) AND fim_utc>TIMESTAMPADD(MINUTE,-?,?)
         AND (? IS NULL OR id<>?) AND ' . RESERVAS_OCUPADAS,
        [$unidadeId, $intervalo, $unidadeId, $intervalo, $empresaId, $profissionalId,
            $intervalo, $fimDia, $intervalo, $inicioDia, $reservaAtual, $reservaAtual]
    );
    $bloqueios = linhas('SELECT inicio_utc,fim_utc FROM bloqueios_agenda
        WHERE empresa_id=? AND (profissional_id IS NULL OR profissional_id=?)
        AND (unidade_id <=> ? OR (unidade_id IS NULL AND profissional_id=?)) AND inicio_utc<? AND fim_utc>?',
        [$empresaId, $profissionalId, $unidadeId, $profissionalId, $fimDia, $inicioDia]);
    $impedimentos = array_merge($ocupados, $bloqueios);
    $livres = [];
    for ($inicio = $data; $inicio < $data->modify('+1 day'); $inicio = $inicio->add(new DateInterval('PT15M'))) {
        if ($inicio <= $agora) {
            continue;
        }
        $fim = $inicio->add(new DateInterval('PT' . $duracao . 'M'));
        if ($fim->format('Y-m-d') !== $dia || $fim->format('H:i:s') <= $inicio->format('H:i:s')) {
            continue;
        }
        if (!dentro_turno($inicio, $fim, $gerais) || !dentro_turno($inicio, $fim, $turnos)) {
            continue;
        }
        if (!conflita(data_utc($inicio), data_utc($fim), $impedimentos)) {
            $livres[data_utc($inicio)] = ['inicio' => $inicio, 'fim' => $fim];
        }
    }
    return $livres;
}

function dentro_turno(DateTimeImmutable $inicio, DateTimeImmutable $fim, array $turnos): bool
{
    foreach ($turnos as $turno) {
        if ($inicio->format('H:i:s') >= $turno['inicio_local'] && $fim->format('H:i:s') <= $turno['fim_local']) {
            return true;
        }
    }
    return false;
}

function conflita(string $inicio, string $fim, array $periodos): bool
{
    foreach ($periodos as $periodo) {
        if ($periodo['inicio_utc'] < $fim && $periodo['fim_utc'] > $inicio) {
            return true;
        }
    }
    return false;
}

function reservar(int $empresaId, array $dados, string $origem, ?int $unidadeId = null, ?int $usuarioProfissionalId = null): array
{
    global $conn;
    $profissionalId = inteiro($dados['profissional'] ?? null);
    $nome = entrada('nome', $dados);
    $telefone = contato_telefone(entrada('telefone', $dados));
    if (!$profissionalId || $nome === '' || mb_strlen($nome) > 160 || !$telefone) {
        throw new RegraNegocio('Informe o nome, o telefone e o profissional do atendimento.');
    }

    return transacao(function () use ($empresaId, $dados, $origem, $profissionalId, $nome, $telefone, $conn, $unidadeId, $usuarioProfissionalId) {
        $empresa = bloquear_empresa($empresaId);
        exigir_assinatura($empresaId);
        $profissional = $usuarioProfissionalId === null
            ? linha('SELECT comissao_percentual FROM profissionais WHERE empresa_id=? AND id=?', [$empresaId, $profissionalId])
            : exigir_profissional_proprio($empresaId, $profissionalId, $usuarioProfissionalId);
        $itens = selecao_servicos($empresaId, $profissionalId, $dados['servicos'] ?? null);
        $horarios = horarios_livres($empresa, $profissionalId, entrada('dia', $dados), array_sum(array_column($itens, 'duracao_minutos')), null, $unidadeId);
        $inicio = entrada('horario', $dados);
        if (!isset($horarios[$inicio])) {
            throw new RegraNegocio('Esse horário ficou indisponível. Consulte os horários novamente.');
        }
        $fim = data_utc($horarios[$inicio]['fim']);
        executar('INSERT INTO clientes (empresa_id,nome,telefone_e164) VALUES (?,?,?)
            ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)', [$empresaId, $nome, $telefone]);
        $clienteId = (int) $conn->insert_id;
        $centavos = 0;
        foreach ($itens as $item) {
            $centavos += (int) str_replace('.', '', $item['preco_atual']);
        }
        if ($centavos > 999999999999) {
            throw new RegraNegocio('O valor dos serviços selecionados ultrapassa o limite de uma reserva.');
        }
        $total = sprintf('%d.%02d', intdiv($centavos, 100), $centavos % 100);
        executar('INSERT INTO agendamentos (empresa_id,cliente_id,profissional_id,unidade_id,inicio_utc,fim_utc,valor_total,origem,comissao_percentual)
            VALUES (?,?,?,?,?,?,?,?,?)', [$empresaId, $clienteId, $profissionalId, $unidadeId, $inicio, $fim, $total, $origem, $profissional['comissao_percentual'] ?? 0]);
        $id = (int) $conn->insert_id;
        foreach ($itens as $ordem => $item) {
            executar('INSERT INTO agendamento_servicos
                (empresa_id,agendamento_id,servico_id,preco_aplicado,duracao_aplicada_minutos,ordem)
                VALUES (?,?,?,?,?,?)', [$empresaId, $id, $item['id'], $item['preco_atual'], $item['duracao_minutos'], $ordem + 1]);
        }
        $token = null;
        if ($origem === 'PORTAL') {
            $token = bin2hex(random_bytes(32));
            executar('INSERT INTO tokens_agendamento (empresa_id,agendamento_id,token_hash,expira_em_utc)
                VALUES (?,?,?,DATE_ADD(?,INTERVAL 7 DAY))', [$empresaId, $id, hash('sha256', $token), $fim]);
        }
        return ['id' => $id, 'token' => $token];
    });
}

function agendamentos_dia(int $empresaId, DateTimeImmutable $dia, ?int $profissionalId = null, ?int $filtroLocal = null): array
{
    return linhas(
        'SELECT a.*,c.nome cliente,p.nome profissional,u.nome unidade,
         (SELECT GROUP_CONCAT(s.nome ORDER BY i.ordem SEPARATOR " · ") FROM agendamento_servicos i
          JOIN servicos s ON s.empresa_id=i.empresa_id AND s.id=i.servico_id
          WHERE i.empresa_id=a.empresa_id AND i.agendamento_id=a.id) servicos
         FROM agendamentos a JOIN clientes c ON c.empresa_id=a.empresa_id AND c.id=a.cliente_id
         JOIN profissionais p ON p.empresa_id=a.empresa_id AND p.id=a.profissional_id
         LEFT JOIN unidades u ON u.empresa_id=a.empresa_id AND u.id=a.unidade_id
         WHERE a.empresa_id=? AND a.inicio_utc>=? AND a.inicio_utc<? AND (? IS NULL OR a.profissional_id=?)
         AND (? IS NULL OR a.unidade_id <=> ?) ORDER BY a.inicio_utc,a.id',
        [$empresaId, data_utc($dia), data_utc($dia->modify('+1 day')), $profissionalId, $profissionalId, $filtroLocal, $filtroLocal ?: null]
    );
}

function atualizar_agendamento(int $empresaId, int $id, string $status, ?int $profissionalId = null, ?int $usuarioProfissionalId = null): void
{
    global $conn;
    if (!in_array($status, ['CONCLUIDO', 'CANCELADO'], true)) {
        throw new RegraNegocio('Situação inválida.');
    }
    transacao(function () use ($empresaId, $id, $status, $profissionalId, $usuarioProfissionalId, $conn) {
        bloquear_empresa($empresaId);
        exigir_assinatura($empresaId);
        if ($usuarioProfissionalId !== null) {
            exigir_profissional_proprio($empresaId, $profissionalId ?? 0, $usuarioProfissionalId);
        }
        executar("UPDATE agendamentos SET status=?, cancelado_em_utc=IF(?='CANCELADO',UTC_TIMESTAMP(),NULL)
            WHERE empresa_id=? AND id=? AND status='CONFIRMADO' AND (? IS NULL OR profissional_id=?)
            AND (?='CANCELADO' OR inicio_utc<=UTC_TIMESTAMP())
            AND (? IS NULL OR ?<>'CANCELADO' OR inicio_utc>UTC_TIMESTAMP())",
            [$status, $status, $empresaId, $id, $profissionalId, $profissionalId, $status, $usuarioProfissionalId, $status]);
        if (!$conn->affected_rows) {
            throw new RegraNegocio('Esse atendimento já mudou de situação ou ainda não começou.');
        }
    });
}

function exigir_profissional_proprio(int $empresaId, int $profissionalId, int $usuarioId): array
{
    return linha("SELECT p.* FROM profissionais p JOIN usuarios u ON u.empresa_id=p.empresa_id AND u.id=p.usuario_id
        WHERE p.empresa_id=? AND p.id=? AND p.usuario_id=? AND p.ativo=1 AND u.ativo=1 AND u.papel='profissional'",
        [$empresaId, $profissionalId, $usuarioId]) ?? throw new RegraNegocio('Perfil profissional indisponível.');
}

function criar_bloqueio(array $empresa, array $dados, ?int $profissionalId, ?int $unidadeId, bool $pessoal = false): void
{
    $empresaId = (int) $empresa['id'];
    $fuso = fuso_empresa($empresa);
    $inicio = data_local(entrada('inicio', $dados), $fuso, 'Y-m-d\TH:i');
    $fim = data_local(entrada('fim', $dados), $fuso, 'Y-m-d\TH:i');
    $motivo = entrada('motivo', $dados);
    if (!$inicio || !$fim || $fim <= $inicio || $fim <= new DateTimeImmutable('now') || mb_strlen($motivo) > 255) {
        throw new RegraNegocio('Informe um período válido e um motivo de até 255 caracteres.');
    }
    $inicio = data_utc($inicio);
    $fim = data_utc($fim);
    $todosLocais = $unidadeId === null && $profissionalId !== null;
    if (linha('SELECT id FROM agendamentos WHERE empresa_id=? AND (? IS NULL OR profissional_id=?)
        AND (?=1 OR unidade_id <=> ?) AND inicio_utc<? AND fim_utc>? AND ' . RESERVAS_OCUPADAS . ' LIMIT 1',
        [$empresaId, $profissionalId, $profissionalId, (int) $todosLocais, $unidadeId, $fim, $inicio])) {
        throw new RegraNegocio('O período tem atendimentos agendados. Resolva os conflitos antes de bloquear.');
    }
    executar('INSERT INTO bloqueios_agenda (empresa_id,unidade_id,profissional_id,inicio_utc,fim_utc,motivo,criado_pelo_profissional)
        VALUES (?,?,?,?,?,?,?)', [$empresaId, $unidadeId, $profissionalId, $inicio, $fim, $motivo, (int) $pessoal]);
}
