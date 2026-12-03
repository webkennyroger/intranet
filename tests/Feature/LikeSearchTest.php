<?php

use App\Models\Document;
use App\Services\LikeSearch;

it('escapa % _ e ! no padrão LIKE', function () {
    expect(LikeSearch::pattern('100%_a!'))->toBe('%100!%!_a!!%');
});

it('trata % e _ como texto puro na consulta', function () {
    Document::factory()->create(['title' => 'Relatório anual']);
    Document::factory()->create(['title' => 'Meta 100% cumprida']);
    Document::factory()->create(['title' => 'arquivo_final']);

    expect(LikeSearch::apply(Document::query(), ['title'], '_')->pluck('title')->all())->toBe(['arquivo_final'])
        ->and(LikeSearch::apply(Document::query(), ['title'], '%')->pluck('title')->all())->toBe(['Meta 100% cumprida'])
        ->and(LikeSearch::apply(Document::query(), ['title'], 'relatorio')->count())->toBe(1);
});
