-- ============================================================
-- SAAS BARBEARIAS | ESQUEMA MYSQL 8.0.16+
-- Compatível com importação pelo phpMyAdmin
-- Charset: utf8mb4 | Engine: InnoDB
-- Versão: 1.0 | Base: arquitetura revisada v2.0
-- ============================================================
-- IMPORTANTE: use banco novo. O script NÃO apaga tabelas existentes.
-- Para MariaDB, confira compatibilidade de CHECK antes de importar.
-- Todas as datas *_utc são armazenadas em UTC pelo PHP.
-- Valores monetários usam DECIMAL, nunca FLOAT.

CREATE DATABASE IF NOT EXISTS `saas_barbearia`
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `saas_barbearia`;
-- Depois de importar a estrutura inicial, execute scripts/migrar.php para habilitar os módulos atuais.
SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- 01. Empresas / tenants
CREATE TABLE empresas (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(160) NOT NULL,
  slug VARCHAR(120) NOT NULL,
  telefone_whatsapp VARCHAR(20) NULL,
  timezone VARCHAR(64) NOT NULL DEFAULT 'America/Sao_Paulo',
  status ENUM('ATIVA','SUSPENSA','ENCERRADA') NOT NULL DEFAULT 'ATIVA',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_empresas_slug (slug),
  KEY idx_empresas_status (status)
) ENGINE=InnoDB;

-- 02. Usuários de login
CREATE TABLE usuarios (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id BIGINT UNSIGNED NULL,
  nome VARCHAR(160) NOT NULL,
  email VARCHAR(190) NOT NULL,
  senha_hash VARCHAR(255) NOT NULL,
  papel ENUM('superadmin','gestor','profissional') NOT NULL,
  ativo BOOLEAN NOT NULL DEFAULT TRUE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_usuarios_email (email),
  UNIQUE KEY uq_usuarios_empresa_id (empresa_id,id),
  KEY idx_usuarios_empresa_papel (empresa_id,papel),
  CONSTRAINT fk_usuarios_empresa FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE RESTRICT,
  CONSTRAINT chk_usuarios_papel_empresa CHECK (
    (papel = 'superadmin' AND empresa_id IS NULL) OR
    (papel <> 'superadmin' AND empresa_id IS NOT NULL)
  )
) ENGINE=InnoDB;

-- 03. Profissionais
CREATE TABLE profissionais (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id BIGINT UNSIGNED NOT NULL,
  usuario_id BIGINT UNSIGNED NULL,
  nome VARCHAR(160) NOT NULL,
  telefone VARCHAR(20) NULL,
  comissao_percentual DECIMAL(5,2) NULL,
  ativo BOOLEAN NOT NULL DEFAULT TRUE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_profissionais_empresa_id (empresa_id,id),
  UNIQUE KEY uq_profissionais_empresa_usuario (empresa_id,usuario_id),
  KEY idx_profissionais_empresa_ativo (empresa_id,ativo),
  CONSTRAINT fk_profissionais_empresa FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE RESTRICT,
  CONSTRAINT fk_profissionais_usuario FOREIGN KEY (empresa_id,usuario_id) REFERENCES usuarios(empresa_id,id) ON DELETE RESTRICT,
  CONSTRAINT chk_profissionais_comissao CHECK (comissao_percentual IS NULL OR (comissao_percentual BETWEEN 0 AND 100))
) ENGINE=InnoDB;

-- 04. Serviços
CREATE TABLE servicos (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id BIGINT UNSIGNED NOT NULL,
  nome VARCHAR(160) NOT NULL,
  descricao TEXT NULL,
  preco_atual DECIMAL(12,2) NOT NULL,
  duracao_minutos SMALLINT UNSIGNED NOT NULL,
  ativo BOOLEAN NOT NULL DEFAULT TRUE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_servicos_empresa_id (empresa_id,id),
  KEY idx_servicos_empresa_ativo (empresa_id,ativo),
  CONSTRAINT fk_servicos_empresa FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE RESTRICT,
  CONSTRAINT chk_servicos_preco CHECK (preco_atual >= 0),
  CONSTRAINT chk_servicos_duracao CHECK (duracao_minutos > 0)
) ENGINE=InnoDB;

-- 05. Serviços habilitados para cada profissional
CREATE TABLE profissionais_servicos (
  empresa_id BIGINT UNSIGNED NOT NULL,
  profissional_id BIGINT UNSIGNED NOT NULL,
  servico_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (profissional_id,servico_id),
  KEY idx_profserv_empresa_servico (empresa_id,servico_id),
  CONSTRAINT fk_profserv_profissional FOREIGN KEY (empresa_id,profissional_id) REFERENCES profissionais(empresa_id,id) ON DELETE RESTRICT,
  CONSTRAINT fk_profserv_servico FOREIGN KEY (empresa_id,servico_id) REFERENCES servicos(empresa_id,id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 06. Expediente geral (0=domingo, 6=sábado); múltiplos turnos/dia
CREATE TABLE horarios_funcionamento (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id BIGINT UNSIGNED NOT NULL,
  dia_semana TINYINT UNSIGNED NOT NULL,
  inicio_local TIME NOT NULL,
  fim_local TIME NOT NULL,
  ativo BOOLEAN NOT NULL DEFAULT TRUE,
  UNIQUE KEY uq_hfunc_empresa_id (empresa_id,id),
  KEY idx_hfunc_empresa_dia (empresa_id,dia_semana,ativo),
  CONSTRAINT fk_hfunc_empresa FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE RESTRICT,
  CONSTRAINT chk_hfunc_dia CHECK (dia_semana <= 6),
  CONSTRAINT chk_hfunc_periodo CHECK (inicio_local < fim_local)
) ENGINE=InnoDB;

-- 07. Expediente individual (0=domingo, 6=sábado)
CREATE TABLE horarios_profissionais (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id BIGINT UNSIGNED NOT NULL,
  profissional_id BIGINT UNSIGNED NOT NULL,
  dia_semana TINYINT UNSIGNED NOT NULL,
  inicio_local TIME NOT NULL,
  fim_local TIME NOT NULL,
  ativo BOOLEAN NOT NULL DEFAULT TRUE,
  UNIQUE KEY uq_hprof_empresa_id (empresa_id,id),
  KEY idx_hprof_agenda (empresa_id,profissional_id,dia_semana,ativo),
  CONSTRAINT fk_hprof_profissional FOREIGN KEY (empresa_id,profissional_id) REFERENCES profissionais(empresa_id,id) ON DELETE RESTRICT,
  CONSTRAINT chk_hprof_dia CHECK (dia_semana <= 6),
  CONSTRAINT chk_hprof_periodo CHECK (inicio_local < fim_local)
) ENGINE=InnoDB;

-- 08. Folgas, férias e bloqueios gerais ou individuais
CREATE TABLE bloqueios_agenda (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id BIGINT UNSIGNED NOT NULL,
  profissional_id BIGINT UNSIGNED NULL,
  inicio_utc DATETIME NOT NULL,
  fim_utc DATETIME NOT NULL,
  motivo VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_bloqueios_empresa_id (empresa_id,id),
  KEY idx_bloqueios_periodo (empresa_id,profissional_id,inicio_utc,fim_utc),
  CONSTRAINT fk_bloqueios_empresa FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE RESTRICT,
  CONSTRAINT fk_bloqueios_profissional FOREIGN KEY (empresa_id,profissional_id) REFERENCES profissionais(empresa_id,id) ON DELETE RESTRICT,
  CONSTRAINT chk_bloqueios_periodo CHECK (inicio_utc < fim_utc)
) ENGINE=InnoDB;

-- 09. Clientes (telefone é identificador operacional, NÃO autenticação)
CREATE TABLE clientes (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id BIGINT UNSIGNED NOT NULL,
  nome VARCHAR(160) NOT NULL,
  telefone_e164 VARCHAR(20) NOT NULL,
  observacoes TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_clientes_empresa_id (empresa_id,id),
  UNIQUE KEY uq_clientes_empresa_telefone (empresa_id,telefone_e164),
  CONSTRAINT fk_clientes_empresa FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 10. Agendamentos; intervalos semiabertos [inicio,fim)
CREATE TABLE agendamentos (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id BIGINT UNSIGNED NOT NULL,
  cliente_id BIGINT UNSIGNED NOT NULL,
  profissional_id BIGINT UNSIGNED NOT NULL,
  inicio_utc DATETIME NOT NULL,
  fim_utc DATETIME NOT NULL,
  valor_total DECIMAL(12,2) NOT NULL DEFAULT 0,
  status ENUM('PENDENTE_CONFIRMACAO','CONFIRMADO','PENDENTE_APROVACAO','CONCLUIDO','CANCELADO','RECUSADO','EXPIRADO') NOT NULL DEFAULT 'CONFIRMADO',
  origem ENUM('PORTAL','PAINEL','RECORRENCIA') NOT NULL DEFAULT 'PORTAL',
  confirmacao_expira_em_utc DATETIME NULL,
  cancelado_em_utc DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_agendamentos_empresa_id (empresa_id,id),
  KEY idx_agendamentos_disponibilidade (empresa_id,profissional_id,inicio_utc,fim_utc,status),
  KEY idx_agendamentos_cliente (empresa_id,cliente_id,inicio_utc),
  KEY idx_agendamentos_status (empresa_id,status,inicio_utc),
  CONSTRAINT fk_agendamentos_cliente FOREIGN KEY (empresa_id,cliente_id) REFERENCES clientes(empresa_id,id) ON DELETE RESTRICT,
  CONSTRAINT fk_agendamentos_profissional FOREIGN KEY (empresa_id,profissional_id) REFERENCES profissionais(empresa_id,id) ON DELETE RESTRICT,
  CONSTRAINT chk_agendamentos_periodo CHECK (inicio_utc < fim_utc),
  CONSTRAINT chk_agendamentos_valor CHECK (valor_total >= 0)
) ENGINE=InnoDB;

-- 11. Itens e preços históricos de cada reserva
CREATE TABLE agendamento_servicos (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id BIGINT UNSIGNED NOT NULL,
  agendamento_id BIGINT UNSIGNED NOT NULL,
  servico_id BIGINT UNSIGNED NOT NULL,
  preco_aplicado DECIMAL(12,2) NOT NULL,
  duracao_aplicada_minutos SMALLINT UNSIGNED NOT NULL,
  ordem SMALLINT UNSIGNED NOT NULL,
  UNIQUE KEY uq_agserv_empresa_id (empresa_id,id),
  UNIQUE KEY uq_agserv_ordem (agendamento_id,ordem),
  KEY idx_agserv_servico (empresa_id,servico_id),
  CONSTRAINT fk_agserv_agendamento FOREIGN KEY (empresa_id,agendamento_id) REFERENCES agendamentos(empresa_id,id) ON DELETE RESTRICT,
  CONSTRAINT fk_agserv_servico FOREIGN KEY (empresa_id,servico_id) REFERENCES servicos(empresa_id,id) ON DELETE RESTRICT,
  CONSTRAINT chk_agserv_preco CHECK (preco_aplicado >= 0),
  CONSTRAINT chk_agserv_duracao CHECK (duracao_aplicada_minutos > 0)
) ENGINE=InnoDB;

-- 12. Tokens de gerenciamento de reserva: guardar somente SHA-256
CREATE TABLE tokens_agendamento (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id BIGINT UNSIGNED NOT NULL,
  agendamento_id BIGINT UNSIGNED NOT NULL,
  token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  expira_em_utc DATETIME NOT NULL,
  usado_em_utc DATETIME NULL,
  revogado_em_utc DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_tokens_agendamento_hash (token_hash),
  KEY idx_tokens_agendamento (empresa_id,agendamento_id),
  CONSTRAINT fk_tokens_agendamento FOREIGN KEY (empresa_id,agendamento_id) REFERENCES agendamentos(empresa_id,id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 13. Planos comerciais do SaaS
CREATE TABLE planos (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(100) NOT NULL,
  preco DECIMAL(12,2) NOT NULL,
  periodicidade ENUM('MENSAL','TRIMESTRAL','ANUAL') NOT NULL,
  limite_profissionais INT UNSIGNED NULL,
  ativo BOOLEAN NOT NULL DEFAULT TRUE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT chk_planos_preco CHECK (preco >= 0),
  CONSTRAINT chk_planos_limite CHECK (limite_profissionais IS NULL OR limite_profissionais > 0)
) ENGINE=InnoDB;

-- 14. Histórico de assinaturas
CREATE TABLE assinaturas (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id BIGINT UNSIGNED NOT NULL,
  plano_id BIGINT UNSIGNED NOT NULL,
  status ENUM('TESTE','ATIVA','ATRASADA','CANCELADA','EXPIRADA') NOT NULL DEFAULT 'TESTE',
  inicio_vigencia DATETIME NOT NULL,
  fim_vigencia DATETIME NOT NULL,
  periodo_tolerancia_ate DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_assinaturas_empresa_id (empresa_id,id),
  KEY idx_assinaturas_empresa_status (empresa_id,status,fim_vigencia),
  CONSTRAINT fk_assinaturas_empresa FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE RESTRICT,
  CONSTRAINT fk_assinaturas_plano FOREIGN KEY (plano_id) REFERENCES planos(id) ON DELETE RESTRICT,
  CONSTRAINT chk_assinaturas_periodo CHECK (inicio_vigencia < fim_vigencia)
) ENGINE=InnoDB;

-- 15. Pagamentos das assinaturas do SaaS
CREATE TABLE pagamentos_assinaturas (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  assinatura_id BIGINT UNSIGNED NOT NULL,
  valor DECIMAL(12,2) NOT NULL,
  status ENUM('PENDENTE','PAGO','FALHOU','CANCELADO','ESTORNADO') NOT NULL DEFAULT 'PENDENTE',
  provedor VARCHAR(60) NULL,
  referencia_externa VARCHAR(190) NULL,
  pago_em_utc DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_pagassin_provedor_ref (provedor,referencia_externa),
  KEY idx_pagassin_assinatura (assinatura_id,status),
  CONSTRAINT fk_pagassin_assinatura FOREIGN KEY (assinatura_id) REFERENCES assinaturas(id) ON DELETE RESTRICT,
  CONSTRAINT chk_pagassin_valor CHECK (valor >= 0)
) ENGINE=InnoDB;

-- 16. Pagamentos efetivos de atendimentos (separados do status do serviço)
CREATE TABLE pagamentos_atendimentos (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id BIGINT UNSIGNED NOT NULL,
  agendamento_id BIGINT UNSIGNED NOT NULL,
  valor DECIMAL(12,2) NOT NULL,
  status ENUM('PENDENTE','PAGO','ESTORNADO') NOT NULL DEFAULT 'PENDENTE',
  forma_pagamento ENUM('PIX','DINHEIRO','CREDITO','DEBITO','OUTRO') NULL,
  referencia_externa VARCHAR(190) NULL,
  pago_em_utc DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_pagatend_empresa_id (empresa_id,id),
  UNIQUE KEY uq_pagatend_empresa_ref (empresa_id,referencia_externa),
  KEY idx_pagatend_agendamento (empresa_id,agendamento_id,status),
  CONSTRAINT fk_pagatend_agendamento FOREIGN KEY (empresa_id,agendamento_id) REFERENCES agendamentos(empresa_id,id) ON DELETE RESTRICT,
  CONSTRAINT chk_pagatend_valor CHECK (valor > 0)
) ENGINE=InnoDB;

-- 17. Lançamentos de caixa (pagamento opcional vinculado, evita duplicidade)
CREATE TABLE financeiro_movimentacoes (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id BIGINT UNSIGNED NOT NULL,
  agendamento_id BIGINT UNSIGNED NULL,
  pagamento_atendimento_id BIGINT UNSIGNED NULL,
  tipo ENUM('ENTRADA','SAIDA') NOT NULL,
  categoria VARCHAR(100) NOT NULL,
  descricao VARCHAR(255) NULL,
  valor DECIMAL(12,2) NOT NULL,
  forma_pagamento ENUM('PIX','DINHEIRO','CREDITO','DEBITO','OUTRO') NULL,
  data_movimentacao_utc DATETIME NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_fin_empresa_id (empresa_id,id),
  UNIQUE KEY uq_fin_pagamento (empresa_id,pagamento_atendimento_id),
  KEY idx_fin_periodo (empresa_id,data_movimentacao_utc,tipo),
  KEY idx_fin_agendamento (empresa_id,agendamento_id),
  CONSTRAINT fk_fin_empresa FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE RESTRICT,
  CONSTRAINT fk_fin_agendamento FOREIGN KEY (empresa_id,agendamento_id) REFERENCES agendamentos(empresa_id,id) ON DELETE RESTRICT,
  CONSTRAINT fk_fin_pagamento FOREIGN KEY (empresa_id,pagamento_atendimento_id) REFERENCES pagamentos_atendimentos(empresa_id,id) ON DELETE RESTRICT,
  CONSTRAINT chk_fin_valor CHECK (valor > 0)
) ENGINE=InnoDB;

-- 18. Mensagens / notificações (fase posterior)
CREATE TABLE notificacoes (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id BIGINT UNSIGNED NOT NULL,
  agendamento_id BIGINT UNSIGNED NULL,
  canal ENUM('WHATSAPP','EMAIL','SISTEMA') NOT NULL,
  tipo VARCHAR(80) NOT NULL,
  destinatario VARCHAR(190) NOT NULL,
  status ENUM('PENDENTE','ENVIANDO','ENVIADA','ENTREGUE','FALHOU') NOT NULL DEFAULT 'PENDENTE',
  id_externo VARCHAR(190) NULL,
  tentativas SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  enviado_em_utc DATETIME NULL,
  UNIQUE KEY uq_notificacoes_empresa_id (empresa_id,id),
  KEY idx_notificacoes_fila (status,created_at),
  KEY idx_notificacoes_agendamento (empresa_id,agendamento_id),
  CONSTRAINT fk_notificacoes_empresa FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE RESTRICT,
  CONSTRAINT fk_notificacoes_agendamento FOREIGN KEY (empresa_id,agendamento_id) REFERENCES agendamentos(empresa_id,id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 19. Eventos de webhooks recebidos: idempotência por provedor
CREATE TABLE webhook_eventos (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  provedor VARCHAR(60) NOT NULL,
  evento_externo_id VARCHAR(190) NOT NULL,
  recebido_em_utc TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  processado_em_utc DATETIME NULL,
  status ENUM('RECEBIDO','PROCESSADO','FALHOU') NOT NULL DEFAULT 'RECEBIDO',
  UNIQUE KEY uq_webhook_evento (provedor,evento_externo_id),
  KEY idx_webhook_status (status,recebido_em_utc)
) ENGINE=InnoDB;

-- 20. Regras de agendamento recorrente (fase posterior)
CREATE TABLE regras_recorrencia (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id BIGINT UNSIGNED NOT NULL,
  cliente_id BIGINT UNSIGNED NOT NULL,
  profissional_id BIGINT UNSIGNED NOT NULL,
  frequencia ENUM('SEMANAL','MENSAL') NOT NULL,
  dia_semana TINYINT UNSIGNED NULL,
  dia_mes TINYINT UNSIGNED NULL,
  hora_local TIME NOT NULL,
  timezone VARCHAR(64) NOT NULL DEFAULT 'America/Sao_Paulo',
  inicio_vigencia DATE NOT NULL,
  fim_vigencia DATE NULL,
  ativo BOOLEAN NOT NULL DEFAULT TRUE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_recorrencia_empresa_id (empresa_id,id),
  KEY idx_recorrencia_empresa_ativo (empresa_id,ativo),
  CONSTRAINT fk_recorrencia_cliente FOREIGN KEY (empresa_id,cliente_id) REFERENCES clientes(empresa_id,id) ON DELETE RESTRICT,
  CONSTRAINT fk_recorrencia_profissional FOREIGN KEY (empresa_id,profissional_id) REFERENCES profissionais(empresa_id,id) ON DELETE RESTRICT,
  CONSTRAINT chk_recorrencia_dias CHECK (
    (frequencia='SEMANAL' AND dia_semana BETWEEN 0 AND 6 AND dia_mes IS NULL) OR
    (frequencia='MENSAL' AND dia_mes BETWEEN 1 AND 31 AND dia_semana IS NULL)
  ),
  CONSTRAINT chk_recorrencia_vigencia CHECK (fim_vigencia IS NULL OR fim_vigencia >= inicio_vigencia)
) ENGINE=InnoDB;

-- 21. Serviços definidos para a regra recorrente
CREATE TABLE recorrencia_servicos (
  empresa_id BIGINT UNSIGNED NOT NULL,
  regra_recorrencia_id BIGINT UNSIGNED NOT NULL,
  servico_id BIGINT UNSIGNED NOT NULL,
  ordem SMALLINT UNSIGNED NOT NULL,
  PRIMARY KEY (regra_recorrencia_id,servico_id),
  UNIQUE KEY uq_recserv_ordem (regra_recorrencia_id,ordem),
  KEY idx_recserv_servico (empresa_id,servico_id),
  CONSTRAINT fk_recserv_regra FOREIGN KEY (empresa_id,regra_recorrencia_id) REFERENCES regras_recorrencia(empresa_id,id) ON DELETE RESTRICT,
  CONSTRAINT fk_recserv_servico FOREIGN KEY (empresa_id,servico_id) REFERENCES servicos(empresa_id,id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 22. Auditoria: sem senhas, tokens ou payloads sensíveis
CREATE TABLE logs_auditoria (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id BIGINT UNSIGNED NULL,
  usuario_id BIGINT UNSIGNED NULL,
  acao VARCHAR(100) NOT NULL,
  entidade VARCHAR(100) NOT NULL,
  entidade_id BIGINT UNSIGNED NULL,
  metadados_seguros JSON NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_auditoria_empresa_data (empresa_id,created_at),
  KEY idx_auditoria_usuario_data (usuario_id,created_at),
  CONSTRAINT fk_auditoria_empresa FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE RESTRICT,
  CONSTRAINT fk_auditoria_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ============================================================
-- REGRAS QUE DEVEM SER IMPLEMENTADAS NO PHP (NÃO SÓ NO SQL)
-- ============================================================
-- 1. empresa_id sempre obtido da sessão/slug validado no servidor.
-- 2. SELECT id FROM profissionais WHERE empresa_id=? AND id=? FOR UPDATE
--    dentro da transação, antes de verificar conflitos e inserir reserva.
-- 3. Sobreposição: existente.inicio_utc < novo.fim_utc
--                AND existente.fim_utc > novo.inicio_utc.
--    Ocupam agenda: CONFIRMADO, CONCLUIDO e PENDENTE_CONFIRMACAO
--    ainda válida. PENDENTE_APROVACAO não ocupa.
-- 4. Verificar horários gerais/individuais, pausas, bloqueios e serviços
--    habilitados; recalcular valor/duração no servidor.
-- 5. Gravar agendamento e itens em uma única transação.
-- 6. Ao reagendar, cancelar, aprovar encaixe ou criar bloqueio,
--    usar o mesmo protocolo de lock; bloqueios gerais exigem
--    coordenação de todos os profissionais afetados.
-- 7. A FK composta impede cruzamento de empresa, mas a aplicação deve
--    validar que o usuario vinculado ao profissional tem papel correto.
-- 8. Não armazenar token em texto puro; usar SHA-256 de token aleatório.
-- 9. Recorrências devem ser materializadas em janela limitada, com
--    proteção contra execução duplicada e conflitos.
-- 10. Não registrar ENTRADA automaticamente ao concluir serviço:
--     registrar caixa apenas quando o pagamento ocorrer.
-- 11. CHECK e FK não impedem intervalos sobrepostos entre linhas;
--     validar em transações, com testes de concorrência.
-- 12. Nenhum INSERT de superadmin está incluído: criar via PHP CLI
--     com password_hash(..., PASSWORD_ARGON2ID), nunca senha em SQL.
-- 13. O esquema é criação inicial. Para evoluções, use migrations.
-- ============================================================
