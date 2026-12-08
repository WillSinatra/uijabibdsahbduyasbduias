# Sistema Triangular — Gestão de Lojas

Aplicação web em PHP 8 para administrar uma Loja: cadastro, oficialidade, sessões e presença, tesouraria, hospitalaria, secretaria, biblioteca e eleições, com permissões por grau e por cargo.

## Requisitos
- PHP 8.1 ou superior com `pdo_sqlite` (ou `pdo_mysql` se você usa MySQL)
- Nada mais: sem Composer, sem frameworks, sem Node.

## Rodar na sua máquina
O repositório já traz o banco de demonstração (`data/acacia.sqlite`) com uma Loja fictícia completa: 45 Irmãos, cargos, sessões com presença, mensalidades e pagamentos, Tesouro, inventário, eventos, documentos, admissões, correspondência e uma eleição aberta. Basta subir o servidor:
```bash
php -S localhost:8000 -t public public/index.php
```
Abra http://localhost:8000 (o PHP precisa da extensão `pdo_sqlite` ativada).

### Logins demo

| Papel | E-mail | Senha | Irmão |
|---|---|---|---|
| Administrador (acesso total) | `admin@acacia.local` | `admin1234` | — |
| Venerável Mestre | `venerable@ejemplo.com` | `demo1234` | Acosta (Mestre) |
| Tesoureiro | `tesorero@ejemplo.com` | `demo1234` | Fernández (Mestre) |
| Secretário | `secretario@ejemplo.com` | `demo1234` | Escobar (Mestre) |
| Companheiro | `companero@ejemplo.com` | `demo1234` | Peralta (Companheiro) |
| Aprendiz | `aprendiz@ejemplo.com` | `demo1234` | Castro (Aprendiz) |

Cada login mostra o sistema com as permissões daquele grau e cargo. **Estas senhas são públicas:** em produção, instale com `--sin-demo` ou troque a senha do admin e apague os usuários demo.

Para recriar a demonstração do zero (datas relativas a hoje): `php bin/install.php --reset`.

Opções do instalador: `--sin-demo` (banco vazio, só admin e estrutura) e `--reset` (apaga o SQLite e reinstala).
Se você não rodar o instalador, a instalação com demo é feita sozinha na primeira vez que abrir o app.

### Atualizar um banco que estava em espanhol
A partir do esquema v30 o sistema está em português do Brasil. Ao abrir o app (ou rodar `php bin/tareas.php`), a migração v30 converte sozinha os valores guardados no banco: cargos, catálogos (tipos de sessão, categorias, situações), status de chamados, situações de admissão e filiação, sindicâncias e votações, entre outros. Se preferir começar do zero com os dados de demonstração em português: `php bin/install.php --reset`.

## Publicar a demonstração na web (Render, grátis)
O repositório traz `Dockerfile` e `render.yaml`. No [Render](https://render.com): **New → Blueprint**, escolha este repositório e confirme. Em poucos minutos o site fica em `https://sistema-triangular.onrender.com` (ou o nome que o Render atribuir), já com o banco e os logins demo.

- No plano gratuito o serviço dorme após 15 minutos sem visitas: o primeiro acesso depois disso demora uns 30–50 segundos.
- O disco não é permanente: a cada deploy ou reinício a demonstração volta ao estado do repositório (o que é bom para uma demo pública).
- Cada `git push` na `main` publica de novo sozinho.

Com Docker em qualquer servidor: `docker build -t triangular . && docker run -p 8080:8080 triangular` → http://localhost:8080

## Produção (Apache/Nginx)
- Aponte o *document root* para `public/` (o resto do projeto fica fora da web).
- Apache: `public/.htaccess` já redireciona tudo para `index.php` (requer `mod_rewrite`).
- Nginx: `try_files $uri /index.php?$query_string;`
- Dê permissão de escrita a `data/` (banco SQLite, arquivos anexos em `data/privado/`, travas das tarefas). Desde a 1.8.0 o app não escreve em `public/`.
- Nginx: acrescente também `location ^~ /uploads/ { try_files /index.php?$query_string =404; }` para que os links antigos para arquivos passem pelo app (o Apache já faz isso com `public/.htaccess`).
- Se o app fica em uma subpasta, configure `base_url` em `config.php` (ex. `/loja`).
- Troque a senha do admin assim que entrar e apague os usuários demo (ou instale com `--sin-demo`).
- O logo da Loja é o único arquivo público (`GET /logo`, só JPG, PNG, GIF ou WEBP): aparece na tela de acesso. Todo o resto exige sessão e permissão.

### Antes do primeiro acesso ao atualizar para a 1.8.0
1. **Faça um backup** do banco e de `public/uploads/` (ver «Backup»).
2. Rode `php bin/tareas.php --migrar-archivos` no console. Ele aplica as migrações e move os arquivos de `public/uploads/` para `data/privado/` (copia, verifica e só depois apaga). Informa quantos moveu e quantos faltam; o detalhe dos que faltam fica em Sistema → Registro técnico.
3. Só depois abra o app no navegador. Se você pular o passo 2, a migração roda mesmo assim na primeira requisição, mas fazê-la antes evita que essa primeira requisição demore e permite ver o resultado.

## MySQL
Crie o banco vazio e defina variáveis de ambiente (ou edite `config.php`):
```bash
DB_DRIVER=mysql DB_HOST=127.0.0.1 DB_NAME=acacia DB_USER=usuario DB_PASS=senha php bin/install.php --sin-demo
```

## E-mail de saída (SMTP)
Sem configuração, os e-mails saem com a função `mail()` do PHP (sendmail ou o SMTP do `php.ini`). Para usar um servidor SMTP, defina variáveis de ambiente (ou edite o bloco `smtp` de `config.php`):

| Variável | O que é | Padrão |
|---|---|---|
| `SMTP_HOST` | Servidor (sem isto usa-se `mail()`) | — |
| `SMTP_PORT` | Porta | `587` |
| `SMTP_CIFRADO` | `tls` (STARTTLS, porta 587), `ssl` (porta 465) ou `ninguno` | `tls` |
| `SMTP_USUARIO` / `SMTP_CLAVE` | Usuário e senha (AUTH LOGIN). Sem usuário não há autenticação | — |
| `SMTP_REMITENTE` | Endereço do remetente | o da Configuração, ou `no-responder@<domínio>` |
| `SMTP_VERIFICAR` | `0` para aceitar certificados autoassinados (só testes) | verifica |

O cliente SMTP é escrito em PHP puro (sem bibliotecas): EHLO, STARTTLS (TLS 1.2 ou 1.3) ou SSL, AUTH LOGIN, MAIL FROM, RCPT TO e DATA. A senha nunca é guardada no banco nem mostrada na tela: Sistema → Configuração → E-mail mostra só «Envio por: SMTP (servidor)» ou «mail()», e o botão **Enviar teste**.

Status de cada envio (Sistema → Envios): *aceito pelo servidor* (o servidor o recebeu; não garante que chegue à caixa de entrada), *falhou* (com o motivo) e *marcado como devolvido* (à mão: as devoluções chegam à caixa do remetente, o sistema não as detecta sozinho).

## Tarefas agendadas e fila de envios
Os envios em massa (lembretes, avisos, aniversários) são guardados em uma fila e saem de 20 em 20, com novas tentativas após 1, 5 e 15 minutos; depois da quarta tentativa com falha ficam como *com falha*. Agende `bin/tareas.php` a cada 5 minutos:
```
*/5 * * * * php /caminho/para/acacia/bin/tareas.php --silencioso
```
Cada execução processa a fila (até 4 minutos) e, uma vez por dia, as tarefas diárias (mensagens de aniversário, limpeza de anexos temporários e de reservas de edição, remoção de textos de envios com mais de 30 dias). Roda sob uma trava de arquivo (`flock` em `data/bloqueos/`): se a anterior não terminou, a nova sai sem fazer nada. Opções: `--forzar` (repete hoje as tarefas diárias), `--migrar-archivos`, `--logia=<chave>`.

**Como verificar que roda:** Sistema → Registro técnico mostra o cartão *Fila de envios* com «O cron está ativo: rodou pela última vez…» (ou o aviso de que não roda) e o último processamento da fila; cada tarefa diária deixa uma entrada com seu resultado. Você também pode executá-lo à mão: `php bin/tareas.php` informa o que fez.

**Sem cron** o app funciona do mesmo jeito: ao final de qualquer requisição, depois de entregar a resposta (com `fastcgi_finish_request()` no PHP-FPM; em outros servidores, fechando a conexão), processa a fila por no máximo 10 segundos e roda as tarefas do dia na primeira vez.

## Várias Lojas
Uma instalação pode atender várias Lojas, cada uma com seu próprio banco e sua própria pasta de arquivos (nada de uma é visto a partir de outra). Em `config.php`:
```php
'logias' => [
    'principal' => ['nombre' => 'Acacia N.º 000'],               // a primeira usa o banco de 'db'
    'aurora'    => ['nombre' => 'Aurora N.º 12'],                // data/logias/aurora.sqlite
    'centro'    => ['nombre' => 'Centro N.º 7', 'db' => ['driver' => 'mysql', 'name' => 'centro']],
],
```
Instale cada uma com `php bin/install.php --logia=aurora`. No acesso se escolhe a Loja; quem tem uma conta ativa com o mesmo e-mail em outra Loja a troca pela barra superior (`POST /cambiar-logia`; fica na Auditoria das duas). Se a conta de destino usa autenticação em dois fatores, a sessão precisa ter entrado com o código. O e-mail precisa estar **verificado nas duas contas**: se um administrador altera o e-mail de um usuário (ou o cria), ele fica não verificado até que o titular o confirme com o link que pede em Meu perfil → E-mail de segurança. Assim, o administrador de uma Loja não pode colocar em uma conta sua o e-mail de alguém de outra Loja para entrar nela.

**Telegram com várias Lojas:** cada Loja tem seu bot, seu endereço de webhook (`/telegram/webhook?logia=<chave>`) e seu próprio `secret_token`, que é gerado ao tocar em *Conectar com o Telegram* e que o Telegram envia no cabeçalho `X-Telegram-Bot-Api-Secret-Token`. Sem o token dessa Loja, a resposta é 403. `bin/tareas.php` sem `--logia` processa todas, uma por processo.

## Águia Bicéfala (assistente)
O ícone da águia na barra superior abre o assistente: aparece a coroa sobre as duas cabeças, a águia voa até o cabeçalho do painel e o painel se abre a partir dela; com `prefers-reduced-motion` não há animações. A imagem da águia é o brasão do Império da Áustria de 1815, estampa de Hugo Gerard Ströhl (*Wappenrolle Österreich-Ungarns*), em domínio público (Wikimedia Commons). Está guardada em `public/assets/aguila-capas.png`, separada em camadas (corpo, asas, cabeças e coroa) para animá-las; não é carregada de nenhum serviço externo. Sem IA funciona sempre: ajuda da tela atual (Guia de uso), busca no guia e uma lista fechada de consultas (`aguila_consultas()` em `src/aguila.php`) que leem o banco com as permissões do usuário. As conversas são guardadas por usuário (`aguila_conversaciones`, `aguila_mensajes`) e apagadas após 180 dias pelas tarefas diárias; o consumo fica em `aguila_uso`.

A conversa com IA é opcional e por Loja (Configuração → Águia Bicéfala: ativação, cota mensal e limites por minuto). O modelo fica atrás da interface `AguilaProveedor`; o provedor é escolhido em `config.php`:
```php
'aguila' => ['proveedor' => ''],   // sem escolher: nenhum serviço é chamado
```
Ainda não há nenhum provedor aprovado. `'eco'` é um teste local que não sai do servidor (serve para testar cota, limites e registro).

## Módulos
| Seção | O que faz |
|---|---|
| Início | Saldo pessoal com a Tesouraria, presença histórica e do ano maçônico, irmãos ativos por grau, tesouro, dívida total, tronco de beneficência, aniversariantes do mês e próximos eventos |
| Loja | Informações, fatos relevantes, calendário mensal (eventos + sessões), galeria, balanço anual (calculado), resoluções |
| Irmãos | Quadro de Obreiros com a oficialidade vigente, cadastro, eleições com voto por cargo e proclamação automática, incorporações (atualizam o grau), atividade (atualiza a situação), cargos, membros especiais, delegados, histórico maçônico com a trajetória |
| Sessões | Convocações (notificam a todos), registro de presença (presente/justificado/ausente), realizadas, resumo de presença por período |
| Biblioteca | Documentos, pranchas e vídeos com grau mínimo de visibilidade |
| Tesouraria | Tesouro (lançamentos), inventário, mensalidades e pagamentos (geração mensal, cobranças extraordinárias, pagamentos que entram no Tesouro, devedores) |
| Hospitalaria | Tronco de beneficência e ações filantrópicas |
| Secretaria | Admissões de profanos (com passagem ao cadastro como Aprendiz), filiações, correspondência |
| Sistema | Auditoria de todas as ações, notificações, configuração, usuários (inclusão em massa para irmãos), catálogo de cargos, matrizes de permissões por grau e por cargo, central de ajuda, guia, novidades |
| Pessoal | Minhas sindicâncias (extrato da conta), perfil, mensageria interna, troca de senha |

Todas as listagens têm busca, paginação e exportação para CSV.

## Permissões
Cada irmão soma as permissões do seu **grau** e as dos seus **cargos vigentes** (segundo as datas de/até). O papel **admin** vê e edita tudo. São configuradas em *Sistema → Permissões por grau / por cargo*.

## Estrutura
```
config.php          configuração (banco, URL, fuso horário, SMTP, Lojas)
bin/install.php     instalador (--logia=, --sin-demo, --reset)
bin/tareas.php      tarefas agendadas e fila de envios (cron a cada 5 minutos)
public/             raiz web: index.php (roteador) e assets
data/               bancos SQLite, arquivos anexos (data/privado) e travas; não é pública
src/core.php        banco de dados, helpers, sessão, CSRF, auditoria, migrações
src/auth.php        menu, login e permissões
src/crud.php        motor CRUD e definições dos módulos simples
src/pages.php       páginas sob medida (dashboard, tesouraria, eleições…)
src/seed.php        estrutura base e dados de demonstração
src/schema.php      esquema SQL (SQLite/MySQL)
src/fase4.php       fila de envios, arquivos protegidos, anexos temporários, reservas de edição, troca de Loja
views/              layout e views
tests/              testes de console (php tests/auditoria_secretos.php URL, sobre uma instalação de demonstração)
docs/               documentos de design
```

## Backup
SQLite: copie a pasta `data/` completa (bancos, `data/privado/` com os arquivos anexos e, se houver várias Lojas, `data/logias/`). Com MySQL, o banco mais `data/privado/`.

Ao atualizar a partir de uma versão anterior à 1.8.0, os arquivos que estavam em `public/uploads/` são copiados para `data/privado/` na primeira requisição (cada cópia é verificada e só depois o original é apagado). Se algum não estiver, fica anotado em Sistema → Registro técnico; `php bin/tareas.php --migrar-archivos` tenta de novo.

## Segurança incluída
Senhas com `password_hash` (de 12 caracteres a 72 bytes), códigos de recuperação de dois fatores guardados como hash, sessões `httponly`/`SameSite`, token CSRF em todos os formulários, consultas preparadas, escape de saída, validação de extensão e conteúdo nos uploads, arquivos fora da pasta pública servidos com controle de permissão, e registro de auditoria que nunca guarda senhas, segredos nem tokens. Sem serviços externos: as atualizações do sino e da mensageria são consultas a cada 30 segundos ao próprio servidor.
