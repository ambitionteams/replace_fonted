@extends('layouts.admin', ['title' => $template['name']])

@section('admin')
<x-ui.page-header icon="mail" tone="violet" :title="$template['name']" :breadcrumb="[['Email templates', route('admin.email-templates')], [$template['name']]]"
    :description="'Customize the subject and text. Placeholders like '.str_repeat('{', 2).'client_name'.str_repeat('}', 2).' are filled in when the email is sent. Emails go out in the branded layout (codes in a box, Label: value lines as a table) and never contain links.'">
    <x-slot:actions>
        <form method="POST" action="{{ route('admin.email-templates.test', $template['slug']) }}" class="inline-flex">
            @csrf
            <x-ui.button type="submit" variant="outline" icon="send">Send test to me</x-ui.button>
        </form>
        @if ($template['customized'])
            <form method="POST" action="{{ route('admin.email-templates.reset', $template['slug']) }}" class="inline-flex">
                @csrf
                <x-ui.button type="submit" variant="outline" icon="rotate-ccw">Reset to default</x-ui.button>
            </form>
        @endif
    </x-slot:actions>
</x-ui.page-header>

<div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
    <x-ui.card as="section" class="min-w-0" :padding="false" aria-labelledby="h-tpl-edit">
        <x-ui.card.header border>
            <x-ui.card.title id="h-tpl-edit">Edit template</x-ui.card.title>
            <x-ui.card.description>Slug: <code class="font-mono">{{ $template['slug'] }}</code></x-ui.card.description>
            <x-ui.card.action>
                <x-ui.badge :variant="$template['customized'] ? 'info' : 'muted'" dot>{{ $template['customized'] ? 'Customized' : 'Built-in default' }}</x-ui.badge>
            </x-ui.card.action>
        </x-ui.card.header>

        <form method="POST" action="{{ route('admin.email-templates.update', $template['slug']) }}" class="grid gap-4 p-6" novalidate>
            @csrf
            @method('PUT')

            <input type="hidden" name="is_active" value="0">
            <x-ui.switch id="tpl-active" name="is_active" value="1" :checked="$template['is_active']"
                label="Template enabled" description="Disable only if you want to suppress this automated notice." />

            <x-ui.field name="subject" id="tpl-subject" label="Subject" :value="$template['subject']" required />

            <x-ui.field name="body" id="tpl-body" type="textarea" rows="10" label="Message body" :value="$template['body']"
                input-class="font-mono text-sm" required />

            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-line-sky pt-4">
                <x-ui.button type="submit" variant="primary" icon="check">Save template</x-ui.button>
                <x-ui.button variant="ghost" :href="route('admin.email-templates')">Back to list</x-ui.button>
            </div>
        </form>
    </x-ui.card>

    <aside class="grid min-w-0 gap-6">
        <x-ui.card as="section" title="Available placeholders" description="Use these tokens in the subject or body.">
            <ul class="grid gap-1.5 text-xs">
                @foreach ($template['variables'] as $var)
                    <li><code class="rounded bg-ice px-2 py-1 font-mono text-ink">&#123;&#123;{{ $var }}&#125;&#125;</code></li>
                @endforeach
            </ul>
        </x-ui.card>

        <x-ui.card as="section" title="Rendered sample" description="Preview with sample client data.">
            <p class="text-xs font-semibold text-ink">{{ $samplePreview['subject'] }}</p>
            <pre class="mt-2 max-h-72 overflow-auto whitespace-pre-wrap rounded-lg border border-line-sky bg-ice/60 p-3 font-sans text-xs text-ink-strong">{{ $samplePreview['body'] }}</pre>
        </x-ui.card>
    </aside>
</div>
@endsection
