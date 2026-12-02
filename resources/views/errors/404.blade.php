{{-- Erro 404: endereço ou registro inexistente (em pt-BR). --}}
@extends('errors.base')

@section('code', '404')
@section('title', 'Página não encontrada')
@section('message', 'O endereço que você tentou abrir não existe ou foi movido.')

@section('action')
    <x-ui.button :href="url('/')">Voltar ao início</x-ui.button>
@endsection
