{{--
    Tela de Usuários & Acessos (admin).
    Lista quem entrou pelo login institucional, permitindo buscar,
    cadastrar um novo usuário, trocar o papel/perfil de cada operador,
    revogar ou conceder acesso (bloquear/desbloquear), excluir usuários e
    restaurar os já excluídos ("Mostrar excluídos" troca a lista pela dos
    excluídos). Cada ação só aparece para quem tem a permissão do módulo
    "users" correspondente, e as contas de Super Administrador só têm ações
    para outro Super Administrador (as mesmas regras que o servidor aplica).
--}}
<div class="space-y-4">
    <!-- Cabeçalho da Página -->
    <x-admin.page-header icon="user" title="Usuários & Acessos"
        subtitle="Libere o acesso de quem entrou pelo login institucional e defina o perfil de cada operador."
        :breadcrumbs="[['label' => 'Painel', 'href' => route('dashboard')], ['label' => 'Usuários & Acessos']]">
        @can('users.create')
            <x-slot:actions>
                <x-ui.button wire:click="closeForm" x-on:click="window.dispatchEvent(new CustomEvent('open-modal', { detail: 'user-form' }))">
                    <i class="fa-solid fa-plus mr-1"></i> Novo usuário
                </x-ui.button>
            </x-slot:actions>
        @endcan
    </x-admin.page-header>

    <!-- Busca e filtro de excluídos -->
    <div class="ui-card p-5">
        <div class="flex flex-col md:flex-row md:items-center gap-3">
            <div class="relative flex-1">
                <i class="fa-solid fa-magnifying-glass absolute left-4 top-1/2 -translate-y-1/2 text-sm" style="color: var(--text-muted);"></i>
                <input type="text" wire:model.live="search" aria-label="Buscar por nome ou e-mail" placeholder="Buscar por nome ou e-mail..."
                    class="w-full rounded-full pl-11 pr-4 py-2.5 text-sm placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-(--focus-ring)/40 transition"
                    style="background-color: var(--bg-elevated); border: 1px solid var(--border-color); color: var(--text-primary);" />
            </div>
            <div class="shrink-0">
                <x-ui.checkbox wire:model.live="showTrashed" label="Mostrar excluídos" />
            </div>
            <button type="button" wire:click="$refresh" class="inline-flex items-center justify-center gap-2 rounded-full px-6 py-2.5 text-sm font-bold text-white shadow-sm hover:brightness-110 active:brightness-95 transition shrink-0" style="background-color: var(--admin-primary, var(--brand-primary, #0C4A34));">
                <i class="fa-solid fa-magnifying-glass text-xs"></i>
                <span>Buscar</span>
            </button>
        </div>
    </div>

    {{-- Tabela de Usuários — isolada num island: selecionar linhas,
         paginar, bloquear/excluir/restaurar e trocar papel só atualizam
         esta região. As mensagens de erro ficam dentro porque são geradas
         por ações daqui de dentro (delete/toggleBlock/changeRole/restore). --}}
    @island(name: 'users-list', always: true)
    <div class="space-y-4">
        @if (count($this->selected) > 0)
            <div class="flex items-center justify-end gap-2">
                <span class="text-xs font-semibold" style="color: var(--text-muted);">{{ count($this->selected) }} selecionado(s)</span>
                @can('users.update')
                    <x-ui.button type="button" wire:click="bulkUnblock" variant="secondary" size="sm">
                        <i class="fa-solid fa-lock-open mr-1"></i> Desbloquear
                    </x-ui.button>
                    <x-ui.button type="button" wire:click="bulkBlock" variant="secondary" size="sm">
                        <i class="fa-solid fa-lock mr-1"></i> Bloquear
                    </x-ui.button>
                @endcan
                @can('users.delete')
                    <x-ui.button type="button" @click="confirmAction('Confirma a exclusão de {{ count($this->selected) }} usuário(s) selecionado(s)?', () => $wire.bulkDelete())" variant="danger" size="sm">
                        <i class="fa-solid fa-trash mr-1"></i> Excluir
                    </x-ui.button>
                @endcan
                <x-ui.button type="button" wire:click="deselectAll" variant="ghost" size="sm">Cancelar</x-ui.button>
            </div>
        @endif

        <!-- Mensagens de Erro -->
        @error('delete')
        <div class="text-red-600 dark:text-red-400 text-sm">{{ $message }}</div> @enderror
        @error('toggleBlock')
        <div class="text-red-600 dark:text-red-400 text-sm">{{ $message }}</div> @enderror
        @error('role')
        <div class="text-red-600 dark:text-red-400 text-sm">{{ $message }}</div> @enderror
        @error('restore')
        <div class="text-red-600 dark:text-red-400 text-sm">{{ $message }}</div> @enderror

        <x-ui.data-table selectable>
            <x-slot:header>
                <th class="px-4 py-3 w-8">
                    @canany(['users.update', 'users.delete'])
                        @unless ($this->showTrashed)
                            <x-ui.table-checkbox header wire:click="toggleSelectAllOnPage" :checked="$this->allSelectedOnPage" />
                        @endunless
                    @endcanany
                </th>
                <th class="px-6 py-3"><i class="fa-solid fa-user mr-1 opacity-60"></i> Pessoa</th>
                <th class="px-4 py-3"><i class="fa-solid fa-building mr-1 opacity-60"></i> Origem</th>
                <th class="px-4 py-3"><i class="fa-solid fa-clock mr-1 opacity-60"></i> Último acesso</th>
                <th class="px-4 py-3"><i class="fa-solid fa-circle-check mr-1 opacity-60"></i> Perfil</th>
                <th class="px-4 py-3"><i class="fa-solid fa-bolt mr-1 opacity-60"></i> Ações</th>
            </x-slot:header>

            @forelse ($this->users as $user)
            {{-- Só um Super Administrador mexe numa conta de Super Administrador
                 (User::canBeManagedBy()): para as outras pessoas essa linha fica
                 sem ação nenhuma, igual ao que o servidor aceita. --}}
            @php
                $manageable = $user->canBeManagedBy(auth()->user());
                $canEdit = $manageable && ! $user->trashed() && auth()->user()->can('users.update');
            @endphp
            <tr wire:key="user-{{ $user->id }}">
                <td class="px-4 py-3">
                    @canany(['users.update', 'users.delete'])
                        @if ($manageable && $user->id !== auth()->id() && ! $user->trashed())
                            <x-ui.table-checkbox wire:model.live="selected" value="{{ $user->id }}" />
                        @endif
                    @endcanany
                </td>
                <td class="px-6 py-3">
                    @if ($canEdit)
                        <button wire:click="edit({{ $user->id }})"
                            x-on:click="window.dispatchEvent(new CustomEvent('open-modal', { detail: 'user-form' }))"
                            class="text-left font-semibold hover:underline" style="color: var(--text-primary);">
                            {{ $user->name }}
                            @if ($user->id === auth()->id())
                                <span class="font-normal text-xs" style="color: var(--text-muted);">(você)</span>
                            @endif
                        </button>
                    @else
                        <p class="font-semibold" style="color: var(--text-primary);">
                            {{ $user->name }}
                            @if ($user->id === auth()->id())
                                <span class="font-normal text-xs" style="color: var(--text-muted);">(você)</span>
                            @endif
                        </p>
                    @endif
                    <p class="text-xs" style="color: var(--text-muted);">{{ $user->email }}</p>
                    {{-- Quem entra pela primeira vez pelo login institucional nasce bloqueado e
                         sem papel: o selo ajuda a achar quem espera liberação (ação "Conceder acesso"). --}}
                    @unless ($user->isActive())
                        <x-ui.badge variant="warning" size="xs" class="mt-1">Bloqueado</x-ui.badge>
                    @endunless
                    @if ($user->trashed())
                        <p class="text-xs" style="color: var(--text-muted);"><i class="fa-solid fa-trash mr-1 opacity-60"></i>Excluído em {{ $user->deleted_at->locale('pt_BR')->isoFormat('DD/MM/YYYY HH:mm') }}</p>
                    @endif
                </td>
                <td class="px-4 py-3">
                    <x-ui.badge variant="success"><i class="fa-solid fa-building mr-1"></i> Institucional</x-ui.badge>
                </td>
                <td class="px-4 py-3 text-sm" style="color: var(--text-secondary);">
                    @if ($user->last_login_at)
                        <p><i class="fa-solid fa-clock mr-1 opacity-60"></i>{{ $user->last_login_at->locale('pt_BR')->diffForHumans() }}</p>
                        <p class="text-xs" style="color: var(--text-muted);">{{ $user->last_login_at->locale('pt_BR')->isoFormat('DD/MM/YYYY HH:mm') }}</p>
                    @else
                        —
                    @endif
                </td>
                <td class="px-4 py-3">
                    @if ($canEdit)
                        <select wire:model="roleChoice.{{ $user->id }}" wire:change="changeRole({{ $user->id }})" aria-label="Papel de {{ $user->name }}"
                            class="rounded-lg px-3 py-1.5 text-sm"
                            style="background-color: var(--bg-card); border: 1px solid var(--border-color); color: var(--text-primary);">
                            @foreach ($this->roles as $r)
                                <option value="{{ $r->name }}">{{ $r->name }}</option>
                            @endforeach
                        </select>
                    @else
                        <span class="text-sm" style="color: var(--text-secondary);">{{ $user->getRoleNames()->first() ?? '—' }}</span>
                    @endif
                </td>
                <td class="px-4 py-3 space-x-2 whitespace-nowrap">
                    @if ($manageable)
                        @if ($user->trashed())
                            @can('users.update')
                                <x-ui.tooltip text="Restaurar">
                                    <button @click="confirmAction(@js('Restaurar o usuário '.$user->name.'?'), () => $wire.restore({{ $user->id }}))"
                                        class="w-9 h-9 inline-flex items-center justify-center rounded transition hover:brightness-95" style="background-color: rgba(0, 153, 102, 0.1); color: #009966;">
                                        <i class="fa-solid fa-rotate-left"></i>
                                    </button>
                                </x-ui.tooltip>
                            @endcan
                        @elseif ($user->id !== auth()->id())
                            @can('users.update')
                                <x-ui.tooltip :text="$user->isActive() ? 'Revogar acesso' : 'Conceder acesso'">
                                    <button
                                        @if ($user->isActive())
                                            @click="confirmAction(@js('Revogar o acesso de '.$user->name.'?'), () => $wire.toggleBlock({{ $user->id }}))"
                                        @else
                                            wire:click="toggleBlock({{ $user->id }})"
                                        @endif
                                        class="w-9 h-9 inline-flex items-center justify-center rounded transition hover:brightness-95" style="background-color: rgba(217, 119, 6, 0.1); color: #D97706;">
                                        <i class="fa-solid fa-{{ $user->isActive() ? 'ban' : 'circle-check' }}"></i>
                                    </button>
                                </x-ui.tooltip>
                            @endcan
                            @can('users.delete')
                                <x-ui.tooltip text="Excluir">
                                    <button @click="confirmAction('Confirma a exclusão deste usuário?', () => $wire.delete({{ $user->id }}))"
                                        class="w-9 h-9 inline-flex items-center justify-center rounded transition hover:brightness-95" style="background-color: rgba(220, 38, 38, 0.1); color: #DC2626;">
                                        <i class="fa-solid fa-trash"></i>
                                    </button>
                                </x-ui.tooltip>
                            @endcan
                        @endif
                    @endif
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="6">
                    <x-ui.empty-state :title="$this->showTrashed ? 'Nenhum usuário excluído.' : 'Nenhum usuário encontrado.'" icon="users" />
                </td>
            </tr>
            @endforelse

            <x-slot:footer>
                {{ $this->users->links() }}
            </x-slot:footer>
        </x-ui.data-table>
    </div>
    @endisland

    <!-- Modal: Formulário de Usuário -->
    <x-ui.modal name="user-form" maxWidth="lg">
        <x-slot:header>
            <div class="flex items-center gap-3">
                <span class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0" style="background: linear-gradient(135deg, var(--admin-primary, var(--brand-primary, #0C4A34)), color-mix(in srgb, var(--admin-primary, var(--brand-primary, #0C4A34)) 70%, black));">
                    <i class="fa-solid fa-user text-white"></i>
                </span>
                <div>
                    <span class="text-[10px] font-bold uppercase tracking-wide" style="color: var(--admin-primary, var(--brand-primary, #0C4A34));">Usuários</span>
                    <p class="font-black text-base leading-snug" style="color: var(--text-primary);">{{ $editingUser ? 'Editar usuário' : 'Novo usuário' }}</p>
                </div>
            </div>
        </x-slot:header>
        <livewire:admin.users.user-form :user="$editingUser" :key="'user-form-' . ($editingUserId ?? 'new')" />
    </x-ui.modal>
</div>