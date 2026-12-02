<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Apaga uploads do disco "public" sem quebrar ninguém. O mesmo caminho é
 * compartilhado entre módulos (seletores de "arquivo já existente",
 * `existingPath`, Biblioteca de Mídia, capa de álbum = foto do álbum), então
 * excluir ou trocar um registro às cegas deixaria outro apontando para um
 * arquivo que não existe mais. Aqui o arquivo só sai do disco quando NENHUMA
 * coluna conhecida ainda o referencia: a consulta usa o query builder (e não
 * os models), logo enxerga todas as linhas, inclusive as soft-deleted e as
 * escondidas por escopos globais. Chame SEMPRE depois de excluir/atualizar o
 * registro dono do arquivo.
 */
class StoredFiles
{
    /**
     * Onde um caminho do disco "public" pode estar guardado, por tabela:
     *  - `paths`: colunas que guardam o caminho do arquivo (comparação exata);
     *  - `json`: colunas JSON cujos valores podem ser o caminho ou a URL
     *    `/storage/...` do arquivo (comparadas já decodificadas — o JSON do
     *    Eloquent escapa "/" e acentos, então um LIKE no texto cru falharia);
     *  - `embedded`: colunas de texto (HTML do editor, links) que podem embutir
     *    a URL `/storage/...` do arquivo.
     *
     * Toda coluna nova que guarde arquivo precisa entrar aqui: o teste
     * StoredFilesTest falha se o esquema ganhar uma coluna com nome de
     * caminho/arquivo que não esteja neste registro nem na lista de ignoradas.
     *
     * @var array<string, array{paths?: list<string>, json?: list<string>, embedded?: list<string>}>
     */
    public const REFERENCES = [
        'articles' => ['paths' => ['featured_image'], 'json' => ['custom_fields'], 'embedded' => ['body']],
        'birthday_banners' => ['paths' => ['image_path']],
        'council_processes' => ['embedded' => ['external_url']],
        'documents' => ['paths' => ['file_path'], 'embedded' => ['link']],
        'events' => ['paths' => ['cover_image', 'file_path'], 'embedded' => ['link']],
        'media' => ['paths' => ['path']],
        'photo_albums' => ['paths' => ['cover_image_path']],
        'photos' => ['paths' => ['image_path']],
        'service_links' => ['embedded' => ['url']],
        'trainings' => ['json' => ['links']],
        'videos' => ['paths' => ['thumbnail_path'], 'embedded' => ['url']],
    ];

    /**
     * Apaga o arquivo do disco "public" SOMENTE se nenhuma coluna registrada
     * ainda o referencia (chamar depois de excluir/atualizar o registro).
     * Ignora vazio, URL externa e caminho inseguro (".." , absoluto, byte
     * nulo); nunca lança exceção por arquivo inexistente. Devolve se apagou.
     */
    public static function deleteIfUnreferenced(?string $path): bool
    {
        $path = self::diskPath($path);

        if ($path === null || self::isReferenced($path)) {
            return false;
        }

        $disk = Storage::disk('public');

        return $disk->fileExists($path) && $disk->delete($path);
    }

    /**
     * Depois de salvar o registro com o novo caminho: apaga o antigo se ele
     * existia, é diferente do novo e ficou sem nenhuma referência.
     */
    public static function replace(?string $oldPath, ?string $newPath): void
    {
        $oldPath = self::diskPath($oldPath);

        if ($oldPath !== null && $oldPath !== self::diskPath($newPath)) {
            self::deleteIfUnreferenced($oldPath);
        }
    }

    /**
     * Depois de salvar um HTML do editor (ou de excluir o registro que o tinha,
     * passando null em `$newHtml`): apaga as imagens e links `/storage/...` que
     * o HTML antigo continha e o novo não contém mais, desde que nenhuma outra
     * coluna as referencie. As imagens inseridas no corpo do artigo só existem
     * dentro do HTML, então sem isto ficariam órfãs no disco.
     */
    public static function replaceInHtml(?string $oldHtml, ?string $newHtml): void
    {
        foreach (array_diff(self::pathsInHtml($oldHtml), self::pathsInHtml($newHtml)) as $path) {
            self::deleteIfUnreferenced($path);
        }
    }

    /**
     * Caminhos do disco "public" que um HTML referencia em `src`/`href` por
     * uma URL `/storage/...`, relativa ou do próprio host do APP_URL (URL de
     * outro site nunca conta: o mesmo `/storage/x.png` lá não é um arquivo
     * nosso). Já normalizados, únicos e válidos; os inseguros são descartados.
     *
     * @return list<string>
     */
    public static function pathsInHtml(?string $html): array
    {
        if ($html === null || $html === '') {
            return [];
        }

        preg_match_all('~\b(?:src|href)\s*=\s*(["\'])(.*?)\1~is', $html, $matches);

        $ownHost = parse_url((string) config('app.url'), PHP_URL_HOST) ?: null;
        $paths = [];

        foreach ($matches[2] as $url) {
            $parts = parse_url(html_entity_decode($url, ENT_QUOTES | ENT_HTML5));

            if ($parts === false || ! isset($parts['path']) || ! str_starts_with($parts['path'], '/storage/')) {
                continue;
            }

            if (isset($parts['host']) && strcasecmp($parts['host'], (string) $ownHost) !== 0) {
                continue;
            }

            if ($path = self::diskPath(rawurldecode($parts['path']))) {
                $paths[] = $path;
            }
        }

        return array_values(array_unique($paths));
    }

    /**
     * Se alguma coluna registrada em REFERENCES ainda aponta para o arquivo.
     * Um caminho que não é um caminho válido do disco (vazio, URL externa,
     * ".." etc.) conta como referenciado: na dúvida, ninguém deve apagá-lo
     * com base nesta resposta.
     */
    public static function isReferenced(string $path): bool
    {
        $path = self::diskPath($path);

        if ($path === null) {
            return true;
        }

        foreach (self::REFERENCES as $table => $columns) {
            if (self::referencedByColumns($table, $columns, $path)
                || self::referencedByJson($table, $columns['json'] ?? [], $path)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Caminho relativo ao disco "public" (sem o prefixo `/storage/` ou
     * `storage/`), ou null quando não é algo que se possa apagar com
     * segurança: vazio, URL externa, esquema (`data:`, `C:`), caractere de
     * controle, barra invertida, caminho absoluto e segmento vazio, "." ou "..".
     * Rejeitar em vez de "arrumar" garante que o caminho conferido nas
     * tabelas é exatamente o que o Flysystem acabaria apagando.
     */
    private static function diskPath(?string $path): ?string
    {
        if ($path === null || $path === '' || $path !== trim($path)) {
            return null;
        }

        if (preg_match('/[\x00-\x1F\x7F\\\\]/', $path) || ! preg_match('//u', $path)) {
            return null;
        }

        if (preg_match('~^(?:[a-z][a-z0-9+.\-]*:)?//~i', $path)) {
            return null;
        }

        $relative = match (true) {
            str_starts_with($path, '/storage/') => substr($path, strlen('/storage/')),
            str_starts_with($path, 'storage/') => substr($path, strlen('storage/')),
            default => $path,
        };

        $segments = explode('/', $relative);

        if (array_intersect($segments, ['', '.', '..']) !== [] || str_contains($segments[0], ':')) {
            return null;
        }

        return $relative;
    }

    /**
     * @param  array{paths?: list<string>, embedded?: list<string>}  $columns
     */
    private static function referencedByColumns(string $table, array $columns, string $path): bool
    {
        $paths = $columns['paths'] ?? [];
        $embedded = $columns['embedded'] ?? [];

        if ($paths === [] && $embedded === []) {
            return false;
        }

        $query = DB::table($table);
        $grammar = $query->getGrammar();

        return $query->where(function (Builder $where) use ($paths, $embedded, $path, $grammar): void {
            foreach ($paths as $column) {
                $where->orWhereIn($column, [$path, 'storage/'.$path, '/storage/'.$path]);
            }

            foreach ($embedded as $column) {
                foreach (self::textForms($path) as $form) {
                    $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $form).'%';

                    $where->orWhereRaw($grammar->wrap($column)." like ? escape '!'", [$like]);
                }
            }
        })->exists();
    }

    /**
     * @param  list<string>  $columns
     */
    private static function referencedByJson(string $table, array $columns, string $path): bool
    {
        $forms = self::textForms($path);

        foreach ($columns as $column) {
            foreach (DB::table($table)->whereNotNull($column)->pluck($column) as $json) {
                foreach (self::jsonStrings((string) $json) as $value) {
                    if (Str::contains($value, $forms)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Formas em que o caminho aparece dentro de um texto: puro, com cada
     * segmento em %XX (URL copiada do navegador), com HTML escapado e como o
     * HtmlSanitizer grava (`+ = @` em entidade numérica). A busca é por trecho:
     * um falso positivo só mantém um arquivo órfão, já um falso negativo
     * apagaria um arquivo em uso.
     *
     * @return list<string>
     */
    private static function textForms(string $path): array
    {
        $encoded = implode('/', array_map('rawurlencode', explode('/', $path)));
        $sanitized = strtr(e($path), ['&quot;' => '&#34;', '+' => '&#43;', '=' => '&#61;', '@' => '&#64;', '`' => '&#96;']);

        return array_values(array_unique([$path, $encoded, e($path), e($encoded), $sanitized]));
    }

    /**
     * Todo texto do JSON, em qualquer profundidade. Se o conteúdo não for um
     * JSON válido, devolve o texto cru (com "\/" desfeito) para a conferência
     * nunca dar falso negativo.
     *
     * @return list<string>
     */
    private static function jsonStrings(string $json): array
    {
        $decoded = json_decode($json, true);

        return match (true) {
            is_array($decoded) => array_values(array_filter(Arr::flatten($decoded), 'is_string')),
            is_string($decoded) => [$decoded],
            default => [str_replace('\\/', '/', $json)],
        };
    }
}
