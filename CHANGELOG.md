# Changelog

Formato baseado em [Keep a Changelog](https://keepachangelog.com/pt-BR/1.1.0/); versionamento semântico.

## [Não lançado]

### Adicionado
- Gerador da vitrine (`backend/bin/gerar-vitrine.php`): avisa na saída de erro (`AVISO:`) quando a lista de padrões proibidos extras (`vitrine.padroes_proibidos_extras`) está vazia ou tem item inválido. Item inválido é descartado com aviso, sem abortar a geração. Validado pelo QA em 14/12/2026 (rodada R3, 661/661 no ambiente local).
- Script de testes `testes/qa/run_t3.sh`: aceita e valida a variável `VITRINE_EXTRAS_JSON` (lista JSON de expressões regulares válidas); entrada inválida interrompe o script e nada é copiado. Sem a variável, apenas avisa. Validado pelo QA (R3).

### Alterado
- Domínios e e-mails de exemplo trocados por `example.com` (domínio reservado) em `backend/config/config.example.php`, nos testes e em `docs/instalacao-hospedagem.md`. As duas primeiras partes foram validadas pelo QA (R3); a de `docs/instalacao-hospedagem.md` é só texto de documentação e **não passa por teste**.

### Corrigido
- Testes de ponta a ponta da vitrine (`testes/qa/e2e-vitrine.mjs`) deixavam processos do Chrome abertos no Windows; agora são encerrados ao final. Validado pelo QA (R3). Os outros scripts de Chrome (`testes/js/e2e-chrome.mjs`, `t7-chrome.mjs`, `t7_rodada2_chrome.mjs`) ainda têm o mesmo padrão: **PENDENTE**.

### Documentação (RASCUNHO)
- Aviso explícito de que a instalação para dados reais de um cliente **não está liberada**.
- Documentação de instalação (`docs/instalacao-hospedagem.md`) e de adaptação (`docs/adaptacao-cliente.md`) em rascunho: ainda sem ensaio em hospedagem real nem cronometragem.

## [1.0.0] - 2026-12-14

Primeira versão da demonstração. Validada em ambiente local (PHP 8.2, MariaDB 10.4, servidor embutido, Chrome). **Não verificado:** celular real, outros navegadores, Apache e `.htaccess`, MySQL 5.7/8, PHP 8.1, HTTPS real.

### Adicionado
- Login com um administrador, limite de tentativas, troca de senha e logout.
- Painel com saldo, entradas, despesas e resultado do mês, gráfico dos últimos 12 meses (com tabela equivalente) e últimas transações.
- Transações: criar, editar e excluir com confirmação; filtros por período, tipo, categoria e busca; paginação.
- Categorias: criar, renomear, ativar/desativar e excluir apenas sem uso.
- Relatórios por período e categoria, exportação em CSV e versão para impressão.
- Metas mensais de gasto por categoria, com estados em texto e navegação por mês.
- Configurações: nome da empresa, saldo inicial e troca de senha. Tela de ajuda.
- Comandos de terminal: `criar-admin`, `redefinir-senha` e `gerar-vitrine`.
- Banco: migration e dois seeds (demonstração fictícia e base para instalação real).
- Vitrine estática somente leitura gerada a partir da própria aplicação.
- Instalação em hospedagem compartilhada com raiz web fixa (layout B) por meio de `_raiz.php`.
- Documentação: README, instalação em hospedagem, adaptação para um negócio.

### Segurança
- Senhas com hash forte, sessões protegidas, proteção contra CSRF, consultas preparadas, saída escapada, política de conteúdo restritiva e neutralização de fórmulas na exportação CSV. Detalhes gerais no README.

### Limitações conhecidas
- Faixa de fuso aceita: fusos com deslocamento fora da faixa suportada pelo banco (ex.: `Pacific/Kiritimati`) fazem todas as páginas responderem com erro 500. Use fusos comuns, como `America/Sao_Paulo`.
- Usuário único, sem autenticação em dois fatores, sem recuperação de senha por e-mail, sem trilha de auditoria, exclusão definitiva de transações.
