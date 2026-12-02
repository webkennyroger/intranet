<?php

namespace App\Livewire\Admin\Categories;

use App\Models\Category;
use App\Services\ActivityLogger;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Validate;
use Livewire\Component;

/**
 * Tela admin "Categorias" do Mural: grade de cards (uma pasta colorida por
 * categoria, com a contagem real de artigos) e um painel lateral fixo que
 * cria uma nova categoria ou edita a selecionada — sem modal nem página
 * separada, o painel já fica sempre visível ao lado da grade. As categorias
 * de sistema (Category::SYSTEM_SLUGS) podem ser editadas, mas não excluídas
 * nem ter o slug alterado, porque as páginas do site dependem dele.
 */
class CategoryIndex extends Component
{
    public ?Category $editing = null;

    #[Validate('required|string|max:255')]
    public string $name = '';

    #[Validate('required|string|max:255|alpha_dash')]
    public string $slug = '';

    #[Validate('nullable|string|max:255')]
    public string $description = '';

    #[Validate('required|regex:/^#[0-9a-fA-F]{6}$/')]
    public string $color = '#7C3AED';

    public bool $slugManuallyEdited = false;

    /**
     * Nome em português do campo na mensagem de validação.
     *
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return ['color' => 'cor'];
    }

    public function updatedName(): void
    {
        if (! $this->slugManuallyEdited) {
            $this->slug = Str::slug($this->name);
        }
    }

    public function updatedSlug(): void
    {
        $this->slugManuallyEdited = true;
    }

    public function edit(int $categoryId): void
    {
        $category = Category::findOrFail($categoryId);

        $this->editing = $category;
        $this->name = $category->name;
        $this->slug = $category->slug;
        $this->description = (string) $category->description;
        $this->color = $category->color;
        $this->slugManuallyEdited = true;
    }

    public function cancelEdit(): void
    {
        $this->reset(['editing', 'name', 'slug', 'description', 'color', 'slugManuallyEdited']);
    }

    public function save(): void
    {
        abort_unless(auth()->user()->can($this->editing ? 'categories.update' : 'categories.create'), 403);

        if ($this->editing?->isSystem() && $this->slug !== $this->editing->slug) {
            $this->addError('slug', 'O identificador de uma categoria do sistema não pode ser alterado.');

            return;
        }

        $this->validate([
            'name' => 'required|string|max:255',
            'slug' => [
                'required', 'string', 'max:255', 'alpha_dash',
                Rule::unique('categories', 'slug')->where('type', 'article')->ignore($this->editing?->id),
            ],
            'description' => 'nullable|string|max:255',
            'color' => 'required|regex:/^#[0-9a-fA-F]{6}$/',
        ], [
            'slug.required' => 'Informe um nome com ao menos uma letra ou número.',
            'slug.unique' => 'Já existe uma categoria com este nome.',
        ]);

        $data = [
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description !== '' ? $this->description : null,
            'color' => $this->color,
        ];

        if ($this->editing) {
            $changes = ActivityLogger::diff($this->editing, $data);
            $this->editing->update($data);
            if ($changes !== []) {
                ActivityLogger::updated($this->editing, $changes);
            }
            $this->dispatch('toast', title: 'Categoria', message: 'Categoria atualizada com sucesso.', variant: 'success');
        } else {
            $category = Category::create($data);
            ActivityLogger::created($category);
            $this->dispatch('toast', title: 'Categoria', message: 'Categoria criada com sucesso.', variant: 'success');
        }

        $this->cancelEdit();
    }

    public function delete(int $categoryId): void
    {
        abort_unless(auth()->user()->can('categories.delete'), 403);

        $this->resetErrorBag('delete');

        $category = Category::findOrFail($categoryId);

        if ($category->isSystem()) {
            $this->addError('delete', 'Categorias do sistema (Mural, Notícia e SOS DPEMT) não podem ser excluídas: as páginas do site dependem delas.');

            return;
        }

        $category->delete();
        ActivityLogger::deleted($category);
        $this->dispatch('toast', title: 'Categoria', message: 'Categoria excluída com sucesso.', variant: 'danger');

        if ($this->editing?->id === $categoryId) {
            $this->cancelEdit();
        }
    }

    public function render()
    {
        return view('livewire.admin.categories.category-index', [
            'categories' => Category::withCount('articles')->orderBy('name')->get(),
        ])->layout('layouts.admin', ['title' => 'Categorias']);
    }
}
