<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Os índices únicos de e-mail e de usuário passam a valer só entre os
 * usuários não excluídos (índices parciais "WHERE deleted_at IS NULL"): o
 * e-mail e o usuário de uma conta excluída (soft delete) podem ser
 * cadastrados de novo sem estourar a restrição única do banco.
 *
 * O Laravel não envolve migrations do SQLite numa transação; por isso up() e
 * down() abrem a sua própria, para que uma falha no meio não deixe a tabela
 * sem os índices únicos.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::transaction(function (): void {
            DB::statement('DROP INDEX users_email_unique');
            DB::statement('DROP INDEX users_username_unique');
            DB::statement('CREATE UNIQUE INDEX users_email_unique ON users (email) WHERE deleted_at IS NULL');
            DB::statement('CREATE UNIQUE INDEX users_username_unique ON users (username) WHERE deleted_at IS NULL');
        });
    }

    /**
     * Reverse the migrations.
     *
     * Falha (sem alterar nada) se já existir o mesmo e-mail ou usuário numa
     * conta excluída e noutra ativa: os índices simples exigem valores únicos
     * em todas as linhas.
     */
    public function down(): void
    {
        DB::transaction(function (): void {
            DB::statement('DROP INDEX users_email_unique');
            DB::statement('DROP INDEX users_username_unique');
            DB::statement('CREATE UNIQUE INDEX users_email_unique ON users (email)');
            DB::statement('CREATE UNIQUE INDEX users_username_unique ON users (username)');
        });
    }
};
