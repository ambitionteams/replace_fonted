{{-- Session messages after a form post, inline (auth pages, standalone screens): success and error as x-ui.alert.
     The admin and client shells use x-ui.toaster instead; do not print both on one page. --}}
@if (session('status') && is_string(session('status')))
    <x-ui.alert variant="success" {{ $attributes }}>{{ session('status') }}</x-ui.alert>
@endif
@if (session('error'))
    <x-ui.alert variant="destructive" {{ $attributes }}>{{ session('error') }}</x-ui.alert>
@endif
