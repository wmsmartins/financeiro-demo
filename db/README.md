# db/ — banco de dados do financeiro-demo

Banco único `financeiro_demo` (nome configurável). Alvo: **MySQL 5.7+ / MariaDB 10.3+**, InnoDB, `utf8mb4` / `utf8mb4_unicode_ci`.
Testado em **MariaDB 10.4.32** (XAMPP). **MySQL 5.7 e MySQL 8 não foram testados** (ver "Limitações").

## Arquivos e ordem de execução

| # | Arquivo | Quando usar | O que faz |
|---|---|---|---|
| 1 | `migrations/0001_criar_schema.sql` | Sempre | Cria o banco `financeiro_demo` (se não existir) e as 6 tabelas |
| 2a | `seeds/0001_dados_demo.sql` | **Só na demo / portfólio** | Dados fictícios da "Doceria Exemplo", usuário demo, 13 meses de transações, metas |
| 2b | `seeds/cliente/0001_base_cliente.sql` | **Só na instalação de cliente** | Linha de configurações e categorias base. Sem usuário, sem transações, sem metas |

Use **2a ou 2b, nunca os dois**. O usuário `demo@example.com` e a senha pública de demonstração existem **só** no seed demo e nunca entram numa instalação de cliente. O admin do cliente é criado apenas por `backend/bin/criar-admin.php`.

Com o cliente `mysql` do XAMPP (demo):

```
C:\xampp\mysql\bin\mysql.exe -u root -p --default-character-set=utf8mb4 < db\migrations\0001_criar_schema.sql
C:\xampp\mysql\bin\mysql.exe -u root -p --default-character-set=utf8mb4 < db\seeds\0001_dados_demo.sql
```

Pelo phpMyAdmin: "Importar" nos dois arquivos, na mesma ordem.

**Instalação de cliente, pela linha de comando** (sem phpMyAdmin): com o banco já criado e vazio, e depois de ajustar os dois arquivos como na nota de hospedagem abaixo (sem o bloco de criação do banco e sem a linha `USE`), rode `mysql -u <usuario-administrador> -p --default-character-set=utf8mb4 <nome-do-banco> < db/migrations/0001_criar_schema.sql` e, em seguida, o mesmo comando com `db/seeds/cliente/0001_base_cliente.sql`. O cabeçalho "ORDEM DE EXECUÇÃO" da migration cita só o seed de demonstração; para cliente vale a tabela acima (2b).

**Hospedagem compartilhada** (o banco costuma ser criado pelo painel, com prefixo da conta, ex.: `conta_financeiro`): crie o banco pelo painel com `utf8mb4_unicode_ci`, apague o bloco `[INICIO/FIM: criação do banco]` da migration e a linha `USE financeiro_demo;` do seed, selecione o banco no phpMyAdmin e importe.

Os scripts **não são reexecutáveis de propósito** (verificado): reaplicar a migration dá `ERROR 1050 Table 'usuarios' already exists`; reaplicar o seed dá `ERROR 1062 Duplicate entry` e nada muda (o seed roda numa transação). Para recomeçar num ambiente **local de demonstração**: `DROP DATABASE financeiro_demo;` e importe de novo.

**Usuário demo (somente demonstração; senha pública):** `demo@example.com` / `demo123456`.

## Datas relativas do seed demo

Todas as datas são calculadas a partir de `CURDATE()` **no momento da importação**, no fuso `-03:00`:

- `configuracoes.data_saldo_inicial` = 1º dia do mês de 12 meses atrás; saldo inicial R$ 8.500,00.
- 12 meses completos (mês −12 ao mês −1) gerados de um modelo mensal (26 a 32 lançamentos por mês), com sazonalidade pelo mês do **calendário** (dezembro, maio e abril fortes; janeiro fraco, com resultado negativo) e variação determinística de ±10% (sem `RAND`: mesma data de importação = mesmos valores).
- Mês atual: 13 lançamentos com valores **fixos**, com data `LEAST(dia N do mês, hoje)`; nenhuma data é futura. Se hoje for dia 1, todos ficam no dia 1.
- Resultado: o gráfico de 12 meses (mês atual + 11 anteriores) nunca tem mês vazio.

O seed **envelhece**: semanas depois, o mês atual fica sem lançamentos novos. Para a demo parecer atual, reimporte (DROP + migration + seed) ou regenere a vitrine logo após importar. Para gerar o banco "como se fosse" outro dia (testes), conecte com `--init-command="SET timestamp=<epoch UTC>"`.

**Valores fixos do mês atual** (independem da data de importação; o QA pode usar como oráculo):

| Indicador | Valor |
|---|---|
| Entradas do mês | R$ 9.848,20 |
| Despesas do mês | R$ 9.570,00 |
| Resultado do mês | R$ 278,20 |

| Meta (categoria) | Limite | Gasto no mês | Uso | Estado |
|---|---|---|---|---|
| Ingredientes | 6.000,00 | 6.540,00 | 109,00% | Limite ultrapassado |
| Embalagens | 800,00 | 680,00 | 85,00% | Atenção |
| Marketing | 500,00 | 150,00 | 30,00% | Dentro do limite |
| Energia e gás | 900,00 | 0,00 | 0,00% | Dentro do limite |

O saldo atual e os totais dos meses anteriores dependem da data de importação (o fator sazonal segue o calendário). Exemplo medido com importação em 10/12/2026: 352 transações, saldo atual R$ 38.942,24, janeiro/2026 com resultado −R$ 765,88.

Outros dados úteis para teste: a categoria **"Frete terceirizado"** está **inativa** e tem 6 transações antigas (meses −12 a −7); a descrição `Promoção 10% off (cupom_novo)` tem `%` e `_` literais (busca); descrições e nomes têm acentos e o nome da empresa tem travessão (utf8mb4).

## Dicionário de dados

`?` = coluna opcional (NULL). As demais são NOT NULL.

| Tabela | Colunas | Regras no banco |
|---|---|---|
| `usuarios` | id, nome(100), email(254), senha_hash(255), criado_em, senha_alterada_em? | email UNIQUE (sem diferenciar maiúsculas); hash com 20+ caracteres; `senha_alterada_em` para invalidar outras sessões após troca de senha: a aplicação grava `NOW()` na troca/redefinição e compara com o valor guardado na sessão |
| `configuracoes` | id (=1), nome_empresa(80), saldo_inicial DECIMAL(12,2), data_saldo_inicial DATE, atualizado_em | Linha única: PK + CHECK `id = 1`. A aplicação só faz `UPDATE ... WHERE id = 1`. Saldo inicial pode ser negativo |
| `categorias` | id, nome(60), tipo('entrada'/'despesa'), ativa(0/1), criado_em | UNIQUE (tipo, nome) sem diferenciar maiúsculas **e acentos** (`Energia e gás` = `ENERGIA E GAS`); o mesmo nome pode existir como entrada e como despesa; UNIQUE (id, tipo) é o alvo das FKs compostas |
| `transacoes` | id, tipo, data DATE, valor DECIMAL(12,2), categoria_id, descricao(200, padrão ''), criado_em, atualizado_em | **FK composta (categoria_id, tipo) → categorias(id, tipo), RESTRICT**: o tipo da transação é sempre o da categoria; categoria com transações não pode ser excluída nem mudar de tipo. CHECK valor > 0. Exclusão física |
| `metas` | id, categoria_id, categoria_tipo (sempre 'despesa'), limite_mensal DECIMAL(12,2), atualizado_em | UNIQUE (categoria_id): no máximo 1 meta por categoria. FK composta (categoria_id, categoria_tipo) → categorias(id, tipo) **ON DELETE CASCADE** (meta é configuração, sem valor histórico; só cascateia em categoria sem transações). CHECK categoria_tipo = 'despesa' e limite > 0. "Remover meta" = DELETE da linha |
| `tentativas_login` | id, email(254), ip(45), criado_em | Sem FK (registra e-mails inexistentes). |

Tipos: dinheiro sempre `DECIMAL(12,2)` (máx. 9.999.999.999,99; nunca float). `data` e `data_saldo_inicial` são **datas civis** (`DATE`, sem fuso). `criado_em`/`atualizado_em` são `DATETIME` no fuso da sessão (`-03:00`, ver abaixo). `tipo` usa `ascii_bin` (`'Entrada'` com maiúscula é recusado).

Não existe tabela de controle de migrations: são scripts SQL numerados e aplicados em ordem (porte de demo).

## O que o banco garante e o que é da aplicação

Como o CHECK é ignorado no MySQL 5.7, **nenhuma regra depende só de CHECK** (no MySQL 5.7 o CHECK é aceito e ignorado). Toda regra é validada pela aplicação; o banco é a segunda barreira.

| Regra | MariaDB 10.2+ / MySQL 8.0.16+ | MySQL 5.7 | Aplicação |
|---|---|---|---|
| Tipo da transação = tipo da categoria | FK composta | **FK composta** | Valida |
| Categoria com transações não é excluída | FK RESTRICT | FK RESTRICT | Mostra "tem N transações; desative" |
| Nome de categoria único por tipo | UNIQUE | UNIQUE | Valida antes (mensagem amigável) |
| 1 meta por categoria | UNIQUE | UNIQUE | Grava em lote numa transação |
| Valor > 0, tipo válido, meta só em despesa, limite > 0, linha única de configurações, textos não vazios | CHECK | **não** | **Obrigatório** |
| Valor com no máximo 2 casas | **não** (o banco arredonda 1,005 → 1,01 com aviso) | não | **Obrigatório** (rejeitar) |
| Data ≤ hoje e ≥ data do saldo inicial | **não** (CHECK não aceita `CURDATE()` nem outra tabela) | não | **Obrigatório** |
| Categoria ativa na criação da transação | não | não | **Obrigatório** |
| Texto acima do limite, data inválida, valor fora da faixa | Só em **modo estrito** | Só em modo estrito | Validar + fixar o modo (abaixo) |

### Obrigatório na conexão PDO (backend)

```
SET SESSION sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION';
SET time_zone = '-03:00';
```
e `charset=utf8mb4` no DSN. O `my.ini` do XAMPP vem **sem** `STRICT_TRANS_TABLES`; nesse modo (verificado) uma descrição de 201 caracteres é **truncada em silêncio**, `2026-02-30` vira data zero e `10000000000.00` é cortado para o máximo — sem erro. `time_zone` em offset fixo porque o MariaDB do XAMPP não carrega fusos nomeados (o Brasil não tem horário de verão desde 2019). "Hoje" e "mês atual" devem vir do PHP no fuso configurado (`app.fuso`) e ir como parâmetro nas consultas, não de `CURDATE()` do servidor.

Códigos de erro úteis: duplicidade 1062; FK filho sem pai 1452; pai com filhos 1451; CHECK 4025 no MariaDB (3819 no MySQL 8); todos com SQLSTATE 23000.

## Índices e consultas recomendadas

Índices além das PKs e UNIQUEs:

| Índice | Atende |
|---|---|
| `transacoes (data)` | Lista padrão e "últimas 10" (`ORDER BY data DESC, id DESC`: o InnoDB anexa o `id` da PK, então a ordem sai do índice sem filesort); filtro só por período; relatório por categoria no período |
| `transacoes (tipo, data, valor)` | Somas por tipo e período (painel, relatórios, gráfico) lidas só do índice (cobertura); lista filtrada por tipo |
| `transacoes (categoria_id, tipo, data)` | Exigido pela FK composta; filtro por categoria + período; uso da meta (despesas da categoria no mês); contagem de transações da categoria antes de excluir |
| `tentativas_login (email, criado_em)` e `(ip, criado_em)` | Contar tentativas dentro da janela |
| `tentativas_login (criado_em)` | Limpeza dos registros antigos: `DELETE ... WHERE criado_em < ?` usa `range` neste índice, em vez de varrer a tabela |

**Recomendação ao backend:** quando o filtro de tipo for "todos", escreva `tipo IN ('entrada','despesa')` em vez de omitir o tipo. Com isso o otimizador usa os índices que começam por `tipo` ou por `(categoria_id, tipo)` em faixa. Medido (45.056 linhas sintéticas): filtro categoria + mês sem o `IN` = `ref` em 12.160 linhas; com o `IN` = `range` em 513 linhas.

Formas de consulta conferidas com `EXPLAIN` (MariaDB 10.4.32, banco de volume com 45.056 linhas, cópia sintética do seed):

| Consulta | Plano |
|---|---|
| Últimas 10 (`ORDER BY data DESC, id DESC LIMIT 10`) | `index` em `ix_transacoes_data`, 10 linhas, sem filesort |
| Entradas/despesas do mês (`tipo IN (...) AND data BETWEEN ? AND ? GROUP BY tipo`) | `range` em `ix_transacoes_tipo_data_valor`, Using index |
| Fluxo 12 meses (`... GROUP BY DATE_FORMAT(data,'%Y-%m'), tipo`) | `range` em `ix_transacoes_tipo_data_valor`, Using index (+ temporária pequena para o agrupamento) |
| Saldo (`data BETWEEN data_saldo_inicial AND hoje GROUP BY tipo`) | varredura completa do índice de cobertura (inerente: soma o histórico inteiro); sem acesso à tabela |
| Lista do mês (`data BETWEEN` + ordem + `LIMIT 20`) | `range` em `ix_transacoes_data` |
| Uso da meta (`categoria_id = ? AND tipo = 'despesa' AND data BETWEEN`) | `range` em `ix_transacoes_categoria_tipo_data` |
| Limpeza de tentativas (`DELETE ... WHERE criado_em < ?`) | `range` em `ix_tentativas_login_criado` |

Com o seed puro (352 linhas) o otimizador às vezes prefere varrer a tabela; é o esperado em tabela pequena. Nenhuma medida de tempo foi feita (só planos); o requisito de painel < 1 s é do QA.

A busca na descrição (`LIKE '%texto%'`, com `\`, `%` e `_` escapados) não usa índice: varre as linhas do período já filtrado, aceitável para pequeno comércio.

## Usuários do banco

| Usuário | Uso | Privilégios |
|---|---|---|
| Instalação / migration | Importar migration e seed (phpMyAdmin do provedor ou `root` local) | DDL no banco do sistema |
| **Runtime** da aplicação (o do `config.php`) | Tudo o que a aplicação faz | **Só `SELECT, INSERT, UPDATE, DELETE`** no banco do sistema. Sem `FILE`, `GRANT`, DDL ou acesso a outros bancos |

```sql
-- executar como administrador; senha gerada para cada instalação, nunca reaproveitada
CREATE USER 'financeiro_app'@'localhost' IDENTIFIED BY '<senha gerada>';
GRANT SELECT, INSERT, UPDATE, DELETE ON financeiro_demo.* TO 'financeiro_app'@'localhost';
```

**O host do usuário precisa casar com o `db.host` do `config.php`.** O exemplo acima cria o usuário para `'localhost'`, mas o `backend/config/config.example.php` traz `db.host = '127.0.0.1'` (conexão TCP). Em servidor com `skip-name-resolve`, a conexão por `127.0.0.1` **não** casa com um usuário `'...'@'localhost'` e o banco responde **erro 1045** (acesso negado), mesmo com usuário e senha certos. Duas saídas (use uma):

- crie o usuário **também** para o host da conexão, com os mesmos privilégios e a mesma senha:

  ```sql
  CREATE USER 'financeiro_app'@'127.0.0.1' IDENTIFIED BY '<mesma senha gerada>';
  GRANT SELECT, INSERT, UPDATE, DELETE ON financeiro_demo.* TO 'financeiro_app'@'127.0.0.1';
  ```

- ou use em `db.host` o mesmo host com o qual criou o usuário (em hospedagem compartilhada, o provedor costuma indicar o host correto; use o que ele informar).

O sintoma (login que falha com a página de login aberta normalmente; `1045` no log de erros) está em "Problemas comuns" de [../docs/instalacao-hospedagem.md](../docs/instalacao-hospedagem.md).
Verificado na instância de teste: com só esses 4 privilégios, a aplicação consegue inserir/editar/excluir transações, atualizar configurações, excluir categoria sem uso (com a cascata em `metas`) e limpar `tentativas_login`; `CREATE`/`ALTER`, leitura de `mysql.user`, `INTO OUTFILE` e outro banco são recusados. Em hospedagem que só oferece **um** usuário de banco, registrar como risco daquele cliente (revisão do `seguranca`).

## Dados pessoais

O modelo não tem CPF, telefone nem endereço. Dados pessoais: e-mail e nome do admin; e-mail e IP em `tentativas_login` (removidos pela aplicação após a janela). A descrição livre pode receber nome de pessoa em uso real: o guia orienta a não lançar dado desnecessário. Seeds só com dados fictícios.

## Instância MariaDB temporária para teste (isolada do XAMPP)

Não toca no MySQL do XAMPP (3306); escuta só em 127.0.0.1, root sem senha porque é descartável e local.

```bash
# Git Bash. QA = pasta NOVA e vazia (ex.: na pasta temporária do sistema)
QA="C:/caminho/temp/mysql-qa"
/c/xampp/mysql/bin/mysql_install_db.exe --datadir="$QA" --port=3399
/c/xampp/mysql/bin/mysqld.exe --defaults-file="$QA/my.ini" --bind-address=127.0.0.1 --port=3399 \
  --skip-name-resolve --character-set-server=utf8mb4 --collation-server=utf8mb4_general_ci \
  "--sql-mode=NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION" --console > "$QA.log" 2>&1 &
/c/xampp/mysql/bin/mysql.exe -h127.0.0.1 -P3399 -uroot -e "select @@port, @@datadir"   # conferir a instância
/c/xampp/mysql/bin/mysql.exe -h127.0.0.1 -P3399 -uroot --default-character-set=utf8mb4 < db/migrations/0001_criar_schema.sql
/c/xampp/mysql/bin/mysql.exe -h127.0.0.1 -P3399 -uroot --default-character-set=utf8mb4 < db/seeds/0001_dados_demo.sql
/c/xampp/mysql/bin/mysqladmin.exe -h127.0.0.1 -P3399 -uroot shutdown   # obrigatório ao final; depois apagar $QA
```

O `sql-mode` da instância é o mesmo do XAMPP (não estrito), para testar o cenário real; os scripts fixam o modo estrito na própria sessão.

## Rollback e recuperação

A migration 0001 é a **criação inicial**: não há dado anterior a preservar, então não existe script `down` (um `down` seria só `DROP`, que é a própria perda de dados). Recuperação:

- **Demo/local:** `DROP DATABASE financeiro_demo;` e importar de novo. Não há dado real.
- **Cliente:** backup do provedor de hospedagem + exportação CSV periódica pelo cliente. Migrations futuras que alterem estrutura com dados terão `down` em `db/rollback/` ou estratégia de recuperação documentada.

## Limitações conhecidas

- **MySQL 5.7 e MySQL 8 não testados** (só MariaDB 10.4.32 disponível). Pontos a conferir na primeira instalação em MySQL: sintaxe `CONSTRAINT nome CHECK (...)` (aceita e ignorada no 5.7), índice único em `email VARCHAR(254)` utf8mb4 (1.016 bytes; exige `ROW_FORMAT=DYNAMIC`/`innodb_large_prefix`, padrão desde o 5.7.7; MariaDB 10.2.2+ idem). O MySQL 5.7/8 liga `ONLY_FULL_GROUP_BY` por padrão: a sessão da aplicação substitui o `sql_mode`, mas escreva as consultas agrupadas compatíveis assim mesmo.
- MariaDB 10.3 não testado (10.4 é o mais próximo disponível).
- O seed envelhece (ver "Datas relativas").
