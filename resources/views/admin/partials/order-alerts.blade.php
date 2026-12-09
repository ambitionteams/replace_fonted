{{-- Order alerts: Telegram + team emails for new orders, reminders for paid orders not active yet. The bot token is write-only. --}}
@php($fx = $alerts['effective'])
<section id="order-alerts" class="card mt-8 scroll-mt-24 p-6 sm:p-8" aria-labelledby="h-order-alerts">
    <div class="flex items-start gap-3">
        <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide name="bell" class="size-5" /></span>
        <div>
            <h2 id="h-order-alerts" class="text-xl font-bold">Order alerts</h2>
            <p class="mt-1 max-w-3xl text-sm">Every new order and every payment goes to the team on Telegram and by email to sales; orders with a domain also go to the domain team. While a paid order still has a service or domain that is not active, Telegram gets a reminder at the interval below. Unpaid orders get the first alert only.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.settings.alerts') }}" class="mt-6" novalidate>
        @csrf @method('PUT')
        <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
            <div class="md:col-span-2">
                <x-form.field name="telegram_bot_token" id="a-token" type="password" bag="alerts" label="Telegram bot token"
                              autocomplete="new-password" spellcheck="false"
                              :placeholder="$alerts['token_set'] ? 'Saved. Leave blank to keep it' : '123456789:AA...'"
                              :hint="$alerts['token_set'] ? ($alerts['token_saved'] ? 'A token is saved (encrypted). Type a new one only to replace it.' : 'Using TELEGRAM_BOT_TOKEN from the server environment.') : 'Create a bot with @BotFather in Telegram and paste the token it gives you.'" />
                @if ($alerts['token_saved'])
                    <label class="mt-2 inline-flex items-center gap-2 text-sm text-ink-strong">
                        <input type="checkbox" name="telegram_clear_token" value="1" class="size-4 rounded border-line-strong text-cobalt"> Remove the saved token
                    </label>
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
        <div class="mt-8 flex flex-wrap items-center gap-3">
            <button class="btn-primary">Save order alerts</button>
        </div>
    </form>

    <form method="POST" action="{{ route('admin.settings.alerts.test') }}" class="mt-4 flex flex-wrap items-center gap-3 border-t border-line-sky pt-4">
        @csrf
        <button class="btn-outline" @disabled(! $alerts['token_set'] || ! $fx['telegram_chat_ids'])><x-lucide name="send" class="size-4" /> Send test message</button>
        <span class="text-sm">Add the bot to the group first, then save and send a test.</span>
    </form>
</section>
