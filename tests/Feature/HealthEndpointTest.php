<?php

test('the health endpoint responds successfully for a guest', function () {
    $response = $this->get('/up');

    $response->assertOk();
    // O /up é o health check do framework (usado pelo Docker/balanceador): devolve a
    // página HTML própria dele, não a tela de login nem um redirecionamento.
    expect($response->headers->get('Content-Type'))->toContain('text/html');
});
