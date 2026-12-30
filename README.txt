=== morkva Payment Gateway for Plata by Mono ===
Contributors: bandido, dpmine
Tags: monobank, plata by mono, payment gateway, acquiring, ukraine
Requires at least: 5.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.7.0
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Accept card payments via Plata by Mono (monobank) in WooCommerce: block checkout, holds, refunds from the order, subscriptions, National Cashback.

== Description ==

Accept card payments on your WooCommerce store through Plata by Mono, the internet acquiring of monobank. The order status updates on its own, and holds and refunds are handled right from the order page.

On the bank's payment page buyers can also pay with Apple Pay and Google Pay. monobank turns these options on or off for your store; the plugin does not change them.

[&raquo; Pro version](https://morkva.co.ua/shop/woocommerce-plata-by-mono-extended-pro/?utm_source=wporg&utm_medium=referral&utm_campaign=readme)

https://www.youtube.com/watch?v=nBNLgDvOBQc

= 👉 Why stores choose it =

* Works with both the block checkout and the classic (shortcode) checkout, and with High-Performance Order Storage (HPOS).
* The payment status comes from the bank on its own (callback), and you choose which order status a paid order gets.
* Refunds from the WooCommerce order page, full or partial. A refund made in the monobank cabinet is noted on the order too.
* Holds: confirm or cancel the held amount by hand, or let the plugin do it when the order status changes.
* Recurring payments with Subscriptions for WooCommerce by WP Swings.
* National Cashback: if your store takes part in the programme, the plugin sends the product data it needs.
* Test mode for everyone or for administrators only, so buyers never see your test payments.
* Support in Ukrainian from the developers of the plugin.

= 🛒 What the store gets =

* Payment status check from the order page, in one click.
* Payment details on the order page: invoice, amount, status, hold and refunds.
* Your own payment purpose template.
* The Plata by Mono logo for a light or dark background, your own logo, or none.
* A debug log of requests and bank answers. Card tokens, emails and phone numbers are masked; entries are deleted after 7 days.

= ⭐ Free or Pro =

The free version takes card payments with holds, refunds and WP Swings subscriptions.

Pro adds:

* monobank Pay in Parts (Оплата частинами) as a separate payment method, with the number of parts and the order amount limits;
* prepayment as a separate payment method: a fixed amount or a percentage now, the rest on delivery;
* recurring payments with WooCommerce Subscriptions by Automattic, including a card change from My Account;
* product codes and taxes for the built-in PRRO (cash register) of Plata by Mono;
* automatic cancellation of the unpaid invoice by order status;
* a postpaid receipt with morkva Checkbox Pro for prepaid orders;
* priority support by email, chat and Telegram.

[&raquo; Pro version](https://morkva.co.ua/shop/woocommerce-plata-by-mono-extended-pro/?utm_source=wporg&utm_medium=referral&utm_campaign=readme)

= 👉 How to connect the acquiring =

1. Open a sole proprietor (FOP) account at monobank.
2. In the [monobank web cabinet](https://web.monobank.ua/), turn on online payments for your website. A step-by-step wizard will guide you.
3. The wizard offers the official monobank plugin. Install the morkva plugin instead.
4. The cabinet creates an API token for you. Enter it in the plugin settings.
5. monobank support has to activate your store. Make sure the website shows the Plata by Mono logo, a page with payment and delivery terms, and your contact details; the bank may ask for more. If you fix everything quickly, activation usually takes minutes.
6. Done, you can accept payments.

= 👉 Test mode =

There are two test modes: for everyone, or only for logged-in administrators. In the second mode you test payments while buyers keep paying as usual.

Get a test API token at [api.monobank.ua](https://api.monobank.ua/).

= 🛠️ For developers =

Filters `mrkv_mono_plata_body_args`, `mrkv_mono_plata_header_args` and `mrkv_mono_plata_callback` change the request to the bank and the callback handling. [Documentation](https://docs.morkva.co.ua/uk/plugins/plata-by-mono-extended-fil-tri)

= 🔗 External services =

This plugin connects to the following services.

**monobank (Plata by Mono)**, `api.monobank.ua`. Used to create an invoice when the buyer places an order, to check the payment status, to confirm or cancel a hold, and to make a refund. Sent: the API token of your store, the order amount and currency, the products (name, price, quantity, code, barcode, image link), the payment purpose, the buyer's email (for the bank receipt), and the links for the return and the callback. [Terms](https://www.monobank.ua/terms), [Plata by Mono](https://www.monobank.ua/acquiring).

**morkva**, `morkva.co.ua`. On the plugin settings page the plugin loads the list of other morkva plugins for the sidebar. No data about your store or buyers is sent; the answer is cached. [Terms of use](https://morkva.co.ua/publichna-oferta/), [Privacy policy](https://morkva.co.ua/privacy-policy/).

Need help or a feature? support@morkva.co.ua

== Frequently Asked Questions ==

= The order status does not change after payment =

The bank sends the result to your website (callback). If it did not arrive, press "Check status" in the Plata by Mono block of the order. Turn on the debug log in the gateway settings to see what the bank answered.

= The buyer is not returned to the thank you page =

The plugin sends the return link with every payment, but monobank uses it only when it is turned on for your store. After the acquiring is activated, ask monobank support to turn on the redirect to your website.

= Can I accept USD or EUR? =

The plugin sends the order currency. The bank charges the buyer in hryvnias at its own rate.

= How do I test payments without bothering buyers? =

Turn on the test mode "for administrators only" and enter a test API token. Administrators pay in test mode, buyers pay as usual.

= Does it work with WooCommerce Subscriptions? =

The free version works with Subscriptions for WooCommerce by WP Swings. WooCommerce Subscriptions by Automattic is supported in Pro.

= Does it work with the block checkout? =

Yes, with both the block checkout and the classic checkout.

== Screenshots ==

1. Checkout block: Plata by Mono with its logo among the payment methods. The classic checkout is supported too.
2. Paid order: the Plata by mono box with the card, payment method, approval code, RRN, fee and invoice ID.
3. Payment on hold: finalize the full amount or less, or cancel the hold, right from the order.
4. Refund through Plata by Mono from the order screen, full or partial.
5. Settings: payment purpose template, API token and the order status after payment.
6. Settings: test mode, holds and the Plata by Mono logo at checkout.
7. The monobank web cabinet, where you start the activation of payments on your website.

== Changelog ==

= 1.7.0 =
* [ui] один блок «Plata by mono» на замовленні: дані оплати, кнопка «Перевірити статус» і холд разом
* [ui] логотип Plata на чекауті: один вибір, висота 24 px і прев'ю
* [ui] оновили шапку й сайдбар налаштувань
* [ui] тестовий режим і холди на своїх місцях, унизу довідка про повернення на сайт, колбек і журнал
* [ux] «Налаштування» на сторінці «Плагіни» замість пункту в головному меню
* [fix] спосіб оплати, увімкнений кнопкою «Увімкнути», більше не без назви на чекауті
* [fix] прострочений холд monobank переводить замовлення в «Невдале» з нотаткою
* [fix] завершення холду кнопкою ставить статус із налаштувань і записує списану суму
* [fix] прибрали російський переклад
* [fix] виправили збереження картки для регулярних платежів WP Swings, якщо monobank надсилає її після оплати
* [fix] вебхук підписки перевіряє рахунок і статус платежу та запобігає повторному списанню
* [fix] повертаємо HTTP 503, якщо monobank не відповідає на перевірку платежу
* [dev] оновили опис плагіна

= 1.6.20 =
* [new] додали позначку в замовленні на повернення
* [fix] виправили обробку повідомлення банку
* [fix] виправили регулярні платежі WP Swings

= 1.6.19 =
* [fix] виправили «Перевірка статусу» в замовленнях з «Оплатою частинами»
* [fix] виправили повернення коштів за оплачене замовлення
* [fix] виправили автопродовження підписок
* [fix] виправили зарахування оплати

= 1.6.18 =
* [dev] перевірили сумісність з WordPress 7.2

= 1.6.17 =
* [new] додали результат запиту на повернення у лог

= 1.6.16 =
* [new] додали відпрацювання створення замовлення при невдалій спробі оплати
* [fix] виправили алгоритм повернення коштів
* [fix] оновили доступи відправцювання запитів

= 1.6.15 =
* [fix] оновили обробку помилкового запиту до plata

= 1.6.14 =
* [new] оновили plata сайдбар замовлення

= 1.6.13 =
* [new] додали Requires Plugins: woocommerce
* [new] оновили перевірку наявності woocommerce

= 1.6.12 =
* [ui] змінили опис холдування

= 1.6.11 =
* [fix] виправили помилку оформлення замовлення, якщо не вказано email

= 1.6.10 =
* [fix] виправили верифікацію платежу

= 1.6.9 =
* [new] оптимізували запити отримання даних
* [new] оптимізували налаштування

= 1.6.8 =
* [fix] прибрали з дебаг-логу токени карток, email та телефони покупців
* [fix] полагодили автоматичне видалення старих лог-файлів, термін зберігання — 7 днів
* [fix] прибрали з плагіна порожній файл debug.log
* [new] додали в налаштування шлюзу перемикач дебаг-логу

= 1.6.7 =
* [new] змінили метод оновлення статусу замовлення при успішній оплаті
* [fix] виправили перевірку статусу оплати

= 1.6.6 =
* [new] видалили активацію сессії

= 1.6.5 =
* [fix] виправлення помилки введення доставки у запит

= 1.6.4 =
* [fix] виправили додавання ціни доставки

= 1.6.3 =
* [new] збільшили термін очищення логу

= 1.6.2 =
* [new] додали збереження логу запитів та callback від Plata
* [new] додали скасування холду при зміні статусу

= 1.6.1 =
* [new] додали налаштування "призначення платежу"
* [new] переробили алгортм додавання знижок та надбавок
* WP 7.0 - сумісний

= 1.5.5 =
* [fix] виправили активацію методу оплати передоплата при встановлені

= 1.5.4 =
* [fix] виправили помилку при поверненні замовлення і повторного замовлення в межах підписки (фактичне повернення коштів в банк поки не передається, лише системна функція WooCommerce, WooSubscriptions)

= 1.5.3 =
* [new] розширили тестовий режим "Тільки для адмінів" 

= 1.5.2 =
* [fix] виправили помилку холдування платежу

= 1.5.1 =
* [ui] зміни в налаштуваннях

= 1.5.0 =
* [new] Додали логотип Mono Plata на сторінці активації методів оплати
* [new] Змінили UI налаштувань
* [fix] виправили вивід зображення на сторінці оформлення

= 1.4.0 =
* [new] прибрали функціонал Mono Checkout. Plata більше не підтримує даний функціонал
* [fix] виправили холдування платежів

= 1.3.4 =
* [fix] змінили метод отримання замовлення по номеру

= 1.3.3 =
* [new] змінили метод отримання зображення товару для запиту Plata

= 1.3.2 =
* [new] змінили UI налаштувань
* [new] змінили повідомлення про зміну статусу замовлення

= 1.3.1 =
* [fix] виправили помилку холдування

= 1.3.0 =
* [new] додали підтримку програми "Національний кешбек"

= 1.2.2 =
* WP 6.9 - сумісний

= 1.2.1 =
* [fix] виправили суму списання підписки при наявності простого товару

= 1.2.0 =
* [new] додали підтримку Subscriptions For WooCommerce від WP Swings

= 1.1.9 =
* [fix] виправили повернення даних Mono Checkout

= 1.1.8 =
* [dev] оновили отримання callback

= 1.1.7 =
* [fix] оновили переклад UI
* [fix] змінили метод отримання оплат на сторінці чекаут ( $wc_gateways = WC()->payment_gateways();)

= 1.1.6 =
* [dev] додали фільтри mrkv_mono_plata_body_args, mrkv_mono_plata_header_args, mrkv_mono_plata_callback в документації https://docs.morkva.co.ua/uk/plugins/plata-by-mono-extended-fil-tri

= 1.1.5 =
* [new] додали передачу стандартного поля barcode (штрихкод) для участі в програмі Національний Кешбек

= 1.1.4 =
* [new] додали валідацію номера телефону ОЧ та Mono Checkout

= 1.1.3 =
* WP 6.8 - сумісний
* WooCommerce 9.8 - сумісний

= 1.1.2 =
* [fix] виправили посилання на ПРО-версію плагіна 

= 1.1.1 =
* [fix] виправили запис transaction_id
* [dev] fix for WP 6.7 _load_textdomain_just_in_time

= 1.1.0 =
* [new] додали автоматичну фіналізацію холдування

= 1.0.11 =
* [new] зробили доставку окремим товаром

= 1.0.10 =
* [new] виправили переклад

= 1.0.9 =
* [new] виправили оплату

= 1.0.8 =
* [new] додали функцію Hold

= 1.0.7 =
* [fix] виправили вивід зображення методу оплати

= 1.0.6 =
* [new] додали перевірку назви товару Mono Checkout 

= 1.0.5 =
* [fix] виправили помилку оновлення статуса замовлення

= 1.0.4 =
* WP 6.7 - сумісний
* WooCommerce 9.4 - сумісний

= 1.0.3 =
* [fix] виправили redirect URL Mono Checkout

= 1.0.2 =
* [fix] додали перевірку email Mono Checkout

= 1.0.1 =
* [fix] виправили версії

= 1.0.0 =
* [new] розширили функціонал Mono Checkout

= 0.9.3 =
* [new] виправили переклад

= 0.9.2 =
* [new] виправили опис

= 0.9.1 =
* [new] додали піддтримку знижок на замовлення

= 0.9.0 =
* [new] додали перевірку статусу оплати до замовлення

= 0.8.4 =
* [fix] виправили суму кошику Mono Checkout

= 0.8.3 =
* [fix] оптимізували отримання посилання на сторінку Thank You

= 0.8.2 =
* [new] додали налаштування статусу замовлення після оплати

= 0.8.1 =
* [fix] виправили збереження invoice_id

= 0.8.0 =
* [new] додали підтримку Checkout Blocks
* [new] WordPress tested 6.6

= 0.7.10 =
* [hotfix] виправили помилку зображення методу

= 0.7.9 =
* [hotfix] виправили отримання web url

= 0.7.8 =
* [hotfix] виправили шрифт Mono Checkout

= 0.7.7 =
* [hotfix] виправили вивід зображення методу

= 0.7.6 =
* [hotfix] виправили Mono Checkout

= 0.7.5 =
* [hotfix] виправили зміну кольору кнопки для Mono Checkout

= 0.7.4 =
* WooCommerce 8.8 - сумісний
* WP 6.5 - сумісний

= 0.7.3 =
* [hotfix] виправили суму кошика для Mono Checkout

= 0.7.2 =
* [hotfix] виправили суму замовлення для Mono Checkout

= 0.7.1 =
* [hotfix] додали збереження billing phone для Mono Checkout
* [new] WordPress tested 6.5
* [new] WooCommerce tested 8.8

= 0.7.0 =
* [new] додали запис додаткових полів параметрів ЕПЗ

= 0.6.1 =
* [hotfix]  виправили disabled кнопки monocheckout

= 0.6.0 =
* [new] змінили назву на morkva Plata
* [new] змінили логотип на новий
* [new] додали зміну розміру логотипу Checkout
* [new] додали зміну розміру кнопки Mono Checkout

= 0.5.3 =
* [new] виправили стилі налаштувань

= 0.5.2 =
* [new] додали запис міста та області

= 0.5.1 =
* [new] додали підтримку плагіна Product Bundles

= 0.5.0 =
* [new] додали функціонал Mono Checkout

= 0.4.1 =
* [new] додали інформацію ПРО-версії

= 0.4.0 =
* [new] додали тестовий режим
* перевірили сумісність з WordPress 6.4

= 0.3.2 =
* [fix] виправили сумістність HPOS

= 0.3.1 =
* [fix] виправили виклик властивостей товарів
* [fix] виправили помилку у ціні товарів у запиті 

= 0.3.0 =
* [new] додали підтримку High-Performance Order Storage (HPOS)

= 0.2.2 =
* змінили параметр x-cms
* допрацювання UI

= 0.2.0 =
* [new] перевірено сумісність з WordPress 6.3

= 0.2.0 =
* [fixed] поправили обробку callback

= 0.1.1 =
* [fixed] поправили розмір дефолтного зображення монобанку
* перевірили сумісність з WooCommerce 7.8

= 0.1.0 =
* [fixed] поправили callback, тепер він працює на сторінці thank you
* [new] додали підтримку USD, EUR (банк все рівно проведе конвертацію у гривні за своїм курсом)
* [new] одали можливість додати іконку до назви оплаты
* [new] замінити тип поля Description
* [new] додали поле code до схеми товару

= 0.0.1 =
* реліз плагіна