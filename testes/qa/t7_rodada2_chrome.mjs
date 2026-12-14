// financeiro-demo | QA T7 rodada 2 (qa-tester) - reteste de D-T7-01 no Chrome headless.
// Pré-condição: t7_rodada2.php já gravou 9.999.999.999,99 no banco DESCARTÁVEL.
// Confere, em 360/768/1280 px, que nenhum texto do SVG sai do viewBox (nem à
// esquerda), que o eixo usa "bi" e que não há erro de console.
//   APP=http://127.0.0.1:8196 SENHA=demo123456 SAIDA=<pasta> node --experimental-websocket testes/qa/t7_rodada2_chrome.mjs
import { spawnSync } from "node:child_process";
import { existsSync, mkdtempSync, readFileSync, rmSync, writeFileSync, mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import { join } from "node:path";

const APP = process.env.APP || "http://127.0.0.1:8196";
const SENHA = process.env.SENHA || "demo123456";
const SAIDA = process.env.SAIDA || "";
if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(APP)) { console.error("APP precisa ser local"); process.exit(2); }
const CHROME = [process.env.CHROME, "C:/Program Files/Google/Chrome/Application/chrome.exe"].filter(Boolean).find((c) => existsSync(c));
if (SAIDA) mkdirSync(SAIDA, { recursive: true });
const espera = (ms) => new Promise((r) => setTimeout(r, ms));
const perfil = mkdtempSync(join(tmpdir(), "financeiro-t7r2-"));
const ARGS = ["--headless=new", "--remote-debugging-port=0", "--remote-debugging-address=127.0.0.1", `--user-data-dir=${perfil}`, "--no-first-run", "--disable-extensions", "about:blank"];
const sp = spawnSync("powershell", ["-NoProfile", "-Command", `(Start-Process -FilePath '${CHROME}' -ArgumentList ${ARGS.map((a) => `'${a}'`).join(",")} -PassThru).Id`], { encoding: "utf8" });
const pid = Number((sp.stdout || "").trim()) || null;
let wsUrl; for (let i = 0; i < 100 && !wsUrl; i++) { await espera(100); try { const [p, c] = readFileSync(join(perfil, "DevToolsActivePort"), "utf8").split(/\r?\n/); if (p && c) wsUrl = `ws://127.0.0.1:${p}${c}`; } catch { /* ainda não */ } }
const ws = new WebSocket(wsUrl); await new Promise((ok) => ws.addEventListener("open", ok, { once: true }));
let id = 0; const pend = new Map(); let sessao; const problemas = [];
ws.addEventListener("message", (ev) => {
  const m = JSON.parse(ev.data);
  if (m.id && pend.has(m.id)) { pend.get(m.id)(m.result || m.error); pend.delete(m.id); return; }
  if (m.sessionId !== sessao) return;
  if (m.method === "Runtime.exceptionThrown") problemas.push("exceção: " + m.params.exceptionDetails.text);
  if (m.method === "Log.entryAdded" && ["error", "warning"].includes(m.params.entry.level)) problemas.push(m.params.entry.text);
});
const cdp = (method, params = {}, s = sessao) => { const i = ++id; ws.send(JSON.stringify({ id: i, method, params, sessionId: s })); return new Promise((ok) => pend.set(i, ok)); };
const { targetId } = await cdp("Target.createTarget", { url: "about:blank" }, undefined);
({ sessionId: sessao } = await cdp("Target.attachToTarget", { targetId, flatten: true }, undefined));
for (const d of ["Page.enable", "Runtime.enable", "Log.enable"]) await cdp(d);
const av = async (e) => (await cdp("Runtime.evaluate", { expression: e, awaitPromise: true, returnByValue: true })).result?.value;
const nav = async (u) => { await cdp("Page.navigate", { url: APP + "/" + u }); await espera(1000); };
let ok = 0, falha = 0;
const verificar = (idc, desc, cond, det = "") => { cond ? ok++ : falha++; console.log(`  [${cond ? "PASSOU" : "FALHOU"}] ${idc} ${desc}${det ? " -- " + det : ""}`); };
try {
  await cdp("Emulation.setDeviceMetricsOverride", { width: 1280, height: 900, deviceScaleFactor: 1, mobile: false });
  await nav("login.php");
  await av(`document.getElementById('email').value='demo@example.com'; document.getElementById('senha').value=${JSON.stringify(SENHA)}; document.getElementById('senha').form.requestSubmit(); true`);
  await espera(1200);
  for (const w of [360, 768, 1280]) {
    await cdp("Emulation.setDeviceMetricsOverride", { width: w, height: 900, deviceScaleFactor: 1, mobile: w < 768 });
    const antes = problemas.length;
    await nav("painel.php");
    const r = await av(`(() => { const a = document.getElementById('grafico-fluxo'); const svg = a.querySelector('svg'); if (!svg) return { semSvg: true, estado: a.dataset.estado };
      const vb = svg.viewBox.baseVal; const textos = [...svg.querySelectorAll('text')];
      const eixo = [...svg.querySelectorAll('text.grafico-eixo-texto')].map(t => t.textContent);
      const fora = textos.filter(t => { const b = t.getBBox(); return b.x < 0 || b.x + b.width > vb.width + 0.5 || b.y < 0 || b.y + b.height > vb.height + 0.5; }).map(t => t.textContent);
      // à esquerda: o texto mais à esquerda não começa antes da borda visível do SVG
      const rs = svg.getBoundingClientRect(); const minX = Math.min(...textos.map(t => t.getBoundingClientRect().left));
      return { estado: a.dataset.estado, eixo, fora, esquerdaOk: minX >= rs.left - 0.5, pagina: document.documentElement.scrollWidth <= innerWidth };
    })()`);
    verificar(`R2-C${w}a`, `${w}px: gráfico desenhado`, r && !r.semSvg && r.estado === "pronto", JSON.stringify({ estado: r?.estado }));
    verificar(`R2-C${w}b`, `${w}px: nenhum texto do SVG fora do viewBox nem cortado à esquerda`, r && r.fora?.length === 0 && r.esquerdaOk, JSON.stringify(r?.fora));
    verificar(`R2-C${w}c`, `${w}px: eixo Y em "bi"`, r && r.eixo?.some((t) => / bi$/.test(t)), (r?.eixo || []).join(" | "));
    verificar(`R2-C${w}d`, `${w}px: página sem rolagem horizontal e sem erro de console`, r?.pagina && problemas.length === antes, problemas.slice(antes).join(" | "));
    if (SAIDA) {
      await av("document.getElementById('grafico-fluxo').scrollIntoView()"); await espera(300);
      const s = await cdp("Page.captureScreenshot", { format: "png" });
      writeFileSync(join(SAIDA, `t7r2-grafico-bilhoes-${w}.png`), Buffer.from(s.data, "base64"));
    }
  }
} finally {
  try { ws.close(); } catch { /* fechado */ }
  if (pid) spawnSync("taskkill", ["/PID", String(pid), "/T", "/F"], { stdio: "ignore" });
  await espera(500);
  try { rmSync(perfil, { recursive: true, force: true }); } catch { /* preso */ }
}
console.log(`\nVerificações: ${ok + falha} | passaram: ${ok} | falharam: ${falha}`);
process.exit(falha === 0 ? 0 : 1);
