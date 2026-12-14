# Instalação em hospedagem compartilhada

> **Versão do sistema:** 1.0.0 · **Atualizado em:** 14/12/2026
> **Situação:** RASCUNHO. Os passos abaixo foram escritos a partir do código e dos testes locais; **nenhum foi executado em hospedagem real, Apache ou cPanel**. Cada seção indica o que foi verificado e o que não foi.
> **Público:** quem instala o sistema (desenvolvedor ou técnico) · **Divulgação:** público
> **Instalação para dados reais de um cliente: NÃO liberada.** A revisão de segurança ainda não liberou esse uso (pendência registrada na equipe do projeto). O que vale hoje é a demonstração local com dados fictícios. Os passos de hospedagem abaixo são um roteiro a validar, não uma garantia.
> **E-mails e domínios dos exemplos** (`example.com`) são fictícios e reservados; troque pelos seus.

## Antes de começar

**Importante:** esta é uma aplicação financeira. Para dados reais, a instalação precisa de HTTPS, de PHP e banco com suporte de segurança do fabricante e de uma revisão de segurança própria da sua instalação (veja o fim de [adaptacao-cliente.md](adaptacao-cliente.md)). Este guia ensina a instalar; **não** certifica a segurança da sua hospedagem.

### Requisitos

| Item | Requisito | Situação dos testes |
|---|---|---|
| PHP | 8.1 ou superior, com `pdo_mysql` e `mbstring`. Para uso real, use uma versão que ainda receba correções de segurança (hoje, 8.3 ou superior; confira em php.net/supported-versions) | Testado só em 8.2.12. 8.1 **NÃO VERIFICADO** |
| Banco | MySQL 5.7+ ou MariaDB 10.3+, `utf8mb4` | Testado só em MariaDB 10.4.32. MySQL 5.7/8 e MariaDB 10.3 **NÃO VERIFICADOS** |
| Servidor web | Apache com `.htaccess` (`AllowOverride` habilitado) é o previsto | Apache **NÃO VERIFICADO** (os testes usaram `php -S`) |
| HTTPS | Obrigatório para dados reais | HTTPS real **NÃO VERIFICADO** (apenas simulado nos testes) |
| Terminal | Acesso a linha de comando PHP na hospedagem (SSH ou terminal do painel) para criar o administrador | Veja "Sem acesso a terminal" |
| Composer | **Não é necessário** | — |

### Dois layouts

| Layout | Quando usar | Resumo |
|---|---|---|
| **A** (preferido) | Você escolhe a "raiz do site" do domínio ou subdomínio | A raiz web aponta para `backend/public`. Nada mais muda |
| **B** | A raiz web é fixa (ex.: `public_html/`) e não pode ser mudada | O código fica **fora** da raiz web; só o conteúdo de `backend/public/` vai para a raiz web; um único arquivo (`_raiz.php`) é editado |
| ~~C~~ | Projeto inteiro dentro da raiz web, protegido só por `.htaccess` | **Não use.** Se o `.htaccess` for ignorado, o código e a configuração ficam acessíveis pela internet |

## 1. Banco de dados (vale para A e B)

Para uma instalação **real** use a base inicial (`db/seeds/cliente/0001_base_cliente.sql`), **nunca** o seed da demonstração (`db/seeds/0001_dados_demo.sql`), que cria o usuário público `demo@example.com`.

1. No painel da hospedagem, crie um banco (o provedor costuma pôr um prefixo, como `conta_financeiro`) e um usuário de banco com senha forte e gerada só para este sistema.
2. Dê ao usuário **somente** `SELECT, INSERT, UPDATE, DELETE` no banco (instruções e justificativa em [../db/README.md](../db/README.md), seção "Usuários do banco"). Se o provedor só permitir um usuário com todos os privilégios, registre isso como risco da instalação.
3. No phpMyAdmin (ou ferramenta do provedor), selecione o banco e importe, nesta ordem:
   1. `db/migrations/0001_criar_schema.sql`
   2. `db/seeds/cliente/0001_base_cliente.sql`

   Antes de importar, abra os dois arquivos e siga os avisos do cabeçalho e do `db/README.md` para hospedagem compartilhada: apague o bloco "criação do banco" da migration e a linha `USE ...;` do seed, porque o banco já foi criado pelo painel.
4. Esperado: 6 tabelas criadas (`usuarios`, `configuracoes`, `categorias`, `transacoes`, `metas`, `tentativas_login`) e a base de categorias do seed.

> **Situação:** a migration e o seed de demonstração foram importados com sucesso em MariaDB 10.4 local. O seed de cliente e o caminho "phpMyAdmin do provedor" estão **NÃO VERIFICADOS**.

> **Aviso:** os scripts não são reexecutáveis de propósito. Reimportar numa base com dados reais dá erro (e não altera nada), mas **não rode `DROP DATABASE` numa instalação com dados**. Faça backup antes de qualquer mudança no banco.

## 2. Layout A: raiz web aponta para `backend/public`

1. Envie a pasta `backend/` inteira para a hospedagem (por exemplo para `/home/<conta>/financeiro/backend/`). Não é preciso enviar `db/`, `testes/`, `docs/` nem `vitrine/`.
2. No painel, configure o domínio ou subdomínio para que a **raiz do documento** seja a pasta `.../financeiro/backend/public`.
3. Em `backend/config/`, copie `config.example.php` para `config.php` e edite (seção 4).
4. Não edite `backend/public/_raiz.php`.

> **Situação:** o layout A foi exercitado com `php -S -t backend/public`. Em Apache, **NÃO VERIFICADO**.

## 3. Layout B: raiz web fixa (ex.: `public_html/`)

Exemplo com a conta `<conta>` (troque pelo nome real da sua conta).

1. Crie a pasta da aplicação **fora** da raiz web: `/home/<conta>/financeiro/`.
2. Envie para ela o **conteúdo** de `backend/` **exceto** a pasta `public/`, de modo que fiquem `/home/<conta>/financeiro/src/`, `views/`, `config/` e `bin/` (e os arquivos `.htaccess` de `backend/` e de `bin/`).
3. Envie o **conteúdo** de `backend/public/` (páginas `.php`, `assets/`, `_raiz.php` e o arquivo oculto `.htaccess`) para `public_html/`. Ative "mostrar arquivos ocultos" no gerenciador de arquivos para não esquecer o `.htaccess`.
4. Edite **somente** `public_html/_raiz.php`: troque a linha

   ```php
   define('APP_RAIZ', dirname(__DIR__));
   ```

   por

   ```php
   define('APP_RAIZ', '/home/<conta>/financeiro');
   ```

   O caminho precisa ser o da pasta que contém `src/`, `views/`, `config/` e `bin/`.
5. Copie `/home/<conta>/financeiro/config/config.example.php` para `config.php` na mesma pasta e edite (seção 4).
6. Confira que `https://seu-dominio/config/config.php`, `https://seu-dominio/src/` e `https://seu-dominio/bin/` **não entregam conteúdo**. Como interpretar o resultado:
   - **Hospedagem real com Apache** (o previsto): o esperado é **403 ou 404**. Qualquer outra resposta, em especial **200 com conteúdo ou listagem de arquivos**, é **bloqueante**: **pare e não use o sistema**, o layout está errado.
   - **Simulação local** com `php -S` (que ignora o `.htaccess`): as pastas `config/`, `src/` e `bin/` podem responder **302 para a página de login**, porque o servidor cai no `index.php`; arquivos como `config/config.php` e `src/db.php` dão 404. O 302 para o login **é aceitável na simulação**, desde que nenhum conteúdo de arquivo apareça. Na hospedagem real, um 302 no lugar de 403/404 deve ser tratado como **suspeito**: confira por que o `.htaccess` não está valendo e **não libere o uso** antes de explicar.
   - O `php -S` também serve o `.htaccess` da raiz web como texto comum. Isso é limitação da simulação; o comportamento do `.htaccess` no Apache real **NÃO VERIFICADO**.

> **Situação:** o layout B foi simulado nos testes locais com `php -S` (pasta `public_html` copiada, `_raiz.php` apontando para a pasta da aplicação) e funcionou. Numa hospedagem real, **NÃO VERIFICADO**.

## 4. Configuração (`config/config.php`)

O arquivo `config.php` **nunca** vai para o repositório. Coloque nele uma senha de banco gerada para esta instalação (o valor de exemplo abaixo é falso).

| Chave | Obrigatória para uso real | Exemplo fictício | Descrição |
|---|---|---|---|
| `db.host`, `db.porta`, `db.nome`, `db.usuario`, `db.senha` | Sim | `localhost`, `3306`, `conta_financeiro`, `conta_app`, `troque-esta-senha` | Conexão com o banco. `usuario` com apenas SELECT/INSERT/UPDATE/DELETE. O usuário de banco precisa existir **para o host que você escreve em `db.host`**: o `config.example.php` traz `127.0.0.1`, e um usuário criado só para `'localhost'` não é aceito nessa conexão em servidor com `skip-name-resolve` (erro 1045). Use o mesmo nome nos dois lugares ou crie o usuário para os dois hosts (veja [../db/README.md](../db/README.md)) |
| `app.debug` | Sim (`false`) | `false` | `true` só em desenvolvimento |
| `app.fuso` | Não | `America/Sao_Paulo` | Fuso usado para "hoje" e "mês atual". Fusos com deslocamento fora da faixa aceita pelo banco (como `Pacific/Kiritimati`) derrubam o sistema com erro 500: use fusos de offset comum |
| `app.error_log` | Sim | `/home/<conta>/financeiro/var/log/php-error.log` | Caminho **absoluto, fora da raiz web**, para o log de erros do PHP |
| `sessao.pasta` | Sim | `/home/<conta>/financeiro/var/sessoes` | Pasta das sessões, **fora da raiz web** (permissão 700). O sistema recusa caminho dentro da raiz web |
| `sessao.inatividade_min` / `sessao.absoluta_h` | Não | `30` / `8` | Expiração por inatividade e duração máxima |
| `https.exigir` | **Sim (`true`)** | `true` | Redireciona HTTP para HTTPS, cookie `Secure` e HSTS |
| `https.host` | Sim, se `https.exigir` | `financeiro.example.com` | Domínio canônico do redirecionamento |
| `https.hsts_max_age` | Não | `300` | Comece curto e aumente depois de confirmar o HTTPS |
| `rede.proxies_confiaveis` | Só com CDN/proxy | `[]` | Lista de IPs de proxies reversos confiáveis |
| `login.max_tentativas` / `login.janela_min` | Não | `5` / `15` | Veja "Bloqueio por tentativas de login" |
| `metas.atencao_pct` | Não | `80` | Percentual a partir do qual a meta fica em "Atenção" |
| `csv.max_linhas` | Não | `20000` | Máximo de linhas por exportação |
| `lista.por_pagina` | Não | `20` | Itens por página |
| `vitrine.ativa` | Sim (`false`) | `false` | Só liga a faixa de demonstração usada na geração da vitrine. **Nunca** ligue numa instalação real |

As pastas de `sessao.pasta` e de `app.error_log` (por exemplo `var/sessoes` e `var/log`) **são criadas pela aplicação** na primeira requisição, com permissão 700, se a pasta pai permitir escrita; não precisa criá-las à mão. Se a pasta pai não for gravável pelo servidor web, a criação falha (veja "Problemas comuns").

Dê ao arquivo permissão restrita (600 ou 640). Os valores de banco do `config.example.php` (usuário `root` sem senha) são o padrão de um XAMPP local e **não** servem para hospedagem.

## 5. Criar o administrador

Não existe tela de cadastro. Pelo terminal da hospedagem, dentro da pasta da aplicação (layout A: `.../backend`; layout B: `/home/<conta>/financeiro`):

```
php bin/criar-admin.php --nome="Nome do Responsável" --email=responsavel@example.com
```

Esperado: o comando mostra o banco de destino e pede a senha **duas vezes, sem eco** (nada aparece enquanto você digita). Mínimo de 10 caracteres; senhas óbvias são recusadas. A senha nunca é aceita como argumento. O comando recusa se já existir um administrador e recusa o e-mail do usuário de demonstração.

Sem terminal interativo, a senha pode vir por **entrada redirecionada** de um arquivo protegido com a senha em uma linha (`php bin/criar-admin.php --nome=... --email=... < arquivo_com_a_senha`); apague o arquivo logo depois. Esse caminho foi exercitado em ensaio local; o pedido sem eco no terminal **NÃO VERIFICADO** (por exemplo, em Git Bash no Windows).

Depois, abra o sistema no navegador e entre com o e-mail e a senha criados. Combine com o responsável um canal seguro para a entrega da senha inicial e peça que a troque em "Configurações".

> **Situação:** `criar-admin` foi verificado nos testes automatizados locais (CLI). Execução em hospedagem real: **NÃO VERIFICADO**.

### Sem acesso a terminal

Se a hospedagem não oferece terminal PHP, **não há caminho verificado** para criar o administrador nem para redefinir a senha. Não improvise inserindo um hash manualmente sem validar o procedimento. Lacuna registrada: escolha uma hospedagem com SSH/terminal ou defina um procedimento alternativo e valide-o antes de usar em produção.

## 6. Bloqueio do administrador por tentativas de login

> **Aviso (risco conhecido):** o sistema tem **um único** administrador exposto à internet. Quem repetir tentativas de login com o e-mail dele (ou a partir de um IP) consegue **mantê-lo bloqueado**. O bloqueio é temporário, mas pode atrapalhar o uso. O risco foi aceito para esta versão e deve ser conhecido por quem opera o sistema.

**Como funciona** (valores padrão do `config.php`): depois de `login.max_tentativas` (5) falhas dentro de `login.janela_min` (15 minutos), por e-mail ou por IP, o login responde "Muitas tentativas de login. Aguarde N minutos e tente novamente." mesmo que a senha esteja certa. A troca de senha em "Configurações" também conta tentativas quando a senha atual é digitada errada. A mensagem é a mesma para e-mail que existe e que não existe.

**Como destravar:**

1. **Esperar** a janela passar (o bloqueio expira sozinho).
2. **Pela linha de comando**, na pasta da aplicação:

   ```
   php bin/redefinir-senha.php --email=responsavel@example.com
   ```

   Esperado: o comando pede a nova senha (duas vezes, sem eco) e informa "Senha redefinida. Todas as sessões abertas foram encerradas e o login foi desbloqueado." **Atenção:** isso **troca a senha** e **encerra todas as sessões abertas** em qualquer aparelho. Avise o responsável da nova senha por canal seguro.

> **Situação:** o comportamento do bloqueio e o comando `redefinir-senha` (apaga as tentativas do e-mail e encerra as sessões) foram verificados nos testes automatizados locais. Execução em hospedagem real: **NÃO VERIFICADO**.

Se o bloqueio se repetir sem motivo (suspeita de abuso), aumente `login.janela_min`/reduza `login.max_tentativas` com cuidado, restrinja o acesso por IP no provedor, se possível, e avise o responsável pela segurança da instalação.

## 7. Verificação depois de instalar

Execute e anote o resultado de cada item (nada aqui foi executado em hospedagem real):

1. A página de login abre em `https://` e o navegador mostra o cadeado. (Abrir a página **não prova** a conexão com o banco: ela abre mesmo com o banco quebrado. A prova é o item 3.)
2. `http://` redireciona para `https://` (com `https.exigir = true`).
3. Entrar com o administrador, abrir Painel, Transações e Configurações. Se o login falhar com a senha certa, ou a tela de erro aparecer, confira o log de erros (`app.error_log`) antes de qualquer outra coisa.
4. Criar uma transação de teste e excluí-la.
5. `https://seu-dominio/config/config.php`, `.../src/`, `.../bin/` e qualquer `.sql` **não entregam conteúdo** (na hospedagem real: 403 ou 404; veja a seção 3, passo 6).
6. Os arquivos de sessão e o log de erros estão nas pastas **fora** da raiz web configuradas.
7. Exportar um CSV e abrir no Excel ou no LibreOffice.

## 8. Backup

O sistema não faz backup. Use o backup do provedor para o banco **e** peça ao responsável que exporte o CSV de relatórios periodicamente. Nunca deixe backups dentro da raiz web. O procedimento de restauração **não foi testado**.

## Problemas comuns

| Sintoma | Causa provável | O que fazer |
|---|---|---|
| Tela com "erro" genérico em todas as páginas | Falha de configuração ou de conexão com o banco | Veja o log de erros configurado em `app.error_log`; confira `db.*` em `config.php` |
| "Arquivo config/config.php não encontrado" no terminal | `config.php` não foi criado ou o `APP_RAIZ` aponta para a pasta errada | Confira a seção 4 e, no layout B, a seção 3, passo 4 |
| Erro 500 em todas as páginas após mudar `app.fuso` | Fuso com deslocamento não aceito pelo banco | Volte a `America/Sao_Paulo` |
| A página de login abre, mas o login falha ou dá erro; o log de erros mostra `1045` (acesso negado, `Access denied for user`) | O usuário de banco não existe para o **host** que o `config.php` usa. Exemplo: usuário criado só como `'usuario'@'localhost'` e `db.host = 127.0.0.1` (acontece em servidor com `skip-name-resolve`) | Crie o usuário também para o host da conexão (com os mesmos 4 privilégios), ou mude `db.host` para o mesmo host do usuário. Confira também usuário, senha e nome do banco (o provedor costuma pôr prefixo) |
| Aviso de pasta de sessão ou de log "dentro da raiz web" | `sessao.pasta` ou `app.error_log` dentro de `public_html` | Aponte para uma pasta fora da raiz web |
