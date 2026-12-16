{{-- Reply box of the admin ticket page: on top when the newest message is shown first, below the thread otherwise. --}}
        <x-ui.card as="section" :class="$class" aria-labelledby="h-reply" :padding="false">
            <x-ui.card.header border><x-ui.card.title id="h-reply">Reply to {{ $ticket->requesterName() }}</x-ui.card.title></x-ui.card.header>
            <form method="POST" action="{{ route('admin.tickets.reply', $ticket) }}" enctype="multipart/form-data" class="grid gap-4 p-6" novalidate>
                @csrf
                <x-ui.field name="body" id="f-reply" label="Message" type="textarea" rows="6" required />
                <x-ticket.attachments-input />
                <div class="flex flex-wrap items-end gap-3 border-t border-line-sky pt-4">
                    <x-ui.field name="status" id="f-after" label="Then set status" type="select" :options="['answered' => 'Answered', 'open' => 'Open', 'closed' => 'Closed']" />
                    <x-ui.button variant="primary" icon="send">Send reply</x-ui.button>
                </div>
            </form>
        </x-ui.card>
