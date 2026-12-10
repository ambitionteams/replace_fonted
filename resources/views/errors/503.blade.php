@extends('errors.layout')

@section('code', '503')
@section('icon', 'wrench')
@section('title', 'We are doing some quick maintenance.')
@section('message', 'The site will be back shortly. Your websites, email and servers keep running while we work.')
@section('actions')
    <x-ui.button :href="url()->current()" variant="primary" size="lg" icon="rotate-cw">Try again</x-ui.button>
@endsection
