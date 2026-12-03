<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;

test('every placeholder sidebar route resolves to a 200 response for an authenticated user', function () {
    $user = User::factory()->create();
    $visited = 0;

    foreach (config('sidebar') as $section) {
        foreach ($section['items'] ?? [$section] as $item) {
            if (! str_starts_with($item['route'], 'placeholder.')) {
                continue;
            }

            $this->actingAs($user)
                ->get($item['uri'])
                ->assertStatus(200)
                ->assertSee($item['label'])
                ->assertSee('Esta seção está em construção.');
            $visited++;
        }
    }

    // O laço não pode passar "vazio": toda rota "placeholder.*" registrada foi visitada.
    $registered = collect(Route::getRoutes()->getRoutesByName())
        ->keys()
        ->filter(fn (string $name) => str_starts_with($name, 'placeholder.'))
        ->count();

    expect($visited)->toBe($registered);
});

test('a guest is redirected to login from a placeholder route', function () {
    $this->get('/mural')->assertRedirect(route('login'));
});
