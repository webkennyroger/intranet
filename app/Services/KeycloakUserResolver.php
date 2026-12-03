<?php

namespace App\Services;

use App\Enums\UserStatus;
use App\Exceptions\SsoAuthenticationException;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Laravel\Socialite\Two\User as SocialiteUser;

/**
 * Traduz a identidade devolvida pelo Keycloak em um usuário local.
 *
 * O Keycloak responde só "quem é" a pessoa. Nenhum papel ou permissão é lido do
 * token: a autorização vive inteiramente no Spatie, dentro do sistema. Quem
 * decide se a pessoa pode entrar é o status da conta (ativo ou bloqueado).
 */
class KeycloakUserResolver
{
    public function resolve(SocialiteUser $ssoUser): User
    {
        try {
            return $this->resolveOnce($ssoUser);
        } catch (UniqueConstraintViolationException) {
            // Dois primeiros logins da mesma pessoa ao mesmo tempo: o segundo bate
            // no índice único; a conta já existe, então basta resolver de novo.
            return $this->resolveOnce($ssoUser);
        }
    }

    private function resolveOnce(SocialiteUser $ssoUser): User
    {
        $keycloakId = trim((string) $ssoUser->getId());

        if ($keycloakId === '') {
            throw SsoAuthenticationException::providerFailure();
        }

        $email = Str::lower(trim((string) $ssoUser->getEmail()));

        if ($email === '') {
            throw SsoAuthenticationException::missingEmail();
        }

        // "email_verified" não é exigido de todo mundo: as contas do realm são provisionadas
        // pela TI, então o indicador pode vir falso sem que o e-mail seja duvidoso. Mas ele é
        // exigido para vincular, pelo e-mail, uma conta com poder administrativo (ver
        // isPrivileged): se o realm deixar a pessoa editar o próprio e-mail, ela não pode
        // assumir um administrador só por digitar o endereço dele.
        $emailVerified = filter_var($ssoUser->user['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $name = trim((string) ($ssoUser->getName() ?: $ssoUser->getNickname())) ?: $email;

        // 1. Já vinculado: o "sub" é a chave estável e sobrevive à troca de e-mail.
        $user = User::where('keycloak_id', $keycloakId)->first();

        if ($user) {
            return $this->refresh($user, $name, $email);
        }

        // 2. Primeiro login de quem já tem conta local: vincula pelo e-mail e
        //    preserva papéis e histórico de quem já usava senha.
        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();

        if ($user) {
            if ($user->keycloak_id !== null) {
                throw SsoAuthenticationException::accountConflict();
            }

            if (! $emailVerified && $this->isPrivileged($user)) {
                throw SsoAuthenticationException::unverifiedPrivilegedEmail();
            }

            $user->forceFill(['keycloak_id' => $keycloakId, 'name' => $name])->save();

            return $user;
        }

        // 3. Pessoa nova: cria bloqueada e sem papel nenhum, à espera de que um
        //    administrador libere o acesso e defina o que ela pode fazer. A senha é
        //    aleatória e nunca revelada: essa conta só entra pelo login institucional.
        $user = new User;
        $user->forceFill([
            'name' => $name,
            'username' => $this->uniqueUsername($email),
            'email' => $email,
            'password' => Str::random(64),
            'status' => UserStatus::Blocked,
            'keycloak_id' => $keycloakId,
        ])->save();

        return $user;
    }

    /**
     * Conta que administra pessoas ou papéis (Super Administrador, ou quem gerencia
     * papéis ou usuários): assumi-la dá o controle do portal.
     */
    private function isPrivileged(User $user): bool
    {
        return $user->hasRole(PermissionManager::SUPER_ADMIN_ROLE)
            || $user->hasAnyPermission(['roles.manage', 'users.create', 'users.update', 'users.delete']);
    }

    /**
     * Atualiza o nome com o do Keycloak e o e-mail só se nenhuma outra conta o usa
     * (senão o índice único estouraria e o login viraria um erro 500).
     */
    private function refresh(User $user, string $name, string $email): User
    {
        $attributes = ['name' => $name];

        $emailTaken = User::whereRaw('LOWER(email) = ?', [$email])->where('id', '!=', $user->id)->exists();

        if (! $emailTaken) {
            $attributes['email'] = $email;
        }

        $user->forceFill($attributes)->save();

        return $user;
    }

    /**
     * Nome de usuário a partir da parte local do e-mail, com um número no fim se
     * já existir (o usuário é único entre as contas não excluídas).
     */
    private function uniqueUsername(string $email): string
    {
        $base = Str::slug(Str::before($email, '@'), '.') ?: 'usuario';
        $username = $base;

        for ($suffix = 2; User::where('username', $username)->exists(); $suffix++) {
            $username = $base.'.'.$suffix;
        }

        return $username;
    }
}
