CREATE TABLE IF NOT EXISTS unidades (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    empresa_id BIGINT UNSIGNED NOT NULL,
    nome VARCHAR(160) NOT NULL,
    slug VARCHAR(80) NOT NULL,
    endereco VARCHAR(255) NULL,
    telefone VARCHAR(20) NULL,
    ativo BOOLEAN NOT NULL DEFAULT TRUE,
    UNIQUE KEY uq_unidade_slug (empresa_id,slug),
    UNIQUE KEY uq_unidade_empresa_id (empresa_id,id),
    CONSTRAINT fk_unidade_empresa FOREIGN KEY (empresa_id) REFERENCES empresas(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS unidades_profissionais (
    empresa_id BIGINT UNSIGNED NOT NULL,
    unidade_id BIGINT UNSIGNED NOT NULL,
    profissional_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (unidade_id,profissional_id),
    CONSTRAINT fk_up_unidade FOREIGN KEY (empresa_id,unidade_id) REFERENCES unidades(empresa_id,id),
    CONSTRAINT fk_up_profissional FOREIGN KEY (empresa_id,profissional_id) REFERENCES profissionais(empresa_id,id)
) ENGINE=InnoDB;

ALTER TABLE empresas ADD COLUMN endereco VARCHAR(255) NULL;

ALTER TABLE empresas ADD COLUMN intervalo_unidades_minutos TINYINT UNSIGNED NOT NULL DEFAULT 0;

ALTER TABLE profissionais ADD COLUMN atende_principal BOOLEAN NOT NULL DEFAULT TRUE;

ALTER TABLE horarios_funcionamento ADD COLUMN unidade_id BIGINT UNSIGNED NULL,
    ADD CONSTRAINT fk_hfunc_unidade FOREIGN KEY (empresa_id,unidade_id) REFERENCES unidades(empresa_id,id),
    ADD KEY idx_hfunc_unidade_dia (empresa_id,unidade_id,dia_semana,ativo);

ALTER TABLE horarios_profissionais ADD COLUMN unidade_id BIGINT UNSIGNED NULL,
    ADD CONSTRAINT fk_hprof_unidade FOREIGN KEY (empresa_id,unidade_id) REFERENCES unidades(empresa_id,id);

ALTER TABLE bloqueios_agenda ADD COLUMN unidade_id BIGINT UNSIGNED NULL,
    ADD CONSTRAINT fk_bloqueio_unidade FOREIGN KEY (empresa_id,unidade_id) REFERENCES unidades(empresa_id,id);

ALTER TABLE bloqueios_agenda ADD COLUMN criado_pelo_profissional BOOLEAN NOT NULL DEFAULT FALSE;

ALTER TABLE agendamentos ADD COLUMN unidade_id BIGINT UNSIGNED NULL,
    ADD CONSTRAINT fk_agendamento_unidade FOREIGN KEY (empresa_id,unidade_id) REFERENCES unidades(empresa_id,id),
    ADD KEY idx_agenda_unidade_data (empresa_id,unidade_id,inicio_utc);

ALTER TABLE agendamentos ADD COLUMN comissao_percentual DECIMAL(5,2) NULL;

CREATE TABLE IF NOT EXISTS avisos_assinatura (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    empresa_id BIGINT UNSIGNED NOT NULL,
    assinatura_id BIGINT UNSIGNED NOT NULL,
    usuario_id BIGINT UNSIGNED NOT NULL,
    faixa ENUM('SETE_DIAS','TRES_DIAS','UM_DIA','HOJE','VENCIDA') NOT NULL,
    fim_vigencia DATETIME NOT NULL,
    criado_em_utc DATETIME NOT NULL,
    lido_em_utc DATETIME NULL,
    email_status ENUM('PENDENTE','ENVIANDO','ENVIADO','FALHOU','DESCARTADO') NOT NULL DEFAULT 'PENDENTE',
    email_tentativas TINYINT UNSIGNED NOT NULL DEFAULT 0,
    email_proxima_tentativa_utc DATETIME NULL,
    email_enviado_em_utc DATETIME NULL,
    UNIQUE KEY uq_aviso_assinatura (assinatura_id,usuario_id,faixa,fim_vigencia),
    KEY idx_aviso_inbox (empresa_id,usuario_id,lido_em_utc,id),
    KEY idx_aviso_envio (email_status,email_proxima_tentativa_utc,id),
    CONSTRAINT fk_aviso_assinatura FOREIGN KEY (empresa_id,assinatura_id) REFERENCES assinaturas(empresa_id,id),
    CONSTRAINT fk_aviso_usuario FOREIGN KEY (empresa_id,usuario_id) REFERENCES usuarios(empresa_id,id)
) ENGINE=InnoDB;
