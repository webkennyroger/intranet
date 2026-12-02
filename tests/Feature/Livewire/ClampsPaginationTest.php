<?php

use App\Livewire\Concerns\ClampsPagination;
use App\Models\Category;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\Livewire;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;

/**
 * Corpo comum dos componentes de teste: lista as categorias de
 * `$this->categories` (ou "Lista vazia") e exclui uma por ação, como as telas
 * de listagem fazem.
 */
trait RendersCategoryListForPaginationTests
{
    public function delete(int $categoryId): void
    {
        Category::findOrFail($categoryId)->delete();
    }

    public function render(): string
    {
        return <<<'HTML'
        <div>
            @forelse ($this->categories as $category)
                <span>{{ $category->name }}</span>
            @empty
                <p>Lista vazia</p>
            @endforelse
        </div>
        HTML;
    }
}

/**
 * Lista de categorias (10 por página) paginada com paginateClamped().
 */
function clampedCategoriesList(): Component
{
    return new class extends Component
    {
        use ClampsPagination, RendersCategoryListForPaginationTests, WithPagination;

        #[Computed]
        public function categories(): LengthAwarePaginator
        {
            return $this->paginateClamped(Category::orderBy('id'));
        }
    };
}

/**
 * A mesma lista sem a página na URL, como o Dashboard e a tela do Conselho.
 */
function clampedCategoriesListWithoutUrl(): Component
{
    return new class extends Component
    {
        use ClampsPagination, RendersCategoryListForPaginationTests, WithoutUrlPagination, WithPagination;

        #[Computed]
        public function categories(): LengthAwarePaginator
        {
            return $this->paginateClamped(Category::orderBy('id'));
        }
    };
}

/**
 * Categorias "Categoria 01", "Categoria 02"... (nomes fixos: o assertSee não
 * confunde um item com outro).
 *
 * @return Collection<int, Category>
 */
function numberedCategories(int $count): Collection
{
    return Category::factory()
        ->count($count)
        ->sequence(fn ($sequence) => ['name' => 'Categoria '.str_pad((string) ($sequence->index + 1), 2, '0', STR_PAD_LEFT)])
        ->create();
}

/**
 * 12 categorias, 10 por página: vai para a página 2 (itens 11 e 12), exclui o
 * 12º (continua na 2, agora só com o 11º) e depois o 11º, que esvazia a
 * página 2 — a lista precisa voltar para a página 1, cheia.
 */
function assertGoesBackAfterDeletingTheLastPage(Component $list): void
{
    $categories = numberedCategories(12);

    $component = Livewire::test($list)
        ->call('gotoPage', 2)
        ->assertSet('paginators.page', 2)
        ->assertSee('Categoria 11')
        ->assertSee('Categoria 12')
        ->assertDontSee('Categoria 01');

    $component->call('delete', $categories[11]->id)
        ->assertSet('paginators.page', 2)
        ->assertSee('Categoria 11');

    $component->call('delete', $categories[10]->id)
        ->assertSet('paginators.page', 1)
        ->assertSee('Categoria 01')
        ->assertSee('Categoria 10')
        ->assertDontSee('Lista vazia');
}

test('goes back to the last existing page after the last page is emptied', function () {
    assertGoesBackAfterDeletingTheLastPage(clampedCategoriesList());
});

test('goes back to the last existing page when the component does not track the page in the URL', function () {
    assertGoesBackAfterDeletingTheLastPage(clampedCategoriesListWithoutUrl());
});

test('lands on the new last page, not on the first, when several items disappear at once', function () {
    $categories = numberedCategories(25);

    $component = Livewire::test(clampedCategoriesList())
        ->call('gotoPage', 3)
        ->assertSet('paginators.page', 3);

    Category::whereIn('id', $categories->slice(12)->pluck('id'))->delete();

    $component->call('$refresh')
        ->assertSet('paginators.page', 2)
        ->assertSee('Categoria 12')
        ->assertDontSee('Categoria 01');
});

test('shows an empty list on the first page when the last record is deleted', function () {
    $category = Category::factory()->create(['name' => 'Única categoria']);

    Livewire::test(clampedCategoriesList())
        ->assertSee('Única categoria')
        ->call('delete', $category->id)
        ->assertSet('paginators.page', 1)
        ->assertSee('Lista vazia');
});

test('does not touch a page that is still within range', function () {
    $categories = numberedCategories(15);

    Livewire::test(clampedCategoriesList())
        ->call('gotoPage', 2)
        ->call('delete', $categories[0]->id)
        ->assertSet('paginators.page', 2)
        ->assertSee('Categoria 15');
});

test('clamps a paginator with a custom page name', function () {
    $list = new class extends Component
    {
        use ClampsPagination, RendersCategoryListForPaginationTests, WithPagination;

        #[Computed]
        public function categories(): LengthAwarePaginator
        {
            return $this->paginateClamped(Category::orderBy('id'), 5, 'categoriesPage');
        }
    };
    $categories = numberedCategories(6);

    Livewire::test($list)
        ->call('gotoPage', 2, 'categoriesPage')
        ->assertSet('paginators.categoriesPage', 2)
        ->call('delete', $categories[5]->id)
        ->assertSet('paginators.categoriesPage', 1)
        ->assertSee('Categoria 01')
        ->assertDontSee('Lista vazia');
});

test('accepts a query builder as well as an Eloquent builder', function () {
    $list = new class extends Component
    {
        use ClampsPagination, RendersCategoryListForPaginationTests, WithPagination;

        #[Computed]
        public function categories(): LengthAwarePaginator
        {
            return $this->paginateClamped(DB::table('categories')->orderBy('id'), 10);
        }
    };
    $categories = numberedCategories(11);

    $component = Livewire::test($list)
        ->call('gotoPage', 2)
        ->assertSee('Categoria 11');

    $categories[10]->delete();

    $component->call('$refresh')
        ->assertSet('paginators.page', 1)
        ->assertSee('Categoria 01');
});
