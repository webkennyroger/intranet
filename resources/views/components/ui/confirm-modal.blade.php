{{--
    Modal de confirmação genérico, incluído uma única vez nos layouts
    (admin e público). Substitui o confirm() nativo do navegador (que o
    Livewire usa por trás de "wire:confirm") em toda ação destrutiva —
    disparado via confirmAction('mensagem', () => $wire.algumMetodo()).
    "window.confirmAction" é definido no <script> deste próprio componente,
    e não em resources/js/app.js: só o layout do admin carrega o app.js,
    mas os dois layouts incluem este modal — os botões de excluir do fórum
    e do mural (site) dependem dele.
    Acessibilidade: a mensagem nomeia e descreve o diálogo
    (aria-labelledby/aria-describedby), o foco inicial vai para "Cancelar"
    (a opção segura numa ação destrutiva) e, ao fechar, volta para o
    elemento que abriu o modal. O x-trap prende o foco no painel e, como as
    armadilhas de foco do Alpine empilham, também funciona quando a
    confirmação abre por cima de outro modal (ex.: remover foto dentro do
    modal de álbum): o foco não volta ao modal de baixo enquanto ela está aberta.
    O Esc é tratado na fase de captura da window e interrompe a propagação: sem
    isso o mesmo Esc também fechava o modal de baixo (que ouve a window), e o
    formulário atrás perdia o que o usuário tinha digitado.
--}}
<div
    x-data="{
        open: false,
        message: '',
        callback: null,
        opener: null,
        show(detail) {
            if (! this.open) {
                this.opener = document.activeElement;
            }
            this.message = detail.message;
            this.callback = detail.callback;
            this.open = true;
            this.$nextTick(() => this.$refs.cancel.focus());
        },
        close() {
            this.open = false;
            this.callback = null;
            this.opener?.focus();
            this.opener = null;
        },
        accept() {
            const run = this.callback;
            this.close();
            run && run();
        },
    }"
    x-on:request-confirm.window="show($event.detail)"
    x-on:keydown.escape.window.capture="if (open) { $event.stopImmediatePropagation(); close(); }"
    x-show="open"
    x-cloak
    class="fixed inset-0 z-[70] overflow-y-auto"
    aria-modal="true"
    role="alertdialog"
    aria-labelledby="confirm-modal-message"
    aria-describedby="confirm-modal-message"
>
    <!-- Backdrop -->
    <div
        x-show="open"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0"
        style="background-color: rgba(0, 0, 0, 0.5);"
        @click="close()"
    ></div>

    <!-- Painel -->
    <div class="relative flex min-h-full items-center justify-center p-4">
        <div
            x-show="open"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 scale-95"
            x-transition:enter-end="opacity-100 scale-100"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100 scale-100"
            x-transition:leave-end="opacity-0 scale-95"
            x-trap="open"
            class="w-full max-w-sm rounded-2xl shadow-2xl p-6"
            style="background-color: var(--bg-surface); border: 1px solid var(--border-color);"
        >
            <div class="flex items-start gap-3">
                <span class="w-10 h-10 rounded-full flex items-center justify-center shrink-0" style="background-color: rgba(239, 68, 68, 0.1);">
                    <i class="fa-solid fa-triangle-exclamation" style="color: #ef4444;" aria-hidden="true"></i>
                </span>
                <p id="confirm-modal-message" class="text-sm pt-2" style="color: var(--text-primary);" x-text="message"></p>
            </div>

            <div class="flex items-center justify-end gap-3 mt-5">
                <x-ui.button type="button" variant="ghost" x-ref="cancel" @click="close()">Cancelar</x-ui.button>
                <x-ui.button type="button" variant="danger" @click="accept()">Confirmar</x-ui.button>
            </div>
        </div>
    </div>
</div>

<script>
    window.confirmAction = (message, callback) => {
        window.dispatchEvent(new CustomEvent('request-confirm', { detail: { message, callback } }));
    };
</script>
