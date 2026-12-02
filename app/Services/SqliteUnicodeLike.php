<?php

namespace App\Services;

use Illuminate\Support\Str;
use Pdo\Sqlite;

/**
 * LIKE do SQLite que ignora maiúsculas E acentos. O LIKE nativo só trata as
 * letras ASCII como iguais: buscar "estágio" não encontrava "ESTÁGIO", e
 * "acao" não encontrava "ação" — ruim para um sistema em português, onde as
 * buscas (Mural, Documentos, Conselho, Busca...) são todas `like '%termo%'`.
 *
 * O SQLite chama as funções like(padrão, texto) e like(padrão, texto, escape)
 * para o operador LIKE; definir as duas no PDO substitui o comportamento
 * nativo em todas as consultas da conexão (inclusive as com `escape '!'`).
 * Registre com register() quando a conexão for estabelecida.
 */
class SqliteUnicodeLike
{
    /**
     * Padrões já convertidos em expressão regular (o mesmo padrão se repete a
     * cada linha da tabela).
     *
     * @var array<string, string>
     */
    private static array $compiled = [];

    public static function register(Sqlite $pdo): void
    {
        $pdo->createFunction('like', fn (?string $pattern, ?string $text): ?int => self::matches($pattern, $text), 2, Sqlite::DETERMINISTIC);
        $pdo->createFunction('like', fn (?string $pattern, ?string $text, ?string $escape): ?int => self::matches($pattern, $text, $escape), 3, Sqlite::DETERMINISTIC);
    }

    /**
     * 1 se o texto casa com o padrão LIKE (`%` = qualquer trecho, `_` = um
     * caractere, `$escape` torna o caractere seguinte literal), 0 se não, e
     * NULL se um dos dois é NULL — como o LIKE do SQL.
     */
    public static function matches(?string $pattern, ?string $text, ?string $escape = null): ?int
    {
        if ($pattern === null || $text === null) {
            return null;
        }

        $key = $pattern."\0".$escape;
        $regex = self::$compiled[$key] ??= self::compile($pattern, $escape);

        if (count(self::$compiled) > 500) {
            self::$compiled = [$key => $regex];
        }

        return preg_match($regex, self::fold($text)) === 1 ? 1 : 0;
    }

    /**
     * Minúsculas e sem acento ("ESTÁGIO" => "estagio"). Texto só ASCII (o caso
     * comum) pula a transliteração.
     */
    private static function fold(string $text): string
    {
        if (preg_match('/[^\x00-\x7F]/', $text) !== 1) {
            return strtolower($text);
        }

        return strtolower(Str::ascii($text));
    }

    private static function compile(string $pattern, ?string $escape): string
    {
        $escape = $escape === null || $escape === '' ? null : mb_substr(self::fold($escape), 0, 1);
        $chars = preg_split('//u', self::fold($pattern), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $count = count($chars);
        $regex = '';

        for ($i = 0; $i < $count; $i++) {
            $char = $chars[$i];

            if ($escape !== null && $char === $escape && $i + 1 < $count) {
                $regex .= preg_quote($chars[++$i], '/');

                continue;
            }

            $regex .= match ($char) {
                '%' => '.*',
                '_' => '.',
                default => preg_quote($char, '/'),
            };
        }

        return '/^'.$regex.'$/su';
    }
}
