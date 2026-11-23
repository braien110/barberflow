<?php
declare(strict_types=1);

require_once __DIR__ . '/operacao.php';

const FORMAS_PAGAMENTO = ['PIX' => 'Pix', 'DINHEIRO' => 'Dinheiro', 'CREDITO' => 'Crédito', 'DEBITO' => 'Débito', 'OUTRO' => 'Outro'];

function caixa_lancar(int $empresaId, array $dados): string
{
    global $conn;
    $forma = entrada('forma', $dados);
    if (!isset(FORMAS_PAGAMENTO[$forma])) {
        throw new RegraNegocio('Selecione a forma de pagamento.');
    }
    return transacao(function () use ($conn, $empresaId, $dados, $forma) {
        bloquear_empresa($empresaId);
        exigir_assinatura($empresaId);
        if (entrada('acao', $dados) === 'recebimento') {
            $id = inteiro($dados['id'] ?? null) ?? 0;
            $atendimento = linha("SELECT a.valor_total-COALESCE((
                SELECT SUM(p.valor) FROM pagamentos_atendimentos p
                WHERE p.empresa_id=a.empresa_id AND p.agendamento_id=a.id AND p.status='PAGO'),0) pendente
                FROM agendamentos a WHERE a.empresa_id=? AND a.id=? AND a.status='CONCLUIDO'", [$empresaId, $id]);
            if (!$atendimento || (float) $atendimento['pendente'] <= 0) {
                throw new RegraNegocio('Este atendimento não possui saldo disponível para recebimento.');
            }
            $valor = $atendimento['pendente'];
            executar("INSERT INTO pagamentos_atendimentos (empresa_id,agendamento_id,valor,status,forma_pagamento,pago_em_utc)
                VALUES (?,?,?,'PAGO',?,UTC_TIMESTAMP())", [$empresaId, $id, $valor, $forma]);
            $pagamento = (int) $conn->insert_id;
            executar("INSERT INTO financeiro_movimentacoes
                (empresa_id,agendamento_id,pagamento_atendimento_id,tipo,categoria,valor,forma_pagamento,data_movimentacao_utc)
                VALUES (?,?,?,'ENTRADA','Atendimento',?,?,UTC_TIMESTAMP())", [$empresaId, $id, $pagamento, $valor, $forma]);
            auditar($empresaId, 'REGISTRAR_RECEBIMENTO', 'pagamentos_atendimentos', $pagamento);
            return 'Recebimento registrado no caixa.';
        }

        $tipo = entrada('tipo', $dados);
        $categoria = entrada('categoria', $dados);
        $descricao = entrada('descricao', $dados);
        $valor = valor_decimal(entrada('valor', $dados));
        if (!in_array($tipo, ['ENTRADA', 'SAIDA'], true) || $valor === null || (float) $valor <= 0 ||
            $categoria === '' || mb_strlen($categoria) > 100 || mb_strlen($descricao) > 255) {
            throw new RegraNegocio('Informe o tipo, a categoria e um valor maior que zero.');
        }
        executar('INSERT INTO financeiro_movimentacoes (empresa_id,tipo,categoria,descricao,valor,forma_pagamento,data_movimentacao_utc)
            VALUES (?,?,?,?,?,?,UTC_TIMESTAMP())', [$empresaId, $tipo, $categoria, $descricao, $valor, $forma]);
        auditar($empresaId, 'LANCAR', 'financeiro_movimentacoes', (int) $conn->insert_id);
        return 'Movimentação registrada.';
    });
}

function atendimento_a_receber(int $empresaId): array
{
    return linhas("SELECT a.id,a.inicio_utc,c.nome,a.valor_total-COALESCE((
        SELECT SUM(p.valor) FROM pagamentos_atendimentos p
        WHERE p.empresa_id=a.empresa_id AND p.agendamento_id=a.id AND p.status='PAGO'),0) pendente
        FROM agendamentos a JOIN clientes c ON c.empresa_id=a.empresa_id AND c.id=a.cliente_id
        WHERE a.empresa_id=? AND a.status='CONCLUIDO' HAVING pendente>0 ORDER BY a.inicio_utc DESC LIMIT 50", [$empresaId]);
}
