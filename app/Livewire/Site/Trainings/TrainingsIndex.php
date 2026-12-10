<?php

namespace App\Livewire\Site\Trainings;

use App\Livewire\Concerns\ClampsPagination;
use App\Models\Training;
use App\Models\TrainingCategory;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Página de capacitações: mostra só as pastas (categorias); ao escolher uma,
 * lista os cursos/treinamentos publicados dela, paginados como na página de
 * Documentos. Escolher a mesma pasta de novo fecha a lista.
 */
class TrainingsIndex extends Component
{
    use ClampsPagination;
    use WithPagination;

    public string $categoryId = '';

    public function selectCategory(int $categoryId): void
    {
        $this->categoryId = (string) ($this->categoryId === (string) $categoryId ? '' : $categoryId);
        $this->resetPage();
    }

    /**
     * Isolada num island (ver trainings-index.blade.php): precisa estar
     * acessível via $this-> porque islands não têm acesso a variáveis de
     * view vindas de fora deles, só a propriedades/métodos do componente.
     */
    #[Computed]
    public function trainings()
    {
        $query = Training::with('category')
            ->where('is_published', true)
            ->where('training_category_id', $this->categoryId);

        return $this->paginateClamped($query->latest());
    }

    public function render()
    {
        $categories = TrainingCategory::orderBy('name')
            ->withCount(['trainings' => fn ($q) => $q->where('is_published', true)])
            ->get();

        return view('livewire.site.trainings.trainings-index', [
            'categories' => $categories,
        ]);
    }
}
