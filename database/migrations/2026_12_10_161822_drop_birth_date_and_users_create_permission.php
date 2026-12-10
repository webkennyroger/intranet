<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Remove o que sobrou das telas de criar/editar usuário e da lista de
 * aniversariantes: a coluna users.birth_date (nenhuma tela a lê mais) e a
 * permissão users.create, junto com os vínculos dela com papéis e usuários.
 *
 * O Laravel não envolve migrations do SQLite numa transação; por isso up() e
 * down() abrem a sua própria. A permissão não é recriada no down(): o
 * PermissionManager não a oferece mais.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::transaction(function (): void {
            $permissionIds = DB::table('permissions')
                ->where('name', 'users.create')
                ->pluck('id');

            DB::table('role_has_permissions')->whereIn('permission_id', $permissionIds)->delete();
            DB::table('model_has_permissions')->whereIn('permission_id', $permissionIds)->delete();
            DB::table('permissions')->whereIn('id', $permissionIds)->delete();

            if (Schema::hasColumn('users', 'birth_date')) {
                Schema::table('users', function (Blueprint $table): void {
                    $table->dropColumn('birth_date');
                });
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::transaction(function (): void {
            if (! Schema::hasColumn('users', 'birth_date')) {
                Schema::table('users', function (Blueprint $table): void {
                    $table->date('birth_date')->nullable();
                });
            }
        });
    }
};
