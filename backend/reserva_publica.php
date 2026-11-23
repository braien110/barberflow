<?php
declare(strict_types=1);

require_once __DIR__ . '/agenda.php';

function reserva_publica(string $hash): ?array
{
    return linha(
        'SELECT a.*,e.nome empresa,e.slug,e.timezone,p.nome profissional,t.usado_em_utc,un.nome unidade,un.slug unidade_slug,un.endereco unidade_endereco,e.endereco principal_endereco,
         TIMESTAMPDIFF(MINUTE,a.inicio_utc,a.fim_utc) duracao,
         (SELECT GROUP_CONCAT(s.nome ORDER BY i.ordem SEPARATOR " · ") FROM agendamento_servicos i
          JOIN servicos s ON s.empresa_id=i.empresa_id AND s.id=i.servico_id
          WHERE i.empresa_id=a.empresa_id AND i.agendamento_id=a.id) servicos
         FROM tokens_agendamento t JOIN agendamentos a ON a.empresa_id=t.empresa_id AND a.id=t.agendamento_id
         JOIN empresas e ON e.id=a.empresa_id JOIN profissionais p ON p.empresa_id=a.empresa_id AND p.id=a.profissional_id
         LEFT JOIN unidades un ON un.empresa_id=a.empresa_id AND un.id=a.unidade_id
         WHERE t.token_hash=? AND t.expira_em_utc>UTC_TIMESTAMP() AND t.revogado_em_utc IS NULL', [$hash]
    );
}

function reserva_pode_alterar(array $reserva): bool
{
    return !$reserva['usado_em_utc'] && $reserva['status'] === 'CONFIRMADO' && $reserva['inicio_utc'] > gmdate('Y-m-d H:i:s');
}

function cancelar_reserva_publica(array $reserva, string $hash): void
{
    global $conn;
    transacao(function () use ($reserva, $hash, $conn) {
        bloquear_empresa((int) $reserva['empresa_id'], false);
        executar("UPDATE agendamentos a JOIN tokens_agendamento t ON t.empresa_id=a.empresa_id AND t.agendamento_id=a.id
            SET a.status='CANCELADO', a.cancelado_em_utc=UTC_TIMESTAMP(),t.usado_em_utc=UTC_TIMESTAMP()
            WHERE t.token_hash=? AND t.empresa_id=? AND t.expira_em_utc>UTC_TIMESTAMP()
            AND t.revogado_em_utc IS NULL AND t.usado_em_utc IS NULL
            AND a.status='CONFIRMADO' AND a.inicio_utc>UTC_TIMESTAMP()", [$hash, $reserva['empresa_id']]);
        if (!$conn->affected_rows) {
            throw new RegraNegocio('O prazo de cancelamento terminou ou a reserva já mudou de situação.');
        }
    });
}

function horarios_remarcacao(array $empresa, array $reserva, string $dia): array
{
    $horarios = horarios_livres($empresa, (int) $reserva['profissional_id'], $dia, (int) $reserva['duracao'], (int) $reserva['id'], $reserva['unidade_id'] ? (int) $reserva['unidade_id'] : null);
    unset($horarios[$reserva['inicio_utc']]);
    return $horarios;
}

function remarcar_reserva_publica(array $reserva, string $hash, string $dia, string $horario): void
{
    transacao(function () use ($reserva, $hash, $dia, $horario) {
        $empresaId = (int) $reserva['empresa_id'];
        $empresa = bloquear_empresa($empresaId);
        exigir_assinatura($empresaId);
        $atual = reserva_publica($hash);
        if (!$atual || !reserva_pode_alterar($atual) || $atual['inicio_utc'] !== $reserva['inicio_utc']) {
            throw new RegraNegocio('A reserva já mudou de situação. Atualize a página para consultar.');
        }
        $horarios = horarios_remarcacao($empresa, $atual, $dia);
        if (!isset($horarios[$horario])) {
            throw new RegraNegocio('Esse horário ficou indisponível. Consulte os horários novamente.');
        }
        $fim = data_utc($horarios[$horario]['fim']);
        executar('UPDATE agendamentos SET inicio_utc=?,fim_utc=? WHERE empresa_id=? AND id=?',
            [$horario, $fim, $empresaId, $atual['id']]);
        executar('UPDATE tokens_agendamento SET expira_em_utc=DATE_ADD(?,INTERVAL 7 DAY) WHERE empresa_id=? AND token_hash=?',
            [$fim, $empresaId, $hash]);
        // O link público identifica a reserva, sem atribuir a mudança a um usuário do painel.
        executar("INSERT INTO logs_auditoria (empresa_id,acao,entidade,entidade_id,metadados_seguros)
            VALUES (?,'REMARCAR_PORTAL','agendamentos',?,?)",
            [$empresaId, $atual['id'], json_encode(['inicio_anterior_utc' => $atual['inicio_utc'], 'inicio_novo_utc' => $horario], JSON_THROW_ON_ERROR)]);
    });
}
