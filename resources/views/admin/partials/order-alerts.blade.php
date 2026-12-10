{{-- Order alerts: Telegram + team emails for new orders, reminders for paid orders not active yet. The bot token is write-only. --}}
@php($fx = $alerts['effective'])
<x-ui.card as="section" id="order-alerts" class="scroll-mt-24" aria-labelledby="h-order-alerts" :padding="false">
    <x-ui.card.header border>
        <x-ui.card.title id="h-order-alerts">Order alerts</x-ui.card.title>
        <x-ui.card.description>Every new order and every payment goes to the team on Telegram and by email to sales; orders with a domain also go to the domain team. While a paid order still has a service or domain that is not active, Telegram gets a reminder at the interval below. Unpaid orders get the first alert only.</x-ui.card.description>
        <x-ui.card.action><x-ui.badge :variant="$alerts['token_set'] && $fx['telegram_chat_ids'] ? 'success' : 'muted'" dot>{{ $alerts['token_set'] && $fx['telegram_chat_ids'] ? 'Telegram on' : 'Telegram off' }}</x-ui.badge></x-ui.card.action>
    </x-ui.card.header>

    <form method="POST" action="{{ route('admin.settings.alerts') }}" novalidate>
        @csrf @method('PUT')
        <div class="grid grid-cols-1 gap-5 p-6 md:grid-cols-2">
            <div class="grid gap-3 md:col-span-2">
                <x-form.field name="telegram_bot_token" id="a-token" type="password" bag="alerts" label="Telegram bot token"
                              autocomplete="new-password" spellcheck="false"
                              :placeholder="$alerts['token_set'] ? 'Saved. Leave blank to keep it' : '123456789:AA...'"
                              :hint="$alerts['token_set'] ? ($alerts['token_saved'] ? 'A token is saved (encrypted). Type a new one only to replace it.' : 'Using TELEGRAM_BOT_TOKEN from the server environment.') : 'Create a bot with @BotFather in Telegram and paste the token it gives you.'" />
                @if ($alerts['token_saved'])
                    <x-ui.checkbox name="telegram_clear_token" value="1" id="a-clear" label="Remove the saved token" />
                @endif
            </div>
            <x-form.field name="telegram_chat_ids" id="a-chats" bag="alerts" label="Team chat IDs" :value="$alerts['values']['telegram_chat_ids']"
                          placeholder="-1001234567890" :hint="'Comma separated. Groups start with -100. '.($fx['telegram_chat_ids'] ? 'In use: '.$fx['telegram_chat_ids'] : 'None set: no Telegram alerts.')" />
            <x-form.field name="telegram_domain_chat_ids" id="a-domain-chats" bag="alerts" label="Domain team chat IDs (optional)" :value="$alerts['values']['telegram_domain_chat_ids']"
                          :hint="'Domain orders and reminders also go here. '.($fx['telegram_domain_chat_ids'] ? 'In use: '.$fx['telegram_domain_chat_ids'] : 'Empty: the team chat only.')" />
            <x-form.field name="notify_sales_emails" id="a-sales" bag="alerts" label="Sales team emails" :value="$alerts['values']['notify_sales_emails']"
                          :hint="'Comma separated. In use: '.($fx['notify_sales_emails'] ?: 'none')" />
            <x-form.field name="notify_domain_emails" id="a-domains" bag="alerts" label="Domain team emails" :value="$alerts['values']['notify_domain_emails']"
                          :hint="'Comma separated. In use: '.($fx['notify_domain_emails'] ?: 'none')" />
            <x-form.field name="order_reminder_minutes" id="a-minutes" type="number" bag="alerts" label="Reminder interval (minutes)" min="5" max="1440" required
                          :value="$alerts['values']['order_reminder_minutes'] ?: $fx['order_reminder_minutes']"
                          hint="How often a paid order that is not active yet is reminded about on Telegram. 5 to 1440." />
        </div>
        <x-ui.card.footer>
            <x-ui.button variant="primary" icon="check">Save order alerts</x-ui.button>
            <x-ui.button variant="outline" icon="send" form="alerts-test" :disabled="! $alerts['token_set'] || ! $fx['telegram_chat_ids']">Send test message</x-ui.button>
            <x-ui.button variant="outline" icon="mail-check" form="alerts-test-mail">Send test email (SMTP)</x-ui.button>
            <span class="text-sm">Add the bot to the group first, then save and send a test.</span>
        </x-ui.card.footer>
    </form>
    <form id="alerts-test" method="POST" action="{{ route('admin.settings.alerts.test') }}" class="hidden">@csrf</form>
    <form id="alerts-test-mail" method="POST" action="{{ route('admin.settings.alerts.test-mail') }}" class="hidden">@csrf</form>
</x-ui.card>
