-- =============================================================================
-- financeiro-demo | Seed de CLIENTE 0001 - configuração e categorias base
-- -----------------------------------------------------------------------------
-- Usado na INSTALAÇÃO PARA CLIENTE, no lugar do seed demo.
-- NÃO cria usuário (o admin do cliente é criado só por bin/criar-admin.php),
-- NÃO cria transações nem metas. O usuário demo@example.com e a senha pública
-- de demonstração existem SOMENTE em db/seeds/0001_dados_demo.sql e nunca
-- entram numa instalação de cliente.
--
-- Antes de importar, na cópia PRIVADA do cliente:
--   1. troque 'Nome da Empresa' pelo nome real (ou ajuste depois na tela
--      Configurações);
--   2. ajuste a lista de categorias às do cliente (nomes únicos por tipo).
-- saldo_inicial e data_saldo_inicial começam em 0,00 / hoje e são definidos
-- pelo cliente na tela Configurações.
--
-- Pré-requisito: db/migrations/0001_criar_schema.sql já executado, em banco
-- vazio. Em hospedagem compartilhada, selecione o banco antes e remova a
-- linha USE abaixo (ver db/README.md).
-- =============================================================================

SET SESSION sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION';
SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
SET time_zone = '-03:00';
USE financeiro_demo;

START TRANSACTION;

INSERT INTO configuracoes (id, nome_empresa, saldo_inicial, data_saldo_inicial) VALUES
(1, 'Nome da Empresa', 0.00, CURDATE());

INSERT INTO categorias (nome, tipo) VALUES
('Vendas',                 'entrada'),
('Serviços prestados',     'entrada'),
('Outras entradas',        'entrada'),
('Compras e insumos',      'despesa'),
('Aluguel',                'despesa'),
('Energia, água e gás',    'despesa'),
('Folha de pagamento',     'despesa'),
('Impostos e taxas',       'despesa'),
('Marketing',              'despesa'),
('Outras despesas',        'despesa');

COMMIT;
