<?php

// Achados de auditoria do front-end: rótulos ligados aos campos, tema escuro
// antes da primeira pintura, FontAwesome local, modais (Esc/foco/rótulo),
// sessão expirada, contraste, um único <h1>, lightbox acessível e demais
// ajustes de acessibilidade dos layouts. O que depende de um navegador de
// verdade (foco, Esc, inert em ação) fica de fora: aqui só a marcação que o
// servidor entrega.

use App\Models\Photo;
use App\Models\PhotoAlbum;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Support\Facades\Blade;

/** Luminância relativa (WCAG) de uma cor "#rrggbb". */
function wcagLuminance(string $hex): float
{
    $channels = array_map(function (string $part): float {
        $value = hexdec($part) / 255;

        return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
    }, str_split(ltrim($hex, '#'), 2));

    return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
}

function wcagContrast(string $foreground, string $background): float
{
    $a = wcagLuminance($foreground);
    $b = wcagLuminance($background);

    return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
}

// --- 1. <label for> ligado ao campo -------------------------------------------

test('every labelled form control ties its label to the field with a matching for and id', function (string $markup) {
    $html = Blade::render($markup);

    expect($html)->toMatch('/<label[^>]*\sfor="([^"]+)"/');
    preg_match('/<label[^>]*\sfor="([^"]+)"/', $html, $matches);
    expect($html)->toContain('id="'.$matches[1].'"');
})->with([
    'input' => '<x-ui.input label="Nome" wire:model="name" />',
    'textarea' => '<x-ui.textarea label="Descrição" wire:model="description" />',
    'select' => '<x-ui.select label="Papel" wire:model="role" />',
    'date picker' => '<x-ui.date-picker label="Data" wire:model="date" />',
    'autocomplete' => '<x-ui.autocomplete label="Ícone" :options="[\'a\', \'b\']" />',
    'time picker' => '<x-ui.time-picker label="Hora" />',
    'file upload' => '<x-ui.file-upload label="Arquivo" />',
]);

test('an id passed by the caller is the one the label points to', function () {
    $html = Blade::render('<x-ui.input label="E-mail" id="meu-email" />');

    expect($html)->toContain('for="meu-email"')
        ->and(substr_count($html, 'id="meu-email"'))->toBe(1);
});

test('two fields of the same kind on one page never share an id', function () {
    $html = Blade::render('<x-ui.input label="A" /><x-ui.input label="B" />');

    preg_match_all('/<label[^>]*\sfor="([^"]+)"/', $html, $matches);

    expect($matches[1])->toHaveCount(2)
        ->and($matches[1][0])->not->toBe($matches[1][1]);
});

// --- 2. tema escuro sem flash branco ------------------------------------------

test('the dark theme is applied from the head of the site, admin and error pages', function () {
    $needle = "document.documentElement.classList.add('dark')";

    $this->actingAs(User::factory()->create())->get(route('inicio'))->assertSee($needle, false);
    $this->get('/rota-inexistente')->assertNotFound()->assertSee($needle, false);

    actingAsRole('Administrador');
    $this->get(route('dashboard'))->assertSee($needle, false);
});

test('the theme script runs before the page content, inside the head', function () {
    $html = $this->actingAs(User::factory()->create())->get(route('inicio'))->getContent();

    expect(strpos($html, "classList.add('dark')"))->toBeLessThan(strpos($html, '</head>'));
});

test('the error pages carry their own dark palette so the dark theme is readable there', function () {
    $this->get('/rota-inexistente')
        ->assertNotFound()
        ->assertSee('html.dark', false)
        ->assertSee('--bg-base: #0e0e11', false);
});

test('the text accent colour turns into the readable light green in the dark theme, on the site and in the admin', function () {
    $dark = SiteSetting::current()->darkActiveTextColor();

    $this->actingAs(User::factory()->create())->get(route('inicio'))
        ->assertSee('--brand-text: var(--brand-primary);', false)
        ->assertSee("--brand-text: {$dark};", false);

    actingAsRole('Administrador');
    $this->get(route('dashboard'))
        ->assertSee('--admin-text: var(--admin-primary);', false)
        ->assertSee("--admin-text: {$dark};", false);
});

test('the site uses the same green as the admin menu for every accent in the dark theme', function () {
    $setting = SiteSetting::current();
    $fill = SiteSetting::darkActiveHighlightBgFor($setting->primary_color);

    $this->actingAs(User::factory()->create())->get(route('inicio'))
        ->assertSee("--brand-primary: {$fill};", false)
        ->assertSee("--sidebar-active-bg: {$fill};", false)
        ->assertSee("--brand-primary: {$setting->primary_color};", false);

    auth()->logout();

    $this->get(route('login'))->assertSee("--brand-primary: {$fill};", false);
});

test('the admin uses the green of the active menu item for every accent in the dark theme', function () {
    $setting = SiteSetting::current();
    $fill = SiteSetting::darkActiveHighlightBgFor($setting->primary_color);
    [$first, , , $last] = $setting->heroGradientStops($fill);

    actingAsRole('Administrador');

    $this->get(route('dashboard'))
        ->assertSee("--admin-primary: {$fill};", false)
        ->assertSee("--admin-sidebar-active-bg: {$fill};", false)
        ->assertSee("--admin-hero: linear-gradient(135deg, {$first} 0%", false)
        ->assertSee("{$last} 100%);", false)
        ->assertSee("--admin-primary: {$setting->primary_color};", false);
});

// --- 3. FontAwesome servido pelo próprio site ----------------------------------

test('the icon font is bundled with the site instead of loaded from a CDN', function () {
    $site = $this->actingAs(User::factory()->create())->get(route('inicio'))->getContent();
    actingAsRole('Administrador');
    $admin = $this->get(route('dashboard'))->getContent();

    foreach ([$site, $admin] as $html) {
        expect($html)->not->toContain('cdnjs.cloudflare.com')->not->toContain('font-awesome/6');
    }

    expect(file_get_contents(resource_path('css/app.css')))->toContain('@fortawesome/fontawesome-free/css/all.min.css');
});

// --- 4. modal de papéis --------------------------------------------------------

test('the role form modal is a labelled dialog that traps focus and closes with Esc', function () {
    actingAsRole('Super Administrador');

    $this->get(route('admin.roles.index'))
        ->assertOk()
        ->assertSee('role="dialog"', false)
        ->assertSee('aria-modal="true"', false)
        ->assertSee('aria-labelledby="role-form-title"', false)
        ->assertSee('id="role-form-title"', false)
        ->assertSee('x-trap="open"', false)
        ->assertSee('x-on:keydown.escape.window="open && $wire.closeRoleForm()"', false);
});

// --- 5. Esc do confirm-modal não fecha o modal de baixo ------------------------

test('the confirm modal handles Esc first and stops it from reaching the modal underneath', function () {
    $html = Blade::render('<x-ui.confirm-modal />');

    expect($html)->toContain('x-on:keydown.escape.window.capture="if (open) { $event.stopImmediatePropagation(); close(); }"');
});

// --- 6 e 12. sessão expirada e indicador de carregamento -----------------------

test('every Livewire layout handles an expired session in Portuguese and reloads the page', function () {
    // O Livewire só imprime os scripts uma vez por instância da aplicação: limpa o estado entre as requisições.
    $login = $this->get(route('login'))->getContent();
    app('livewire')->flushState();
    $site = $this->actingAs(User::factory()->create())->get(route('inicio'))->getContent();
    app('livewire')->flushState();
    actingAsRole('Administrador');
    $admin = $this->get(route('dashboard'))->getContent();

    foreach ([$site, $admin, $login] as $html) {
        expect($html)->toContain('Livewire.interceptRequest')
            ->toContain('error.response.status !== 419')
            ->toContain('Sua sessão expirou')
            ->toContain('window.location.reload()')
            ->toContain('data-livewire-loading');
        // O ouvinte tem de existir antes de o Livewire iniciar.
        expect(strpos($html, "addEventListener('livewire:init'"))->toBeLessThan(strpos($html, 'data-update-uri'));
    }
});

test('the stylesheet draws a global progress bar while a Livewire request is pending', function () {
    $css = file_get_contents(resource_path('css/app.css'));

    expect($css)->toContain('html[data-livewire-loading]::after')
        ->toContain('@keyframes livewire-progress');
});

// --- 7. contraste --------------------------------------------------------------

test('the muted text colour passes WCAG AA on the light surfaces', function () {
    preg_match('/:root\s*\{[^}]*--text-muted:\s*(#[0-9a-f]{6});/is', file_get_contents(resource_path('css/app.css')), $matches);

    foreach (['#ffffff', '#f8fafc', '#f1f5f9'] as $surface) {
        expect(wcagContrast($matches[1], $surface))->toBeGreaterThanOrEqual(4.5);
    }
});

test('the coloured button variants keep white text at 4.5:1 or better', function (string $variant) {
    $html = Blade::render('<x-ui.button variant="'.$variant.'">Ação</x-ui.button>');

    preg_match('/background-color:\s*(#[0-9a-f]{6})/i', $html, $matches);

    expect(wcagContrast('#ffffff', $matches[1]))->toBeGreaterThanOrEqual(4.5);
})->with(['danger', 'warning', 'info']);

// --- 8. um único <h1> ----------------------------------------------------------

test('each site page has exactly one h1', function (string $route) {
    $html = $this->actingAs(User::factory()->create())->get(route($route))->assertOk()->getContent();

    expect(substr_count($html, '<h1'))->toBe(1);
})->with(['inicio', 'photos.index', 'mural.index']);

// --- 9. lightbox ---------------------------------------------------------------

test('the lightbox is a modal dialog that traps focus and sandboxes its video iframe', function () {
    $html = Blade::render('<x-ui.lightbox />');

    expect($html)->toContain('role="dialog"')
        ->toContain('aria-modal="true"')
        ->toContain('x-trap="open"')
        ->toContain(':title="current.name')
        ->toContain('sandbox="allow-scripts allow-same-origin allow-presentation"')
        ->toContain('referrerpolicy="strict-origin-when-cross-origin"')
        ->toContain('allow="autoplay; encrypted-media; picture-in-picture; fullscreen"');
});

test('the lightbox keys only act while it is open', function () {
    $html = Blade::render('<x-ui.lightbox />');

    expect($html)->toContain('@keydown.arrow-right.window="open && next()"')
        ->toContain('@keydown.arrow-left.window="open && prev()"')
        ->toContain('@keydown.escape.window.capture="if (open)')
        ->not->toContain('.window="next()"')
        ->not->toContain('.window="prev()"');
});

test('a video that cannot be embedded shows a notice and a link instead of a blank iframe', function () {
    $html = Blade::render('<x-ui.lightbox />');

    expect($html)->toContain('Este vídeo não pode ser exibido aqui.')
        ->toContain('rel="noopener noreferrer"');
});

// --- 10. formatHtmlCode --------------------------------------------------------

test('the code formatter parses the article html in an inert document', function () {
    // O formatador vive em js/editor/html-code.js desde que o app.js foi dividido em módulos.
    $js = file_get_contents(resource_path('js/editor/html-code.js'));

    expect($js)->toContain("new DOMParser().parseFromString(html, 'text/html')")
        ->not->toContain('container.innerHTML = html');
});

// --- 11. acessibilidade menor --------------------------------------------------

test('a photo without a caption still gives its button an accessible name', function () {
    $album = PhotoAlbum::factory()->create(['title' => 'Confraternização']);
    Photo::factory()->for($album, 'album')->create(['caption' => null]);

    $this->actingAs(User::factory()->create())
        ->get(route('photos.show', $album))
        ->assertSee('alt="Foto 1 do álbum Confraternização"', false);
});

test('the filter tabs tell assistive technology which one is active', function () {
    $html = Blade::render('<x-admin.filter-tabs :tabs="[\'a\' => \'Todas\', \'b\' => \'Ativas\']" active="b" />');

    expect($html)->toContain('aria-pressed="true"')
        ->and(substr_count($html, 'aria-pressed="false"'))->toBe(1);
});

test('the media tabs expose their pressed state', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('photos.index'))
        ->assertSee(':aria-pressed="activeTab === \'fotos\'', false)
        ->assertSee(':aria-pressed="activeTab === \'videos\'', false);
});

test('the off-canvas menus are inert while closed on small screens', function () {
    $site = $this->actingAs(User::factory()->create())->get(route('inicio'))->getContent();
    actingAsRole('Administrador');
    $admin = $this->get(route('dashboard'))->getContent();

    expect($site)->toContain(':inert="! desktop && ! mobileSidebarOpen"');
    expect($admin)->toContain(':inert="! desktop && ! mobileSidebarOpen"')
        ->toContain(':aria-expanded="(sidebarCollapsed ? flyoutOpen : open)');
});

test('both layouts start with a skip link that lands on the main content', function () {
    $site = $this->actingAs(User::factory()->create())->get(route('inicio'))->getContent();
    actingAsRole('Administrador');
    $admin = $this->get(route('dashboard'))->getContent();

    foreach ([$site, $admin] as $html) {
        expect($html)->toContain('href="#conteudo"')
            ->toContain('Pular para o conteúdo')
            ->toContain('<main id="conteudo"');
    }
});

test('the user menus announce a popup, track their state and close with Esc', function () {
    $site = $this->actingAs(User::factory()->create())->get(route('inicio'))->getContent();
    actingAsRole('Administrador');
    $admin = $this->get(route('dashboard'))->getContent();

    foreach ([$site, $admin] as $html) {
        expect($html)->toContain('aria-haspopup="true"')
            ->toContain('x-data="{ userMenuOpen: false }" @keydown.escape="userMenuOpen = false"');
    }
});

// --- 13. resíduos do Tailwind v3 -----------------------------------------------

test('the UI kit and layouts use the Tailwind v4 shrink-0 utility', function () {
    $offenders = collect(glob(resource_path('views/components/{ui,layout,admin,site}/*.blade.php'), GLOB_BRACE))
        ->merge(glob(resource_path('views/layouts/*.blade.php')))
        ->filter(fn (string $file): bool => str_contains(file_get_contents($file), 'flex-shrink-0'))
        ->all();

    expect($offenders)->toBe([]);
});

test('the font stack no longer names a webfont that is never loaded', function () {
    expect(file_get_contents(resource_path('css/app.css')))->not->toContain('Instrument Sans');
});
