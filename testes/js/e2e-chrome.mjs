// financeiro-demo | T5 - teste de ponta a ponta do app.js e do grafico.js no
// Chrome headless real (Node >= 20, sem dependências), contra a aplicação PHP
// + MariaDB descartáveis do testes/js/run_t5.sh (dados fictícios do seed).
//
// - Controla o Chrome pelo DevTools Protocol (porta de depuração só em
//   127.0.0.1) com o WebSocket experimental do Node 20, no molde de um teste
//   e2e anterior.
// - No Windows o Chrome é iniciado via PowerShell Start-Process (iniciado
//   direto pelo Node no ambiente de automação ele encerrava na hora).
// - Conta como falha: exceção JS, console.error/warn, entrada de log de nível
//   error/warning (inclui violação de CSP).
//
// Rodar (com o ambiente no ar): JS_BASE_URL=http://127.0.0.1:8197 \
//   node --experimental-websocket testes/js/e2e-chrome.mjs
// Opcional: CHROME=<caminho do chrome.exe>, EVIDENCIAS=<pasta para PNG>.

import { spawn, spawnSync } from "node:child_process";
import { existsSync, mkdtempSync, rmSync, readFileSync, writeFileSync, mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import { join } from "node:path";

const BASE = process.env.JS_BASE_URL || "http://127.0.0.1:8197";
if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(BASE)) {
  console.error("JS_BASE_URL precisa ser http://127.0.0.1:<porta> (ambiente local descartável).");
  process.exit(2);
}
const EVIDENCIAS = process.env.EVIDENCIAS || "";
const CANDIDATOS = [
  process.env.CHROME,
  "C:/Program Files/Google/Chrome/Application/chrome.exe",
  "C:/Program Files (x86)/Google/Chrome/Application/chrome.exe",
  "/usr/bin/google-chrome",
  "/usr/bin/chromium",
].filter(Boolean);
const CHROME = CANDIDATOS.find((c) => existsSync(c));
if (!CHROME) {
  console.error("Chrome não encontrado (defina CHROME).");
  process.exit(2);
}
if (typeof WebSocket !== "function") {
  console.error("Rode com: node --experimental-websocket testes/js/e2e-chrome.mjs");
  process.exit(2);
}

class Cdp {
  constructor(ws) {
    this.ws = ws;
    this.id = 0;
    this.pendentes = new Map();
    this.ouvintes = [];
    ws.addEventListener("message", (ev) => {
      const msg = JSON.parse(typeof ev.data === "string" ? ev.data : Buffer.from(ev.data).toString("utf8"));
      if (msg.id && this.pendentes.has(msg.id)) {
        const { ok, falha } = this.pendentes.get(msg.id);
        this.pendentes.delete(msg.id);
        msg.error ? falha(new Error(JSON.stringify(msg.error))) : ok(msg.result);
      } else if (msg.method) {
        for (const f of this.ouvintes) f(msg);
      }
    });
  }
  enviar(method, params = {}, sessionId) {
    const id = ++this.id;
    const msg = { id, method, params };
    if (sessionId) msg.sessionId = sessionId;
    this.ws.send(JSON.stringify(msg));
    return new Promise((ok, falha) => this.pendentes.set(id, { ok, falha }));
  }
  ouvir(f) {
    this.ouvintes.push(f);
  }
}

const espera = (ms) => new Promise((r) => setTimeout(r, ms));

// ------------------------------------------------------------ Chrome
const perfil = mkdtempSync(join(tmpdir(), "financeiro-e2e-"));
const ARGS = [
  "--headless=new",
  "--remote-debugging-port=0",
  "--remote-debugging-address=127.0.0.1",
  `--user-data-dir=${perfil}`,
  "--no-first-run",
  "--no-default-browser-check",
  "--disable-extensions",
  "--disable-sync",
  "--window-size=1280,900",
  "about:blank",
];
let pidChrome = null;
if (process.platform === "win32") {
  const lista = ARGS.map((a) => `'${a.replace(/'/g, "''")}'`).join(",");
  const r = spawnSync("powershell", ["-NoProfile", "-Command",
    `(Start-Process -FilePath '${CHROME}' -ArgumentList ${lista} -PassThru).Id`], { encoding: "utf8" });
  pidChrome = Number((r.stdout || "").trim()) || null;
} else {
  pidChrome = spawn(CHROME, ARGS, { stdio: "ignore", detached: false }).pid;
}
let wsUrl = null;
for (let i = 0; i < 100 && !wsUrl; i++) {
  await espera(100);
  try {
    const [portaCdp, caminho] = readFileSync(join(perfil, "DevToolsActivePort"), "utf8").split(/\r?\n/);
    if (portaCdp && caminho) wsUrl = `ws://127.0.0.1:${portaCdp}${caminho}`;
  } catch {
    // ainda não criado
  }
}
if (!wsUrl) {
  console.error("Chrome não abriu a porta de depuração.");
  process.exit(2);
}
const ws = new WebSocket(wsUrl);
await new Promise((ok, falha) => {
  ws.addEventListener("open", ok, { once: true });
  ws.addEventListener("error", falha, { once: true });
});
const cdp = new Cdp(ws);

// ------------------------------------------------------------ sessão
const resultados = [];
const problemasConsole = [];
const posts = [];
const dialogos = [];
let respostaDialogo = false;
let modoPainel = "normal"; // normal | json-invalido | zerado | bilhoes
let sessao;

const ZERADO = JSON.stringify({ meses: Array.from({ length: 12 }, (_, i) => ({
  mes: `2026-${String(i + 1).padStart(2, "0")}`, rotulo: `m${i + 1}`, entradas_centavos: 0, despesas_centavos: 0,
})) });

// D-T7-01: totais mensais na casa dos bilhões (lançamento máximo 9.999.999.999,99).
const BILHOES = JSON.stringify({ meses: Array.from({ length: 12 }, (_, i) => ({
  mes: `2026-${String(i + 1).padStart(2, "0")}`, rotulo: `m${i + 1}`,
  entradas_centavos: i === 5 ? 1499999999998 : 999999999999 * (i % 2), despesas_centavos: 12345,
})) });

async function preparar() {
  const { targetId } = await cdp.enviar("Target.createTarget", { url: "about:blank" });
  ({ sessionId: sessao } = await cdp.enviar("Target.attachToTarget", { targetId, flatten: true }));
  cdp.ouvir(async (m) => {
    if (m.sessionId !== sessao) return;
    if (m.method === "Runtime.exceptionThrown") problemasConsole.push("exceção: " + JSON.stringify(m.params.exceptionDetails));
    if (m.method === "Runtime.consoleAPICalled") problemasConsole.push("console." + m.params.type + ": " + JSON.stringify(m.params.args));
    if (m.method === "Log.entryAdded" && ["error", "warning"].includes(m.params.entry.level)) {
      problemasConsole.push(`log ${m.params.entry.source}/${m.params.entry.level}: ${m.params.entry.text} ${m.params.entry.url || ""}`);
    }
    if (m.method === "Network.requestWillBeSent" && m.params.request.method === "POST") {
      posts.push(m.params.request.url);
    }
    if (m.method === "Page.javascriptDialogOpening") {
      dialogos.push({ tipo: m.params.type, mensagem: m.params.message });
      await cdp.enviar("Page.handleJavaScriptDialog", { accept: respostaDialogo }, sessao);
    }
    if (m.method === "Fetch.requestPaused") {
      const { requestId } = m.params;
      if (modoPainel === "normal") {
        await cdp.enviar("Fetch.continueRequest", { requestId }, sessao);
        return;
      }
      const corpo = await cdp.enviar("Fetch.getResponseBody", { requestId }, sessao);
      let html = corpo.base64Encoded ? Buffer.from(corpo.body, "base64").toString("utf8") : corpo.body;
      const novo = modoPainel === "zerado" ? ZERADO : modoPainel === "bilhoes" ? BILHOES : '{"meses": [ quebrado';
      html = html.replace(/(<script type="application\/json" id="dados-fluxo">)[\s\S]*?(<\/script>)/, `$1${novo}$2`);
      await cdp.enviar("Fetch.fulfillRequest", {
        requestId,
        responseCode: m.params.responseStatusCode,
        responseHeaders: m.params.responseHeaders,
        body: Buffer.from(html, "utf8").toString("base64"),
      }, sessao);
    }
  });
  await cdp.enviar("Runtime.enable", {}, sessao);
  await cdp.enviar("Log.enable", {}, sessao);
  await cdp.enviar("Page.enable", {}, sessao);
  await cdp.enviar("Network.enable", {}, sessao);
  await cdp.enviar("Fetch.enable", { patterns: [{ urlPattern: "*painel.php*", requestStage: "Response" }] }, sessao);
}

async function avaliar(expr) {
  const r = await cdp.enviar("Runtime.evaluate", { expression: expr, awaitPromise: true, returnByValue: true }, sessao);
  if (r.exceptionDetails) throw new Error("avaliar: " + (r.exceptionDetails.exception?.description || r.exceptionDetails.text) + " :: " + expr.slice(0, 200));
  return r.result.value;
}

async function ate(expr, ms = 6000) {
  const fim = Date.now() + ms;
  for (;;) {
    try {
      if (await avaliar(`!!(${expr})`)) return true;
    } catch {
      // página trocando
    }
    if (Date.now() > fim) throw new Error("tempo esgotado esperando: " + expr);
    await espera(100);
  }
}

async function esperarCarga() {
  await espera(150);
  await ate("document.readyState === 'complete'");
  await espera(150);
}

async function abrir(caminho) {
  await cdp.enviar("Page.navigate", { url: BASE + "/" + caminho.replace(/^\//, "") }, sessao);
  await esperarCarga();
}

async function viewport(largura, altura = 900) {
  await cdp.enviar("Emulation.setDeviceMetricsOverride", {
    width: largura, height: altura, deviceScaleFactor: 1, mobile: largura < 768,
  }, sessao);
  await espera(250);
}

async function clicar(seletor) {
  await avaliar(`(() => { const e = document.querySelector(${JSON.stringify(seletor)}); if (!e) throw new Error('não achei ${seletor.replace(/'/g, "")}'); e.scrollIntoView({block:'center'}); return true; })()`);
  const caixa = await avaliar(`(() => { const r = document.querySelector(${JSON.stringify(seletor)}).getBoundingClientRect(); return {x: r.left + r.width/2, y: r.top + r.height/2}; })()`);
  for (const type of ["mousePressed", "mouseReleased"]) {
    await cdp.enviar("Input.dispatchMouseEvent", { type, x: caixa.x, y: caixa.y, button: "left", clickCount: 1 }, sessao);
  }
}

async function digitar(seletor, texto) {
  await avaliar(`(() => { const e = document.querySelector(${JSON.stringify(seletor)}); e.focus(); e.select(); return true; })()`);
  await cdp.enviar("Input.insertText", { text: texto }, sessao);
}

async function tecla(key, code, keyCode) {
  for (const type of ["keyDown", "keyUp"]) {
    await cdp.enviar("Input.dispatchKeyEvent", { type, key, code, windowsVirtualKeyCode: keyCode }, sessao);
  }
}

async function captura(nome) {
  if (!EVIDENCIAS) return;
  mkdirSync(EVIDENCIAS, { recursive: true });
  const m = await cdp.enviar("Page.getLayoutMetrics", {}, sessao);
  const w = Math.ceil(m.cssContentSize.width);
  const h = Math.min(Math.ceil(m.cssContentSize.height), 6000);
  const r = await cdp.enviar("Page.captureScreenshot", {
    format: "png", captureBeyondViewport: true, clip: { x: 0, y: 0, width: w, height: h, scale: 1 },
  }, sessao);
  writeFileSync(join(EVIDENCIAS, nome + ".png"), Buffer.from(r.data, "base64"));
}

const observacoes = [];

async function cenario(nome, fn) {
  const antes = problemasConsole.length;
  try {
    await fn();
    await espera(100);
    const novos = problemasConsole.slice(antes);
    if (novos.length) throw new Error("console: " + novos.join(" | "));
    resultados.push({ nome, ok: true });
    console.log("PASSOU  " + nome);
  } catch (e) {
    resultados.push({ nome, ok: false, erro: e.message });
    console.log("FALHOU  " + nome + "\n        " + e.message);
  }
}

function igual(obtido, esperado, msg) {
  if (JSON.stringify(obtido) !== JSON.stringify(esperado)) {
    throw new Error(`${msg}: esperado ${JSON.stringify(esperado)}, obtido ${JSON.stringify(obtido)}`);
  }
}
function verdade(v, msg) {
  if (!v) throw new Error(msg);
}

// Estado do gráfico, medido no navegador.
const MEDIR_GRAFICO = `(() => {
  const a = document.getElementById('grafico-fluxo');
  const svg = a.querySelector('svg.grafico-svg');
  const aviso = a.querySelector('.grafico-aviso');
  const r = { estado: a.dataset.estado, temSvg: !!svg, avisoVisivel: !!aviso && getComputedStyle(aviso).display !== 'none' };
  if (!svg) return r;
  const vb = svg.viewBox.baseVal;
  const textos = [...svg.querySelectorAll('text')];
  r.vbLargura = vb.width;
  r.svgLargura = Math.round(svg.getBoundingClientRect().width);
  r.areaLargura = a.clientWidth;
  r.barras = svg.querySelectorAll('rect.grafico-barra').length;
  r.entradas = svg.querySelectorAll('rect.grafico-barra--entrada').length;
  r.despesas = svg.querySelectorAll('rect.grafico-barra--despesa').length;
  r.titulosBarra = [...svg.querySelectorAll('rect.grafico-barra > title')].map(t => t.textContent);
  r.fonteMin = Math.min(...textos.map(t => parseFloat(getComputedStyle(t).fontSize) * (svg.getBoundingClientRect().width / vb.width)));
  r.textoFora = textos.filter(t => { const b = t.getBBox(); return b.x < 0 || b.x + b.width > vb.width + 0.5 || b.y < 0 || b.y + b.height > vb.height + 0.5; }).map(t => t.textContent);
  r.tituloSvg = svg.querySelector('title#grafico-fluxo-titulo')?.textContent;
  r.role = svg.getAttribute('role');
  r.rotulado = svg.getAttribute('aria-labelledby');
  r.alturaNeg = [...svg.querySelectorAll('rect')].some(x => x.height.baseVal.value < 0);
  r.preenchimento = getComputedStyle(svg.querySelector('rect.grafico-barra--entrada')).fill;
  return r;
})()`;

const PAGINAS = ["painel.php", "transacoes.php", "transacao.php", "categorias.php", "relatorios.php", "metas.php", "configuracoes.php", "ajuda.php"];

// ------------------------------------------------------------ execução
let codigo = 1;
try {
  await preparar();
  await viewport(1280);

  await cenario("login com o usuário demo (seed fictício)", async () => {
    await abrir("login.php");
    await digitar("#email", "demo@example.com");
    await digitar("#senha", "demo123456");
    await clicar("#form-login button[type=submit]");
    await esperarCarga();
    await ate("location.pathname.endsWith('/painel.php')");
  });

  const idTransacao = await avaliar(`(() => { const a = document.querySelector('#ultimas-transacoes a'); return a ? new URL(a.href).searchParams.get('id') : null; })()`);
  const telas = PAGINAS.concat(idTransacao ? [`transacao.php?id=${idTransacao}`] : []);

  for (const largura of [360, 768, 1280]) {
    await viewport(largura);

    await cenario(`${largura}px: todas as telas sem erro de console/CSP`, async () => {
      for (const p of telas) {
        await abrir(p);
        const scroll = await avaliar("document.documentElement.scrollWidth - window.innerWidth");
        if (scroll > 0) observacoes.push(`${largura}px ${p}: rolagem horizontal da página de ${scroll}px`);
        await captura(`t5-${p.replace(/\.php.*$/, "").replace(/[^a-z0-9-]/g, "")}${p.includes("?id=") ? "-editar" : ""}-${largura}`);
      }
    });

    await cenario(`${largura}px: menu do topo`, async () => {
      await abrir("painel.php");
      const s = await avaliar(`(() => {
        const b = document.querySelector('[data-alternar-menu]');
        const m = document.getElementById('menu-principal');
        return { hidden: b.hidden, botaoVisivel: getComputedStyle(b).display !== 'none', menu: document.querySelector('.topo').dataset.menu,
          exp: b.getAttribute('aria-expanded'), menuVisivel: getComputedStyle(m).display !== 'none' };
      })()`);
      igual(s.hidden, false, "botão sem hidden");
      igual(s.menu, "fechado", "data-menu inicial");
      igual(s.exp, "false", "aria-expanded inicial");
      if (largura < 1024) {
        igual(s.botaoVisivel, true, "botão visível no celular/tablet");
        igual(s.menuVisivel, false, "menu recolhido");
        await clicar("[data-alternar-menu]");
        const ab = await avaliar(`[document.querySelector('.topo').dataset.menu, document.querySelector('[data-alternar-menu]').getAttribute('aria-expanded'), getComputedStyle(document.getElementById('menu-principal')).display !== 'none', getComputedStyle(document.querySelector('.menu-usuario')).display !== 'none']`);
        igual(ab, ["aberto", "true", true, true], "menu aberto");
        await tecla("Escape", "Escape", 27);
        const fe = await avaliar(`[document.querySelector('.topo').dataset.menu, document.querySelector('[data-alternar-menu]').getAttribute('aria-expanded'), document.activeElement === document.querySelector('[data-alternar-menu]')]`);
        igual(fe, ["fechado", "false", true], "Esc fecha e devolve o foco");
        await clicar("[data-alternar-menu]");
        await clicar("[data-alternar-menu]");
        igual(await avaliar("document.querySelector('.topo').dataset.menu"), "fechado", "segundo clique fecha");
      } else {
        igual(s.botaoVisivel, false, "botão escondido no desktop (CSS)");
        igual(s.menuVisivel, true, "menu sempre visível no desktop");
      }
    });

    await cenario(`${largura}px: gráfico desenhado na largura real`, async () => {
      await abrir("painel.php");
      const g = await avaliar(MEDIR_GRAFICO);
      igual(g.estado, "pronto", "data-estado");
      igual(g.avisoVisivel, false, "aviso escondido");
      igual([g.barras, g.entradas, g.despesas], [24, 12, 12], "barras");
      verdade(Math.abs(g.vbLargura - g.svgLargura) <= 1, `viewBox ${g.vbLargura} = largura renderizada ${g.svgLargura}`);
      verdade(g.svgLargura >= Math.min(g.areaLargura, 544) && (g.svgLargura <= g.areaLargura || g.svgLargura <= 545), `SVG ${g.svgLargura} x área ${g.areaLargura}`);
      verdade(g.fonteMin >= 12, `fonte mínima ${g.fonteMin}px`);
      igual(g.textoFora, [], "texto fora do SVG");
      igual(g.alturaNeg, false, "altura negativa");
      verdade(g.titulosBarra.every((t) => /^[a-z]{3}\/\d{2}: (entradas|despesas) R\$ \d{1,3}(\.\d{3})*,\d{2}$/.test(t)), "title por barra: " + g.titulosBarra.slice(0, 2).join(" ; "));
      verdade(/^Entradas e despesas por mês, de \S+ de \d{4} a \S+ de \d{4}$/.test(g.tituloSvg), "título do SVG: " + g.tituloSvg);
      igual([g.role, g.rotulado], ["img", "grafico-fluxo-titulo grafico-fluxo-desc"], "acessibilidade do SVG");
      verdade(g.preenchimento && g.preenchimento !== "rgb(0, 0, 0)", "barra com a cor do CSS: " + g.preenchimento);
      // Valores do <title> batem com a tabela equivalente do servidor.
      const tabela = await avaliar(`[...document.querySelectorAll('#tabela-fluxo tbody tr')].map(tr => [tr.cells[0].textContent.trim(), tr.cells[1].textContent.trim(), tr.cells[2].textContent.trim()])`);
      const doSvg = [];
      for (let i = 0; i < 12; i++) {
        const [e, d] = [g.titulosBarra[2 * i], g.titulosBarra[2 * i + 1]];
        doSvg.push([e.split(":")[0], e.replace(/^.*entradas /, ""), d.replace(/^.*despesas /, "")]);
      }
      igual(doSvg, tabela, "valores do gráfico x tabela do servidor");
    });
  }

  await cenario("gráfico redesenha ao redimensionar (1280 -> 900 -> 1280)", async () => {
    await viewport(1280);
    await abrir("painel.php");
    const a = await avaliar(MEDIR_GRAFICO);
    await viewport(900);
    await espera(500);
    const b = await avaliar(MEDIR_GRAFICO);
    verdade(b.vbLargura !== a.vbLargura && Math.abs(b.vbLargura - b.svgLargura) <= 1, `viewBox ${a.vbLargura} -> ${b.vbLargura} (svg ${b.svgLargura})`);
    igual(b.barras, 24, "barras após redesenho");
    igual(await avaliar("document.querySelectorAll('#grafico-fluxo svg').length"), 1, "um único SVG");
    await viewport(1280);
    await espera(500);
    const c = await avaliar(MEDIR_GRAFICO);
    igual(c.vbLargura, a.vbLargura, "volta à largura original");
  });

  await cenario("gráfico: JSON inválido -> data-estado=erro, aviso e tabela visíveis", async () => {
    modoPainel = "json-invalido";
    await abrir("painel.php");
    modoPainel = "normal";
    const g = await avaliar(MEDIR_GRAFICO);
    igual([g.estado, g.temSvg, g.avisoVisivel], ["erro", false, true], "estado erro");
    verdade(await avaliar("!!document.querySelector('#tabela-fluxo table')"), "tabela equivalente presente");
  });

  await cenario("gráfico: 12 meses zerados -> data-estado=vazio, aviso visível", async () => {
    modoPainel = "zerado";
    await abrir("painel.php");
    modoPainel = "normal";
    const g = await avaliar(MEDIR_GRAFICO);
    igual([g.estado, g.temSvg, g.avisoVisivel], ["vazio", false, true], "estado vazio");
  });

  await cenario("gráfico: valores na casa dos bilhões em 360px sem rótulo cortado (D-T7-01)", async () => {
    await viewport(360);
    modoPainel = "bilhoes";
    await abrir("painel.php");
    modoPainel = "normal";
    const g = await avaliar(MEDIR_GRAFICO);
    igual([g.estado, g.barras], ["pronto", 24], "gráfico desenhado");
    igual(g.textoFora, [], "texto fora do SVG");
    verdade(g.fonteMin >= 12, `fonte mínima ${g.fonteMin}px`);
    const rot = await avaliar(`[...document.querySelectorAll("#grafico-fluxo svg > text")].map(t => [t.textContent, t.getBBox().x])`);
    verdade(rot.some(([t]) => / bi$/.test(t)), "rótulo em bi: " + rot.map((r) => r[0]).join(", "));
    verdade(rot.every(([, x]) => x >= 0), "rótulos começam dentro do SVG: " + JSON.stringify(rot));
    const eixo = await avaliar(`(() => { const l = document.querySelector("#grafico-fluxo .grafico-eixo"); const b = document.querySelector("#grafico-fluxo rect.grafico-barra"); const ts = [...document.querySelectorAll("#grafico-fluxo svg > text")]; return [Math.max(...ts.map(t => t.getBBox().x + t.getBBox().width)), +l.getAttribute("x1"), +b.getAttribute("x")]; })()`);
    verdade(eixo[0] <= eixo[1] && eixo[1] <= eixo[2], "rótulo antes do eixo e barras depois: " + JSON.stringify(eixo));
    await captura("t5-grafico-bilhoes-360");
    await viewport(1280);
  });

  await cenario("atalho de período mantém tipo, categoria e busca", async () => {
    await viewport(1280);
    await abrir("transacoes.php?tipo=despesa&q=a");
    const categoria = await avaliar(`(() => { const o = document.querySelector('#categoria optgroup[data-tipo="despesa"] option'); return o ? o.value : null; })()`);
    verdade(categoria, "categoria de despesa no filtro");
    await avaliar(`document.getElementById('categoria').value = ${JSON.stringify(categoria)}; true`);
    const link = await avaliar(`(() => { const a = document.querySelector('a[data-periodo="mes-anterior"]'); return { de: a.dataset.de, ate: a.dataset.ate, href: a.getAttribute('href') }; })()`);
    verdade(!/tipo=|q=|categoria=/.test(link.href) && link.href.includes("de=" + link.de), "href sem JS só com de/ate: " + link.href);
    await clicar('a[data-periodo="mes-anterior"]');
    await esperarCarga();
    const url = new URL(await avaliar("location.href"));
    igual([url.pathname.endsWith("/transacoes.php"), url.searchParams.get("de"), url.searchParams.get("ate"), url.searchParams.get("tipo"), url.searchParams.get("q"), url.searchParams.get("categoria")],
      [true, link.de, link.ate, "despesa", "a", categoria], "URL após o atalho");
    // Relatórios: atalho mantém a categoria.
    await abrir(`relatorios.php?categoria=${categoria}`);
    const l2 = await avaliar(`document.querySelector('a[data-periodo="12-meses"]').dataset.de`);
    await clicar('a[data-periodo="12-meses"]');
    await esperarCarga();
    const u2 = new URL(await avaliar("location.href"));
    igual([u2.pathname.endsWith("/relatorios.php"), u2.searchParams.get("de"), u2.searchParams.get("categoria")], [true, l2, categoria], "relatórios após o atalho");
  });

  await cenario("valor: normaliza pt-BR ao sair do campo; inválido fica como digitado", async () => {
    await abrir("transacao.php");
    const casos = [["1234,5", "1.234,50"], ["1234.56", "1.234,56"], ["R$ 10", "10,00"], ["1,234", "1,234"], ["-50", "-50"], ["abc", "abc"]];
    for (const [entrada, esperado] of casos) {
      await digitar("#valor", entrada);
      await avaliar("document.getElementById('descricao').focus(); true");
      igual(await avaliar("document.getElementById('valor').value"), esperado, `#valor "${entrada}"`);
    }
    await abrir("configuracoes.php");
    for (const [entrada, esperado] of [["-500", "-500,00"], ["−1234,5", "-1.234,50"], ["8500", "8.500,00"], ["-1,234", "-1,234"]]) {
      await digitar("#saldo_inicial", entrada);
      await avaliar("document.getElementById('nome_empresa').focus(); true");
      igual(await avaliar("document.getElementById('saldo_inicial').value"), esperado, `#saldo_inicial "${entrada}"`);
    }
    await abrir("metas.php");
    const id = await avaliar("document.querySelector('input[data-valor]').id");
    await digitar("#" + id, "1500");
    await avaliar("document.activeElement.blur(); true");
    igual(await avaliar(`document.getElementById(${JSON.stringify(id)}).value`), "1.500,00", "meta");
  });

  await cenario("categorias filtradas pelo tipo no formulário de transação", async () => {
    await abrir("transacao.php");
    await clicar("label[for=tipo-despesa]");
    let s = await avaliar(`[...document.querySelectorAll('#categoria_id optgroup')].map(g => [g.dataset.tipo, g.hidden, g.disabled])`);
    igual(s, [["entrada", true, true], ["despesa", false, false]], "despesa escolhida");
    const val = await avaliar(`(() => { const o = document.querySelector('#categoria_id optgroup[data-tipo="despesa"] option'); document.getElementById('categoria_id').value = o.value; return o.value; })()`);
    igual(await avaliar("document.getElementById('categoria_id').value"), val, "categoria escolhida");
    await clicar("label[for=tipo-entrada]");
    s = await avaliar(`[...document.querySelectorAll('#categoria_id optgroup')].map(g => [g.dataset.tipo, g.hidden, g.disabled])`);
    igual(s, [["entrada", false, false], ["despesa", true, true]], "entrada escolhida");
    igual(await avaliar("document.getElementById('categoria_id').value"), "", "categoria incompatível desmarcada");
    if (idTransacao) {
      await abrir(`transacao.php?id=${idTransacao}`);
      const e = await avaliar(`(() => { const t = document.querySelector('input[name=tipo]:checked').value; const sel = document.getElementById('categoria_id'); const g = sel.options[sel.selectedIndex].parentNode; return [t, g.dataset.tipo, g.disabled, [...sel.querySelectorAll('optgroup')].filter(x => !x.disabled).map(x => x.dataset.tipo)]; })()`);
      igual([e[1], e[2], e[3]], [e[0], false, [e[0]]], "edição: só o grupo do tipo atual, seleção mantida");
    }
  });

  await cenario("imprimir: botão aparece e chama window.print()", async () => {
    await abrir("relatorios.php");
    igual(await avaliar("document.querySelector('[data-imprimir]').hidden"), false, "botão visível");
    await avaliar("window.__impressoes = 0; window.print = () => { window.__impressoes++; }; true");
    await clicar("[data-imprimir]");
    igual(await avaliar("window.__impressoes"), 1, "window.print chamado");
  });

  await cenario("excluir transação: cancelar no confirm não envia; confirmar exclui", async () => {
    verdade(idTransacao, "id de transação do painel");
    await abrir(`transacao.php?id=${idTransacao}`);
    const texto = await avaliar("document.getElementById('form-excluir-transacao').dataset.confirmar");
    posts.length = 0;
    dialogos.length = 0;
    respostaDialogo = false;
    await clicar("#form-excluir-transacao button[type=submit]");
    await espera(400);
    igual(dialogos, [{ tipo: "confirm", mensagem: texto }], "confirm com o texto do atributo");
    igual(posts.length, 0, "nenhum POST ao cancelar");
    igual(await avaliar("[location.search.includes('id='), document.querySelector('#form-excluir-transacao button').disabled]"), [true, false], "continua na tela, botão livre");
    respostaDialogo = true;
    await clicar("#form-excluir-transacao button[type=submit]");
    await esperarCarga();
    respostaDialogo = false;
    igual(posts.filter((u) => u.endsWith("/transacao-excluir.php")).length, 1, "um POST de exclusão");
    await ate("location.pathname.endsWith('/transacoes.php')");
    // O 404 amigável do servidor gera um log de rede esperado: só ele é descartado.
    const marca = problemasConsole.length;
    await abrir(`transacao.php?id=${idTransacao}`);
    verdade(await avaliar("!document.getElementById('form-excluir-transacao')"), "transação não existe mais");
    const esperado = new RegExp(`status of 404 .*transacao\\.php\\?id=${idTransacao}$`);
    for (let i = problemasConsole.length - 1; i >= marca; i--) {
      if (/^log network\/error: /.test(problemasConsole[i]) && esperado.test(problemasConsole[i].trim())) problemasConsole.splice(i, 1);
    }
  });

  await cenario("excluir categoria sem uso: confirm e exclusão", async () => {
    await abrir("categorias.php");
    const nome = "Categoria E2E " + Date.now();
    const criada = await avaliar(`(() => {
      const f = [...document.querySelectorAll('form')].find(f => f.querySelector('input[name=acao][value=criar]'));
      if (!f) return false;
      f.querySelector('[name=nome]').value = ${JSON.stringify(nome)};
      const tipo = f.querySelector('[name=tipo]');
      if (tipo.tagName === 'SELECT') tipo.value = 'despesa'; else f.querySelector('[name=tipo][value=despesa]').checked = true;
      f.querySelector('button[type=submit]').click();
      return true;
    })()`);
    verdade(criada, "formulário de criar categoria");
    await esperarCarga();
    const sel = await avaliar(`(() => { const f = [...document.querySelectorAll('form[data-confirmar]')].find(f => f.dataset.confirmar.includes(${JSON.stringify(nome)})); if (!f) return null; f.id = 'e2e-excluir'; return '#e2e-excluir button[type=submit]'; })()`);
    verdade(sel, "categoria criada com botão excluir");
    dialogos.length = 0;
    respostaDialogo = true;
    await clicar(sel);
    await esperarCarga();
    respostaDialogo = false;
    verdade(dialogos.length === 1 && dialogos[0].mensagem.includes(nome), "confirm nomeia a categoria");
    verdade(await avaliar(`!document.body.textContent.includes(${JSON.stringify(nome + "”?")}) && ![...document.querySelectorAll('td')].some(td => td.textContent === ${JSON.stringify(nome)})`), "categoria excluída");
  });

  await cenario("duplo envio: dois cliques geram um único POST, botão desabilitado com aria-busy", async () => {
    await abrir("transacao.php");
    await clicar("label[for=tipo-despesa]");
    await avaliar(`(() => {
      const sel = document.getElementById('categoria_id');
      sel.value = sel.querySelector('optgroup[data-tipo="despesa"] option').value;
      document.getElementById('valor').value = '12,34';
      document.getElementById('descricao').value = 'E2E duplo envio';
      return true;
    })()`);
    posts.length = 0;
    const estado = await avaliar(`(async () => {
      const b = document.querySelector('#form-transacao button[type=submit]');
      b.click(); b.click();
      await new Promise(r => setTimeout(r, 0));
      return [b.disabled, b.getAttribute('aria-busy')];
    })()`);
    igual(estado, [true, "true"], "botão travado durante o envio");
    await esperarCarga();
    await ate("location.pathname.endsWith('/transacoes.php')");
    igual(posts.filter((u) => u.endsWith("/transacao.php")).length, 1, "POSTs para transacao.php");
    await abrir("transacoes.php?q=E2E+duplo");
    igual(await avaliar("document.querySelectorAll('#tabela-transacoes tbody tr').length"), 1, "uma transação gravada");
  });

  await cenario("sem JavaScript: menu visível, atalhos por href, aviso do gráfico, sem botão Imprimir", async () => {
    await cdp.enviar("Emulation.setScriptExecutionDisabled", { value: true }, sessao);
    try {
      await viewport(360);
      await abrir("painel.php");
      const r = await cdp.enviar("Runtime.evaluate", { expression: `(() => {
        const b = document.querySelector('[data-alternar-menu]');
        const a = document.getElementById('grafico-fluxo');
        return [b.hidden, getComputedStyle(document.getElementById('menu-principal')).display !== 'none', a.dataset.estado,
          getComputedStyle(a.querySelector('.grafico-aviso')).display !== 'none', !!a.querySelector('svg')];
      })()`, returnByValue: true }, sessao);
      igual(r.result.value, [true, true, "sem-js", true, false], "painel sem JS");
      await captura("t5-sem-js-painel-360");
      await abrir("relatorios.php");
      const r2 = await cdp.enviar("Runtime.evaluate", { expression: "document.querySelector('[data-imprimir]').hidden", returnByValue: true }, sessao);
      igual(r2.result.value, true, "Imprimir escondido sem JS");
      await abrir("transacoes.php?tipo=despesa");
      await clicar('a[data-periodo="mes-anterior"]');
      await espera(300);
      await esperarCarga();
      const u = await cdp.enviar("Runtime.evaluate", { expression: "location.search", returnByValue: true }, sessao);
      const p = new URLSearchParams(u.result.value);
      verdade(p.get("de") && p.get("ate") && !p.get("tipo"), "link sem JS navega só com de/ate: " + u.result.value);
    } finally {
      await cdp.enviar("Emulation.setScriptExecutionDisabled", { value: false }, sessao);
      await viewport(1280);
    }
  });

  const falhas = resultados.filter((r) => !r.ok).length;
  console.log(`\nE2E T5: ${resultados.length - falhas}/${resultados.length} cenários passaram.`);
  if (observacoes.length) console.log("Observações (não contam como falha):\n  " + observacoes.join("\n  "));
  codigo = falhas === 0 ? 0 : 1;
} catch (e) {
  console.error("Falha geral do E2E:", e.message);
  codigo = 1;
} finally {
  try { ws.close(); } catch { /* já fechado */ }
  if (pidChrome) {
    if (process.platform === "win32") spawnSync("taskkill", ["/PID", String(pidChrome), "/T", "/F"], { stdio: "ignore" });
    else try { process.kill(pidChrome); } catch { /* já encerrado */ }
  }
  await espera(500);
  try { rmSync(perfil, { recursive: true, force: true }); } catch { /* arquivos presos */ }
}
process.exit(codigo);
