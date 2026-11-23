<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/bootstrap.php';
require_once __DIR__ . '/../../backend/profissional.php';
require_once __DIR__ . '/../../views/interface.php';
exigir_papel(['profissional']);

$empresaId = (int) $_SESSION['usuario']['empresa_id'];
$usuarioId = (int) $_SESSION['usuario']['id'];
$empresa = linha('SELECT * FROM empresas WHERE id=?', [$empresaId]);
$profissional = linha('SELECT * FROM profissionais WHERE empresa_id=? AND usuario_id=? AND ativo=1', [$empresaId, $usuarioId]);
$profissionalId = (int) ($profissional['id'] ?? 0);
$fuso = fuso_empresa($empresa);
$hoje = new DateTimeImmutable('today', $fuso);
$dia = data_local(entrada('dia', $_GET), $fuso) ?? $hoje;
$podeEditar = $empresa['status'] === 'ATIVA' && !empty(assinatura_atual($empresaId)['limite_profissionais']);

$navegacao = [
    'agenda' => ['▦', 'Minha agenda', PROFISSIONAL],
    'disponibilidade' => ['◷', 'Disponibilidade', PROFISSIONAL . '?tela=disponibilidade'],
    'comissoes' => ['＄', 'Minhas comissões', PROFISSIONAL . '?tela=comissoes'],
    'perfil' => ['◎', 'Meu perfil', PROFISSIONAL . '?tela=perfil'],
];
$descricoes = [
    'agenda' => 'Organize seus horários, marque atendimentos e acompanhe sua rotina por unidade.',
    'disponibilidade' => 'Consulte onde você atende e bloqueie períodos em que estará indisponível.',
    'comissoes' => 'Acompanhe sua comissão sobre os pagamentos registrados no caixa.',
    'perfil' => 'Atualize seus dados de contato e a senha de acesso.',
];
$tela = entrada('tela', $_GET);
$tela = isset($navegacao[$tela]) ? $tela : 'agenda';
$locais = $profissional ? locais_profissional($empresa, $profissionalId) : [];
$locaisPorId = array_column($locais, null, 'id');
$filtroLocal = entrada('unidade', $_GET);
$filtroLocal = isset($locaisPorId[$filtroLocal]) ? $filtroLocal : '';
$localSelecionado = $locaisPorId[$filtroLocal] ?? ($locais[0] ?? null);
$horarios = [];
$dadosReserva = [];
$erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();
    try {
        if (!$profissional) {
            throw new RegraNegocio('Peça ao gestor para vincular sua conta ao cadastro profissional.');
        }
        $acao = entrada('acao', $_POST);
        if ($acao === 'atendimento') {
            $status = entrada('status', $_POST);
            atualizar_agendamento($empresaId, inteiro($_POST['id'] ?? null) ?? 0, $status, $profissionalId, $usuarioId);
            redirecionar(PROFISSIONAL . '?dia=' . $dia->format('Y-m-d') . '&unidade=' . $filtroLocal,
                $status === 'CONCLUIDO' ? 'Atendimento concluído.' : 'Atendimento cancelado.');
        }
        if ($acao === 'consultar' || $acao === 'reservar') {
            $tela = 'agenda';
            $unidadeId = unidade_id($_POST);
            $localSelecionado = $locaisPorId[$unidadeId ?? 0] ?? throw new RegraNegocio('Selecione uma unidade em que você atende.');
            $dadosReserva = array_replace($_POST, ['profissional' => (string) $profissionalId]);
            if ($acao === 'reservar') {
                reservar($empresaId, $dadosReserva, 'PAINEL', $unidadeId, $usuarioId);
                redirecionar(PROFISSIONAL . '?dia=' . rawurlencode(entrada('dia', $dadosReserva)) . '&unidade=' . ($unidadeId ?? 0),
                    'Agendamento confirmado.');
            }
            if (!$podeEditar) {
                throw new RegraNegocio('A agenda está indisponível para novas reservas.');
            }
            $itens = selecao_servicos($empresaId, $profissionalId, $dadosReserva['servicos'] ?? null);
            $horarios = horarios_livres($empresa, $profissionalId, entrada('dia', $dadosReserva),
                array_sum(array_column($itens, 'duracao_minutos')), null, $unidadeId);
        } else {
            $mensagem = profissional_mutacao($empresaId, $profissionalId, $usuarioId, $acao, $_POST);
            if ($acao === 'perfil') {
                $_SESSION['usuario']['nome'] = entrada('nome', $_POST);
            } elseif ($acao === 'senha') {
                session_regenerate_id(true);
                unset($_SESSION['csrf']);
            }
            redirecionar($navegacao[$tela][2], $mensagem);
        }
    } catch (RegraNegocio $e) {
        $erro = $e->getMessage();
    } catch (mysqli_sql_exception) {
        $erro = 'Não foi possível salvar. Tente novamente.';
    }
}

inicio_painel($empresa['nome'], $navegacao[$tela][1], $descricoes[$tela], $navegacao, $tela);
avisos($erro);
if (!$profissional) {
    estado_vazio('Perfil sem agenda vinculada', 'Peça ao gestor para associar esta conta ao seu cadastro profissional.');
} else {
    require __DIR__ . '/../../views/profissional.php';
}
fim_painel();
