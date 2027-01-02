# AmbitionHost: काम कहाँ तक पहुँचा (handoff)

> आख़िरी अपडेट: 1 जनवरी 2027. हर काम के बाद यह file और `PROGRESS.md` (पूरी technical history) अपडेट होती है।
> नियम: `CLAUDE.md`. इस file में password, key, wallet address या company का GSTIN / पता कभी न लिखें (repository public है)।

## यह क्या है

ambitionhost.com का अपना Laravel system: website, cart, checkout, client area और admin। WHMCS की जगह लेगा; अभी WHMCS से data हर मिनट sync होता है।

- Code: GitHub `main` branch। Server: cPanel, `git pull origin main` से अपडेट।
- Local setup, tests और deploy के command: `CLAUDE.md` > Workflow।

## कौन-से features बने हुए हैं

| हिस्सा | क्या है |
|---|---|
| Website | Hosting, WordPress, Cloud, VPS, Windows RDP, Residential VPS, AI VPS, Email, Domains, Offers, Docs, Policies, Contact |
| Cart और checkout | INR / USD / EUR, coupon, GST, primary domain जाँच, fraud score |
| Payments | Razorpay, Stripe, Dodo, Bank / UPI, Wallet, Sales WhatsApp; USDT (TRC20 / BEP20) सिर्फ़ wallet में fund जोड़ने के लिए |
| Invoices | GST और normal invoice, sample जैसा एक page, PDF, credit note, wallet invoice, staff invoice बनाकर mail करना |
| Client area | Services, domains, DNS, VPS control, invoices, wallet, tickets, transfer, AI assistants (MCP) |
| Admin | Orders, clients, invoices, pricing, domains, servers, renewals, tickets, reports, staff roles, settings, client log |
| Automation | cPanel / DirectAdmin account, VPS, email, nameserver / DNS, expiry mails, Telegram alerts |
| Security | reCAPTCHA, two-step login, roles और permissions, audit log, encrypted keys |
| WHMCS | Import और live sync: clients, services, domains, orders, invoices, tickets |

## अभी-अभी पूरा हुआ (30 दिसंबर 2026)

- **1 जनवरी 2027 (बाद में):** Windows RDP और Residential VPS सिर्फ monthly; order और payment सिर्फ WhatsApp से (cart में नहीं), staff (sales और support) admin से client बनाते हैं, order लगाकर transaction ID के साथ Accept करते हैं और login details भरते हैं। Wallet में पैसा Sales, Support, Billing और Admin सब जोड़ सकते हैं (transaction ID ज़रूरी)। GST invoice चाहिए तो staff payment भरते समय client का GSTIN डालता है; GSTIN न हो तो normal invoice। इन दोनों का renewal भी team से (WhatsApp या ticket)। Homepage पर domain दाम वाले section की जगह नया section `components/home/cloud-computer`। Yearly plan का free domain लेने पर hosting का refund नहीं।
- **1 जनवरी 2027:** दो नए page, Windows RDP (`/windows-rdp`) और Residential VPS (`/residential-vps`): owner के दाम और configuration; VPS menu, homepage, footer में। Payment के बाद staff service page से login देते हैं (SSH या Remote Desktop)। Storage / bandwidth अभी नहीं मिला। RDP page पर Linux के लिए form (mail support पर)। Sales team admin से किसी भी client का order लगा सकती है (दाम बदलना नहीं)।
- GSTIN वाले client को GST invoice (registered company), बिना GSTIN वाले को normal invoice (brand + दूसरा पता)।
- Invoice ठीक owner के PDF (#133818) जैसा: सिर्फ़ `18.00% GST` की एक line, CGST/SGST/IGST कहीं नहीं; एक page, website का logo; number admin से बदल सकते हैं।
- Owner का नियम: दिए हुए sample से अलग कुछ न जोड़ें, ज़रूरत हो तो पहले पूछें।
- Dollar का पुराना rate (करीब ₹84) ठीक: ₹93.60; euro ₹99.80।
- India INR, EU के 27 देश EUR, बाकी USD / USDT।

- नीचे छोटी cookie पट्टी, दो buttons: Reject all cookies, Accept all cookies।
- Plan बाद में Automatic करने पर उसके रुके हुए paid orders का account अपने-आप बनता है (unpaid का नहीं)।
- सारे USD / EUR दाम rate से; `/docs` का पता और MCP का connection पता server पर ठीक; captcha box का design।
- पहले payment, फिर order Accept, फिर service / domain Active। Automatic plan का order payment के बाद खुद Accept होता है; domain और Manual plan का नहीं। किसी रास्ते से bypass नहीं।
- Invoice की हर line में "कब से कब तक" की तारीख़; Edit invoice (Unpaid में रकम भी, Paid में सिर्फ़ शब्द); normal invoice पर note; product का domain बदलने पर popup से bill भी बदलता है।
- VPS हाथ से बनता है: payment, Accept, फिर staff login details देते हैं; order और service page पर CPU, RAM, storage, bandwidth, location, IP दिखते हैं।
- Mail में `'` या `&` वाले नाम / company अब ठीक छपते हैं।
- Features की पूरी सूची: `notes/FEATURES.md` और `notes/AmbitionHost-Features.pdf`।

## 2 जनवरी 2027

- **GST computation for CA:** Admin > GST computation for CA: महीना चुनो, sheet वहीं दिखती है, Excel download होता है। Terminal: `php artisan gst:check 2026-12 --list`। CA का client code page पर भरना है (git में नहीं)।
- **Captcha** हर form पर owner के sample जैसा दिखता है; जाँच पीछे Google की असली ही है।
- **Help docs > Windows RDP:** अपने PC की drive remote computer में न दिखे, उसके commands (चाहें तो), Copy button के साथ।

## 1 जनवरी 2027

- **पूरी जाँच (browser में):** हर page, photo वाला ticket दोनों तरफ़ से, sign-up से paid invoice तक, staff का RDP order; दो गलतियाँ ठीक: staff के payment form का button एक click के बाद बंद नहीं होता था; staff को ऐसे link दिखते थे जो उनके role में खुलते नहीं।
- **USDT** checkout और invoice के payment से हटा; सिर्फ़ Wallet > Add funds में (owner)।
- Website पर जहाँ 2026 दिखता था (Terms, Acceptable use, Business Email का sample) वहाँ 2027। Footer का साल अपने-आप बदलता है।
- पुरानी invoice की असली तारीख़ और financial year 2026-27 नहीं बदले।
- **Yearly plan का free domain:** cart और checkout client से कहते हैं "Please add your free .in domain" (या `.com`, जो plan पर लिखा है)। जोड़ने पर पहला साल ₹0; न जोड़े तो बाद में sales team दे सकती है (staff order में price override 0)। एक plan पर एक ही बार; monthly plan, दूसरे extension, transfer, VPS और WordPress plan पर नहीं। Plan card पर free domain सिर्फ़ 12 months चुनने पर लिखा आता है; 1 / 3 / 6 months पर लिखा है कि yearly plan पर मिलेगा।
- Owner के फ़ैसले: बनी हुई invoice और उनका 18% GST नहीं बदलना; Super Intelligence अभी सिर्फ़ Coming soon page।

## 31 दिसंबर 2026

- **Registered domain का order दोबारा कभी नहीं लगता:** cart, checkout, staff order, cancelled order को वापस pending करना, हर जगह रोक; दो client एक साथ करें तो भी एक ही order।
- Search की गलती ठीक: registered .it (और registrar API न चले तो .io .co .me .us) "available" दिखता था।
- जो extension हम नहीं बेचते, वहाँ "contact our sales team" और WhatsApp button।
- Contact form के mail सिर्फ़ support वाले पते पर।
- Symfony, Guzzle, phpseclib, email-validator के security update लग गए।
- TLD के दाम: ambitionhost.in/pricings के 40 extension बिल्कुल same; WHMCS cart की list में 17 के दाम अलग और 22 extension ज़्यादा। Owner का फ़ैसला: `/pricings` वाली list सही है।
- Report और dashboard में **Total sales** और **Total refund** अलग-अलग दिखते हैं; refund से sale नहीं घटती।
- Header में Email के बगल में **Super Intelligence** और उसका Coming soon page (`/super-intelligence`)। असली product owner बताएँगे।

## दूसरी पूरी जाँच (31 दिसंबर 2026 की रात)

आठ हिस्सों में जाँच: पैसा, orders, domains, security, WHMCS, website, admin, client area। जो गलती पहले से तय नियम के ख़िलाफ़ थी, वह ठीक कर दी। मुख्य:

- **API key:** registrar या server से connection टूटने पर error में key लिखी रह सकती थी; अब नहीं, और पुराने error भी साफ़ होते हैं।
- **VPS:** server बनने में देर हो तो दूसरा server अपने-आप नहीं बनता।
- **Upgrade:** VPS का upgrade सिर्फ़ उसी देश में; 10 mailbox का upgrade 10 का ही बिल बनाता है।
- **DNS:** पहला record जोड़ने पर चालू website और mail के पुराने record नहीं मिटते।
- **Domain:** registrar सिर्फ़ nameserver मना करे तो domain "fail" नहीं गिना जाता; `co.in` जैसा extension खुद नहीं बिकता।
- **WHMCS sync:** mapping नहीं बिगड़ती, हटाई हुई line या merge हुई invoice दोबारा नहीं माँगी जाती, merged client का credit और currency सही।
- **Admin panel:** coupon पूरे भारतीय दिन चलता है; domain के दाम गलत लिखने पर साफ़ message आता है और दाम 0 नहीं हो सकता; एक साथ 250 rows; dashboard का महीना भारतीय समय से।
- **Client area:** mail server बंद हो तो login पर error page नहीं; draft quote client को नहीं दिखता; हिस्सों में दिए payment की receipt सही; spam पर suspended service में "invoice भरो" नहीं लिखा आता।
- **Website:** backup, support के समय, NVMe / SSD और AI VPS की बातें अब असली नियम से मिलती हैं।

पूरे 115 test SQLite और MariaDB दोनों पर पास हैं। जिन बातों पर owner का फ़ैसला चाहिए: `notes/OPEN-QUESTIONS.md`।

## पूरी जाँच (30 दिसंबर 2026 की रात)

एक developer agent ने काम किया, manager ने हर बदलाव पढ़कर दोबारा और अलग तरीके से जाँचा (MariaDB पर भी, जो live server का database है)। मिली और ठीक हुई मुख्य गलतियाँ:

- **Refund:** invoice का आधा refund live पर error page देता (column छोटा था)।
- **तारीख़ें:** MariaDB कुछ तारीख़ें हर save पर खुद बदल देता था: WHMCS sync का समय, credit note की तारीख़।
- **Email plan:** 32 अक्षर से लंबा mailbox login save नहीं होता था, यानी खरीदने के बाद भी service रुक जाती।
- **आधी paid WHMCS invoice:** अब सिर्फ़ बची हुई रकम माँगी जाती है।
- **दो बार payment:** पहले किसी को पता नहीं चलता था; अब Telegram, bell और Transactions > To refund।
- **WHMCS बंद करने का दिन:** पुराने overdue के mail नहीं जाएँगे; payment न देने पर suspended service payment के बाद खुद चालू होगी; पुराने `/user/...` पते चलेंगे।
- **Security:** password बदलते ही बाकी जगह से logout; Administrator का account सिर्फ़ Administrator बदल सकता है।
- **Domain:** expired domain grace period में किसी और को नहीं बिकता।

- **एक साथ दो click:** domain registrar से दो बार नहीं खरीदा जाता; एक transaction ID दो जगह नहीं लगती; एक cart से एक ही order।
- **Sign-up:** जिन देशों का code list में नहीं (जैसे Poland), उनके client अब account बना सकते हैं।
- **गलत रकम का payment:** पहले सिर्फ़ "failed" लिखा जाता था; अब To refund में दिखता है।
- **WHMCS बंद करने की rehearsal** (बनावटी data, 21 दिन): बंद करते समय 0 mail, 0 suspension, 0 नई invoice; पहली सुबह सबसे ज़्यादा mail।

असली gateway, registrar, server और captcha यहाँ नहीं जाँचे जा सकते।
## Owner को करना है

1. Server पर: database backup, pull, `composer install --no-dev --optimize-autoloader`, `php artisan migrate --force`, `php artisan optimize`।
2. WHMCS बंद करना: `notes/WHMCS-MIGRATION.md` का step 9, उसी क्रम में।
3. RDP और Residential VPS के तीनों plans का storage और bandwidth बताना (अभी page पर लिखा है कि sales team से पूछें)।
4. असली जाँच जो सिर्फ़ live पर हो सकती है: हर चालू gateway पर एक छोटा payment, हर registrar पर एक nameserver बदलाव, 1-2 account suspend / unsuspend।
5. ambitionhost.in domain को कभी expire न होने देना: clients के nameserver उसी पर हैं।
6. Repository private: काम 100% होने पर (owner का फ़ैसला)। MCP अभी बंद रहेगा (owner)।
## बाकी काम

- Gateway की site से किया refund यहाँ अपने-आप नहीं दिखता; staff को लिखना होता है।
- WHMCS की चीज़ें जो यहाँ नहीं: database backup command, पुराने ticket की files, mail से ticket reply, saved replies और staff notes, cPanel की disk / bandwidth, client के extra contacts, announcements (owner चुनेंगे)।
- Permanent audit log एक subdomain पर (plan `PROGRESS.md` > Pending work)।
- बिना API वाले Namecheap / BigRock accounts की mapping (owner से पूछा है)।
- GST / normal invoice और currency का यही नियम DeveloperJet और SaluteHost में (अलग repositories, अभी नहीं किया)।
- Chat का API (अभी रोका हुआ)।
