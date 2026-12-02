{{--
    Formulário de link de serviço (admin), aberto em modal.
    Cadastra/edita título, ícone (Font Awesome), URL de destino (só http ou
    https) e se o serviço está ativo (visível no site). O autocomplete de
    ícone não mostra o erro sozinho como x-ui.input, por isso recebe :error.
--}}
<form wire:submit="save" class="space-y-4">
    <x-ui.input wire:model="title" label="Título" />
    <x-ui.autocomplete wire:model="icon" :options="\App\Services\IconCatalog::suggestions()" label="Ícone (Font Awesome)" hint="Nome do ícone sem o prefixo, ex: book-open" :error="$errors->first('icon')" />
    <x-ui.input wire:model="url" type="url" label="URL" hint="Endereço completo, começando com http:// ou https://." />
    <x-ui.switch wire:model="isActive" label="Ativo" description="Exibe este serviço no site." />

    <x-ui.button type="submit" class="w-full justify-center">
        <i class="fa-solid fa-floppy-disk mr-1.5"></i> Salvar
    </x-ui.button>
</form>
