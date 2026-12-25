@extends('errors.layout')

@section('code', '429')
@section('icon', 'timer-reset')
@section('title', 'Too many tries.')
@section('message', 'You did this several times in a short while, so we paused it for your security. Wait a few minutes, then go back and try again.')
@section('actions')
    <x-ui.button :href="url()->previous()" variant="primary" size="lg" icon="rotate-ccw">Go back</x-ui.button>
    <x-ui.button :href="url('/')" variant="outline" size="lg" icon="house">Homepage</x-ui.button>
@endsection
