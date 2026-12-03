<?php

use App\Models\User;
use Database\Seeders\AclSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Vite;
use Laravel\Socialite\Facades\Socialite;
use Mockery\MockInterface;
use SocialiteProviders\Keycloak\Provider as KeycloakProvider;
use SocialiteProviders\Manager\OAuth2\User as KeycloakIdentity;
use Tests\TestCase;

// Testes Feature: não dependem do front-end compilado. Sem withoutVite(), um
// "public/build" ausente (CI) quebraria o @vite dos layouts e um "public/hot"
// (npm run dev rodando) mudaria o HTML renderizado conforme a máquina.
uses(TestCase::class, RefreshDatabase::class)
    ->beforeEach(function () {
        $this->withoutVite();
    })
    ->in('Feature');

// Testes de navegador: usam os assets REAIS (rode "npm run build" antes) e
// ignoram o servidor de desenvolvimento do Vite — com "public/hot" presente o
// Chromium tentaria carregar o JS/CSS de https://intranet.test:5173 em vez do
// build. Só um processo de testes de navegador deve rodar por vez.
uses(TestCase::class, RefreshDatabase::class)
    ->beforeEach(function () {
        Vite::useHotFile(storage_path('framework/testing/vite.hot'));

        if (! file_exists(public_path('build/manifest.json'))) {
            throw new RuntimeException('Rode "npm run build" antes dos testes de navegador: public/build/manifest.json não existe.');
        }
    })
    ->afterEach(function () {
        // Remove as imagens geradas por publicTestImage() (o disco público REAL,
        // o único que o servidor do navegador enxerga via public/storage).
        Storage::disk('public')->deleteDirectory('_phpunit-browser');
    })
    ->in('Browser');

// Falha rápido num seletor errado (ex. ambíguo/inexistente) em vez de esperar
// o padrão (bem mais longo), mas com folga para o round-trip do Livewire/Alpine
// numa máquina lenta ou no CI.
pest()->browser()->timeout(10000);

/**
 * Cria um usuário com o papel informado (semeando papéis e permissões antes)
 * e já o autentica no teste — usado pelos testes das telas admin e do site.
 */
function actingAsRole(string $role): User
{
    test()->seed(AclSeeder::class);
    $user = User::factory()->create();
    $user->assignRole($role);
    test()->actingAs($user);

    return $user;
}

/**
 * Preenche o client do Keycloak (services.keycloak) com valores de teste. Sem
 * essas chaves o login institucional se declara "não configurado" e manda a
 * pessoa de volta ao login; o ambiente de testes não herda o .env real.
 */
function configureKeycloak(): void
{
    config()->set('services.keycloak', [
        'client_id' => 'intranet',
        'client_secret' => 'segredo-de-teste',
        'redirect' => 'http://localhost/auth/keycloak/callback',
        'base_url' => 'https://sso.example.test',
        'realms' => 'dpe',
        'logout_redirect' => 'http://localhost',
    ]);
}

/**
 * Faz o callback do login institucional devolver a identidade informada, sem
 * falar com o Keycloak: configura o client e troca o driver do Socialite por
 * um falso (da classe real do Keycloak, para o controller reconhecê-lo).
 * Devolve o driver falso, para o teste combinar outras chamadas.
 *
 * @param  array<string, string|null>  $identity  id (o "sub"), nickname, name e email
 * @param  array<string, string>  $tokenBody  resposta do endpoint de token (traz o id_token)
 */
function fakeKeycloakIdentity(array $identity = [], array $tokenBody = ['id_token' => 'id-token-de-teste']): MockInterface
{
    configureKeycloak();

    $ssoUser = (new KeycloakIdentity)->map(array_merge([
        'id' => 'kc-sub-1',
        'nickname' => 'ana.souza',
        'name' => 'Ana Souza',
        'email' => 'ana.souza@defensoria.test',
    ], $identity))->setAccessTokenResponseBody($tokenBody);

    $provider = Mockery::mock(KeycloakProvider::class);
    $provider->shouldReceive('user')->andReturn($ssoUser);

    Socialite::shouldReceive('driver')->with('keycloak')->andReturn($provider);

    return $provider;
}

/**
 * Grava um PNG real (320x340) no disco público REAL e devolve o caminho
 * relativo ao disco (para usar como image_path; a URL é "/storage/{caminho}").
 * Os testes de navegador carregam a imagem de verdade, então o arquivo precisa
 * existir em storage/app/public — e some no afterEach do grupo Browser.
 */
function publicTestImage(string $name = 'imagem.png'): string
{
    $image = imagecreatetruecolor(320, 340);
    imagefill($image, 0, 0, imagecolorallocate($image, 59, 130, 246));

    ob_start();
    imagepng($image);
    $png = ob_get_clean();

    $path = '_phpunit-browser/'.$name;
    Storage::disk('public')->put($path, $png);

    return $path;
}
