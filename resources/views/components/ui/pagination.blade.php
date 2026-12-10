{{--
    Pagination for a Laravel paginator (renders the shared view vendor/pagination/ui, also the app default for ->links()).
    <x-ui.pagination :paginator="$invoices" />
--}}
@props(['paginator'])
<div {{ $attributes }}>{{ $paginator->links('pagination::ui') }}</div>
