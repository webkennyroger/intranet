{{--
    Link "Pular para o conteúdo": primeiro item na ordem de Tab das páginas do
    site e do admin, invisível até receber o foco do teclado. Leva a quem usa
    só o teclado (ou leitor de tela) direto ao <main id="conteudo"> sem
    precisar passar por todo o cabeçalho e menu lateral a cada página.
--}}
<a
    href="#conteudo"
    class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-100 focus:rounded-lg focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:shadow-lg"
    style="background-color: var(--bg-surface); color: var(--text-primary); border: 1px solid var(--border-color);"
>
    Pular para o conteúdo
</a>
