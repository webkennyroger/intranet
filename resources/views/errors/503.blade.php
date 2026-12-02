{{-- Erro 503: intranet em manutenção ou indisponível (em pt-BR). --}}
@extends('errors.base')

@section('code', '503')
@section('title', 'Serviço indisponível')
@section('message', 'A intranet está em manutenção. Tente novamente em alguns minutos.')

@section('action')
    <x-ui.button :href="url('/')">Tentar novamente</x-ui.button>
@endsection
