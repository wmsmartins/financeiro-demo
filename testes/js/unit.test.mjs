// financeiro-demo | T5 - testes unitários das funções puras de app.js e
// grafico.js + verificações estáticas de segurança (CSP 'self').
// Rodar: node --test testes/js/unit.test.mjs   (Node >= 20, sem dependências)

import { test } from "node:test";
import assert from "node:assert/strict";
import { createRequire } from "node:module";
import { readFileSync } from "node:fs";
import { join, dirname } from "node:path";
import { fileURLToPath } from "node:url";

const AQUI = dirname(fileURLToPath(import.meta.url));
const JS = join(AQUI, "..", "..", "backend", "public", "assets", "js");
const exigir = createRequire(import.meta.url);
const A = exigir(join(JS, "app.js"));
const G = exigir(join(JS, "grafico.js"));

// ------------------------------------------------------------------ app.js
test("valor: formatos aceitos pelo servidor viram centavos", () => {
  const casos = {
    "1.234,56": 123456, "1234,56": 123456, "1234.56": 123456, "1234,5": 123450,
    "1.234": 123400, "1234": 123400, "0,10": 10, "0,1": 10, "R$ 10": 1000, "R$10,00": 1000,
    "  45,90  ": 4590, "007": 700, "9.999.999.999,99": 999999999999, "0": 0, "1.234.567,8": 123456780,
  };
  for (const [t, c] of Object.entries(casos)) assert.equal(A.valorParaCentavos(t, false), c, t);
});

test("valor: recusa 3 casas, milhar malformado, letras, vazio e acima do máximo", () => {
  for (const t of ["1,234", "1,2345", "12.34.56", "1.23.456", "1.2345", "12.3456,00", "abc", "", "   ", "1e3",
    "1,", ",50", "10.000.000.000,00", "99999999999", "1 234,00", "--5", "R$", "1.234,567", "+5", "0x10"]) {
    assert.equal(A.valorParaCentavos(t, false), null, JSON.stringify(t));
  }
  assert.equal(A.valorParaCentavos(null, false), null);
  assert.equal(A.valorParaCentavos("1".repeat(21), false), null);
});

test("valor: sinal negativo só quando permitido (saldo inicial)", () => {
  assert.equal(A.valorParaCentavos("-500", false), null);
  assert.equal(A.valorParaCentavos("-500", true), -50000);
  assert.equal(A.valorParaCentavos("− 1.234,5", true), -123450);
  assert.equal(A.valorParaCentavos("-R$ 10", true), -1000);
  assert.equal(A.valorParaCentavos("-0,00", true), 0);
  assert.equal(A.valorParaCentavos("-1,234", true), null);
  assert.equal(A.valorParaCentavos("500", true), 50000);
});

test("valor: texto normalizado em pt-BR com milhar e 2 casas", () => {
  assert.equal(A.normalizarValor("1234,5", false), "1.234,50");
  assert.equal(A.normalizarValor("1234.56", false), "1.234,56");
  assert.equal(A.normalizarValor("1000000", false), "1.000.000,00");
  assert.equal(A.normalizarValor("0,1", false), "0,10");
  assert.equal(A.normalizarValor("999", false), "999,00");
  assert.equal(A.normalizarValor("-500", true), "-500,00");
  assert.equal(A.normalizarValor("1,234", false), null);
  assert.equal(A.normalizarValor("", false), null);
  assert.equal(A.centavosParaTexto(5), "0,05");
  assert.equal(A.centavosParaTexto(-123456789), "-1.234.567,89");
  // Ida e volta: o texto gerado é aceito de novo com o mesmo valor.
  for (const c of [0, 1, 99, 100, 123456, 999999999999]) {
    assert.equal(A.valorParaCentavos(A.centavosParaTexto(c), false), c);
  }
  assert.equal(A.valorParaCentavos(A.centavosParaTexto(-50000), true), -50000);
});

// --------------------------------------------------------------- grafico.js
const mes = (m, e, d, rotulo) => ({ mes: m, rotulo: rotulo ?? m, entradas_centavos: e, despesas_centavos: d });

test("gráfico: formato do gráfico válido é aceito; vazio detectado", () => {
  const dados = { meses: [mes("2025-12", 100, 50, "dez/25"), mes("2026-01", 0, 0, "jan/26")] };
  assert.equal(G.validarDados(dados).length, 2);
  assert.equal(G.temMovimento(dados.meses), true);
  assert.equal(G.temMovimento([mes("2026-01", 0, 0)]), false);
});

test("gráfico: formato inválido vira null (estado erro), sem 'corrigir' dados", () => {
  const ruins = [
    null, 1, "x", {}, { meses: {} }, { meses: [] },
    { meses: [mes("2026-1", 1, 1)] }, { meses: [mes("2026-13", 1, 1)] },
    { meses: [mes("2026-01", -1, 1)] }, { meses: [mes("2026-01", 1.5, 1)] },
    { meses: [mes("2026-01", "100", 1)] }, { meses: [mes("2026-01", null, 1)] },
    { meses: [mes("2026-01", 1, 1, "")] }, { meses: [mes("2026-01", 1, 1, "x".repeat(21))] },
    { meses: [mes("2026-02", 1, 1), mes("2026-01", 1, 1)] }, { meses: [mes("2026-01", 1, 1), mes("2026-01", 1, 1)] },
    { meses: Array.from({ length: 25 }, (_, i) => mes(`20${String(10 + Math.floor(i / 12))}-${String((i % 12) + 1).padStart(2, "0")}`, 1, 1)) },
    { meses: [mes("2026-01", 2 ** 53, 1)] },
  ];
  for (const r of ruins) assert.equal(G.validarDados(r), null, JSON.stringify(r)?.slice(0, 80));
});

test("gráfico: R$ exato no <title> (centavos inteiros)", () => {
  assert.equal(G.formatarReais(3124000), "R$ 31.240,00");
  assert.equal(G.formatarReais(2788050), "R$ 27.880,50");
  assert.equal(G.formatarReais(0), "R$ 0,00");
  assert.equal(G.formatarReais(7), "R$ 0,07");
  assert.equal(G.formatarReais(999999999999), "R$ 9.999.999.999,99");
});

test("gráfico: escala começa em zero, passo redondo e topo >= máximo", () => {
  for (const max of [1, 99, 100, 12345, 3745020, 984820, 100000000, 999999999999]) {
    const e = G.escala(max);
    assert.ok(e.topo >= max, `topo ${e.topo} < ${max}`);
    assert.equal(e.topo, e.passo * e.divisoes);
    assert.ok(e.divisoes >= 1 && e.divisoes <= 5, `divisões ${e.divisoes} para ${max}`);
    assert.ok(Number.isInteger(e.passo) && e.passo >= 100);
    const mant = e.passo / 10 ** Math.floor(Math.log10(e.passo));
    assert.ok([1, 2, 2.5, 5].includes(mant), `passo ${e.passo}`);
  }
  assert.deepEqual(G.escala(3745020), { passo: 1000000, topo: 4000000, divisoes: 4 });
  assert.deepEqual(G.escala(0), { passo: 100, topo: 400, divisoes: 4 });
});

test("gráfico: rótulos do eixo abreviados em pt-BR", () => {
  assert.equal(G.rotuloEixo(0), "R$ 0");
  assert.equal(G.rotuloEixo(50000), "R$ 500");
  assert.equal(G.rotuloEixo(1000000), "R$ 10 mil");
  assert.equal(G.rotuloEixo(250000), "R$ 2,5 mil");
  assert.equal(G.rotuloEixo(120000000), "R$ 1,2 mi");
  assert.equal(G.rotuloEixo(150000000000), "R$ 1,5 bi");
  assert.equal(G.rotuloEixo(1500000000000), "R$ 15 bi");
  assert.equal(G.rotuloEixo(99990000000), "R$ 999,9 mi");
  assert.equal(G.rotuloEixo(99999999900), "R$ 1 bi"); // arredonda para 1.000 mi -> sobe para bi
  assert.equal(G.rotuloEixo(99999), "R$ 1 mil");      // R$ 999,99 -> não "R$ 1.000"
  assert.equal(G.rotuloEixo(999999999999), "R$ 10 bi");
});

test("gráfico: meses por extenso e ano no 1º mês e em janeiro", () => {
  assert.equal(G.mesPorExtenso("2026-03"), "março de 2026");
  const r = G.rotulosMes([mes("2025-12", 1, 1), mes("2026-01", 1, 1), mes("2026-02", 1, 1)]);
  assert.deepEqual(r, [{ mes: "dez", ano: "2025" }, { mes: "jan", ano: "2026" }, { mes: "fev", ano: "" }]);
});

// ------------------------------------------------------------ estáticos
for (const nome of ["app.js", "grafico.js"]) {
  test(`${nome}: sem APIs proibidas pela CSP/segurança`, () => {
    const fonte = readFileSync(join(JS, nome), "utf8")
      .replace(/\/\*[\s\S]*?\*\//g, "").replace(/^\s*\/\/.*$/gm, ""); // ignora comentários
    const proibidos = [
      /\.innerHTML\b/, /\.outerHTML\b/, /insertAdjacentHTML/, /\beval\s*\(/, /new\s+Function\b/,
      /set(Timeout|Interval)\s*\(\s*['"`]/, /document\.write/, /\.style\./, /setAttribute\(\s*['"]style/,
      /setAttribute\(\s*['"]on/, /console\./, /localStorage|sessionStorage/, /fetch\(|XMLHttpRequest/,
    ];
    for (const p of proibidos) assert.doesNotMatch(fonte, p, `${nome} contém ${p}`);
  });
}

// ------------------------------------------- paridade com o servidor (PHP)
// O normalizador não pode aceitar o que o servidor recusa (nem o contrário):
// compara com valor_br_para_centavos()/valor_br_com_sinal_para_centavos() de
// backend/src/formato.php. Pula se o PHP CLI não estiver no PATH.
import { spawnSync } from "node:child_process";
const PHP = process.env.PHP_BIN || "php";
const temPhp = spawnSync(PHP, ["-v"]).status === 0;
test("valor: mesmo resultado que o servidor PHP (formato.php)", { skip: !temPhp && "PHP CLI ausente" }, () => {
  const casos = ["1.234,56", "1234,56", "1234.56", "1234,5", "1.234", "1234", "0,10", "R$ 10", "R$10,00", " 45,90 ",
    "007", "9.999.999.999,99", "0", "1,234", "1,2345", "12.34.56", "1.2345", "abc", "", "1e3", "1,", ",50",
    "10.000.000.000,00", "99999999999", "1 234,00", "1.234,567", "+5", "-500", "-1.234,56", "−500,00",
    "- 12", "-R$ 10", "12.345.678", "0,0", "00,01", "1.000.000,00", "123456789012", "1".repeat(21)];
  const formato = join(AQUI, "..", "..", "backend", "src", "formato.php").split("\\").join("/");
  const php = `define('APP_INICIADA', true); require '${formato}';
    $out = [];
    foreach (json_decode(stream_get_contents(STDIN), true) as $t) {
      $out[] = [valor_br_para_centavos($t), valor_br_com_sinal_para_centavos($t)];
    }
    echo json_encode($out);`;
  const r = spawnSync(PHP, ["-r", php], { input: JSON.stringify(casos), encoding: "utf8" });
  assert.equal(r.status, 0, r.stderr);
  const servidor = JSON.parse(r.stdout);
  casos.forEach((t, i) => {
    assert.equal(A.valorParaCentavos(t, false), servidor[i][0], `sem sinal ${JSON.stringify(t)}`);
    assert.equal(A.valorParaCentavos(t, true), servidor[i][1], `com sinal ${JSON.stringify(t)}`);
  });
});
