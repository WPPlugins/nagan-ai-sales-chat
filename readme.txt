=== Nagan – AI Sales Assistant & AI Chatbot for WooCommerce ===
Contributors: mooshshay
Tags: ai chatbot, woocommerce chatbot, ecommerce, shopping assistant, lead generation
Requires at least: 5.8
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

AI chatbot and shopping assistant for WooCommerce and ecommerce sites. Recommends products, answers questions, captures leads. Free plan, no API key.

== Description ==

Nagan is a multilingual AI chatbot and shopping assistant for ecommerce: WooCommerce stores, and business sites that sell a service. It reads the public products and policy pages of your site and then answers your visitors like a good shop assistant: it recommends the right product, shows product cards with a price and an add-to-cart button, answers shipping and returns questions from your own policy pages, and takes the visitor's details when a person is needed.

There is nothing to build and nothing to train. You do not need an OpenAI account or an API key: the AI is part of the service. You start the free trial from the plugin's settings page with an e-mail address, and about a minute later the chat is live on your site.

= An AI sales assistant for your store =

* Works like a sales agent who knows the whole catalog: it recommends products from your real catalog, with image, price and an add-to-cart button. It does not invent products, prices or stock.
* Answers follow-up questions from the catalog: which one is cheaper, what is on sale, what is in stock.
* On a product page it knows which product the visitor is looking at.
* Answers in the language the visitor writes in. The chat window itself follows the language of your site, in 19 languages, right-to-left ones included (the list is in the FAQ below).
* Keeps its own look on any theme. The window is protected from the theme's button, form and link styles, and was tested against the stylesheets of Storefront, OceanWP, Hello Elementor, Twenty Twenty, Twenty Twenty-One and Twenty Twenty-Five.

= Customer support that also answers at 2 a.m. =

* Answers shipping, returns, warranty and opening-hours questions from the pages of your site. When the answer is not written there, it says so instead of guessing.
* Offers a WhatsApp button to continue with a person, if your site shows a WhatsApp number.

= Lead generation =

* When a visitor leaves a phone number or an e-mail, the lead is saved and e-mailed to you with a summary of what they asked for.
* On a service site with no store, the chatbot answers from the text of the site and collects contact details from interested visitors.
* A weekly summary shows what visitors asked, including the questions the chat could not answer, so you know what to add to your site.

= How it works =

* WooCommerce: the product catalog is read from the public WooCommerce Store API, up to 2,000 products. There are no keys to create and nothing else to set up.
* Works behind bot protection too. If the service cannot read your site from outside (Cloudflare bot protection, a firewall, a security plugin, a closed Store API), the plugin reads the public products and policy pages from inside WordPress and sends them to the service: up to 500 best-selling products, refreshed twice a day.
* The catalog is read again about once a day, so new products and price changes reach the chat by themselves.
* The chat script is loaded asynchronously in the footer and does not block page rendering.
* A private page shows you the conversations, the leads and the product clicks.
* The settings page in WordPress shows your plan and how many conversations were used, with an upgrade button. If the free conversations run out, a notice on the Dashboard tells you; it can be dismissed.

= Free plan and prices =

The trial covers 14 days and up to 100 conversations, with no credit card. After the trial the chat keeps working on the free plan, up to 30 conversations a month. The Pro plan of the Nagan service raises the limit to 2,000 conversations a month. See the [current plans and prices](https://www.sound-check.co.il/ai-chatbot/en/#pricing).

= בעברית =

נגן הוא צ'אט בוט AI לחנויות ווקומרס ולאתרי עסקים. הוא לומד את המוצרים ואת דפי המדיניות של האתר ועונה לגולשים בעברית, 24/7: ממליץ על מוצר, מציג כרטיסי מוצר עם מחיר וכפתור הוספה לסל, עונה על שאלות משלוחים והחזרות ושומר לידים. 14 יום ניסיון חינם, בלי כרטיס אשראי. [מחירים לעסקים בישראל](https://www.sound-check.co.il/ai-chatbot/).

נגן עובד כמו עוזר מכירות וירטואלי מבוסס בינה מלאכותית: צ׳אט לאתר (צאט בוט) שנותן שירות לקוחות ומענה אוטומטי מסביב לשעון, ויכול להעביר לוואטסאפ של העסק כשצריך נציג אנושי. בחבילה לעסקים בישראל יש גם בוט וואטסאפ.

== External services ==

This plugin relies on the Nagan service, operated by Sound Check (sound-check.co.il). It cannot work without it.

* When an administrator presses "Start the free trial" and confirms the consent box, the plugin sends the site address, the e-mail address and, if one was entered, the phone number from the form to https://nagan-hub.mooshshay.workers.dev/api/provision. Together with them it sends a copy of what any visitor can see on the site: the site name, tagline and language, up to 200 published products (name, price, link, image link, categories, short description, SKU, stock) and the text of up to seven public pages such as shipping, returns, terms, about and contact. Drafts, private or password-protected content, hidden products, orders and customers are never sent. The service then reads the public pages of the site and its public product catalog in order to build the bot; the copy is used only when that reading fails, for example behind bot protection. Sound Check may contact the administrator about the trial.
* For a bot that was built from that copy, the plugin sends a fresh copy (up to 500 products and the same kind of pages) to https://nagan-hub.mooshshay.workers.dev/api/pack, with the bot ID and a key the service issued for this site. This happens twice a day in the background, and when an administrator presses "Send the products now" on the settings page. A bot that the service reads from outside sends nothing here.
* Once a bot is connected, the plugin loads the chat widget script from https://nagan-hub.mooshshay.workers.dev/w.js on the public pages of the site. When a visitor uses the chat, the messages the visitor writes, the address of the page they are on and a random session identifier are sent to the service so that it can answer. Details a visitor chooses to leave in the chat (for example a name and a phone number) are stored so that the site owner can get back to them.
* Once a bot is connected, the plugin asks https://nagan-hub.mooshshay.workers.dev/api/plan-sync for the plan and the number of conversations used, in order to show them on the settings page and to tell you when the free conversations run out. Only the bot ID is sent. This happens when an administrator opens the settings page, and twice a day in the background.

Nothing is sent before an administrator opens a trial or connects a bot ID.

[Terms of service](https://www.sound-check.co.il/ai-chatbot/en/terms/) | [Privacy policy](https://www.sound-check.co.il/ai-chatbot/en/privacy/)

== Installation ==

1. Install and activate the plugin.
2. Go to Settings > Nagan AI Chat.
3. Enter your e-mail, confirm the consent box and press "Start the free trial". If you already opened a trial on the Nagan site, paste your bot ID instead.

About a minute later the chat appears on the public pages of your site.

== Frequently Asked Questions ==

= Does it cost money? =

The first 14 days (up to 100 conversations) are free and need no credit card. After that the chat keeps working free of charge, up to 30 conversations a month. A paid monthly plan raises the limit to 2,000 conversations a month. See the [current plans and prices](https://www.sound-check.co.il/ai-chatbot/en/#pricing).

= Do I need an OpenAI account or an API key? =

No. The AI is part of the Nagan service. There is no key to paste and no separate bill from an AI provider.

= Which AI answers my visitors? Is it ChatGPT? =

The answers are written by Claude, the AI model made by Anthropic, running inside the Nagan service. It is not ChatGPT, and you need no account with Anthropic or OpenAI.

= What happens when the free conversations are used up? =

The chat is hidden from your visitors until the monthly count starts again, and it comes back by itself. The settings page shows how many conversations were used, and a notice on the Dashboard tells you when they run out. Upgrading to Pro brings the chat back right away.

= Is this a live chat? =

No. It is an AI chatbot that answers by itself. When a visitor asks for a person, it takes a name and a phone number or e-mail for you, or shows a WhatsApp button if your site has a WhatsApp number.

= Which sites does it work with? =

WooCommerce stores and service sites. If your site blocks automated reading (Cloudflare bot protection, a firewall, a security plugin), the plugin reads the public products and policy pages from inside WordPress instead, so the chat can still be opened. A site on a local or private address, such as localhost or a .local or .test domain, cannot open a trial: start it from the live site.

= Does it make up products or prices? =

No. Product names, prices and stock come only from your catalog, and policies come only from the pages of your site. When the answer is not there, the chat says so and offers to take the visitor's contact details.

= Which languages does the chat speak? =

It answers in the language the visitor writes in. The chat window itself (greeting, buttons and suggested questions) follows the language of your site: English, Spanish, French, German, Portuguese, Italian, Dutch, Polish, Swedish, Danish, Norwegian, Finnish, Czech, Romanian, Hungarian, Greek, Arabic, Japanese or Hebrew. A site in any other language gets the English window. Arabic and Hebrew windows are right to left.

= Will it look right with my theme? =

Yes. The chat window carries its own styles and keeps them whatever the theme does to buttons, forms and links. It was tested against the stylesheets of Storefront, OceanWP, Hello Elementor, Twenty Twenty, Twenty Twenty-One and Twenty Twenty-Five: the window came out the same on all of them, on desktop and on mobile.

= How many products can it handle? =

Up to 2,000 products per store when the service reads the catalog from outside. When the plugin sends the catalog from inside WordPress, the 500 best-selling products.

= Will it slow down my site? =

The plugin adds one script, loaded asynchronously in the footer. It does not block page rendering, and the chat itself runs on the Nagan service, not on your server.

= Where do the leads go? =

Every lead is e-mailed to the address you gave when you started the trial, and it is also listed on your private chat page together with the conversation.

= How do I remove the chat? =

Press "Remove the chat from this site" on the settings page, or deactivate the plugin.

== Screenshots ==

1. The chat recommends products from the store's own catalog, with image, price and an add-to-cart button.
2. A follow-up question is answered from the catalog: which product is the cheapest and what is on sale.
3. The settings page: start the free trial with an e-mail address, or connect an existing bot ID.
4. After connecting: your plan, the conversations used and the upgrade button, with a link to your chat page.

== Changelog ==

= 1.3.0 =
* New: the chat can be opened on sites that block automated reading (bot protection, a firewall, a security plugin, a closed Store API). The plugin reads the public products and policy pages from inside WordPress, sends them to the Nagan service and refreshes them twice a day.
* New: a clear message when the trial is started on a local or private address.
* The consent text and the External services section say exactly what is sent.
* For developers: the `nagan_asc_pack` filter changes or trims what is sent.

= 1.2.0 =
* New: the settings page shows your plan and how many conversations were used, with an upgrade button.
* New: a notice on the Dashboard and on the Plugins screen when the free conversations are used up and the chat is hidden. It can be dismissed.
* The terms and privacy links on the settings page now lead to the English pages of the service (the Hebrew pages on a Hebrew site).
* Readme: links are clickable, and three new answers in the FAQ.

= 1.1.0 =
* The phone number is now optional when you start the trial, and phone numbers from any country are accepted.
* The chat window follows the language of the site (19 languages, among them Spanish, French, German, Portuguese, Italian, Dutch, Polish, Arabic and Japanese), and the bot answers in the language the visitor writes in.
* After the 14-day trial the chat keeps working on a free plan, up to 30 conversations a month.
* New: Support and review links on the Plugins screen, and a reminder there while the chat is not connected yet. The reminder can be dismissed for good.
* New: icon, banner and screenshots on the plugin page.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.3.0 =
The chat now also opens on sites behind bot protection or a firewall.

= 1.2.0 =
See your plan and the conversations used right on the settings page, and get told when the free conversations run out.

= 1.1.0 =
The phone number is now optional, the chat window follows the language of your site, and the chat keeps working on a free plan after the trial.
