# AmbitionHost: कौन-से features बने हैं

आख़िरी अपडेट: 1 जनवरी 2027 · बाकी काम और owner के काम: `notes/HANDOFF.md`

## 1. Website (सबके लिए)

| Feature | क्या करता है |
|---|---|
| Pages | Home, Premium / Unlimited / WordPress / Cloud / Agency hosting, VPS, Windows RDP, Residential VPS, Managed VPS, AI VPS, Business Email, Google Workspace, Domains, Offers, Contact, Help docs, सारी policies |
| Homepage का cloud computer section | "Upgrade your PC anytime": RDP और Residential VPS, 24/7 काम, residential IP के फ़ायदे |
| Windows RDP और Residential VPS | तीन-तीन plan, सिर्फ़ monthly; "Order on WhatsApp" button, payment भी WhatsApp पर; website के cart से order नहीं |
| Linux का form | RDP page पर: नाम, email, phone, ज़रूरत; mail support पर जाता है |
| Super Intelligence | अभी Coming soon page |
| Domain search | असली availability; register, renew, transfer के दाम; registered domain का order दोबारा नहीं लगता |
| Currency | India ₹, EU के 27 देश €, बाकी $; client खुद बदल सकता है; $ और € के दाम rate से अपने-आप |
| Cookie पट्टी | नीचे छोटी पट्टी: Reject all / Accept all |
| SEO | Sitemap, titles, descriptions, Google के लिए structured data |
| Mobile | हर page 360px तक ठीक |

## 2. Cart, checkout और payment

| Feature | क्या करता है |
|---|---|
| Cart और coupon | दाम हमेशा server पर दोबारा गिने जाते हैं; promo code |
| Billing terms | 1, 3, 6, 12 महीने: महीने का दाम × महीने; RDP और Residential VPS सिर्फ़ monthly |
| Yearly plan का free domain | Plan के हिसाब से `.in` या `.com`, पहला साल ₹0; cart और checkout याद दिलाते हैं; न ले तो बाद में sales से। Monthly और WordPress plan पर नहीं |
| Checkout | पता, State और PIN की जाँच, GSTIN की जाँच, hosting का primary domain |
| Payment के तरीके | Razorpay, Stripe, Dodo, Bank / UPI, Wallet, Sales WhatsApp |
| Wallet | Top-up (Sales WhatsApp या USDT; USDT सिर्फ़ यहीं, checkout और invoice पर नहीं), पूरा हिसाब, एक transaction ID एक ही बार |
| Fraud check | हर order का risk score, staff को दिखता है |

## 3. Invoice

| Feature | क्या करता है |
|---|---|
| GST invoice | GSTIN हो तो registered company के नाम से, payment के बाद |
| Normal invoice | GSTIN न हो तो brand के नाम से |
| Design | एक page, logo, PAID / UNPAID पट्टी, `18.00% GST` की एक line, PDF और print |
| Staff invoice | Admin से बनाना, client को mail, Mark paid |
| WhatsApp payment की invoice | Staff चुनता है: सिर्फ़ दाम (normal invoice, बिना GST) या दाम + 18% GST; GST invoice के लिए client का GSTIN वहीं भर सकते हैं |
| Number | एक सीधी series, Settings में बदल सकते हैं |
| आधा payment | पहले से कुछ जमा हो तो सिर्फ़ बची हुई रकम ली जाती है |
| गलती से दो बार payment | "To refund" में दिखता है, Telegram आता है; refund के बाद Refund sent दबाएँ |
| Refund | Credit note और उसकी PDF; VPS, RDP, Residential VPS का refund नहीं; yearly plan का free domain ले लिया तो उस hosting का refund नहीं |

## 4. Client area

| Feature | क्या करता है |
|---|---|
| Services | Login details, password बदलना, upgrade, renew; RDP और Residential VPS का renewal Sales / Support WhatsApp या ticket से |
| Domains | Nameserver, DNS records, lock, EPP की request |
| VPS | Start / stop / reboot, OS reinstall, console, usage (panel के हिसाब से) |
| Invoices और Pay all | एक साथ कई invoice का payment, PDF |
| Tickets | Files के साथ, support PIN |
| Transfer | Service / domain दूसरे AmbitionHost account में, email code से |
| Security | Password के नियम, login पर email code |
| AI assistants (MCP) | Claude / ChatGPT से अपना account देखना और चुने हुए काम; delete, cancel, password और EPP कभी नहीं |

## 5. Admin

| Feature | क्या करता है |
|---|---|
| Orders | पहले payment, फिर Accept, फिर Active; Automatic plan खुद Accept; cancel, fraud, client के लिए नया order |
| Staff का order (Sales और Support) | नया client बनाना, किसी भी product का order, payment का तरीका (WhatsApp / UPI / bank) और transaction ID भरकर वहीं Accept; payment न आया हो तो Pending |
| RDP / Residential VPS देना | Accept के बाद service page पर IP, username, password; client को account और ticket में दिखता है |
| RDP / Residential VPS का renewal | Service page पर payment और transaction ID भरते ही अगली तारीख़ और invoice |
| Wallet में पैसा | Sales, Support, Billing और Admin जोड़ सकते हैं, transaction ID के साथ |
| Clients | पूरी profile, "Log in as client", wallet, हर बदलाव का log |
| Products & pricing | दाम, Manual / Automatic, server और package |
| Domains | Mapping, registrar accounts, live nameserver जाँच, एक साथ कई domain पर काम |
| एक साथ Suspend / Unsuspend | Services में search या filter, सब select, एक click में server पर भी बंद / चालू |
| Suspended accounts की जाँच | Servers > Check suspended accounts: यहाँ suspended पर server पर चालू accounts दिखाता है |
| Servers, VPS nodes, DNS | cPanel, DirectAdmin, VPS panels, DNS servers |
| Invoices, transactions, refunds | एक जगह सब, CSV export |
| Tickets, quotes, coupons | Win-back offer भी |
| Reports | Sales report, SaluteHost report |
| Staff और roles | 47 permissions, अपने roles, admin का पता बदलना |
| GST computation for CA | महीने की GST sheet, CA के format में: page पर देखो, Excel download करो, 3 तरह की जाँच |
| Settings | Brand, SMTP, captcha, payment, Telegram, invoice / order number |

## 6. अपने-आप होने वाले काम

| Feature | क्या करता है |
|---|---|
| Hosting account | Plan Automatic हो तो payment होते ही cPanel / DirectAdmin account |
| पुराने paid orders | Plan बाद में Automatic करें तो रुके हुए **paid** orders अपने-आप बनते हैं; unpaid कभी नहीं |
| VPS और email | VPS panel और email provider से setup |
| Expiry mails | Domain 15 / 7 / 1 दिन पहले, 1 और 5 दिन बाद; बाकी services 5 / 1 दिन पहले, 1 दिन बाद |
| Alerts | Order, overdue और रोज़ के renewals Telegram और mail पर |
| WHMCS बंद करना | एक button: sync बंद, पुराने overdue पर mail नहीं, चालू services के पुराने orders accept |
| पुराने पते | ambitionhost.in के `/user/...` links नई site का सही page खोलते हैं |
| WHMCS sync | WHMCS बंद होने तक data अपने-आप आता रहता है |

Domain खरीदना और renew करना default में हाथ से है (owner का नियम); extension के हिसाब से Automatic किया जा सकता है।

## 7. Security

- Captcha, owner का design (login, sign-up, password reset, contact form, Linux form), staff का two-step login।
- Password बदलते ही बाकी सारे browser से logout।
- Administrator का account सिर्फ़ Administrator बदल सकता है।
- Roles, audit log, server और registrar के passwords encrypted।
- Client सिर्फ़ अपना data देख सकता है; WHMCS के पुराने password से login चलता है।
- `.env`, database और code बाहर से नहीं खुलते।
