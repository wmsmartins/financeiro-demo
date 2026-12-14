/*
 * financeiro-demo - gráfico "Entradas e despesas - últimos 12 meses".
 *
 * Lê <script type="application/json" id="dados-fluxo"> (JSON.parse, nunca
 * avaliação de código) e desenha barras agrupadas em SVG dentro de
 * #grafico-fluxo, com as classes .grafico-* do app.css.
 *
 * Estados (#grafico-fluxo[data-estado]):
 *   "sem-js"  vem do servidor; aviso visível (sem JavaScript)
 *   "pronto"  SVG desenhado; o CSS esconde o aviso
 *   "vazio"   todos os meses zerados; o aviso continua visível
 *   "erro"    JSON ausente/inválido ou falha ao desenhar; aviso visível
 * A tabela equivalente (#tabela-fluxo) é do servidor e não é tocada.
 *
 * O SVG usa a largura real do contêiner (1 unidade = 1 px CSS), então o
 * texto fica no tamanho do CSS (13px, nunca abaixo de 12px). Redesenha
 * quando a largura muda. Valores de dinheiro são inteiros em centavos; o
 * ponto flutuante só é usado para posicionar as barras na tela.
 */
(function () {
    'use strict';

    var SVG_NS = 'http://www.w3.org/2000/svg';
    var ALTURA = 260;
    var MARGEM = { topo: 16, direita: 8, baixo: 44, esquerda: 76 };
    var LARGURA_PADRAO = 600;
    var MESES = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho',
        'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
    var MESES_CURTOS = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];

    /* ------------------------------------------------------------------
     * Funções puras (exportadas para os testes em Node)
     * ---------------------------------------------------------------- */

    function centavosValidos(v) {
        return typeof v === 'number' && Number.isSafeInteger(v) && v >= 0;
    }

    /**
     * Valida o formato do gráfico. Devolve a lista de meses ou null (= estado "erro").
     * Não corrige dado inválido: um campo errado invalida o gráfico todo
     * (a tabela do servidor continua mostrando os valores).
     */
    function validarDados(dados) {
        if (!dados || typeof dados !== 'object' || !Array.isArray(dados.meses)) {
            return null;
        }
        var meses = dados.meses;
        if (meses.length === 0 || meses.length > 24) {
            return null;
        }
        for (var i = 0; i < meses.length; i++) {
            var m = meses[i];
            if (!m || typeof m !== 'object'
                || typeof m.mes !== 'string' || !/^\d{4}-(0[1-9]|1[0-2])$/.test(m.mes)
                || typeof m.rotulo !== 'string' || m.rotulo.length === 0 || m.rotulo.length > 20
                || !centavosValidos(m.entradas_centavos) || !centavosValidos(m.despesas_centavos)) {
                return null;
            }
            if (i > 0 && m.mes <= meses[i - 1].mes) {
                return null; // fora de ordem cronológica ou repetido
            }
        }
        return meses;
    }

    function temMovimento(meses) {
        return meses.some(function (m) {
            return m.entradas_centavos > 0 || m.despesas_centavos > 0;
        });
    }

    /** 3124000 -> "R$ 31.240,00" (inteiros, sem ponto flutuante). */
    function formatarReais(centavos) {
        var abs = Math.abs(centavos);
        var inteiro = String(Math.floor(abs / 100));
        var cent = String(abs % 100);
        if (cent.length < 2) {
            cent = '0' + cent;
        }
        var grupos = [];
        while (inteiro.length > 3) {
            grupos.unshift(inteiro.slice(-3));
            inteiro = inteiro.slice(0, -3);
        }
        grupos.unshift(inteiro);
        return (centavos < 0 ? '-': '') + 'R$ ' + grupos.join('.') + ',' + cent;
    }

    /**
     * Passo "redondo" do eixo (em centavos) para até ~4 divisões:
     * 1, 2, 2,5 ou 5 vezes uma potência de 10, nunca menor que R$ 1.
     */
    function escala(maximoCentavos) {
        if (!(maximoCentavos > 0)) {
            return { passo: 100, topo: 400, divisoes: 4 };
        }
        var bruto = maximoCentavos / 4;
        var potencia = Math.pow(10, Math.floor(Math.log10(bruto)));
        var passo = potencia * 10;
        [1, 2, 2.5, 5, 10].some(function (f) {
            if (f * potencia >= bruto) {
                passo = f * potencia;
                return true;
            }
            return false;
        });
        passo = Math.max(100, Math.round(passo));
        var divisoes = Math.max(1, Math.ceil(maximoCentavos / passo));
        return { passo: passo, topo: passo * divisoes, divisoes: divisoes };
    }

    var formatoAbreviado = null;
    function numeroCurto(n) {
        if (formatoAbreviado === null) {
            formatoAbreviado = typeof Intl !== 'undefined'
                ? new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 1 })
: { format: function (x) { return String(Math.round(x * 10) / 10).replace('.', ','); } };
        }
        return formatoAbreviado.format(n);
    }

    /** Rótulo do eixo em R$ abreviado: "R$ 0", "R$ 500", "R$ 2,5 mil", "R$ 1,2 mi", "R$ 15 bi". */
    function rotuloEixo(centavos) {
        var unidades = [['', 1], [' mil', 1e3], [' mi', 1e6], [' bi', 1e9]];
        var reais = centavos / 100;
        var i = unidades.length - 1;
        while (i > 0 && reais < unidades[i][1]) {
            i--;
        }
        // Arredondamento (1 casa) que chega a 1000 sobe de unidade:
        // R$ 999.999.999 vira "R$ 1 bi", não "R$ 1.000 mi".
        if (i < unidades.length - 1 && Math.round((reais / unidades[i][1]) * 10) / 10 >= 1000) {
            i++;
        }
        return 'R$ ' + numeroCurto(reais / unidades[i][1]) + unidades[i][0];
    }

    /** "2026-01" -> "janeiro de 2026". */
    function mesPorExtenso(mes) {
        var p = mes.split('-');
        return MESES[parseInt(p[1], 10) - 1] + ' de ' + p[0];
    }

    /** Rótulos do eixo X: mês curto; o ano aparece no 1º mês e em janeiro. */
    function rotulosMes(meses) {
        return meses.map(function (m, i) {
            var p = m.mes.split('-');
            var indice = parseInt(p[1], 10) - 1;
            return { mes: MESES_CURTOS[indice], ano: i === 0 || indice === 0 ? p[0]: '' };
        });
    }

    /* ------------------------------------------------------------------
     * Desenho
     * ---------------------------------------------------------------- */

    function el(nome, attrs) {
        var n = document.createElementNS(SVG_NS, nome);
        Object.keys(attrs || {}).forEach(function (k) {
            n.setAttribute(k, String(attrs[k]));
        });
        return n;
    }

    function texto(attrs, conteudo) {
        var t = el('text', attrs);
        t.textContent = conteudo;
        return t;
    }

    function arred(n) {
        return Math.round(n * 10) / 10;
    }

    /**
     * Margem esquerda suficiente para o maior rótulo do eixo Y (D-T7-01):
     * mede o texto já no SVG (fonte real do CSS) e reserva 8px de folga entre
     * o rótulo e o eixo, mais 4px da borda. Nunca menor que MARGEM.esquerda.
     */
    function margemEsquerda(svg, rotulos) {
        var maior = 0;
        rotulos.forEach(function (r) {
            var t = texto({ 'class': 'grafico-eixo-texto', x: 0, y: 0 }, r);
            svg.appendChild(t);
            var w = typeof t.getComputedTextLength === 'function' ? t.getComputedTextLength(): 0;
            svg.removeChild(t);
            if (!(w > 0)) {
                w = r.length * 8; // sem medição: estimativa folgada para 13px
            }
            maior = Math.max(maior, w);
        });
        return Math.max(MARGEM.esquerda, Math.ceil(maior) + 12);
    }

    function desenhar(svg, meses, largura) {
        var maximo = 0;
        meses.forEach(function (m) {
            maximo = Math.max(maximo, m.entradas_centavos, m.despesas_centavos);
        });
        var e = escala(maximo);
        var rotulosY = [];
        for (var k = 0; k <= e.divisoes; k++) {
            rotulosY.push(rotuloEixo(e.passo * k));
        }
        var esquerda = margemEsquerda(svg, rotulosY);
        var areaL = largura - esquerda - MARGEM.direita;
        var areaA = ALTURA - MARGEM.topo - MARGEM.baixo;
        var base = MARGEM.topo + areaA;
        var y = function (c) {
            return base - (c / e.topo) * areaA;
        };

        svg.setAttribute('viewBox', '0 0 ' + largura + ' ' + ALTURA);

        var primeiro = mesPorExtenso(meses[0].mes);
        var ultimo = mesPorExtenso(meses[meses.length - 1].mes);
        var titulo = el('title', { id: 'grafico-fluxo-titulo' });
        titulo.textContent = 'Entradas e despesas por mês, de ' + primeiro + ' a ' + ultimo;
        var desc = el('desc', { id: 'grafico-fluxo-desc' });
        desc.textContent = 'Barras agrupadas por mês: a primeira barra de cada mês é a entrada, '
            + 'a segunda é a despesa. Os valores exatos estão na tabela logo abaixo.';
        svg.appendChild(titulo);
        svg.appendChild(desc);

        // Grade e eixo Y (começa em zero).
        for (var i = 0; i <= e.divisoes; i++) {
            var valor = e.passo * i;
            var py = arred(y(valor));
            svg.appendChild(el('line', {
                'class': i === 0 ? 'grafico-eixo': 'grafico-grade',
                x1: esquerda, x2: largura - MARGEM.direita, y1: py, y2: py
            }));
            svg.appendChild(texto({
                'class': 'grafico-eixo-texto', x: esquerda - 8, y: py + 4, 'text-anchor': 'end'
            }, rotulosY[i]));
        }

        var grupo = areaL / meses.length;
        var barra = Math.max(4, Math.min(18, grupo * 0.32));
        var espaco = Math.min(3, grupo * 0.05);
        var rotulos = rotulosMes(meses);

        meses.forEach(function (m, idx) {
            var g = el('g', {});
            var centro = esquerda + grupo * idx + grupo / 2;
            [
                { c: m.entradas_centavos, classe: 'grafico-barra grafico-barra--entrada', nome: 'entradas', x: centro - espaco / 2 - barra },
                { c: m.despesas_centavos, classe: 'grafico-barra grafico-barra--despesa', nome: 'despesas', x: centro + espaco / 2 }
            ].forEach(function (b) {
                var topo = y(b.c);
                var r = el('rect', {
                    'class': b.classe,
                    x: arred(b.x), y: arred(topo), width: arred(barra), height: arred(base - topo)
                });
                var t = el('title', {});
                t.textContent = m.rotulo + ': ' + b.nome + ' ' + formatarReais(b.c);
                r.appendChild(t);
                g.appendChild(r);
            });
            g.appendChild(texto({
                'class': 'grafico-eixo-texto', x: arred(centro), y: base + 18, 'text-anchor': 'middle'
            }, rotulos[idx].mes));
            if (rotulos[idx].ano !== '') {
                g.appendChild(texto({
                    'class': 'grafico-eixo-texto', x: arred(centro), y: base + 34, 'text-anchor': 'middle'
                }, rotulos[idx].ano));
            }
            svg.appendChild(g);
        });
    }

    function iniciar() {
        var area = document.getElementById('grafico-fluxo');
        if (!area) {
            return;
        }
        var fonte = document.getElementById('dados-fluxo');
        var meses = null;
        try {
            meses = fonte ? validarDados(JSON.parse(fonte.textContent || '')): null;
        } catch (erroJson) {
            meses = null;
        }
        if (meses === null) {
            area.setAttribute('data-estado', 'erro');
            return;
        }
        if (!temMovimento(meses)) {
            area.setAttribute('data-estado', 'vazio');
            return;
        }

        var svgAtual = null;
        var larguraAtual = -1;

        function render() {
            var svg = el('svg', { 'class': 'grafico-svg', role: 'img', focusable: 'false',
                'aria-labelledby': 'grafico-fluxo-titulo grafico-fluxo-desc' });
            try {
                // Mede o SVG já inserido: largura do contêiner ou o min-width do
                // CSS (34rem; abaixo disso a área rola na horizontal).
                svg.setAttribute('viewBox', '0 0 ' + LARGURA_PADRAO + ' ' + ALTURA);
                if (svgAtual) {
                    area.replaceChild(svg, svgAtual);
                } else {
                    area.insertBefore(svg, area.firstChild);
                }
                svgAtual = svg;
                var largura = Math.round(svg.getBoundingClientRect().width) || LARGURA_PADRAO;
                larguraAtual = area.clientWidth;
                desenhar(svg, meses, largura);
                area.setAttribute('data-estado', 'pronto');
            } catch (erroDesenho) {
                if (svg.parentNode) {
                    svg.parentNode.removeChild(svg);
                }
                svgAtual = null;
                area.setAttribute('data-estado', 'erro');
            }
        }

        render();

        var pendente = null;
        function aoRedimensionar() {
            if (pendente !== null) {
                window.clearTimeout(pendente);
            }
            pendente = window.setTimeout(function () {
                pendente = null;
                if (svgAtual && area.clientWidth !== larguraAtual) {
                    render();
                }
            }, 150);
        }
        if (typeof window.ResizeObserver === 'function') {
            new window.ResizeObserver(aoRedimensionar).observe(area);
        } else {
            window.addEventListener('resize', aoRedimensionar);
        }
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = {
            validarDados: validarDados,
            temMovimento: temMovimento,
            formatarReais: formatarReais,
            escala: escala,
            rotuloEixo: rotuloEixo,
            mesPorExtenso: mesPorExtenso,
            rotulosMes: rotulosMes
        };
        return;
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciar);
    } else {
        iniciar();
    }
}());
