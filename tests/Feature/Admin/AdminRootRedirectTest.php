<?php

use App\Models\User;

test('an admin visiting /admin is redirected to the dashboard', function () {
    actingAsRole('Administrador');

    $this->get('/admin')->assertRedirect(route('dashboard'));
});

test('a guest visiting /admin is redirected to login', function () {
    $this->get('/admin')->assertRedirect(route('login'));
});

test('a user without admin access visiting /admin is forbidden', function () {
    $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();
});
