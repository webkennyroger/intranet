<?php

namespace App\Livewire\Admin\Services;

use App\Models\ServiceLink;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Tela admin "Gerenciar Serviços": lista os links de serviço, com
 * reordenação via drag-and-drop, ativação/desativação e exclusão.
 */
class ServiceLinkIndex extends Component
{
    public ?int $editingLinkId = null;

    /** @var array<int, int> */
    public array $selected = [];

    #[On('service-link-saved')]
    public function refreshList(): void
    {
        $this->editingLinkId = null;
        $this->dispatch('close-modal', 'service-link-form');
    }

    public function edit(int $linkId): void
    {
        $this->editingLinkId = $linkId ?: null;
    }

    public function closeForm(): void
    {
        $this->editingLinkId = null;
    }

    public function delete(int $linkId): void
    {
        abort_unless(auth()->user()->can('services.delete'), 403);

        $link = ServiceLink::findOrFail($linkId);
        $link->delete();
        ActivityLogger::deleted($link);
        $this->selected = array_values(array_diff($this->selected, [$linkId]));
        $this->dispatch('toast', title: 'Serviço', message: 'Serviço excluído com sucesso.', variant: 'danger');
    }

    public function toggleActive(int $linkId): void
    {
        abort_unless(auth()->user()->can('services.update'), 403);

        $link = ServiceLink::findOrFail($linkId);
        $willBeActive = ! $link->is_active;
        $link->update(['is_active' => $willBeActive]);
        $willBeActive ? ActivityLogger::activated($link) : ActivityLogger::deactivated($link);
        $this->dispatch('toast', title: 'Serviço', message: $willBeActive ? 'Serviço ativado com sucesso.' : 'Serviço desativado.', variant: $willBeActive ? 'success' : 'warning');
    }

    public function toggleSelectAllOnPage(): void
    {
        $pageIds = ServiceLink::orderBy('order')->pluck('id')->all();

        if (array_diff($pageIds, $this->selected) === []) {
            $this->selected = array_values(array_diff($this->selected, $pageIds));
        } else {
            $this->selected = array_values(array_unique(array_merge($this->selected, $pageIds)));
        }
    }

    public function deselectAll(): void
    {
        $this->selected = [];
    }

    public function bulkActivate(): void
    {
        abort_unless(auth()->user()->can('services.update'), 403);

        $links = ServiceLink::whereIn('id', $this->selected)->where('is_active', false)->get();

        foreach ($links as $link) {
            $link->update(['is_active' => true]);
            ActivityLogger::activated($link);
        }

        $this->selected = [];
        $message = $links->isNotEmpty() ? $links->count().' serviço(s) ativado(s) com sucesso.' : 'Nenhum serviço inativo selecionado para ativar.';
        $this->dispatch('toast', title: 'Serviços', message: $message, variant: $links->isNotEmpty() ? 'success' : 'warning');
    }

    public function bulkDeactivate(): void
    {
        abort_unless(auth()->user()->can('services.update'), 403);

        $links = ServiceLink::whereIn('id', $this->selected)->where('is_active', true)->get();

        foreach ($links as $link) {
            $link->update(['is_active' => false]);
            ActivityLogger::deactivated($link);
        }

        $this->selected = [];
        $message = $links->isNotEmpty() ? $links->count().' serviço(s) desativado(s).' : 'Nenhum serviço ativo selecionado.';
        $this->dispatch('toast', title: 'Serviços', message: $message, variant: 'warning');
    }

    public function bulkDelete(): void
    {
        abort_unless(auth()->user()->can('services.delete'), 403);

        $links = ServiceLink::whereIn('id', $this->selected)->get();

        foreach ($links as $link) {
            $link->delete();
            ActivityLogger::deleted($link);
        }

        $this->selected = [];
        $this->dispatch('toast', title: 'Serviços', message: $links->count().' serviço(s) excluído(s) com sucesso.', variant: 'danger');
    }

    /**
     * Grava a nova ordem (posição na lista = valor de "order", a partir de 0).
     * O front-end manda a lista inteira a cada drag-and-drop, então $ids só é
     * aceito se for exatamente o conjunto completo de links: ids inteiros, sem
     * repetição e sem faltar nenhum — dados adulterados ou fora de sincronia
     * (ex.: outro admin criou um serviço no meio) não devem bagunçar o campo.
     *
     * @param  array<int, mixed>  $ids
     */
    public function reorder(array $ids): void
    {
        abort_unless(auth()->user()->can('services.update'), 403);

        $isCompleteList = array_is_list($ids)
            && array_all($ids, fn (mixed $id): bool => is_int($id))
            && count($ids) === count(array_unique($ids))
            && count($ids) === ServiceLink::count()
            && ServiceLink::whereIn('id', $ids)->count() === count($ids);

        abort_unless($isCompleteList, 403);

        DB::transaction(function () use ($ids): void {
            foreach ($ids as $position => $id) {
                ServiceLink::whereKey($id)->update(['order' => $position]);
            }
        });

        $this->dispatch('toast', title: 'Serviço', message: 'Ordem dos serviços atualizada com sucesso.', variant: 'success');
    }

    public function render()
    {
        $links = ServiceLink::orderBy('order')->get();

        return view('livewire.admin.services.service-link-index', [
            'links' => $links,
            'allSelectedOnPage' => $links->isNotEmpty() && array_diff($links->pluck('id')->all(), $this->selected) === [],
            'editingLink' => $this->editingLinkId ? ServiceLink::find($this->editingLinkId) : null,
            'totalLinks' => ServiceLink::count(),
            'activeLinks' => ServiceLink::where('is_active', true)->count(),
            'inactiveLinks' => ServiceLink::where('is_active', false)->count(),
        ])->layout('layouts.admin', ['title' => 'Gerenciar Serviços']);
    }
}
