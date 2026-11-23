<?php
declare(strict_types=1);

require_once __DIR__ . '/agenda.php';

function profissional_mutacao(int $empresaId, int $profissionalId, int $usuarioId, string $acao, array $dados): string
{
    global $conn;
    return transacao(function () use ($conn, $empresaId, $profissionalId, $usuarioId, $acao, $dados) {
        $perfil = in_array($acao, ['perfil', 'senha'], true);
        $empresa = bloquear_empresa($empresaId, !$perfil);
        exigir_profissional_proprio($empresaId, $profissionalId, $usuarioId);
        if (!$perfil) {
            exigir_assinatura($empresaId);
        }
        switch ($acao) {
            case 'bloqueio':
                criar_bloqueio($empresa, $dados, $profissionalId, null, true);
                return 'Bloqueio pessoal adicionado em todas as suas unidades.';
            case 'remover_bloqueio':
                executar('DELETE FROM bloqueios_agenda WHERE empresa_id=? AND profissional_id=? AND id=? AND criado_pelo_profissional=1 AND fim_utc>UTC_TIMESTAMP()',
                    [$empresaId, $profissionalId, inteiro($dados['id'] ?? null) ?? 0]);
                if (!$conn->affected_rows) {
                    throw new RegraNegocio('Este bloqueio não está disponível para remoção.');
                }
                return 'Bloqueio pessoal removido.';
            case 'perfil':
                $nome = entrada('nome', $dados);
                $telefone = entrada('telefone', $dados);
                if ($nome === '' || mb_strlen($nome) > 160 || ($telefone !== '' && !contato_telefone($telefone))) {
                    throw new RegraNegocio('Confira o nome e o telefone.');
                }
                executar('UPDATE profissionais SET nome=?,telefone=? WHERE empresa_id=? AND id=?',
                    [$nome, contato_telefone($telefone), $empresaId, $profissionalId]);
                executar("UPDATE usuarios SET nome=? WHERE empresa_id=? AND id=? AND papel='profissional'", [$nome, $empresaId, $usuarioId]);
                return 'Perfil atualizado.';
            case 'senha':
                $senha = $dados['senha'] ?? '';
                $atual = $dados['senha_atual'] ?? '';
                $conta = linha('SELECT senha_hash FROM usuarios WHERE empresa_id=? AND id=? FOR UPDATE', [$empresaId, $usuarioId]);
                if (!is_string($atual) || strlen($atual) > 4096 || !password_verify($atual, $conta['senha_hash'])) {
                    throw new RegraNegocio('Confira a senha atual.');
                }
                if (!is_string($senha) || strlen($senha) < 12 || strlen($senha) > 72 || str_contains($senha, "\0") ||
                    $senha !== ($dados['confirmar_senha'] ?? '') || $senha === $atual) {
                    throw new RegraNegocio('Use uma senha nova de 12 a 72 bytes e confirme a digitação.');
                }
                executar('UPDATE usuarios SET senha_hash=? WHERE empresa_id=? AND id=?', [credencial_hash($senha), $empresaId, $usuarioId]);
                return 'Senha atualizada.';
            default:
                throw new RegraNegocio('Operação inválida.');
        }
    });
}

function comissoes_profissional(int $empresaId, int $profissionalId, DateTimeImmutable $mes): array
{
    return linhas("SELECT a.id,c.nome cliente,u.nome unidade,
        SUM(p.valor) recebido,SUM(ROUND(p.valor*COALESCE(a.comissao_percentual,pro.comissao_percentual,0)/100,2)) comissao,
        COALESCE(a.comissao_percentual,pro.comissao_percentual,0) taxa,a.comissao_percentual IS NULL estimativa,
        MAX(p.pago_em_utc) ultimo_pagamento
        FROM pagamentos_atendimentos p JOIN agendamentos a ON a.empresa_id=p.empresa_id AND a.id=p.agendamento_id
        JOIN profissionais pro ON pro.empresa_id=a.empresa_id AND pro.id=a.profissional_id
        JOIN clientes c ON c.empresa_id=a.empresa_id AND c.id=a.cliente_id
        LEFT JOIN unidades u ON u.empresa_id=a.empresa_id AND u.id=a.unidade_id
        WHERE a.empresa_id=? AND a.profissional_id=? AND p.status='PAGO' AND p.pago_em_utc>=? AND p.pago_em_utc<?
        GROUP BY a.id,c.nome,u.nome,a.comissao_percentual,pro.comissao_percentual ORDER BY ultimo_pagamento DESC,a.id DESC",
        [$empresaId, $profissionalId, data_utc($mes), data_utc($mes->modify('first day of next month'))]);
}
