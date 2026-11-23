<?php
declare(strict_types=1);

function h(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

final class RegraNegocio extends RuntimeException {}

function linhas(string $sql, array $params = []): array
{
    global $conn;
    return $conn->execute_query($sql, $params)->fetch_all(MYSQLI_ASSOC);
}

function linha(string $sql, array $params = []): ?array
{
    global $conn;
    return $conn->execute_query($sql, $params)->fetch_assoc();
}

function executar(string $sql, array $params = []): void
{
    global $conn;
    $conn->execute_query($sql, $params);
}

function transacao(callable $operacao): mixed
{
    global $conn;
    $conn->begin_transaction();
    try {
        $resultado = $operacao();
        $conn->commit();
        return $resultado;
    } catch (Throwable $erro) {
        $conn->rollback();
        throw $erro;
    }
}

function bloquear_empresa(int $empresaId, bool $exigirAtiva = true): array
{
    $empresa = linha('SELECT * FROM empresas WHERE id=? FOR UPDATE', [$empresaId]);
    if (!$empresa || ($exigirAtiva && $empresa['status'] !== 'ATIVA')) {
        throw new RegraNegocio('Empresa indisponível.');
    }
    return $empresa;
}

function assinatura_atual(int $empresaId): ?array
{
    return linha(
        "SELECT a.id, a.plano_id, a.status, a.fim_vigencia, p.nome, p.limite_profissionais
         FROM assinaturas a JOIN planos p ON p.id=a.plano_id
         WHERE a.empresa_id=? AND a.status IN ('ATIVA','TESTE')
         AND a.inicio_vigencia<=UTC_TIMESTAMP() AND a.fim_vigencia>UTC_TIMESTAMP()
         ORDER BY a.fim_vigencia DESC,a.id DESC LIMIT 1",
        [$empresaId]
    );
}

function exigir_assinatura(int $empresaId): array
{
    $assinatura = assinatura_atual($empresaId);
    if (empty($assinatura['limite_profissionais'])) {
        throw new RegraNegocio('É necessária uma assinatura ativa para realizar esta operação.');
    }
    return $assinatura;
}

function auditar(?int $empresaId, string $acao, string $entidade, int $id, array $dados = []): void
{
    executar(
        'INSERT INTO logs_auditoria (empresa_id,usuario_id,acao,entidade,entidade_id,metadados_seguros) VALUES (?,?,?,?,?,?)',
        [$empresaId, $_SESSION['usuario']['id'] ?? null, $acao, $entidade, $id, json_encode($dados, JSON_THROW_ON_ERROR)]
    );
}

function entrada(string $chave, array $dados): string
{
    $valor = $dados[$chave] ?? '';
    return is_string($valor) ? trim($valor) : '';
}

function inteiro(mixed $valor, int $min = 1, int $max = PHP_INT_MAX): ?int
{
    $numero = filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
    return $numero === false ? null : $numero;
}

function data_local(string $valor, DateTimeZone $fuso, string $formato = 'Y-m-d'): ?DateTimeImmutable
{
    if (str_contains($valor, "\0")) {
        return null;
    }
    $data = DateTimeImmutable::createFromFormat('!' . $formato, $valor, $fuso);
    return $data && $data->format($formato) === $valor ? $data : null;
}

function fuso_empresa(array $empresa): DateTimeZone
{
    return new DateTimeZone($empresa['timezone']);
}

function data_utc(DateTimeImmutable $data): string
{
    return $data->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
}

function data_exibida(string $utc, DateTimeZone $fuso, string $formato = 'd/m/Y · H:i'): string
{
    return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone($fuso)->format($formato);
}

function reais(string|int|float $valor): string
{
    return 'R$ ' . number_format((float) $valor, 2, ',', '.');
}

function contato_telefone(string $valor): ?string
{
    $numero = preg_replace('/\D/', '', $valor);
    if (!str_starts_with($valor, '+') && in_array(strlen($numero), [10, 11], true)) {
        $numero = '55' . $numero;
    }
    return preg_match('/^[1-9][0-9]{9,14}$/', $numero) ? '+' . $numero : null;
}

function valor_decimal(string $valor): ?string
{
    $valor = str_replace(',', '.', $valor);
    return preg_match('/^\d{1,9}(\.\d{1,2})?$/', $valor) ? $valor : null;
}

function redirecionar(string $caminho, ?string $mensagem = null): never
{
    if ($mensagem !== null) {
        $_SESSION['sucesso'] = $mensagem;
    }
    header('Location: ' . $caminho, true, 303);
    exit;
}

function credencial_hash(string $senha): string
{
    return defined('PASSWORD_ARGON2ID') ? password_hash($senha, PASSWORD_ARGON2ID) : password_hash($senha, PASSWORD_DEFAULT);
}
