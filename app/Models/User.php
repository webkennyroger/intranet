<?php

namespace App\Models;

use App\Enums\UserStatus;
use App\Services\PermissionManager;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasRoles;

/**
 * Usuário (servidor) do sistema. Combina autenticação, papéis/permissões
 * via Spatie (HasRoles) e status ativo/bloqueado (UserStatus) para
 * controlar quem pode acessar e o que pode fazer.
 */
class User extends Authenticatable
{
    use HasFactory, HasRoles, Notifiable, SoftDeletes;

    protected $fillable = [
        'name', 'username', 'email', 'password', 'status', 'department', 'birth_date',
    ];

    protected $hidden = [
        'password', 'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'status' => UserStatus::class,
            'birth_date' => 'date',
            'last_login_at' => 'datetime',
        ];
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(PermissionManager::SUPER_ADMIN_ROLE);
    }

    /**
     * Se a conta já foi vinculada ao login institucional (Keycloak). O vínculo
     * (`keycloak_id`) nunca é preenchido pelos formulários: só o fluxo do SSO o define.
     */
    public function isSsoUser(): bool
    {
        return $this->keycloak_id !== null;
    }

    public static function superAdministratorCount(): int
    {
        return static::role(PermissionManager::SUPER_ADMIN_ROLE)->count();
    }

    /**
     * Só um Super Administrador mexe numa conta de Super Administrador
     * (editar, trocar o papel, bloquear, excluir ou restaurar). Sem essa
     * trava, quem tem a permissão "users.update" poderia redefinir a senha
     * de um Super Administrador e assumir o portal. Para as demais contas
     * basta a permissão do módulo, checada à parte.
     */
    public function canBeManagedBy(User $actor): bool
    {
        return $actor->isSuperAdmin() || ! $this->isSuperAdmin();
    }

    /**
     * Papéis que este usuário pode atribuir a outros: o de Super
     * Administrador só é concedido por quem já o tem.
     *
     * @return Collection<int, Role>
     */
    public function assignableRoles(): Collection
    {
        return Role::orderBy('name')
            ->when(! $this->isSuperAdmin(), fn ($query) => $query->where('name', '!=', PermissionManager::SUPER_ADMIN_ROLE))
            ->get();
    }

    public function getAvatarInitials(): string
    {
        return strtoupper(mb_substr($this->name, 0, 2));
    }
}
