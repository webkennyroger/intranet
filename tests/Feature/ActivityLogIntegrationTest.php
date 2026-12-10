<?php

use App\Livewire\Admin\Articles\ArticleForm;
use App\Livewire\Admin\Articles\ArticleIndex;
use App\Livewire\Admin\Documents\DocumentForm;
use App\Livewire\Admin\Documents\DocumentIndex;
use App\Livewire\Admin\Events\EventForm;
use App\Livewire\Admin\Events\EventIndex;
use App\Livewire\Admin\Forum\AdminForumIndex;
use App\Livewire\Admin\Photos\PhotoAlbumForm;
use App\Livewire\Admin\Photos\PhotoAlbumIndex;
use App\Livewire\Admin\Services\ServiceLinkForm;
use App\Livewire\Admin\Services\ServiceLinkIndex;
use App\Livewire\Admin\Trainings\TrainingForm;
use App\Livewire\Admin\Trainings\TrainingIndex;
use App\Livewire\Admin\Users\UserIndex;
use App\Livewire\Admin\Videos\VideoForm;
use App\Livewire\Admin\Videos\VideoIndex;
use App\Models\ActivityLog;
use App\Models\Article;
use App\Models\Document;
use App\Models\Event;
use App\Models\EventCategory;
use App\Models\ForumTopic;
use App\Models\PhotoAlbum;
use App\Models\ServiceLink;
use App\Models\Training;
use App\Models\User;
use App\Models\Video;
use Database\Seeders\AclSeeder;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

function actingAsSuperAdminForLogging(): User
{
    test()->seed(AclSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('Super Administrador');
    test()->actingAs($admin);

    return $admin;
}

test('creating, unpublishing and republishing an article logs each action', function () {
    actingAsSuperAdminForLogging();

    Livewire::test(ArticleForm::class)
        ->set('title', 'Nota de Imprensa')
        ->set('excerpt', 'Resumo')
        ->set('body', '<p>Corpo</p>')
        ->set('coverColor', '#064e3b')
        ->set('coverIcon', 'newspaper')
        ->call('save');

    // Artigo novo já entra publicado, então o log de criação já basta aqui.
    $article = Article::where('title', 'Nota de Imprensa')->first();
    expect($article->is_published)->toBeTrue()
        ->and(ActivityLog::where('action', 'created')->where('subject_id', $article->id)->exists())->toBeTrue();

    Livewire::test(ArticleIndex::class)->call('togglePublish', $article->id);
    expect(ActivityLog::where('action', 'deactivated')->where('subject_id', $article->id)->exists())->toBeTrue();

    Livewire::test(ArticleIndex::class)->call('togglePublish', $article->id);
    expect(ActivityLog::where('action', 'activated')->where('subject_id', $article->id)->exists())->toBeTrue();

    Livewire::test(ArticleIndex::class)->call('delete', $article->id);
    expect(ActivityLog::where('action', 'deleted')->where('subject_id', $article->id)->exists())->toBeTrue();
});

test('updating an article logs the changed fields', function () {
    actingAsSuperAdminForLogging();
    $article = Article::factory()->create(['title' => 'Antigo']);

    Livewire::test(ArticleForm::class, ['article' => $article])
        ->set('title', 'Novo')
        ->call('save');

    $log = ActivityLog::where('action', 'updated')->where('subject_id', $article->id)->first();
    expect($log)->not->toBeNull()
        ->and($log->changes['title'])->toBe(['old' => 'Antigo', 'new' => 'Novo']);
});

test('document create, publish toggle and delete are logged', function () {
    actingAsSuperAdminForLogging();

    Livewire::test(DocumentForm::class)
        ->set('title', 'Edital')
        ->set('files', [UploadedFile::fake()->create('edital.pdf', 10)])
        ->call('save');

    $document = Document::where('title', 'Edital')->first();
    expect(ActivityLog::where('action', 'created')->where('subject_id', $document->id)->exists())->toBeTrue();

    Livewire::test(DocumentIndex::class)->call('togglePublish', $document->id);
    expect(ActivityLog::whereIn('action', ['activated', 'deactivated'])->where('subject_id', $document->id)->exists())->toBeTrue();

    Livewire::test(DocumentIndex::class)->call('delete', $document->id);
    expect(ActivityLog::where('action', 'deleted')->where('subject_id', $document->id)->exists())->toBeTrue();
});

test('service link create, activation toggle and delete are logged', function () {
    actingAsSuperAdminForLogging();

    Livewire::test(ServiceLinkForm::class)
        ->set('title', 'Vade Mecum')
        ->set('icon', 'book-open')
        ->set('url', 'https://example.com')
        ->call('save');

    $link = ServiceLink::where('title', 'Vade Mecum')->first();
    expect(ActivityLog::where('action', 'created')->where('subject_id', $link->id)->exists())->toBeTrue();

    Livewire::test(ServiceLinkIndex::class)->call('toggleActive', $link->id);
    expect(ActivityLog::where('action', 'deactivated')->where('subject_id', $link->id)->exists())->toBeTrue();

    Livewire::test(ServiceLinkIndex::class)->call('delete', $link->id);
    expect(ActivityLog::where('action', 'deleted')->where('subject_id', $link->id)->exists())->toBeTrue();
});

test('photo album create, publish toggle and delete are logged', function () {
    actingAsSuperAdminForLogging();

    Livewire::test(PhotoAlbumForm::class)
        ->set('title', 'Confraternização')
        ->call('save');

    $album = PhotoAlbum::where('title', 'Confraternização')->first();
    expect(ActivityLog::where('action', 'created')->where('subject_id', $album->id)->exists())->toBeTrue();

    Livewire::test(PhotoAlbumIndex::class)->call('togglePublish', $album->id);
    expect(ActivityLog::whereIn('action', ['activated', 'deactivated'])->where('subject_id', $album->id)->exists())->toBeTrue();

    Livewire::test(PhotoAlbumIndex::class)->call('delete', $album->id);
    expect(ActivityLog::where('action', 'deleted')->where('subject_id', $album->id)->exists())->toBeTrue();
});

test('video create, publish toggle and delete are logged', function () {
    actingAsSuperAdminForLogging();

    Livewire::test(VideoForm::class)
        ->set('title', 'Boas Práticas')
        ->set('url', 'https://www.youtube.com/watch?v=abc123')
        ->call('save');

    $video = Video::where('title', 'Boas Práticas')->first();
    expect(ActivityLog::where('action', 'created')->where('subject_id', $video->id)->exists())->toBeTrue();

    Livewire::test(VideoIndex::class)->call('togglePublish', $video->id);
    expect(ActivityLog::whereIn('action', ['activated', 'deactivated'])->where('subject_id', $video->id)->exists())->toBeTrue();

    Livewire::test(VideoIndex::class)->call('delete', $video->id);
    expect(ActivityLog::where('action', 'deleted')->where('subject_id', $video->id)->exists())->toBeTrue();
});

test('event create and delete are logged', function () {
    actingAsSuperAdminForLogging();

    $category = EventCategory::factory()->create();

    Livewire::test(EventForm::class)
        ->set('title', 'Semana da Defensoria')
        ->set('startsAt', '2026-11-10T09:00')
        ->set('categoryId', $category->id)
        ->call('save');

    $event = Event::where('title', 'Semana da Defensoria')->first();
    expect(ActivityLog::where('action', 'created')->where('subject_id', $event->id)->exists())->toBeTrue();

    Livewire::test(EventIndex::class)->call('delete', $event->id);
    expect(ActivityLog::where('action', 'deleted')->where('subject_id', $event->id)->exists())->toBeTrue();
});

test('training create, publish toggle and delete are logged', function () {
    actingAsSuperAdminForLogging();

    Livewire::test(TrainingForm::class)
        ->set('title', 'LGPD na Prática')
        ->set('links.0.url', 'https://cursos.exemplo.com/lgpd')
        ->call('save');

    $training = Training::where('title', 'LGPD na Prática')->first();
    expect(ActivityLog::where('action', 'created')->where('subject_id', $training->id)->exists())->toBeTrue();

    Livewire::test(TrainingIndex::class)->call('togglePublish', $training->id);
    expect(ActivityLog::whereIn('action', ['activated', 'deactivated'])->where('subject_id', $training->id)->exists())->toBeTrue();

    Livewire::test(TrainingIndex::class)->call('delete', $training->id);
    expect(ActivityLog::where('action', 'deleted')->where('subject_id', $training->id)->exists())->toBeTrue();
});

test('changing the role of a user, blocking and deleting them are logged', function () {
    actingAsSuperAdminForLogging();

    $user = User::factory()->create()->assignRole('Administrador');

    Livewire::test(UserIndex::class)
        ->set("roleChoice.{$user->id}", 'Defensor')
        ->call('changeRole', $user->id);
    $roleLog = ActivityLog::where('action', 'updated')->where('subject_id', $user->id)->first();
    expect($roleLog)->not->toBeNull()
        ->and($roleLog->changes['role'])->toBe(['old' => 'Administrador', 'new' => 'Defensor']);

    Livewire::test(UserIndex::class)->call('toggleBlock', $user->id);
    expect(ActivityLog::where('action', 'deactivated')->where('subject_id', $user->id)->exists())->toBeTrue();

    Livewire::test(UserIndex::class)->call('delete', $user->id);
    expect(ActivityLog::where('action', 'deleted')->where('subject_id', $user->id)->exists())->toBeTrue();
});

test('deleting a forum topic from the admin moderation page is logged', function () {
    actingAsSuperAdminForLogging();
    $topic = ForumTopic::factory()->create(['title' => 'Tópico Teste']);

    Livewire::test(AdminForumIndex::class)->call('delete', $topic->id);

    expect(ActivityLog::where('action', 'deleted')->where('subject_id', $topic->id)->exists())->toBeTrue();
});

test('saving an event without changing anything does not log an update', function () {
    actingAsSuperAdminForLogging();
    $category = EventCategory::factory()->create();
    $event = Event::factory()->create(['event_category_id' => $category->id, 'starts_at' => '2026-11-10 09:00:00', 'ends_at' => '2026-11-10 11:30:00']);

    Livewire::test(EventForm::class, ['event' => $event])->call('save')->assertHasNoErrors();

    expect(ActivityLog::where('action', 'updated')->where('subject_id', $event->id)->exists())->toBeFalse();
});

test('rescheduling an event logs the old and the new moment as plain dates with time', function () {
    actingAsSuperAdminForLogging();
    $category = EventCategory::factory()->create();
    $event = Event::factory()->create(['event_category_id' => $category->id, 'starts_at' => '2026-11-10 09:00:00', 'ends_at' => '2026-11-10 11:30:00']);

    Livewire::test(EventForm::class, ['event' => $event])
        ->set('startsAt', '2026-11-10T14:30')
        ->set('endsAt', '2026-11-10T16:00')
        ->call('save')
        ->assertHasNoErrors();

    $log = ActivityLog::where('action', 'updated')->where('subject_id', $event->id)->sole();
    expect($log->changes)->toBe([
        'starts_at' => ['old' => '2026-11-10 09:00:00', 'new' => '2026-11-10 14:30:00'],
        'ends_at' => ['old' => '2026-11-10 11:30:00', 'new' => '2026-11-10 16:00:00'],
    ]);
});
