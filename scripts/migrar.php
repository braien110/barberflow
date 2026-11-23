<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../backend/conexao.php';
require __DIR__ . '/../backend/operacao.php';

$arquivo = __DIR__ . '/../docs/migrations/20261123_unidades_profissionais_avisos.sql';
$trava = 'barberflow_migrar_' . substr(hash('sha256', $database), 0, 24);
if (!(int) linha('SELECT GET_LOCK(?,15) obtido', [$trava])['obtido']) {
    fwrite(STDERR, "Não foi possível obter a trava de migração.\n");
    exit(1);
}

$status = 0;
try {
    foreach (explode(';', file_get_contents($arquivo)) as $comando) {
        $comando = trim($comando);
        if ($comando === '') {
            continue;
        }
        if (preg_match('/^ALTER TABLE (\w+) ADD COLUMN (\w+)/', $comando, $partes) &&
            linha('SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
                WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?', [$partes[1], $partes[2]])) {
            continue;
        }
        executar($comando);
    }
    echo "Estrutura de unidades, profissionais e avisos atualizada.\n";
} catch (Throwable $erro) {
    fwrite(STDERR, "Falha na migração: " . $erro->getMessage() . "\n");
    $status = 1;
} finally {
    linha('SELECT RELEASE_LOCK(?)', [$trava]);
}
exit($status);
