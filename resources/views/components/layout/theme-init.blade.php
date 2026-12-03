{{--
    Aplica o tema salvo (claro/escuro) na tag <html> ANTES da primeira pintura,
    para o modo escuro não "piscar" em branco enquanto a página carrega. Usa a
    mesma chave "theme" do botão de modo escuro (ui/theme-toggle), ou o tema do
    sistema na primeira visita. Deve ficar no <head>, antes do CSS, nos quatro
    layouts (site, admin, login e páginas de erro) — por isso vive aqui, uma
    vez só, em vez de copiado em cada um.
--}}
<script>
    (function () {
        try {
            var stored = localStorage.getItem('theme');
            if (stored === 'dark' || (!stored && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
                document.documentElement.classList.add('dark');
            }
        } catch (e) {}
    })();
</script>
