-- =====================================================================
-- SGMC — Esquema da base de dados (MySQL 5.7+ / MariaDB 10.3+)
-- Motor InnoDB (transações + chaves estrangeiras), utf8mb4.
-- Seguro para reexecutar: usa CREATE TABLE IF NOT EXISTS / INSERT IGNORE.
-- =====================================================================

CREATE TABLE IF NOT EXISTS utilizadores (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nome             VARCHAR(120) NOT NULL,
    utilizador       VARCHAR(40)  NOT NULL,
    senha_hash       VARCHAR(255) NOT NULL,
    perfil           ENUM('Administrador','Operador') NOT NULL DEFAULT 'Operador',
    estado           ENUM('Ativo','Inativo') NOT NULL DEFAULT 'Ativo',
    ultimo_login_em  DATETIME NULL,
    criado_em        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_utilizadores_utilizador (utilizador)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_tentativas (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    utilizador VARCHAR(40) NOT NULL,
    ip         VARCHAR(45) NOT NULL,
    sucesso    TINYINT(1) NOT NULL DEFAULT 0,
    criado_em  DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_tentativas_user_ip (utilizador, ip, criado_em),
    KEY idx_tentativas_ip (ip, criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS clientes (
    id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    codigo               VARCHAR(12)  NOT NULL,
    nome_completo        VARCHAR(150) NOT NULL,
    bi                   VARCHAR(30)  NULL,
    nuit                 VARCHAR(20)  NULL,
    telefone             VARCHAR(30)  NULL,
    telefone_alternativo VARCHAR(30)  NULL,
    email                VARCHAR(150) NULL,
    sexo                 ENUM('Feminino','Masculino') NULL,
    data_nascimento      DATE NULL,
    profissao            VARCHAR(100) NULL,
    endereco             VARCHAR(200) NULL,
    bairro               VARCHAR(100) NULL,
    distrito             VARCHAR(100) NULL,
    provincia            VARCHAR(50)  NULL,
    nome_fiador          VARCHAR(150) NULL,
    telefone_fiador      VARCHAR(30)  NULL,
    observacoes          TEXT NULL,
    estado               ENUM('Ativo','Bloqueado') NOT NULL DEFAULT 'Ativo',
    criado_em            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    criado_por           VARCHAR(120) NOT NULL DEFAULT 'Sistema',
    PRIMARY KEY (id),
    UNIQUE KEY uq_clientes_codigo (codigo),
    UNIQUE KEY uq_clientes_bi (bi),
    KEY idx_clientes_nome (nome_completo),
    KEY idx_clientes_telefone (telefone),
    KEY idx_clientes_estado (estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS emprestimos (
    id                        INT UNSIGNED NOT NULL AUTO_INCREMENT,
    numero_contrato           INT UNSIGNED NOT NULL,
    cliente_id                INT UNSIGNED NOT NULL,
    valor_solicitado          DECIMAL(14,2) NOT NULL,
    valor_aprovado            DECIMAL(14,2) NOT NULL,
    taxa_juros                DECIMAL(7,3)  NOT NULL,
    prazo                     SMALLINT UNSIGNED NOT NULL,
    unidade_prazo             ENUM('dias','semanas','meses') NOT NULL DEFAULT 'meses',
    numero_parcelas           SMALLINT UNSIGNED NOT NULL,
    juro_total                DECIMAL(14,2) NOT NULL,
    valor_total               DECIMAL(14,2) NOT NULL,
    valor_prestacao           DECIMAL(14,2) NOT NULL,
    saldo_devedor             DECIMAL(14,2) NOT NULL,
    estado                    ENUM('Pendente','Ativo','Liquidado','Em atraso','Cancelado','Renegociado') NOT NULL DEFAULT 'Pendente',
    data_desembolso           DATE NOT NULL,
    observacoes               TEXT NULL,
    contrato_original         INT UNSIGNED NULL,
    contrato_renegociado_para INT UNSIGNED NULL,
    criado_em                 DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    criado_por                VARCHAR(120) NOT NULL DEFAULT 'Sistema',
    PRIMARY KEY (id),
    UNIQUE KEY uq_emprestimos_contrato (numero_contrato),
    KEY idx_emprestimos_cliente (cliente_id),
    KEY idx_emprestimos_estado (estado),
    CONSTRAINT fk_emprestimos_cliente FOREIGN KEY (cliente_id) REFERENCES clientes (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS parcelas (
    id                       INT UNSIGNED NOT NULL AUTO_INCREMENT,
    emprestimo_id            INT UNSIGNED NOT NULL,
    numero                   SMALLINT UNSIGNED NOT NULL,
    vencimento               DATE NOT NULL,
    capital                  DECIMAL(14,2) NOT NULL,
    juros                    DECIMAL(14,2) NOT NULL,
    total                    DECIMAL(14,2) NOT NULL,
    valor_pago               DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    saldo_apos               DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    estado                   ENUM('Pendente','Parcial','Paga','Atrasada','Substituída') NOT NULL DEFAULT 'Pendente',
    notificado_vencimento_em DATETIME NULL,
    notificado_atraso_em     DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_parcelas_emprestimo_numero (emprestimo_id, numero),
    KEY idx_parcelas_estado_venc (estado, vencimento),
    CONSTRAINT fk_parcelas_emprestimo FOREIGN KEY (emprestimo_id) REFERENCES emprestimos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pagamentos (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    numero_recibo   INT UNSIGNED NOT NULL,
    emprestimo_id   INT UNSIGNED NOT NULL,
    valor_pago      DECIMAL(14,2) NOT NULL,
    multa           DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    metodo          ENUM('Dinheiro','M-Pesa','e-Mola','Transferência Bancária') NOT NULL,
    data_pagamento  DATETIME NOT NULL,
    observacoes     VARCHAR(500) NULL,
    operador        VARCHAR(120) NOT NULL,
    estado          ENUM('Confirmado','Estornado') NOT NULL DEFAULT 'Confirmado',
    estornado_por   VARCHAR(120) NULL,
    estornado_em    DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pagamentos_recibo (numero_recibo),
    KEY idx_pagamentos_emprestimo (emprestimo_id),
    KEY idx_pagamentos_data (data_pagamento),
    KEY idx_pagamentos_metodo (metodo),
    CONSTRAINT fk_pagamentos_emprestimo FOREIGN KEY (emprestimo_id) REFERENCES emprestimos (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Que parcelas cada pagamento atingiu (permite estornar com exatidão).
CREATE TABLE IF NOT EXISTS pagamento_parcelas (
    pagamento_id INT UNSIGNED NOT NULL,
    parcela_id   INT UNSIGNED NOT NULL,
    aplicado     DECIMAL(14,2) NOT NULL,
    PRIMARY KEY (pagamento_id, parcela_id),
    CONSTRAINT fk_pp_pagamento FOREIGN KEY (pagamento_id) REFERENCES pagamentos (id) ON DELETE CASCADE,
    CONSTRAINT fk_pp_parcela FOREIGN KEY (parcela_id) REFERENCES parcelas (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS caixa (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tipo            ENUM('Entrada','Saída') NOT NULL,
    categoria       VARCHAR(60) NOT NULL,
    valor           DECIMAL(14,2) NOT NULL,
    descricao       VARCHAR(255) NULL,
    referencia      VARCHAR(30) NULL,
    data_movimento  DATETIME NOT NULL,
    operador        VARCHAR(120) NOT NULL,
    PRIMARY KEY (id),
    KEY idx_caixa_data (data_movimento),
    KEY idx_caixa_tipo (tipo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS configuracoes (
    chave VARCHAR(60) NOT NULL,
    valor TEXT NULL,
    PRIMARY KEY (chave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Contadores atómicos (contratos, recibos, clientes): sem números repetidos mesmo com utilizadores em simultâneo.
CREATE TABLE IF NOT EXISTS sequencias (
    nome  VARCHAR(30) NOT NULL,
    valor BIGINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (nome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notificacoes (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    emprestimo_id  INT UNSIGNED NOT NULL,
    cliente_id     INT UNSIGNED NULL,
    parcela_numero SMALLINT UNSIGNED NOT NULL,
    tipo           ENUM('Vencimento','Atraso') NOT NULL,
    canal          VARCHAR(20) NOT NULL,
    destinatario   VARCHAR(150) NOT NULL,
    mensagem       TEXT NOT NULL,
    enviado_em     DATETIME NOT NULL,
    sucesso        TINYINT(1) NOT NULL DEFAULT 0,
    erro           VARCHAR(255) NULL,
    PRIMARY KEY (id),
    KEY idx_notificacoes_emprestimo (emprestimo_id, enviado_em),
    CONSTRAINT fk_notificacoes_emprestimo FOREIGN KEY (emprestimo_id) REFERENCES emprestimos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Registo de auditoria: quem fez o quê e quando (ações financeiras e administrativas).
CREATE TABLE IF NOT EXISTS auditoria (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    utilizador_id   INT UNSIGNED NULL,
    utilizador_nome VARCHAR(120) NOT NULL,
    acao            VARCHAR(60) NOT NULL,
    entidade        VARCHAR(40) NOT NULL,
    entidade_id     VARCHAR(40) NULL,
    detalhes        TEXT NULL,
    ip              VARCHAR(45) NULL,
    criado_em       DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_auditoria_data (criado_em),
    KEY idx_auditoria_entidade (entidade, entidade_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Configurações por omissão.
INSERT IGNORE INTO configuracoes (chave, valor) VALUES
    ('nome_empresa', 'Minha Empresa de Microcrédito'),
    ('logotipo', ''),
    ('telefone_empresa', ''),
    ('email_empresa', ''),
    ('endereco_empresa', ''),
    ('moeda', 'MZN'),
    ('taxa_juros_padrao', '10'),
    ('multa_padrao', '5'),
    ('tipo_multa', 'percentual'),
    ('valor_fixo_multa_diaria', '50'),
    ('numero_inicial_contratos', '1'),
    ('numero_inicial_recibos', '1'),
    ('notificacoes_ativas', '0'),
    ('notificacoes_dias_antes', '2'),
    ('notificacoes_canal', 'email'),
    ('notificacoes_mensagem_antes', 'Olá {nomeCliente}, a sua prestação de {valorParcela} do contrato #{numeroContrato} junto de {nomeEmpresa} vence em {dataVencimento}. Regularize atempadamente para evitar multa por atraso. Obrigado.'),
    ('notificacoes_mensagem_atraso', 'Olá {nomeCliente}, a prestação de {valorParcela} do contrato #{numeroContrato} junto de {nomeEmpresa}, com vencimento em {dataVencimento}, está em atraso. Contacte-nos o quanto antes para regularizar ou renegociar. Obrigado.');
