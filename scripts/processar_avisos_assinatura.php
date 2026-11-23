<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../backend/conexao.php';
require __DIR__ . '/../backend/avisos.php';

$trava = 'barberflow_avisos_' . substr(hash('sha256', $database), 0, 24);
if (!(int) linha('SELECT GET_LOCK(?,0) obtido', [$trava])['obtido']) {
    echo "Outro processo já está tratando a fila.\n";
    exit;
}
$status = 0;
try {
    $novos = gerar_avisos_assinatura();
    echo "$novos aviso(s) criado(s) no painel.\n";
    $remetente = avisos_remetente();
    if (!in_array('--somente-painel', $argv, true) && $remetente) {
        $resultado = despachar_avisos_assinatura($remetente, 'mail');
        echo json_encode($resultado, JSON_THROW_ON_ERROR) . PHP_EOL;
        $status = $resultado['falhas'] ? 1 : 0;
    }
} catch (Throwable $erro) {
    fwrite(STDERR, "Processamento interrompido: " . $erro->getMessage() . "\n");
    $status = 1;
} finally {
    linha('SELECT RELEASE_LOCK(?)', [$trava]);
}
exit($status);
