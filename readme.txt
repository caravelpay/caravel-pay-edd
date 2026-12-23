=== Caravel Pay for Easy Digital Downloads ===
Contributors: caravelpay
Tags: edd, easy digital downloads, payment gateway, crypto, usdc
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.2.8
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

EDD card to crypto payment gateway for Easy Digital Downloads: cards, Apple Pay, Google Pay & USDC, instant Polygon USDC payouts. 2% Caravel fee.

== Description ==

Caravel Pay is a high-risk card to crypto payment gateway for Easy Digital Downloads (EDD 3.x) with automatic, instant payouts to your own Polygon USDC wallet. Buyers pay on one hosted checkout by credit or debit card (Visa, Mastercard), Apple Pay, Google Pay, hosted PayPal, hosted Venmo, US Cash App, or directly in USDC, USDC.e or POL on Polygon. Independent fiat to crypto on-ramp providers convert fiat payments to USDC and each paid order settles automatically to your payout wallet: what the provider delivered, minus the flat 2% Caravel fee.

Built for lawful digital-goods and high-risk EDD stores (software, license keys, downloads, themes, plugins, hosting, digital services and other lawful verticals) allowed by our [acceptable use policy](https://caravelpay.app/acceptable-use/). Independent card providers enforce their own rules and may decline any payment, buyer or country.

* **Normally instant approval: no application or merchant account.** No Caravel account, login or dashboard. Paste your Polygon 0x wallet, save and start taking payments — normally ready at once.
* **Instant USDC payouts per order.** Each paid order settles directly to your own self-custody Polygon wallet once confirmed on-chain — no payout schedule, rolling reserve or withdrawal minimum.
* **Hosted PayPal, Venmo & Cash App plus cards.** Buyers pay with Visa, Mastercard, Apple Pay, Google Pay, hosted PayPal (US $42+, 24 EU $75+, UK $7+), hosted Venmo (US $42+), US Cash App (ex-NY $1.00+), regional routes (EU Revolut, EUR Open Banking, Interac e-Transfer) or direct USDC/USDC.e/POL.
* **No chargebacks reaching your wallet.** Final on-chain payouts; card disputes stay between buyer, bank and card provider.
* **Buyers need no crypto.** Shoppers use everyday payment methods; independent card providers may ask some buyers to confirm identity, usually only once.
* **Automatic EDD order updates.** Signed webhooks and a confirmation-page check re-fetch every checkout from the Caravel Pay API before updating any order: Complete (with payout transaction hash), On Hold / Pending (underpaid or review), or Failed (expired; late payment still completes it).
* **27 store currencies.** Price downloads in USD, EUR, GBP, CAD, AUD, NZD, SEK, NOK, DKK, CHF, PLN, CZK, HUF, RON, HKD, SGD, MXN, BRL, ZAR, ILS, INR, THB, MYR, PHP, TRY, JPY or KRW. Non-USD orders convert to US dollars at checkout with zero Caravel margin and an optional 0–5% exchange-rate buffer.
* **Flexible fee modes.** Choose who pays the fees: Seller pays everything (default), Split (buyer pays the card provider fee), or Buyer pays everything. Check local surcharging rules before passing fees to buyers.
* **Built-in Test mode.** Test end-to-end checkouts and signed webhooks (paid, underpaid, late or expired) without moving real funds or completing real orders. While enabled, only logged-in shop managers see Caravel Pay at checkout.
* **Easy switch.** If a supported card-to-crypto gateway is already set up in EDD, the settings page shows its saved Polygon wallet read-only so you can paste the same address. Nothing is copied or altered automatically.

= What it costs =

Caravel Pay charges one flat **2% Caravel fee** per order, deducted before payout. Polygon gas is included, with no setup fee, monthly fee or Caravel volume caps. Independent payment providers keep their own fee and spread first: from under 1% up to about 10% depending on the method, about 5% on average on card orders in mid-December 2026, and more on small orders. Example: $100 -> about 95 USDC arrives -> about 93 USDC to you. An estimate, not a guarantee; rates change. Full pricing details: https://caravelpay.app/pricing/

= Requirements =

* WordPress 6.2+, PHP 7.4+ and Easy Digital Downloads 3.x on HTTPS.
* A self-custody Polygon 0x wallet you control.
* Outgoing HTTPS access and `POST` allowed to `/wp-json/caravel-pay-edd/v1/webhook` in firewalls, CDNs and security plugins.

Visa, Mastercard, Apple Pay, Google Pay, PayPal, Venmo, Cash App and Easy Digital Downloads are trademarks of their respective owners.

== External services ==

This plugin connects to the Caravel Pay API (https://api.caravelpay.app) and redirects buyers to the Caravel Pay hosted checkout (https://pay.caravelpay.app) to create and confirm payments. Both are operated by Caravel Pay and are required for the gateway to process payments. Data is sent only at these moments:

* **Settings save (first connection, wallet change or contact email change), "Reconnect", or the first payment after your site address changed**: sends your site address, Polygon payout wallet, optional contact email (operational notices only, never a login), platform identifier and plugin version to `POST /v1/connect`. Caravel Pay returns a merchant ID and signing secret stored in your WordPress database.
* **Non-USD checkout estimate**: sends a signed `GET /v1/fx-quote` request containing your merchant ID and store currency code (cached locally) to show buyers an indicative US dollar total before redirect.
* **Checkout start**: sends a signed `POST /v1/checkouts` request with the generated order reference, order total, store currency, buyer email, return/cancel/webhook URLs, and any non-default fee mode, exchange-rate buffer or test flag. Buyers redirect to https://pay.caravelpay.app; card details never touch your WordPress site.
* **An order refused because of one of your store's web addresses, and "Check again"**: sends a signed `GET /v1/merchant` request (merchant ID only) to read which addresses Caravel Pay accepts for your store.
* **Webhooks and purchase confirmation page**: sends a signed `GET /v1/checkouts/{id}` request (checkout ID only) to verify payment status and payout details before changing any EDD order.

Terms of service: https://caravelpay.app/terms/
Privacy policy: https://caravelpay.app/privacy/

== Installation ==

1. Install and activate Caravel Pay for Easy Digital Downloads (requires Easy Digital Downloads 3.x).
2. Go to **Downloads > Settings > Payments > Caravel Pay**, paste your Polygon payout wallet (0x…) and click **Save Changes**. An admin notice confirms "Caravel Pay is connected".
3. Go to **Downloads > Settings > Payments > General** and enable **Caravel Pay** under Active Gateways.
4. Optional: enable **Test mode** to run a simulated checkout before taking real payments.

== Frequently Asked Questions ==

= Is this a high-risk EDD payment gateway? =

Yes — a card to crypto payment gateway for lawful Easy Digital Downloads stores (software, license keys, downloads, themes, plugins, digital services and other verticals allowed by https://caravelpay.app/acceptable-use/). Unlawful goods are prohibited; independent card providers enforce their own rules.

= Is there an application or approval wait? =

No merchant account, application or login. Saving your Polygon 0x wallet connects your EDD store, normally ready at once.

= What does Caravel Pay cost? =

One flat 2% Caravel fee per order, deducted before payout (Polygon gas included; no setup or monthly fee). The payment provider keeps its own fee first, about 5% on average on recent card orders: $100 -> about 93 USDC to you, an estimate. See "What it costs".

= Are payouts instant and are there chargebacks? =

Each paid order settles automatically as native USDC to your self-custody Polygon wallet once confirmed on-chain — no payout schedule, rolling reserve or withdrawal minimum. On-chain payouts are final; card disputes stay between the buyer, bank and card provider. Refunds are yours to send from your wallet.

= Do buyers need a crypto wallet? =

No. Shoppers pay with cards, Apple Pay, Google Pay, hosted PayPal/Venmo, US Cash App or regional routes (or directly in USDC/USDC.e/POL if they prefer). Independent card providers may ask buyers to confirm identity, usually only once.

= How do EDD orders update? =

Paid orders move to **Complete** with the Polygon payout transaction hash saved as the transaction ID and a payment note with the payout amount and explorer link. Underpaid or review checkouts move to **On Hold** (or stay Pending if On Hold is disabled) with an explanatory note. Expired checkouts move to **Failed**, and a late payment still completes the order. Order changes always come from a signed status check against the Caravel Pay API, never from the webhook body alone.

= How do I test my setup without spending money? =

Tick **Test mode** under Downloads > Settings > Payments > Caravel Pay. Only logged-in shop managers (`manage_shop_settings`) see Caravel Pay at checkout while Test mode is enabled (or enable `caravel_pay_edd_test_mode_public` on a private staging site). The hosted page shows a test panel so you can simulate paid, underpaid, late or expired webhooks; test checkouts never mark real orders complete.

= Can I change my payout wallet later? =

Yes. Paste the new Polygon 0x address in settings and save. New API keys are issued for the new wallet while previous credentials stay active for 7 days so in-flight checkouts and webhooks finish cleanly.

= How do I switch from another card to crypto EDD gateway? =

If a supported card-to-crypto gateway is already configured in EDD, the Caravel Pay settings page shows its saved wallet read-only so you can paste the same address. Both gateways can stay enabled side by side while you test.

= Why does an EDD order stay Pending after payment? =

Allow `POST` requests to `/wp-json/caravel-pay-edd/v1/webhook` in firewalls, CDNs, security plugins and page caches. Webhooks retry for up to 24 hours, and the EDD purchase confirmation page also runs a signed status check when the buyer returns.

== Screenshots ==

1. Settings under Downloads > Settings > Payments > Caravel Pay: paste your Polygon payout wallet and save.
2. Checkout: buyers choose "Card, Apple Pay or Google Pay" (you can change this label).
3. A Test mode order: the test checkout is noted "TEST — not paid" and the order is put On Hold.

== Changelog ==

= 1.2.8 =
* New: if an order is refused because your store's address is not the connected one, or has no https, a notice on the Plugins screen and the Caravel Pay settings shows both addresses, with "Reconnect" and "Check again". The payment method is hidden at that address until it is fixed; an hour after each refused order it is shown again for one try. A connected address is never hidden, and one accepted order clears it.
* New: the settings page compares the connected address with your store's address.
* Changed: www or not, or a folder in the address (a language folder, for example), no longer makes a new connection.
* Changed: a payment notification waits at most 8 seconds for Caravel Pay, so it is answered in time or sent again.
* Fixed: the Test mode notice no longer shows on the WordPress dashboard and in the post editor.
* Settings: "Some payment methods are only shown when the shop pays the fee."

= 1.2.7 =
* New: after your first paid orders, shop managers are asked for an honest review on WordPress.org, only on the Caravel Pay settings page and the EDD order screens. "Not now" waits 30 days and "Don't ask again" ends it. Nothing is sent anywhere.
* Fixed: the result of connecting your wallet and the Test mode notice are now visible on the Easy Digital Downloads screens. Easy Digital Downloads 3.7.3 hides notices from other plugins there.
* Listing: current provider fees, more payment methods and answers, and the missing screenshots.

= 1.2.6 =
* Admin notices (Easy Digital Downloads missing, Test mode on) now appear only on the Plugins screen and Easy Digital Downloads screens.

= 1.2.5 =
* If Easy Digital Downloads is not active, Caravel Pay now shows a notice in wp-admin instead of stopping admin pages with an error. Added the `Requires Plugins: easy-digital-downloads` header.
* Readme and plugin description wording; added screenshots.

= 1.2.4 =
* Native WordPress HTTP API, prepared database queries, safe redirects and direct-access guards. Checked with WordPress 7.2, PHP 7.4 and 8.3.

= 1.0.0 to 1.2.3 =
* First release, "Who pays the fees", 27 store currencies with an exchange-rate buffer, the cart cleared after payment, and Test mode.

== Upgrade Notice ==

= 1.2.8 =
Shows a notice with one-click Reconnect when your store's address no longer matches the connected one. Payments and your settings are unchanged.

= 1.2.7 =
Adds a review request that is easy to dismiss. Payments and your settings are unchanged.

= 1.2.6 =
Admin notices only on the Plugins screen and Easy Digital Downloads screens. No settings changes required.
