<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\PermissionManager;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Cria os três papéis de acesso da intranet (Super Administrador, Administrador
 * e Defensor) com suas permissões, garante que todas as permissões do sistema
 * existam no banco e cria o usuário admin padrão para o primeiro acesso.
 *
 * Pode rodar de novo sem efeito colateral: papéis e permissões são apenas
 * sincronizados e a senha do admin só é definida quando o usuário é criado.
 */
class AclSeeder extends Seeder
{
    private const ADMIN_EMAIL = 'admin@defensoria.am.gov.br';

    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // Garante que todas as permissões cadastradas em PermissionManager existam no banco.
        (new PermissionManager)->ensureAll();

        $contentModules = ['articles', 'categories', 'media', 'photos', 'videos', 'documents', 'events', 'trainings', 'birthday-banners', 'services'];

        // Mapa de papel => [descrição, lista de permissões concedidas a esse papel].
        $roleDefinitions = [
            'Super Administrador' => [
                'description' => 'Acesso total a todos os módulos e configurações do portal.',
                'permissions' => PermissionManager::inventory(),
            ],

            'Administrador' => [
                'description' => 'Gerencia o conteúdo do portal (Notícias, mídia, serviços) e modera o Fórum.',
                'permissions' => [
                    ...self::crudFor($contentModules),
                    'forum.view', 'forum.delete',
                ],
            ],

            'Defensor' => [
                'description' => 'Gerencia os membros e os processos exibidos na página do Conselho Superior.',
                'permissions' => self::crudFor(['council']),
            ],
        ];

        foreach ($roleDefinitions as $roleName => $definition) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
            $role->description = $definition['description'];
            $role->save();
            $role->syncPermissions($definition['permissions']);
        }

        $admin = User::withoutGlobalScopes()->firstOrCreate(
            ['email' => self::ADMIN_EMAIL],
            fn (): array => [
                'name' => 'Super Administrador',
                'username' => 'admin',
                'password' => Hash::make($this->defaultAdminPassword()),
                'status' => 'active',
            ]
        );

        $admin->syncRoles(['Super Administrador']);
    }

    /**
     * Senha do admin padrão, resolvida só quando o usuário vai ser criado (o
     * fechamento do firstOrCreate acima), então rodar o seeder de novo nunca
     * a redefine. Em local e testing é "password", da qual o desenvolvimento e
     * os testes dependem; nos demais ambientes vem de ADMIN_DEFAULT_PASSWORD
     * ou, se estiver vazia, é gerada aleatoriamente e exibida uma única vez no
     * console. O env() é lido direto, sem chave de config, por ser um segredo
     * de uso único: com "config:cache" ele só enxerga variáveis de ambiente
     * reais do processo (como as do Docker), não as do arquivo .env.
     */
    private function defaultAdminPassword(): string
    {
        if (app()->environment(['local', 'testing'])) {
            return 'password';
        }

        $password = env('ADMIN_DEFAULT_PASSWORD');

        if (is_string($password) && $password !== '') {
            return $password;
        }

        $password = Str::password(24, symbols: false);

        $this->command?->warn('Senha gerada para '.self::ADMIN_EMAIL." (anote agora, ela não será exibida de novo): {$password}");

        return $password;
    }

    /**
     * @param  array<int, string>  $modules
     * @return array<int, string>
     */
    private static function crudFor(array $modules): array
    {
        $permissions = [];

        foreach ($modules as $module) {
            foreach (PermissionManager::ACTIONS as $action) {
                $permissions[] = "{$module}.{$action}";
            }
        }

        return $permissions;
    }
}
