{{-- Pagination for admin lists: $items->links('admin.partials.pager'). Same as the app default (vendor/pagination/ui). --}}
@include('pagination::ui', ['paginator' => $paginator, 'elements' => $elements ?? []])
