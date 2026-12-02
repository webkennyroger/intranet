<?php

namespace Database\Factories;

use App\Models\Document;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Gera documentos de teste já publicados, com um caminho de arquivo PDF
 * fictício; o estado linkOnly() gera o documento que só tem um link externo
 * (sem arquivo enviado), que também é válido no sistema.
 *
 * @extends Factory<Document>
 */
class DocumentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(4),
            'description' => fake()->paragraph(),
            'file_path' => 'documents/'.fake()->uuid().'.pdf',
            'is_published' => true,
        ];
    }

    /**
     * Documento só com link externo: sem arquivo enviado (file_path nulo).
     */
    public function linkOnly(): static
    {
        return $this->state(fn (): array => [
            'file_path' => null,
            'link' => fake()->url(),
        ]);
    }
}
