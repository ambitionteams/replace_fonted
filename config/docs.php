<?php

/*
|--------------------------------------------------------------------------
| Client help docs (/docs), owner 2026-12-18
|--------------------------------------------------------------------------
| Page copy for the public help centre, written from what the client area really does. Each article is a list of
| blocks: ['p', text], ['h', heading], ['ul', [items]], ['steps', [items]], ['note', text], ['warn', text], ['code', command].
| ":brand" is replaced with the brand name. No phone numbers (owner rule); WhatsApp is linked by label in the view.
| Keep it true to the code: when a feature changes, change its article in the same commit.
*/

return [
    'categories' => [
        'start' => ['Getting started', 'rocket', 'var(--color-cobalt)'],
        'billing' => ['Billing and payments', 'receipt-indian-rupee', 'var(--color-indigo)'],
        'domains' => ['Domains', 'globe', 'var(--color-emerald-strong)'],
        'hosting' => ['Hosting and email', 'server', 'var(--color-violet)'],
        'vps' => ['VPS and servers', 'cloud', 'var(--color-cyan)'],
        'help' => ['Account and support', 'life-buoy', 'var(--color-rose)'],
    ],

    'articles' => [
        'create-account' => [
            'links' => [['Create an account', 'register'], ['Client login', 'login']],
            'category' => 'start',
            'title' => 'Create your account and sign in',
            'summary' => 'Sign up in a minute, confirm your email and find your way around the client area.',
            'body' => [
                ['p', 'Your :brand account holds everything you buy from us: hosting, domains, VPS, email, invoices and support tickets.'],
                ['h', 'Sign up'],
                ['steps', [
                    'Choose Personal or Business. A business account adds your company name and, if you have one, your tax registration number.',
                    'Enter your name, email, mobile number with country code and a password (at least 12 characters, with a letter, a number and a special character; each rule is ticked as you type).',
                    'We email you a 6-digit code. Enter it to confirm your email. The code works for 15 minutes; you can ask for a new one after a minute.',
                ]],
                ['note', 'Your billing address is asked only once, at your first checkout. It decides the tax on your invoices.'],
                ['h', 'Sign in'],
                ['p', 'Log in with your email and password. If you came from our old client area, your old password still works: we move it to the new system the first time you sign in.'],
                ['h', 'Forgot your password?'],
                ['p', 'On the login page choose Forgot password. We email you a 6-digit code (no link). Enter it and choose a new password.'],
                ['h', 'Your client area'],
                ['ul', [
                    'Dashboard: what is active, what renews soon and anything that needs you.',
                    'My services, My domains and My VPS: manage each product.',
                    'Billing: invoices, payments and invoice PDFs.',
                    'Quotes, Wallet, Transfers and Support tickets.',
                    'Security and Account profile: your login, two-step sign-in, address and support PIN.',
                ]],
            ],
        ],

        'ordering' => [
            'links' => [['Hosting plans', 'hosting.shared'], ['Domain search', 'domains.index']],
            'category' => 'start',
            'title' => 'Ordering and checkout',
            'summary' => 'How the cart, coupons, tax and payment work when you buy something.',
            'body' => [
                ['steps', [
                    'Pick a plan, or search for a domain, and add it to the cart.',
                    'In the cart choose the billing period (1, 3, 6 or 12 months).',
                    'Add a coupon code if you have one. The discount is applied before tax.',
                    'Check out: sign in or create an account, add your billing address once, then pay.',
                ]],
                ['h', 'Ways to pay'],
                ['ul', [
                    'UPI, RuPay and other cards, and net banking, through our payment gateway.',
                    'International cards for clients outside India.',
                    'Your :brand wallet balance, when it covers the full amount. If USDT is offered, it is under Add funds in your wallet.',
                    'Bank transfer: our sales team gives you the details on request.',
                ]],
                ['h', 'After you pay'],
                ['ul', [
                    'You get your invoice straight away, in Billing.',
                    'Hosting on an automatic plan is set up at once, with one-click login in the client area.',
                    'Domains, and servers built by hand, are set up by our team after payment. You see them as Pending until then.',
                ]],
                ['note', 'A VPS management plan (cPanel & WHM and our server team) is an add-on: it needs a VPS in the same order, or a VPS you already have with us.'],
            ],
        ],

        'invoices-renewals' => [
            'links' => [['Billing', 'dashboard.invoices']],
            'category' => 'billing',
            'title' => 'Invoices, renewals and due dates',
            'summary' => 'How to renew, when we remind you and how tax is worked out.',
            'body' => [
                ['h', 'Your invoices'],
                ['p', 'Open Billing to see every invoice. Each one can be paid online and downloaded as a PDF. An unpaid invoice is a proforma; it gets its invoice number when it is paid.'],
                ['h', 'Tax'],
                ['ul', [
                    'Tax follows your billing address and is shown at checkout before you pay.',
                    'Billing address in India: pay in INR, USD or EUR, as you choose at checkout. European Union: EUR, or USD if you prefer. Everywhere else: USD, or EUR if you prefer.',
                    'Add your tax registration number in Account profile so it is printed on your invoices. It must match your billing state.',
                ]],
                ['h', 'Renewals'],
                ['steps', [
                    'We email you before the expiry date. Domains: 15, 7 and 1 day before. Hosting, VPS, email and other services: 5 and 1 day before.',
                    'To renew, contact our support team or sales team, or open the domain or service and press Renew. The invoice is made when you press Renew.',
                    'Pay the invoice, then contact our support team. This is mandatory.',
                ]],
                ['p', 'We never raise a renewal invoice by ourselves and nothing renews silently. One day after the expiry date we email you again, and 5 days after it we warn you that an expired domain will be deleted soon.'],
                ['h', 'Pay several invoices at once'],
                ['p', 'On your dashboard, Pay all puts every unpaid invoice into one payment. Each original invoice is marked paid and keeps its own tax.'],
                ['h', 'Upgrades and downgrades'],
                ['p', 'Open a service and choose a bigger plan to upgrade now: you pay only the difference for the time left. A downgrade takes effect at the next renewal.'],
            ],
        ],

        'wallet' => [
            'links' => [['Wallet', 'dashboard.wallet']],
            'category' => 'billing',
            'title' => 'Wallet funds',
            'summary' => 'Keep a balance with us and pay invoices from it in one click.',
            'body' => [
                ['p', 'Your wallet is a prepaid balance in your account currency. You can pay checkout or any unpaid invoice with it when it covers the full amount.'],
                ['h', 'Add funds'],
                ['steps', [
                    'Open Wallet and choose the currency you pay in.',
                    'For INR, USD or EUR, message our sales team on WhatsApp. Pay by UPI, bank transfer or card and share the transaction ID.',
                    'If USDT is offered, choose TRC20 or BEP20, send the exact amount shown to the address on the page, and it is added by itself after a few minutes.',
                    'Every movement is listed with the balance after it.',
                ]],
                ['note', 'Wallet top-ups carry no tax, and nothing is added on top when you pay with the wallet: you pay the price shown, and that is the full amount on your invoice.'],
            ],
        ],

        'register-domain' => [
            'links' => [['Domain search', 'domains.index']],
            'category' => 'domains',
            'title' => 'Register a domain: what you get',
            'summary' => 'Search, buy and what comes with every domain registered with us.',
            'body' => [
                ['steps', [
                    'Search for the name on the Domains page. We check it live and suggest other extensions.',
                    'Add it to the cart, choose 1 to 10 years and check out.',
                    'Our domain team registers it after payment and the domain turns Active in My domains.',
                ]],
                ['h', 'Included with every domain'],
                ['ul', [
                    'Nameservers and DNS managed from your client area.',
                    'Free DNS hosting with a full zone editor (A, AAAA, CNAME, MX, TXT and more) while the domain uses our nameservers.',
                    'Registrar lock to stop unwanted transfers.',
                    'Renewal reminders before it expires.',
                ]],
                ['note', 'Many yearly hosting plans include a free .in or .com domain for the first year. The plan card says when it does. Add the name in the cart together with the yearly plan: the first year is free, further years and renewals cost the normal price. If you skip it, ask our sales team for it later.'],
            ],
        ],

        'manage-domain' => [
            'links' => [['My domains', 'dashboard.domains']],
            'category' => 'domains',
            'title' => 'Nameservers, DNS and renewing a domain',
            'summary' => 'Point your domain, edit DNS records and renew it.',
            'body' => [
                ['h', 'Nameservers'],
                ['p', 'Open the domain in My domains. Your domain uses our nameservers, so your website, email and DNS records work with no setup. To use others, press Change nameservers on the domain page and enter 2 to 4 of them. Some domains change at once; for others the page shows Pending until our team has applied it. A nameserver change can take up to 24 hours to work everywhere.'],
                ['h', 'DNS records'],
                ['p', 'The DNS zone editor opens once the live nameservers of your domain point to ours. Until then the page says "Please wait: we are confirming your DNS". After that you can add, edit, delete and export records. DNS changes reach every network within about 24 hours.'],
                ['h', 'Registrar lock'],
                ['p', 'The lock protects your domain against transfers you did not ask for. If you are moving the domain to another company, open a support ticket and our team unlocks it.'],
                ['h', 'Renew'],
                ['p', 'Open the domain and choose Renew to pay for 1 or more years ahead (up to 10 years in total). After expiry you can still renew during a grace period of 30 days; after that the domain may be lost or cost more to restore.'],
            ],
        ],

        'transfer-domain-in' => [
            'links' => [['Domain transfer page', 'domains.transfer']],
            'category' => 'domains',
            'title' => 'Transfer a domain to :brand',
            'summary' => 'Move a domain from another registrar with its EPP code.',
            'body' => [
                ['steps', [
                    'At your current registrar: unlock the domain, turn off privacy protection if it blocks transfers, and get the EPP / authorisation code.',
                    'On our Domain transfer page, enter the domain and the EPP code and add it to the cart.',
                    'Pay. The transfer price includes one more year of registration.',
                    'Our team starts the transfer. Approve the email your current registrar sends you, if any. A transfer usually completes in 5 to 7 days; the domain then turns Active in My domains.',
                ]],
                ['note', 'Your website and email keep working during the transfer as long as the nameservers stay the same.'],
                ['warn', 'A domain registered or transferred in the last 60 days usually cannot move again yet (a registry rule).'],
            ],
        ],

        'epp-code' => [
            'links' => [['My domains', 'dashboard.domains']],
            'category' => 'domains',
            'title' => 'Get your EPP code (transfer out)',
            'summary' => 'How to request the code to move a domain to another registrar.',
            'body' => [
                ['p', 'For your safety the EPP code is never shown directly. It is released by our team after a check.'],
                ['steps', [
                    'Open the domain in My domains and press Get EPP code (under Transfer out).',
                    'A support ticket opens for the request and our domain team is alerted.',
                    'We reply in the ticket with the code after checking the request comes from you.',
                ]],
                ['warn', 'The code can be requested only 60 days after the domain was registered or transferred to us.'],
            ],
        ],

        'cpanel-hosting' => [
            'links' => [['Hosting plans', 'hosting.shared'], ['My services', 'dashboard.services']],
            'category' => 'hosting',
            'title' => 'cPanel hosting: what you get and how to log in',
            'summary' => 'Your control panel, one-click login, password and what every hosting plan includes.',
            'body' => [
                ['h', 'Included'],
                ['ul', [
                    'cPanel control panel on LiteSpeed web servers with LSCache, on SSD storage (NVMe on Premium, WordPress and Cloud plans).',
                    'Free SSL certificates for your domains.',
                    'Email accounts on your domain (webmail and mail apps).',
                    'CloudLinux limits, so another site cannot slow yours down.',
                    'JetBackup self-service backups, and Imunify360 malware scanning on Premium, WordPress and Cloud plans.',
                    'Free migration of your existing site by our engineers.',
                ]],
                ['p', 'The exact limits (storage, websites, CPU, RAM, inodes) are on each plan card under See full server specs.'],
                ['h', 'Backups'],
                ['p', 'We take a backup every day and keep the latest 7 days. Backups older than 7 days are deleted automatically. Restore a file, a database or the whole account yourself with JetBackup in cPanel, or ask our team in a ticket.'],
                ['h', 'Log in to cPanel'],
                ['p', 'Open the service in My services and press Log in to control panel. You are signed in at once, with no password to type. Log in to Webmail opens your mailboxes the same way.'],
                ['h', 'Change the cPanel password'],
                ['p', 'On the same page choose Change password. The new password is set on the server straight away.'],
                ['h', 'Point your domain'],
                ['p', 'If your domain is with another company, set its nameservers to the ones shown on your service page.'],
            ],
        ],

        'business-email' => [
            'links' => [['Business email plans', 'email']],
            'category' => 'hosting',
            'title' => 'Business email (Titan and Google Workspace)',
            'summary' => 'What you get with a business email plan and where to find your login.',
            'body' => [
                ['p', 'Business email plans give you professional mailboxes on your own domain, like you@yourcompany.com, run by Titan or Google Workspace.'],
                ['steps', [
                    'Order the email plan for your domain and pay.',
                    'We set up the mailbox. When it is ready the service turns Active in My services.',
                    'Open the service to see your login. The password is shown only when you ask for it on that page, never in an email.',
                ]],
                ['h', 'Storage'],
                ['ul', [
                    'Business Email Starter: 5 GB per mailbox.',
                    'Business Email Professional: 10 GB per mailbox.',
                    'Business Email Enterprise: 50 GB per mailbox.',
                    'Google Workspace Business: 30 GB cloud storage per user (shared by Gmail, Drive and Photos).',
                ]],
                ['p', 'Sending limits and all features are listed on each plan on our Business email page.'],
                ['ul', [
                    'Webmail and mobile apps from the provider.',
                    'Your domain needs the provider\'s MX and other DNS records. Add them in the DNS zone editor, or ask our team in a ticket.',
                ]],
                ['note', 'Email that comes with cPanel hosting is separate: create those mailboxes inside cPanel.'],
            ],
        ],

        'vps' => [
            'links' => [['VPS plans', 'hosting.vps'], ['My VPS', 'dashboard.vps']],
            'category' => 'vps',
            'title' => 'Your VPS: power, console and reinstall',
            'summary' => 'Everything you can do from My VPS, and how you get the login.',
            'body' => [
                ['p', 'Open My VPS and choose your server. What you see depends on how the server runs.'],
                ['h', 'Servers with our control panel'],
                ['ul', [
                    'Start, stop, reboot and power off.',
                    'Live usage: CPU, RAM, disk and network.',
                    'Browser console (VNC) when SSH is not reachable.',
                    'Reset the root password. The new password is shown once on screen and never emailed or stored.',
                    'Reinstall the operating system, with your saved SSH keys. This erases everything on the server.',
                ]],
                ['h', 'Servers set up by our team'],
                ['ul', [
                    'Your login details (IP, SSH port, username and password) are in a support ticket named "VPS login details". We never send passwords by email.',
                    'From the server page: usage, reboot, password reset and a web console.',
                    'If the server does not respond, use Force restart: it opens an urgent ticket for our team.',
                ]],
                ['h', 'SSH keys'],
                ['p', 'Add your public SSH keys on your server\'s page in My VPS. They are installed when you reinstall the server.'],
                ['note', 'A self-managed VPS is yours to run. Add a management plan if you want cPanel & WHM and our server team to look after it.'],
            ],
        ],

        'windows-rdp' => [
            'links' => [['Windows RDP plans', 'hosting.rdp'], ['Residential VPS plans', 'hosting.residential'], ['My VPS', 'dashboard.vps']],
            'category' => 'vps',
            'title' => 'Connect to Windows RDP or a Residential VPS',
            'summary' => 'Where your login is, and how to open the server from a PC or a Mac.',
            'body' => [
                ['p', 'Order these servers from our sales or support team on WhatsApp: pay there and send the payment screenshot. They are not sold in the website cart. Our team then sets up the server. Your login details then show on the service page (My VPS > How to connect) and in a support ticket. We never send passwords by email.'],
                ['h', 'Windows: from a Windows PC'],
                ['steps', ['Open the Start menu and search for Remote Desktop Connection.', 'Type the computer address from your service page.', 'Click Connect.', 'Enter your username and password.']],
                ['h', 'Windows: from a Mac'],
                ['steps', ['Install the Windows App by Microsoft from the Mac App Store.', 'Open it, click + and choose Add PC.', 'Type the computer address from your service page and save.', 'Open the saved PC and enter your username and password.']],
                ['h', 'Recommended, if you need it: keep your own drives out of the remote computer'],
                ['p', 'Remote Desktop can show the drives of your own PC (C:, D:) inside the remote computer. Some .rdp files switch this on again even after you untick Drives. If you do not want it, two commands switch it off for good on your PC.'],
                ['warn', 'Run these commands on your own Windows PC, not on the remote computer. They apply to every Remote Desktop connection you open from that PC, and you can undo them at any time.'],
                ['steps', ['On your own PC, open the Start menu and type cmd.', 'Right-click Command Prompt and choose Run as administrator.', 'Copy the first command below, paste it and press Enter. Do the same with the second one. Each answers "The operation completed successfully."', 'Restart your PC, then connect again. Your drives no longer show in the remote computer.']],
                ['code', 'reg add "HKLM\SOFTWARE\Microsoft\Terminal Server" /v DisableDriveRedirection /t REG_DWORD /d 1 /f'],
                ['code', 'reg add "HKLM\SOFTWARE\Microsoft\Terminal Server Client" /v DisableDriveRedirection /t REG_DWORD /d 1 /f'],
                ['p', 'To check it, run this command. The answer should end with 0x1.'],
                ['code', 'reg query "HKLM\SOFTWARE\Microsoft\Terminal Server" /v DisableDriveRedirection'],
                ['p', 'To switch your drives on again, run these two commands the same way and restart your PC.'],
                ['code', 'reg add "HKLM\SOFTWARE\Microsoft\Terminal Server" /v DisableDriveRedirection /t REG_DWORD /d 0 /f'],
                ['code', 'reg add "HKLM\SOFTWARE\Microsoft\Terminal Server Client" /v DisableDriveRedirection /t REG_DWORD /d 0 /f'],
                ['note', 'This works for the Remote Desktop Connection app that comes with Windows. AnyDesk, RustDesk and other apps have their own file transfer setting: switch it off there.'],
                ['h', 'Residential VPS with Linux'],
                ['p', 'After you order, tell us in a support ticket which system you want. A Linux server is opened with SSH, using the IP, port, username and password on your service page.'],
                ['warn', 'Change the password after your first login. Spam, phishing, hacking, fraud and fake traffic are not allowed on any server.'],
            ],
        ],

        'security' => [
            'links' => [['Security', 'dashboard.security'], ['Account profile', 'dashboard.account']],
            'category' => 'help',
            'title' => 'Account security and support PIN',
            'summary' => 'Two-step sign-in, your support PIN and changing your login email.',
            'body' => [
                ['h', 'Two-step sign-in'],
                ['p', 'In Security, switch on Ask for an email code at every login. From then on, after your password we email you a 6-digit code. Someone who learns your password still cannot get in.'],
                ['h', 'Support PIN'],
                ['p', 'Your 6-digit support PIN is in Account profile. Our team asks for it to confirm it is you on WhatsApp or in a ticket. You can create a new one at any time.'],
                ['h', 'Changing your login email'],
                ['p', 'For your safety you cannot change your login email yourself. Open a support ticket; our team changes it after checking it is you.'],
                ['h', 'Lost access to your mailbox?'],
                ['p', 'Contact support with your support PIN. Our team can switch two-step sign-in off and update your email after checking.'],
            ],
        ],

        'account-transfers' => [
            'links' => [['Transfers', 'dashboard.transfers']],
            'category' => 'help',
            'title' => 'Move a service or domain to another account',
            'summary' => 'Hand a service or domain to another :brand client, for example a team member or a customer.',
            'body' => [
                ['steps', [
                    'Open Transfers and choose the active service or domain.',
                    'Enter the email of the other :brand account. It must already be registered with us.',
                    'We email a 6-digit code to that account. Ask them for it and enter it: the item moves at once.',
                ]],
                ['ul', [
                    'Future renewal emails go to the new owner. Past invoices stay with you.',
                    'Pay any unpaid invoice for the item first.',
                    'If the other account pays in a different currency, our team sets the new renewal price and completes the move.',
                ]],
                ['note', 'This moves items between :brand accounts only. To move a domain to another company, see Get your EPP code.'],
            ],
        ],

        'ai-assistants' => [
            'links' => [['AI assistants', 'dashboard.mcp'], ['MCP server guides', 'mcp.page'], ['ChatGPT guide', 'mcp.guide.chatgpt'], ['Claude guide', 'mcp.guide.claude']],
            'category' => 'help',
            'title' => 'Connect Claude, ChatGPT and other AI apps (MCP)',
            'summary' => 'Check and manage your services, domains, invoices and tickets from an AI assistant.',
            'body' => [
                ['p', 'Our MCP server connects AI apps to your :brand account, so you can ask things like "Which of my domains expire this month?" or "Add a TXT record to mybrand.com". Full guides for every app are on the :brand MCP server page.'],
                ['h', 'Apps with sign-in (ChatGPT, Claude, Claude Code, Cursor, VS Code)'],
                ['steps', [
                    'Open AI assistants in your client area and copy the server address.',
                    'In Claude choose Settings, Connectors, Add custom connector. In ChatGPT turn on developer mode and create a custom app or connector. Other apps: add a remote MCP server.',
                    'Paste the address and press Connect. Our sign-in page opens: log in, tick Make payments or Change account details only if you want them, and press Allow.',
                ]],
                ['h', 'Apps with a token'],
                ['steps', [
                    'Open AI assistants and create a personal token (you can tick the same two rights). Copy it at once: it is shown only one time.',
                    'Add the server address in your app with the header Authorization: Bearer and your token.',
                ]],
                ['h', 'What an AI app can and cannot do'],
                ['ul', [
                    'It reads your account, services, domains with DNS records, invoices, orders, tickets and wallet, and checks if a domain name is free.',
                    'When you ask, it changes nameservers, adds or edits DNS records, creates renewal invoices, opens or answers tickets, and starts, stops or reboots your VPS.',
                    'Only if you ticked them: it pays an invoice from your wallet, or changes your billing details.',
                    'Never: auth (EPP) codes, deleting or cancelling anything, passwords or your support PIN.',
                    'It sees only your own account, and every change it makes is recorded.',
                ]],
                ['warn', 'Treat a token like a password. If you lose one, or see an app you do not know, press Disconnect on the AI assistants page.'],
            ],
        ],

        'support' => [
            'links' => [['Open a ticket', 'dashboard.tickets.create'], ['Contact', 'contact'], ['Refund policy', 'legal.refund']],
            'category' => 'help',
            'title' => 'Getting help',
            'summary' => 'Support tickets, WhatsApp and what to include so we can help faster.',
            'body' => [
                ['h', 'Support tickets (24/7)'],
                ['p', 'Open Support tickets and start a new ticket. Pick the department (technical support, billing, sales or partnerships), describe the issue and attach screenshots if helpful. You get an email when we reply.'],
                ['h', 'WhatsApp'],
                ['p', 'Support WhatsApp is open from 9:00 am to 11:59 pm IST; sales Monday to Saturday, 9 am to 6 pm IST. Use the Support WhatsApp and Sales WhatsApp buttons on our Contact page.'],
                ['h', 'Help us help you'],
                ['ul', [
                    'The domain or service the issue is about.',
                    'What you did, what you expected and the exact error message.',
                    'For a website problem: when it started and any recent changes.',
                ]],
                ['h', 'Refunds and cancellation'],
                ['p', 'Refunds are only for new customers on yearly Shared and Cloud hosting plans: report the issue to our support team within 30 days of your first purchase, and if we confirm it and cannot resolve it within 72 hours, you are eligible for a refund. If you have taken the free domain of your yearly plan, the hosting is not refundable. VPS, Windows RDP, Residential VPS, Agency hosting and domains are non-refundable once active. The full rules are on our refund policy page.'],
                ['steps', [
                    'To cancel a service, open a support ticket.',
                    'Tell our team which service you want to cancel (for example: I want to cancel the hosting for mysite.com).',
                    'Our team cancels it and replies in the ticket. No more renewal emails are sent for it.',
                ]],
            ],
        ],
    ],
];
