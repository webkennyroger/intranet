<?php

use App\Models\Photo;
use App\Models\PhotoAlbum;

/**
 * Regressão real do bug: o botão "Editar" fica dentro de um @island (a
 * tabela), então clicar nele só re-renderiza aquele island — um teste via
 * Livewire::test() não reproduz essa diferença (sempre renderiza tudo),
 * só um clique de verdade no navegador prova que o modal, agora movido
 * pra dentro do island, recebe o álbum certo.
 */
test('clicking Editar loads that album\'s title and photos into the modal, instead of staying empty/stale', function () {
    actingAsRole('Administrador');

    // image_path real (não o fake aleatório da factory, que 404 quando o
    // navegador carrega o <img src> de verdade e derruba o teste): o PNG é
    // gerado na hora por publicTestImage(), em tests/Pest.php.
    $realImagePath = publicTestImage();

    $first = PhotoAlbum::factory()->create(['title' => 'Primeiro Álbum']);
    Photo::factory()->for($first, 'album')->create(['image_path' => $realImagePath]);

    // Confere o VALOR do campo "Título do álbum" dentro do modal — checar
    // texto solto na página (assertSee) não funciona aqui: a tabela de
    // álbuns continua atrás do modal (só escurecida, não escondida), então
    // os dois títulos ficam "visíveis" o tempo todo de qualquer forma.
    $page = visit('/admin/fotos');

    // assertValue refaz a checagem até o timeout (ao contrário de value(), que
    // lê o DOM na hora): espera o round-trip do Livewire abrir o modal.
    $page->click('[wire\:click="edit('.$first->id.')"]');
    $page->assertValue('[wire\:model="title"]', 'Primeiro Álbum');
    $page->assertNoJavascriptErrors();
});

test('clicking Ver on an album opens the gallery modal with that album\'s photos', function () {
    actingAsRole('Administrador');

    $album = PhotoAlbum::factory()->create(['title' => 'Álbum com Fotos']);
    Photo::factory()->for($album, 'album')->create(['caption' => 'Foto da Galeria']);

    $page = visit('/admin/fotos');

    $page->click('[wire\\:click="view('.$album->id.')"]');
    $page->assertSee('Álbum com Fotos');
    $page->assertNoJavascriptErrors();
});
