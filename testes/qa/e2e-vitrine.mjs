// financeiro-demo | T6 - vitrine estática no Chrome headless real.
//
// Serve a pasta gerada por bin/gerar-vitrine.php com um servidor ESTÁTICO
// mínimo (Node, sem PHP, só GET/HEAD, só arquivos dentro da pasta, só em
// 127.0.0.1), abre cada página no Chrome headless pelo DevTools Protocol
// (molde de testes/js/e2e-chrome.mjs, sem pacotes) e confere:
//   - 0 erros/avisos de console, exceções ou violações de CSP;
//   - nenhuma resposta >= 400 (todos os links, CSS, JS e ícone existem);
//   - faixa da vitrine visível, todos os controles de formulário desabilitados;
//   - navegação pelo menu entre as páginas estáticas;
//   - nenhum formulário envia nada (clique, Enter e submit() programático,
//     este último barrado pela CSP form-action 'none');
//   - gráfico desenhado pelo grafico.js; menu do celular pelo app.js.
//
// Rodar: VITRINE=<pasta> node --experimental-websocket testes/qa/e2e-vitrine.mjs
// Opcional: CHROME=<chrome.exe>, EVIDENCIAS=<pasta para PNG>.

import { spawn, spawnSync } from "node:child_process";
import { createServer } from "node:http";
import { existsSync, mkdtempSync, rmSync, readFileSync, writeFileSync, mkdirSync, statSync, readdirSync } from "node:fs";
import { tmpdir } from "node:os";
import { join, resolve, sep, extname } from "node:path";

const RAIZ = resolve(process.env.VITRINE || "");
if (!process.env.VITRINE || !existsSync(join(RAIZ, "index.html"))) {
  console.error("Defina VITRINE com a pasta gerada (precisa ter index.html).");
  process.exit(2);
}
const EVIDENCIAS = process.env.EVIDENCIAS || "";
const CHROME = [process.env.CHROME, "C:/Program Files/Google/Chrome/Application/chrome.exe",
  "C:/Program Files (x86)/Google/Chrome/Application/chrome.exe", "/usr/bin/google-chrome", "/usr/bin/chromium"]
  .filter(Boolean).find((c) => existsSync(c));
if (!CHROME) { console.error("Chrome não encontrado (defina CHROME)."); process.exit(2); }
if (typeof WebSocket !== "function") { console.error("Rode com: node --experimental-websocket ..."); process.exit(2); }

// ------------------------------------------------------------ servidor estático
const TIPOS = { ".html": "text/html; charset=utf-8", ".css": "text/css; charset=utf-8", ".js": "text/javascript; charset=utf-8",
  ".svg": "image/svg+xml", ".csv": "text/csv; charset=utf-8", ".png": "image/png" };
const pedidos = [];
const servidor = createServer((req, res) => {
  const caminho = decodeURIComponent(new URL(req.url, "http://x").pathname);
  const alvo = resolve(RAIZ, "." + (caminho === "/" ? "/index.html" : caminho));
  let status = 200;
  if (!["GET", "HEAD"].includes(req.method)) status = 405;
  else if (!(alvo === RAIZ || alvo.startsWith(RAIZ + sep)) || !existsSync(alvo) || !statSync(alvo).isFile()) status = 404;
  pedidos.push({ metodo: req.method, caminho, status });
  if (status !== 200) { res.writeHead(status); res.end(); return; }
  res.writeHead(200, { "Content-Type": TIPOS[extname(alvo)] || "application/octet-stream", "X-Content-Type-Options": "nosniff" });
  res.end(req.method === "HEAD" ? undefined : readFileSync(alvo));
});
await new Promise((ok) => servidor.listen(0, "127.0.0.1", ok));
const BASE = `http://127.0.0.1:${servidor.address().port}`;

// ------------------------------------------------------------ Chrome (CDP)
class Cdp {
  constructor(ws) {
    this.ws = ws; this.id = 0; this.pendentes = new Map(); this.ouvintes = [];
    ws.addEventListener("message", (ev) => {
      const msg = JSON.parse(typeof ev.data === "string" ? ev.data : Buffer.from(ev.data).toString("utf8"));
      if (msg.id && this.pendentes.has(msg.id)) {
        const { ok, falha } = this.pendentes.get(msg.id);
        this.pendentes.delete(msg.id);
        msg.error ? falha(new Error(JSON.stringify(msg.error))) : ok(msg.result);
      } else if (msg.method) for (const f of this.ouvintes) f(msg);
    });
  }
  enviar(method, params = {}, sessionId) {
    const id = ++this.id;
    const msg = { id, method, params };
    if (sessionId) msg.sessionId = sessionId;
    this.ws.send(JSON.stringify(msg));
    return new Promise((ok, falha) => this.pendentes.set(id, { ok, falha }));
  }
  ouvir(f) { this.ouvintes.push(f); }
}
const espera = (ms) => new Promise((r) => setTimeout(r, ms));
const perfil = mkdtempSync(join(tmpdir(), "financeiro-vitrine-"));
const ARGS = ["--headless=new", "--remote-debugging-port=0", "--remote-debugging-address=127.0.0.1", `--user-data-dir=${perfil}`,
  "--no-first-run", "--no-default-browser-check", "--disable-extensions", "--disable-sync", "--window-size=1280,900", "about:blank"];
let pidChrome = null;
if (process.platform === "win32") {
  const lista = ARGS.map((a) => `'${a.replace(/'/g, "''")}'`).join(",");
  const r = spawnSync("powershell", ["-NoProfile", "-Command", `(Start-Process -FilePath '${CHROME}' -ArgumentList ${lista} -PassThru).Id`], { encoding: "utf8" });
  pidChrome = Number((r.stdout || "").trim()) || null;
} else {
  pidChrome = spawn(CHROME, ARGS, { stdio: "ignore" }).pid;
}
let wsUrl = null;
for (let i = 0; i < 100 && !wsUrl; i++) {
  await espera(100);
  try {
    const [porta, caminho] = readFileSync(join(perfil, "DevToolsActivePort"), "utf8").split(/\r?\n/);
    if (porta && caminho) wsUrl = `ws://127.0.0.1:${porta}${caminho}`;
  } catch { /* ainda não criado */ }
}
if (!wsUrl) { console.error("Chrome não abriu a porta de depuração."); process.exit(2); }
const ws = new WebSocket(wsUrl);
await new Promise((ok, falha) => { ws.addEventListener("open", ok, { once: true }); ws.addEventListener("error", falha, { once: true }); });
const cdp = new Cdp(ws);

const problemas = [];
const respostasRuins = [];
const dialogos = [];
let sessao;

async function preparar() {
  const { targetId } = await cdp.enviar("Target.createTarget", { url: "about:blank" });
  ({ sessionId: sessao } = await cdp.enviar("Target.attachToTarget", { targetId, flatten: true }));
  cdp.ouvir(async (m) => {
    if (m.sessionId !== sessao) return;
    if (m.method === "Runtime.exceptionThrown") problemas.push("exceção: " + JSON.stringify(m.params.exceptionDetails.text));
    if (m.method === "Runtime.consoleAPICalled") problemas.push("console." + m.params.type + ": " + JSON.stringify(m.params.args.map((a) => a.value)));
    if (m.method === "Log.entryAdded" && ["error", "warning"].includes(m.params.entry.level)) {
      problemas.push(`log ${m.params.entry.source}/${m.params.entry.level}: ${m.params.entry.text}`);
    }
    if (m.method === "Network.responseReceived" && m.params.response.status >= 400) {
      respostasRuins.push(`${m.params.response.status} ${m.params.response.url}`);
    }
    if (m.method === "Page.javascriptDialogOpening") {
      dialogos.push(m.params.message);
      await cdp.enviar("Page.handleJavaScriptDialog", { accept: false }, sessao);
    }
  });
  for (const d of ["Runtime", "Log", "Page", "Network"]) await cdp.enviar(`${d}.enable`, {}, sessao);
}

async function avaliar(expr) {
  const r = await cdp.enviar("Runtime.evaluate", { expression: expr, awaitPromise: true, returnByValue: true }, sessao);
  if (r.exceptionDetails) throw new Error("avaliar: " + (r.exceptionDetails.exception?.description || r.exceptionDetails.text));
  return r.result.value;
}
async function esperarCarga() {
  await espera(150);
  for (let i = 0; i < 60; i++) {
    try { if (await avaliar("document.readyState === 'complete'")) break; } catch { /* trocando */ }
    await espera(100);
  }
  await espera(200);
}
async function abrir(caminho) {
  await cdp.enviar("Page.navigate", { url: BASE + "/" + caminho }, sessao);
  await esperarCarga();
}
async function viewport(largura) {
  await cdp.enviar("Emulation.setDeviceMetricsOverride", { width: largura, height: 900, deviceScaleFactor: 1, mobile: largura < 768 }, sessao);
  await espera(250);
}
async function clicar(seletor) {
  await avaliar(`(() => { const e = document.querySelector(${JSON.stringify(seletor)}); if (!e) throw new Error('não achei'); e.scrollIntoView({block:'center'}); return true; })()`);
  const c = await avaliar(`(() => { const r = document.querySelector(${JSON.stringify(seletor)}).getBoundingClientRect(); return {x: r.left + r.width/2, y: r.top + r.height/2}; })()`);
  for (const type of ["mousePressed", "mouseReleased"]) {
    await cdp.enviar("Input.dispatchMouseEvent", { type, x: c.x, y: c.y, button: "left", clickCount: 1 }, sessao);
  }
}
async function captura(nome) {
  if (!EVIDENCIAS) return;
  mkdirSync(EVIDENCIAS, { recursive: true });
  const m = await cdp.enviar("Page.getLayoutMetrics", {}, sessao);
  const r = await cdp.enviar("Page.captureScreenshot", { format: "png", captureBeyondViewport: true,
    clip: { x: 0, y: 0, width: Math.ceil(m.cssContentSize.width), height: Math.min(Math.ceil(m.cssContentSize.height), 6000), scale: 1 } }, sessao);
  writeFileSync(join(EVIDENCIAS, nome + ".png"), Buffer.from(r.data, "base64"));
}

const resultados = [];
async function cenario(nome, fn, { permitirCsp = false } = {}) {
  const antesP = problemas.length;
  const antesR = respostasRuins.length;
  try {
    await fn();
    await espera(100);
    let novos = problemas.slice(antesP);
    if (permitirCsp) novos = novos.filter((p) => !/form-action/.test(p));
    if (novos.length) throw new Error("console: " + novos.join(" | "));
    const ruins = respostasRuins.slice(antesR);
    if (ruins.length) throw new Error("respostas com erro: " + ruins.join(" | "));
    resultados.push(true);
    console.log("PASSOU  " + nome);
  } catch (e) {
    resultados.push(false);
    console.log("FALHOU  " + nome + "\n        " + e.message);
  }
}
const verdade = (v, msg) => { if (!v) throw new Error(msg); };

const PAGINAS = readdirSync(RAIZ).filter((f) => f.endsWith(".html")).sort();
let codigo = 1;
try {
  await preparar();
  await viewport(1280);

  for (const pagina of PAGINAS) {
    await cenario(`${pagina}: abre sem erro de console/CSP, sem 404, faixa visível, formulários desabilitados`, async () => {
      await abrir(pagina);
      const e = await avaliar(`(() => {
        const faixa = document.querySelector('.faixa-demo');
        const controles = [...document.querySelectorAll('form input, form select, form textarea, form button')];
        return {
          titulo: document.title, h1: !!document.querySelector('h1'),
          faixa: !!faixa && faixa.getBoundingClientRect().height > 0,
          forms: document.forms.length,
          habilitados: controles.filter((c) => !c.matches(':disabled')).map((c) => c.name || c.id || c.textContent.trim()),
          acoes: [...document.forms].filter((f) => f.hasAttribute('action') || f.hasAttribute('method')).length,
          css: getComputedStyle(document.body).fontFamily !== '' && document.styleSheets.length > 0,
        };
      })()`);
      verdade(e.h1 && e.faixa, "sem h1 ou sem faixa: " + JSON.stringify(e));
      verdade(e.habilitados.length === 0, "controles habilitados: " + e.habilitados.join(","));
      verdade(e.acoes === 0, "form com action/method");
      verdade(e.css, "CSS não carregou");
      await captura("vitrine-" + pagina.replace(".html", "") + "-1280");
    });
  }

  await cenario("navegação pelo menu entre todas as páginas estáticas (clique real)", async () => {
    await abrir("painel.html");
    const destinos = await avaliar("[...document.querySelectorAll('#menu-principal a')].map(a => a.getAttribute('href'))");
    verdade(destinos.length === 7, "menu com " + destinos.length + " itens");
    for (const destino of destinos) {
      await abrir("painel.html");
      await clicar(`#menu-principal a[href="${destino}"]`);
      await esperarCarga();
      const atual = await avaliar("location.pathname + '|' + (document.querySelector('#menu-principal a[aria-current=page]')||{}).getAttribute?.('href')");
      verdade(atual === "/" + destino + "|" + destino, `clique em ${destino} levou a ${atual}`);
    }
  });

  await cenario("links internos: Nova transação, Ver todas, Editar, Exportar CSV, atalhos e marca", async () => {
    await abrir("painel.html");
    await clicar(".cabecalho-pagina a.botao--primario"); await esperarCarga();
    verdade(await avaliar("location.pathname") === "/transacao.html", "Nova transação");
    await abrir("painel.html");
    await clicar("#ultimas-transacoes a"); await esperarCarga();
    verdade(await avaliar("location.pathname") === "/transacao-editar.html", "link da última transação");
    await abrir("transacoes.html");
    await clicar('a.atalho[href="transacoes.html"]'); await esperarCarga();
    verdade(await avaliar("location.pathname") === "/transacoes.html", "atalho de período navega (não envia formulário)");
    await abrir("relatorios.html");
    const csv = await avaliar("fetch(document.getElementById('exportar-csv').href).then(r => r.status + '|' + r.headers.get('content-type'))");
    verdade(csv === "200|text/csv; charset=utf-8", "CSV de exemplo: " + csv);
    await clicar("a.marca"); await esperarCarga();
    verdade(await avaliar("location.pathname") === "/painel.html", "marca leva ao painel");
  });

  await cenario("painel: grafico.js desenha o SVG a partir do JSON (data-estado=pronto)", async () => {
    await abrir("painel.html");
    for (let i = 0; i < 30 && (await avaliar("document.getElementById('grafico-fluxo').dataset.estado")) !== "pronto"; i++) await espera(100);
    const g = await avaliar("(() => { const a = document.getElementById('grafico-fluxo'); return [a.dataset.estado, a.querySelectorAll('svg rect').length]; })()");
    verdade(g[0] === "pronto" && g[1] >= 24, "gráfico: " + JSON.stringify(g));
  });

  await cenario("nenhum formulário envia: clique nos botões e Enter não navegam nem fazem requisição", async () => {
    for (const pagina of ["transacao.html", "transacao-editar.html", "categorias.html", "metas.html", "configuracoes.html", "transacoes.html"]) {
      await abrir(pagina);
      const antes = pedidos.length;
      const botoes = await avaliar("document.querySelectorAll('form button[type=submit]').length");
      for (let i = 0; i < Math.min(botoes, 8); i++) {
        await avaliar(`(() => { const b = document.querySelectorAll('form button[type=submit]')[${i}]; b.setAttribute('data-alvo-teste', '1'); return true; })()`);
        try { await clicar('[data-alvo-teste="1"]'); } catch { /* botão dentro de details fechado */ }
        await avaliar("document.querySelector('[data-alvo-teste]')?.removeAttribute('data-alvo-teste') ?? true");
      }
      await cdp.enviar("Input.dispatchKeyEvent", { type: "keyDown", key: "Enter", code: "Enter", windowsVirtualKeyCode: 13 }, sessao);
      await cdp.enviar("Input.dispatchKeyEvent", { type: "keyUp", key: "Enter", code: "Enter", windowsVirtualKeyCode: 13 }, sessao);
      await espera(300);
      verdade(await avaliar("location.pathname + location.search") === "/" + pagina, `${pagina}: navegou`);
      verdade(pedidos.length === antes, `${pagina}: ${pedidos.length - antes} requisição(ões) após os cliques`);
    }
    verdade(dialogos.length === 0, "diálogo de confirmação aberto em botão desabilitado: " + dialogos.join(" | "));
  });

  await cenario("submit() programático é barrado pela CSP form-action 'none' (defesa extra)", async () => {
    await abrir("transacao.html");
    const antes = pedidos.length;
    await avaliar("document.getElementById('form-transacao').submit(), true");
    await espera(600);
    verdade(await avaliar("location.pathname") === "/transacao.html", "a página trocou após submit()");
    verdade(pedidos.length === antes, "o submit() chegou ao servidor");
    verdade(problemas.some((p) => /form-action/.test(p)), "a CSP não registrou o bloqueio");
  }, { permitirCsp: true });

  await cenario("celular 360 px: app.js mostra o botão Menu e abre/fecha o menu", async () => {
    await viewport(360);
    await abrir("painel.html");
    verdade(await avaliar("!document.querySelector('[data-alternar-menu]').hidden"), "botão Menu escondido");
    await clicar("[data-alternar-menu]");
    verdade(await avaliar("document.querySelector('[data-alternar-menu]').getAttribute('aria-expanded')") === "true", "menu não abriu");
    await captura("vitrine-painel-360");
    await viewport(1280);
  });

  await cenario("servidor estático: só GET/HEAD e nenhum 404 em toda a sessão", async () => {
    const ruins = pedidos.filter((p) => p.status !== 200 || !["GET", "HEAD"].includes(p.metodo));
    verdade(ruins.length === 0, JSON.stringify(ruins));
    verdade(pedidos.every((p) => !p.caminho.endsWith(".php")), "pedido a .php");
  });

  const falhas = resultados.filter((r) => !r).length;
  console.log(`\nE2E vitrine: ${resultados.length - falhas}/${resultados.length} cenários passaram; ${pedidos.length} requisições ao servidor estático.`);
  codigo = falhas === 0 ? 0 : 1;
} catch (e) {
  console.error("Falha geral do E2E:", e.message);
  codigo = 1;
} finally {
  try { ws.close(); } catch { /* fechado */ }
  if (pidChrome) {
    if (process.platform === "win32") spawnSync("taskkill", ["/PID", String(pidChrome), "/T", "/F"], { stdio: "ignore" });
    else try { process.kill(pidChrome); } catch { /* encerrado */ }
  }
  // QA R3: no Windows o PID do Start-Process nem sempre é o processo que
  // sobrevive; encerra qualquer chrome.exe que use ESTE perfil temporário.
  if (process.platform === "win32") {
    const nomePerfil = perfil.split(/[\\/]/).pop();
    spawnSync("powershell", ["-NoProfile", "-Command",
      `Get-CimInstance Win32_Process -Filter "name='chrome.exe'" | Where-Object { $_.CommandLine -like '*${nomePerfil}*' } | ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }`],
      { stdio: "ignore" });
  }
  servidor.close();
  await espera(500);
  try { rmSync(perfil, { recursive: true, force: true }); } catch { /* arquivos presos */ }
}
process.exit(codigo);
