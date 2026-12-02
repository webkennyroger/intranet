<?php

use App\Models\Photo;
use App\Models\PhotoAlbum;

/**
 * A lista de fotos do lightbox fica UMA vez num atributo data-lightbox-items da
 * grade (antes cada miniatura repetia a lista inteira no próprio @click, e o
 * HTML crescia com o quadrado do número de fotos: ~1,5 MB com 100 fotos). Só um
 * clique de verdade prova que o lightbox ainda abre na foto certa e que dá para
 * navegar pelas outras.
 */
test('clicking a photo of the site album opens the lightbox on that photo and lets you move through the others', function () {
    actingAsRole('Administrador');

    $album = PhotoAlbum::factory()->create(['title' => 'Álbum do Lightbox']);

    foreach (['um.png', 'dois.png', 'tres.png'] as $index => $file) {
        Photo::factory()->for($album, 'album')->create([
            'image_path' => publicTestImage($file),
            'caption' => 'Foto '.($index + 1),
            'order' => $index + 1,
        ]);
    }

    // Caminho relativo (não route()): ver o comentário em ArticleEditorFeaturesTest.
    $page = visit('/fotos/'.$album->id);

    $page->click('[data-lightbox-items] button >> nth=1')->wait(1);
    $page->assertSee('2 / 3');

    $page->click('[title="Próxima"]')->wait(1);
    $page->assertSee('3 / 3');

    $page->assertNoJavascriptErrors();
});
