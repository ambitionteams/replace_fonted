{{-- Settings > Outgoing email (SMTP). Every email (password reset, codes, invoices, tickets, alerts) is sent from this account. The password is write-only. --}}
@php
    $sm = $smtp;
    $v = fn (string $key) => old($key, $sm['values'][$key] ?? '');
@endphp
<section id="smtp" class="scroll-mt-24" aria-labelledby="h-smtp">
    <x-ui.card :padding="false">
        <x-ui.card.header border>
            <x-ui.card.title id="h-smtp" class="flex flex-wrap items-center gap-2">Outgoing email (SMTP)
                @if ($sm['active'])<span class="pill-good"><span class="pill-dot"></span>On: {{ $sm['values']['smtp_host'] }}</span>@else<span class="pill-muted"><span class="pill-dot"></span>Off: using the server settings (.env, mailer "{{ $sm['mailer'] }}")</span>@endif
            </x-ui.card.title>
            <x-ui.card.description>Every email to clients and to your team goes out from this account: password reset, sign-up and login codes, transfer codes, invoices and receipts, ticket replies and order alerts. Use the SMTP details of a mailbox you own (cPanel > Email Accounts > Connect devices, Google Workspace, Titan, Zoho…). You can change it here any time; no .env edit is needed.</x-ui.card.description>
        </x-ui.card.header>

        @if ($errors->smtp->any())
            <div class="px-6 pt-6"><x-ui.alert variant="destructive" icon="circle-alert" title="Please check the outgoing email settings">{{ $errors->smtp->first() }}</x-ui.alert></div>
        @endif

        <form method="POST" action="{{ route('admin.settings.smtp') }}" novalidate>
            @csrf @method('PUT')
            <div class="grid gap-5 p-6 md:grid-cols-2">
                <div class="md:col-span-2">
                    <input type="hidden" name="smtp_enabled" value="0">
                    <x-ui.switch name="smtp_enabled" value="1" id="smtp-enabled" :checked="old('smtp_enabled', $sm['values']['smtp_enabled']) === '1'" label="Send all email through this SMTP account" description="Off: the server settings in .env are used." />
                </div>
                <x-form.field name="smtp_host" id="smtp-host" bag="smtp" label="SMTP server" :value="$v('smtp_host')" placeholder="mail.yourdomain.com" spellcheck="false" autocomplete="off"
                              hint="cPanel mailbox: mail.yourdomain.com. Gmail / Workspace: smtp.gmail.com. Titan: smtp.titan.email." />
                <div class="grid grid-cols-2 gap-4">
                    <x-form.field name="smtp_port" id="smtp-port" bag="smtp" type="number" min="1" max="65535" label="Port" :value="$v('smtp_port')" placeholder="587" />
                    <x-ui.field name="smtp_encryption" id="smtp-enc" bag="smtp" type="select" label="Encryption" :options="\App\Services\Mail\MailSettings::ENCRYPTIONS" :value="$v('smtp_encryption') ?: 'tls'" />
                </div>
                <x-form.field name="smtp_username" id="smtp-user" bag="smtp" label="Username" :value="$v('smtp_username')" placeholder="noreply@yourdomain.com" spellcheck="false" autocomplete="off"
                              hint="Usually the full email address." />
                <div class="grid gap-3">
                    <x-form.field name="smtp_password" id="smtp-pass" type="password" bag="smtp" label="Password" autocomplete="new-password" spellcheck="false"
                                  :placeholder="$sm['password_saved'] ? 'Saved. Leave blank to keep it' : 'Mailbox password or app password'"
                                  :hint="$sm['password_saved'] ? 'A password is saved (encrypted). Type a new one only to replace it.' : 'Gmail / Workspace need an app password (Google account > Security > App passwords).'" />
                    @if ($sm['password_saved'])
                        <x-ui.checkbox name="smtp_clear_password" value="1" id="smtp-clear" label="Remove the saved password" />
                    @endif
                </div>
                <x-form.field name="smtp_from_address" id="smtp-from" bag="smtp" type="email" label="Send from (email address)" :value="$v('smtp_from_address')" placeholder="noreply@yourdomain.com"
                              hint="Use the same mailbox as the username, or one the server lets it send as, so mail is not marked as spam." />
                <x-form.field name="smtp_from_name" id="smtp-from-name" bag="smtp" label="Sender name (optional)" :value="$v('smtp_from_name')" :placeholder="config('ambition.brand')"
                              hint="Blank: your brand name." />
            </div>
            <x-ui.card.footer><x-ui.button variant="primary" icon="check">Save outgoing email</x-ui.button></x-ui.card.footer>
        </form>

        <form method="POST" action="{{ route('admin.settings.smtp.test') }}" class="flex flex-wrap items-end gap-3 border-t border-line-sky p-6" novalidate>
            @csrf
            <x-form.field class="min-w-64 flex-1" name="test_to" id="smtp-test-to" bag="smtp" type="email" label="Send a test email to" :value="old('test_to', auth()->user()->email)" />
            <x-ui.button variant="outline" icon="send">Send test email</x-ui.button>
        </form>
    </x-ui.card>
</section>
