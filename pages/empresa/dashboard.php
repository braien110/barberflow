<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/bootstrap.php';
require_once __DIR__ . '/../../backend/gestao.php';
require_once __DIR__ . '/../../backend/caixa.php';
require_once __DIR__ . '/../../backend/avisos.php';
require_once __DIR__ . '/../../views/interface.php';
exigir_papel(['gestor']);

$empresaId = (int) $_SESSION['usuario']['empresa_id'];
$usuarioId = (int) $_SESSION['usuario']['id'];
$empresa = linha('SELECT * FROM empresas WHERE id=?', [$empresaId]);
if (!$empresa) {
    http_response_code(403);
    exit('Empresa indisponível.');
}

$navegacao = [
    'inicio' => ['⌂', 'Visão geral', GESTOR],
    'unidades' => ['⌖', 'Unidades', GESTOR . '?tela=unidades'],
    'agenda' => ['▦', 'Agenda', GESTOR . '?tela=agenda'],
    'clientes' => ['◎', 'Clientes', GESTOR . '?tela=clientes'],
    'equipe' => ['♙', 'Equipe', GESTOR . '?tela=equipe'],
    'servicos' => ['✂', 'Serviços', GESTOR . '?tela=servicos'],
    'horarios' => ['◷', 'Horários', GESTOR . '?tela=horarios'],
    'caixa' => ['＄', 'Caixa', GESTOR . '?tela=caixa'],
    'plano' => ['◇', 'Meu plano', GESTOR . '?tela=plano'],
    'avisos' => ['◌', 'Notificações', GESTOR . '?tela=avisos'],
    'configuracoes' => ['⚙', 'Configurações', GESTOR . '?tela=configuracoes'],
];
$tela = entrada('tela', $_GET);
$tela = isset($navegacao[$tela]) ? $tela : 'inicio';
$portal = portal_local($empresa);
$locais = locais_empresa($empresa, true);
$locaisAtivos = array_values(array_filter($locais, static fn ($local) => $local['ativo']));
$locaisPorId = array_column($locais, null, 'id');
$filtroLocal = entrada('unidade', $_GET);
$filtroLocal = isset($locaisPorId[$filtroLocal]) ? $filtroLocal : '';
$unidadeAgenda = $filtroLocal !== '' ? (int) $filtroLocal : null;
$localFormulario = $locaisPorId[$unidadeAgenda ?? 0];
$localHorario = isset($locaisPorId[$unidadeAgenda ?? 0]) && $locaisPorId[$unidadeAgenda ?? 0]['ativo'] ? ($unidadeAgenda ?? 0) : 0;

$fuso = fuso_empresa($empresa);
$hoje = new DateTimeImmutable('today', $fuso);
$dia = data_local(entrada('dia', $_GET), $fuso) ?? $hoje;
$agora = gmdate('Y-m-d H:i:s');
$erro = '';
$horarios = [];
$dadosReserva = [];
$voltarAgenda = '&unidade=' . $filtroLocal;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();
    $acao = entrada('acao', $_POST);
    try {
        if ($acao === 'ler_aviso' || $acao === 'ler_todos') {
            $id = $acao === 'ler_aviso' ? (inteiro($_POST['id'] ?? null) ?? 0) : null;
            marcar_aviso_lido($empresaId, $usuarioId, $id);
            redirecionar(GESTOR . '?tela=avisos');
        } elseif ($acao === 'consultar' || $acao === 'reservar') {
            $tela = 'agenda';
            $dadosReserva = $_POST;
            $unidadeId = unidade_id($_POST);
            $localFormulario = $unidadeId ? unidade_da_empresa($empresaId, $unidadeId) : $locaisPorId[0];
            if ($acao === 'reservar') {
                reservar($empresaId, $_POST, 'PAINEL', $unidadeId);
                redirecionar(GESTOR . '?tela=agenda&dia=' . rawurlencode(entrada('dia', $_POST)) . '&unidade=' . ($unidadeId ?? 0), 'Agendamento confirmado.');
            }
            exigir_assinatura($empresaId);
            $profissionalId = inteiro($_POST['profissional'] ?? null) ?? 0;
            $itens = selecao_servicos($empresaId, $profissionalId, $_POST['servicos'] ?? null);
            $horarios = horarios_livres($empresa, $profissionalId, entrada('dia', $_POST), array_sum(array_column($itens, 'duracao_minutos')), null, $unidadeId);
        } elseif ($acao === 'caixa' || $acao === 'recebimento') {
            $nonce = entrada('lancamento', $_POST);
            if ($nonce === '' || !hash_equals($_SESSION['caixa_nonce'] ?? '', $nonce)) {
                throw new RegraNegocio('Este formulário já foi usado. Consulte o caixa e tente novamente.');
            }
            $mensagem = caixa_lancar($empresaId, $_POST);
            unset($_SESSION['caixa_nonce']);
            redirecionar(GESTOR . '?tela=caixa', $mensagem);
        } elseif ($acao === 'atendimento') {
            atualizar_agendamento($empresaId, inteiro($_POST['id'] ?? null) ?? 0, entrada('status', $_POST));
            redirecionar(GESTOR . '?tela=agenda&dia=' . $dia->format('Y-m-d') . $voltarAgenda, 'Atendimento atualizado.');
        } else {
            $mensagem = gestor_mutacao($empresaId, $acao, $_POST);
            redirecionar($navegacao[$tela][2] . ($tela === 'horarios' ? '&unidade=' . $localHorario : ''), $mensagem);
        }
    } catch (RegraNegocio $e) {
        $erro = $e->getMessage();
    } catch (mysqli_sql_exception $e) {
        $erro = $e->getCode() === 1062 ? 'O endereço da unidade ou o e-mail informado já está em uso.' : 'Não foi possível salvar. Tente novamente.';
    }
}

$assinatura = assinatura_atual($empresaId);
$limite = (int) ($assinatura['limite_profissionais'] ?? 0);
$podeEditar = $limite > 0 && $empresa['status'] === 'ATIVA';
$totalEquipe = profissionais_ativos($empresaId);
gerar_avisos_assinatura($empresaId);
$naoLidos = avisos_nao_lidos($empresaId, $usuarioId);
$navegacao['avisos'][3] = $naoLidos;

$descricoes = [
    'inicio' => 'Acompanhe a agenda de hoje e organize a operação da sua barbearia.',
    'unidades' => 'Configure endereços, equipe e expediente de cada local de atendimento.',
    'avisos' => 'Acompanhe a renovação da assinatura e os avisos de vencimento.',
    'agenda' => 'Consulte os atendimentos por data e crie reservas no balcão.',
    'clientes' => 'Consulte os contatos e o histórico de visitas dos seus clientes.',
    'equipe' => 'Gerencie os profissionais, o acesso ao painel e os serviços de cada um.',
    'servicos' => 'Defina o catálogo, os preços e a duração dos atendimentos.',
    'horarios' => 'Configure o expediente e reserve períodos para folgas e pausas.',
    'caixa' => 'Registre movimentações e recebimentos que já ocorreram.',
    'plano' => 'Consulte sua assinatura, o vencimento e o uso das vagas.',
    'configuracoes' => 'Atualize as informações de contato e compartilhe seu portal.',
];

inicio_painel($empresa['nome'], $navegacao[$tela][1], $descricoes[$tela], $navegacao, $tela, $empresa['status'] === 'ATIVA' ? $portal : null);
avisos($erro);
if (!$podeEditar): ?><p class="aviso neutro" role="status"><?= $empresa['status'] === 'ATIVA' ? 'Sem assinatura ativa. Consulte o histórico ou acesse Meu plano para regularizar.' : 'Empresa indisponível para novas operações. O histórico continua acessível.' ?></p><?php endif;
require __DIR__ . '/../../views/empresa.php';
fim_painel();
