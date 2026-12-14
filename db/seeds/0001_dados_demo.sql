-- =============================================================================
-- financeiro-demo | Seed 0001 - dados de demonstração
-- -----------------------------------------------------------------------------
-- TODOS OS DADOS SÃO FICTÍCIOS. "Doceria Exemplo" é uma empresa inventada;
-- nenhuma descrição contém nome de pessoa ou de empresa real. O e-mail usa o
-- domínio reservado example.com (RFC 2606).
--
-- Pré-requisito: db/migrations/0001_criar_schema.sql já executado.
-- Execute em banco VAZIO: o script roda em uma transação e falha (PK/UNIQUE)
-- se os dados já existirem.
--
-- USUÁRIO DE DEMONSTRAÇÃO (senha PÚBLICA; trocar/remover em uso real)
--   e-mail: demo@example.com
--   senha: demo123456
--   hash: bcrypt gerado com password_hash('demo123456', PASSWORD_BCRYPT)
--           no PHP 8.2.12. Na instalação para cliente este usuário NÃO é
--           usado: o admin é criado por bin/criar-admin.php.
--
-- DATAS RELATIVAS
--   Todas as datas são calculadas a partir de CURDATE() no momento da
--   importação, no fuso -03:00 (o mesmo da aplicação):
--     * configuracoes.data_saldo_inicial = 1º dia do mês de 12 meses atrás;
--     * 12 meses completos (do mês -12 ao mês -1) gerados a partir de um
--       modelo mensal, com sazonalidade por mês do CALENDÁRIO (dezembro,
--       maio e abril fortes; janeiro fraco, com resultado negativo);
--     * mês atual com lançamentos fixos, todos com data <= hoje (se hoje for
--       dia 1, ficam todos no dia 1). Nenhuma data é futura.
--   O seed envelhece com o tempo: para a demo parecer atual, reimporte (ver
--   db/README.md). Para gerar um banco "como se fosse" outro dia, conecte com
--   --init-command="SET timestamp=<epoch>" (usado nos testes).
--
-- METAS DO MÊS ATUAL (valores fixos, independem da data de importação)
--   Ingredientes  limite 6.000,00  gasto 6.540,00  109,00%  Limite ultrapassado
--   Embalagens    limite   800,00  gasto   680,00   85,00%  Atenção
--   Marketing     limite   500,00  gasto   150,00   30,00%  Dentro do limite
--   Energia e gás limite   900,00  gasto     0,00    0,00%  Dentro do limite
--   (no mês atual, só as linhas da seção 6 deste script existem)
--
-- Compatibilidade: sem CTE e sem funções de janela (MySQL 5.7). As tabelas
-- auxiliares são TEMPORARY (não fazem commit implícito) e cada uma aparece
-- uma única vez por consulta (evita o ERROR 1137 do MySQL).
-- =============================================================================

SET SESSION sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION';
SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
-- Mesmo fuso da aplicação (offset fixo: o MariaDB do XAMPP não carrega as
-- tabelas de fusos nomeados; o Brasil não tem horário de verão desde 2019).
SET time_zone = '-03:00';
USE financeiro_demo;

-- Datas de referência -----------------------------------------------------------
SET @hoje      = CURDATE();
SET @mes_atual = DATE_SUB(@hoje, INTERVAL DAYOFMONTH(@hoje) - 1 DAY);
SET @inicio    = DATE_SUB(@mes_atual, INTERVAL 12 MONTH);

-- Tabelas auxiliares (só desta sessão) --------------------------------------------
CREATE TEMPORARY TABLE seed_meses (
    k TINYINT UNSIGNED NOT NULL PRIMARY KEY  -- meses atrás (1 = mês anterior)
) ENGINE=InnoDB;
INSERT INTO seed_meses (k) VALUES (1),(2),(3),(4),(5),(6),(7),(8),(9),(10),(11),(12);

-- Fator sazonal por mês do calendário (doceria: Natal, Dia das Mães, Páscoa,
-- Dia das Crianças fortes; janeiro e fevereiro fracos). Valores ilustrativos.
CREATE TEMPORARY TABLE seed_sazonal (
    mes   TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    fator DECIMAL(4,2)     NOT NULL
) ENGINE=InnoDB;
INSERT INTO seed_sazonal (mes, fator) VALUES
(1,0.80),(2,0.85),(3,0.95),(4,1.20),(5,1.35),(6,1.10),
(7,0.90),(8,0.95),(9,1.00),(10,1.15),(11,1.10),(12,1.60);

-- Modelo mensal: cada linha vira um lançamento por mês (ou a cada N meses).
--   dia: deslocamento a partir do dia 1 (0..27, cabe em qualquer mês)
--   sazonal: 1 = multiplica pelo fator do mês
--   varia: 1 = variação determinística de 0,90 a 1,10 (sem RAND, o seed é
--             reprodutível para a mesma data de importação)
--   a_cada: só nos meses em que MOD(k, a_cada) = 0
--   k_min/k_max: faixa de meses atrás em que a linha existe
CREATE TEMPORARY TABLE seed_modelo (
    item          SMALLINT UNSIGNED NOT NULL PRIMARY KEY,
    categoria_id  INT UNSIGNED      NOT NULL,
    tipo          VARCHAR(7)        NOT NULL,
    dia           TINYINT UNSIGNED  NOT NULL,
    base          DECIMAL(10,2)     NOT NULL,
    descricao     VARCHAR(200)      NOT NULL,
    sazonal       TINYINT(1)        NOT NULL,
    varia         TINYINT(1)        NOT NULL,
    a_cada        TINYINT UNSIGNED  NOT NULL DEFAULT 1,
    k_min         TINYINT UNSIGNED  NOT NULL DEFAULT 1,
    k_max         TINYINT UNSIGNED  NOT NULL DEFAULT 12
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

START TRANSACTION;

-- 1) Usuário demo ------------------------------------------------------------------
INSERT INTO usuarios (id, nome, email, senha_hash, criado_em) VALUES
(1, 'Usuário Demonstração', 'demo@example.com',
    '$2y$10$QTYAzqSVqNFKU12.VzZ70O/SM9P9iJ/F58XJ8/H5ymfMuIosWVQpK',
    TIMESTAMP(@inicio, '08:00:00'));

-- 2) Configurações (linha única) ----------------------------------------------------
INSERT INTO configuracoes (id, nome_empresa, saldo_inicial, data_saldo_inicial) VALUES
(1, 'Doceria Exemplo — empresa fictícia', 8500.00, @inicio);

-- 3) Categorias: 4 de entrada, 8 de despesa ativas + 1 de despesa INATIVA
--    (com transações antigas: mostra que inativa continua nos relatórios) ------
INSERT INTO categorias (id, nome, tipo, ativa, criado_em) VALUES
( 1, 'Vendas no balcão',            'entrada', 1, TIMESTAMP(@inicio, '08:05:00')),
( 2, 'Encomendas',                  'entrada', 1, TIMESTAMP(@inicio, '08:05:00')),
( 3, 'Eventos e festas',            'entrada', 1, TIMESTAMP(@inicio, '08:05:00')),
( 4, 'Outras entradas',             'entrada', 1, TIMESTAMP(@inicio, '08:05:00')),
( 5, 'Ingredientes',                'despesa', 1, TIMESTAMP(@inicio, '08:05:00')),
( 6, 'Embalagens',                  'despesa', 1, TIMESTAMP(@inicio, '08:05:00')),
( 7, 'Aluguel',                     'despesa', 1, TIMESTAMP(@inicio, '08:05:00')),
( 8, 'Energia e gás',               'despesa', 1, TIMESTAMP(@inicio, '08:05:00')),
( 9, 'Folha de pagamento',          'despesa', 1, TIMESTAMP(@inicio, '08:05:00')),
(10, 'Marketing',                   'despesa', 1, TIMESTAMP(@inicio, '08:05:00')),
(11, 'Manutenção de equipamentos',  'despesa', 1, TIMESTAMP(@inicio, '08:05:00')),
(12, 'Impostos e taxas',            'despesa', 1, TIMESTAMP(@inicio, '08:05:00')),
(13, 'Frete terceirizado',          'despesa', 0, TIMESTAMP(@inicio, '08:05:00'));

-- 4) Modelo mensal ----------------------------------------------------------------
INSERT INTO seed_modelo (item, categoria_id, tipo, dia, base, descricao, sazonal, varia, a_cada, k_min, k_max) VALUES
-- Entradas
( 1, 1, 'entrada',  0, 1300.00, 'Vendas no balcão',                         1, 1, 1, 1, 12),
( 2, 1, 'entrada',  3, 1300.00, 'Vendas no balcão',                         1, 1, 1, 1, 12),
( 3, 1, 'entrada',  7, 1300.00, 'Vendas no balcão',                         1, 1, 1, 1, 12),
( 4, 1, 'entrada', 10, 1300.00, 'Vendas no balcão',                         1, 1, 1, 1, 12),
( 5, 1, 'entrada', 14, 1300.00, 'Vendas no balcão',                         1, 1, 1, 1, 12),
( 6, 1, 'entrada', 17, 1300.00, 'Vendas no balcão',                         1, 1, 1, 1, 12),
( 7, 1, 'entrada', 21, 1300.00, 'Vendas no balcão',                         1, 1, 1, 1, 12),
( 8, 1, 'entrada', 24, 1300.00, 'Vendas no balcão',                         1, 1, 1, 1, 12),
( 9, 2, 'entrada',  2,  650.00, 'Encomenda de bolo de aniversário',         1, 1, 1, 1, 12),
(10, 2, 'entrada',  8,  650.00, 'Encomenda de doces para festa',            1, 1, 1, 1, 12),
(11, 2, 'entrada', 13,  650.00, 'Encomenda de torta',                       1, 1, 1, 1, 12),
(12, 2, 'entrada', 19,  650.00, 'Encomenda de bolo decorado',               1, 1, 1, 1, 12),
(13, 2, 'entrada', 26,  650.00, 'Encomenda de salgados e doces',            1, 1, 1, 1, 12),
(14, 3, 'entrada', 20, 1800.00, 'Mesa de doces para evento',                1, 1, 1, 1, 12),
(15, 3, 'entrada', 12, 1500.00, 'Doces para casamento',                     1, 1, 2, 1, 12),
(16, 4, 'entrada', 16,  350.00, 'Oficina de confeitaria (inscrições)',      0, 1, 4, 1, 12),
(17, 4, 'entrada',  6,  120.00, 'Devolução de valor pago a mais a fornecedor', 0, 0, 5, 1, 12),
-- Despesas
(30, 5, 'despesa',  1, 1400.00, 'Compra de farinha, açúcar e ovos',         1, 1, 1, 1, 12),
(31, 5, 'despesa',  8, 1400.00, 'Compra de chocolate e laticínios',         1, 1, 1, 1, 12),
(32, 5, 'despesa', 15, 1400.00, 'Compra de frutas e recheios',              1, 1, 1, 1, 12),
(33, 5, 'despesa', 22, 1400.00, 'Reposição de ingredientes',                1, 1, 1, 1, 12),
(34, 6, 'despesa',  4,  320.00, 'Caixas e fitas',                           1, 1, 1, 1, 12),
(35, 6, 'despesa', 18,  320.00, 'Embalagens para bolos e doces',            1, 1, 1, 1, 12),
(36, 7, 'despesa',  4, 2200.00, 'Aluguel da loja',                          0, 0, 1, 1, 12),
(37, 8, 'despesa',  9,  480.00, 'Conta de energia',                         0, 1, 1, 1, 12),
(38, 8, 'despesa', 11,  160.00, 'Botijões de gás',                          0, 1, 1, 1, 12),
(39, 9, 'despesa',  4, 4200.00, 'Folha de pagamento do mês',                0, 0, 1, 1, 12),
(40,10, 'despesa', 12,  200.00, 'Impulsionamento em redes sociais',         0, 1, 1, 1, 12),
(41,10, 'despesa',  6,  150.00, 'Impressão de panfletos',                   0, 1, 3, 1, 12),
(42,10, 'despesa', 25,   90.00, 'Promoção 10% off (cupom_novo)',            0, 0, 6, 1, 12),
(43,11, 'despesa', 23,  380.00, 'Revisão do forno',                         0, 1, 3, 1, 12),
(44,12, 'despesa', 19,  780.00, 'Guia de impostos do mês',                  1, 1, 1, 1, 12),
(45,13, 'despesa', 13,  180.00, 'Frete de entregas (serviço terceirizado)', 0, 1, 1, 7, 12);

-- 5) Transações dos 12 meses completos (mês -12 ao mês -1) ----------------------
--    Inseridas em ordem cronológica: id crescente acompanha a data.
INSERT INTO transacoes (tipo, data, valor, categoria_id, descricao, criado_em, atualizado_em)
SELECT g.tipo, g.data,
       ROUND(g.base
             * IF(g.sazonal = 1, s.fator, 1)
             * IF(g.varia = 1, 0.90 + MOD(g.k * 7 + g.item * 13, 21) / 100, 1), 2),
       g.categoria_id, g.descricao,
       TIMESTAMP(g.data, '18:00:00'), TIMESTAMP(g.data, '18:00:00')
FROM (
    SELECT m.k, mo.item, mo.tipo, mo.categoria_id, mo.descricao, mo.base,
           mo.sazonal, mo.varia,
           DATE_ADD(DATE_SUB(@mes_atual, INTERVAL m.k MONTH), INTERVAL mo.dia DAY) AS data
    FROM seed_meses m
    CROSS JOIN seed_modelo mo
    WHERE MOD(m.k, mo.a_cada) = 0
      AND m.k BETWEEN mo.k_min AND mo.k_max
) g
JOIN seed_sazonal s ON s.mes = MONTH(g.data)
ORDER BY g.data, g.item;

-- 6) Mês atual: valores FIXOS (metas nos 3 estados); data nunca passa de hoje ---
INSERT INTO transacoes (tipo, data, valor, categoria_id, descricao, criado_em, atualizado_em) VALUES
('despesa', LEAST(DATE_ADD(@mes_atual, INTERVAL 0 DAY), @hoje), 3200.00,  5, 'Compra de farinha, açúcar e ovos', NOW(), NOW()),
('entrada', LEAST(DATE_ADD(@mes_atual, INTERVAL 0 DAY), @hoje), 1280.50,  1, 'Vendas no balcão',                  NOW(), NOW()),
('entrada', LEAST(DATE_ADD(@mes_atual, INTERVAL 1 DAY), @hoje), 1310.00,  1, 'Vendas no balcão',                  NOW(), NOW()),
('entrada', LEAST(DATE_ADD(@mes_atual, INTERVAL 1 DAY), @hoje),  690.00,  2, 'Encomenda de bolo de aniversário',  NOW(), NOW()),
('despesa', LEAST(DATE_ADD(@mes_atual, INTERVAL 1 DAY), @hoje),  150.00, 10, 'Impulsionamento em redes sociais',  NOW(), NOW()),
('entrada', LEAST(DATE_ADD(@mes_atual, INTERVAL 2 DAY), @hoje), 1195.40,  1, 'Vendas no balcão',                  NOW(), NOW()),
('despesa', LEAST(DATE_ADD(@mes_atual, INTERVAL 2 DAY), @hoje),  680.00,  6, 'Caixas e fitas',                    NOW(), NOW()),
('entrada', LEAST(DATE_ADD(@mes_atual, INTERVAL 3 DAY), @hoje),  720.00,  2, 'Encomenda de doces para festa',     NOW(), NOW()),
('despesa', LEAST(DATE_ADD(@mes_atual, INTERVAL 3 DAY), @hoje), 3340.00,  5, 'Compra de chocolate e laticínios',  NOW(), NOW()),
('entrada', LEAST(DATE_ADD(@mes_atual, INTERVAL 4 DAY), @hoje), 1402.30,  1, 'Vendas no balcão',                  NOW(), NOW()),
('despesa', LEAST(DATE_ADD(@mes_atual, INTERVAL 4 DAY), @hoje), 2200.00,  7, 'Aluguel da loja',                   NOW(), NOW()),
('entrada', LEAST(DATE_ADD(@mes_atual, INTERVAL 5 DAY), @hoje), 1350.00,  1, 'Vendas no balcão',                  NOW(), NOW()),
('entrada', LEAST(DATE_ADD(@mes_atual, INTERVAL 5 DAY), @hoje), 1900.00,  3, 'Mesa de doces para evento',         NOW(), NOW());

-- 7) Metas (só categorias de despesa) ----------------------------------------------
INSERT INTO metas (categoria_id, limite_mensal) VALUES
( 5, 6000.00),   -- Ingredientes: ultrapassada no mês atual
( 6,  800.00),   -- Embalagens: atenção
(10,  500.00),   -- Marketing: dentro do limite
( 8,  900.00);   -- Energia e gás: dentro do limite (sem gasto ainda no mês)

COMMIT;

DROP TEMPORARY TABLE seed_modelo;
DROP TEMPORARY TABLE seed_sazonal;
DROP TEMPORARY TABLE seed_meses;
