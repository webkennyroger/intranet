<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O SQLite não indexa chave estrangeira: a migration cria os índices que
 * faltavam para as buscas por pai (respostas de um tópico, comentários de um
 * artigo...) e para as listagens por data. Estes testes conferem que cada
 * índice existe com as colunas certas, que as consultas passam a usá-los e que
 * a migration pode ser repetida e desfeita sem erro.
 */
function missingIndexesMigration(): Migration
{
    return require base_path('database/migrations/2026_12_03_090000_add_missing_foreign_key_and_listing_indexes.php');
}

/**
 * Nome do índice => [tabela, colunas].
 *
 * @return array<string, array{0: string, 1: list<string>}>
 */
function expectedMissingIndexes(): array
{
    return [
        'forum_replies_forum_topic_id_index' => ['forum_replies', ['forum_topic_id']],
        'comments_article_id_parent_id_index' => ['comments', ['article_id', 'parent_id']],
        'photos_photo_album_id_order_index' => ['photos', ['photo_album_id', 'order']],
        'article_category_category_id_index' => ['article_category', ['category_id']],
        'documents_document_category_id_index' => ['documents', ['document_category_id']],
        'trainings_training_category_id_index' => ['trainings', ['training_category_id']],
        'events_event_category_id_index' => ['events', ['event_category_id']],
        'events_is_published_starts_at_index' => ['events', ['is_published', 'starts_at']],
        'activity_logs_created_at_index' => ['activity_logs', ['created_at']],
        'activity_logs_user_id_index' => ['activity_logs', ['user_id']],
    ];
}

test('the migration creates every missing index on the right columns', function () {
    foreach (expectedMissingIndexes() as $name => [$table, $columns]) {
        $index = collect(Schema::getIndexes($table))->firstWhere('name', $name);

        expect($index)->not->toBeNull("índice {$name} ausente")
            ->and($index['columns'])->toBe($columns);
    }
});

test('the queries by parent and by date use the new indexes', function (string $sql, string $index) {
    $plan = collect(DB::select("EXPLAIN QUERY PLAN {$sql}"))->pluck('detail')->implode(' | ');

    expect($plan)->toContain($index);
})->with([
    'replies of a topic' => ['select * from forum_replies where forum_topic_id = 1', 'forum_replies_forum_topic_id_index'],
    'comments of an article' => ['select * from comments where article_id = 1 and parent_id is null', 'comments_article_id_parent_id_index'],
    'photos of an album' => ['select * from photos where photo_album_id = 1 order by "order"', 'photos_photo_album_id_order_index'],
    'articles of a category' => ['select * from article_category where category_id = 1', 'article_category_category_id_index'],
    'documents of a category' => ['select * from documents where document_category_id = 1', 'documents_document_category_id_index'],
    'trainings of a category' => ['select * from trainings where training_category_id = 1', 'trainings_training_category_id_index'],
    'events of a category' => ['select * from events where event_category_id = 1', 'events_event_category_id_index'],
    'published events by date' => ['select * from events where is_published = 1 and starts_at >= \'2026-01-01\'', 'events_is_published_starts_at_index'],
    'logs by date' => ['select * from activity_logs order by created_at desc limit 10', 'activity_logs_created_at_index'],
    'logs of a user' => ['select * from activity_logs where user_id = 1', 'activity_logs_user_id_index'],
]);

test('the migration can be reverted and run again, and running it twice does not fail', function () {
    $migration = missingIndexesMigration();

    $migration->down();
    foreach (expectedMissingIndexes() as $name => [$table]) {
        expect(Schema::hasIndex($table, $name))->toBeFalse("índice {$name} não foi removido");
    }

    $migration->down();
    $migration->up();
    $migration->up();

    foreach (expectedMissingIndexes() as $name => [$table]) {
        expect(Schema::hasIndex($table, $name))->toBeTrue("índice {$name} não foi recriado");
    }
});

test('reverting the migration keeps the indexes that already existed', function () {
    missingIndexesMigration()->down();

    expect(Schema::hasIndex('activity_logs', 'activity_logs_action_index'))->toBeTrue()
        ->and(Schema::hasIndex('articles', 'articles_is_published_published_at_index'))->toBeTrue()
        ->and(Schema::hasIndex('likes', 'likes_likeable_type_likeable_id_index'))->toBeTrue();
});
