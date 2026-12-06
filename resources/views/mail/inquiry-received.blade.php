New enquiry #{{ $inquiry->id }} from the website

Department: {{ config('ambition.contact.departments')[$inquiry->department] ?? $inquiry->department }}
Name:       {{ $inquiry->name }}
Email:      {{ $inquiry->email }}
Phone:      {{ $inquiry->phone ?: '-' }}
Company:    {{ $inquiry->company ?: '-' }}
GSTIN:      {{ $inquiry->gstin ?: '-' }}
Subject:    {{ $inquiry->subject }}

{{ $inquiry->message }}

--
Sent {{ $inquiry->created_at->timezone('Asia/Kolkata')->format('j M Y, g:i a') }} IST from {{ $inquiry->ip }}
