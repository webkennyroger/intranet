<?php

use App\Livewire\Site\Noticias\NoticiasIndex;
use App\Models\Article;
use App\Models\Category;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Livewire\Livewire;

// Relógio congelado: os testes comparam mês/dia/hora (ex.: "hoje", "neste mês", "últimos 7 dias"),
// e rodar na virada do dia/mês/ano os tornaria instáveis.
beforeEach(fn () => $this->travelTo('2026-06-15 10:00:00'));

test('the notícias page only shows published articles in the Notícia category', function () {
    $this->seed(CategorySeeder::class);
    $user = User::factory()->create();
    $noticiaCategory = Category::where('slug', 'noticia')->first();
    $otherCategory = Category::factory()->create();

    Article::factory()->hasAttached($noticiaCategory)->create(['title' => 'Notícia Oficial', 'is_published' => true, 'published_at' => now()]);
    Article::factory()->hasAttached($otherCategory)->create(['title' => 'Artigo de Outra Categoria', 'is_published' => true, 'published_at' => now()]);
    Article::factory()->hasAttached($noticiaCategory)->create(['title' => 'Notícia Rascunho', 'is_published' => false]);

    $this->actingAs($user)->get(route('noticias.index'))
        ->assertOk()
        ->assertSee('Notícia Oficial')
        ->assertDontSee('Artigo de Outra Categoria')
        ->assertDontSee('Notícia Rascunho');
});

test('searching the notícias page filters by title', function () {
    $this->seed(CategorySeeder::class);
    $user = User::factory()->create();
    $noticiaCategory = Category::where('slug', 'noticia')->first();
    Article::factory()->hasAttached($noticiaCategory)->create(['title' => 'Protocolo de Atendimento', 'is_published' => true, 'published_at' => now()]);
    Article::factory()->hasAttached($noticiaCategory)->create(['title' => 'Outro Comunicado', 'is_published' => true, 'published_at' => now()]);

    $this->actingAs($user);
    $component = Livewire::test(NoticiasIndex::class)->set('search', 'Protocolo');

    expect($component->instance()->articles->pluck('title')->all())->toBe(['Protocolo de Atendimento']);
});

test('filtering the notícias page by archive year shows only that year', function () {
    $this->seed(CategorySeeder::class);
    $user = User::factory()->create();
    $noticiaCategory = Category::where('slug', 'noticia')->first();
    Article::factory()->hasAttached($noticiaCategory)->create(['title' => 'De 2024', 'is_published' => true, 'published_at' => '2024-05-01']);
    Article::factory()->hasAttached($noticiaCategory)->create(['title' => 'De 2025', 'is_published' => true, 'published_at' => '2025-05-01']);

    $this->actingAs($user);
    $component = Livewire::test(NoticiasIndex::class)->set('year', '2024');

    expect($component->instance()->articles->pluck('title')->all())->toBe(['De 2024']);
});

test('a reader can like a notícia from the notícias page', function () {
    $this->seed(CategorySeeder::class);
    $user = User::factory()->create();
    $noticiaCategory = Category::where('slug', 'noticia')->first();
    $article = Article::factory()->hasAttached($noticiaCategory)->create(['is_published' => true, 'published_at' => now()]);

    $this->actingAs($user);
    Livewire::test(NoticiasIndex::class)->call('toggleLike', $article->id);

    expect($article->isLikedBy($user))->toBeTrue();
});

test('the "Mais Lidas" box ranks the notícias by views, not by likes', function () {
    $this->seed(CategorySeeder::class);
    $noticiaCategory = Category::where('slug', 'noticia')->first();
    $published = ['is_published' => true, 'published_at' => now()];
    Article::factory()->hasAttached($noticiaCategory)->create([...$published, 'title' => 'Intermediária', 'views_count' => 10]);
    Article::factory()->hasAttached($noticiaCategory)->create([...$published, 'title' => 'Nunca aberta', 'views_count' => 0]);
    Article::factory()->hasAttached($noticiaCategory)->create([...$published, 'title' => 'Mais lida', 'views_count' => 50]);
    $mostLiked = Article::factory()->hasAttached($noticiaCategory)->create([...$published, 'title' => 'Mais curtida', 'views_count' => 2]);
    $mostLiked->likedByUsers()->attach(User::factory()->count(3)->create()->pluck('id'));

    $this->actingAs(User::factory()->create());
    $popularPosts = Livewire::test(NoticiasIndex::class)->viewData('popularPosts');

    expect($popularPosts->pluck('title')->all())->toBe(['Mais lida', 'Intermediária', 'Mais curtida']);
});

test('in the "Mais Lidas" box the most recent notícia comes first when views are tied', function () {
    $this->seed(CategorySeeder::class);
    $noticiaCategory = Category::where('slug', 'noticia')->first();
    Article::factory()->hasAttached($noticiaCategory)->create(['title' => 'Mais antiga', 'is_published' => true, 'published_at' => now()->subDays(5)]);
    Article::factory()->hasAttached($noticiaCategory)->create(['title' => 'Mais recente', 'is_published' => true, 'published_at' => now()]);

    $this->actingAs(User::factory()->create());
    $popularPosts = Livewire::test(NoticiasIndex::class)->viewData('popularPosts');

    expect($popularPosts->pluck('title')->all())->toBe(['Mais recente', 'Mais antiga']);
});

test('the popular tags widget appears on the notícias page and links to the tag page', function () {
    $this->seed(CategorySeeder::class);
    $user = User::factory()->create();
    $noticiaCategory = Category::where('slug', 'noticia')->first();
    Article::factory()->hasAttached($noticiaCategory)->create(['is_published' => true, 'published_at' => now()]);

    $response = $this->actingAs($user)->get(route('noticias.index'));

    $response->assertSee('href="'.route('mural.tag', $noticiaCategory->name).'"', false);
});

test('the notícias page has no edit, delete or create controls', function () {
    $this->seed(CategorySeeder::class);
    $user = User::factory()->create();
    $noticiaCategory = Category::where('slug', 'noticia')->first();
    Article::factory()->hasAttached($noticiaCategory)->create(['is_published' => true, 'published_at' => now()]);

    $response = $this->actingAs($user)->get(route('noticias.index'));

    $response->assertDontSee('Nova notícia')
        ->assertDontSee('wire:click="delete', false)
        ->assertDontSee('wire:click="togglePublish', false);
});
