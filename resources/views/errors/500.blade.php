{{-- Erro 500: falha inesperada no servidor (em pt-BR). --}}
@extends('errors.base')

@section('code', '500')
@section('title', 'Erro no servidor')
@section('message', 'Algo deu errado do nosso lado. Tente novamente em instantes; se o problema continuar, avise o suporte de TI.')

@section('action')
    <x-ui.button :href="url('/')">Voltar ao início</x-ui.button>
@endsection
