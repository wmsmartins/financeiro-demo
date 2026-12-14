#!/usr/bin/env bash
# =============================================================================
# financeiro-demo | T5 (javascript) - testes do app.js e do grafico.js.
#
#   1. testes unitários em Node (funções puras + estáticos + paridade com o PHP)
#   2. ambiente DESCARTÁVEL no mesmo molde do testes/qa/run_t3.sh:
#      MariaDB temporária (binários do XAMPP, datadir NOVO, 127.0.0.1:$JS_DB_PORT)
#      + migration + seed demo + cópia do backend com config gerado + php -S
#      em 127.0.0.1:$JS_WEB_PORT
#   3. testes/js/e2e-chrome.mjs no Chrome headless (CDP, sem pacotes) em
#      360/768/1280 px, contando erros de console e violações de CSP
#   4. derruba tudo e confere as portas livres
#
# Não toca no MySQL/Apache do XAMPP (3306/80) nem no backend/config do projeto.
#
# Uso:  QA_TMP=/c/caminho/temp/novo bash testes/js/run_t5.sh
# Variáveis: QA_TMP (obrigatória; pasta NOVA), JS_DB_PORT=3397, JS_WEB_PORT=8197,
#   XAMPP_MYSQL_BIN=/c/xampp/mysql/bin PHP_BIN=php CHROME=<caminho do chrome.exe>
#   EVIDENCIAS=<pasta para capturas PNG> (opcional)
# Código de saída: número de etapas com falha (0 = tudo passou).
# =============================================================================
set -u

RAIZ="$(cd "$(dirname "$0")/../.." && pwd)"
QA_TMP="${QA_TMP:?Defina QA_TMP com uma pasta temporária de trabalho NOVA}"
JS_DB_PORT="${JS_DB_PORT:-3397}"
JS_WEB_PORT="${JS_WEB_PORT:-8197}"
MYBIN="${XAMPP_MYSQL_BIN:-/c/xampp/mysql/bin}"
PHP_BIN="${PHP_BIN:-php}"

log() { echo "[run_t5] $*"; }
porta_ocupada() { netstat -ano | grep -E "(127\.0\.0\.1|0\.0\.0\.0):$1 " | grep -q LISTENING; }
pid_da_porta() { netstat -ano | grep -E "127\.0\.0\.1:$1 " | grep LISTENING | awk '{print $NF}' | head -1; }
mata_porta() {
  local pid
  pid="$(pid_da_porta "$1")"
  if [ -n "$pid" ]; then taskkill //PID "$pid" //T //F >/dev/null 2>&1 || true; fi
}

FALHAS=0
log "1/3 testes unitários (Node)"
node --test "$RAIZ/testes/js/unit.test.mjs" > "$QA_TMP.unit.log" 2>&1 || true
if grep -q '^# fail 0' "$QA_TMP.unit.log"; then
  log "unitários: $(grep -E '^# pass' "$QA_TMP.unit.log")"
else
  cat "$QA_TMP.unit.log"; FALHAS=$((FALHAS+1))
fi
rm -f "$QA_TMP.unit.log"

for p in "$JS_DB_PORT" "$JS_WEB_PORT"; do
  if [ "$p" = "3306" ] || [ "$p" = "80" ] || [ "$p" = "443" ]; then log "porta $p proibida (XAMPP)"; exit 2; fi
  if porta_ocupada "$p"; then log "porta $p já está em uso; abortando"; exit 2; fi
done
[ -e "$QA_TMP" ] && [ -n "$(ls -A "$QA_TMP" 2>/dev/null)" ] && { log "QA_TMP já tem conteúdo; use uma pasta nova"; exit 2; }
mkdir -p "$QA_TMP" || exit 2
U="$(cygpath -u "$(cygpath -m -l "$QA_TMP")")"
if [ ! -d "$U" ] || [ "${#U}" -le 5 ]; then log "QA_TMP inválido"; exit 2; fi
W() { cygpath -m "$1"; }

DATADIR="$U/mysql-js"; APP="$U/app"; SESS="$U/var/sessoes"; LOGDIR="$U/var/log"; ERRLOG="$LOGDIR/php-error.log"
mkdir -p "$SESS" "$LOGDIR"

limpeza() {
  log "limpeza: desligando php -S e MariaDB descartáveis"
  mata_porta "$JS_WEB_PORT"
  "$MYBIN/mysqladmin.exe" -h127.0.0.1 -P"$JS_DB_PORT" -uroot shutdown >/dev/null 2>&1 || true
  sleep 3
  for p in "$JS_DB_PORT" "$JS_WEB_PORT"; do
    if porta_ocupada "$p"; then log "ATENÇÃO: porta $p ainda ocupada"; else log "porta $p livre"; fi
  done
}
trap limpeza EXIT

log "2/3 MariaDB descartável em $DATADIR"
"$MYBIN/mysql_install_db.exe" --datadir="$(cygpath -w "$DATADIR")" --port="$JS_DB_PORT" > "$U/install_db.log" 2>&1 \
  || { log "mysql_install_db falhou"; cat "$U/install_db.log"; exit 3; }
"$MYBIN/mysqld.exe" --defaults-file="$(cygpath -w "$DATADIR/my.ini")" --bind-address=127.0.0.1 --port="$JS_DB_PORT" \
  --skip-name-resolve --character-set-server=utf8mb4 --collation-server=utf8mb4_general_ci \
  "--sql-mode=NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION" --console > "$U/mysqld.log" 2>&1 &
for i in $(seq 1 30); do
  "$MYBIN/mysqladmin.exe" -h127.0.0.1 -P"$JS_DB_PORT" -uroot ping >/dev/null 2>&1 && break
  sleep 1
done
INFO="$("$MYBIN/mysql.exe" -h127.0.0.1 -P"$JS_DB_PORT" -uroot -N -e "select @@port, @@datadir")" || { log "MariaDB não subiu"; exit 3; }
echo "$INFO" | grep -qi "mysql-js" || { log "datadir inesperado; abortando"; exit 3; }
"$MYBIN/mysql.exe" -h127.0.0.1 -P"$JS_DB_PORT" -uroot --default-character-set=utf8mb4 < "$RAIZ/db/migrations/0001_criar_schema.sql" || exit 3
"$MYBIN/mysql.exe" -h127.0.0.1 -P"$JS_DB_PORT" -uroot --default-character-set=utf8mb4 < "$RAIZ/db/seeds/0001_dados_demo.sql" || exit 3

mkdir -p "$APP"
cp -r "$RAIZ/backend/." "$APP/"
rm -f "$APP/config/config.php"
"$PHP_BIN" "$RAIZ/testes/qa/gerar_config.php" "$(W "$APP/config/config.php")" \
  "db.porta=$JS_DB_PORT" "sessao.pasta=\"$(W "$SESS")\"" "app.error_log=\"$(W "$ERRLOG")\"" || exit 3

"$PHP_BIN" -S "127.0.0.1:$JS_WEB_PORT" -t "$APP/public" > "$U/php-s.log" 2>&1 &
sleep 2

log "3/3 E2E no Chrome headless"
export JS_BASE_URL="http://127.0.0.1:$JS_WEB_PORT"
node --experimental-websocket "$RAIZ/testes/js/e2e-chrome.mjs" || FALHAS=$((FALHAS+1))

if [ -s "$ERRLOG" ]; then log "ATENÇÃO: php-error.log não está vazio:"; cat "$ERRLOG"; FALHAS=$((FALHAS+1)); else log "php-error.log vazio"; fi

log "etapas com falha: $FALHAS"
exit "$FALHAS"
