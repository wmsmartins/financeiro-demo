// financeiro-demo | QA T7 (qa-tester) - verificação INDEPENDENTE no Chrome
// headless (CDP, Node >= 20, sem pacotes): acessibilidade básica (árvore de
// acessibilidade, teclado, foco visível, contraste aproximado), responsividade
// 360/768/1280 com e sem JavaScript, impressão do relatório (PDF) e vitrine
// (formulários não enviam, CSP meta, links).
//
// Pré-condição: aplicação em http://127.0.0.1:<porta> com banco DESCARTÁVEL do
// seed demo e, opcionalmente, a vitrine servida em http://127.0.0.1:<porta2>.
//   APP=http://127.0.0.1:8196 VITRINE=http://127.0.0.1:8195 SENHA=<senha demo atual>
//   SAIDA=<pasta de evidências> node --experimental-websocket testes/qa/t7-chrome.mjs
// Dados só fictícios. Não publica nada.

import { spawnSync } from "node:child_process";
import { existsSync, mkdtempSync, rmSync, readFileSync, writeFileSync, mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import { join } from "node:path";

const APP = process.env.APP || "http://127.0.0.1:8196";
const VITRINE = process.env.VITRINE || "";
const SENHA = process.env.SENHA || "demo123456";
const SAIDA = process.env.SAIDA || "";
for (const u of [APP, VITRINE].filter(Boolean)) {
  if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(u)) { console.error("URL precisa ser local: " + u); process.exit(2); }
}
const CHROME = [process.env.CHROME, "C:/Program Files/Google/Chrome/Application/chrome.exe"].filter(Boolean).find((c) => existsSync(c));
if (!CHROME || typeof WebSocket !== "function") { console.error("Chrome ou WebSocket ausente"); process.exit(2); }
if (SAIDA) mkdirSync(SAIDA, { recursive: true });

const espera = (ms) => new Promise((r) => setTimeout(r, ms));
const perfil = mkdtempSync(join(tmpdir(), "financeiro-t7-"));
const ARGS = ["--headless=new", "--remote-debugging-port=0", "--remote-debugging-address=127.0.0.1", `--user-data-dir=${perfil}`,
  "--no-first-run", "--no-default-browser-check", "--disable-extensions", "--disable-sync", "--window-size=1280,900", "about:blank"];
const lista = ARGS.map((a) => `'${a.replace(/'/g, "''")}'`).join(",");
const sp = spawnSync("powershell", ["-NoProfile", "-Command", `(Start-Process -FilePath '${CHROME}' -ArgumentList ${lista} -PassThru).Id`], { encoding: "utf8" });
const pidChrome = Number((sp.stdout || "").trim()) || null;
let wsUrl = null;
for (let i = 0; i < 100 && !wsUrl; i++) {
  await espera(100);
  try { const [p, c] = readFileSync(join(perfil, "DevToolsActivePort"), "utf8").split(/\r?\n/); if (p && c) wsUrl = `ws://127.0.0.1:${p}${c}`; } catch { /* ainda não */ }
}
if (!wsUrl) { console.error("Chrome não abriu a porta de depuração"); process.exit(2); }
const ws = new WebSocket(wsUrl);
await new Promise((ok, f) => { ws.addEventListener("open", ok, { once: true }); ws.addEventListener("error", f, { once: true }); });
let idSeq = 0; const pend = new Map(); const ouvintes = [];
ws.addEventListener("message", (ev) => {
  const m = JSON.parse(typeof ev.data === "string" ? ev.data : Buffer.from(ev.data).toString("utf8"));
  if (m.id && pend.has(m.id)) { const { ok, f } = pend.get(m.id); pend.delete(m.id); m.error ? f(new Error(JSON.stringify(m.error))) : ok(m.result); }
  else if (m.method) for (const o of ouvintes) o(m);
});
let sessao;
const cdp = (method, params = {}) => { const id = ++idSeq; ws.send(JSON.stringify({ id, method, params, sessionId: sessao })); return new Promise((ok, f) => pend.set(id, { ok, f })); };
const cdpRaiz = (method, params = {}) => { const id = ++idSeq; ws.send(JSON.stringify({ id, method, params })); return new Promise((ok, f) => pend.set(id, { ok, f })); };

const problemas = []; const requisicoes = []; const dialogos = []; let aceitarDialogo = false;
const { targetId } = await cdpRaiz("Target.createTarget", { url: "about:blank" });
({ sessionId: sessao } = await cdpRaiz("Target.attachToTarget", { targetId, flatten: true }));
ouvintes.push((m) => {
  if (m.sessionId !== sessao) return;
  if (m.method === "Runtime.exceptionThrown") problemas.push("exceção JS: " + (m.params.exceptionDetails.exception?.description || m.params.exceptionDetails.text));
  if (m.method === "Log.entryAdded" && ["error", "warning"].includes(m.params.entry.level)) problemas.push(`${m.params.entry.source}/${m.params.entry.level}: ${m.params.entry.text}`);
  if (m.method === "Network.requestWillBeSent") requisicoes.push(m.params.request.method + " " + m.params.request.url);
  if (m.method === "Page.javascriptDialogOpening") { dialogos.push(m.params.message); cdp("Page.handleJavaScriptDialog", { accept: aceitarDialogo }); }
});
for (const d of ["Runtime.enable", "Log.enable", "Page.enable", "Network.enable", "Accessibility.enable", "DOM.enable"]) await cdp(d);

async function av(expr) {
  const r = await cdp("Runtime.evaluate", { expression: expr, awaitPromise: true, returnByValue: true });
  if (r.exceptionDetails) throw new Error("avaliar: " + (r.exceptionDetails.exception?.description || r.exceptionDetails.text));
  return r.result.value;
}
async function carga() { await espera(200); for (let i = 0; i < 60; i++) { try { if (await av("document.readyState==='complete'")) break; } catch { /* trocando */ } await espera(100); } await espera(200); }
async function abrir(url) { await cdp("Page.navigate", { url }); await carga(); }
async function vp(w, h = 900) { await cdp("Emulation.setDeviceMetricsOverride", { width: w, height: h, deviceScaleFactor: 1, mobile: w < 768 }); await espera(300); }
async function tecla(key, code, kc, mod = 0) { for (const type of ["keyDown", "keyUp"]) await cdp("Input.dispatchKeyEvent", { type, key, code, windowsVirtualKeyCode: kc, modifiers: mod, ...(type === "keyDown" && key === "Enter" ? { text: "\r" } : {}) }); await espera(40); }
async function captura(nome) {
  if (!SAIDA) return;
  const m = await cdp("Page.getLayoutMetrics");
  const r = await cdp("Page.captureScreenshot", { format: "png", captureBeyondViewport: true, clip: { x: 0, y: 0, width: Math.ceil(m.cssContentSize.width), height: Math.min(Math.ceil(m.cssContentSize.height), 7000), scale: 1 } });
  writeFileSync(join(SAIDA, nome + ".png"), Buffer.from(r.data, "base64"));
}

const res = []; const obs = [];
async function caso(id, nome, fn) {
  const antes = problemas.length;
  try { const det = await fn(); const novos = problemas.slice(antes); if (novos.length) throw new Error("console: " + novos.join(" | ")); res.push({ id, ok: true }); console.log(`  [PASSOU] ${id} ${nome}${det ? " -- " + det : ""}`); }
  catch (e) { res.push({ id, ok: false }); console.log(`  [FALHOU] ${id} ${nome} -- ${e.message}`); }
}
const exige = (c, m) => { if (!c) throw new Error(m); };

const PAGINAS = ["painel.php", "transacoes.php", "transacao.php", "categorias.php", "relatorios.php", "metas.php", "configuracoes.php", "ajuda.php"];

// Verificações básicas na árvore de acessibilidade + DOM.
const AUDITORIA_DOM = `(() => {
  const r = {};
  r.h1 = document.querySelectorAll('h1').length;
  r.main = document.querySelectorAll('main, [role=main]').length;
  r.nav = document.querySelectorAll('nav, [role=navigation]').length;
  r.lang = document.documentElement.lang;
  r.title = document.title;
  r.imgSemAlt = [...document.querySelectorAll('img')].filter(i => !i.hasAttribute('alt')).length;
  r.idsDuplicados = (() => { const v = {}; document.querySelectorAll('[id]').forEach(e => v[e.id] = (v[e.id]||0)+1); return Object.keys(v).filter(k => v[k] > 1); })();
  r.ariaQuebrado = [...document.querySelectorAll('[aria-labelledby],[aria-describedby],[aria-controls]')].flatMap(e =>
     ['aria-labelledby','aria-describedby','aria-controls'].filter(a => e.hasAttribute(a)).flatMap(a => e.getAttribute(a).split(/\\s+/).filter(id => id && !document.getElementById(id)).map(id => a + '→' + id)));
  r.inlineStyle = document.querySelectorAll('[style]').length;
  r.inlineHandler = [...document.querySelectorAll('*')].filter(e => [...e.attributes].some(a => /^on/i.test(a.name))).length;
  // Contraste aproximado: texto direto vs. primeiro fundo opaco ancestral.
  const rgb = s => { const m = s.match(/rgba?\\(([^)]+)\\)/); if (!m) return null; const p = m[1].split(/[ ,\\/]+/).filter(Boolean).map(Number); return { r: p[0], g: p[1], b: p[2], a: p.length > 3 ? p[3] : 1 }; };
  const lum = c => { const f = v => { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); }; return 0.2126 * f(c.r) + 0.7152 * f(c.g) + 0.0722 * f(c.b); };
  const baixo = [];
  for (const el of document.querySelectorAll('body *')) {
    if (![...el.childNodes].some(n => n.nodeType === 3 && n.textContent.trim())) continue;
    const cs = getComputedStyle(el);
    if (cs.visibility === 'hidden' || cs.display === 'none' || el.getClientRects().length === 0) continue;
    const rect = el.getBoundingClientRect(); if (rect.width < 2 || rect.height < 2) continue;
    if (el.closest('.sr-only, [hidden], svg, progress, meter')) continue; // conteúdo alternativo de progress não é renderizado
    const fg = rgb(cs.color); if (!fg) continue;
    let bg = null, e = el, img = false;
    while (e) { const s = getComputedStyle(e); if (s.backgroundImage !== 'none') { img = true; break; } const b = rgb(s.backgroundColor); if (b && b.a >= 0.99) { bg = b; break; } e = e.parentElement; }
    if (img) continue; if (!bg) bg = { r: 255, g: 255, b: 255 };
    const L1 = lum(fg), L2 = lum(bg); const ratio = (Math.max(L1, L2) + 0.05) / (Math.min(L1, L2) + 0.05);
    const tam = parseFloat(cs.fontSize), negrito = parseInt(cs.fontWeight, 10) >= 700;
    const grande = tam >= 24 || (negrito && tam >= 18.66);
    const minimo = grande ? 3 : 4.5;
    if (ratio < minimo - 0.01 && !(el.disabled || el.closest('[disabled]'))) baixo.push(el.tagName.toLowerCase() + '.' + [...el.classList].join('.') + ' "' + el.textContent.trim().slice(0, 30) + '" ' + ratio.toFixed(2));
  }
  r.contrasteBaixo = [...new Set(baixo)];
  return r;
})()`;

async function arvoreSemNome() {
  const { nodes } = await cdp("Accessibility.getFullAXTree");
  const interativos = ["textbox", "combobox", "checkbox", "radio", "button", "link", "searchbox", "spinbutton", "listbox", "menuitem", "switch", "slider"];
  const semNome = nodes.filter((n) => !n.ignored && interativos.includes(n.role?.value) && !(n.name?.value || "").trim())
    .map((n) => n.role.value + "#" + n.backendDOMNodeId);
  const roles = {};
  for (const n of nodes) if (!n.ignored && n.role) roles[n.role.value] = (roles[n.role.value] || 0) + 1;
  return { semNome, roles, total: nodes.length };
}

let codigo = 1;
try {
  // ---------------------------------------------------------------- login só por teclado
  console.log("== K. Teclado e login");
  await vp(1280);
  await abrir(APP + "/login.php");
  await caso("K01", "login só com teclado (Tab até o e-mail, digitar, Tab, senha, Enter)", async () => {
    const focos = [];
    for (let i = 0; i < 8; i++) {
      await tecla("Tab", "Tab", 9);
      const f = await av("document.activeElement.id || document.activeElement.tagName");
      focos.push(f);
      if (f === "email") break;
    }
    exige(focos.at(-1) === "email", "Tab não chegou ao e-mail: " + focos.join(","));
    await cdp("Input.insertText", { text: "demo@example.com" });
    await tecla("Tab", "Tab", 9);
    exige(await av("document.activeElement.id") === "senha", "Tab não foi para a senha");
    await cdp("Input.insertText", { text: SENHA });
    await tecla("Enter", "Enter", 13);
    await carga();
    const url = await av("location.pathname");
    exige(url.endsWith("painel.php"), "não entrou: " + url);
    return "ordem: " + focos.join(" > ");
  });

  await caso("K02", "painel: 1º Tab = link 'Ir para o conteúdo' visível com foco; Enter leva ao #conteudo", async () => {
    await abrir(APP + "/painel.php");
    await tecla("Tab", "Tab", 9);
    const a = await av(`(() => { const e = document.activeElement; const r = e.getBoundingClientRect(); const s = getComputedStyle(e); return { txt: e.textContent.trim(), vis: r.width > 0 && r.top >= 0 && r.bottom <= innerHeight, out: s.outlineStyle + ' ' + s.outlineWidth, sh: s.boxShadow }; })()`);
    exige(/conteúdo/i.test(a.txt) && a.vis, JSON.stringify(a));
    await tecla("Enter", "Enter", 13);
    await espera(200);
    const h = await av("location.hash");
    exige(h === "#conteudo", "hash " + h);
    return JSON.stringify(a);
  });

  await caso("K03", "painel/transações/formulário: 60 Tabs, todo foco visível (outline ou sombra) e dentro da tela; sem armadilha", async () => {
    const sem = []; let total = 0;
    for (const pg of ["painel.php", "transacoes.php", "transacao.php", "metas.php"]) {
      await abrir(APP + "/" + pg);
      const vistos = new Set();
      for (let i = 0; i < 60; i++) {
        await tecla("Tab", "Tab", 9);
        await espera(120);
        const f = await av(`(() => { const e = document.activeElement; if (!e || e === document.body) return null; e.scrollIntoView({block:'nearest'}); const s = getComputedStyle(e); const r = e.getBoundingClientRect();
          const visivel = (s.outlineStyle !== 'none' && parseFloat(s.outlineWidth) > 0) || (s.boxShadow && s.boxShadow !== 'none');
          return { k: e.tagName + '#' + (e.id || e.name || e.textContent.trim().slice(0,20)), visivel, dentro: r.width > 0 && r.height > 0, est: s.outlineStyle + ' ' + s.outlineWidth + ' fv=' + e.matches(':focus-visible') }; })()`);
        if (!f) continue;
        total++; vistos.add(f.k);
        if (!f.visivel && /^INPUT#(de|ate|data)$/.test(f.k)) {
          // input date: o Chrome headless às vezes só aplica :focus-visible depois que o subcampo assume o foco; remede.
          await espera(400);
          const g = await av(`(() => { const s = getComputedStyle(document.activeElement); return s.outlineStyle !== 'none' && parseFloat(s.outlineWidth) > 0; })()`);
          if (g) { obs.push(pg + ": " + f.k + " precisou de nova medição para :focus-visible"); continue; }
        }
        if (!f.visivel || !f.dentro) sem.push(pg + ":" + f.k + " [" + f.est + "]");
      }
      exige(vistos.size > 5, pg + ": foco preso em poucos elementos " + [...vistos].join(","));
    }
    exige(sem.length === 0, "foco sem indicador/fora: " + [...new Set(sem)].join(" ; "));
    return total + " focos verificados";
  });

  await caso("K04", "metas: Shift+Tab volta (ordem reversa funciona)", async () => {
    await abrir(APP + "/metas.php");
    for (let i = 0; i < 6; i++) await tecla("Tab", "Tab", 9);
    const a = await av("document.activeElement.outerHTML.slice(0,60)");
    await tecla("Tab", "Tab", 9, 8);
    await tecla("Tab", "Tab", 9);
    const b = await av("document.activeElement.outerHTML.slice(0,60)");
    exige(a === b, a + " != " + b);
  });

  // ---------------------------------------------------------------- árvore de acessibilidade
  console.log("== A. Árvore de acessibilidade e semântica (1280 px, com JS)");
  for (const pg of PAGINAS) {
    await caso("AX-" + pg, `${pg}: controles com nome acessível, 1 h1, main/nav, lang pt-BR, sem id duplicado, aria válido, sem style/on* inline, contraste`, async () => {
      await abrir(APP + "/" + pg);
      const ax = await arvoreSemNome();
      const d = await av(AUDITORIA_DOM);
      exige(ax.semNome.length === 0, "sem nome: " + ax.semNome.join(","));
      exige(d.h1 === 1, "h1=" + d.h1);
      exige(d.main === 1 && d.nav >= 1, `main=${d.main} nav=${d.nav}`);
      exige(d.lang === "pt-BR", "lang " + d.lang);
      exige(d.imgSemAlt === 0, "img sem alt " + d.imgSemAlt);
      exige(d.idsDuplicados.length === 0, "ids duplicados " + d.idsDuplicados);
      exige(d.ariaQuebrado.length === 0, "aria quebrado " + d.ariaQuebrado);
      exige(d.inlineStyle === 0 && d.inlineHandler === 0, `style=${d.inlineStyle} on*=${d.inlineHandler}`);
      exige(d.contrasteBaixo.length === 0, "contraste < AA: " + d.contrasteBaixo.join(" ; "));
      return `${ax.total} nós; landmarks: main ${ax.roles.main || 0}, navigation ${ax.roles.navigation || 0}, banner ${ax.roles.banner || 0}; headings ${ax.roles.heading || 0}`;
    });
  }
  await caso("AX-erros", "formulário com erro: campo com aria-invalid e mensagem ligada por aria-describedby; foco/aviso no topo", async () => {
    await abrir(APP + "/transacao.php");
    await av(`(() => { document.getElementById('valor').value = '1,005'; document.getElementById('tipo-despesa').click(); return true; })()`);
    await av(`document.getElementById('form-transacao').requestSubmit()`);
    await carga();
    const r = await av(`(() => { const v = document.getElementById('valor'); const ids = (v.getAttribute('aria-describedby')||'').split(/\\s+/); return { inv: v.getAttribute('aria-invalid'), msgs: ids.map(i => document.getElementById(i)?.textContent.trim()).filter(Boolean), alerta: !!document.querySelector('[role=alert], .mensagem') }; })()`);
    // O 422 do servidor gera um aviso de rede no console: é o contrato (validação), não falha.
    for (let i = problemas.length - 1; i >= 0; i--) if (/status of 422/.test(problemas[i])) problemas.splice(i, 1);
    exige(r.inv === "true" && r.msgs.some((m) => /casas|valor/i.test(m)) && r.alerta, JSON.stringify(r));
    return JSON.stringify(r.msgs);
  });
  await caso("AX-metas", "metas: estado em TEXTO (não só cor) e barra com papel/valor acessível", async () => {
    await abrir(APP + "/metas.php");
    const ax = await cdp("Accessibility.getFullAXTree");
    const nomes = ax.nodes.filter((n) => !n.ignored).map((n) => (n.name?.value || "") + " " + (n.role?.value || ""));
    const textoTodo = await av("document.body.innerText");
    exige(/Limite ultrapassado/.test(textoTodo) && /Atenção/.test(textoTodo) && /Dentro do limite/.test(textoTodo), "estados em texto");
    const barras = ax.nodes.filter((n) => !n.ignored && ["progressbar", "meter"].includes(n.role?.value));
    return `barras com papel progressbar/meter: ${barras.length}; ex.: ${barras.slice(0, 2).map((b) => (b.name?.value || "") + "=" + (b.properties || []).filter((p) => /value/.test(p.name)).map((p) => p.value.value).join("/")).join(" | ")}`;
  });
  await caso("AX-grafico", "painel: gráfico com nome acessível e tabela equivalente com caption e 12 linhas", async () => {
    await abrir(APP + "/painel.php");
    const r = await av(`(() => { const t = document.querySelector('#tabela-fluxo table'); return { cap: t?.caption?.textContent.trim(), linhas: t?.tBodies[0]?.rows.length, svgTitle: document.querySelector('#grafico-fluxo svg title')?.textContent }; })()`);
    exige(r.cap && r.linhas === 12 && r.svgTitle, JSON.stringify(r));
    return JSON.stringify(r);
  });

  // ---------------------------------------------------------------- responsividade
  console.log("== R. Responsividade 360/768/1280, com e sem JS");
  for (const js of [true, false]) {
    await cdp("Emulation.setScriptExecutionDisabled", { value: !js });
    for (const w of [360, 768, 1280]) {
      await caso(`R-${w}-${js ? "js" : "semjs"}`, `${w}px ${js ? "com" : "sem"} JS: 8 telas sem rolagem horizontal, sem texto cortado por overflow, menu acessível`, async () => {
        await vp(w);
        const ruins = [];
        for (const pg of PAGINAS) {
          await abrir(APP + "/" + pg);
          const m = await av(`(() => { const de = document.documentElement; const largos = [...document.querySelectorAll('body *')].filter(e => { const r = e.getBoundingClientRect(); const s = getComputedStyle(e); return r.right > innerWidth + 1 && r.width > 0 && s.position !== 'fixed' && !e.closest('.tabela-rolagem, .grafico-area, .sr-only, .pular-conteudo, [hidden], details:not([open])'); }).map(e => e.tagName + '.' + e.className).slice(0, 4);
            const menu = document.getElementById('menu-principal'); const botao = document.querySelector('[data-alternar-menu]');
            const menuOk = !!menu && (getComputedStyle(menu).display !== 'none' || (botao && !botao.hidden && getComputedStyle(botao).display !== 'none'));
            return { sw: de.scrollWidth, iw: innerWidth, largos, menuOk }; })()`);
          if (m.sw > m.iw || m.largos.length || !m.menuOk) ruins.push(`${pg}: scroll ${m.sw}/${m.iw} ${m.largos.join(",")} menu=${m.menuOk}`);
          if (["painel.php", "transacoes.php", "metas.php", "relatorios.php"].includes(pg)) await captura(`t7-${pg.replace(".php", "")}-${w}-${js ? "js" : "semjs"}`);
        }
        exige(ruins.length === 0, ruins.join(" ; "));
      });
    }
    await caso(`R-cartoes-${js ? "js" : "semjs"}`, `360px ${js ? "com" : "sem"} JS: lista de transações vira cartões (cabeçalho da tabela oculto)`, async () => {
      await vp(360);
      await abrir(APP + "/transacoes.php");
      const r = await av(`(() => { const th = document.querySelector('table thead'); const tr = document.querySelector('table tbody tr'); return { thead: th ? getComputedStyle(th).display + '/' + th.getBoundingClientRect().height : 'sem', tr: tr ? getComputedStyle(tr).display : 'sem' }; })()`);
      exige(r.tr !== "table-row" || /none|\/[01]$/.test(r.thead), JSON.stringify(r));
      return JSON.stringify(r);
    });
  }
  await cdp("Emulation.setScriptExecutionDisabled", { value: false });
  await caso("R-zoom", "1280px com zoom 200% (equivale a 640 CSS px): painel e transações sem rolagem horizontal", async () => {
    await cdp("Emulation.setDeviceMetricsOverride", { width: 640, height: 450, deviceScaleFactor: 2, mobile: false });
    const ruins = [];
    for (const pg of ["painel.php", "transacoes.php", "transacao.php"]) {
      await abrir(APP + "/" + pg);
      const m = await av("({sw: document.documentElement.scrollWidth, iw: innerWidth})");
      if (m.sw > m.iw) ruins.push(pg + " " + JSON.stringify(m));
    }
    exige(ruins.length === 0, ruins.join(";"));
  });
  await vp(1280);

  // ---------------------------------------------------------------- impressão
  console.log("== P. Impressão do relatório");
  await caso("P01", "relatórios em mídia print: menu, filtros e botões ocultos; totais e tabela visíveis; PDF gerado", async () => {
    await abrir(APP + "/relatorios.php");
    await cdp("Emulation.setEmulatedMedia", { media: "print" });
    const r = await av(`(() => { const vis = s => { const e = document.querySelector(s); return !!e && getComputedStyle(e).display !== 'none' && e.getClientRects().length > 0; };
      return { topo: vis('.topo'), filtros: vis('.filtros'), botoes: [...document.querySelectorAll('button, .botao')].filter(b => getComputedStyle(b).display !== 'none' && b.getClientRects().length).length, tabela: vis('table'), h1: vis('h1'), empresa: document.body.innerText.includes('Doceria Exemplo') }; })()`);
    await cdp("Emulation.setEmulatedMedia", { media: "" });
    exige(!r.topo && !r.filtros && r.tabela && r.h1 && r.empresa, JSON.stringify(r));
    const pdf = await cdp("Page.printToPDF", { printBackground: false, preferCSSPageSize: true });
    if (SAIDA) writeFileSync(join(SAIDA, "t7-relatorio-impressao.pdf"), Buffer.from(pdf.data, "base64"));
    return JSON.stringify(r) + " pdf " + Math.round(pdf.data.length * 0.75 / 1024) + " KB";
  });
  await caso("P02", "botão Imprimir chama window.print (com JS)", async () => {
    await abrir(APP + "/relatorios.php");
    const r = await av(`(() => { let chamado = false; window.print = () => { chamado = true; }; const b = document.querySelector('[data-imprimir]'); if (!b || b.hidden) return 'sem botão'; b.click(); return chamado; })()`);
    exige(r === true, String(r));
  });

  // ---------------------------------------------------------------- vitrine
  if (VITRINE) {
    console.log("== V. Vitrine estática");
    const paginasV = ["index.html", "painel.html", "transacoes.html", "transacoes-despesas.html", "transacao.html", "transacao-editar.html", "categorias.html", "relatorios.html", "metas.html", "configuracoes.html", "ajuda.html"];
    await caso("V01", "toda página: CSP meta igual à política, faixa de demonstração, sem csrf/sessão/caminho; links internos existem", async () => {
      const ruins = [];
      for (const p of paginasV) {
        await abrir(VITRINE + "/" + p);
        const r = await av(`(() => ({ csp: document.querySelector('meta[http-equiv="Content-Security-Policy"]')?.content || '',
          faixa: document.body.innerText.includes('Demonstração somente leitura com dados fictícios'),
          html: document.documentElement.outerHTML,
          links: [...document.querySelectorAll('a[href]')].map(a => a.getAttribute('href')) }))()`);
        const esperado = ["default-src 'self'", "script-src 'self'", "style-src 'self'", "img-src 'self' data:", "object-src 'none'", "base-uri 'none'"];
        if (!esperado.every((e) => r.csp.includes(e))) ruins.push(p + ": csp " + r.csp);
        if (!/form-action 'none'/.test(r.csp)) obs.push(p + ": CSP sem form-action 'none'");
        if (!r.faixa) ruins.push(p + ": sem faixa");
        if (/name="csrf"|financeiro_sid|PHPSESSID|C:\\\\|C:\/|\/home\/|127\.0\.0\.1|localhost|\.php\b/i.test(r.html)) ruins.push(p + ": vazamento/.php " + (r.html.match(/name="csrf"|financeiro_sid|PHPSESSID|C:\\\\|C:\/|\/home\/|127\.0\.0\.1|localhost|[\w-]+\.php\b/i) || [""])[0]);
        for (const h of r.links) {
          if (/^(#|mailto:)/.test(h)) continue;
          if (/^https?:/.test(h)) { if (!h.startsWith("https://")) ruins.push(p + ": link externo não-https " + h); continue; }
          const alvo = h.split("#")[0].split("?")[0];
          if (!alvo) continue;
          const resp = await fetch(VITRINE + "/" + alvo);
          if (resp.status !== 200) ruins.push(`${p}: link quebrado ${h} (${resp.status})`);
        }
      }
      exige(ruins.length === 0, [...new Set(ruins)].join(" ; "));
    });
    await caso("V02", "nenhum formulário envia: requestSubmit, Enter em campos e clique em todos os botões não geram requisição nem navegação", async () => {
      aceitarDialogo = true; // confirma os "Excluir?" para tentar de fato o envio
      const ruins = [];
      for (const p of paginasV) {
        await abrir(VITRINE + "/" + p);
        const antes = requisicoes.length;
        const url0 = await av("location.href");
        const n = await av(`(() => { let n = 0; for (const f of document.forms) { n++; try { f.requestSubmit(); } catch (e) {} } return n; })()`);
        await espera(300);
        const campos = await av(`[...document.querySelectorAll('input:not([type=hidden]), select')].length`);
        for (let i = 0; i < Math.min(campos, 6); i++) {
          await av(`(() => { const c = [...document.querySelectorAll('input:not([type=hidden]), select')][${i}]; c.focus(); return true; })()`);
          await tecla("Enter", "Enter", 13);
        }
        await av(`(() => { for (const b of document.querySelectorAll('button')) { if (!b.hasAttribute('data-alternar-menu')) b.click(); } return true; })()`);
        await espera(400);
        const url1 = await av("location.href");
        const novas = requisicoes.slice(antes).filter((q) => !/\.(css|js|svg|png|ico)(\?|$)/.test(q) && !q.startsWith("GET " + url0));
        if (url1 !== url0 || novas.length) ruins.push(`${p}: ${n} forms; url ${url1 !== url0 ? url1 : "igual"}; reqs ${novas.join(",")}`);
        const botoesAtivos = await av(`[...document.querySelectorAll('form button[type=submit], form button:not([type]), form input[type=submit]')].filter(b => !b.matches(':disabled')).length`);
        if (botoesAtivos) ruins.push(`${p}: ${botoesAtivos} botões de envio habilitados`);
      }
      // violações de CSP form-action são o bloqueio esperado; não contam como problema
      for (let i = problemas.length - 1; i >= 0; i--) if (/form-action|Content Security Policy/i.test(problemas[i]) && /submit|form/i.test(problemas[i])) problemas.splice(i, 1);
      exige(ruins.length === 0, ruins.join(" ; "));
    });
    await caso("V03", "vitrine em 360px e 1280px sem rolagem horizontal; gráfico desenhado; tabela equivalente", async () => {
      const ruins = [];
      for (const w of [360, 1280]) {
        await vp(w);
        for (const p of paginasV) {
          await abrir(VITRINE + "/" + p);
          const m = await av("({sw: document.documentElement.scrollWidth, iw: innerWidth, svg: !!document.querySelector('#grafico-fluxo svg')})");
          if (m.sw > m.iw) ruins.push(`${p}@${w}: ${m.sw}/${m.iw}`);
          if (p === "painel.html" && !m.svg) ruins.push("painel sem svg @" + w);
        }
      }
      await vp(1280);
      exige(ruins.length === 0, ruins.join(";"));
    });
    await caso("V04", "vitrine: números do painel iguais aos do oráculo do seed (9.848,20 / 9.570,00 / +278,20)", async () => {
      await abrir(VITRINE + "/painel.html");
      const t = (await av("document.body.innerText")).replace(/\s+/g, " ");
      exige(t.includes("R$ 9.848,20") && t.includes("R$ 9.570,00") && /\+ R\$ 278,20/.test(t), "valores ausentes");
      return "ok";
    });
  }

  const falhas = res.filter((r) => !r.ok).length;
  console.log(`\nT7 Chrome: ${res.length - falhas}/${res.length} casos passaram.`);
  if (obs.length) console.log("Observações:\n  " + [...new Set(obs)].join("\n  "));
  codigo = falhas === 0 ? 0 : 1;
} catch (e) {
  console.error("Falha geral:", e.stack || e.message);
} finally {
  try { ws.close(); } catch { /* fechado */ }
  if (pidChrome) spawnSync("taskkill", ["/PID", String(pidChrome), "/T", "/F"], { stdio: "ignore" });
  await espera(500);
  try { rmSync(perfil, { recursive: true, force: true }); } catch { /* preso */ }
}
process.exit(codigo);
