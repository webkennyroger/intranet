# Intranet DPEMT

Intranet da Defensoria Pública do Estado de Mato Grosso. A mesma aplicação Laravel serve duas áreas: o **site interno**, para todos os servidores autenticados, e o **painel administrativo (CMS)**, em `/admin`, onde o conteúdo, os usuários e as permissões são geridos.

Todas as rotas exigem login; só ficam abertas a tela `/login` e as do login institucional (`/auth/...`, só para quem ainda não entrou). A raiz (`/`) redireciona para `/inicio` (autenticado) ou `/login`. O acesso normal é o **login institucional (SSO) pelo Keycloak**; e-mail e senha só funcionam para o Super Administrador (ver [Login institucional](#login-institucional-sso)).

> **Atenção:** o `AclSeeder` cria o usuário `admin@defensoria.am.gov.br`, que é Super Administrador. Em ambiente `local` e `testing` a senha é `password`; nos demais ela vem de `ADMIN_DEFAULT_PASSWORD` ou, se a variável estiver vazia, é gerada e mostrada **uma única vez** no console do `db:seed`. Troque a senha ou remova esse usuário antes de qualquer uso fora do ambiente local.

## Funcionalidades

**Site interno**

- Início, Mural, Notícias e SOS DPEMT (artigos com curtidas e comentários; tags no Mural)
- Busca (`/busca`) em Mural, Notícias, SOS, Documentos, Eventos, Capacitações e Fórum; ignora maiúsculas e acentos
- Serviços (links úteis), Documentos (por pastas) e Conselho Superior (processos)
- Mídias (álbuns de fotos e vídeos), Eventos (calendário), Capacitações e Fórum
- Aniversariantes (banners do mês e lista dos aniversariantes) e Assistente Geral (placeholder "em construção")

**Painel admin**

- Gestão de conteúdo: Notícias/Mural (editor TipTap), Categorias, Fotos, Vídeos, Serviços, Documentos, Conselho Superior, Eventos, Capacitações, Fórum e Banners de Aniversariantes
- Biblioteca de Mídia (uploads soltos e arquivos já usados em outros módulos)
- Usuários (criar, ativar/bloquear, restaurar excluídos, atribuir papel) e Papéis & Permissões (matriz por módulo)
- Aparência (cor de destaque do sistema, com modo escuro derivado dela)
- Histórico de Atividades com exportação para Excel e PDF
- Painel com estatísticas, que exibe apenas o que o papel do usuário pode ver

## Stack

| Camada | Tecnologia |
| --- | --- |
| Backend | PHP 8.5+, Laravel 13 |
| Interface | Livewire 4 (componentes de classe, islands, `#[Computed]`), Alpine.js (embutido no Livewire) |
| Front-end | Tailwind CSS 4 + Vite 8, FontAwesome 6.4 (via CDN), editor TipTap 3, Node 22 |
| Permissões | spatie/laravel-permission 8 |
| Login institucional | Laravel Socialite 5 + socialiteproviders/keycloak (OpenID Connect) |
| Exportações | barryvdh/laravel-dompdf (PDF), phpoffice/phpspreadsheet (Excel) |
| HTML do editor | symfony/html-sanitizer (o corpo dos artigos é limpo antes de ser exibido) |
| Banco | SQLite (arquivo, modo WAL) |
| Qualidade | Pest 5 (Feature + Browser) sobre PHPUnit 13, Laravel Pint, Laravel Boost (dev) |

## Arquitetura e estrutura de pastas

```
app/
  Enums/                  UserStatus (ativo/bloqueado)
  Exceptions/             SsoAuthenticationException (falhas do login institucional, com mensagem segura)
  Http/Controllers/Auth/  KeycloakController (login institucional), LogoutController
  Http/Middleware/        AdminMiddleware (acesso ao /admin), PermissionMiddleware, EnsureUserIsActive
  Livewire/
    Admin/                telas do painel, um diretório por módulo
    Site/                 páginas do site interno (inclui Auth/Login e Search)
    Concerns/             traits compartilhadas (grade de calendário, tendência semanal, paginação segura)
  Models/                 models Eloquent
  Services/               ActivityLogger, ActivityLogExportService, IconCatalog, PermissionManager,
                          StoredFiles, HtmlSanitizer, UploadRules, SqliteUnicodeLike, KeycloakUserResolver
config/
  sidebar.php             menu do site
  admin_sidebar.php       menu do admin (cada item declara a permissão exigida)
database/
  schema/sqlite-schema.sql  schema completo (dump); database/migrations traz só o que veio depois dele
  seeders/  factories/
docker/                   nginx, supervisord, php.ini, php-fpm.conf, entrypoint.sh e backup.sh
resources/
  js/app.js  css/app.css  editor TipTap e Tailwind
  views/
    components/{ui,admin,site,layout,editor,icons}   componentes Blade reutilizáveis
    auth/                 tela "Acesso aguardando liberação" do login institucional
    layouts/              app (site), admin e guest (login)
    livewire/{admin,site} views dos componentes Livewire
    errors/               páginas de erro em português (403, 404, 419, 500, 503)
    exports/              template do PDF do histórico
routes/web.php            todas as rotas (site e /admin)
tests/{Feature,Browser}   suíte Pest
dev.mjs  herd.yml  .valetrc  .gitlab-ci.yml   ambiente de desenvolvimento, Herd e pipeline
```

Fluxo padrão: `routes/web.php` aponta direto para componentes Livewire (sem controllers) -> o componente consulta models e services -> a view Blade em `resources/views/livewire/**` renderiza, usando os componentes de `components/ui`. A exceção são as rotas de autenticação (`/auth/keycloak/*` e `/logout`), que passam por controllers porque redirecionam para fora do sistema.

- **Permissões:** `PermissionManager::modules()` é a fonte única dos módulos; cada um gera `{modulo}.view|create|update|delete`, mais `roles.manage`. O `AclSeeder` cria os papéis Super Administrador (tudo), Administrador (conteúdo e moderação do Fórum) e Defensor (Conselho Superior). Papéis personalizados funcionam: entra no `/admin` quem tiver pelo menos uma permissão de visualização (`PermissionManager::canAccessAdmin`).
- **Checagem em três camadas:** `AdminMiddleware` e `permission:x.view` nas rotas `/admin`; `abort_unless(auth()->user()->can('x.update'), 403)` em cada ação dos componentes; `@can` nas views para esconder botões e itens de menu.
- **Auditoria:** as ações do admin chamam `ActivityLogger` (`created`, `updated`, `activated`, `deactivated`, `deleted`), que grava em `activity_logs` com o diff dos campos alterados.
- **Login e sessão:** o acesso normal é o login institucional (`Auth/KeycloakController` + `KeycloakUserResolver`, ver [Login institucional](#login-institucional-sso)). `app/Livewire/Site/Auth/Login.php` atende só o formulário de e-mail e senha, que vale apenas para o Super Administrador: valida, limita a 5 tentativas por e-mail+IP (`RateLimiter`), recusa contas bloqueadas e quem tem outro papel, registra `last_login_at` e regenera a sessão. `EnsureUserIsActive` derruba a sessão de quem é bloqueado depois de logar, e bloquear ou excluir um usuário apaga as sessões dele.
- **Arquivos enviados:** `UploadRules` valida a extensão e o conteúdo real dos documentos (aceitando os Word/Excel/PowerPoint antigos) e grava com a extensão certa; `StoredFiles` só apaga um arquivo do disco quando nenhuma coluna conhecida o referencia (os caminhos são compartilhados entre módulos). Toda coluna nova que guarde arquivo precisa entrar em `StoredFiles::REFERENCES` (um teste falha se esquecer).
- **Listas paginadas:** `ClampsPagination::paginateClamped()` evita a página vazia que sobrava ao excluir o último item da última página.

## Banco de dados

SQLite em `database/database.sqlite`. O schema vive em `database/schema/sqlite-schema.sql`: o `php artisan migrate` carrega o dump num banco novo e aplica as migrations criadas depois dele (novas alterações de schema entram como migrations normais; para gerar um novo dump é preciso o executável `sqlite3` no PATH). A conexão usa WAL, `busy_timeout` e transações `IMMEDIATE`, e o `LIKE` do SQLite é substituído por uma versão que ignora maiúsculas e acentos (`SqliteUnicodeLike`).

| Tabela / model | Observação |
| --- | --- |
| `users` (`User`) | soft delete, `status` (enum), `birth_date` alimenta Aniversariantes; e-mail e usuário únicos só entre contas não excluídas; papéis via spatie |
| `articles` (`Article`) | Mural, Notícias e SOS DPEMT são a mesma tabela, separadas por categoria (`article_category`) |
| `categories` | unificada por `type` (`article`, `document`, `training`, `event`); `Category`, `DocumentCategory`, `TrainingCategory` e `EventCategory` usam global scope por tipo; `mural`, `noticia` e `sos-dpemt` são categorias de sistema (não podem ser excluídas) |
| `likes` | polimórfica (`likeable_type`/`likeable_id`/`user_id`) para artigos, álbuns e vídeos; morph map `article`, `photo_album`, `video` |
| `comments` | comentários de artigos, com uma resposta aninhada (`parent_id`) |
| `photo_albums`, `photos`, `videos` | módulo Mídias |
| `documents`, `trainings`, `events` | cada um ligado à sua categoria em `categories` |
| `forum_topics`, `forum_replies` | Fórum |
| `council_processes`, `service_links`, `birthday_banners` | Conselho Superior, Serviços e banners de aniversário |
| `media` | uploads soltos da Biblioteca de Mídia |
| `site_settings` | registro único com a cor de destaque (Aparência) |
| `activity_logs` | histórico de ações (`subject` polimórfico + `changes` em JSON) |
| `roles`, `permissions`, ... | tabelas do spatie/laravel-permission |

## Como rodar localmente

Requisitos: PHP 8.5+ com a extensão SQLite e as exigidas pelas dependências (`gd`, `zip`, `mbstring`, `xml` e afins; o `Dockerfile` instala `gd` e `zip`; o OPcache já vem embutido no PHP 8.5), Composer e Node 22 (`.nvmrc`). No Windows, confirme que o `php` do PATH é o 8.5: o `composer dev` usa o PHP que executa o Composer, e um 8.4 antigo na frente do PATH faz o `vendor/composer/platform_check.php` abortar. No Herd, o site usa o PHP 8.5 (`herd.yml` e `.valetrc`).

1. Instale tudo (dependências PHP e JS, `.env`, chave, banco, link dos uploads e build do front-end):

   ```bash
   composer setup
   ```

2. Popule o banco. Para ter dados de demonstração (apenas desenvolvimento):

   ```bash
   php artisan db:seed
   ```

   Para criar só papéis, permissões e o usuário admin padrão: `php artisan db:seed --class=AclSeeder`.
3. Suba o servidor e o Vite de uma vez (a aplicação não usa filas, então não há worker):

   ```bash
   composer dev
   ```

4. Acesse `/login`, abra **Acesso do administrador (e-mail e senha)** e entre com `admin@defensoria.am.gov.br` / `password` (somente em ambiente local). Para testar o botão **Entrar com a conta institucional**, preencha as chaves `KEYCLOAK_*` do `.env` (ver [Login institucional](#login-institucional-sso)).

O `npm` roda com `ignore-scripts=true` e `audit=true` (definidos em `.npmrc`). Para enviar mais de 20 arquivos de uma vez (o álbum de fotos aceita até 50), aumente `max_file_uploads` no `php.ini` do Herd: o padrão do PHP é 20 e descarta o excedente.

## Login institucional (SSO)

A tela `/login` abre com o botão **Entrar com a conta institucional**, que leva ao Keycloak da instituição (OpenID Connect, via Laravel Socialite). O formulário de e-mail e senha fica recolhido em **Acesso do administrador** e vale **só para o Super Administrador**, a conta de emergência para quando o Keycloak estiver fora do ar; quem tem outro papel e acerta a senha é mandado de volta ao botão.

**O que acontece no retorno do Keycloak** (`KeycloakUserResolver`):

1. Já existe uma conta com o mesmo identificador (`sub`) do Keycloak, guardado em `users.keycloak_id`: a pessoa entra nela, e o nome (e o e-mail, se nenhuma outra conta o usa) é atualizado com o do Keycloak.
2. Senão, existe uma conta local com o mesmo e-mail (sem diferenciar maiúsculas): ela é vinculada ao Keycloak e mantém papéis e histórico. Se essa conta já estiver vinculada a **outra** identidade, o login é recusado, para ninguém assumir a conta alheia.
3. Senão, é uma pessoa nova: a conta é criada **bloqueada e sem papel nenhum**, e a pessoa vê "Acesso aguardando liberação". Um administrador libera em **Usuários** (a pessoa aparece com o selo "Bloqueado"; use "Conceder acesso" e escolha o papel em "Perfil").

Papéis e permissões nunca vêm do token: a autorização vive inteira no Spatie, dentro do sistema. Quem entra sem acesso ao painel cai no site (`/inicio`), não num 403. O logout é federado: encerra a sessão do sistema e a do Keycloak, para o próximo login pedir as credenciais de novo. Isso vale para sessões abertas pelo SSO; o login por senha do Super Administrador encerra só a sessão local.

**Configuração** (o `.env` real nunca é commitado; os nomes estão em `.env.example` e `.env.docker.example`):

| Chave | O que é |
| --- | --- |
| `KEYCLOAK_BASE_URL` | endereço do servidor Keycloak, sem `/realms/...` |
| `KEYCLOAK_REALM` | nome do realm |
| `KEYCLOAK_CLIENT_ID` e `KEYCLOAK_CLIENT_SECRET` | o *client* cadastrado para a intranet |
| `KEYCLOAK_REDIRECT_URI` | `{APP_URL}/auth/keycloak/callback` |
| `KEYCLOAK_LOGOUT_REDIRECT` | para onde o Keycloak volta depois do logout (padrão: `APP_URL`) |

No Keycloak, cadastre a intranet como *client* OpenID Connect com **Client authentication** ligado (acesso confidencial) e só o *Standard flow*; em *Valid redirect URIs* coloque o `KEYCLOAK_REDIRECT_URI` e em *Valid post logout redirect URIs* o `KEYCLOAK_LOGOUT_REDIRECT`. Sem as cinco primeiras chaves o botão avisa que o login institucional ainda não está configurado (nada quebra) e só o Super Administrador consegue entrar.

Pontos de atenção:

- O vínculo por e-mail (passo 2) pressupõe que o realm **não aceita auto-cadastro** e **não deixa a pessoa trocar o próprio e-mail sem verificação**: as contas são criadas e mantidas pela TI. Se isso mudar, o `KeycloakUserResolver` precisa passar a exigir `email_verified`; senão alguém poderia usar o e-mail de outra pessoa e assumir a conta dela no primeiro login.
- O Socialite guarda o `state` do OAuth na sessão: o cookie precisa acompanhar o retorno do Keycloak (`SameSite=lax`, o padrão do Laravel) e, em produção, `APP_URL` e `KEYCLOAK_REDIRECT_URI` devem usar `https`.
- No Windows, se o login falhar com `cURL error 60: SSL certificate problem`, o PHP não achou o pacote de certificados: aponte `curl.cainfo` e `openssl.cafile` no `php.ini` para um `cacert.pem` e reinicie o PHP.
- Quando o retorno do Keycloak falha, a pessoa vê só "Não foi possível concluir o login institucional. Tente novamente."; o detalhe (sem o token) vai para o log em `storage/logs`.

## Testes

```bash
composer test           # tudo: Feature e Browser, com SQLite em memória (phpunit.xml)
composer test:feature   # só tests/Feature
composer test:browser   # compila o front-end e roda tests/Browser
composer lint           # formata o PHP com o Pint
```

Para um arquivo ou teste isolado: `php artisan test --compact tests/Feature/Auth/LoginTest.php` ou `--filter=nome`. Os testes Feature rodam sem o Vite; os de `tests/Browser` usam o Pest Browser (Playwright) com os assets compilados, então precisam de `npm run build` antes e do Chromium do Playwright (`npx playwright install chromium`), e só um processo de testes de navegador deve rodar por vez. O `phpunit.xml` eleva o `memory_limit` para 512 MB porque a suíte completa passa de 1.500 testes.

## Deploy com Docker

> **Não testado em Docker real.** O ambiente de desenvolvimento não tem Docker: o `Dockerfile`, o `docker-compose.yml`, o `docker/backup.sh` e o `.gitlab-ci.yml` foram escritos e revisados, mas nunca construídos nem executados. O primeiro `docker compose build` e o primeiro `up` são a verificação de verdade; trate o que está marcado abaixo como **(não testado)** como hipótese até conferir.

A imagem (`Dockerfile`, multi-stage) compila o front-end com Node 22 e roda PHP 8.5-FPM + Nginx + o agendador do Laravel sob Supervisor, na porta 80 do container (publicada só no loopback, `127.0.0.1:8080`, pelo `docker-compose.yml`; o proxy reverso da instituição faz a ponta pública e o TLS). O `docker/entrypoint.sh` recusa subir com `APP_KEY` vazio ou em formato inválido (`base64:` + 32 bytes), avisa se `TRUSTED_PROXIES` estiver vazio em produção, cria a estrutura de `storage`, o arquivo SQLite, o `storage:link`, roda `migrate --force` e gera os caches de config, rotas, views e eventos a cada start. O `chown` de `storage` e do banco só roda quando algum arquivo está com outro dono.

1. Copie o arquivo de ambiente e preencha (nunca commite o `.env.docker`):

   ```bash
   cp .env.docker.example .env.docker
   ```

   Defina `APP_URL` (o endereço real do site, com `https`); `TRUSTED_PROXIES` (os IPs/CIDRs do proxy, separados por vírgula e sem espaços; nunca `*`; o exemplo traz `172.30.80.1`, o gateway da rede fixa do compose, para o proxy no mesmo servidor); gere a chave com `docker compose run --rm app php artisan key:generate --show` e cole em `APP_KEY`. Preencha também as chaves `KEYCLOAK_*` do login institucional, com `KEYCLOAK_REDIRECT_URI` e `KEYCLOAK_LOGOUT_REDIRECT` apontando para o seu domínio (ver [Login institucional](#login-institucional-sso)).

   **Valores com `$`** (comum em segredos, como o `KEYCLOAK_CLIENT_SECRET`) vão entre **aspas simples**: o Compose interpreta `$VAR` no `env_file`, e sem as aspas o valor é cortado em silêncio (`KEYCLOAK_CLIENT_SECRET='ab$cd'`).
2. Suba o serviço, de preferência com uma versão na tag da imagem (permite voltar atrás se uma atualização falhar):

   ```bash
   APP_VERSION=1.0.0 docker compose up -d --build
   ```

   Sem `APP_VERSION` a imagem é `intranet-dpemt:latest`. A cada atualização use uma versão nova e **mantenha a anterior** (`docker image ls intranet-dpemt`); para voltar, suba de novo com `APP_VERSION=<anterior> docker compose up -d` (se o banco já foi migrado, restaure também o backup, ver abaixo).
3. Crie papéis, permissões e o admin padrão, **uma única vez**, manualmente (o entrypoint não roda seeders). Defina `ADMIN_DEFAULT_PASSWORD` no `.env.docker` antes; sem ela uma senha aleatória é gerada e mostrada uma vez:

   ```bash
   docker compose exec -u www-data app php artisan db:seed --class=AclSeeder
   ```

4. Troque imediatamente a senha do admin padrão (ou crie outro Super Administrador e remova o padrão).

**Mudou o `.env.docker`?** Um `docker compose restart` **não** relê o arquivo: as variáveis (inclusive as `KEYCLOAK_*` e o `TRUSTED_PROXIES`) são fixadas quando o container é criado. Aplique com:

```bash
docker compose up -d --force-recreate
```

**Comandos do Artisan no container:** rode sempre como `www-data` (o usuário do php-fpm). Como `root`, o comando pode criar arquivos (log, cache) que o site depois não consegue gravar:

```bash
docker compose exec -u www-data app php artisan about
docker compose exec -u www-data app php artisan schedule:list
```

**O que roda dentro do container** (`docker/supervisord.conf`, tudo reiniciado automaticamente se cair): `php-fpm`, `nginx` e o `scheduler` (`php artisan schedule:work`, que executa as tarefas agendadas em `routes/console.php`, como a limpeza do histórico de atividades; o código não tem fila nem envia e-mails, então não há worker). Parâmetros de capacidade: 8 workers do php-fpm (`docker/php-fpm.conf`), `memory_limit` de 256 MB e `max_execution_time` de 120 s (`docker/php.ini`, igual ao timeout do nginx) e `mem_limit` de 1536 MB no `docker-compose.yml`; ajuste os três juntos. O compose também define `init: true`, `stop_grace_period: 30s` e `no-new-privileges`. **(não testado)**

**Cabeçalhos de segurança do Nginx** (`docker/nginx.conf`): CSP do site (com `'unsafe-inline'`/`'unsafe-eval'` em scripts, que o Alpine e o Livewire exigem), `Permissions-Policy`, `Referrer-Policy`, `nosniff` e `server_tokens off`; em `/storage/` os uploads saem com `Content-Security-Policy: default-src 'none'; sandbox` e HTML/SVG/XML são forçados a baixar (alguns navegadores baixam o PDF em vez de abri-lo no visualizador por causa do `sandbox`); `/build/` (arquivos com hash) tem cache de um ano e o texto vai com gzip. O **HSTS não está ativado**: o TLS é do proxy da instituição, que deve enviar o `Strict-Transport-Security` quando o site estiver estável em HTTPS (há a linha pronta, comentada, no `nginx.conf`). Se algum recurso legítimo for bloqueado pela CSP, o console do navegador (F12) mostra a diretiva violada. **(não testado)**

### Backup e restauração

Volumes nomeados: `db` (`/data`, onde ficam `database.sqlite` e, em uso, os arquivos de WAL `-wal` e `-shm`) e `storage` (`/var/www/html/storage`, que guarda os uploads em `storage/app/public`). O banco usa WAL, então **não copie os arquivos do volume a quente**: a cópia pode ficar inconsistente ou perder dados. Use o `.backup` do SQLite, que gera uma cópia consistente com o site no ar (o CLI `sqlite3` está na imagem):

```bash
docker compose exec -T app sqlite3 /data/database.sqlite ".backup '/tmp/intranet.sqlite'"
docker compose cp app:/tmp/intranet.sqlite ./intranet-$(date +%F).sqlite
```

O `docker/backup.sh` faz isso e mais: `.backup` + `PRAGMA integrity_check`, compressão, tar dos uploads (`storage/app/public`) e retenção por dias. Rode-o **no servidor**, fora do container, a partir de qualquer pasta:

```bash
sh docker/backup.sh /srv/backups/intranet 14   # destino e dias de retenção (padrão: ./backups e 14)
```

Para agendar, no `crontab -e` do usuário que usa o Docker (todo dia às 02:30; ajuste os caminhos e leve a pasta de destino para outra máquina ou storage, senão um disco perdido leva banco e backup juntos):

```cron
30 2 * * * sh /srv/intranet/docker/backup.sh /srv/backups/intranet 14 >> /var/log/intranet-backup.log 2>&1
```

**Faça um backup antes de cada atualização**: o entrypoint roda `migrate --force` a cada start, e uma migration não se desfaz sozinha. Fluxo: backup, `APP_VERSION=<nova> docker compose up -d --build`, conferir `/up` e o site. **(não testado)**

**Restauração**, passo a passo (arquivos gerados pelo `backup.sh`; ajuste os nomes):

1. Pare o serviço: `docker compose stop app`.
2. Restaure o banco e/ou os uploads num container descartável, que monta os mesmos volumes (o `--entrypoint sh` evita que o entrypoint rode as migrations sobre o banco antigo):

   ```bash
   docker compose run --rm --no-deps --entrypoint sh \
     -v /srv/backups/intranet:/backup:ro app -c '
       set -e
       # banco: remove o atual (e os arquivos de WAL) e grava o do backup
       rm -f /data/database.sqlite /data/database.sqlite-wal /data/database.sqlite-shm
       gunzip -c /backup/intranet-db-AAAAMMDD-HHMMSS.sqlite.gz > /data/database.sqlite
       chown www-data:www-data /data/database.sqlite
       # uploads (só se for restaurar também): o tar já traz a pasta "public"
       tar -xzf /backup/intranet-uploads-AAAAMMDD-HHMMSS.tar.gz -C /var/www/html/storage/app
       chown -R www-data:www-data /var/www/html/storage/app
     '
   ```

3. Suba de novo: `docker compose up -d` e confira o `/up` e o login. Se a imagem restaurada for mais antiga que o banco, suba com a versão (`APP_VERSION`) que corresponde ao backup. **(não testado)**

### Observabilidade

- **Monitoramento externo:** configure um monitor HTTP (Uptime Kuma, Zabbix, o do proxy da instituição etc.) em `https://<site>/up`, a cada minuto, com alerta para quem cuida do servidor. O `/up` responde 200 se o Laravel inicializa, **mas não testa o banco**: com o SQLite corrompido ou o volume sem permissão ele ainda diz "ok". Complemente com um monitor de uma página que consulte o banco, como `/login` (confira que traz o formulário), e com o `healthcheck` do próprio Docker (`docker ps` mostra `healthy`/`unhealthy`; ele também usa o `/up`, então tem a mesma limitação).
- **Logs:** tudo vai para o stdout/stderr do container (nginx, php-fpm, scheduler e a aplicação, com `LOG_CHANNEL=stderr`): `docker compose logs -f --tail=200 app`. Não há arquivos de log para limpar dentro da imagem. O Docker guarda esses logs em JSON no host e o `docker-compose.yml` limita a rotação a **5 arquivos de 10 MB** (50 MB no máximo); o que sai disso se perde, então, se precisar de histórico maior, encaminhe-os para o coletor da instituição (driver de log do Docker ou agente no host). O histórico de ações do admin é outra coisa: fica no banco (`activity_logs`) e é exportável pelo painel.
- **Disco:** vigie o espaço do servidor (volumes `db` e `storage`, e a pasta dos backups); upload cheio e backup cheio são as falhas previsíveis.

## Segurança e pontos de atenção

- **Senha padrão do admin:** só é `password` em `local`/`testing`; fora disso vem de `ADMIN_DEFAULT_PASSWORD` ou é aleatória (ver o aviso no topo). Troque ou remova o usuário antes de produção.
- **Login institucional:** o `KEYCLOAK_CLIENT_SECRET` fica só no `.env`, nunca no repositório. A senha local vale apenas para o Super Administrador; as contas criadas pelo SSO recebem uma senha aleatória que ninguém conhece. Conceda o papel de Super Administrador com critério: é a única conta que entra sem o Keycloak.
- **Dados de demonstração:** `DatabaseSeeder` inclui o `DemoContentSeeder` e o `HomeContentSeeder`, que geram conteúdo fictício via factories. Em produção, rode apenas `AclSeeder` (e, se quiser, os seeders de categorias e links padrão), nunca `db:seed` completo.
- **`APP_DEBUG`:** deve ser `false` em produção (já é o padrão de `.env.docker.example`, junto de `APP_ENV=production` e `LOG_CHANNEL=stderr`); o `php.ini` da imagem também desliga `display_errors`.
- **`TRUSTED_PROXIES`:** liste só os IPs/CIDRs do proxy. `*` deixaria qualquer cliente forjar `X-Forwarded-For` e burlar o limite de tentativas de login; vazio não confia em nenhum proxy (atrás de HTTPS o Laravel passaria a gerar links `http://`). `SESSION_SECURE_COOKIE=true` exige HTTPS na frente do container.
- **Uploads:** vão para o disco `public` (`storage/app/public`, servido em `/storage`). O Nginx da imagem bloqueia a execução de `.php` nesse caminho, envia `X-Content-Type-Options: nosniff` e `Content-Security-Policy: sandbox`, e força o download de HTML/SVG/XML. O Livewire aceita até 64 MB por arquivo; a requisição pode ter até 210 MB e 50 arquivos (`docker/php.ini` e `docker/nginx.conf`). Documentos e anexos só aceitam as extensões de cada módulo, conferidas também pelo conteúdo real; todo arquivo enviado fica acessível por URL direta a qualquer pessoa com o link.
- **HTML e links:** o corpo dos artigos passa pelo `HtmlSanitizer` ao ser exibido (sem scripts, manipuladores de evento nem CSS perigoso), e links de eventos, documentos, serviços e capacitações só viram `href` quando são `http` ou `https`.
- **Papéis e privilégios:** só um Super Administrador atribui esse papel ou mexe em uma conta que o tenha. Quem tem `users.update` ainda pode atribuir qualquer papel personalizado, e `roles.manage` permite editar a matriz do próprio papel; conceda essas permissões com critério.
- **Ícones:** o FontAwesome vem do pacote npm `@fortawesome/fontawesome-free` e é compilado junto com o CSS (`npm run build`); o site não depende de nenhum CDN.
- **Papel Super Administrador:** a matriz de permissões dele é travada para ninguém se trancar fora do painel.

## Convenções do projeto

- **Pint:** formate o PHP com `vendor/bin/pint` (preset padrão do Laravel, sem `pint.json`); com alterações pendentes, `vendor/bin/pint --dirty`.
- **Pest:** todo comportamento novo ou alterado ganha teste em `tests/Feature` (ou `tests/Browser` para interações de front-end); use as factories de `database/factories` e o helper `actingAsRole('Administrador')` de `tests/Pest.php`.
- **Comentários em pt-BR:** classes, componentes Blade e trechos não óbvios levam um comentário curto explicando o que fazem e por quê.
- **Datas em pt-BR:** use `->locale('pt_BR')->isoFormat()`, nunca `->format()` com tokens de letra para texto de data.
- **Componentes:** reutilize `resources/views/components/ui` antes de criar um novo; novos componentes devem trazer o comentário de propósito. `x-ui.input`, `textarea` e `select` mostram o erro de validação sozinhos; não repita um `@error` ao lado deles.
- **Autorização:** toda ação nova de componente Livewire do admin deve validar a permissão com `abort_unless(... can(...), 403)`, e o módulo novo deve ser registrado em `PermissionManager::modules()`.
- **Arquivos e HTML:** apague uploads só com `StoredFiles`, grave documentos com `UploadRules::store()` e passe HTML de usuário por `HtmlSanitizer::clean()` antes de exibi-lo com `{!! !!}`. Em tags de componente (`<x-ui.button ...>`), use `{{ \Illuminate\Support\Js::from($texto) }}` para texto em JavaScript: o `@js` só é compilado em tags HTML puras.
- **Rótulos de validação:** campo novo ligado com `wire:model` precisa de rótulo em `lang/pt_BR/validation.php` (chave `attributes`); um teste falha se faltar.
