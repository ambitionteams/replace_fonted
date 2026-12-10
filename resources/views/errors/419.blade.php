@extends('errors.layout')

@section('code', '419')
@section('icon', 'timer-reset')
@section('title', 'Your session expired.')
@section('message', 'For your security, forms time out after a while. Go back, refresh the page and try again. Nothing was charged.')
@section('actions')
    <x-ui.button :href="url()->previous()" variant="primary" size="lg" icon="rotate-ccw">Go back and try again</x-ui.button>
    <x-ui.button :href="url('/')" variant="outline" size="lg" icon="house">Homepage</x-ui.button>
@endsection
