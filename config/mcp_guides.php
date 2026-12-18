<?php

/*
|--------------------------------------------------------------------------
| MCP pages (owner 2026-12-18): /mcp-server (landing) + one guide per AI app at /mcp-server/{slug}
|--------------------------------------------------------------------------
| Plain, step-by-step copy in the style of a registrar's MCP help pages, written so that people (and AI assistants
| answering "how do I connect AmbitionHost to ChatGPT?") get a clear answer. Placeholders: :brand, :endpoint (the live
| MCP address, App\Support\Mcp::endpoint()). Each guide gets its own named route mcp.guide.{slug} (routes/web.php),
| so it is in the sitemap. Never mention tax names here (public page rule) and never print phone numbers.
| Guide keys: title (H1), seo_title, description (meta), keywords, app, icon, colour, minutes, intro, needs (list),
| steps ([title, text, code?]), after (list), notes (list), faq ([q, a]). App menus change often: steps name the
| current menu and the older name where it differs.
*/

return [
    'landing' => [
        'seo_title' => ':brand MCP Server: Manage Hosting, Domains and Billing with ChatGPT, Claude and AI Apps',
        'title' => ':brand MCP server',
        'description' => 'Connect ChatGPT, Claude, Claude Code, Cursor or VS Code to your :brand account with the :brand MCP server. Check domains, DNS, invoices and services, renew, open tickets and more in plain words. Free and secure.',
        'keywords' => ':brand MCP, :brand MCP server, hosting MCP server, domain MCP server, MCP for web hosting, connect ChatGPT to hosting, Claude MCP hosting, ChatGPT MCP connector, manage domains with AI, AI DNS management, Model Context Protocol hosting India',
        'intro' => 'Manage your hosting, domains and billing by talking to an AI assistant. The :brand MCP server connects ChatGPT, Claude and other AI apps to your own :brand account through the open Model Context Protocol, so you can ask questions and get things done in plain words instead of clicking through menus.',
        'can' => [
            ['search', 'Check domain names', 'Ask if a name is free before you buy it.'],
            ['globe', 'See your domains', 'Expiry dates, renewal price, nameservers, lock and DNS records.'],
            ['server', 'Change nameservers', 'Point a domain to new nameservers when you say so.'],
            ['list-tree', 'Add and edit DNS records', 'A, AAAA, CNAME, MX, TXT and more, with the same checks as the client area.'],
            ['refresh-cw', 'Renew domains and services', 'Get the renewal invoice ready for the years you choose.'],
            ['receipt', 'Invoices and orders', 'Unpaid and paid invoices, totals, due dates and order status.'],
            ['life-buoy', 'Support tickets', 'Read replies, open a new ticket or answer our team.'],
            ['power', 'VPS power', 'Start, stop or reboot your VPS after you confirm.'],
            ['wallet', 'Wallet', 'See your balance and wallet history.'],
        ],
        'optional' => [
            ['credit-card', 'Make payments', 'Pay an unpaid invoice in full from your wallet balance, after you confirm the invoice and the amount.'],
            ['user-pen', 'Change account details', 'Update your name, company, phone and billing address. Your login email never changes here.'],
        ],
        'prompts' => [
            'Which of my domains expire in the next 60 days?',
            'Is mybrand.in available?',
            'Show the DNS records of mybrand.com and add a TXT record for Google verification.',
            'Point mybrand.com to ns1.example.net and ns2.example.net.',
            'Renew mybrand.in for 2 years and tell me the invoice total.',
            'Do I have any unpaid invoices? Pay invoice P-1042 from my wallet.',
            'Open a support ticket: my email is not sending since this morning.',
            'Reboot my VPS.',
        ],
        'security' => [
            ['log-in', 'Sign in on our page only', 'Apps connect with OAuth 2.1 and PKCE. You log in on the :brand page, never inside the AI app, and your password is never shared.'],
            ['user-lock', 'Your account only', 'Every tool reads and changes only the signed-in account. Another customer\'s data is never reachable.'],
            ['square-check', 'You choose the extra rights', 'Payments and account details stay off unless you tick them when you connect.'],
            ['circle-check-big', 'Confirm before changes', 'The AI app asks before any change, and payments and VPS power need an explicit yes.'],
            ['key-round', 'Short-lived, hashed tokens', 'Access tokens last 1 hour and are stored only as fingerprints. Personal tokens expire after the days you choose.'],
            ['history', 'Every change is recorded', 'Changes made by an AI app are logged with the app name, and there are hourly limits on changes and payments.'],
            ['unplug', 'Disconnect any time', 'Remove an app from AI assistants in your client area and it stops at once. Our team can also pause AI access for everyone in an emergency.'],
        ],
        'faq' => [
            ['What is the :brand MCP server?', 'It is a secure bridge between your :brand account and AI assistants such as ChatGPT and Claude. It tells the AI which actions it may use (check a domain, list invoices, add a DNS record...) and carries them out on your own account only.'],
            ['What is MCP (Model Context Protocol)?', 'MCP is an open standard that lets AI apps connect to outside services in a safe, structured way. ChatGPT, Claude, Claude Code, Cursor, VS Code and many other apps support it.'],
            ['What is the :brand MCP server address?', 'Use :endpoint in every app. Apps that support sign-in (OAuth) open our login page; other apps use a personal token from the AI assistants page of your client area.'],
            ['Is the :brand MCP server free?', 'Yes. Connecting is free for every :brand client. Renewals and orders are charged at our normal prices, only when you pay the invoice.'],
            ['Which AI apps work with it?', 'ChatGPT (paid plans with developer mode), Claude (web, desktop and mobile), Claude Code, Cursor, VS Code with GitHub Copilot and any other app that supports remote MCP servers over HTTP.'],
            ['Is it secure?', 'Yes. You sign in on our own page, each connection can only see and change your account, extra rights (payments and account details) are off unless you tick them, every change is logged, and you can disconnect an app at any time.'],
            ['Can an AI app pay my invoices?', 'Only if you tick "Make payments" when you connect. It then pays an invoice in full from your wallet balance after you confirm the invoice and amount. Card and UPI payments always happen in the client area.'],
            ['Can an AI app get my domain auth (EPP) code, delete or cancel anything?', 'No. Auth codes, deleting and cancelling are never allowed for AI apps, and passwords are never shown or changed. Use the client area or a support ticket for these.'],
            ['Do I need coding skills?', 'No. In ChatGPT and Claude you paste the server address, press Connect and log in. The guides below show every step.'],
            ['Can my AI assistant see other customers\' data?', 'No. Every request is tied to the account that signed in, and records of other accounts simply do not exist for it.'],
            ['How do I disconnect an AI app?', 'Log in to your client area, open AI assistants and press Disconnect next to the app or token. It stops working at once.'],
        ],
    ],

    'guides' => [
        'get-started' => [
            'title' => 'How to enable the :brand MCP server',
            'seo_title' => 'How to Enable the :brand MCP Server (Step by Step)',
            'description' => 'Turn on AI access to your :brand account: the MCP server address, signing in with OAuth or a personal token, the optional payment and account-detail rights, and how to disconnect.',
            'keywords' => 'enable :brand MCP, :brand MCP setup, MCP server address, MCP personal token, AI access hosting account',
            'app' => 'Any AI app', 'icon' => 'rocket', 'colour' => 'cobalt', 'minutes' => 2,
            'intro' => 'Every :brand client account is ready for AI assistants. There is nothing to install: you add our MCP server address to your AI app and sign in.',
            'needs' => ['A :brand client account (staff accounts cannot connect).', 'An AI app that supports remote MCP servers.'],
            'steps' => [
                ['Log in to your client area', 'Sign in to your :brand client area. If you have no account yet, create one first.'],
                ['Copy the MCP server address', 'Open AI assistants in the left menu. The address is the same for every app:', ':endpoint'],
                ['Choose how the app connects', 'Most apps (ChatGPT, Claude, Claude Code, Cursor, VS Code) connect with sign-in: they open our login page and you press Allow. An app that asks for a token instead uses a personal token: on the AI assistants page fill in Create a personal token, pick when it expires (30 days, 90 days or 1 year) and copy it. It is shown only once.'],
                ['Pick the optional rights', 'When you connect you can tick Make payments (pay invoices from your wallet) and Change account details (billing address and contact details). Leave them unticked and the app cannot do these.'],
                ['Follow the guide for your app', 'Open the guide for ChatGPT, Claude, Claude Code, Cursor or VS Code below and finish the connection there.'],
                ['See and remove connections', 'AI assistants in your client area lists every connected app and token, what it may do and when it was last used. Press Disconnect to stop one at once.'],
            ],
            'after' => [],
            'notes' => [
                'Never allowed for AI apps: auth (EPP) codes, deleting or cancelling anything, and passwords.',
                'If an app says the server is unavailable, our team may have paused AI access for a short time. Your connections come back on their own.',
            ],
            'faq' => [
                ['Do I need to switch anything on in my account?', 'No. AI access is ready for every client account. You only add the server address to your app and sign in.'],
                ['Where do I find my personal token?', 'A token is shown once, right after you create it on the AI assistants page. If you lose it, disconnect it and create a new one.'],
            ],
        ],

        'chatgpt' => [
            'title' => 'How to connect the :brand MCP server to ChatGPT',
            'seo_title' => 'Connect :brand MCP to ChatGPT: Step-by-Step Guide',
            'description' => 'Add the :brand MCP server to ChatGPT as a custom connector (developer mode), sign in, and manage your domains, DNS, invoices and hosting from ChatGPT chats.',
            'keywords' => ':brand ChatGPT, connect ChatGPT to hosting, ChatGPT MCP connector, ChatGPT developer mode MCP, ChatGPT custom connector, manage domains with ChatGPT',
            'app' => 'ChatGPT', 'icon' => 'message-circle', 'colour' => 'emerald', 'minutes' => 3,
            'intro' => 'Add :brand to ChatGPT as a custom MCP connector, then ask ChatGPT about your domains, DNS, invoices, services and tickets, or ask it to make a change for you.',
            'needs' => [
                'A :brand client account.',
                'ChatGPT on the web (chatgpt.com) with a plan that allows custom connectors, usually Plus, Pro, Business, Enterprise or Edu. Availability depends on your plan, workspace and region.',
            ],
            'steps' => [
                ['Open ChatGPT settings', 'Go to chatgpt.com, log in and open Settings from your profile menu.'],
                ['Turn on Developer mode', 'Open Apps (called Apps & Connectors or Connectors in some versions), then Advanced settings, and switch on Developer mode. In newer versions it is under Security and login. ChatGPT marks it as elevated risk because you add your own servers: connect only servers you trust, like :brand.'],
                ['Create the connector', 'Back in Apps, press Create (or + / New app). Name: :brand. Description: My :brand hosting and domains.'],
                ['Enter the MCP server address', 'MCP server URL:', ':endpoint'],
                ['Choose OAuth sign-in', 'Set Authentication to OAuth, tick "I trust this application" and press Create.'],
                ['Sign in to :brand and allow', 'ChatGPT opens the :brand sign-in page. Log in (enter your login code if two-step is on). On the next screen tick Make payments or Change account details only if you want them, then press Allow. You return to ChatGPT.'],
                ['Use it in a chat', 'Start a new chat, press + (or the tools menu), choose Developer mode or More, and pick :brand. Now ask, for example: "Which of my domains expire this year?"'],
            ],
            'after' => [
                'ChatGPT asks you to confirm before a tool that changes something runs. Read what it will change, then approve.',
                'Workspace owners on Business or Enterprise may need to allow custom connectors for the workspace first.',
            ],
            'notes' => [
                'If ChatGPT says it cannot connect, check the address is exactly :endpoint and try again in a few minutes.',
                'Disconnect any time from AI assistants in your :brand client area, or remove the app in ChatGPT settings.',
            ],
            'faq' => [
                ['Does the :brand MCP server work with free ChatGPT?', 'Custom MCP connectors need developer mode, which is usually on paid plans (Plus and above). Check Settings > Apps in your ChatGPT account.'],
                ['Why does ChatGPT show an elevated risk warning?', 'Developer mode lets you add any MCP server, so ChatGPT warns you to connect only servers you trust. The :brand server only works on your own account, and only after you sign in.'],
                ['Can ChatGPT pay my invoices?', 'Only if you ticked Make payments when you signed in. It then pays from your wallet after you confirm.'],
            ],
        ],

        'claude' => [
            'title' => 'How to connect the :brand MCP server to Claude',
            'seo_title' => 'Connect :brand MCP to Claude (Web, Desktop and Mobile)',
            'description' => 'Add :brand as a custom connector in Claude: paste the MCP server URL, sign in, and manage domains, DNS, invoices, tickets and hosting with Claude on the web, desktop and mobile.',
            'keywords' => ':brand Claude, Claude custom connector, Claude MCP connector, connect Claude to hosting, Claude remote MCP server, manage DNS with Claude',
            'app' => 'Claude', 'icon' => 'sparkles', 'colour' => 'amber', 'minutes' => 2,
            'intro' => 'Add :brand to Claude as a custom connector. It then works in Claude on the web, in the desktop app and on your phone.',
            'needs' => [
                'A :brand client account.',
                'Claude (claude.ai or the Claude desktop app). Custom connectors are on Free (limited), Pro, Max, Team and Enterprise plans.',
            ],
            'steps' => [
                ['Open Connectors', 'In Claude open Settings, then Connectors. On Team or Enterprise an owner first adds the connector in Organization settings > Connectors; members then connect it from their own settings.'],
                ['Add a custom connector', 'Press Add custom connector. Name: :brand.'],
                ['Paste the MCP server address', 'Remote MCP server URL (leave the advanced OAuth fields empty):', ':endpoint'],
                ['Connect and sign in', 'Press Add, then Connect. The :brand sign-in page opens: log in, tick Make payments or Change account details only if you want them, and press Allow.'],
                ['Turn it on in a chat', 'In a chat, open the + or Search and tools menu and make sure :brand is on.'],
                ['Ask Claude', 'For example: "Show the DNS records of mybrand.com" or "Open a ticket about my email." Claude asks for your permission the first time it uses each tool.'],
            ],
            'after' => [
                'Choose Allow once for changes, so Claude asks you every time. Always allow is fine for tools that only read.',
                'Connectors you add on claude.ai also work in the Claude desktop and mobile apps.',
            ],
            'notes' => [
                'If Connect fails, check the address is exactly :endpoint and try again in a few minutes.',
                'Disconnect any time from AI assistants in your :brand client area, or remove the connector in Claude settings.',
            ],
            'faq' => [
                ['Does it work in the Claude mobile app?', 'Yes. Add the connector once on claude.ai or the desktop app; it is then available on your phone too.'],
                ['Do I need a token for Claude?', 'No. Claude signs in with OAuth: you log in on our page and press Allow.'],
            ],
        ],

        'claude-code' => [
            'title' => 'How to connect the :brand MCP server to Claude Code',
            'seo_title' => 'Connect :brand MCP to Claude Code (CLI Guide)',
            'description' => 'Add the :brand MCP server to Claude Code with one command, sign in with /mcp, and manage domains, DNS and hosting from your terminal.',
            'keywords' => ':brand Claude Code, claude mcp add http, Claude Code MCP server, terminal DNS management, hosting MCP CLI',
            'app' => 'Claude Code', 'icon' => 'square-terminal', 'colour' => 'violet', 'minutes' => 2,
            'intro' => 'Add :brand to Claude Code with one command, then ask it to check domains, update DNS for the project you are building, or open a ticket, without leaving the terminal.',
            'needs' => ['A :brand client account.', 'Claude Code installed and signed in.'],
            'steps' => [
                ['Add the server', 'In your terminal run (add --scope user to use it in every project):', 'claude mcp add --transport http :slug :endpoint'],
                ['Sign in', 'Start Claude Code with claude, type /mcp, choose :slug and press Authenticate. Your browser opens the :brand sign-in page: log in, tick the optional rights you want and press Allow.'],
                ['Check it works', 'Ask: "List my :brand domains." Claude Code asks before it runs a tool that changes something.'],
                ['Or use a personal token', 'If you prefer a token, create one on the AI assistants page of your client area and add the server with a header:', 'claude mcp add --transport http :slug :endpoint --header "Authorization: Bearer YOUR_TOKEN"'],
            ],
            'after' => ['Remove it any time with claude mcp remove :slug, and disconnect it in your client area.'],
            'notes' => ['Keep tokens out of shared project files and repositories: treat a token like a password.'],
            'faq' => [
                ['Can Claude Code add DNS records for my app?', 'Yes, when the domain uses our nameservers. Ask it to add the record; it shows the change and asks before saving.'],
            ],
        ],

        'cursor' => [
            'title' => 'How to connect the :brand MCP server to Cursor',
            'seo_title' => 'Connect :brand MCP to Cursor (mcp.json Guide)',
            'description' => 'Add the :brand MCP server to Cursor in mcp.json, sign in, and let Cursor\'s agent check domains, DNS records, invoices and hosting while you build.',
            'keywords' => ':brand Cursor, Cursor MCP server, Cursor mcp.json, Cursor remote MCP, DNS from Cursor',
            'app' => 'Cursor', 'icon' => 'mouse-pointer-2', 'colour' => 'cyan', 'minutes' => 2,
            'intro' => 'Add :brand to Cursor so its agent can look up your domains and DNS, or set a record for the site you are building.',
            'needs' => ['A :brand client account.', 'Cursor (desktop).'],
            'steps' => [
                ['Open MCP settings', 'In Cursor open Settings, then MCP (called Tools & MCP or Tools & Integrations in some versions), and press New MCP server (Add custom MCP). This opens mcp.json.'],
                ['Add the server', 'Paste this into mcp.json and save:', "{\n  \"mcpServers\": {\n    \":slug\": {\n      \"url\": \":endpoint\"\n    }\n  }\n}"],
                ['Sign in', 'Cursor shows :slug with a Needs login (Connect) button. Press it, log in on the :brand page, tick the optional rights you want and press Allow.'],
                ['Use it in Agent chat', 'Open the chat in Agent mode and ask, for example: "Add an A record for app.mybrand.com pointing to 203.0.113.10."'],
                ['Or use a personal token', 'Instead of signing in, add a header with a token from the AI assistants page:', "\"headers\": { \"Authorization\": \"Bearer YOUR_TOKEN\" }"],
            ],
            'after' => ['Cursor asks before running tools unless you turned on auto-run; keep confirmation on for tools that change things.'],
            'notes' => ['Do not commit a token in a project mcp.json. Use the global mcp.json for personal tokens.'],
            'faq' => [
                ['Does Cursor support sign-in for MCP?', 'Yes. Recent versions of Cursor support OAuth for remote MCP servers, so a token is optional.'],
            ],
        ],

        'vs-code' => [
            'title' => 'How to connect the :brand MCP server to VS Code (GitHub Copilot)',
            'seo_title' => 'Connect :brand MCP to VS Code and GitHub Copilot',
            'description' => 'Add the :brand MCP server to VS Code with MCP: Add Server, sign in, and use GitHub Copilot agent mode to manage domains, DNS and hosting.',
            'keywords' => ':brand VS Code, VS Code MCP server, GitHub Copilot MCP, Copilot agent mode MCP, mcp.json VS Code',
            'app' => 'VS Code', 'icon' => 'code-xml', 'colour' => 'rose', 'minutes' => 3,
            'intro' => 'Add :brand to VS Code so GitHub Copilot in agent mode can work with your domains, DNS and hosting.',
            'needs' => ['A :brand client account.', 'VS Code with GitHub Copilot (agent mode).'],
            'steps' => [
                ['Add the server', 'Open the Command Palette (Ctrl+Shift+P, or Cmd+Shift+P on Mac), run MCP: Add Server, choose HTTP and paste:', ':endpoint'],
                ['Name it and choose where to save', 'Name it :slug and choose Global (all your projects) or Workspace.'],
                ['Or add it to mcp.json yourself', 'In .vscode/mcp.json (workspace) or your user mcp.json:', "{\n  \"servers\": {\n    \":slug\": {\n      \"type\": \"http\",\n      \"url\": \":endpoint\"\n    }\n  }\n}"],
                ['Start it and sign in', 'Press Start above the server in mcp.json (or in the MCP servers list). VS Code asks to sign in: allow it, log in on the :brand page, tick the optional rights you want and press Allow.'],
                ['Use it in Copilot Chat', 'Open Copilot Chat, pick Agent mode, open the tools list and make sure the :brand tools are ticked. Then ask, for example: "Is my VPS running?"'],
            ],
            'after' => ['Copilot asks you to continue before running a tool that changes something.'],
            'notes' => ['To use a personal token instead, add "headers": { "Authorization": "Bearer YOUR_TOKEN" } to the server, or use an input variable so the token is not saved in the file.'],
            'faq' => [
                ['Does it need GitHub Copilot?', 'Yes. MCP tools in VS Code are used by Copilot Chat in agent mode.'],
            ],
        ],
    ],
];
