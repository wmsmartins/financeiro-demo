# Adaptação do sistema para um negócio

> **Versão do sistema:** 1.0.0 · **Atualizado em:** 14/12/2026
> **Situação:** RASCUNHO. O checklist foi montado a partir do código e passou por **um ensaio de adaptação feito por teste automatizado em ambiente local** (cliente fictício, layout B simulado com `php -S`): os 8 passos foram concluídos sem editar regra de negócio. **Nenhuma pessoa cronometrou o checklist.** Os tempos abaixo são **estimativas** (da equipe de testes), não medições humanas. A meta de 2 a 4 horas continua sendo uma expectativa a confirmar por um ensaio cronometrado feito por uma pessoa. Não verificados: HTTPS real, Apache real (`.htaccess`) e o pedido de senha sem eco no terminal.
> **Instalação para dados reais de um cliente: NÃO liberada** (revisão de segurança ainda sem liberação para esse uso). Este checklist serve ao ensaio e ao preparo, não autoriza colocar dados reais no ar.
> **Público:** quem adapta e instala o sistema para um negócio · **Divulgação:** público

Este checklist leva o sistema do estado "demonstração" ao de "instalação de um negócio". Ele cobre a **adaptação** (nome, cores, categorias, administrador). A instalação na hospedagem está em [instalacao-hospedagem.md](instalacao-hospedagem.md). Mudanças de regra de negócio, novas telas ou novos campos **não** fazem parte deste checklist: são trabalho de desenvolvimento à parte.

## Princípio

A adaptação deve mexer só em **configuração, categorias iniciais e variáveis de estilo (tokens de CSS)**, sem tocar na regra de negócio. Se algum item exigir editar PHP de regra ou JavaScript, pare e trate como mudança de escopo (e anote no registro do ensaio).

## Como usar no ensaio cronometrado

1. Quem ensaia só pode usar o `README.md` e os documentos da pasta `docs/`; dúvida resolvida por outra fonte vira anotação de lacuna na coluna "Observações".
2. Anote a hora de início e de fim de cada passo na tabela do final. O relógio **não para** durante espera por erro ou dúvida; anote a causa.
3. O ensaio usa um banco descartável e uma pasta de testes, com **nome, cores e categorias fictícios** de um negócio inventado. Nada real.
4. O ensaio de instalação simula o layout B (pasta da aplicação fora da raiz web) em ambiente local. Isso **não** equivale a hospedagem real.

**Pré-requisitos para começar** (não entram no tempo): PHP 8.1 ou superior com `pdo_mysql` e `mbstring`, MySQL/MariaDB local, um editor de texto, um navegador. Se o ambiente não estiver pronto, registre.

## Passos

**Tempo estimado total: cerca de 3 h 10 min** (faixa de 2 h 40 min a 3 h 45 min; no pior caso, perto de 4 h 15 min, se o passo 4 travar por erro de acesso ao banco, ver "Problemas comuns" em [instalacao-hospedagem.md](instalacao-hospedagem.md)). É **estimativa feita a partir do ensaio automatizado, não medição de uma pessoa**: o ensaio automatizado levou cerca de 6 minutos porque não navega em painel de hospedagem, gerenciador de arquivos nem phpMyAdmin. Dentro da meta de 2 a 4 h, mas com margem estreita; não prometa o prazo a ninguém antes de um ensaio cronometrado por uma pessoa. As estimativas por passo abaixo são as do ensaio (valor central).

### 1. Cópia separada e privada (estimativa: 10 a 15 min)

1. Crie uma **cópia dos arquivos em local privado** (repositório privado novo ou pasta própria do negócio). Nunca guarde dados ou ajustes de um negócio real num branch do repositório público.
2. **Como copiar:** baixe o projeto como arquivo compactado (ZIP) ou copie as pastas necessárias. **Não use `git clone` do repositório com o histórico**: o histórico traz junto a vitrine, o seed de demonstração e outros arquivos que não devem ir para o cliente. Se quiser versionar a cópia do negócio, inicie um repositório novo (`git init`) já com os arquivos limpos, sem o histórico antigo.
3. **Leve** para a cópia: `backend/`, `db/` (`migrations/`, `seeds/cliente/` e `README.md`), `docs/instalacao-hospedagem.md`, `docs/adaptacao-cliente.md`, `README.md` e `LICENSE`.
4. **Deixe de fora** da cópia do cliente: `vitrine/`; o seed de demonstração `db/seeds/0001_dados_demo.sql`; `testes/`; `frontend/prototipo/`; `backend/bin/gerar-vitrine.php` (só serve para gerar a vitrine); `backend/config/config.php`, se existir; e, se estiverem na sua cópia, os documentos internos do projeto original (planos, pareceres de segurança, relatórios de teste, lista de publicação). Se você usa a pasta `testes/` para outros fins, saiba que a suíte de demonstração depende do seed demo e **não roda** sem ele.
5. Anote onde a cópia está e quem tem acesso.

Conferir ao fim: a cópia existe e não contém `backend/config/config.php`, `vitrine/` nem `db/seeds/0001_dados_demo.sql`.

### 2. Identidade visual (tokens de CSS) (estimativa: 30 a 40 min)

1. Em `backend/public/assets/css/app.css`, no bloco `:root`, troque `--cor-marca` e as variáveis relacionadas: `--cor-marca-hover`, `--cor-marca-ativa`, `--cor-marca-suave`, `--cor-marca-texto` e `--cor-foco`.
2. **Como derivar as variações** a partir da `--cor-marca` nova:
   - `--cor-marca-hover`: a mesma cor, um pouco mais escura (cerca de 20% mais escura);
   - `--cor-marca-ativa`: ainda mais escura (cerca de 35% mais escura);
   - `--cor-marca-suave`: a mesma matiz, bem clara, usada como fundo do item de menu ativo (cerca de 90% de clareza);
   - `--cor-marca-texto`: o texto sobre a cor de marca; mantenha branco (`#ffffff`);
   - `--cor-foco`: normalmente igual à `--cor-marca`.

   Uma ferramenta de seletor de cor com controle de luminosidade (HSL) resolve; as porcentagens acima são um ponto de partida, não uma regra.
3. **Confira o contraste** com um verificador, por exemplo o verificador de contraste da WebAIM (webaim.org/resources/contrastchecker). O arquivo pede razão **mínima de 4,5:1** nestes pares: `--cor-marca` sobre branco; branco sobre `--cor-marca`; e `--cor-marca` sobre `--cor-marca-suave` (o texto do menu ativo). Verifique também `--cor-marca-hover` e `--cor-marca-ativa` com texto branco. Recuse cores claras demais.
4. **Evite** cor de marca parecida com o verde de entrada ou com o vermelho de despesa (por exemplo, tons de ferrugem ou de verde-folha): o cliente passa a confundir "marca" com "dinheiro entrou/saiu". Se a marca do negócio for verde ou vermelha, escolha um tom bem distante e confira nas telas Painel e Transações.
5. Mantenha `--cor-entrada` (verde) e `--cor-despesa` (vermelho): são a convenção de leitura das telas (o sinal "+"/"−" também aparece em texto).
6. **Ícone (favicon):** o arquivo `backend/public/assets/img/icone.svg` tem a cor antiga escrita fixa no atributo `fill` do retângulo de fundo. **Sempre troque esse `fill` pela cor de marca nova**, mesmo que o negócio não tenha logotipo; senão a aba do navegador continua com a cor do modelo. Esse arquivo é **só o favicon** (o ícone da aba). O símbolo que aparece no topo das telas **não** é esse arquivo: é a **inicial do nome da empresa**, e acompanha o nome que você digita em **Configurações**. Se houver logotipo próprio, substitua o arquivo por um SVG sem dados pessoais nos metadados.

Conferir ao fim: só o bloco `:root` (e o `fill` do ícone) foi alterado; razões de contraste anotadas.

### 3. Banco e categorias do negócio (estimativa: 30 a 40 min)

1. Use a base de instalação `db/seeds/cliente/0001_base_cliente.sql` e **não** o seed de demonstração. Ela cria só a configuração e as categorias base, **sem usuário, sem transações e sem metas**.
2. Antes de importar, ajuste a lista de categorias do arquivo às do negócio (nome único por tipo, entrada ou despesa) e o nome da empresa. Categorias também podem ser criadas depois, na tela **Categorias**.
3. Crie o banco e o usuário de banco restrito e importe `db/migrations/0001_criar_schema.sql` e depois a base do passo 1, conforme [instalacao-hospedagem.md](instalacao-hospedagem.md), seção 1 (inclusive os ajustes para banco já criado). Sem phpMyAdmin, a importação também pode ser feita pelo terminal, com o banco já criado e o cliente `mysql`: `mysql -u <usuario-administrador> -p --default-character-set=utf8mb4 <nome-do-banco> < db/migrations/0001_criar_schema.sql` e, depois, o mesmo comando com `db/seeds/cliente/0001_base_cliente.sql` (já sem o bloco de criação do banco e sem a linha `USE`, como na seção 1 do guia de instalação). Os exemplos de terminal do `db/README.md` são só da demonstração.
4. **Atenção ao usuário de banco:** crie o usuário para o **mesmo host que o `config.php` usa** (veja a seção "Usuários do banco" do [db/README.md](../db/README.md)). É o erro mais provável deste checklist.

Conferir ao fim: 6 tabelas criadas (`usuarios`, `configuracoes`, `categorias`, `transacoes`, `metas`, `tentativas_login`); tabela `usuarios` vazia; categorias do negócio presentes.

### 4. Instalação simulada (layout B) e configuração (estimativa: 45 a 60 min; mais 15 a 30 min se houver erro de acesso ao banco)

1. Siga a seção 3 de [instalacao-hospedagem.md](instalacao-hospedagem.md) (layout B), ou a seção 2 (layout A) se o ensaio escolher esse.
2. Crie `config.php` conforme a seção 4 do mesmo guia: `app.debug = false`, `https.exigir` e `https.host`, `sessao.pasta` e `app.error_log` **fora da raiz web**, `vitrine.ativa = false`, usuário de banco só com SELECT, INSERT, UPDATE e DELETE. Em ensaio local sem HTTPS real, registre que `https.exigir = true` não pôde ser exercitado.

3. As pastas `var/sessoes` (sessões) e `var/log` (log de erros) **são criadas pela própria aplicação** na primeira requisição; não precisa criá-las. Confira depois que o usuário do servidor web **consegue escrever** na pasta pai que você indicou em `sessao.pasta` e `app.error_log`; se não conseguir, a aplicação reclama de pasta de sessão ou de log (veja "Problemas comuns" no guia de instalação).

Conferir ao fim:

- `config/`, `src/` e `bin/` **não** entregam conteúdo pela web (critério detalhado na seção 3, passo 6, do guia de instalação);
- **a página de login abrir não basta**, porque ela abre mesmo com o banco quebrado. Prove a conexão com o banco de uma destas formas: (a) faça o login de verdade, depois do passo 5; ou (b) abra o arquivo de log de erros (`app.error_log`) depois de carregar a página de login e confirme que **não há** linhas de erro de banco, como `1045` (acesso negado).

### 5. Administrador (estimativa: 5 a 10 min)

1. Crie o administrador com `php bin/criar-admin.php --nome="..." --email=...` (senha pedida no terminal, duas vezes, sem eco). Sem terminal interativo (por exemplo, automação), o comando também aceita a senha por **entrada redirecionada** de um arquivo protegido, com uma linha só, que você apaga logo depois: `php bin/criar-admin.php --nome="..." --email=... < arquivo_com_a_senha`. O pedido sem eco no terminal **não foi verificado** em todos os terminais (por exemplo, Git Bash no Windows).
2. Defina a senha por um canal combinado com o responsável, **nunca** por e-mail ou mensagem em texto claro junto do endereço do sistema, e peça a troca no primeiro acesso, em **Configurações**.

Conferir ao fim: **o login funciona de fato** (isso também prova a conexão com o banco); `demo@example.com` **não existe** no banco.

### 6. Nome do negócio (estimativa: 5 min)

1. Entre em **Configurações** e preencha o nome da empresa (até 80 caracteres), o saldo inicial e a data do saldo inicial. O nome aparece no topo das telas internas e nos relatórios. **Limitação conhecida:** a tela de login mostra "Controle financeiro", não o nome da empresa. Se o negócio quiser o nome na tela de login, é pedido de ajuste de tela (passo 7), não parte do padrão.

Conferir ao fim: o nome novo aparece no Painel e na tela de Relatórios.

### 7. Ajustes pequenos de tela (estimativa: 5 a 15 min; só registrar)

1. Liste o que o negócio pediu além do padrão. Textos de rótulos e de ajuda cabem aqui; qualquer coisa que mude cálculo, campo, relatório ou permissão é **mudança de escopo**: registre, avalie e combine à parte. No ensaio, não implemente nada: só anote.

### 8. Verificação final (estimativa: 30 a 40 min)

1. Execute a verificação da seção 7 de [instalacao-hospedagem.md](instalacao-hospedagem.md), anotando o resultado de cada item (os que dependem de HTTPS ou hospedagem real ficam **NÃO VERIFICADO** no ensaio local).
2. Abra o Painel em tela larga e em 360 px e confira legibilidade com as cores novas.
3. Crie e exclua uma transação de teste; exporte um CSV e abra-o na planilha.

Conferir ao fim: todos os itens com resultado anotado; nenhum dado real usado.

### 9. Antes de entregar a um responsável (fora do tempo do ensaio; obrigatório antes de uso real)

- [ ] **Revisão de segurança da instalação**: uma instalação com dados reais deve passar por revisão própria (HTTPS real, cabeçalhos, `.htaccess` exercitado no servidor real, usuário de banco restrito, permissões de arquivo, backup do provedor). A aprovação dos testes do projeto original **não substitui** essa revisão e, hoje, a instalação em cliente **não está liberada**.
- [ ] **Teste de fumaça na hospedagem real**: entrar, criar e excluir uma transação, ver o painel, exportar um CSV e abri-lo na planilha do negócio, conferir que sessões e logs estão fora da raiz web.
- [ ] **Navegadores e celular**: abrir as telas principais no celular e no navegador que o responsável usa. O projeto original só foi testado no Chrome em emulação.
- [ ] **Guia curto de uso** para o responsável, em linguagem simples, incluindo: não lançar CPF, dados bancários de terceiros nem informação desnecessária na descrição; sair da conta em computador compartilhado; como exportar o CSV como cópia de segurança; a quem pedir ajuda.
- [ ] Combine por escrito quem faz **backup** (o do provedor mais o CSV periódico), por quanto tempo os dados são mantidos e como são devolvidos ou apagados no fim do trabalho.
- [ ] Explique ao responsável os limites desta versão: um único usuário, sem recuperação de senha por e-mail (a recuperação é pelo comando `redefinir-senha`), sem trilha de auditoria e exclusão definitiva de transações.
- [ ] Se o negócio tratar dados pessoais de terceiros nas descrições, registre quem é o responsável pelos dados e ajuste a orientação de uso.
- [ ] Os termos de uso da cópia entregue (licença de uso para o cliente) são definidos à parte; este documento não os contém.

## Quando o checklist não basta

Mais de um usuário ou perfis, várias contas bancárias, lançamentos futuros ou recorrentes, anexos, multiempresa, integrações: são mudanças de arquitetura e de segurança, não adaptação. Exigem novo planejamento e nova revisão de segurança.

## Registro do ensaio

Resultado esperado para passar: passos 1 a 8 concluídos em até 4 h, sem editar regra de negócio. Se passar de 4 h, o prazo não deve ser prometido a ninguém antes de nova avaliação. A coluna "Estimativa" é o valor central do ensaio automatizado (estimativa, não medição humana); a coluna "Tempo real" deve ser preenchida por quem cronometrar.

| Passo | Estimativa | Início | Fim | Tempo real | Observações (dúvidas, lacunas do guia, erros) |
|---|---|---|---|---|---|
| 1. Cópia separada | 10 a 15 min | | | | |
| 2. Identidade visual | 30 a 40 min | | | | |
| 3. Banco e categorias | 30 a 40 min | | | | |
| 4. Instalação simulada e configuração | 45 a 60 min | | | | |
| 5. Administrador | 5 a 10 min | | | | |
| 6. Nome do negócio | 5 min | | | | |
| 7. Ajustes (só registrar) | 5 a 15 min | | | | |
| 8. Verificação final | 30 a 40 min | | | | |
| **Total** | ≈ 3 h 10 min (faixa de 2 h 40 min a 3 h 45 min) | | | | |
