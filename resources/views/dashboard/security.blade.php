@extends('layouts.client', ['title' => 'Security'])

@section('client')
<x-ui.page-header title="Security" icon="shield-check" description="Protect your account with a second step at sign-in." />

@include('partials.security', ['routes' => 'dashboard.security'])
@endsection
