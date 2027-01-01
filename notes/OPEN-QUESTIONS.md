# Open questions for the owner

> From the night audit of 31 December 2026 (eight reviews: money, orders, domains, security, WHMCS, website, admin, client area). Everything
> that broke a known rule was fixed. These need a decision first; each line has the choices, the suggested one first. Remove a line once it is decided.

## Money and orders

2. **Renewal price 0** (a free plan from WHMCS): Renew makes an unpaid invoice of 0.00 that cannot be paid. (a) Renew it without an invoice; (b) no Renew button, staff do it.
3. **Invoice changed by staff while the client has it open:** the wallet takes the new amount, not the one on the page. (a) Ask the client once more when the amount changed; (b) leave it.
4. **Suspending without a reason** (and bulk suspending) does not count as "not paid", so paying does not lift it. (a) Staff must choose Not paid / Abuse / Other; (b) blank = Overdue invoice.
5. **A service suspended for abuse** runs again when its order is cancelled and set back to pending. (a) It stays suspended; (b) it runs.
6. **Transfer to another account while WHMCS is open:** the next sync puts the WHMCS owner back. (a) Refuse transfers of WHMCS items until it is closed; (b) keep the new owner in the sync.

## Domains

7. **Renewal paid, not done yet, and the grace period ends:** another client can then order the name. (a) Keep it held; (b) free it.
8. **Mapping that the registrar refuses** still changes the client of the domain. (a) Put the old client back; (b) keep the new one.
9. **Email forwarding and free WHOIS privacy** are on the website; no such button exists. (a) Take them off the page; (b) offer them by ticket.

## Security

10. **Password change and AI apps:** connected AI apps stay connected. (a) Disconnect all; (b) keep, and say so on the page.
11. **Log in as client:** staff can also open the server terminal, console and cPanel login. (a) Lock them; (b) keep them for support.
12. **Staff who manage staff** can create a role with rights they do not have themselves. (a) Only rights they hold; (b) leave it.
13. **Fraud check country** believes a header the visitor can write. (a) Use only the IP lookup; (b) leave it (the score never blocks).

## WHMCS

14. **Import after "WHMCS is closed"** still overwrites newer data here. (a) Refuse it while closed; (b) allow it with a warning.
15. **WHMCS clock:** is it set to Indian time? If yes, imported times are shown 5:30 late and an evening payment falls on the next day.

## Website text

16. **Singapore** as a server location is on the home page only. Is it sold?
17. **"Your data stays in India"** (FAQ), but plans also run in USA, Canada and Europe. New wording?
18. **Business Email:** stored in India or at Titan? The DNS records shown (`mx1...`) are not real ones. Who adds the MX records?
19. **Activation time:** "within minutes" on some pages, "up to 48 hours" in the Terms; domains and hand-built VPS wait for staff. Which times are right?
20. **Terms page** still has old WHMCS clauses (termination after 7 days, cancellation menu, 100% uptime). Align it with today's rules?
21. **AI assistants pages** say "ready" while the feature is off. Show "opening soon" until it is on?
22. **Since 2018 or 2021?** Migration within 24 hours or a few hours? USD payment online or through sales? WordPress restore points 7 / 14 / 30 or 7 days?

## Admin panel

23. **Email templates:** Order confirmation, Invoice reminder, Invoice overdue, Ticket replied and VPS ready can be edited, but the mails sent use fixed texts. (a) Connect them; (b) take them off the page.

## Client area

24. **Suspension reason:** the client sees the reason exactly as staff typed it (bell, VPS pages). (a) Show only "Not paid" or "Contact support"; (b) keep the typed reason.

## Windows RDP and Residential VPS

25. **Storage, bandwidth, refund:** storage and bandwidth were not given, so the pages say to ask sales. The pages also say these servers are non-refundable once active, like a VPS. (a) Right, and send storage / bandwidth; (b) another refund rule.
