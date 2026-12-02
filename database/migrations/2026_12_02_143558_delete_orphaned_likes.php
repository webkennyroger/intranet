<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Apaga as curtidas órfãs. A tabela "likes" é polimórfica e só "user_id" tem
 * chave estrangeira, então as curtidas de artigos, álbuns e vídeos excluídos
 * ficaram para trás e inflam as contagens (ex.: o Dashboard). Itens com soft
 * delete continuam na tabela e, portanto, contam como existentes.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * O mapa tipo => tabela repete o morph map do AppServiceProvider de
     * propósito: a migration não pode mudar de comportamento se o mapa mudar.
     * Curtidas de tipos fora desse mapa não são tocadas.
     */
    public function up(): void
    {
        $likeableTables = [
            'article' => 'articles',
            'photo_album' => 'photo_albums',
            'video' => 'videos',
        ];

        foreach ($likeableTables as $type => $table) {
            DB::table('likes')
                ->where('likeable_type', $type)
                ->whereNotIn('likeable_id', DB::table($table)->select('id'))
                ->delete();
        }
    }

    /**
     * Reverse the migrations.
     *
     * Irreversível: as curtidas apagadas não voltam.
     */
    public function down(): void
    {
        //
    }
};
