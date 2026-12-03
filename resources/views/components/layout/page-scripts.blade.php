{{--
    Comportamentos globais das requisições do Livewire, para todos os layouts
    que carregam o Livewire (site, admin e login). Fica num <script> inline em
    vez do resources/js/app.js porque só o layout do admin carrega o app.js.
    Deve ser incluído ANTES de @livewireScripts, para o ouvinte de
    "livewire:init" já existir quando o Livewire iniciar.

    1) Sessão expirada (HTTP 419): em vez do confirm() nativo em inglês do
       Livewire ("This page has expired..."), avisa em português (toast, quando
       o layout tem o <x-ui.toast>) e recarrega a página, que redireciona para
       o login.
    2) Indicador de carregamento: enquanto houver uma requisição do Livewire
       em andamento há mais de ~300 ms, a <html> ganha o atributo
       "data-livewire-loading", e o app.css desenha uma barra fina no topo da
       tela. Cobre toda ação lenta sem precisar de wire:loading em cada tela.
--}}
<script>
    document.addEventListener('livewire:init', function () {
        var pending = 0;
        var timer = null;
        var expired = false;
        var root = document.documentElement;

        function started() {
            pending++;
            if (timer === null) {
                timer = setTimeout(function () {
                    root.setAttribute('data-livewire-loading', '');
                }, 300);
            }
        }

        function finished() {
            pending = Math.max(0, pending - 1);
            if (pending === 0) {
                clearTimeout(timer);
                timer = null;
                root.removeAttribute('data-livewire-loading');
            }
        }

        Livewire.interceptRequest(function (ctx) {
            var sent = false;
            var end = function () {
                if (sent) {
                    sent = false;
                    finished();
                }
            };

            ctx.onSend(function () {
                sent = true;
                started();
            });
            ctx.onFinish(end);
            ctx.onCancel(end);

            ctx.onError(function (error) {
                if (error.response.status !== 419) {
                    return;
                }

                error.preventDefault();

                if (expired) {
                    return;
                }
                expired = true;

                window.dispatchEvent(new CustomEvent('toast', {
                    detail: {
                        title: 'Sessão expirada',
                        message: 'Sua sessão expirou. A página será recarregada para você entrar novamente.',
                        variant: 'warning',
                        duration: 0,
                    },
                }));

                setTimeout(function () {
                    window.location.reload();
                }, 2500);
            });
        });
    });
</script>
