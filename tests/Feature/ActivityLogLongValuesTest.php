<?php

use App\Livewire\Admin\Articles\ArticleForm;
use App\Models\ActivityLog;
use App\Models\Article;
use App\Models\User;
use App\Services\ActivityLogger;
use Database\Seeders\AclSeeder;
use Livewire\Livewire;

/**
 * Editar um artigo gravava o corpo HTML antigo e o novo, inteiros, no
 * histórico a cada edição. Texto longo agora é cortado, mas a edição continua
 * aparecendo.
 */
test('editing the body of an article logs a truncated old and new body instead of the whole HTML', function () {
    test()->seed(AclSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('Super Administrador');
    test()->actingAs($admin);
    $oldBody = '<p>'.str_repeat('antigo ', 3000).'</p>';
    $article = Article::factory()->create(['body' => $oldBody]);

    Livewire::test(ArticleForm::class, ['article' => $article])
        ->set('body', '<p>'.str_repeat('novo ', 3000).'</p>')
        ->call('save');

    $log = ActivityLog::where('action', 'updated')->where('subject_id', $article->id)->first();
    expect($log)->not->toBeNull()
        ->and($log->changes)->toHaveKey('body')
        ->and(mb_strlen($log->changes['body']['old']))->toBeLessThan(700)
        ->and(mb_strlen($log->changes['body']['new']))->toBeLessThan(700)
        ->and($log->changes['body']['old'])->toStartWith('<p>antigo antigo')->toContain('caracteres no total')
        ->and($log->changes['body']['new'])->toStartWith('<p>novo novo')
        ->and(strlen((string) $log->getRawOriginal('changes')))->toBeLessThan(5000);
});

test('short values and non-text values are logged exactly as they were', function () {
    $article = Article::factory()->create();

    $log = ActivityLogger::updated($article, [
        'title' => ['old' => 'Antigo', 'new' => str_repeat('a', 500)],
        'views_count' => ['old' => 1, 'new' => 2],
        'custom_fields' => ['old' => [['label' => 'x']], 'new' => null],
        'permissions' => 'Todas as permissões concedidas',
    ]);

    expect($log->fresh()->changes)->toBe([
        'title' => ['old' => 'Antigo', 'new' => str_repeat('a', 500)],
        'views_count' => ['old' => 1, 'new' => 2],
        'custom_fields' => ['old' => [['label' => 'x']], 'new' => null],
        'permissions' => 'Todas as permissões concedidas',
    ]);
});

test('a change made after the kept excerpt still shows, through the total size', function () {
    $article = Article::factory()->create();
    $prefix = str_repeat('a', 600);

    $log = ActivityLogger::updated($article, ['body' => ['old' => $prefix.'x', 'new' => $prefix.'xyz']])->fresh();

    expect($log->changes['body']['old'])->not->toBe($log->changes['body']['new'])
        ->and($log->changes['body']['old'])->toContain('601 caracteres')
        ->and($log->changes['body']['new'])->toContain('603 caracteres');
});

test('truncation counts characters, not bytes, so accents are never cut in half', function () {
    $article = Article::factory()->create();

    $log = ActivityLogger::updated($article, ['body' => ['old' => 'a', 'new' => str_repeat('ç', 800)]])->fresh();

    expect($log->changes['body']['new'])->toStartWith(str_repeat('ç', 500).'…')
        ->and(mb_check_encoding($log->changes['body']['new'], 'UTF-8'))->toBeTrue();
});
