<?php

use App\Services\HtmlSanitizer;
use Dom\Element;
use Dom\HTMLDocument;

/**
 * HTML no formato que o editor TipTap emite de verdade (extensões e atributos
 * de resources/js/app.js; sem espaço entre as tags, como o getHTML()): títulos
 * com alinhamento, marcas de texto, cor/fonte/tamanho/versalete/subtítulo,
 * destaque, links, listas (com estilo, início e tipo), checklist, citação,
 * bloco de código, linha, imagem (centralizada, flutuante e com legenda),
 * tabela com colgroup/colspan/colwidth e div.
 */
function richEditorHtml(): string
{
    return implode('', [
        '<h1 style="text-align: center">Título</h1><h2>Subtítulo</h2><h3>Três</h3><h4>Quatro</h4><h5>Cinco</h5><h6 style="text-align: right">Seis</h6>',
        '<p style="text-align: justify">Texto com <strong>negrito</strong>, <em>itálico</em>, <u>sublinhado</u>, <s>riscado</s>, <code>código</code>, H<sub>2</sub>O, x<sup>2</sup>, ',
        '<mark data-color="#fde047" style="background-color: #fde047; color: inherit">destaque</mark>, <span style="color: #ef4444">cor</span>, ',
        '<span style="color: #3b82f6; font-family: Georgia, serif; font-size: 20px">fonte</span>, <span class="ts-small-caps">versalete</span> e ',
        '<span class="ts-subtitle">subtítulo</span>.<br>Nova linha</p>',
        '<p><a target="_blank" rel="noopener noreferrer nofollow" href="https://exemplo.mt.gov.br/pagina?x=1&amp;y=2" title="Página">link externo</a>, ',
        '<a rel="noopener noreferrer nofollow" href="/mural/artigo-1">link interno</a> e <a rel="noopener noreferrer nofollow" href="mailto:contato@exemplo.gov.br">e-mail</a></p>',
        '<ul style="list-style-type: square"><li><p>Item um</p></li><li><p>Item dois</p></li></ul>',
        '<ol style="list-style-type: lower-roman" start="3" type="i"><li><p>Três</p></li><li><p>Quatro</p></li></ol>',
        '<ul data-type="taskList"><li data-checked="true" data-type="taskItem"><label><input type="checkbox" checked="checked"><span></span></label><div><p>Feito</p></div></li>',
        '<li data-checked="false" data-type="taskItem"><label><input type="checkbox"><span></span></label><div><p>A fazer</p></div></li></ul>',
        '<blockquote><p>Citação</p></blockquote><pre><code class="language-php">echo "olá";</code></pre><hr>',
        '<img src="/storage/articles/body/abc123.jpg" alt="Foto" title="Título da foto" style="display: block; width: 50%; margin-left: auto; margin-right: auto; margin-bottom: 0; clear: both">',
        '<img src="/storage/articles/body/def456.jpg" style="float: left; width: 30%; margin-top: 0; margin-right: 1rem; margin-bottom: 0.5rem">',
        '<figure data-caption="Legenda" style="display: block; width: 50%; margin-bottom: 0; clear: both; margin-top: 0;">',
        '<img src="/storage/articles/body/ghi789.jpg" style="display: block; width: 100%;">',
        '<figcaption style="text-align: center; font-size: 0.875em; color: #64748b; margin-top: 0.375em;">Legenda</figcaption></figure>',
        '<table style="min-width: 75px"><colgroup><col style="min-width: 25px"><col style="width: 100px"></colgroup><tbody>',
        '<tr style="height: 40px"><th colspan="2" rowspan="1" colwidth="100,200" style="text-align: center"><p>Cabeçalho</p></th></tr>',
        '<tr><td><p>Célula</p></td><td colwidth="100"><p>Outra</p></td></tr></tbody></table>',
        '<div>Bloco div</div><p></p>',
    ]);
}

/**
 * Serialização padrão do HTML5: tags vazias (`<br>` x `<br />`), entidades
 * (`&#61;` x `=`) e aspas deixam de importar — sobra só o que o navegador
 * enxerga, para comparar o HTML de entrada com o devolvido pelo clean().
 */
function normalizedHtml(string $html): string
{
    return parseHtmlBody($html)->innerHTML;
}

function parseHtmlBody(string $html): Element
{
    return @HTMLDocument::createFromString('<!DOCTYPE html><body>'.$html.'</body>', 0, 'UTF-8')->body;
}

/**
 * Confere, pelo DOM do resultado (e não por trechos de texto), que nada
 * executável sobrou: só elementos e atributos da lista do editor, nenhum
 * `on*`, links só com http/https/mailto/tel ou relativos, imagens só com
 * http/https ou relativas, `style` só com propriedades inofensivas e sem
 * recurso externo, e todo link com rel="noopener noreferrer".
 */
function assertSafeEditorHtml(string $html): void
{
    $allowedTags = [
        'p', 'br', 'hr', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'strong', 'b', 'em', 'i', 'u', 's', 'sub', 'sup', 'mark',
        'span', 'div', 'blockquote', 'pre', 'code', 'ul', 'ol', 'li', 'label', 'input', 'a', 'img', 'figure', 'figcaption',
        'table', 'thead', 'tbody', 'colgroup', 'col', 'tr', 'th', 'td',
    ];
    $allowedAttributes = [
        'style', 'class', 'href', 'src', 'alt', 'title', 'target', 'rel', 'colspan', 'rowspan', 'colwidth', 'start', 'type',
        'checked', 'data-type', 'data-checked', 'data-color', 'data-caption',
    ];
    $allowedProperties = [
        'color', 'background-color', 'font-family', 'font-size', 'text-align', 'float', 'clear', 'width', 'height',
        'max-width', 'min-width', 'margin', 'margin-top', 'margin-right', 'margin-bottom', 'margin-left', 'display',
        'vertical-align', 'list-style-type',
    ];

    $violations = [];

    foreach (parseHtmlBody($html)->getElementsByTagName('*') as $element) {
        $tag = strtolower($element->localName);

        if (! in_array($tag, $allowedTags, true)) {
            $violations[] = "elemento <{$tag}>";
        }

        foreach ($element->attributes as $attribute) {
            $name = strtolower($attribute->name);
            $value = $attribute->value;

            if (! in_array($name, $allowedAttributes, true)) {
                $violations[] = "atributo {$name} em <{$tag}>";
            }

            $scheme = preg_match('/^([a-z][a-z0-9+.\-]*):/i', $value, $matches) ? strtolower($matches[1]) : null;

            if ($name === 'href' && $scheme !== null && ! in_array($scheme, ['http', 'https', 'mailto', 'tel'], true)) {
                $violations[] = "href com esquema {$scheme}:";
            }

            if ($name === 'src' && $scheme !== null && ! in_array($scheme, ['http', 'https'], true)) {
                $violations[] = "src com esquema {$scheme}:";
            }

            if ($name === 'style') {
                if (preg_match('/url\s*\(|expression|javascript:|@import|[\\\\<>]|\/\*/i', $value)) {
                    $violations[] = "style perigoso: {$value}";
                }

                foreach (array_filter(array_map('trim', explode(';', $value))) as $declaration) {
                    $property = strtolower(trim(explode(':', $declaration, 2)[0]));

                    if (! in_array($property, $allowedProperties, true)) {
                        $violations[] = "propriedade CSS {$property}";
                    }
                }
            }
        }

        if ($tag === 'a' && $element->getAttribute('rel') !== 'noopener noreferrer') {
            $violations[] = 'link sem rel="noopener noreferrer"';
        }

        if ($tag === 'input' && $element->getAttribute('type') !== 'checkbox') {
            $violations[] = 'input que não é checkbox';
        }
    }

    expect($violations)->toBe([]);
}

dataset('xss payloads', [
    'script tag' => '<p>Oi</p><script>alert(document.cookie)</script>',
    'script inside a paragraph' => '<p title="x"><script>alert(1)</script></p>',
    'nested script tag' => '<scr<script>ipt>alert(1)</scr</script>ipt>',
    'upper case script' => '<SCRIPT SRC=https://evil.example/x.js></SCRIPT>',
    'img onerror' => '<img src=x onerror=alert(1)>',
    'img onerror upper case' => '<IMG SRC=x ONERROR=alert(1)>',
    'img onerror with quotes' => '<img src="x" onerror="alert(\'xss\')">',
    'img onerror with slash separators' => '<img/src=x/onerror=alert(1)>',
    'javascript href' => '<a href="javascript:alert(1)">clique</a>',
    'javascript href with mixed case and leading spaces' => '<a href="  JaVaScRiPt:alert(1)">clique</a>',
    'javascript href with a tab' => "<a href=\"java\tscript:alert(1)\">clique</a>",
    'javascript href with an entity tab' => '<a href="jav&#x09;ascript:alert(1)">clique</a>',
    'javascript href with an entity letter' => '<a href="&#106;avascript:alert(1)">clique</a>',
    'vbscript href' => '<a href="vbscript:msgbox(1)">clique</a>',
    'data href' => '<a href="data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg==">clique</a>',
    'svg onload' => '<svg onload=alert(1)><circle r=1 /></svg>',
    'svg script' => '<svg><script>alert(1)</script></svg>',
    'math' => '<math><mi xlink:href="javascript:alert(1)">x</mi></math>',
    'iframe' => '<iframe src="https://evil.example"></iframe>',
    'iframe srcdoc' => '<iframe srcdoc="<script>alert(1)</script>"></iframe>',
    'object' => '<object data="javascript:alert(1)"></object>',
    'embed' => '<embed src="https://evil.example/x.swf">',
    'form' => '<form action="https://evil.example/login" method="post"><input name="senha" type="password"><button>Entrar</button></form>',
    'base' => '<base href="https://evil.example/"><a href="/x">x</a>',
    'link stylesheet' => '<link rel="stylesheet" href="https://evil.example/x.css">',
    'meta refresh' => '<meta http-equiv="refresh" content="0;url=javascript:alert(1)">',
    'style tag' => '<style>@import url(https://evil.example/x.css); body { display: none }</style><p>ok</p>',
    'style url javascript' => '<p style="background:url(javascript:alert(1))">x</p>',
    'style background image' => '<p style="background-image: url(https://evil.example/track.gif)">x</p>',
    'style expression' => '<p style="width: expression(alert(1))">x</p>',
    'style fixed overlay' => '<div style="position: fixed; inset: 0; z-index: 9999; background-color: white">x</div>',
    'style absolute overlay' => '<div style="position:absolute;top:0;left:0;width:100%;height:100%">x</div>',
    'style comment smuggling' => '<p style="color: red/*;*/; width: ur/**/l(x)">x</p>',
    'style css escape' => '<p style="color: \\72 ed; background: \\75 rl(x)">x</p>',
    'style import' => '<p style="@import url(x)">x</p>',
    'style negative margin' => '<div style="margin-left: -9999px">x</div>',
    'data uri image' => '<img src="data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg==">',
    'data uri svg image' => '<img src="data:image/svg+xml;base64,PHN2ZyBvbmxvYWQ9YWxlcnQoMSk+">',
    'javascript image' => '<img src="javascript:alert(1)">',
    'image srcset' => '<img src="/a.jpg" srcset="javascript:alert(1) 1x">',
    'event handlers on an allowed tag' => '<p onclick="alert(1)" onmouseover="alert(2)">x</p>',
    'autofocus input' => '<input autofocus onfocus=alert(1)>',
    'body onload' => '<body onload=alert(1)><p>x</p></body>',
    'quote breakout in a title' => '<a href="/x" title="&quot; onmouseover=&quot;alert(1)">x</a>',
    'quote breakout in a style' => '<p style="font-family: &quot; onmouseover=&quot;alert(1)">x</p>',
    'html comment' => '<p>a<!--<script>alert(1)</script>-->b</p>',
    'noscript breakout' => '<noscript><p title="</noscript><img src=x onerror=alert(1)>"></noscript>',
    'template' => '<template><script>alert(1)</script></template>',
    'textarea' => '<textarea><script>alert(1)</script></textarea>',
    'title element' => '<title><img src=x onerror=alert(1)></title>',
    'unknown element with a handler' => '<xss onclick="alert(1)">texto</xss>',
    'xlink href' => '<a xlink:href="javascript:alert(1)">x</a>',
    'name clobbering' => '<img name="body" id="location">',
]);

test('keeps everything the TipTap editor emits', function () {
    $clean = HtmlSanitizer::clean(richEditorHtml());

    // O único ajuste esperado: todo link sai com rel="noopener noreferrer"
    // (o editor acrescenta "nofollow", que não faz diferença numa intranet).
    expect(normalizedHtml($clean))->toBe(normalizedHtml(str_replace(' nofollow', '', richEditorHtml())));
});

test('keeps the plain output of a simple article', function () {
    expect(HtmlSanitizer::clean('<p>Conteúdo do artigo, com acentuação.</p>'))->toBe('<p>Conteúdo do artigo, com acentuação.</p>');
});

test('neutralizes the classic XSS payloads', function (string $payload) {
    assertSafeEditorHtml(HtmlSanitizer::clean($payload));
})->with('xss payloads');

test('is idempotent', function (string $html) {
    $clean = HtmlSanitizer::clean($html);

    expect(HtmlSanitizer::clean($clean))->toBe($clean);
})->with([
    'the editor sample' => fn () => richEditorHtml(),
    'a payload with entities and quotes' => '<p title="a&amp;b &quot;c&quot;" style="font-family: &quot;Times New Roman&quot;, serif; color: red;">1 + 1 = 2 @ <a href="https://a.com/?x=1&amp;y=2" target="foo">l</a></p>',
    'plain text' => 'apenas texto + 1 = 2 @ fim',
]);

test('is idempotent for every payload', function (string $payload) {
    $clean = HtmlSanitizer::clean($payload);

    expect(HtmlSanitizer::clean($clean))->toBe($clean);
})->with('xss payloads');

test('returns an empty string for null, empty and blank input', function (?string $html) {
    expect(HtmlSanitizer::clean($html))->toBe('');
})->with([null, '', "  \n\t "]);

test('returns an empty string when nothing but dangerous markup is left', function () {
    expect(HtmlSanitizer::clean('<script>alert(1)</script>'))->toBe('')
        ->and(HtmlSanitizer::clean('<iframe src="https://evil.example"></iframe>'))->toBe('');
});

test('does not truncate long articles', function () {
    $html = '<p>'.str_repeat('Parágrafo longo com acentuação. ', 2000).'FIM</p>';

    expect(strlen($html))->toBeGreaterThan(60000)
        ->and(HtmlSanitizer::clean($html))->toBe($html);
});

test('escapes text that merely looks like markup', function () {
    expect(HtmlSanitizer::clean('1 < 2 e 3 > 2'))->toBe('1 &lt; 2 e 3 &gt; 2');
});

test('forces rel noopener noreferrer on links, with or without target', function (string $html) {
    expect(HtmlSanitizer::clean($html))->toContain('rel="noopener noreferrer"')
        ->not->toContain('nofollow')
        ->not->toContain('opener noreferrer opener');
})->with([
    'target blank without rel' => '<a href="https://exemplo.gov.br" target="_blank">x</a>',
    'target blank with the editor rel' => '<a target="_blank" rel="noopener noreferrer nofollow" href="https://exemplo.gov.br">x</a>',
    'a rel that tries to keep the opener' => '<a href="https://exemplo.gov.br" target="_blank" rel="opener">x</a>',
    'internal link' => '<a href="/mural">x</a>',
]);

test('sends links that open a named window to a new tab', function () {
    expect(HtmlSanitizer::clean('<a href="https://exemplo.gov.br" target="janela-qualquer">x</a>'))
        ->toContain('target="_blank"')
        ->toContain('rel="noopener noreferrer"');
});

test('keeps http, https, mailto, tel and relative links', function (string $href) {
    $link = parseHtmlBody(HtmlSanitizer::clean('<a href="'.$href.'">x</a>'))->getElementsByTagName('a')->item(0);

    expect($link->getAttribute('href'))->toBe($href);
})->with([
    'https' => 'https://exemplo.gov.br/pagina',
    'http' => 'http://exemplo.gov.br/pagina',
    'mailto' => 'mailto:contato@exemplo.gov.br',
    'tel' => 'tel:6532223333',
    'root relative' => '/mural/artigo-1',
    'path relative' => 'artigos/1',
    'fragment' => '#secao',
]);

test('removes the href of links with any other scheme but keeps their text', function (string $href) {
    $clean = HtmlSanitizer::clean('<a href="'.$href.'">texto do link</a>');

    expect($clean)->not->toContain('href')
        ->toContain('texto do link');
})->with([
    'javascript' => 'javascript:alert(1)',
    'vbscript' => 'vbscript:msgbox(1)',
    'data' => 'data:text/html,x',
    'file' => 'file:///etc/passwd',
    'ftp' => 'ftp://exemplo.gov.br/arquivo',
    'blob' => 'blob:https://exemplo.gov.br/uuid',
]);

test('keeps images from http, https and relative URLs', function (string $src) {
    expect(HtmlSanitizer::clean('<img src="'.$src.'">'))->toBe('<img src="'.$src.'" />');
})->with([
    'storage' => '/storage/articles/body/abc123.jpg',
    'https' => 'https://exemplo.gov.br/foto.jpg',
    'http' => 'http://exemplo.gov.br/foto.jpg',
    'relative' => 'imagens/foto.jpg',
    'accented file name' => '/storage/events/ab12/Programação.png',
]);

test('keeps raster images embedded as base64 data URIs', function (string $src) {
    // O Symfony escreve "=" e "+" do base64 como entidades HTML (equivalentes no navegador).
    expect(html_entity_decode(HtmlSanitizer::clean('<img src="'.$src.'">')))->toBe('<img src="'.$src.'" />');
})->with([
    'png' => 'data:image/png;base64,iVBORw0KGgo=',
    'jpeg' => 'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQ==',
    'jpg' => 'data:image/jpg;base64,/9j/4AAQSkZJRg==',
    'gif' => 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7',
    'webp' => 'data:image/webp;base64,UklGRhoAAABXRUJQVlA4TA0AAAAvAAAAEAcQERGIiP4HAA==',
]);

test('removes the src of images with any other scheme or a data URI that is not a raster image', function (string $src) {
    expect(HtmlSanitizer::clean('<img src="'.$src.'" alt="foto">'))->toBe('<img alt="foto" />');
})->with([
    'data html' => 'data:text/html;base64,PHNjcmlwdD4=',
    'data svg' => 'data:image/svg+xml;base64,PHN2ZyBvbmxvYWQ9YWxlcnQoMSk+',
    'data png without base64' => 'data:image/png,iVBORw0KGgo=',
    'data png with a script hidden in the payload' => 'data:image/png;base64,iVBOR<script>alert(1)</script>',
    'data png with characters outside base64' => 'data:image/png;base64,iVBOR!!!@@@ onerror=alert(1)',
    'data uppercase scheme html' => 'DATA:text/html,<script>alert(1)</script>',
    'javascript' => 'javascript:alert(1)',
    'file' => 'file:///etc/passwd',
]);

test('does not let a data URI through links even when the image variant is allowed', function () {
    expect(HtmlSanitizer::clean('<a href="data:image/png;base64,iVBORw0KGgo=">imagem</a>'))
        ->not->toContain('href');
});

test('keeps only harmless CSS declarations', function (string $declaration, bool $kept) {
    $expected = $kept ? '<p style="'.$declaration.'">x</p>' : '<p>x</p>';

    expect(HtmlSanitizer::clean('<p style="'.$declaration.'">x</p>'))->toBe($expected);
})->with([
    'color' => ['color: #ff0000', true],
    'color name' => ['color: red', true],
    'color rgb' => ['color: rgb(255, 0, 0)', true],
    'background color' => ['background-color: #fde047', true],
    'font family' => ['font-family: Georgia, serif', true],
    'font size in px' => ['font-size: 20px', true],
    'font size in em' => ['font-size: 0.875em', true],
    'text align' => ['text-align: center', true],
    'float' => ['float: left', true],
    'clear' => ['clear: both', true],
    'width in percent' => ['width: 50%', true],
    'height in px' => ['height: 40px', true],
    'min width' => ['min-width: 25px', true],
    'max width' => ['max-width: 100%', true],
    'margin shorthand' => ['margin: 0 auto', true],
    'margin side' => ['margin-left: auto', true],
    'margin in rem' => ['margin-right: 1rem', true],
    'display block' => ['display: block', true],
    'display inline block' => ['display: inline-block', true],
    'vertical align' => ['vertical-align: middle', true],
    'list style type' => ['list-style-type: square', true],
    'position' => ['position: fixed', false],
    'inset' => ['inset: 0', false],
    'z index' => ['z-index: 9999', false],
    'top' => ['top: 0', false],
    'display none' => ['display: none', false],
    'display flex' => ['display: flex', false],
    'display grid' => ['display: grid', false],
    'background image' => ['background-image: url(x.png)', false],
    'background shorthand' => ['background: red', false],
    'background color with url' => ['background-color: url(x.png)', false],
    'opacity' => ['opacity: 0', false],
    'transform' => ['transform: scale(10)', false],
    'pointer events' => ['pointer-events: none', false],
    'negative margin' => ['margin-left: -10px', false],
    'viewport width' => ['width: 100vw', false],
    'absurd height' => ['height: 99999px', false],
    'important' => ['color: red !important', false],
    'unknown color function' => ['color: var(--x)', false],
    'unknown property' => ['-moz-binding: x', false],
]);

test('rewrites a style keeping the allowed declarations and the trailing semicolon', function () {
    expect(HtmlSanitizer::clean('<p style="color: #ff0000;position: fixed; text-align:center;background: url(x);width: 50%;">x</p>'))
        ->toBe('<p style="color: #ff0000; text-align: center; width: 50%;">x</p>');
});

test('keeps quoted font names without letting a quote or a semicolon split the declaration', function () {
    expect(HtmlSanitizer::clean('<span style="font-family: &quot;Times New Roman&quot;, serif; color: red">x</span>'))
        ->toBe('<span style="font-family: &#34;Times New Roman&#34;, serif; color: red">x</span>')
        ->and(HtmlSanitizer::clean('<span style="font-family: &quot;a; position: fixed&quot;">x</span>'))
        ->toBe('<span>x</span>');
});

test('keeps only the classes the editor uses', function () {
    expect(HtmlSanitizer::clean('<span class="ts-subtitle evil">a</span><span class="ts-small-caps">b</span><span class="evil">c</span>'))
        ->toBe('<span class="ts-subtitle">a</span><span class="ts-small-caps">b</span><span>c</span>')
        ->and(HtmlSanitizer::clean('<pre><code class="language-php bad">x</code></pre><p class="ts-subtitle">y</p>'))
        ->toBe('<pre><code class="language-php">x</code></pre><p>y</p>');
});

test('turns every input into a checkbox', function () {
    expect(HtmlSanitizer::clean('<input type="password" value="segredo"><input type="text" checked>'))
        ->toBe('<input type="checkbox" /><input checked type="checkbox" />');
});

test('keeps the text of harmless wrappers but drops the text of scripts, styles and forms', function () {
    expect(HtmlSanitizer::clean('<section><font color="red">texto</font> <center>centro</center></section>'))->toBe('texto centro')
        ->and(HtmlSanitizer::clean('<p>antes</p><script>segredo()</script><style>.segredo{}</style><form><p>segredo</p></form><p>depois</p>'))->toBe('<p>antes</p><p>depois</p>');
});

test('drops invalid numeric attributes and unknown list types', function () {
    expect(HtmlSanitizer::clean('<ol start="abc" type="x"><li><p>a</p></li></ol><table><tbody><tr><td colspan="999999" rowspan="2x" colwidth="a,b">c</td></tr></tbody></table>'))
        ->toBe('<ol><li><p>a</p></li></ol><table><tbody><tr><td>c</td></tr></tbody></table>');
});

test('keeps the data attributes of task lists, highlights and captions only in the editor format', function () {
    expect(HtmlSanitizer::clean('<ul data-type="outro"><li data-type="taskItem" data-checked="talvez">a</li></ul><mark data-color="javascript:x">b</mark>'))
        ->toBe('<ul><li data-type="taskItem">a</li></ul><mark>b</mark>');
});
