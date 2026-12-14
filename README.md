# Financeiro Demo

Sistema de controle financeiro simples para pequenos negócios e autônomos: registra entradas e despesas, mostra o saldo, o resultado do mês e o gráfico dos últimos 12 meses, acompanha metas de gasto por categoria e exporta relatórios em CSV. Escrito em **PHP + MySQL/MariaDB**, sem framework e sem Composer, pensado para rodar em **hospedagem compartilhada** barata.

> **Versão:** 1.0.0 · **Atualizado em:** 14/12/2026 · **Licença:** MIT

## Aviso: demonstração com dados fictícios

Tudo o que este repositório mostra (empresa "Doceria Exemplo", lançamentos, categorias, metas, usuário demo) é **inventado**. A vitrine online é uma **página estática somente leitura**: nenhum botão envia dados a lugar nenhum.

**Não use a demonstração com dados reais.** Não digite CPF, dados bancários nem informação de clientes em nenhuma instalação de demonstração. 

> **Situação da instalação para uso real: NÃO liberada.** Este projeto é uma demonstração e um modelo. A instalação com dados reais de um negócio ainda não passou pela revisão de segurança necessária nem foi testada em hospedagem real. Os documentos [docs/instalacao-hospedagem.md](docs/instalacao-hospedagem.md) e [docs/adaptacao-cliente.md](docs/adaptacao-cliente.md) são **rascunhos** e não prometem esse uso.

## Demo

Vitrine somente leitura (navegue pelas telas, sem login): https://wmsmartins.github.io/financeiro-demo/

## Telas

| Painel (desktop) | Painel (celular, 360 px) |
|---|---|
| ![Painel com saldo, entradas, despesas, resultado, gráfico de 12 meses e últimas transações](docs/img/painel.png) | ![Painel no celular, com cartões empilhados e botão Menu](docs/img/painel-celular.png) |

| Transações | Metas de gasto | Relatórios |
|---|---|---|
| ![Lista de transações com filtros por período, tipo, categoria e busca](docs/img/transacoes.png) | ![Metas por categoria com barra de uso e estado em texto](docs/img/metas.png) | ![Relatório com totais por categoria e botões Exportar CSV e Imprimir](docs/img/relatorios.png) |

## Funcionalidades

- **Painel:** saldo atual, entradas, despesas e resultado do mês, gráfico de barras dos últimos 12 meses (com tabela equivalente) e as 10 últimas transações.
- **Transações:** criar, editar e excluir (com confirmação); filtro por período (atalhos "Este mês", "Mês passado", "Últimos 12 meses", "Este ano"), tipo, categoria e busca na descrição; paginação.
- **Categorias:** criar, renomear, ativar/desativar; só é possível excluir categoria sem transações.
- **Relatórios:** totais por período e por categoria com percentual, exportação em **CSV** (abre direto no Excel e no LibreOffice, com acentos) e versão para **impressão/PDF**.
- **Metas de gasto:** limite mensal por categoria de despesa, com barra e estado em texto ("Dentro do limite", "Atenção" a partir de 80%, "Limite ultrapassado"); navegação por mês.
- **Configurações:** nome da empresa, saldo inicial e troca de senha.
- **Ajuda:** guia curto dentro do sistema.
- **Responsivo** a partir de 360 px, sem CDN, sem fontes ou bibliotecas externas; o menu e as tabelas continuam utilizáveis sem JavaScript.
- **Linha de comando** para criar o administrador e redefinir a senha (não existe tela pública de cadastro).

Fora do escopo desta versão: mais de um usuário ou perfis, recuperação de senha por e-mail, contas bancárias e conciliação, lançamentos futuros e recorrentes, anexos, integração bancária, multiempresa, API JSON.

## Como funciona (arquitetura)

- **PHP 8.1 ou superior**, extensões `pdo_mysql` e `mbstring`; **sem Composer** para rodar.
- **MySQL 5.7+ / MariaDB 10.3+** com `utf8mb4`. Dinheiro em `DECIMAL(12,2)`, nunca em ponto flutuante; as somas são feitas no SQL.
- Uma página por tela em `backend/public/`, um núcleo comum em `backend/src/` (sessão, CSRF, banco, validação, formatação pt-BR) e telas em `backend/views/`.
- Só a pasta `backend/public/` é servida pela web. O arquivo `backend/public/_raiz.php` é o único que aponta para a pasta da aplicação, o que permite instalar em hospedagem com raiz web fixa (veja os layouts A e B na documentação de instalação).
- O gráfico é um **SVG desenhado por JavaScript próprio**, lendo um bloco JSON da página.
- A **vitrine** é gerada pela própria aplicação (`backend/bin/gerar-vitrine.php`) a partir do seed fictício, por isso sempre reflete as telas reais.

## Segurança aplicada

Resumo dos controles implementados. É uma lista do que o código faz, **não é certificação nem promessa de conformidade** com LGPD, ASVS ou qualquer norma.

- **Senhas:** hash Argon2id (ou bcrypt quando Argon2 não existe), mínimo de 10 caracteres, recusa de senhas óbvias; mensagens de login genéricas.
- **Limite de tentativas de login** por e-mail e por IP, com bloqueio temporário.
- **Sessão:** cookie `HttpOnly`, `SameSite=Lax` e `Secure` com HTTPS; regenerada no login e na troca de senha; expira por inatividade e por duração máxima; a troca de senha encerra as outras sessões.
- **CSRF** em todo envio de formulário, inclusive login e logout; exclusão só por POST.
- **Injeção de SQL:** consultas preparadas; `LIKE` com caracteres especiais escapados.
- **XSS:** toda saída escapada; CSP restritiva (`default-src 'self'`, sem script ou estilo inline), mais `X-Frame-Options`, `nosniff`, `Referrer-Policy` e `Permissions-Policy`.
- **CSV seguro:** textos que começam com `=`, `+`, `-`, `@` (inclusive após espaços) saem neutralizados para não virarem fórmula na planilha.
- **Redirecionamentos** só para caminhos internos; sem cadastro público nem instalador web.
- **Configuração e logs fora da raiz web:** `config.php` fora do repositório; opções para pasta de sessões e log de erros fora da raiz web; erros técnicos só no log, com mensagem genérica na tela.
- **Defesa em profundidade com `.htaccess`** (negar acesso a tudo fora de `public/`) — **veja a limitação na seção de testes**.
- **Banco:** usuário de execução com apenas SELECT, INSERT, UPDATE e DELETE (instruções em `db/README.md`); regras críticas validadas na aplicação, com FKs e CHECKs como segunda barreira.
- **Vitrine estática** sem token, sessão, caminho de servidor, e-mail ou formulário que envie dados (`form-action 'none'`).

Limitações conhecidas por projeto: um único usuário administrador, sem autenticação em dois fatores, sem recuperação de senha por e-mail, sem trilha de auditoria e exclusão física de transações. Uma instalação com dados reais exige revisão de segurança própria e HTTPS (veja [docs/adaptacao-cliente.md](docs/adaptacao-cliente.md)).

## O que foi testado (e o que não foi)

Resultado mais recente: suíte automatizada com 661 verificações passando (rodada de 14/12/2026), com parecer **aprovado com ressalvas**, limitado ao ambiente local e à demonstração.

**Validado em ambiente local** (Windows, PHP 8.2.12 CLI, MariaDB 10.4.32, servidor embutido `php -S`, Chrome): cálculos do painel, relatórios e metas conferidos contra consultas SQL independentes; formatos de valor e data; filtros e paginação; CSV aberto no Excel 16 e no LibreOffice 24.8 sem células com fórmula; controles de segurança da lista acima; responsividade em 360, 768 e 1280 px com e sem JavaScript; teclado e árvore de acessibilidade no Chrome; impressão em PDF; vitrine estática (nenhum formulário envia).

**Não verificado:**

- celular real (Android e iOS) e outros navegadores além do Chrome (roteiro de teclado e de celular **pendente**);
- Apache real e o comportamento dos arquivos `.htaccess` (os testes usaram `php -S`, que os ignora);
- MySQL 5.7, MySQL 8 e MariaDB 10.3 (só MariaDB 10.4 foi usado); PHP 8.1 (só 8.2);
- HTTPS real (certificado, cookie `Secure`, HSTS), leitor de tela real e hospedagem compartilhada real.

A acessibilidade é de nível básico (rótulos, foco, contraste, estados em texto, gráfico com tabela); **não há declaração de conformidade** com WCAG ou eMAG.

## Instalação resumida

Detalhes e os dois layouts de hospedagem em [docs/instalacao-hospedagem.md](docs/instalacao-hospedagem.md). Rodando localmente para conhecer (PHP 8.1+ e MariaDB/MySQL instalados):

1. Crie o banco e importe a estrutura e os dados fictícios (veja [db/README.md](db/README.md)): `db/migrations/0001_criar_schema.sql` e depois `db/seeds/0001_dados_demo.sql`.
2. Copie `backend/config/config.example.php` para `backend/config/config.php` e ajuste os dados de conexão (o exemplo traz o padrão do XAMPP local).
3. Dentro da pasta `backend`, suba o servidor embutido: `php -S 127.0.0.1:8080 -t public`
4. Abra `http://127.0.0.1:8080/` e entre com o usuário público de demonstração `demo@example.com` e a senha `demo123456` (só existe no seed demo; **nunca** use em instalação real).

> Situação dos comandos acima: o servidor embutido, a migration e o seed foram executados nos testes locais; a sequência exata deste resumo, escrita como passo a passo, **não foi reexecutada de ponta a ponta por um terceiro** (o ensaio de instalação pelo README está pendente).

## Estrutura de pastas

```
backend/
  bin/            comandos de terminal: criar-admin.php, redefinir-senha.php, gerar-vitrine.php
  config/         config.example.php (copie para config.php, que não é versionado)
  public/         única pasta servida pela web (páginas, CSS, JS, ícone, _raiz.php)
  src/            núcleo e repositórios (banco, sessão, CSRF, validação, indicadores)
  views/          telas (HTML + PHP)
db/
  migrations/     criação do banco e das tabelas
  seeds/          dados fictícios da demo e base para instalação real (seeds/cliente/)
frontend/prototipo/   protótipos HTML estáticos das telas
vitrine/          vitrine estática gerada (é o que vai para o GitHub Pages)
testes/           suítes automatizadas (PHP, Node)
docs/             instalação, adaptação e imagens
```

## Perfis de acesso

Existe **um único perfil**: o administrador da empresa, criado por linha de comando. Todas as telas, inclusive a exportação de CSV, exigem login.

## Documentação

- [docs/instalacao-hospedagem.md](docs/instalacao-hospedagem.md): instalação em hospedagem compartilhada (layouts A e B), configuração, administrador e bloqueio por tentativas. **Rascunho; uso real não liberado.**
- [docs/adaptacao-cliente.md](docs/adaptacao-cliente.md): checklist para adaptar o sistema a um negócio. **Rascunho.** Passou por um ensaio automatizado local (sem pessoa cronometrando); estimativa de cerca de 3 h 10 min, a confirmar por ensaio humano.
- [db/README.md](db/README.md): banco de dados, dicionário de dados, seeds e usuário de banco.
- [CHANGELOG.md](CHANGELOG.md)

## Licença

[MIT](LICENSE) © 2026 Wagner Martins.
