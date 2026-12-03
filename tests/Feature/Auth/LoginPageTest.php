<?php

use App\Livewire\Site\Auth\Login;
use Livewire\Livewire;

test('the login page offers the institutional login as the main action', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('Entrar com a conta institucional')
        ->assertSee('href="'.route('sso.redirect').'"', false);
});

test('the e-mail and password form is the administrator access and starts collapsed', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('Acesso do administrador (e-mail e senha)')
        ->assertSee('id="admin-password-form"', false)
        ->assertSee('x-show="open"', false);

    Livewire::test(Login::class)->assertSet('showPasswordForm', false);
});

test('the login page applies the saved theme and the brand colors before the first paint', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee("localStorage.getItem('theme')", false)
        ->assertSee('--brand-primary:', false);
});

test('the login page shows no alert when there is nothing to report', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertDontSee('role="alert"', false)
        ->assertDontSee('role="status"', false);
});

test('the login page explains why the session was ended', function () {
    $this->withSession(['status' => 'Sua conta está bloqueada. Procure o administrador.'])
        ->get(route('login'))
        ->assertOk()
        ->assertSee('Sua conta está bloqueada. Procure o administrador.')
        ->assertSee('role="status"', false);
});

test('the pending page names the person and tells them to look for an administrator', function () {
    $this->withSession(['sso_pending_name' => 'Ana Souza'])
        ->get(route('sso.pending'))
        ->assertOk()
        ->assertSee('Acesso aguardando liberação')
        ->assertSee('Ana Souza')
        ->assertSee('Procure o administrador do sistema')
        ->assertSee('href="'.route('login').'"', false);
});

test('the pending page works without a name too', function () {
    $this->get(route('sso.pending'))
        ->assertOk()
        ->assertSee('Acesso aguardando liberação')
        ->assertSee('identificação institucional foi reconhecida');
});

test('the pending page escapes the name that comes from Keycloak', function () {
    $this->withSession(['sso_pending_name' => '<script>alert(1)</script>'])
        ->get(route('sso.pending'))
        ->assertOk()
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee(e('<script>alert(1)</script>'), false);
});
