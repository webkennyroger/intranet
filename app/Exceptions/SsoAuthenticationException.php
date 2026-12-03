<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Falha no login institucional (SSO) que deve ser mostrada à pessoa na tela de
 * login. A mensagem é sempre segura para exibir: nunca vaza detalhe do token
 * nem da configuração do Keycloak.
 */
class SsoAuthenticationException extends RuntimeException
{
    public static function missingEmail(): self
    {
        return new self('Sua conta institucional não possui e-mail cadastrado. Procure o suporte de TI.');
    }

    public static function providerFailure(): self
    {
        return new self('Não foi possível concluir o login institucional. Tente novamente.');
    }

    public static function notConfigured(): self
    {
        return new self('O login institucional ainda não está configurado neste ambiente. Procure o suporte de TI.');
    }

    /**
     * O e-mail do Keycloak pertence a uma conta local que já está ligada a OUTRA
     * identidade institucional: vincular de novo permitiria assumir a conta alheia.
     */
    /**
     * Conta com poder administrativo só é vinculada pelo e-mail quando o Keycloak
     * confirma que o endereço foi verificado (evita assumir um administrador).
     */
    public static function unverifiedPrivilegedEmail(): self
    {
        return new self('O e-mail desta conta ainda não foi verificado no login institucional. Procure o suporte de TI.');
    }

    public static function accountConflict(): self
    {
        return new self('Esta conta já está vinculada a outra identidade institucional. Procure o suporte de TI.');
    }
}
