{{--
    Layout minimalista usado pela tela de login (e outras telas sem
    autenticação): sem header, sidebar ou menu, só o essencial pra
    renderizar o conteúdo (slot). O posicionamento (ex.: centralizar o
    formulário) fica por conta da própria tela.
    Aplica o tema salvo (claro/escuro) antes da primeira pintura — a mesma
    chave "theme" do botão de modo escuro, ou o tema do sistema na primeira
    visita — e define as cores de marca (a cor de destaque escolhida em
    Aparência) e do modo escuro, as mesmas dos layouts do site e do admin.
--}}
@php
    $brand = \App\Models\SiteSetting::current();
    $darkSurface = \App\Models\SiteSetting::darkBgFor($brand->primary_color);
    $darkBody = \App\Models\SiteSetting::darkBodyBgFor($brand->primary_color);
    $darkElevated = \App\Models\SiteSetting::darkElevatedBgFor($brand->primary_color);
    $darkHover = \App\Models\SiteSetting::darkHoverBgFor($brand->primary_color);
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Login' }} — Intranet DPEMT</title>
    <script>
        (function () {
            var stored = localStorage.getItem('theme');
            if (stored === 'dark' || (!stored && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
                document.documentElement.classList.add('dark');
            }
        })();
    </script>
    <style>
        :root {
            --brand-primary: {{ $brand->primary_color }};
            --brand-primary-dark: {{ $brand->primaryHoverColor() }};
            --brand-primary-light: {{ $brand->primaryLightColor() }};
            --focus-ring: var(--brand-primary);
        }
        /* "html.dark" (não só ".dark") de propósito: estas variáveis também têm valor
           padrão no ":root" do app.css, que carrega depois e, com a mesma especificidade,
           venceria. */
        html.dark {
            --brand-primary-dark: {{ $brand->darkActiveTextColor() }};
            --brand-primary-light: {{ $brand->darkActiveBgColor() }};
            --bg-base: {{ $darkBody }};
            --bg-surface: {{ $darkSurface }};
            --bg-elevated: {{ $darkElevated }};
            --bg-hover: {{ $darkHover }};
            --bg-input: {{ $darkHover }}80;
            --bg-card: {{ $darkSurface }};
            --border-color: {{ $darkElevated }};
            --border-subtle: {{ $darkElevated }}80;
        }
    </style>
    @vite(['resources/css/app.css'])
    @livewireStyles
</head>
<body class="antialiased" style="color: var(--text-primary);">
    {{ $slot }}
    @livewireScripts
</body>
</html>
