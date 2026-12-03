<?php

use App\Models\Article;
use Illuminate\Support\Facades\Storage;

test('public files are linked without a host, so they load from whatever address the site is opened at', function () {
    config(['app.url' => 'http://localhost']);

    expect(Storage::disk('public')->url('articles/capa.jpg'))->toBe('/storage/articles/capa.jpg');
});

test('the image of an article is a relative URL even when APP_URL points to another host', function () {
    config(['app.url' => 'http://localhost']);
    $article = Article::factory()->create(['featured_image' => 'articles/capa.jpg']);

    expect($article->featuredImageUrl())->toBe('/storage/articles/capa.jpg');
});
