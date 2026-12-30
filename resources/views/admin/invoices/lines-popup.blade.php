{{-- Opens by itself after a service got another domain or plan (InvoiceEditor::offer()): put the new name on its invoices too? --}}
@php
    $offered = (array) session('invoice_lines', []);
    $rows = $offered ? \App\Models\InvoiceItem::with('invoice')->whereIn('id', array_keys($offered))->latest('id')->get() : collect();
@endphp
@if ($rows->isNotEmpty())
    <x-ui.dialog id="inv-lines" size="lg" :open="true" title="Change it on the invoice too?" description="The service is saved. These invoice lines still have the old name. The amounts do not change.">
        <form method="POST" action="{{ route('admin.invoices.lines') }}" class="grid gap-5" novalidate>
            @csrf @method('PUT')
            @foreach ($rows as $item)
                <div class="grid gap-2">
                    <x-ui.checkbox name="pick[]" :value="$item->id" :id="'il-'.$item->id" :checked="true" :label="$item->invoice->displayNumber().' ('.\App\Support\Status::pill($item->invoice->status)[0].')'" :description="'Now: '.$item->publicDescription()" />
                    <x-ui.input :id="'it-'.$item->id" :name="'text['.$item->id.']'" :value="$offered[$item->id]" maxlength="255" :aria-label="'New description on '.$item->invoice->displayNumber()" />
                </div>
            @endforeach
            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <x-ui.button type="button" variant="outline" data-dialog-close>Keep the invoice as it is</x-ui.button>
                <x-ui.button type="submit" variant="primary" icon="check">Change the invoice</x-ui.button>
            </div>
        </form>
    </x-ui.dialog>
@endif
