<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Guarda o identificador estável do usuário no Keycloak (o "sub" do token),
 * que liga a conta local ao login institucional e sobrevive a uma troca de
 * e-mail. É nulo para quem nunca entrou pelo SSO e único só entre as contas
 * não excluídas, como o e-mail e o usuário.
 *
 * O Laravel não envolve migrations do SQLite numa transação; por isso up() e
 * down() abrem a sua própria.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::transaction(function (): void {
            Schema::table('users', function (Blueprint $table): void {
                $table->string('keycloak_id')->nullable();
            });

            DB::statement('CREATE UNIQUE INDEX users_keycloak_id_unique ON users (keycloak_id) WHERE keycloak_id IS NOT NULL AND deleted_at IS NULL');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::transaction(function (): void {
            DB::statement('DROP INDEX users_keycloak_id_unique');

            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('keycloak_id');
            });
        });
    }
};
