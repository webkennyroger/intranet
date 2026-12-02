{{-- Erro 419: sessão ou token de segurança expirado, na resposta que o Livewire e o JSON recebem (em pt-BR). --}}
@extends('errors.base')

@section('code', '419')
@section('title', 'Sessão expirada')
@section('message', 'Sua sessão expirou. Entre novamente para continuar.')

@section('action')
    <x-ui.button :href="route('login')">Entrar novamente</x-ui.button>
@endsection
