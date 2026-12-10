<?php

namespace App\Services;

use App\Models\User;
use Spatie\Permission\Models\Permission;

/**
 * Centraliza o registro de módulos administráveis (um por recurso real do
 * portal) e gera as permissões "{módulo}.{ação}" de cada um, servindo de
 * fonte única para o seeder de papéis, para a Matriz de Permissões e para a
 * regra de quem pode entrar na área administrativa.
 */
class PermissionManager
{
    public const ACTIONS = ['view', 'create', 'update', 'delete'];

    /**
     * Papel com acesso total ao portal. A matriz dele fica travada na tela de
     * Papéis, então ele nunca perde a entrada no painel.
     */
    public const SUPER_ADMIN_ROLE = 'Super Administrador';

    /**
     * Papéis que vêm com o sistema (criados pelo AclSeeder): não podem ser
     * renomeados nem excluídos. Qualquer outro papel é personalizado.
     */
    public const BUILT_IN_ROLES = [self::SUPER_ADMIN_ROLE, 'Administrador', 'Defensor'];

    /**
     * Módulos administráveis do portal, na ordem em que aparecem na Matriz
     * de Permissões. Cada chave gera as 4 permissões ("{chave}.view" etc.),
     * exceto quando traz "actions" com a lista das que existem de fato (Usuários
     * não cria ninguém no painel: eles entram pelo login institucional).
     *
     * @return array<string, array{label: string, icon: string, actions?: array<int, string>}>
     */
    public static function modules(): array
    {
        return [
            'articles' => ['label' => 'Notícias', 'icon' => 'newspaper'],
            'categories' => ['label' => 'Categorias', 'icon' => 'folder'],
            'media' => ['label' => 'Biblioteca de Mídia', 'icon' => 'photo-film'],
            'photos' => ['label' => 'Fotos', 'icon' => 'images'],
            'videos' => ['label' => 'Vídeos', 'icon' => 'video'],
            'documents' => ['label' => 'Documentos', 'icon' => 'file-lines'],
            'events' => ['label' => 'Eventos', 'icon' => 'calendar-days'],
            'trainings' => ['label' => 'Capacitações', 'icon' => 'graduation-cap'],
            'birthday-banners' => ['label' => 'Banners de Aniversariantes', 'icon' => 'cake-candles'],
            'services' => ['label' => 'Serviços', 'icon' => 'sliders'],
            'council' => ['label' => 'Conselho Superior', 'icon' => 'user-tie'],
            'forum' => ['label' => 'Fórum', 'icon' => 'bullhorn'],
            'users' => ['label' => 'Usuários', 'icon' => 'users', 'actions' => ['view', 'update', 'delete']],
            'appearance' => ['label' => 'Aparência', 'icon' => 'palette'],
            'activity-log' => ['label' => 'Histórico de Atividades', 'icon' => 'clock-rotate-left'],
        ];
    }

    /**
     * Lista mestre de todas as permissões conhecidas pelo sistema: as 4 ações
     * de cada módulo acima, mais a permissão de gerenciar papéis em si (que
     * não é um módulo com matriz própria). Qualquer nova permissão precisa
     * ser adicionada aqui para existir no banco e poder ser atribuída a papéis.
     */
    public static function inventory(): array
    {
        $permissions = ['roles.manage'];

        foreach (array_keys(self::modules()) as $module) {
            foreach (self::actionsFor($module) as $action) {
                $permissions[] = "{$module}.{$action}";
            }
        }

        return $permissions;
    }

    /**
     * Ações que o módulo realmente tem (todas, salvo o que o módulo restringir).
     *
     * @return array<int, string>
     */
    public static function actionsFor(string $module): array
    {
        return self::modules()[$module]['actions'] ?? self::ACTIONS;
    }

    /**
     * Quem pode entrar na área administrativa: o Super Administrador (sempre)
     * ou qualquer usuário, de papel padrão ou personalizado, que tenha ao
     * menos uma permissão "{módulo}.view" de algum módulo administrável. Cada
     * seção continua protegida pela própria permissão (middleware
     * "permission:"); esta regra só abre a porta do painel.
     */
    public static function canAccessAdmin(User $user): bool
    {
        return $user->hasRole(self::SUPER_ADMIN_ROLE)
            || $user->hasAnyPermission(self::viewPermissions());
    }

    /**
     * @return array<int, string>
     */
    private static function viewPermissions(): array
    {
        return array_map(
            fn (string $module): string => "{$module}.view",
            array_keys(self::modules()),
        );
    }

    public function ensureAll(): void
    {
        foreach (self::inventory() as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }
    }
}
