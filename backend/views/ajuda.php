<?php

/** Variáveis: $atencaoPct. Texto do protótipo ajuda.html. */

declare(strict_types=1);

defined('APP_INICIADA') || exit;
?>
        <div class="cabecalho-pagina">
            <div>
                <h1>Ajuda</h1>
                <p class="cabecalho-pagina-contexto">Guia rápido do controle financeiro.</p>
            </div>
        </div>

        <div class="texto-longo">
            <nav class="cartao sumario" aria-labelledby="titulo-sumario">
                <h2 id="titulo-sumario">Nesta página</h2>
                <ol>
                    <li><a href="#telas">O que tem em cada tela</a></li>
                    <li><a href="#lancar">Como lançar uma entrada ou despesa</a></li>
                    <li><a href="#encontrar">Como encontrar uma transação</a></li>
                    <li><a href="#exportar">Como exportar para planilha ou PDF</a></li>
                    <li><a href="#metas">Como definir metas de gasto</a></li>
                    <li><a href="#categorias">Categorias</a></li>
                    <li><a href="#cuidados">Cuidados com seus dados</a></li>
                </ol>
            </nav>

            <h2 id="telas">O que tem em cada tela</h2>
            <ul>
                <li><strong>Painel:</strong> saldo atual, entradas e despesas do mês, o resultado do mês, um gráfico dos últimos 12 meses e as 10 últimas transações.</li>
                <li><strong>Transações:</strong> a lista de tudo o que entrou e saiu, com filtros por período, tipo, categoria e busca.</li>
                <li><strong>Categorias:</strong> os grupos usados para organizar entradas e despesas.</li>
                <li><strong>Relatórios:</strong> totais de um período e de cada categoria, com exportação para planilha e impressão.</li>
                <li><strong>Metas:</strong> limite de gasto por mês para cada categoria de despesa.</li>
                <li><strong>Configurações:</strong> nome da empresa, saldo inicial e troca de senha.</li>
            </ul>

            <h2 id="lancar">Como lançar uma entrada ou despesa</h2>
            <ol>
                <li>Toque em <strong>Nova transação</strong> (no Painel ou em Transações).</li>
                <li>Escolha <strong>Entrada</strong> (dinheiro que entrou) ou <strong>Despesa</strong> (dinheiro que saiu).</li>
                <li>Informe a data, o valor e a categoria. A data não pode ser depois de hoje.</li>
                <li>Se quiser, escreva uma descrição curta. Exemplo: “Compra de farinha”.</li>
                <li>Toque em <strong>Salvar transação</strong>.</li>
            </ol>
            <p>Para corrigir um lançamento, abra-o na lista e toque em <strong>Editar</strong>. Para apagar, use <strong>Excluir transação</strong> no fim da tela de edição. A exclusão não pode ser desfeita.</p>

            <h2 id="encontrar">Como encontrar uma transação</h2>
            <p>Em <strong>Transações</strong>, use os atalhos “Este mês”, “Mês passado”, “Últimos 12 meses” ou “Este ano”, ou escolha as datas “De” e “Até”. Você também pode filtrar por tipo, por categoria e buscar uma palavra da descrição. Os totais acima da lista valem só para o que está filtrado.</p>

            <h2 id="exportar">Como exportar para planilha ou PDF</h2>
            <ol>
                <li>Abra <strong>Relatórios</strong> e escolha o período.</li>
                <li>Toque em <strong>Exportar CSV</strong> para baixar as transações do período. O arquivo abre no Excel e no Google Planilhas.</li>
                <li>Para PDF, toque em <strong>Imprimir</strong> (ou Ctrl+P no computador) e escolha “Salvar como PDF”.</li>
            </ol>
            <p>Dica: exporte o CSV de vez em quando e guarde uma cópia. É o seu backup.</p>

            <h2 id="metas">Como definir metas de gasto</h2>
            <p>Em <strong>Metas</strong>, escreva o limite mensal de cada categoria de despesa e toque em <strong>Salvar metas</strong>. A barra mostra quanto já foi gasto no mês:</p>
            <ul>
                <li><strong>Dentro do limite:</strong> gasto abaixo de <?= e($atencaoPct) ?>% do limite.</li>
                <li><strong>Atenção:</strong> gasto entre <?= e($atencaoPct) ?>% e 100% do limite.</li>
                <li><strong>Limite ultrapassado:</strong> gasto acima do limite.</li>
            </ul>
            <p>Para remover uma meta, apague o valor do limite e salve.</p>

            <h2 id="categorias">Categorias</h2>
            <p>Cada categoria é de entrada ou de despesa. Você pode criar, renomear e desativar categorias. Uma categoria que já tem transações não pode ser excluída: desative-a. Ela some da tela de nova transação, mas continua nos filtros e relatórios.</p>

            <h2 id="cuidados">Cuidados com seus dados</h2>
            <div class="aviso-cuidado">
                <p>Não escreva CPF, número de cartão, dados bancários de outras pessoas ou senhas na descrição das transações.</p>
                <p>Use uma senha só sua, com pelo menos 10 caracteres, e toque em <strong>Sair</strong> ao usar um computador de outra pessoa.</p>
            </div>
        </div>
