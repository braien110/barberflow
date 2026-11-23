<?php
declare(strict_types=1);

require_once __DIR__ . '/operacao.php';

const TITULOS_AVISO = [
    'SETE_DIAS' => 'Assinatura vence nos próximos 7 dias',
    'TRES_DIAS' => 'Assinatura vence nos próximos 3 dias',
    'UM_DIA' => 'Assinatura vence amanhã',
    'HOJE' => 'Assinatura vence hoje',
    'VENCIDA' => 'Assinatura vencida',
];

function assinaturas_para_aviso(?int $empresaId = null): array
{
    $candidatas = linhas("SELECT a.id,a.empresa_id,a.fim_vigencia,e.nome empresa,e.timezone
        FROM assinaturas a JOIN empresas e ON e.id=a.empresa_id
        WHERE e.status='ATIVA' AND (? IS NULL OR e.id=?) AND a.status IN ('ATIVA','TESTE','ATRASADA','EXPIRADA')
        AND a.inicio_vigencia<=UTC_TIMESTAMP()
        AND a.fim_vigencia BETWEEN DATE_SUB(UTC_TIMESTAMP(),INTERVAL 15 DAY) AND DATE_ADD(UTC_TIMESTAMP(),INTERVAL 8 DAY)
        AND a.id=(SELECT a2.id FROM assinaturas a2 WHERE a2.empresa_id=a.empresa_id
            AND a2.status IN ('ATIVA','TESTE','ATRASADA','EXPIRADA') AND a2.inicio_vigencia<=UTC_TIMESTAMP()
            ORDER BY a2.fim_vigencia DESC,a2.id DESC LIMIT 1)
        AND NOT EXISTS (SELECT 1 FROM assinaturas renovada WHERE renovada.empresa_id=a.empresa_id
            AND renovada.status IN ('ATIVA','TESTE') AND renovada.inicio_vigencia<=a.fim_vigencia AND renovada.fim_vigencia>a.fim_vigencia)",
        [$empresaId, $empresaId]);
    $avisos = [];
    foreach ($candidatas as $assinatura) {
        $fuso = fuso_empresa($assinatura);
        $agora = new DateTimeImmutable('now', $fuso);
        $fim = new DateTimeImmutable($assinatura['fim_vigencia'], new DateTimeZone('UTC'));
        $dias = (int) $agora->setTime(0, 0)->diff($fim->setTimezone($fuso)->setTime(0, 0))->format('%r%a');
        $faixa = match (true) {
            $fim <= $agora => 'VENCIDA',
            $dias === 0 => 'HOJE',
            $dias === 1 => 'UM_DIA',
            $dias <= 3 => 'TRES_DIAS',
            $dias <= 7 => 'SETE_DIAS',
            default => null,
        };
        if ($faixa !== null) {
            $avisos[$assinatura['empresa_id']] = $assinatura + ['faixa' => $faixa];
        }
    }
    return $avisos;
}

function gerar_avisos_assinatura(?int $empresaId = null): int
{
    global $conn;
    $novos = 0;
    foreach (assinaturas_para_aviso($empresaId) as $aviso) {
        executar("INSERT INTO avisos_assinatura (empresa_id,assinatura_id,usuario_id,faixa,fim_vigencia,criado_em_utc)
            SELECT u.empresa_id,a.id,u.id,?,a.fim_vigencia,UTC_TIMESTAMP()
            FROM usuarios u JOIN assinaturas a ON a.empresa_id=u.empresa_id AND a.id=?
            WHERE u.empresa_id=? AND u.papel='gestor' AND u.ativo=1 AND a.fim_vigencia=?
            AND a.status IN ('ATIVA','TESTE','ATRASADA','EXPIRADA')
            ON DUPLICATE KEY UPDATE id=avisos_assinatura.id",
            [$aviso['faixa'], $aviso['id'], $aviso['empresa_id'], $aviso['fim_vigencia']]);
        $novos += $conn->affected_rows;
    }
    return $novos;
}

function avisos_nao_lidos(int $empresaId, int $usuarioId): int
{
    return (int) linha('SELECT COUNT(*) total FROM avisos_assinatura WHERE empresa_id=? AND usuario_id=? AND lido_em_utc IS NULL',
        [$empresaId, $usuarioId])['total'];
}

function marcar_aviso_lido(int $empresaId, int $usuarioId, ?int $id): void
{
    executar('UPDATE avisos_assinatura SET lido_em_utc=UTC_TIMESTAMP()
        WHERE empresa_id=? AND usuario_id=? AND lido_em_utc IS NULL AND (? IS NULL OR id=?)',
        [$empresaId, $usuarioId, $id, $id]);
}

function avisos_remetente(): ?string
{
    $remetente = getenv('BARBERFLOW_EMAIL_REMETENTE') ?: '';
    return filter_var($remetente, FILTER_VALIDATE_EMAIL) ? $remetente : null;
}

function despachar_avisos_assinatura(string $remetente, callable $transportar): array
{
    $totais = ['encaminhados' => 0, 'falhas' => 0, 'descartados' => 0];
    // Uma tentativa interrompida pode já ter sido aceita pelo transporte.
    executar("UPDATE avisos_assinatura SET email_status='FALHOU',email_tentativas=3,email_proxima_tentativa_utc=NULL
        WHERE email_status='ENVIANDO' AND email_proxima_tentativa_utc<=UTC_TIMESTAMP()");
    $fila = linhas("SELECT v.*,u.email,u.ativo,u.papel,e.nome empresa,e.timezone FROM avisos_assinatura v
        JOIN usuarios u ON u.empresa_id=v.empresa_id AND u.id=v.usuario_id JOIN empresas e ON e.id=v.empresa_id
        WHERE v.email_status IN ('PENDENTE','FALHOU') AND v.email_tentativas<3
        AND (v.email_proxima_tentativa_utc IS NULL OR v.email_proxima_tentativa_utc<=UTC_TIMESTAMP())
        ORDER BY v.id LIMIT 100");
    $atuais = assinaturas_para_aviso();
    foreach ($fila as $aviso) {
        $id = (int) $aviso['id'];
        $atual = $atuais[$aviso['empresa_id']] ?? [];
        if (!$aviso['ativo'] || $aviso['papel'] !== 'gestor' || !filter_var($aviso['email'], FILTER_VALIDATE_EMAIL) ||
            ($atual['id'] ?? null) !== $aviso['assinatura_id'] || $atual['faixa'] !== $aviso['faixa'] ||
            $atual['fim_vigencia'] !== $aviso['fim_vigencia']) {
            executar("UPDATE avisos_assinatura SET email_status='DESCARTADO' WHERE id=?", [$id]);
            ++$totais['descartados'];
            continue;
        }
        executar("UPDATE avisos_assinatura SET email_status='ENVIANDO', email_tentativas=email_tentativas+1,
            email_proxima_tentativa_utc=DATE_ADD(UTC_TIMESTAMP(), INTERVAL 20 MINUTE) WHERE id=?", [$id]);
        $data = data_exibida($aviso['fim_vigencia'], fuso_empresa($aviso), 'd/m/Y \à\s H:i');
        $titulo = TITULOS_AVISO[$aviso['faixa']];
        $mensagem = "$titulo\n\nBarbearia: {$aviso['empresa']}\nFim da vigência: $data\n\nAcesse Meu plano no painel BarberFlow para consultar a renovação.";
        $url = getenv('BARBERFLOW_URL_PUBLICA') ?: '';
        if (filter_var($url, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $url)) {
            $mensagem .= "\n\n" . rtrim($url, '/') . '/login.php?destino=plano';
        }
        try {
            $aceito = $transportar($aviso['email'], mb_encode_mimeheader($titulo, 'UTF-8'), $mensagem, [
                'From' => $remetente,
                'MIME-Version' => '1.0',
                'Content-Type' => 'text/plain; charset=UTF-8',
            ]);
        } catch (Throwable) {
            $aceito = false;
        }
        if ($aceito) {
            executar("UPDATE avisos_assinatura SET email_status='ENVIADO',email_enviado_em_utc=UTC_TIMESTAMP(),
                email_proxima_tentativa_utc=NULL WHERE id=?", [$id]);
            ++$totais['encaminhados'];
        } else {
            executar("UPDATE avisos_assinatura SET email_status='FALHOU',
                email_proxima_tentativa_utc=IF(email_tentativas<3,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 1 HOUR),NULL) WHERE id=?", [$id]);
            ++$totais['falhas'];
        }
    }
    return $totais;
}
