<?php

use App\Livewire\Admin\Appearance\AppearanceForm;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Exceptions\PublicPropertyNotFoundException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

/**
 * Grava uma cor direto na linha de configurações, como um dado antigo ou
 * editado à mão: nem o formulário nem o model gravam um valor assim.
 */
function saveRawPrimaryColor(string $color): void
{
    SiteSetting::current();
    DB::table('site_settings')->where('id', 1)->update(['primary_color' => $color]);
}

test('the default site setting uses green as the primary color', function () {
    expect(SiteSetting::current()->primary_color)->toBe('#00C950');
});

test('a Super Administrador can view the appearance settings page', function () {
    actingAsRole('Super Administrador');

    $this->get(route('admin.appearance.edit'))->assertStatus(200);
});

test('an Administrador cannot view the appearance settings page', function () {
    actingAsRole('Administrador');

    $this->get(route('admin.appearance.edit'))->assertStatus(403);
});

test('a Defensor cannot view the appearance settings page', function () {
    actingAsRole('Defensor');

    $this->get(route('admin.appearance.edit'))->assertStatus(403);
});

test('the save buttons are only offered to who may update the appearance', function () {
    actingAsRole('Super Administrador');
    Role::create(['name' => 'Visualizador', 'guard_name' => 'web'])->givePermissionTo('appearance.view');
    $viewer = User::factory()->create();
    $viewer->assignRole('Visualizador');

    $this->get(route('admin.appearance.edit'))->assertSee('Salvar cor');

    $this->actingAs($viewer)
        ->get(route('admin.appearance.edit'))
        ->assertOk()
        ->assertSee('Cor de destaque')
        ->assertDontSee('Salvar cor')
        ->assertDontSee('Restaurar padrão');
});

test('a Super Administrador can update the primary color', function () {
    actingAsRole('Super Administrador');

    Livewire::test(AppearanceForm::class)
        ->set('primaryColor', '#ec4899')
        ->call('save')
        ->assertHasNoErrors();

    expect(SiteSetting::current()->primary_color)->toBe('#EC4899');
});

test('saving requires the appearance.update permission', function () {
    actingAsRole('Administrador');

    Livewire::test(AppearanceForm::class)
        ->set('primaryColor', '#EC4899')
        ->call('save')
        ->assertForbidden();

    expect(SiteSetting::current()->primary_color)->toBe('#00C950');
});

test('an invalid hex color is rejected', function () {
    actingAsRole('Super Administrador');

    Livewire::test(AppearanceForm::class)
        ->set('primaryColor', 'not-a-color')
        ->call('save')
        ->assertHasErrors(['primaryColor']);

    expect(SiteSetting::current()->primary_color)->toBe('#00C950');
});

test('a color that is not exactly #RRGGBB is rejected with the message for that format', function (string $color) {
    actingAsRole('Super Administrador');

    Livewire::test(AppearanceForm::class)
        ->set('primaryColor', $color)
        ->call('save')
        ->assertHasErrors(['primaryColor' => 'regex'])
        ->assertSee('Use uma cor no formato #RRGGBB, por exemplo #00C950.');

    expect(SiteSetting::current()->primary_color)->toBe('#00C950');
})->with([
    'without the hash' => 'EC4899',
    'three digits' => '#EC4',
    'seven digits' => '#EC48990',
    'letters out of the hex range' => '#GGGGGG',
    'with a trailing line break' => "#EC4899\n",
    'with a trailing space' => '#EC4899 ',
]);

test('a missing color is rejected asking for one', function () {
    actingAsRole('Super Administrador');

    Livewire::test(AppearanceForm::class)
        ->set('primaryColor', '')
        ->call('save')
        ->assertHasErrors(['primaryColor' => 'required'])
        ->assertSee('Escolha uma cor de destaque.');
});

test('saving the color asks the browser to reload the page and carries the success toast with it', function () {
    actingAsRole('Super Administrador');

    Livewire::test(AppearanceForm::class)
        ->set('primaryColor', '#ec4899')
        ->call('save')
        ->assertDispatched('appearance-saved-reload', title: 'Aparência', message: 'Cor de destaque salva com sucesso.', variant: 'success');
});

test('the page listens to the save event to reload itself and shows the toast it carries after the reload', function () {
    actingAsRole('Super Administrador');

    $this->get(route('admin.appearance.edit'))
        ->assertSee('x-on:appearance-saved-reload.window="', false)
        ->assertSee("sessionStorage.getItem('appearance-saved-toast')", false);
});

test('a legacy invalid color saved in the database never reaches the CSS of the layouts', function (string $invalidColor) {
    saveRawPrimaryColor($invalidColor);
    actingAsRole('Super Administrador');

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee('--admin-primary: #00C950;', false);

    $this->get(route('inicio'))
        ->assertOk()
        ->assertSee('--brand-primary: #00C950;', false);
})->with([
    'color name' => 'red',
    'css injection' => 'red; } body { display: none',
    'three digits' => '#fff',
    'with alpha' => '#00C950FF',
    'with a trailing line break' => "#00C950\n",
    'empty' => '',
]);

test('a legacy invalid color is replaced by the default one when the settings are read', function () {
    saveRawPrimaryColor('red; } body { display: none');

    $setting = SiteSetting::current();

    expect($setting->primary_color)->toBe('#00C950')
        ->and($setting->primaryHoverColor())->toBe('#00a040');
});

test('a valid saved color is kept as it is, in either case', function (string $color) {
    saveRawPrimaryColor($color);

    expect(SiteSetting::current()->primary_color)->toBe($color);
})->with([
    'upper case' => '#EC4899',
    'lower case' => '#ec4899',
]);

test('the appearance form starts from the default color when the saved one is invalid', function () {
    saveRawPrimaryColor('not-a-color');
    actingAsRole('Super Administrador');

    Livewire::test(AppearanceForm::class)->assertSet('primaryColor', '#00C950');
});

test('the quick palette offers the Tailwind v4 colors, not the v3 ones', function () {
    actingAsRole('Super Administrador');

    $this->get(route('admin.appearance.edit'))
        ->assertSee('background-color: #F6339A;', false)
        ->assertDontSee('background-color: #EC4899;', false);
});

test('the quick palette cannot be changed from the browser', function () {
    actingAsRole('Super Administrador');

    expect(fn () => Livewire::test(AppearanceForm::class)->set('palette', ['Rosa' => "'); alert(1); ('"]))
        ->toThrow(PublicPropertyNotFoundException::class);
});

test('white is not offered as an accent color option, since buttons/links in white would be invisible on white cards', function () {
    actingAsRole('Super Administrador');

    $html = $this->get(route('admin.appearance.edit'))->getContent();

    expect($html)->not->toContain('background-color: #FFFFFF;');
});

test('the page offers only the primary color, none of the removed chrome options', function () {
    actingAsRole('Super Administrador');

    $this->get(route('admin.appearance.edit'))
        ->assertSee('Cor de destaque')
        ->assertDontSee('Canto da marca')
        ->assertDontSee('Barra superior')
        ->assertDontSee('Menu lateral')
        ->assertDontSee('Cor do texto');
});

test('the admin layout derives the sidebar active highlight from the saved primary color', function () {
    SiteSetting::current()->update(['primary_color' => '#2563EB']);
    actingAsRole('Super Administrador');

    $this->get(route('admin.users.index'))
        ->assertSee('--admin-primary: #2563EB', false)
        ->assertSee('--admin-sidebar-active-bg: '.SiteSetting::current()->primaryLightColor(), false)
        ->assertSee('--admin-sidebar-active-text: '.SiteSetting::current()->primaryHoverColor(), false)
        ->assertDontSee('--admin-sidebar:', false)
        ->assertDontSee('--admin-header:', false);
});

test('the public site layout reflects the saved primary color', function () {
    SiteSetting::current()->update(['primary_color' => '#EC4899']);
    actingAsRole('Defensor');

    $this->get(route('inicio'))
        ->assertSee('--brand-primary: #EC4899', false);
});

test('readable text color flips between dark and light based on background brightness', function () {
    expect(SiteSetting::readableTextFor('#FFFFFF'))->toBe('#312a2a')
        ->and(SiteSetting::readableTextFor('#000000'))->toBe('#f4f4f5')
        ->and(SiteSetting::readableTextFor('#0C4A34'))->toBe('#f4f4f5');
});

test('hero gradient stops get progressively darker and follow the primary color', function () {
    $setting = SiteSetting::current();
    $setting->update(['primary_color' => '#22B573']);

    [$stop0, $stop35, $stop65, $stop100] = $setting->heroGradientStops();

    expect($stop0)->toBe('#22B573')
        ->and($stop100)->toBe($setting->primaryHoverColor())
        ->and(hexBrightness($stop0))->toBeGreaterThan(hexBrightness($stop35))
        ->and(hexBrightness($stop35))->toBeGreaterThan(hexBrightness($stop65))
        ->and(hexBrightness($stop65))->toBeGreaterThan(hexBrightness($stop100));
});

function hexBrightness(string $hex): int
{
    [$red, $green, $blue] = sscanf($hex, '#%02x%02x%02x');

    return $red + $green + $blue;
}
