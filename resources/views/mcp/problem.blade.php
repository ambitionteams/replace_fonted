@extends('layouts.app', ['title' => 'Connect an AI app', 'noindex' => true])

@section('content')
<x-auth-shell title="We could not connect the app" icon="unplug" :aside="false">
    <p class="mt-2 text-pretty">{{ $message }}</p>
    <x-slot:footer><a href="{{ route('dashboard') }}" class="font-medium text-cobalt hover:underline">Back to your client area</a></x-slot:footer>
</x-auth-shell>
@endsection
