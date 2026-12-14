#!/usr/bin/env bash
# =============================================================================
# financeiro-demo | QA T3+T4 - orquestrador (Git Bash/Windows).
#
# Sobe um ambiente DESCARTÁVEL e isolado, roda os testes e derruba tudo:
#   1. MariaDB temporária (binários do XAMPP) num datadir NOVO em 127.0.0.1:$QA_DB_PORT
#   2. importa migration + seed demo limpos (db/)
#   3. copia backend/ para $QA_TMP/app com config de QA gerado (o
#      backend/config do projeto NÃO é tocado) e a sonda _qa_protegida.php
#   4. php -S: layout A ($QA_WEB_PORT), layout B ($QA_B_PORT, public/ copiado
#      para outra pasta com _raiz.php editado), HTTPS exigido sem proxy
#      confiável ($QA_H1_PORT) e com 127.0.0.1 como proxy confiável ($QA_H2_PORT)
#   5. unit -> t3_http -> t3_cli -> t3_concorrencia -> t4_http -> (reimporta o seed)
#      -> t6_vitrine (gerador + varredura) -> e2e-vitrine.mjs (Chrome) -> (desliga o banco) -> db_fora
#   6. desliga tudo e confere as portas livres
#
# NÃO toca no MySQL/Apache do XAMPP (porta 3306/80) nem em bancos existentes.
#
# Uso:
#   QA_TMP=/c/caminho/temp/novo bash testes/qa/run_t3.sh
# Variáveis: QA_TMP (obrigatória; pasta NOVA), QA_DB_PORT=3398, QA_WEB_PORT=8199,
#   QA_B_PORT=8200, QA_H1_PORT=8201, QA_H2_PORT=8202, EVIDENCIAS=<pasta PNG> (opcional),
#   VITRINE_COPIAR_PARA=<pasta> (opcional: recebe a vitrine testada se tudo passar),
#   VITRINE_EXTRAS_JSON='["#termo1#i","#termo2#i"]' (opcional; recomendada ao
#   regenerar a vitrine para publicação: padrões proibidos extras da varredura),
#   XAMPP_MYSQL_BIN=/c/xampp/mysql/bin PHP_BIN=php
# Código de saída: número de suítes com falha (0 = tudo passou).
# =============================================================================
set -u

RAIZ="$(cd "$(dirname "$0")/../.." && pwd)"
QA_TMP="${QA_TMP:?Defina QA_TMP com uma pasta temporária de trabalho NOVA}"
QA_DB_PORT="${QA_DB_PORT:-3398}"
QA_WEB_PORT="${QA_WEB_PORT:-8199}"
QA_B_PORT="${QA_B_PORT:-8200}"
QA_H1_PORT="${QA_H1_PORT:-8201}"
QA_H2_PORT="${QA_H2_PORT:-8202}"
MYBIN="${XAMPP_MYSQL_BIN:-/c/xampp/mysql/bin}"
PHP_BIN="${PHP_BIN:-php}"
PORTAS_WEB="$QA_WEB_PORT $QA_B_PORT $QA_H1_PORT $QA_H2_PORT"

log() { echo "[run_t3] $*"; }
porta_ocupada() { netstat -ano | grep -E "(127\.0\.0\.1|0\.0\.0\.0):$1 " | grep -q LISTENING; }
pid_da_porta() { netstat -ano | grep -E "127\.0\.0\.1:$1 " | grep LISTENING | awk '{print $NF}' | head -1; }
mata_porta() {
  local pid
  pid="$(pid_da_porta "$1")"
  if [ -n "$pid" ]; then taskkill //PID "$pid" //T //F >/dev/null 2>&1 || true; fi
}

# --- Travas de segurança ------------------------------------------------------
for p in "$QA_DB_PORT" $PORTAS_WEB; do
  if [ "$p" = "3306" ] || [ "$p" = "80" ] || [ "$p" = "443" ]; then log "porta $p proibida (XAMPP)"; exit 2; fi
  if porta_ocupada "$p"; then log "porta $p já está em uso; abortando"; exit 2; fi
done
[ -e "$QA_TMP" ] && [ -n "$(ls -A "$QA_TMP" 2>/dev/null)" ] && { log "QA_TMP já tem conteúdo; use uma pasta nova"; exit 2; }
mkdir -p "$QA_TMP" || exit 2
U="$(cygpath -u "$(cygpath -m -l "$QA_TMP")")"
if [ ! -d "$U" ] || [ "${#U}" -le 5 ]; then log "QA_TMP inválido"; exit 2; fi
W() { cygpath -m "$1"; }   # caminho Windows com barras normais (C:/...)

DATADIR="$U/mysql-qa"; APP="$U/app"; SESS="$U/var/sessoes"; LOGDIR="$U/var/log"; ERRLOG="$LOGDIR/php-error.log"
mkdir -p "$SESS" "$LOGDIR" "$U/var/sessoes-h1" "$U/var/sessoes-h2" "$U/var/sessoes-vitrine"

limpeza() {
  log "limpeza: desligando php -S e MariaDB de QA"
  for p in $PORTAS_WEB; do mata_porta "$p"; done
  "$MYBIN/mysqladmin.exe" -h127.0.0.1 -P"$QA_DB_PORT" -uroot shutdown >/dev/null 2>&1 || true
  sleep 3
  for p in "$QA_DB_PORT" $PORTAS_WEB; do
    if porta_ocupada "$p"; then log "ATENÇÃO: porta $p ainda ocupada"; else log "porta $p livre"; fi
  done
}
trap limpeza EXIT

# --- 1. MariaDB descartável ---------------------------------------------------
log "criando datadir $DATADIR"
"$MYBIN/mysql_install_db.exe" --datadir="$(cygpath -w "$DATADIR")" --port="$QA_DB_PORT" > "$U/install_db.log" 2>&1 \
  || { log "mysql_install_db falhou"; cat "$U/install_db.log"; exit 3; }
# sql_mode SEM STRICT de propósito (igual ao my.ini do XAMPP): prova que a
# aplicação liga o modo estrito na própria conexão.
"$MYBIN/mysqld.exe" --defaults-file="$(cygpath -w "$DATADIR/my.ini")" --bind-address=127.0.0.1 --port="$QA_DB_PORT" \
  --skip-name-resolve --character-set-server=utf8mb4 --collation-server=utf8mb4_general_ci \
  "--sql-mode=NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION" --console > "$U/mysqld.log" 2>&1 &
for i in $(seq 1 30); do
  "$MYBIN/mysqladmin.exe" -h127.0.0.1 -P"$QA_DB_PORT" -uroot ping >/dev/null 2>&1 && break
  sleep 1
done
INFO="$("$MYBIN/mysql.exe" -h127.0.0.1 -P"$QA_DB_PORT" -uroot -N -e "select @@port, @@version, @@datadir")" || { log "MariaDB não subiu"; exit 3; }
log "instância: $INFO"
echo "$INFO" | grep -qi "mysql-qa" || { log "datadir inesperado; abortando"; exit 3; }

log "importando migration + seed demo"
"$MYBIN/mysql.exe" -h127.0.0.1 -P"$QA_DB_PORT" -uroot --default-character-set=utf8mb4 < "$RAIZ/db/migrations/0001_criar_schema.sql" || exit 3
"$MYBIN/mysql.exe" -h127.0.0.1 -P"$QA_DB_PORT" -uroot --default-character-set=utf8mb4 < "$RAIZ/db/seeds/0001_dados_demo.sql" || exit 3

# --- 2. Cópias do backend com config de QA -------------------------------------
SONDA='<?php
declare(strict_types=1);
require __DIR__ . "/_raiz.php";
require APP_RAIZ . "/src/bootstrap.php";
exigir_metodo(["GET"]);
exigir_login();
render_layout("<p>PROTEGIDA-OK</p>" . csrf_campo(), ["titulo" => "Sonda", "classe_pagina" => "interna", "mensagem" => flash_obter()]);
'
copia() { # destino
  mkdir -p "$1"
  cp -r "$RAIZ/backend/." "$1/"
  rm -f "$1/config/config.php"
  printf '%s' "$SONDA" > "$1/public/_qa_protegida.php"
}
copia "$APP"
"$PHP_BIN" "$RAIZ/testes/qa/gerar_config.php" "$(W "$APP/config/config.php")" \
  "db.porta=$QA_DB_PORT" "sessao.pasta=\"$(W "$SESS")\"" "app.error_log=\"$(W "$ERRLOG")\"" || exit 3

copia "$U/app-h1"
"$PHP_BIN" "$RAIZ/testes/qa/gerar_config.php" "$(W "$U/app-h1/config/config.php")" \
  "db.porta=$QA_DB_PORT" "sessao.pasta=\"$(W "$U/var/sessoes-h1")\"" "app.error_log=\"$(W "$ERRLOG")\"" \
  'https.exigir=true' 'https.host="financeiro.exemplo.test"' || exit 3

copia "$U/app-h2"
"$PHP_BIN" "$RAIZ/testes/qa/gerar_config.php" "$(W "$U/app-h2/config/config.php")" \
  "db.porta=$QA_DB_PORT" "sessao.pasta=\"$(W "$U/var/sessoes-h2")\"" "app.error_log=\"$(W "$ERRLOG")\"" \
  'https.exigir=true' 'https.host="financeiro.exemplo.test"' 'rede.proxies_confiaveis=["127.0.0.1"]' 'csv.max_linhas=50' || exit 3

# Layout B: só o conteúdo de public/ numa "public_html", _raiz.php aponta para $APP.
mkdir -p "$U/layoutb/public_html"
cp -r "$APP/public/." "$U/layoutb/public_html/"
sed -i "s#^define('APP_RAIZ', dirname(__DIR__));#define('APP_RAIZ', '$(W "$APP")');#" "$U/layoutb/public_html/_raiz.php"
grep -q "define('APP_RAIZ', '$(W "$APP")');" "$U/layoutb/public_html/_raiz.php" || { log "falha ao editar _raiz.php do layout B"; exit 3; }

# --- 3. php -S ------------------------------------------------------------------
# Sem session.save_path/error_log na linha de comando: quem define é a config
# da aplicação (sessao.pasta e app.error_log), que é justamente o que se testa.
"$PHP_BIN" -S "127.0.0.1:$QA_WEB_PORT" -t "$APP/public" > "$U/php-s-a.log" 2>&1 &
"$PHP_BIN" -S "127.0.0.1:$QA_B_PORT" -t "$U/layoutb/public_html" > "$U/php-s-b.log" 2>&1 &
"$PHP_BIN" -S "127.0.0.1:$QA_H1_PORT" -t "$U/app-h1/public" > "$U/php-s-h1.log" 2>&1 &
"$PHP_BIN" -S "127.0.0.1:$QA_H2_PORT" -t "$U/app-h2/public" > "$U/php-s-h2.log" 2>&1 &
sleep 2

export QA_BASE_URL="http://127.0.0.1:$QA_WEB_PORT"
export QA_BASE_URL_B="http://127.0.0.1:$QA_B_PORT"
export QA_BASE_URL_HTTPS1="http://127.0.0.1:$QA_H1_PORT"
export QA_BASE_URL_HTTPS2="http://127.0.0.1:$QA_H2_PORT"
export QA_DB_PORT
export QA_TMP="$(cygpath -w "$U")" QA_APP="$(W "$APP")" QA_SESSION_DIR="$(cygpath -w "$SESS")" QA_PHP_ERROR_LOG="$(cygpath -w "$ERRLOG")"

FALHAS=0
"$PHP_BIN" "$RAIZ/testes/unit/nucleo_test.php" || FALHAS=$((FALHAS+1))
"$PHP_BIN" "$RAIZ/testes/qa/t3_http.php" || FALHAS=$((FALHAS+1))
"$PHP_BIN" "$RAIZ/testes/qa/t3_cli.php" || FALHAS=$((FALHAS+1))
"$PHP_BIN" "$RAIZ/testes/qa/t3_concorrencia.php" || FALHAS=$((FALHAS+1))
"$PHP_BIN" "$RAIZ/testes/qa/t4_http.php" || FALHAS=$((FALHAS+1))

# --- T6: vitrine estática, a partir de um seed demo LIMPO -----------------------
log "reimportando migration + seed demo para a vitrine (a T4 altera dados)"
"$MYBIN/mysql.exe" -h127.0.0.1 -P"$QA_DB_PORT" -uroot -e "DROP DATABASE financeiro_demo" || exit 3
"$MYBIN/mysql.exe" -h127.0.0.1 -P"$QA_DB_PORT" -uroot --default-character-set=utf8mb4 < "$RAIZ/db/migrations/0001_criar_schema.sql" || exit 3
"$MYBIN/mysql.exe" -h127.0.0.1 -P"$QA_DB_PORT" -uroot --default-character-set=utf8mb4 < "$RAIZ/db/seeds/0001_dados_demo.sql" || exit 3
copia "$U/app-vitrine"
rm -f "$U/app-vitrine/public/_qa_protegida.php"
"$PHP_BIN" "$RAIZ/testes/qa/gerar_config.php" "$(W "$U/app-vitrine/config/config.php")"   "db.porta=$QA_DB_PORT" "sessao.pasta=\"$(W "$U/var/sessoes-vitrine")\"" "app.error_log=\"$(W "$ERRLOG")\"" 'vitrine.ativa=true' || exit 3
# Padrões proibidos extras (T8R-B1): lidos da variável VITRINE_EXTRAS_JSON (lista
# JSON de regex), nunca de arquivo versionado. Lidos por getenv() no PHP para não
# passar pela conversão de argumentos do Git Bash. Os valores não vão para o log.
if [ -n "${VITRINE_EXTRAS_JSON:-}" ]; then
  VITRINE_EXTRAS_JSON="$VITRINE_EXTRAS_JSON" "$PHP_BIN" -r '
    define("APP_INICIADA", true); $f = $argv[1]; $c = require $f;
    $x = json_decode((string) getenv("VITRINE_EXTRAS_JSON"), true, 8);
    if (!is_array($x) || !array_is_list($x) || $x === [] || array_filter($x, static fn ($v): bool => !is_string($v) || $v === "" || @preg_match($v, "") === false) !== []) {
        fwrite(STDERR, "VITRINE_EXTRAS_JSON inválida: use uma lista JSON de expressões regulares PCRE válidas e não vazias\n"); exit(2);
    }
    $c["vitrine"]["padroes_proibidos_extras"] = $x;
    file_put_contents($f, "<?php\n\n// Gerado por testes/qa/run_t3.sh (QA descartável).\n\ndeclare(strict_types=1);\n\ndefined(\"APP_INICIADA\") || exit;\n\nreturn " . var_export($c, true) . ";\n");
    echo count($x), "\n";' "$(W "$U/app-vitrine/config/config.php")" > "$U/extras.count" || { log "VITRINE_EXTRAS_JSON inválida"; exit 3; }
  log "vitrine: $(cat "$U/extras.count") padrões proibidos extras aplicados (valores fora do log)"
  export QA_VITRINE_EXTRAS_N="$(cat "$U/extras.count")"
else
  log "ATENÇÃO: VITRINE_EXTRAS_JSON não definida; a vitrine é varrida só com as regras genéricas (sem termos institucionais)"
  export QA_VITRINE_EXTRAS_N=0
fi
export QA_APP_VITRINE="$(W "$U/app-vitrine")" QA_VITRINE_SAIDA="$(W "$U/vitrine")"
"$PHP_BIN" "$RAIZ/testes/qa/t6_vitrine.php" || FALHAS=$((FALHAS+1))
if command -v node >/dev/null 2>&1; then
  VITRINE="$(W "$U/vitrine")" EVIDENCIAS="${EVIDENCIAS:-}" node --experimental-websocket "$RAIZ/testes/qa/e2e-vitrine.mjs" || FALHAS=$((FALHAS+1))
else
  log "node ausente: teste da vitrine no Chrome NÃO EXECUTADO"; FALHAS=$((FALHAS+1))
fi
# Copia a vitrine JÁ TESTADA para a pasta pedida (ex.: vitrine/ do projeto),
# só se tudo passou até aqui. Nunca publica nada.
if [ -n "${VITRINE_COPIAR_PARA:-}" ]; then
  if [ "$FALHAS" -eq 0 ]; then
    if [ -d "$VITRINE_COPIAR_PARA" ] && [ -n "$(ls -A "$VITRINE_COPIAR_PARA" 2>/dev/null)" ] && [ ! -f "$VITRINE_COPIAR_PARA/.vitrine-gerada" ]; then
      log "VITRINE_COPIAR_PARA tem conteúdo que não é vitrine; não copiado"; FALHAS=$((FALHAS+1))
    else
      rm -rf "$VITRINE_COPIAR_PARA"; mkdir -p "$VITRINE_COPIAR_PARA"; cp -r "$U/vitrine/." "$VITRINE_COPIAR_PARA/"
      log "vitrine testada copiada para $VITRINE_COPIAR_PARA"
    fi
  else
    log "há suítes com falha: vitrine NÃO copiada para $VITRINE_COPIAR_PARA"
  fi
fi

# --- 4. Banco indisponível ------------------------------------------------------
log "desligando o banco para o teste de indisponibilidade"
"$MYBIN/mysqladmin.exe" -h127.0.0.1 -P"$QA_DB_PORT" -uroot shutdown
sleep 3
"$PHP_BIN" "$RAIZ/testes/qa/db_fora.php" || FALHAS=$((FALHAS+1))

# Nada de sessão gravada fora das pastas configuradas.
if ls "$SESS" | grep -q '^sess_'; then log "sessões gravadas em sessao.pasta: OK"; else log "ATENÇÃO: nenhuma sessão em sessao.pasta"; FALHAS=$((FALHAS+1)); fi

log "suítes com falha: $FALHAS"
exit "$FALHAS"
