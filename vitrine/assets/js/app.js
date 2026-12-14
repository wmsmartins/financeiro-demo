/*
 * financeiro-demo - interações comuns a todas as telas (T5).
 *
 * Melhoria progressiva: sem JavaScript tudo continua funcionando (menu
 * sempre visível, links de período com de/ate no href, botão Imprimir
 * escondido, formulários enviando normalmente). Este arquivo só acrescenta:
 *
 *   [data-alternar-menu]   abre/fecha o menu abaixo de 64rem
 *                          (.topo[data-menu="fechado"|"aberto"] + aria-expanded)
 *   form[data-confirmar]   confirm() nativo com o texto do atributo
 *   form[method=post]      evita duplo envio (disabled + aria-busy no botão)
 *   a[data-periodo]        preenche #de/#ate com data-de/data-ate e envia o
 *                          formulário, mantendo os outros filtros
 *   input[data-valor]      normaliza o valor em pt-BR ao sair do campo
 *                          ("1234,5" -> "1.234,50"); valor inválido fica como
 *                          foi digitado (quem valida de verdade é o servidor)
 *   [data-imprimir]        mostra o botão e chama window.print()
 *   optgroup[data-tipo]    no formulário com rádios name="tipo", mostra só as
 *                          categorias do tipo escolhido
 *
 * CSP 'self': nada de eval, innerHTML ou estilo inline; texto só por
 * textContent/value. Sem dependências.
 */
(function () {
    'use strict';

    var MAX_CENTAVOS = 999999999999; // VALOR_MAX_CENTAVOS do backend
    var MAX_TAMANHO = 20;            // mesmo limite de valor_br_para_centavos()
    var SINAL_MENOS = '−';
    // Campos que aceitam valor negativo (saldo inicial). Contrato preferido:
    // data-valor="com-sinal"; o nome do campo é o fallback para a view atual.
    var CAMPOS_COM_SINAL = ['saldo_inicial'];
    var DATA_ISO = /^\d{4}-\d{2}-\d{2}$/;

    /* ------------------------------------------------------------------
     * Funções puras (exportadas para os testes em Node)
     * ---------------------------------------------------------------- */

    /**
     * Converte texto digitado em centavos (inteiro), com as mesmas regras de
     * valor_br_para_centavos() do servidor:
     *   "1.234,56", "1234,56", "1234.56", "1.234", "1234", "R$ 10" -> aceitos
     *   mais de 2 casas, milhar malformado, letras, vazio            -> null
     * Sinal (- ou U+2212) só quando comSinal = true.
     */
    function valorParaCentavos(texto, comSinal) {
        if (typeof texto !== 'string') {
            return null;
        }
        var t = texto.trim();
        var negativo = false;
        if (comSinal && (t.charAt(0) === '-' || t.charAt(0) === SINAL_MENOS)) {
            negativo = true;
            t = t.slice(1).trim();
        }
        t = t.replace(/^R\$\s*/, '');
        if (t === '' || t.length > MAX_TAMANHO) {
            return null;
        }

        var m;
        var inteiro;
        var decimal;
        if (t.indexOf(',') !== -1) {
            m = /^(\d{1,3}(?:\.\d{3})+|\d+),(\d{1,2})$/.exec(t);
            if (!m) {
                return null;
            }
            inteiro = m[1].replace(/\./g, '');
            decimal = m[2];
        } else if ((m = /^(\d+)\.(\d{1,2})$/.exec(t))) {
            inteiro = m[1];
            decimal = m[2];
        } else if (/^\d{1,3}(?:\.\d{3})+$/.test(t) || /^\d+$/.test(t)) {
            inteiro = t.replace(/\./g, '');
            decimal = '';
        } else {
            return null;
        }

        inteiro = inteiro.replace(/^0+/, '') || '0';
        if (inteiro.length > 10) {
            return null;
        }
        // Inteiros até 10 dígitos * 100 cabem com folga em Number.MAX_SAFE_INTEGER.
        var centavos = parseInt(inteiro, 10) * 100 + parseInt((decimal + '00').slice(0, 2), 10);
        if (centavos > MAX_CENTAVOS) {
            return null;
        }
        return negativo && centavos !== 0 ? -centavos: centavos;
    }

    /** 123456 -> "1.234,56"; -50000 -> "-500,00" (hífen, aceito pelo servidor). */
    function centavosParaTexto(centavos) {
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
        return (centavos < 0 ? '-': '') + grupos.join('.') + ',' + cent;
    }

    /**
     * Texto normalizado para o campo ou null quando não deve mexer
     * (vazio ou inválido: o servidor devolve a mensagem certa).
     */
    function normalizarValor(texto, comSinal) {
        var c = valorParaCentavos(texto, comSinal);
        return c === null ? null: centavosParaTexto(c);
    }

    /* ------------------------------------------------------------------
     * Comportamentos de página
     * ---------------------------------------------------------------- */

    function campoComSinal(input) {
        return input.getAttribute('data-valor') === 'com-sinal'
            || CAMPOS_COM_SINAL.indexOf(input.name) !== -1;
    }

    // Menu do topo: só abaixo de 64rem; acima, o CSS esconde o botão.
    function iniciarMenu() {
        var botao = document.querySelector('[data-alternar-menu]');
        var topo = botao ? botao.closest('.topo'): null;
        if (!botao || !topo || typeof window.matchMedia !== 'function') {
            return; // sem botão ou sem matchMedia: menu continua sempre visível
        }
        var celular = window.matchMedia('(max-width: 63.99rem)');

        function definir(aberto) {
            topo.setAttribute('data-menu', aberto ? 'aberto': 'fechado');
            botao.setAttribute('aria-expanded', aberto ? 'true': 'false');
        }

        definir(false);
        botao.hidden = false;

        botao.addEventListener('click', function () {
            definir(topo.getAttribute('data-menu') !== 'aberto');
        });

        document.addEventListener('keydown', function (ev) {
            if (ev.key === 'Escape' && celular.matches && topo.getAttribute('data-menu') === 'aberto') {
                definir(false);
                botao.focus();
            }
        });

        // Ao passar para o desktop e voltar, o menu recomeça fechado.
        var aoMudar = function () {
            if (!celular.matches) {
                definir(false);
            }
        };
        if (typeof celular.addEventListener === 'function') {
            celular.addEventListener('change', aoMudar);
        } else if (typeof celular.addListener === 'function') {
            celular.addListener(aoMudar);
        }
    }

    function botoesDeEnvio(form) {
        return form.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]');
    }

    function liberarFormulario(form) {
        delete form.dataset.enviando;
        Array.prototype.forEach.call(botoesDeEnvio(form), function (b) {
            if (b.dataset.desabilitadoPeloJs === 'sim') {
                b.disabled = false;
                b.removeAttribute('aria-busy');
                delete b.dataset.desabilitadoPeloJs;
            }
        });
    }

    // Confirmação (form[data-confirmar]) e bloqueio de duplo envio em POST.
    function aoEnviar(ev) {
        var form = ev.target;
        if (!(form instanceof HTMLFormElement) || ev.defaultPrevented) {
            return;
        }
        var ehPost = (form.getAttribute('method') || '').toLowerCase() === 'post';

        if (ehPost && form.dataset.enviando === 'sim') {
            ev.preventDefault(); // segundo clique/Enter enquanto o primeiro envio segue
            return;
        }

        if (form.hasAttribute('data-confirmar')) {
            var texto = form.getAttribute('data-confirmar') || 'Confirma esta ação?';
            if (!window.confirm(texto)) {
                ev.preventDefault();
                return;
            }
        }

        if (!ehPost) {
            return;
        }
        form.dataset.enviando = 'sim';
        // Desabilitar só depois deste evento: o navegador já montou os dados do
        // envio (inclusive o botão usado, se tiver name).
        window.setTimeout(function () {
            Array.prototype.forEach.call(botoesDeEnvio(form), function (b) {
                if (!b.disabled) {
                    b.disabled = true;
                    b.setAttribute('aria-busy', 'true');
                    b.dataset.desabilitadoPeloJs = 'sim';
                }
            });
        }, 0);
    }

    // Voltar pelo histórico (bfcache) não pode deixar botões travados.
    function aoMostrarPagina(ev) {
        if (ev.persisted) {
            Array.prototype.forEach.call(document.querySelectorAll('form[data-enviando]'), liberarFormulario);
        }
    }

    // Atalhos de período: mantêm tipo, categoria e busca do formulário.
    function aoClicar(ev) {
        var alvo = ev.target instanceof Element ? ev.target.closest('a[data-periodo]'): null;
        if (alvo) {
            tratarPeriodo(ev, alvo);
        }
    }

    function tratarPeriodo(ev, link) {
        // Ctrl/Shift/Cmd/clique do meio: comportamento normal do link (nova aba etc.).
        if (ev.defaultPrevented || ev.button !== 0 || ev.ctrlKey || ev.metaKey || ev.shiftKey || ev.altKey) {
            return;
        }
        var form = link.closest('form');
        var de = link.getAttribute('data-de');
        var ate = link.getAttribute('data-ate');
        if (!form || !DATA_ISO.test(de || '') || !DATA_ISO.test(ate || '')) {
            return; // sem contexto: o href (de/ate) funciona sozinho
        }
        var campoDe = form.querySelector('input[name="de"]');
        var campoAte = form.querySelector('input[name="ate"]');
        if (!campoDe || !campoAte) {
            return;
        }
        ev.preventDefault();
        campoDe.value = de;
        campoAte.value = ate;
        if (typeof form.requestSubmit === 'function') {
            form.requestSubmit();
        } else {
            form.submit();
        }
    }

    // Normalização do valor ao sair do campo (evento change = só se editado).
    function aoAlterar(ev) {
        var el = ev.target;
        if (el instanceof HTMLInputElement && el.hasAttribute('data-valor')) {
            var novo = normalizarValor(el.value, campoComSinal(el));
            if (novo !== null && novo !== el.value) {
                el.value = novo;
            }
        }
    }

    function iniciarImprimir() {
        if (typeof window.print !== 'function') {
            return;
        }
        Array.prototype.forEach.call(document.querySelectorAll('[data-imprimir]'), function (botao) {
            botao.hidden = false;
            botao.addEventListener('click', function () {
                window.print();
            });
        });
    }

    // Categorias do tipo escolhido (rádios name="tipo" + optgroup[data-tipo]).
    function iniciarFiltroCategorias() {
        Array.prototype.forEach.call(document.querySelectorAll('form'), function (form) {
            var radios = form.querySelectorAll('input[type="radio"][name="tipo"]');
            var grupo = form.querySelector('optgroup[data-tipo]');
            if (radios.length === 0 || !grupo) {
                return;
            }
            var select = grupo.closest('select');
            if (!select) {
                return;
            }

            function tipoEscolhido() {
                var marcado = form.querySelector('input[type="radio"][name="tipo"]:checked');
                return marcado ? marcado.value: '';
            }

            function aplicar(inicial) {
                var tipo = tipoEscolhido();
                var selecionada = select.selectedIndex >= 0 ? select.options[select.selectedIndex]: null;
                var grupoSelecionado = selecionada ? selecionada.parentNode: null;
                Array.prototype.forEach.call(select.querySelectorAll('optgroup[data-tipo]'), function (og) {
                    var visivel = tipo === '' || og.getAttribute('data-tipo') === tipo;
                    // Na carga, não esconder a categoria que veio do servidor (ex.:
                    // reexibição com erro de tipo divergente): o usuário vê o que enviou.
                    if (inicial && og === grupoSelecionado) {
                        visivel = true;
                    }
                    og.hidden = !visivel;
                    og.disabled = !visivel;
                });
                if (selecionada && grupoSelecionado && grupoSelecionado.disabled) {
                    select.value = '';
                }
            }

            Array.prototype.forEach.call(radios, function (r) {
                r.addEventListener('change', function () {
                    aplicar(false);
                });
            });
            aplicar(true);
        });
    }

    function iniciar() {
        iniciarMenu();
        iniciarImprimir();
        iniciarFiltroCategorias();
        document.addEventListener('submit', aoEnviar);
        document.addEventListener('click', aoClicar);
        document.addEventListener('change', aoAlterar);
        window.addEventListener('pageshow', aoMostrarPagina);
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = {
            valorParaCentavos: valorParaCentavos,
            centavosParaTexto: centavosParaTexto,
            normalizarValor: normalizarValor
        };
        return;
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciar);
    } else {
        iniciar();
    }
}());
