<?php

use App\Models\User;
use Database\Seeders\AclSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Vite;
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
