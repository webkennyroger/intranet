<?php

namespace App\Livewire\Admin\Users;

use App\Enums\UserStatus;
use App\Livewire\Concerns\ClampsPagination;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\PermissionManager;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;
use Spatie\Permission\Models\Role;

/**
 * Tela admin "Usuários": lista os usuários cadastrados, com busca, troca
 * de papel (role), bloqueio/desbloqueio, exclusão e restauração de
 * usuários excluídos. Contas de Super Administrador só podem ser alteradas
 * por outro Super Administrador (ver User::canBeManagedBy()).
 */
class UserIndex extends Component
{
    use ClampsPagination, WithPagination;

    /**
     * Travada: só os métodos do componente a alteram, senão o navegador
     * poderia apontar o formulário para qualquer usuário sem passar pelas
     * checagens de permissão de edit().
     */
    #[Locked]
    public ?int $editingUserId = null;

    public string $search = '';

    public bool $showTrashed = false;

    /** @var array<int, string> */
    public array $roleChoice = [];

    /** @var array<int, int> */
    public array $selected = [];

    public function updatedSearch(): void
    {
        $this->resetPage();
        $this->selected = [];
    }

    public function updatedShowTrashed(): void
    {
        $this->resetPage();
        $this->selected = [];
    }

    #[On('user-saved')]
    public function refreshList(): void
    {
        $this->editingUserId = null;
        $this->dispatch('close-modal', 'user-form');
    }

    public function edit(int $userId): void
    {
        abort_unless(auth()->user()->can('users.update'), 403);
        abort_unless(User::findOrFail($userId)->canBeManagedBy(auth()->user()), 403);

        $this->editingUserId = $userId;
    }

    public function closeForm(): void
    {
        $this->editingUserId = null;
    }

    public function changeRole(int $userId): void
    {
        abort_unless(auth()->user()->can('users.update'), 403);

        $user = User::findOrFail($userId);

        abort_unless($user->canBeManagedBy(auth()->user()), 403);

        $currentRole = $user->getRoleNames()->first();
        $newRole = $this->roleChoice[$userId] ?? null;

        // roleChoice vem do navegador: o select só oferece o papel de Super
        // Administrador a quem já o tem, mas o servidor confere de novo.
        abort_if($newRole === PermissionManager::SUPER_ADMIN_ROLE && ! auth()->user()->isSuperAdmin(), 403);

        if (! Role::where('name', $newRole)->exists() || $newRole === $currentRole) {
            return;
        }

        // Mantém sempre pelo menos um Super Administrador no sistema: sem
        // essa trava, o próprio painel ficaria sem ninguém com permissão
        // para gerenciar usuários e papéis.
        if ($user->isSuperAdmin() && $newRole !== PermissionManager::SUPER_ADMIN_ROLE && User::superAdministratorCount() <= 1) {
            $this->addError('role', 'Não é possível remover o papel do único Super Administrador.');
            $this->roleChoice[$userId] = $currentRole;

            return;
        }

        $user->syncRoles([$newRole]);
        ActivityLogger::updated($user, ['role' => ['old' => $currentRole, 'new' => $newRole]]);
        $this->dispatch('toast', title: 'Usuário', message: "Papel de {$user->name} alterado para {$newRole}.", variant: 'success');
    }

    public function delete(int $userId): void
    {
        abort_unless(auth()->user()->can('users.delete'), 403);

        $user = User::findOrFail($userId);

        abort_unless($user->canBeManagedBy(auth()->user()), 403);

        if ($user->id === auth()->id()) {
            $this->addError('delete', 'Você não pode excluir a própria conta.');

            return;
        }

        // Mesma regra de proteção: não deixa excluir o único Super
        // Administrador restante, senão o sistema perde quem pode gerenciar os usuários.
        if ($user->isSuperAdmin() && User::superAdministratorCount() <= 1) {
            $this->addError('delete', 'Não é possível excluir o único Super Administrador.');

            return;
        }

        $name = $user->name;
        $user->delete();
        $this->revokeAccess($user);
        ActivityLogger::deleted($user);
        $this->dispatch('toast', title: 'Usuário', message: "Usuário {$name} excluído com sucesso.", variant: 'danger');
    }

    /**
     * Traz de volta um usuário excluído (soft delete). O e-mail e o nome de
     * usuário dele podem ter sido cadastrados de novo depois da exclusão
     * (os índices únicos só valem entre contas ativas), então a restauração é
     * recusada se algum dos dois já pertencer a um usuário ativo.
     */
    public function restore(int $userId): void
    {
        abort_unless(auth()->user()->can('users.update'), 403);

        $user = User::onlyTrashed()->findOrFail($userId);

        abort_unless($user->canBeManagedBy(auth()->user()), 403);

        // O e-mail é comparado sem diferenciar maiúsculas (o login institucional
        // grava em minúsculas, então "Ana@x.gov" excluída colidiria com "ana@x.gov"
        // ativa), e o identificador do Keycloak também conta: o índice único dele,
        // parcial, estouraria (erro 500) ao restaurar uma conta cujo "keycloak_id"
        // já está em uso por outra conta ativa.
        $conflict = User::query()
            ->where(fn ($query) => $query
                ->whereRaw('LOWER(email) = ?', [mb_strtolower($user->email)])
                ->orWhere('username', $user->username)
                ->when($user->keycloak_id !== null, fn ($query) => $query->orWhere('keycloak_id', $user->keycloak_id)))
            ->exists();

        if ($conflict) {
            $this->addError('restore', "Não é possível restaurar {$user->name}: o e-mail, o nome de usuário ou a conta do login institucional já pertence a outro usuário ativo.");

            return;
        }

        $user->restore();
        ActivityLogger::activated($user, "Usuário \"{$user->name}\" restaurado(a)");
        $this->dispatch('toast', title: 'Usuário', message: "Usuário {$user->name} restaurado com sucesso.", variant: 'success');
    }

    public function toggleBlock(int $userId): void
    {
        abort_unless(auth()->user()->can('users.update'), 403);

        $user = User::findOrFail($userId);

        abort_unless($user->canBeManagedBy(auth()->user()), 403);

        if ($user->id === auth()->id()) {
            $this->addError('toggleBlock', 'Você não pode bloquear a própria conta.');

            return;
        }

        // Mesma regra de proteção: não deixa bloquear o único Super
        // Administrador ativo, senão o sistema perde quem pode gerenciar os usuários.
        if ($user->isActive() && $user->isSuperAdmin() && User::superAdministratorCount() <= 1) {
            $this->addError('toggleBlock', 'Não é possível bloquear o único Super Administrador.');

            return;
        }

        $willBeActive = ! $user->isActive();

        $user->update([
            'status' => $willBeActive ? UserStatus::Active : UserStatus::Blocked,
        ]);

        if (! $willBeActive) {
            $this->revokeAccess($user);
        }

        $willBeActive ? ActivityLogger::activated($user) : ActivityLogger::deactivated($user);
        $this->dispatch('toast', title: 'Usuário', message: $willBeActive ? "Usuário {$user->name} desbloqueado." : "Usuário {$user->name} bloqueado.", variant: $willBeActive ? 'success' : 'warning');
    }

    public function toggleSelectAllOnPage(): void
    {
        $pageIds = $this->users->pluck('id')->all();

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

    /**
     * Bloqueia os usuários selecionados que ainda estão ativos — pula as
     * contas protegidas (ver isProtectedFromBulkActions()) em vez de travar a
     * ação inteira por causa de um item inválido na seleção. "Selecionar
     * todos" também marca as linhas sem checkbox, então a seleção pode trazer
     * contas que quem age não pode alterar.
     */
    public function bulkBlock(): void
    {
        abort_unless(auth()->user()->can('users.update'), 403);

        $blocked = 0;
        $skipped = 0;

        foreach (User::with('roles')->whereIn('id', $this->selected)->get() as $user) {
            if (! $user->isActive()) {
                continue;
            }

            if ($this->isProtectedFromBulkActions($user)) {
                $skipped++;

                continue;
            }

            $user->update(['status' => UserStatus::Blocked]);
            $this->revokeAccess($user);
            ActivityLogger::deactivated($user);
            $blocked++;
        }

        $this->selected = [];
        $message = "{$blocked} usuário(s) bloqueado(s).".($skipped > 0 ? " {$skipped} ignorado(s) (própria conta ou Super Administrador protegido)." : '');
        $this->dispatch('toast', title: 'Usuários', message: $message, variant: 'warning');
    }

    /**
     * Desbloqueia os usuários bloqueados da seleção, menos as contas de Super
     * Administrador quando quem age não é um (mesma regra de toggleBlock()).
     */
    public function bulkUnblock(): void
    {
        abort_unless(auth()->user()->can('users.update'), 403);

        $users = User::with('roles')
            ->whereIn('id', $this->selected)
            ->where('status', UserStatus::Blocked)
            ->get()
            ->filter(fn (User $user): bool => $user->canBeManagedBy(auth()->user()));

        foreach ($users as $user) {
            $user->update(['status' => UserStatus::Active]);
            ActivityLogger::activated($user);
        }

        $this->selected = [];
        $message = $users->isNotEmpty() ? $users->count().' usuário(s) desbloqueado(s).' : 'Nenhum usuário bloqueado selecionado.';
        $this->dispatch('toast', title: 'Usuários', message: $message, variant: $users->isNotEmpty() ? 'success' : 'warning');
    }

    /**
     * Exclui os usuários selecionados, pulando as contas protegidas (ver
     * isProtectedFromBulkActions(), as mesmas regras do delete() individual)
     * em vez de cancelar a ação inteira.
     */
    public function bulkDelete(): void
    {
        abort_unless(auth()->user()->can('users.delete'), 403);

        $deleted = 0;
        $skipped = 0;

        foreach (User::with('roles')->whereIn('id', $this->selected)->get() as $user) {
            if ($this->isProtectedFromBulkActions($user)) {
                $skipped++;

                continue;
            }

            $user->delete();
            $this->revokeAccess($user);
            ActivityLogger::deleted($user);
            $deleted++;
        }

        $this->selected = [];
        $message = "{$deleted} usuário(s) excluído(s).".($skipped > 0 ? " {$skipped} ignorado(s) (própria conta ou Super Administrador protegido)." : '');
        $this->dispatch('toast', title: 'Usuários', message: $message, variant: 'danger');
    }

    /**
     * Isolada num island (ver user-index.blade.php): precisa estar
     * acessível via $this-> porque islands não têm acesso a variáveis de
     * view vindas de fora deles, só a propriedades/métodos do componente.
     */
    #[Computed]
    public function users()
    {
        $usersQuery = User::with('roles')
            ->when($this->showTrashed, fn ($query) => $query->onlyTrashed())
            ->when($this->search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('name', 'like', "%{$this->search}%")
                ->orWhere('email', 'like', "%{$this->search}%")))
            ->orderBy('name');

        return $this->paginateClamped($usersQuery);
    }

    /**
     * Preenche o papel mostrado no select de cada usuário da página (o select
     * é ligado a roleChoice). Fica aqui, no render, e não dentro do #[Computed]
     * users(): uma propriedade calculada não deve alterar o estado do componente.
     * O ??= mantém a escolha já feita no navegador, ainda não aplicada.
     */
    private function fillRoleChoices(): void
    {
        foreach ($this->users as $user) {
            $this->roleChoice[$user->id] ??= $user->getRoleNames()->first();
        }
    }

    #[Computed]
    public function allSelectedOnPage(): bool
    {
        return $this->users->isNotEmpty() && array_diff($this->users->pluck('id')->all(), $this->selected) === [];
    }

    #[Computed]
    public function roles()
    {
        return auth()->user()->assignableRoles();
    }

    public function render()
    {
        $this->fillRoleChoices();

        return view('livewire.admin.users.user-index', [
            'editingUser' => $this->editingUserId ? User::find($this->editingUserId) : null,
        ])->layout('layouts.admin', ['title' => 'Usuários']);
    }

    /**
     * Contas que as ações em massa pulam: a própria conta, uma conta de Super
     * Administrador quando quem age não é um e o único Super Administrador
     * restante (mesmas regras de toggleBlock() e delete()).
     */
    private function isProtectedFromBulkActions(User $user): bool
    {
        return $user->id === auth()->id()
            || ! $user->canBeManagedBy(auth()->user())
            || ($user->isSuperAdmin() && User::superAdministratorCount() <= 1);
    }

    /**
     * Derruba na hora o acesso de um usuário bloqueado ou excluído: apaga as
     * sessões dele na tabela do driver de sessão "database" (a conexão e o
     * nome vêm de config/session.php) e zera o token do "lembrar-me", senão
     * ele continuaria logado até a sessão expirar.
     */
    private function revokeAccess(User $user): void
    {
        DB::connection(config('session.connection'))
            ->table(config('session.table'))
            ->where('user_id', $user->id)
            ->delete();

        $user->forceFill(['remember_token' => null])->save();
    }
}
