Ticket #{{ $ticket->number }}: {{ $event }}

Department: {{ $ticket->departmentName() }}
Priority:   {{ \App\Services\Support\TicketService::PRIORITIES[$ticket->priority] ?? $ticket->priority }}
Client:     {{ $ticket->user->name }} <{{ $ticket->user->email }}>
Service:    {{ $ticket->service?->name() ?? '-' }}
Subject:    {{ $ticket->subject }}

{{ $ticket->messages->last()?->body }}
