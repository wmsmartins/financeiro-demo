-- =============================================================================
-- financeiro-demo | Migration 0001 - criar schema
-- -----------------------------------------------------------------------------
-- SGBD alvo: MySQL 5.7+ / MariaDB 10.3+. Testado em MariaDB
--             10.4.32 (XAMPP). MySQL 5.7 NÃO testado (ver db/README.md).
-- Charset: utf8mb4 / utf8mb4_unicode_ci (explícito; não depende do servidor)
-- Engine: InnoDB (transações + chaves estrangeiras)
--
-- Portabilidade: nenhuma regra depende só de CHECK. CHECK é aplicado
-- no MariaDB 10.2.1+ e no MySQL 8.0.16+; no MySQL 5.7 é aceito e IGNORADO.
-- Por isso:
--   * a regra "tipo da transação = tipo da categoria" é garantida por chave
--     estrangeira COMPOSTA (vale em todas as versões);
--   * valor > 0, tipo válido, meta só em despesa etc. têm CHECK como trava
--     extra, mas a aplicação valida tudo antes.
--   * data futura e data anterior ao saldo inicial: só na aplicação (CHECK não
--     aceita CURDATE() nem consulta a outra tabela).
--
-- ORDEM DE EXECUÇÃO
--   1. este arquivo                    (cria o banco e as 6 tabelas)
--   2. db/seeds/0001_dados_demo.sql    (dados 100% fictícios + usuário demo)
--   Ver db/README.md.
--
-- Não é idempotente de propósito: se as tabelas já existirem, o script FALHA
-- (CREATE TABLE sem IF NOT EXISTS) em vez de mascarar um schema antigo.
-- =============================================================================

SET SESSION sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION';
SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;

-- --- [INICIO: criação do banco] ----------------------------------------------
-- Para usar outro nome de banco (ex.: hospedagem compartilhada, onde o banco é
-- criado pelo painel com prefixo da conta), remova as duas linhas abaixo e
-- selecione o banco antes de importar.
CREATE DATABASE IF NOT EXISTS financeiro_demo
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE financeiro_demo;
-- --- [FIM: criação do banco] -------------------------------------------------

-- -----------------------------------------------------------------------------
-- usuarios: 1 administrador no MVP. Senha só como hash (password_hash:
-- Argon2id ou bcrypt; VARCHAR(255) comporta os dois).
-- email único sem diferenciar maiúsculas/acentos (collation _ci).
-- -----------------------------------------------------------------------------
CREATE TABLE usuarios (
    id                 INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    nome               VARCHAR(100)  NOT NULL,
    email              VARCHAR(254)  NOT NULL,
    senha_hash         VARCHAR(255)  NOT NULL,
    criado_em          DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    senha_alterada_em  DATETIME      NULL,
    CONSTRAINT pk_usuarios PRIMARY KEY (id),
    CONSTRAINT uq_usuarios_email UNIQUE (email),
    CONSTRAINT ck_usuarios_nome_nao_vazio  CHECK (CHAR_LENGTH(TRIM(nome)) > 0),
    CONSTRAINT ck_usuarios_email_nao_vazio CHECK (CHAR_LENGTH(TRIM(email)) > 0),
    CONSTRAINT ck_usuarios_senha_hash_minima CHECK (CHAR_LENGTH(senha_hash) >= 20)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Administrador do sistema (usuario unico no MVP)';

-- -----------------------------------------------------------------------------
-- configuracoes: linha única (id = 1). A aplicação sempre lê/atualiza
-- WHERE id = 1. A PK + CHECK (id = 1) impedem a 2ª linha no MariaDB/MySQL 8;
-- no MySQL 5.7 só a PK vale (a aplicação nunca insere).
-- saldo_inicial pode ser negativo (empresa que começa no vermelho).
-- data_saldo_inicial: data civil (DATE), sem fuso. Transações com data
-- anterior a ela são recusadas pela aplicação e ficam fora do saldo.
-- -----------------------------------------------------------------------------
CREATE TABLE configuracoes (
    id                  TINYINT UNSIGNED NOT NULL DEFAULT 1,
    nome_empresa        VARCHAR(80)    NOT NULL,
    saldo_inicial       DECIMAL(12,2)  NOT NULL DEFAULT 0.00,
    data_saldo_inicial  DATE           NOT NULL,
    atualizado_em       DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT pk_configuracoes PRIMARY KEY (id),
    CONSTRAINT ck_configuracoes_linha_unica CHECK (id = 1),
    CONSTRAINT ck_configuracoes_nome_nao_vazio CHECK (CHAR_LENGTH(TRIM(nome_empresa)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Configuracoes da empresa (linha unica, id = 1)';

-- -----------------------------------------------------------------------------
-- categorias: cada uma é de entrada OU de despesa.
-- tipo em ascii_bin: 'Entrada' (maiúscula) é diferente de 'entrada'.
-- Nome único POR TIPO, sem diferenciar maiúsculas/acentos (_unicode_ci):
-- "Embalagens" e "embalagens" (despesa) colidem; "Outros" pode existir como
-- entrada e como despesa.
-- uq_categorias_id_tipo: alvo da FK composta de transacoes e metas (garante
-- no banco, em qualquer versão, que o tipo do filho = tipo da categoria).
-- Exclusão: só sem transações (FK RESTRICT); senão a aplicação desativa
-- (ativa = 0). Inativa some do formulário de NOVA transação, mas continua em
-- filtros e relatórios.
-- -----------------------------------------------------------------------------
CREATE TABLE categorias (
    id         INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    nome       VARCHAR(60)   NOT NULL,
    tipo       VARCHAR(7) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    ativa      TINYINT(1)    NOT NULL DEFAULT 1,
    criado_em  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_categorias PRIMARY KEY (id),
    CONSTRAINT uq_categorias_tipo_nome UNIQUE (tipo, nome),
    CONSTRAINT uq_categorias_id_tipo UNIQUE (id, tipo),
    CONSTRAINT ck_categorias_tipo CHECK (tipo IN ('entrada','despesa')),
    CONSTRAINT ck_categorias_ativa CHECK (ativa IN (0,1)),
    CONSTRAINT ck_categorias_nome_nao_vazio CHECK (CHAR_LENGTH(TRIM(nome)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Categorias de entrada e de despesa (editaveis)';

-- -----------------------------------------------------------------------------
-- transacoes: lançamentos. valor sempre POSITIVO; o tipo dá o sinal.
-- data: data civil (DATE) da transação no fuso da empresa; nunca futura e
-- nunca anterior a configuracoes.data_saldo_inicial (regras da APLICAÇÃO).
-- FK composta (categoria_id, tipo) -> categorias(id, tipo) com RESTRICT:
--   * transação de despesa não aponta para categoria de entrada;
--   * categoria com transações não é excluída nem muda de tipo.
-- Exclusão de transação é física (decisão de produto; sem lixeira no MVP).
-- Saldo NUNCA é armazenado: sempre calculado.
--
-- Índices (consultas da aplicação; justificativa no db/README.md):
--   ix_transacoes_data           (data)                -> lista padrão e
--        "últimas 10" (ORDER BY data DESC, id DESC: o InnoDB acrescenta o id
--        da PK ao índice secundário, então a ordem já sai pronta), filtro só
--        por período.
--   ix_transacoes_tipo_data_valor (tipo, data, valor)  -> somas do painel e
--        dos relatórios por tipo e período, lidas só do índice (cobertura);
--        filtro tipo + período na lista.
--   ix_transacoes_categoria_tipo_data (categoria_id, tipo, data) -> exigido
--        pela FK composta; atende filtro por categoria + período, uso da meta
--        (despesas da categoria no mês) e totais por categoria.
-- Busca por texto na descrição (LIKE '%q%') não usa índice: varredura do
-- período filtrado, aceitável no volume de pequeno comércio.
-- -----------------------------------------------------------------------------
CREATE TABLE transacoes (
    id             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    tipo           VARCHAR(7) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    data           DATE          NOT NULL,
    valor          DECIMAL(12,2) NOT NULL,
    categoria_id   INT UNSIGNED  NOT NULL,
    descricao      VARCHAR(200)  NOT NULL DEFAULT '',
    criado_em      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT pk_transacoes PRIMARY KEY (id),
    CONSTRAINT fk_transacoes_categoria FOREIGN KEY (categoria_id, tipo)
        REFERENCES categorias (id, tipo) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT ck_transacoes_tipo CHECK (tipo IN ('entrada','despesa')),
    CONSTRAINT ck_transacoes_valor_positivo CHECK (valor > 0),
    INDEX ix_transacoes_data (data),
    INDEX ix_transacoes_tipo_data_valor (tipo, data, valor),
    INDEX ix_transacoes_categoria_tipo_data (categoria_id, tipo, data)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Lancamentos de entrada e despesa (valor sempre positivo)';

-- -----------------------------------------------------------------------------
-- metas: limite mensal por categoria de DESPESA; no máximo 1 por categoria.
-- categoria_tipo existe só para a FK composta; o CHECK fixa 'despesa'
-- (MariaDB 10.2+/MySQL 8.0.16+; no MySQL 5.7 a aplicação garante).
-- ON DELETE CASCADE: a meta é configuração da categoria, sem valor histórico;
-- como categoria com transações não pode ser excluída, a cascata só ocorre
-- em categoria sem uso. "Remover meta" = DELETE da linha.
-- -----------------------------------------------------------------------------
CREATE TABLE metas (
    id              INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    categoria_id    INT UNSIGNED  NOT NULL,
    categoria_tipo  VARCHAR(7) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'despesa',
    limite_mensal   DECIMAL(12,2) NOT NULL,
    atualizado_em   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT pk_metas PRIMARY KEY (id),
    CONSTRAINT uq_metas_categoria UNIQUE (categoria_id),
    CONSTRAINT fk_metas_categoria FOREIGN KEY (categoria_id, categoria_tipo)
        REFERENCES categorias (id, tipo) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT ck_metas_so_despesa CHECK (categoria_tipo = 'despesa'),
    CONSTRAINT ck_metas_limite_positivo CHECK (limite_mensal > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Limite mensal de gasto por categoria de despesa';

-- -----------------------------------------------------------------------------
-- tentativas_login: sem FK de propósito (registra
-- também e-mails inexistentes). A aplicação apaga os registros mais antigos
-- que a janela a cada falha (DELETE ... WHERE criado_em < ?):
-- ix_tentativas_login_criado começa pela coluna de corte (evita varredura
-- completa na purga).
-- -----------------------------------------------------------------------------
CREATE TABLE tentativas_login (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    email      VARCHAR(254)    NOT NULL,
    ip         VARCHAR(45)     NOT NULL,
    criado_em  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_tentativas_login PRIMARY KEY (id),
    INDEX ix_tentativas_login_email_criado (email, criado_em),
    INDEX ix_tentativas_login_ip_criado (ip, criado_em),
    INDEX ix_tentativas_login_criado (criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Tentativas de login com falha (limite por email e IP)';
