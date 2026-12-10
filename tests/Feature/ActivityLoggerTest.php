<?php

use App\Models\Article;
use App\Models\BirthdayBanner;
use App\Models\CouncilProcess;
use App\Models\DocumentCategory;
use App\Models\Event;
use App\Models\EventCategory;
use App\Models\PhotoAlbum;
use App\Models\TrainingCategory;
use App\Models\User;
use App\Services\ActivityLogger;
use Carbon\Carbon;
use Spatie\Permission\Models\Role;

test('created logs the action with the authenticated user and a default description', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $article = Article::factory()->create(['title' => 'Primeira Notícia']);

    $log = ActivityLogger::created($article);

    expect($log->action)->toBe('created')
        ->and($log->subject_type)->toBe(Article::class)
        ->and($log->subject_id)->toBe($article->id)
        ->and($log->user_id)->toBe($user->id)
        ->and($log->description)->toBe('Mural "Primeira Notícia" criado(a)');
});

test('created accepts a custom description', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $article = Article::factory()->create();

    $log = ActivityLogger::created($article, 'Descrição customizada');

    expect($log->description)->toBe('Descrição customizada');
});

test('updated stores the field-level changes', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $article = Article::factory()->create();

    $log = ActivityLogger::updated($article, ['title' => ['old' => 'Antigo', 'new' => 'Novo']], 'Mural "Novo" atualizado');

    expect($log->action)->toBe('updated')
        ->and($log->changes)->toBe(['title' => ['old' => 'Antigo', 'new' => 'Novo']])
        ->and($log->description)->toBe('Mural "Novo" atualizado');
});

test('activated and deactivated log the correct action', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $article = Article::factory()->create(['title' => 'Nota']);

    $activated = ActivityLogger::activated($article);
    $deactivated = ActivityLogger::deactivated($article);

    expect($activated->action)->toBe('activated')
        ->and($deactivated->action)->toBe('deactivated');
});

test('deleted logs the action without needing the subject to still exist', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $article = Article::factory()->create(['title' => 'Removida']);
    $articleId = $article->id;
    $article->delete();

    $log = ActivityLogger::deleted($article);

    expect($log->action)->toBe('deleted')
        ->and($log->subject_id)->toBe($articleId)
        ->and($log->description)->toBe('Mural "Removida" excluído(a)');
});

test('diff only includes fields that actually changed', function () {
    $article = Article::factory()->create(['title' => 'Antigo', 'excerpt' => 'Resumo']);

    $changes = ActivityLogger::diff($article, ['title' => 'Novo', 'excerpt' => 'Resumo']);

    expect($changes)->toBe(['title' => ['old' => 'Antigo', 'new' => 'Novo']]);
});

test('diff returns an empty array when nothing changed', function () {
    $article = Article::factory()->create(['title' => 'Igual']);

    $changes = ActivityLogger::diff($article, ['title' => 'Igual']);

    expect($changes)->toBe([]);
});

test('logging without an authenticated user records a null user_id', function () {
    $article = Article::factory()->create();

    $log = ActivityLogger::created($article);

    expect($log->user_id)->toBeNull();
});

test('created names a council process by its SEI number and a birthday banner by its month', function (Closure $makeSubject, string $expected) {
    expect(ActivityLogger::created($makeSubject())->description)->toBe($expected);
})->with([
    'processo do Conselho' => [fn () => CouncilProcess::factory()->create(['sei_number' => '2025.0.000019186-8']), 'Processo do Conselho "2025.0.000019186-8" criado(a)'],
    'banner de aniversário' => [fn () => BirthdayBanner::factory()->create(['month' => 3]), 'Banner de Aniversário "Março" criado(a)'],
]);

test('created gives the categories, folders and roles a readable name', function (Closure $makeSubject, string $expected) {
    expect(ActivityLogger::created($makeSubject())->description)->toBe($expected);
})->with([
    'categoria de capacitação' => [fn () => TrainingCategory::factory()->create(['name' => 'Treinamento']), 'Categoria de Capacitação "Treinamento" criado(a)'],
    'categoria de evento' => [fn () => EventCategory::factory()->create(['name' => 'Reunião']), 'Categoria de Evento "Reunião" criado(a)'],
    'pasta de documentos' => [fn () => DocumentCategory::factory()->create(['name' => 'Portarias']), 'Pasta de Documentos "Portarias" criado(a)'],
    'papel' => [fn () => Role::create(['name' => 'Auditoria', 'guard_name' => 'web']), 'Papel "Auditoria" criado(a)'],
]);

test('diff sees a date and its text form as the same value', function () {
    $album = PhotoAlbum::factory()->create(['event_date' => '1990-05-17']);

    expect(ActivityLogger::diff($album, ['event_date' => '1990-05-17']))->toBe([]);
});

test('diff sees a moment and its datetime-local text as the same value', function () {
    $event = Event::factory()->create(['starts_at' => '2026-11-10 09:00:00']);

    expect(ActivityLogger::diff($event, ['starts_at' => '2026-11-10T09:00']))->toBe([]);
});

test('diff sees two equal moments as the same value', function () {
    $event = Event::factory()->create(['starts_at' => '2026-11-10 09:00:00']);

    expect(ActivityLogger::diff($event, ['starts_at' => Carbon::parse('2026-11-10 09:00:00')]))->toBe([]);
});

test('diff records a changed date as plain text in the format of the new value', function () {
    $album = PhotoAlbum::factory()->create(['event_date' => '1990-05-17']);

    expect(ActivityLogger::diff($album, ['event_date' => '1991-06-18']))->toBe(['event_date' => ['old' => '1990-05-17', 'new' => '1991-06-18']]);
});

test('diff records a changed moment with date and time, never as a Carbon object', function (mixed $newValue) {
    $event = Event::factory()->create(['starts_at' => '2026-11-10 09:00:00']);

    expect(ActivityLogger::diff($event, ['starts_at' => $newValue]))->toBe(['starts_at' => ['old' => '2026-11-10 09:00:00', 'new' => '2026-11-10 14:30:00']]);
})->with([
    'text from the datetime-local field' => '2026-11-10T14:30',
    'text with seconds' => '2026-11-10 14:30:00',
    'Carbon instance' => fn () => Carbon::parse('2026-11-10 14:30:00'),
]);

test('diff records a date that was filled in or cleared as plain text', function () {
    $withoutDate = PhotoAlbum::factory()->create(['event_date' => null]);
    $withDate = PhotoAlbum::factory()->create(['event_date' => '1990-05-17']);

    expect(ActivityLogger::diff($withoutDate, ['event_date' => '1991-06-18']))->toBe(['event_date' => ['old' => null, 'new' => '1991-06-18']])
        ->and(ActivityLogger::diff($withDate, ['event_date' => null]))->toBe(['event_date' => ['old' => '1990-05-17 00:00:00', 'new' => null]]);
});

test('diff sees the same moment written in another timezone as the same value', function () {
    $event = Event::factory()->create(['starts_at' => '2026-11-10 09:00:00']);
    $sameMomentElsewhere = Carbon::parse('2026-11-10 09:00:00')->setTimezone('Pacific/Auckland');

    expect(ActivityLogger::diff($event, ['starts_at' => $sameMomentElsewhere]))->toBe([]);
});
