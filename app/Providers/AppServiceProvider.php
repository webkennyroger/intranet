<?php

namespace App\Providers;

use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\PermissionMiddleware;
use App\Models\Article;
use App\Models\PhotoAlbum;
use App\Models\Video;
use App\Services\SqliteUnicodeLike;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Foundation\Console\ServeCommand;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Pdo\Sqlite;
use SocialiteProviders\Keycloak\KeycloakExtendSocialite;
use SocialiteProviders\Manager\SocialiteWasCalled;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Relation::morphMap([
            'article' => Article::class,
            'photo_album' => PhotoAlbum::class,
            'video' => Video::class,
        ]);

        // O "php artisan serve" apaga do servidor embutido toda variável de ambiente fora de uma lista
        // curta. No Windows, sem TEMP/TMP o PHP cai para C:\WINDOWS (sem permissão de gravação) e todo
        // upload do Livewire falha com "unable to create a temporary file" (erro 422 no navegador).
        ServeCommand::$passthroughVariables = array_values(array_unique([
            ...ServeCommand::$passthroughVariables,
            'TEMP',
            'TMP',
            'TMPDIR',
            'USERPROFILE',
        ]));

        // O Livewire só reaplica nas atualizações (/livewire/update) o middleware da rota que
        // conhece como "persistente". Sem isto, quem perde a permissão (ou o acesso ao painel)
        // com a tela aberta continuaria disparando ações que não conferem a permissão sozinhas.
        Livewire::addPersistentMiddleware([AdminMiddleware::class, PermissionMiddleware::class]);

        // Login institucional: registra o driver "keycloak" no Socialite (ver KeycloakController).
        Event::listen(SocialiteWasCalled::class, [KeycloakExtendSocialite::class, 'handle']);

        // As buscas do sistema são `like '%termo%'`; o LIKE nativo do SQLite só ignora
        // maiúsculas ASCII (buscar "estagio" não acha "ESTÁGIO"). Ver SqliteUnicodeLike.
        Event::listen(ConnectionEstablished::class, function (ConnectionEstablished $event): void {
            if ($event->connection->getDriverName() !== 'sqlite') {
                return;
            }

            $pdo = $event->connection->getPdo();

            if ($pdo instanceof Sqlite) {
                SqliteUnicodeLike::register($pdo);
            }
        });
    }
}
