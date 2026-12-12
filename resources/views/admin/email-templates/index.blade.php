@extends('layouts.admin', ['title' => 'Email templates'])

@section('admin')
<x-ui.page-header icon="mail" tone="violet" title="Email templates" description="Customize subjects and message copy for billing, order, ticket, and provisioning emails. Variables use safe &#123;&#123;token&#125;&#125; placeholders.">
    <x-slot:actions>
        <x-ui.button variant="outline" icon="send" :href="route('admin.mass-mail')">Mass mail</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

<x-ui.table label="Email templates" :empty="$templates->isEmpty()" empty-title="No templates found" empty-icon="mail">
    <x-slot:head><th scope="col">Template</th><th scope="col">Category</th><th scope="col">Subject</th><th scope="col">Source</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Edit</span></th></x-slot:head>
    @foreach ($templates as $tpl)
        <tr>
            <td class="min-w-48 font-semibold text-ink">
                <a href="{{ route('admin.email-templates.edit', $tpl['slug']) }}" class="text-cobalt hover:underline">{{ $tpl['name'] }}</a>
                <span class="block font-mono text-xs text-ink-soft">{{ $tpl['slug'] }}</span>
            </td>
            <td class="whitespace-nowrap capitalize">{{ $tpl['category'] }}</td>
            <td class="max-w-[22rem]"><span class="block truncate text-sm" title="{{ $tpl['subject'] }}">{{ $tpl['subject'] }}</span></td>
            <td class="whitespace-nowrap">
                @if ($tpl['customized'])
                    <x-ui.badge variant="info" dot>Customized</x-ui.badge>
                @else
                    <x-ui.badge variant="muted">Default</x-ui.badge>
                @endif
            </td>
            <td class="whitespace-nowrap"><x-status :status="$tpl['is_active'] ? 'active' : 'inactive'" /></td>
            <td class="text-right whitespace-nowrap">
                <x-ui.button variant="outline" size="sm" icon="pencil" :href="route('admin.email-templates.edit', $tpl['slug'])">Edit<span class="sr-only"> {{ $tpl['name'] }}</span></x-ui.button>
            </td>
        </tr>
    @endforeach
</x-ui.table>
@endsection
