<?php

namespace App\Livewire\Admin\Appearance;

use App\Models\SiteSetting;
use Livewire\Component;

/**
 * Tela admin "Aparência": deixa quem tem a permissão appearance.update (por
 * padrão, só o Super Administrador) trocar a cor de destaque do sistema
 * (botões, links, item ativo do menu) usando uma paleta pré-definida ou um hex
 * customizado, e salva isso em SiteSetting. A pré-visualização ao vivo roda só
 * no navegador (Alpine); nada é gravado até clicar em salvar.
 */
class AppearanceForm extends Component
{
    /**
     * Paleta oficial do Tailwind CSS v4 (https://uicolors.app/tailwind-colors),
     * na mesma ordem do site, sempre no tom 500 — Preto puro fica na ponta
     * por conveniência (não existe como tom 500). Branco não entra: botões,
     * links e realces brancos ficariam invisíveis em cima de cards brancos.
     * Constante (e não propriedade pública) porque não é estado: o navegador
     * não pode alterá-la, e ela não viaja a cada requisição do Livewire.
     *
     * @var array<string, string>
     */
    public const PALETTE = [
        'Red' => '#FB2C36',
        'Orange' => '#FF6900',
        'Amber' => '#FE9A00',
        'Yellow' => '#F0B100',
        'Lime' => '#7CCF00',
        'Green' => '#00C950',
        'Emerald' => '#00BC7D',
        'Teal' => '#00BBA7',
        'Cyan' => '#00B8DB',
        'Sky' => '#00A6F4',
        'Blue' => '#2B7FFF',
        'Indigo' => '#615FFF',
        'Violet' => '#8E51FF',
        'Purple' => '#AD46FF',
        'Fuchsia' => '#E12AFB',
        'Pink' => '#F6339A',
        'Rose' => '#FF2056',
        'Slate' => '#62748E',
        'Gray' => '#6A7282',
        'Zinc' => '#71717B',
        'Neutral' => '#737373',
        'Stone' => '#79716B',
        'Taupe' => '#7C6D67',
        'Mauve' => '#79697B',
        'Mist' => '#67787C',
        'Olive' => '#7C7C67',
        'Preto' => '#000000',
    ];

    public string $primaryColor = SiteSetting::DEFAULT_PRIMARY_COLOR;

    public function mount(): void
    {
        $this->primaryColor = SiteSetting::current()->primary_color;
    }

    public function save(): void
    {
        abort_unless(auth()->user()->can('appearance.update'), 403);

        $this->validate([
            'primaryColor' => ['required', 'regex:'.SiteSetting::COLOR_PATTERN],
        ], [
            'primaryColor.required' => 'Escolha uma cor de destaque.',
            'primaryColor.regex' => 'Use uma cor no formato #RRGGBB, por exemplo #00C950.',
        ]);

        SiteSetting::current()->update(['primary_color' => strtoupper($this->primaryColor)]);

        // O navegador recarrega a página de verdade (e não um redirect do próprio
        // Livewire, que alguns navegadores podem resolver sem ir ao servidor): o
        // bloco <style> do <head> só é montado no carregamento inicial, então só
        // um reload completo aplica a cor nova no mesmo instante. O toast viaja no
        // próprio evento, e a view o mostra depois do reload: um flash de sessão
        // não serve, o Livewire o apaga em toda atualização que não redireciona.
        $this->dispatch('appearance-saved-reload', title: 'Aparência', message: 'Cor de destaque salva com sucesso.', variant: 'success');
    }

    public function render()
    {
        return view('livewire.admin.appearance.appearance-form', ['palette' => self::PALETTE])
            ->layout('layouts.admin', ['title' => 'Aparência']);
    }
}
