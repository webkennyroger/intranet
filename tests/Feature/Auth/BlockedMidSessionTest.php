<?php

use App\Enums\UserStatus;
use App\Livewire\Admin\ActivityLogIndex;
use App\Models\ActivityLog;
use App\Models\User;
use Database\Seeders\AclSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

/*
 * O EnsureUserIsActive roda no grupo "web", então vale também para as rotas que não são
 * páginas: o envio temporário do Livewire (/livewire/upload-file) e a ação de exportar,
 * que devolve um download pelo /livewire/update. Aqui a pessoa é bloqueada com a sessão
 * aberta e a requisição seguinte tem de ir para o login, sem gravar nem entregar nada.
 *
 * Também: o retorno do SSO (callback) com "state" inválido ou com conta excluída.
 */

/** Envia um arquivo pela rota assinada de upload do Livewire, como o navegador faz. */
function uploadTemporaryFileOverHttp(): TestResponse
{
    $url = URL::temporarySignedRoute('livewire.upload-file', now()->addMinutes(10), absolute: false);

    return test()->post($url, ['files' => [UploadedFile::fake()->create('programacao.pdf', 20)]]);
}

/** Dispara a exportação do histórico pela rota real do Livewire (/livewire/update). */
function exportActivityLogOverHttp(): TestResponse
{
    return test()->postJson(app('livewire')->getUpdateUri(), [
        'components' => [[
            'snapshot' => json_encode(Livewire::test(ActivityLogIndex::class)->snapshot),
            'updates' => [],
            'calls' => [['path' => '', 'method' => 'exportExcel', 'params' => []]],
        ]],
    ], ['X-Livewire' => '1']);
}

test('an active user can send a temporary upload (control for the blocked case)', function () {
    Storage::fake('tmp-for-tests');
    actingAsRole('Administrador');

    uploadTemporaryFileOverHttp()->assertOk()->assertJsonCount(1, 'paths');

    expect(Storage::disk('tmp-for-tests')->allFiles())->not->toBe([]);
});

test('a user blocked in the middle of the session is sent to the login when uploading a file and nothing is stored', function () {
    Storage::fake('tmp-for-tests');
    $user = actingAsRole('Administrador');

    // Bloqueado por outra pessoa com a tela de envio já aberta.
    $user->forceFill(['status' => UserStatus::Blocked])->save();

    uploadTemporaryFileOverHttp()
        ->assertRedirect(route('login'))
        ->assertSessionHas('status', 'Sua conta está bloqueada. Procure o administrador.');

    $this->assertGuest();
    expect(Storage::disk('tmp-for-tests')->allFiles())->toBe([]);
});

test('an active Super Administrador exporting the activity log gets the file download (control for the blocked case)', function () {
    $admin = actingAsRole('Super Administrador');
    ActivityLog::create(['action' => 'created', 'description' => 'Registro para exportar', 'user_id' => $admin->id]);

    $response = exportActivityLogOverHttp();

    $response->assertOk();
    expect($response->json('components.0.effects.download.name'))->toEndWith('.xlsx')
        ->and($response->json('components.0.effects.download.content'))->not->toBeEmpty();
});

test('a user blocked in the middle of the session is sent to the login when exporting and gets no download', function () {
    $admin = actingAsRole('Super Administrador');
    ActivityLog::create(['action' => 'created', 'description' => 'Registro para exportar', 'user_id' => $admin->id]);
    // O snapshot é gerado antes do bloqueio: é a tela que já estava aberta no navegador.
    $snapshot = json_encode(Livewire::test(ActivityLogIndex::class)->snapshot);

    $admin->forceFill(['status' => UserStatus::Blocked])->save();

    $response = $this->postJson(app('livewire')->getUpdateUri(), [
        'components' => [['snapshot' => $snapshot, 'updates' => [], 'calls' => [['path' => '', 'method' => 'exportExcel', 'params' => []]]]],
    ], ['X-Livewire' => '1']);

    $response->assertRedirect(route('login'));
    expect($response->getContent())->not->toContain('download');
    $this->assertGuest();
});

test('the SSO callback with a state that does not match the one the login started with goes back to the login and logs nobody in', function (?string $sessionState, ?string $returnedState) {
    configureKeycloak();
    Log::spy();
    User::factory()->create(['email' => 'ana.souza@defensoria.test', 'status' => UserStatus::Active]);

    // Provedor real do Socialite (sem mock): a conferência do "state" acontece antes de qualquer
    // chamada de rede, então o código de autorização nem chega a ser trocado por um token.
    $request = $this->withSession($sessionState === null ? [] : ['state' => $sessionState]);

    $request->get(route('sso.callback', array_filter(['code' => 'codigo-de-autorizacao', 'state' => $returnedState])))
        ->assertRedirect(route('login'))
        ->assertSessionHas('login_error', 'Não foi possível concluir o login institucional. Tente novamente.');

    $this->assertGuest();
    Log::shouldHaveReceived('error')->once();
})->with([
    'state forged by a third party' => ['estado-esperado', 'estado-forjado'],
    'state missing from the return' => ['estado-esperado', null],
    'no state stored in the session' => [null, 'qualquer-estado'],
]);

test('a soft-deleted account that kept its keycloak id is not resurrected by the SSO callback', function () {
    $this->seed(AclSeeder::class);
    $deleted = User::factory()->create(['email' => 'ana.souza@defensoria.test', 'username' => 'ana.souza', 'status' => UserStatus::Active]);
    $deleted->forceFill(['keycloak_id' => 'kc-sub-1'])->save();
    $deleted->assignRole('Administrador');
    $deleted->delete();
    fakeKeycloakIdentity();

    // A conta excluída não entra, nem recupera papéis: a pessoa cai numa conta nova, bloqueada, à espera do administrador.
    $this->get(route('sso.callback'))->assertRedirect(route('sso.pending'));

    $this->assertGuest();
    $this->assertSoftDeleted($deleted);

    $fresh = User::where('keycloak_id', 'kc-sub-1')->sole();
    expect($fresh->is($deleted))->toBeFalse()
        ->and($fresh->status)->toBe(UserStatus::Blocked)
        ->and($fresh->roles)->toBeEmpty()
        ->and(User::withTrashed()->where('keycloak_id', 'kc-sub-1')->count())->toBe(2);
});
