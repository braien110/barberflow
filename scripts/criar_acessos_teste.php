<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../backend/conexao.php';
$adminEmail='admin-teste@barberflow.local'; $gestorEmail='gestor-teste@barberflow.local';
$senhaAdmin=bin2hex(random_bytes(10)); $senhaGestor=bin2hex(random_bytes(10));
try {
    $conn->begin_transaction();
    $s=$conn->prepare('SELECT id FROM usuarios WHERE email IN (?,?)'); $s->bind_param('ss',$adminEmail,$gestorEmail); $s->execute();
    if ($s->get_result()->num_rows) throw new RuntimeException('As contas de demonstração já existem; nenhuma alteração foi feita.');
    $s=$conn->prepare("SELECT id FROM empresas WHERE slug='barbearia-demonstracao'"); $s->execute();
    if ($s->get_result()->num_rows) throw new RuntimeException('O endereço de demonstração já existe; nenhuma alteração foi feita.');
    $s=$conn->prepare("INSERT INTO planos (nome,preco,periodicidade,limite_profissionais) VALUES ('Demonstração',0,'MENSAL',3)"); $s->execute(); $plano=(int)$conn->insert_id;
    $s=$conn->prepare("INSERT INTO empresas (nome,slug) VALUES ('Barbearia Demonstração','barbearia-demonstracao')"); $s->execute(); $empresa=(int)$conn->insert_id;
    $s=$conn->prepare("INSERT INTO assinaturas (empresa_id,plano_id,status,inicio_vigencia,fim_vigencia) VALUES (?,?,'TESTE',UTC_TIMESTAMP(),DATE_ADD(UTC_TIMESTAMP(), INTERVAL 30 DAY))"); $s->bind_param('ii',$empresa,$plano); $s->execute();
    $senha=password_hash($senhaAdmin,PASSWORD_DEFAULT); $s=$conn->prepare("INSERT INTO usuarios (nome,email,senha_hash,papel) VALUES ('Administrador de Teste',?,?,'superadmin')"); $s->bind_param('ss',$adminEmail,$senha); $s->execute();
    $senha=password_hash($senhaGestor,PASSWORD_DEFAULT); $s=$conn->prepare("INSERT INTO usuarios (empresa_id,nome,email,senha_hash,papel) VALUES (?,'Gestor de Teste',?,?,'gestor')"); $s->bind_param('iss',$empresa,$gestorEmail,$senha); $s->execute();
    $s=$conn->prepare("INSERT INTO profissionais (empresa_id,nome) VALUES (?,'Profissional Demonstração')"); $s->bind_param('i',$empresa); $s->execute();
    $s=$conn->prepare("INSERT INTO servicos (empresa_id,nome,preco_atual,duracao_minutos) VALUES (?,'Corte demonstração',35.00,30)"); $s->bind_param('i',$empresa); $s->execute();
    $conn->commit();
    echo "Administrador: $adminEmail\nSenha: $senhaAdmin\nGestor: $gestorEmail\nSenha: $senhaGestor\n";
} catch (Throwable $e) { $conn->rollback(); fwrite(STDERR,$e->getMessage()."\n"); exit(1); }
