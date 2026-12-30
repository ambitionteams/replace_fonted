{{-- Edit an invoice (owner 2026-12-30): descriptions and the note always; amounts and due date only while it is unpaid. --}}
@php $open = $invoice->status === 'unpaid'; $bag = $errors->getBag('edit'); @endphp
<x-ui.dialog id="inv-edit" size="lg" :title="'Edit '.$invoice->displayNumber()" :open="$bag->any()"
    :description="$open ? 'Amounts are before tax; GST and the total are worked out again when you save.' : 'This invoice is paid: descriptions and the note can change, the amounts stay.'">
    <form method="POST" action="{{ route('admin.invoices.update', $invoice) }}" class="grid gap-4" novalidate>
        @csrf @method('PUT')
        @if ($bag->any())<x-ui.alert variant="destructive" title="Not saved">{{ $bag->first() }}</x-ui.alert>@endif
        @foreach ($invoice->billedItems() as $item)
            @php $priced = \App\Services\Billing\InvoiceEditor::canPrice($invoice, $item); @endphp
            <div @class(['grid grid-cols-1 gap-3', 'sm:grid-cols-[minmax(0,1fr)_9rem]' => $priced])>
                <x-ui.field :name="'lines['.$item->id.'][description]'" :id="'e-d-'.$item->id" bag="edit" :label="'Description '.$loop->iteration" :value="$item->publicDescription()" maxlength="255" required />
                @if ($priced)<x-ui.field :name="'lines['.$item->id.'][amount]'" :id="'e-a-'.$item->id" bag="edit" :label="'Amount ('.$invoice->currency.')'" type="number" step="0.01" min="0" input-class="price" :value="$item->amount" />@endif
            </div>
        @endforeach
        @if ($open)<x-ui.field name="due_at" id="e-due" bag="edit" label="Due date" type="date" class="sm:max-w-56" :value="$invoice->due_at?->toDateString()" />@endif
        <x-ui.field name="notes" id="e-notes" bag="edit" label="Notes (optional)" type="textarea" rows="3" maxlength="1000" :value="$invoice->notes"
            :hint="$invoice->isGst() ? 'This is a GST invoice: the note is kept here but not printed on it.' : 'Printed at the bottom of the invoice and its PDF.'" />
        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <x-ui.button type="button" variant="outline" data-dialog-close>Cancel</x-ui.button>
            <x-ui.button type="submit" variant="primary" icon="save">Save invoice</x-ui.button>
        </div>
    </form>
</x-ui.dialog>
