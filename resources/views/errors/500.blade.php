@extends('errors.layout')

@section('code', '500')
@section('icon', 'server-crash')
@section('title', 'Something went wrong on our side.')
@section('message', 'Our team has been alerted. Please try again in a minute. If you were paying, check your invoice before you pay again.')
@section('actions')
    <x-ui.button :href="url()->current()" variant="primary" size="lg" icon="rotate-cw">Try again</x-ui.button>
    <x-ui.button :href="url('/')" variant="outline" size="lg" icon="house">Homepage</x-ui.button>
@endsection
