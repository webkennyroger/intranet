<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * O SQLite não cria índice para chave estrangeira (o MySQL cria): sem estes
 * índices, cada tela que busca "as respostas deste tópico", "os comentários
 * deste artigo", "as fotos deste álbum" etc. lê a tabela inteira, e a
 * exclusão em cascata de um pai faz o mesmo por filho. Entram também os
 * índices das listagens por data (eventos publicados, histórico de atividades).
 *
 * Cada índice tem nome explícito e só é criado (ou removido) se faltar (ou
 * existir), então rodar a migration de novo, ou num banco que já tenha algum
 * deles, não falha. Não entram o par (article_id, category_id) de
 * article_category, já coberto pela chave primária composta, nem os índices
 * que já existiam (artigos publicados, ação do histórico, curtidas).
 */
return new class extends Migration
{
    /**
     * Nome do índice => [tabela, colunas].
     *
     * @var array<string, array{0: string, 1: list<string>}>
     */
    private const INDEXES = [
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

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach (self::INDEXES as $name => [$table, $columns]) {
            if (! Schema::hasIndex($table, $name)) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->index($columns, $name));
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (self::INDEXES as $name => [$table]) {
            if (Schema::hasIndex($table, $name)) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropIndex($name));
            }
        }
    }
};
