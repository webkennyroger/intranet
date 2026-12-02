<?php

use App\Enums\UserStatus;
use App\Livewire\Admin\Dashboard;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

/**
 * Dispara uma ação do Dashboard pela rota real do Livewire (/livewire/update),
 * com todo o middleware do grupo "web" — o Livewire::test() não passa por ele.
 */
function callDashboardActionOverHttp(): TestResponse
{
    return test()->postJson(app('livewire')->getUpdateUri(), [
        'components' => [[
            'snapshot' => json_encode(Livewire::test(Dashboard::class)->snapshot),
            'updates' => [],
            'calls' => [['path' => '', 'method' => 'setNewsRange', 'params' => [6]]],
        ]],
    ], ['X-Livewire' => '1']);
}

test('a blocked user with a live session is sent to the login page on the next request', function () {
    $user = User::factory()->create(['status' => UserStatus::Blocked]);

    $this->actingAs($user)
        ->get(route('inicio'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('status', 'Sua conta está bloqueada. Procure o administrador.');

    $this->assertGuest();
});

test('the session of a blocked user is discarded and its CSRF token regenerated', function () {
    $user = User::factory()->create(['status' => UserStatus::Blocked]);

    $this->actingAs($user)
        ->withSession(['_token' => 'token-antigo', 'preferencia' => 'valor'])
        ->get(route('inicio'))
        ->assertSessionMissing('preferencia');

    expect(session()->token())->not->toBe('token-antigo');
});

test('a blocked user is sent to the login page when firing a Livewire action', function () {
    $admin = actingAsRole('Administrador');
    $admin->forceFill(['status' => UserStatus::Blocked])->save();

    callDashboardActionOverHttp()->assertRedirect(route('login'));

    $this->assertGuest();
});

test('an active user keeps the session and its Livewire actions keep working', function () {
    actingAsRole('Administrador');

    callDashboardActionOverHttp()->assertOk()->assertJsonStructure(['components' => [['snapshot', 'effects']]]);

    $this->assertAuthenticated();
});

test('the login page tells a blocked user why the session ended', function () {
    $user = User::factory()->create(['status' => UserStatus::Blocked]);

    $this->actingAs($user)
        ->followingRedirects()
        ->get(route('inicio'))
        ->assertSee('Sua conta está bloqueada. Procure o administrador.');
});
