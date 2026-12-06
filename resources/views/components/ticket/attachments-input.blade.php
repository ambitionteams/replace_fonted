{{-- File picker for ticket attachments (validated by TicketService::attachmentRules()). --}}
@php $error = $errors->first('attachments') ?: collect($errors->get('attachments.*'))->flatten()->first(); @endphp
<div {{ $attributes->class('min-w-0') }}>
    <label for="f-attachments" class="field-label">Attachments <span class="font-normal text-ink-soft">(optional)</span></label>
    <input id="f-attachments" name="attachments[]" type="file" multiple
           accept="{{ collect(config('billing.attachments.mimes'))->map(fn ($m) => '.'.$m)->implode(',') }}"
           class="field file:mr-3 file:rounded-md file:border-0 file:bg-cobalt-tint file:px-3 file:py-1.5 file:font-semibold file:text-cobalt"
           @if ($error) aria-invalid="true" aria-describedby="f-attachments-error" @else aria-describedby="f-attachments-hint" @endif>
    @if ($error)
        <p id="f-attachments-error" class="field-error">{{ $error }}</p>
    @else
        <p id="f-attachments-hint" class="field-hint">Up to {{ config('billing.attachments.max_files') }} files, {{ intdiv(config('billing.attachments.max_kb'), 1024) }} MB each: screenshots, PDFs, logs or a zip.</p>
    @endif
</div>
