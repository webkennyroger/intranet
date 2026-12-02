<?php

namespace App\Services;

use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Regras de validação para arquivos enviados que não são imagem (documentos e
 * anexos). Confere a extensão enviada e, além dela, o TIPO REAL do conteúdo,
 * mas tolera o único caso em que a regra "mimes" do Laravel recusa um arquivo
 * legítimo: Word, Excel e PowerPoint antigos (.doc, .xls, .ppt) que o libmagic
 * detecta como "application/CDFV2" (formato OLE2) quando não reconhece o
 * aplicativo de origem. O Symfony não mapeia esse tipo para nenhuma extensão,
 * então "mimes:doc,xls,ppt" barraria documentos antigos de usuários.
 */
class UploadRules
{
    /**
     * Extensões de Office antigo (OLE2) aceitas quando o conteúdo vem como um
     * dos tipos genéricos abaixo.
     *
     * @var list<string>
     */
    private const LEGACY_OFFICE_EXTENSIONS = ['doc', 'xls', 'ppt'];

    /**
     * Tipos genéricos de arquivo OLE2 que o libmagic informa.
     *
     * @var list<string>
     */
    private const OLE2_MIME_TYPES = ['application/CDFV2', 'application/x-ole-storage', 'application/x-cdf'];

    /**
     * Regras (para somar a 'file' e 'max:...') que aceitam só as extensões
     * informadas, tanto no nome enviado quanto no conteúdo real do arquivo.
     * Funciona também em `campo.*` (vários arquivos).
     *
     * @param  list<string>  $extensions  extensões permitidas, em minúsculas
     * @return list<string|Closure>
     */
    public static function types(array $extensions): array
    {
        return [
            'extensions:'.implode(',', $extensions),
            function (string $attribute, mixed $value, Closure $fail) use ($extensions): void {
                if ($value instanceof UploadedFile && ! self::contentMatches($value, $extensions)) {
                    $fail('validation.mimes')->translate(['values' => implode(', ', $extensions)]);
                }
            },
        ];
    }

    /**
     * Grava o arquivo no disco com nome aleatório e a extensão certa, e devolve
     * o caminho relativo ao disco. Use no lugar de `->store()` para os arquivos
     * validados com types(): o `->store()` do Laravel tira a extensão do tipo
     * REAL do conteúdo (guessExtension()), que é nulo para o Office antigo
     * aceito como application/CDFV2 — o arquivo ficaria sem extensão e o
     * navegador não saberia abri-lo. Nesse caso vale a extensão enviada, que a
     * regra types() já conferiu.
     */
    public static function store(UploadedFile $file, string $directory, string $disk = 'public'): string
    {
        $extension = $file->guessExtension() ?: strtolower($file->getClientOriginalExtension());

        return (string) $file->storeAs($directory, Str::random(40).($extension === '' ? '' : '.'.$extension), $disk);
    }

    /**
     * @param  list<string>  $extensions
     */
    private static function contentMatches(UploadedFile $file, array $extensions): bool
    {
        $guessed = $file->guessExtension();

        if ($guessed !== null && in_array(strtolower($guessed), $extensions, true)) {
            return true;
        }

        return in_array(strtolower($file->getClientOriginalExtension()), self::LEGACY_OFFICE_EXTENSIONS, true)
            && in_array(strtolower($file->getClientOriginalExtension()), $extensions, true)
            && in_array($file->getMimeType(), self::OLE2_MIME_TYPES, true);
    }
}
