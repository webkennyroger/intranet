{{-- Erro 403: usuário logado sem permissão para a página (em pt-BR). --}}
@extends('errors.base')

@section('code', '403')
@section('title', 'Acesso negado')
@section('message', 'Você não tem permissão para acessar esta página. Se acredita que isso é um engano, procure o administrador do sistema.')

@section('action')
    <x-ui.button :href="url('/')">Voltar ao início</x-ui.button>
@endsection
