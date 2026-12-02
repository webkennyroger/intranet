<?php

namespace App\Services;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer as SymfonyHtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * Limpa o HTML do editor TipTap (corpo dos artigos) antes de ele ser exibido
 * com `{!! !!}`. O corpo é definido pelo navegador (`$wire.set('body', ...)`),
 * então sem isto quem pode editar artigos grava `<script>`, `onerror=`,
 * `javascript:` e afins (XSS armazenado). Passa só o que o editor emite de
 * verdade (extensões e atributos de resources/js/app.js): texto e estrutura,
 * listas e checklist, links, imagem com legenda, tabela, cor/fonte/alinhamento
 * via `style` (filtrado) e as classes `ts-small-caps`/`ts-subtitle`.
 *
 * O resultado é idempotente (`clean(clean($x)) === clean($x)`): pode ser
 * aplicado ao gravar e de novo ao exibir, cobrindo também corpos antigos. O
 * Symfony serializa tags vazias como `<br />` e codifica `+ = @` em entidades
 * numéricas; o navegador (e o editor ao reabrir) enxerga o mesmo conteúdo.
 */
class HtmlSanitizer
{
    /**
     * Teto do HTML de entrada, em bytes. O padrão do Symfony (20 KB) CORTARIA
     * em silêncio um artigo mais longo; o payload do Livewire já limita o corpo
     * a 1 MB, então este valor só protege contra entradas absurdas.
     */
    private const MAX_INPUT_BYTES = 5 * 1024 * 1024;

    /**
     * Elementos permitidos e seus atributos. Todo elemento que não está aqui
     * nem em UNWRAPPED é descartado COM o conteúdo (ação padrão do Symfony):
     * script, style, iframe, object, embed, form, svg, math, base, link, meta,
     * noscript, template, textarea, title etc. Atributos `on*` e qualquer outro
     * não listado somem. `style`, `class`, `data-*` e os numéricos passam
     * ainda pelo filtro de valores do attributeSanitizer().
     *
     * @var array<string, list<string>>
     */
    private const ELEMENTS = [
        'p' => ['style'],
        'br' => [],
        'hr' => [],
        'h1' => ['style'],
        'h2' => ['style'],
        'h3' => ['style'],
        'h4' => ['style'],
        'h5' => ['style'],
        'h6' => ['style'],
        'strong' => [],
        'b' => [],
        'em' => [],
        'i' => [],
        'u' => [],
        's' => [],
        'sub' => [],
        'sup' => [],
        'mark' => ['style', 'data-color'],
        'span' => ['style', 'class'],
        'div' => ['style'],
        'blockquote' => [],
        'pre' => [],
        'code' => ['class'],
        'ul' => ['style', 'data-type'],
        'ol' => ['style', 'start', 'type'],
        'li' => ['data-type', 'data-checked'],
        'label' => [],
        'input' => ['type', 'checked'],
        'a' => ['href', 'target', 'rel', 'title'],
        'img' => ['src', 'alt', 'title', 'style'],
        'figure' => ['style', 'data-caption'],
        'figcaption' => ['style'],
        'table' => ['style'],
        'thead' => [],
        'tbody' => [],
        'colgroup' => [],
        'col' => ['style'],
        'tr' => ['style'],
        'th' => ['colspan', 'rowspan', 'colwidth', 'style'],
        'td' => ['colspan', 'rowspan', 'colwidth', 'style'],
    ];

    /**
     * Elementos inofensivos que o TipTap não emite mas aparecem em HTML colado
     * de outros editores: perdem a tag e ficam só com o texto de dentro, em vez
     * de levar o texto junto como os demais elementos fora de ELEMENTS.
     *
     * @var list<string>
     */
    private const UNWRAPPED = [
        'abbr', 'article', 'aside', 'big', 'center', 'cite', 'dd', 'del', 'dfn', 'dl', 'dt', 'font', 'footer',
        'header', 'ins', 'kbd', 'main', 'nav', 'q', 'samp', 'section', 'small', 'strike', 'time', 'tt', 'var',
    ];

    private static ?SymfonyHtmlSanitizer $sanitizer = null;

    /**
     * HTML seguro para `{!! !!}`; string vazia para null/vazio. Links só com
     * http, https, mailto, tel e relativos (sempre com `rel="noopener
     * noreferrer"`); imagens só com http, https, relativo ou `data:image`
     * raster em base64 (png, jpeg, gif, webp — o editor mantém as que vêm de
     * HTML colado; nunca svg nem `data:` de outro tipo).
     */
    public static function clean(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        self::$sanitizer ??= new SymfonyHtmlSanitizer(self::config());

        return self::$sanitizer->sanitize($html);
    }

    private static function config(): HtmlSanitizerConfig
    {
        $config = (new HtmlSanitizerConfig)
            ->allowLinkSchemes(['http', 'https', 'mailto', 'tel'])
            ->allowRelativeLinks()
            ->allowMediaSchemes(['http', 'https', 'data'])
            ->allowRelativeMedias()
            ->forceAttribute('a', 'rel', 'noopener noreferrer')
            ->forceAttribute('input', 'type', 'checkbox')
            ->withAttributeSanitizer(self::attributeSanitizer())
            ->withMaxInputLength(self::MAX_INPUT_BYTES);

        foreach (self::ELEMENTS as $element => $attributes) {
            $config = $config->allowElement($element, $attributes);
        }

        foreach (self::UNWRAPPED as $element) {
            $config = $config->blockElement($element);
        }

        return $config;
    }

    /**
     * Valida o VALOR dos atributos que o Symfony deixa passar pelo nome:
     * `style` vira só as declarações CSS inofensivas (cor, fonte, alinhamento,
     * float, medidas — nada de position, url(), expression...), `class` só as
     * classes do editor e os demais (data-*, colspan, start...) só o formato
     * que o editor emite. Devolver null descarta o atributo. Href/target/rel
     * seguem com os sanitizadores padrão do Symfony; o `src` das imagens também
     * passa por eles, e aqui só se restringe o esquema `data:` (liberado nas
     * mídias) a imagens raster em base64.
     */
    private static function attributeSanitizer(): AttributeSanitizerInterface
    {
        return new class implements AttributeSanitizerInterface
        {
            private const LENGTH = '(?:0|\d{1,4}(?:\.\d{1,4})?(?:px|em|rem|%|pt))';

            private const COLOR = '(?:#[0-9a-f]{3,8}|(?:rgb|hsl)a?\([0-9a-z.,%\s\/+-]{1,60}\)|[a-z]{3,30})';

            private const SIZE = '(?:auto|none|fit-content|max-content|min-content|'.self::LENGTH.')';

            private const MARGIN = '(?:auto|'.self::LENGTH.')';

            /**
             * Propriedades CSS aceitas no `style` e o formato do valor de cada
             * uma (qualquer outra propriedade é descartada).
             *
             * @var array<string, string>
             */
            private const PROPERTIES = [
                'color' => self::COLOR,
                'background-color' => self::COLOR,
                'font-family' => '[\p{L}\p{N} _\-,."\']{1,200}',
                'font-size' => '(?:xx-small|x-small|small|medium|large|x-large|xx-large|smaller|larger|'.self::LENGTH.')',
                'text-align' => 'left|right|center|justify|start|end',
                'float' => 'left|right|none',
                'clear' => 'none|left|right|both',
                'display' => 'block|inline|inline-block',
                'vertical-align' => 'baseline|top|middle|bottom|text-top|text-bottom|sub|super|'.self::LENGTH,
                'width' => self::SIZE,
                'height' => self::SIZE,
                'min-width' => self::SIZE,
                'max-width' => self::SIZE,
                'margin' => self::MARGIN.'(?:\s+'.self::MARGIN.'){0,3}',
                'margin-top' => self::MARGIN,
                'margin-right' => self::MARGIN,
                'margin-bottom' => self::MARGIN,
                'margin-left' => self::MARGIN,
                'list-style-type' => '[a-z-]{3,30}',
            ];

            /**
             * Formato aceito para o valor de cada atributo (a chave "elemento.
             * atributo" vale só para aquele elemento).
             *
             * @var array<string, string>
             */
            private const FORMATS = [
                'ul.data-type' => '/^taskList$/',
                'li.data-type' => '/^taskItem$/',
                'li.data-checked' => '/^(?:true|false)$/',
                'mark.data-color' => '/^'.self::COLOR.'$/i',
                'ol.start' => '/^-?\d{1,6}$/',
                'ol.type' => '/^[1aAiI]$/',
                'input.type' => '/^checkbox$/i',
                'colspan' => '/^[1-9]\d{0,2}$/',
                'rowspan' => '/^[1-9]\d{0,2}$/',
                'colwidth' => '/^\d{1,5}(?:,\d{1,5})*$/',
            ];

            public function getSupportedElements(): ?array
            {
                return null;
            }

            public function getSupportedAttributes(): ?array
            {
                return ['src', 'style', 'class', 'data-type', 'data-checked', 'data-color', 'start', 'type', 'colspan', 'rowspan', 'colwidth'];
            }

            public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
            {
                return match ($attribute) {
                    'src' => $this->source($value),
                    'style' => $this->style($value),
                    'class' => $this->classes($element, $value),
                    default => $this->format($element, $attribute, $value),
                };
            }

            /**
             * Os esquemas http, https e relativo já foram validados pelo Symfony;
             * o `data:` só passa se for imagem raster em base64 (inerte no
             * navegador). Svg, html e qualquer outro tipo `data:` são descartados.
             */
            private function source(string $value): ?string
            {
                $value = trim($value);

                if (stripos($value, 'data:') !== 0) {
                    return $value;
                }

                return preg_match('/^data:image\/(?:png|jpe?g|gif|webp);base64,[A-Za-z0-9+\/]+={0,2}$/i', $value) === 1 ? $value : null;
            }

            private function format(string $element, string $attribute, string $value): ?string
            {
                $format = self::FORMATS["{$element}.{$attribute}"] ?? self::FORMATS[$attribute] ?? null;

                return $format !== null && preg_match($format, $value) === 1 ? $value : null;
            }

            private function classes(string $element, string $value): ?string
            {
                $allowed = array_filter(
                    preg_split('/\s+/', trim($value), -1, PREG_SPLIT_NO_EMPTY) ?: [],
                    fn (string $class): bool => match ($element) {
                        'span' => in_array($class, ['ts-small-caps', 'ts-subtitle'], true),
                        'code' => preg_match('/^language-[A-Za-z0-9_+#.\-]{1,40}$/', $class) === 1,
                        default => false,
                    },
                );

                return $allowed === [] ? null : implode(' ', $allowed);
            }

            /**
             * Mantém só as declarações de PROPERTIES com valor no formato
             * esperado e sem nada que carregue código ou recurso externo
             * (url(), expression, javascript:, @import, "\", "<", comentário,
             * !important). Preserva o ";" final quando o original tinha.
             */
            private function style(string $style): ?string
            {
                $kept = [];

                foreach ($this->declarations($style) as $declaration) {
                    if (! str_contains($declaration, ':')) {
                        continue;
                    }

                    [$property, $value] = array_map('trim', explode(':', $declaration, 2));
                    $property = strtolower($property);
                    $format = self::PROPERTIES[$property] ?? null;

                    if ($format === null
                        || preg_match('/url\s*\(|expression|javascript:|@import|[\\\\<>!]|\/\*/i', $value)
                        || ! preg_match('~^(?:inherit|initial|unset|'.$format.')$~iu', $value)) {
                        continue;
                    }

                    $kept[] = "{$property}: {$value}";
                }

                if ($kept === []) {
                    return null;
                }

                return implode('; ', $kept).(str_ends_with(rtrim($style), ';') ? ';' : '');
            }

            /**
             * Separa as declarações por ";" fora de aspas e de parênteses.
             *
             * @return list<string>
             */
            private function declarations(string $style): array
            {
                $declarations = [];
                $current = '';
                $quote = null;
                $depth = 0;

                foreach (str_split($style) as $char) {
                    if ($quote !== null) {
                        $quote = $char === $quote ? null : $quote;
                    } elseif ($char === '"' || $char === "'") {
                        $quote = $char;
                    } elseif ($char === '(') {
                        $depth++;
                    } elseif ($char === ')') {
                        $depth = max(0, $depth - 1);
                    } elseif ($char === ';' && $depth === 0) {
                        $declarations[] = $current;
                        $current = '';

                        continue;
                    }

                    $current .= $char;
                }

                $declarations[] = $current;

                return $declarations;
            }
        };
    }
}
