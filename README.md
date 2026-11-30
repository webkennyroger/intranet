# Intranet DPEMT

Intranet da Defensoria Pública do Estado de Mato Grosso. A mesma aplicação Laravel serve duas áreas: o **site interno**, para todos os servidores autenticados, e o **painel administrativo (CMS)**, em `/admin`, onde o conteúdo, os usuários e as permissões são geridos.

Todas as rotas exigem login; a única pública é `/login`. A raiz (`/`) redireciona para `/inicio` (autenticado) ou `/login`.

> **Atenção:** o `AclSeeder` cria o usuário `admin@defensoria.am.gov.br` com a senha `password`. Troque a senha ou remova esse usuário antes de qualquer uso fora do ambiente local.

## Funcionalidades

**Site interno**

- Início, Mural, Notícias e SOS DPEMT (artigos com curtidas e comentários; tags no Mural)
- Serviços (links úteis), Documentos (por pastas) e Conselho Superior (processos)
- Mídias (álbuns de fotos e vídeos), Eventos (calendário), Capacitações e Fórum
- Aniversariantes (com banners) e Assistente Geral (placeholder "em construção")

**Painel admin**

- Gestão de conteúdo: Notícias/Mural (editor TipTap), Categorias, Fotos, Vídeos, Serviços, Documentos, Conselho Superior, Eventos, Capacitações, Fórum e Banners de Aniversariantes
- Biblioteca de Mídia (uploads soltos e arquivos já usados em outros módulos)
- Usuários (ativar/bloquear, atribuir papel) e Papéis & Permissões (matriz por módulo)
- Aparência (cor de destaque do sistema, com modo escuro derivado dela)
- Histórico de Atividades com exportação para Excel e PDF
- Painel com estatísticas, que exibe apenas o que o papel do usuário pode ver

## Stack

| Camada | Tecnologia |
| --- | --- |
| Backend | PHP 8.3+ (8.4 no Docker), Laravel 13 |
| Interface | Livewire 4 (componentes de classe, islands, `#[Computed]`), Alpine.js (embutido no Livewire) |
| Front-end | Tailwind CSS 4 + Vite 8, FontAwesome 6.4 (via CDN), editor TipTap 2 |
| Permissões | spatie/laravel-permission 8 |
| Exportações | barryvdh/laravel-dompdf (PDF), phpoffice/phpspreadsheet (Excel) |
| Banco | SQLite (arquivo) |
| Qualidade | Pest 4 (Feature + Browser), Laravel Pint, Laravel Boost (dev) |

## Arquitetura e estrutura de pastas

```
app/
  Enums/                  UserStatus (ativo/bloqueado)
  Http/Middleware/        AdminMiddleware (papéis de acesso ao /admin) e PermissionMiddleware
  Livewire/
    Admin/                telas do painel, um diretório por módulo
    Site/                 páginas do site interno (inclui Auth/Login)
    Concerns/             traits compartilhadas (grade de calendário, tendência semanal)
  Models/                 models Eloquent
  Services/               ActivityLogger, ActivityLogExportService, IconCatalog, PermissionManager
config/
  sidebar.php             menu do site
  admin_sidebar.php       menu do admin (cada item declara a permissão exigida)
database/
  schema/sqlite-schema.sql  schema completo (dump); database/migrations está vazio
  seeders/  factories/
docker/                   nginx, supervisord, php.ini e entrypoint.sh
resources/
  js/app.js  css/app.css  editor TipTap e Tailwind
  views/
    components/{ui,admin,site,layout,editor,icons}   componentes Blade reutilizáveis
    layouts/              app (site), admin e guest (login)
    livewire/{admin,site} views dos componentes Livewire
    exports/              template do PDF do histórico
routes/web.php            todas as rotas (site e /admin)
tests/{Feature,Browser}   suíte Pest
```

Fluxo padrão: `routes/web.php` aponta direto para componentes Livewire (sem controllers) -> o componente consulta models e services -> a view Blade em `resources/views/livewire/**` renderiza, usando os componentes de `components/ui`.

- **Permissões:** `PermissionManager::modules()` é a fonte única dos módulos; cada um gera `{modulo}.view|create|update|delete`, mais `roles.manage`. O `AclSeeder` cria os papéis Super Administrador (tudo), Administrador (conteúdo e moderação do Fórum) e Defensor (Conselho Superior).
- **Checagem em três camadas:** `AdminMiddleware` (papel) e `permission:x.view` nas rotas `/admin`; `abort_unless(auth()->user()->can('x.update'), 403)` em cada ação dos componentes; `@can` nas views para esconder botões e itens de menu.
- **Auditoria:** as ações do admin chamam `ActivityLogger` (`created`, `updated`, `activated`, `deactivated`, `deleted`), que grava em `activity_logs` com o diff dos campos alterados.
- **Login:** `app/Livewire/Site/Auth/Login.php` valida e-mail e senha, limita a 5 tentativas por e-mail+IP (`RateLimiter`), recusa contas bloqueadas, registra `last_login_at` e regenera a sessão.

## Banco de dados

SQLite em `database/database.sqlite`. O schema vive em `database/schema/sqlite-schema.sql`: o `php artisan migrate` carrega o dump num banco novo e só aplica migrations criadas depois dele (novas alterações de schema entram como migrations normais).

| Tabela / model | Observação |
| --- | --- |
| `users` (`User`) | soft delete, `status` (enum), `birth_date` alimenta Aniversariantes; papéis via spatie |
| `articles` (`Article`) | Mural, Notícias e SOS DPEMT são a mesma tabela, separadas por categoria (`article_category`) |
| `categories` | unificada por `type` (`article`, `document`, `training`, `event`); `Category`, `DocumentCategory`, `TrainingCategory` e `EventCategory` usam global scope por tipo |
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

Requisitos: PHP 8.3+ com a extensão SQLite e as exigidas pelas dependências (o `Dockerfile` instala `gd`, `zip`, `intl`, `bcmath`, `opcache` e `exif`), Composer e Node (o repositório indica Node 24 em `.nvmrc`; o build do Docker usa Node 22).

1. Instale tudo (dependências PHP e JS, `.env`, chave, banco e build do front-end):

   ```bash
   composer setup
   ```

2. No `.env`, ajuste o idioma: o `.env.example` traz `APP_LOCALE=en` e `APP_FAKER_LOCALE=en_US`; para esta aplicação use `pt_BR` nos dois.
3. Popule o banco. Para ter dados de demonstração (apenas desenvolvimento):

   ```bash
   php artisan db:seed
   ```

   Para criar só papéis, permissões e o usuário admin padrão: `php artisan db:seed --class=AclSeeder`.
4. Crie o link dos uploads (`public/storage` -> `storage/app/public`):

   ```bash
   php artisan storage:link
   ```

5. Suba o servidor, a fila e o Vite de uma vez:

   ```bash
   composer dev
   ```

6. Acesse `/login` com `admin@defensoria.am.gov.br` / `password` (somente em ambiente local).

O `npm` roda com `ignore-scripts=true` e `audit=true` (definidos em `.npmrc`).

## Testes

```bash
composer test
```

Executa `config:clear` e `php artisan test` (suítes `Feature` e `Browser`, com SQLite em memória, conforme `phpunit.xml`). Para rodar um arquivo ou teste isolado: `php artisan test --compact tests/Feature/Auth/LoginTest.php` ou `--filter=nome`. Os arquivos de `tests/Browser` usam o Pest Browser (Playwright); se o navegador do Playwright ainda não estiver instalado na máquina, instale-o antes de rodar a suíte completa.

## Deploy com Docker

A imagem (`Dockerfile`, multi-stage) compila o front-end com Node 22 e roda PHP 8.4-FPM + Nginx sob Supervisor, na porta 80 do container (publicada em `8080` pelo `docker-compose.yml`). O `docker/entrypoint.sh` cria a estrutura de `storage`, o arquivo SQLite, o `storage:link`, roda `migrate --force` e gera os caches de config, rotas, views e eventos a cada start.

1. Copie o arquivo de ambiente e preencha (nunca commite o `.env.docker`):

   ```bash
   cp .env.docker.example .env.docker
   ```

   Defina `APP_URL` e `TRUSTED_PROXIES`; gere a chave com `docker compose run --rm app php artisan key:generate --show` e cole em `APP_KEY`.
2. Suba o serviço:

   ```bash
   docker compose up -d --build
   ```

3. Crie papéis, permissões e o admin padrão, **uma única vez**, manualmente (o entrypoint não roda seeders):

   ```bash
   docker compose exec app php artisan db:seed --class=AclSeeder
   ```

4. Troque imediatamente a senha do admin padrão (ou crie outro Super Administrador e remova o padrão).

Volumes nomeados: `db` (`/data`, onde fica `/data/database.sqlite`) e `storage` (`/var/www/html/storage`, que guarda os uploads em `storage/app/public`). Faça backup dos dois. O container não executa worker de fila nem scheduler; o código da aplicação não define jobs nem envia e-mails.

## Segurança e pontos de atenção

- **Senha padrão do admin:** `admin@defensoria.am.gov.br` / `password`. Trocar ou remover antes de produção.
- **Dados de demonstração:** `DatabaseSeeder` inclui o `DemoContentSeeder` e o `HomeContentSeeder`, que geram conteúdo fictício via factories. Em produção, rode apenas `AclSeeder` (e, se quiser, os seeders de categorias e links padrão), nunca `db:seed` completo.
- **`APP_DEBUG`:** deve ser `false` em produção (já é o padrão de `.env.docker.example`, junto de `APP_ENV=production` e `LOG_CHANNEL=stderr`).
- **`TRUSTED_PROXIES`:** necessário atrás de proxy/load balancer com HTTPS; `*` só é aceitável se o container não estiver exposto direto à internet. `SESSION_SECURE_COOKIE=true` exige HTTPS na frente do container.
- **Uploads:** vão para o disco `public` (`storage/app/public`, servido em `/storage`). O Nginx da imagem bloqueia a execução de `.php` nesse caminho; o limite é de 64 MB (`docker/php.ini` e `docker/nginx.conf`). Todo arquivo enviado fica acessível por URL direta a qualquer pessoa com o link.
- **Dependência externa:** os ícones FontAwesome são carregados do CDN `cdnjs.cloudflare.com`; sem acesso à internet, a interface perde os ícones.
- **Papel Super Administrador:** a matriz de permissões dele é travada para ninguém se trancar fora do painel.

## Convenções do projeto

- **Pint:** formate o PHP com `vendor/bin/pint` (preset padrão do Laravel, sem `pint.json`); com alterações pendentes, `vendor/bin/pint --dirty`.
- **Pest:** todo comportamento novo ou alterado ganha teste em `tests/Feature` (ou `tests/Browser` para interações de front-end); use as factories de `database/factories`.
- **Comentários em pt-BR:** classes, componentes Blade e trechos não óbvios levam um comentário curto explicando o que fazem e por quê.
- **Datas em pt-BR:** use `->locale('pt_BR')->isoFormat()`, nunca `->format()` com tokens de letra para texto de data.
- **Componentes:** reutilize `resources/views/components/ui` antes de criar um novo; novos componentes devem trazer o comentário de propósito.
- **Autorização:** toda ação nova de componente Livewire do admin deve validar a permissão com `abort_unless(... can(...), 403)`, e o módulo novo deve ser registrado em `PermissionManager::modules()`.
