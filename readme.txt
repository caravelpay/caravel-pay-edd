=== Caravel Pay for Easy Digital Downloads ===
Contributors: caravelpay
Tags: easy digital downloads, payment gateway, card to crypto, usdc, apple pay
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.2.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Accept card, Apple Pay, Google Pay and USDC in Easy Digital Downloads. Instant Polygon USDC payouts to your own wallet. 2% Caravel fee.

== Description ==

Caravel Pay is a card to crypto payment gateway for Easy Digital Downloads 3.x with automatic, instant payouts to your own Polygon USDC wallet. Buyers pay on a hosted checkout by credit or debit card (Visa, Mastercard), Apple Pay, Google Pay, or directly in USDC, USDC.e or POL on Polygon. Each paid order settles automatically to your payout wallet: what the payment provider delivered, minus the flat 2% Caravel fee.

Built for lawful digital-goods stores (software, license keys, downloads, themes, plugins, digital services and other lawful verticals) allowed by our [acceptable use policy](https://caravelpay.app/acceptable-use/). Independent card providers enforce their own rules and may decline any payment, buyer or country.

* **No merchant account or approval wait.** No Caravel account, login or dashboard. Paste your Polygon 0x wallet, save and start taking payments.
* **Instant USDC payouts per order.** Each paid order settles directly to your own self-custody Polygon wallet once confirmed on-chain — no payout schedule, rolling reserve or withdrawal minimum.
* **Buyers need no crypto.** Shoppers pay with everyday cards, Apple Pay or Google Pay; independent on-ramp providers convert the payment to USDC. The card provider may ask some buyers to verify their ID.
* **Automatic EDD order updates.** Signed webhooks and a confirmation-page check re-fetch every checkout from the Caravel Pay API before updating any order: Complete (with payout transaction hash), On Hold / Pending (underpaid or review), or Failed (expired; late payment still completes it).
* **27 store currencies.** Price your downloads in USD, EUR, GBP, CAD, AUD, NZD, SEK, NOK, DKK, CHF, PLN, CZK, HUF, RON, HKD, SGD, MXN, BRL, ZAR, ILS, INR, THB, MYR, PHP, TRY, JPY or KRW. Non-USD orders convert to US dollars at checkout with an optional 0–5% exchange-rate buffer.
* **Flexible fee modes.** Choose who pays the fees: Seller pays everything (default), Split (buyer pays the card provider fee), or Buyer pays everything. Check local surcharging rules before passing fees to buyers.
* **Built-in Test mode.** Test end-to-end checkouts and signed webhooks (paid, underpaid, late or expired) without moving real funds or completing real orders. While enabled, only logged-in shop managers see Caravel Pay at checkout.
* **Easy switch.** If a supported card-to-crypto gateway is already set up in EDD, the settings page shows its saved Polygon wallet read-only so you can paste the same address. Nothing is copied or altered automatically.

= What it costs =

Caravel Pay charges one flat **2% Caravel fee** per order, deducted before payout. Polygon gas is included, with no setup fee, monthly fee or Caravel volume caps. Card, Apple Pay and Google Pay payments go through independent fiat-to-crypto providers who keep their own fee/spread before USDC arrives. Full pricing details: https://caravelpay.app/pricing/

= Requirements =

* WordPress 6.2+, PHP 7.4+ and Easy Digital Downloads 3.x on HTTPS.
* A self-custody Polygon 0x wallet you control.
* Outgoing HTTPS access and `POST` allowed to `/wp-json/caravel-pay-edd/v1/webhook` in firewalls, CDNs and security plugins.

Visa, Mastercard, Apple Pay, Google Pay and Easy Digital Downloads are trademarks of their respective owners.

== External services ==

This plugin connects to the Caravel Pay API (https://api.caravelpay.app) and redirects buyers to the Caravel Pay hosted checkout (https://pay.caravelpay.app) to create and confirm payments. Both are operated by Caravel Pay and are required for the gateway to process payments. Data is sent only at these moments:

* **Settings save (first connection, wallet change or contact email change)**: sends your site address, Polygon payout wallet, optional contact email (operational notices only, never a login), platform identifier and plugin version to `POST /v1/connect`. Caravel Pay returns a merchant ID and signing secret stored in your WordPress database.
* **Non-USD checkout estimate**: sends a signed `GET /v1/fx-quote` request containing your merchant ID and store currency code (cached locally) to show buyers an indicative US dollar total before redirect.
* **Checkout start**: sends a signed `POST /v1/checkouts` request with the generated order reference, order total, store currency, buyer email, return/cancel/webhook URLs, and any non-default fee mode, exchange-rate buffer or test flag. Buyers redirect to https://pay.caravelpay.app; card details never touch your WordPress site.
* **Webhooks and purchase confirmation page**: sends a signed `GET /v1/checkouts/{id}` request (checkout ID only) to verify payment status and payout details before changing any EDD order.

Terms of service: https://caravelpay.app/terms/
Privacy policy: https://caravelpay.app/privacy/

== Installation ==

1. Install and activate Caravel Pay for Easy Digital Downloads (requires Easy Digital Downloads 3.x).
2. Go to **Downloads > Settings > Payments > Caravel Pay**, paste your Polygon payout wallet (0x…) and click **Save Changes**. An admin notice confirms "Caravel Pay is connected".
3. Go to **Downloads > Settings > Payments > General** and enable **Caravel Pay** under Active Gateways.
4. Optional: enable **Test mode** to run a simulated checkout before taking real payments.

== Frequently Asked Questions ==

= How do EDD orders update? =

Paid orders move to **Complete** with the Polygon payout transaction hash saved as the transaction ID and a payment note with the payout amount and explorer link. Underpaid or review checkouts move to **On Hold** (or stay Pending if On Hold is disabled) with an explanatory note. Expired checkouts move to **Failed**, and a late payment still completes the order. Order changes always come from a signed status check against the Caravel Pay API, never from the webhook body alone.

= How do I test my setup without spending money? =

Tick **Test mode** under Downloads > Settings > Payments > Caravel Pay. Only logged-in shop managers (`manage_shop_settings`) see Caravel Pay at checkout while Test mode is enabled (or enable `caravel_pay_edd_test_mode_public` on a private staging site). The hosted page shows a test panel so you can simulate paid, underpaid, late or expired webhooks; test checkouts never mark real orders complete.

= Can I change my payout wallet later? =

Yes. Paste the new Polygon 0x address in settings and save. New API keys are issued for the new wallet while previous credentials stay active for 7 days so in-flight checkouts and webhooks finish cleanly.

= Switching from another gateway? =

If a supported card-to-crypto gateway is already configured in EDD, the Caravel Pay settings page shows its saved wallet read-only so you can paste the same address. Both gateways can stay enabled side by side while you test.

== Screenshots ==

1. Settings under Downloads > Settings > Payments > Caravel Pay: paste your Polygon payout wallet and save.
2. Checkout: buyers choose "Card, Apple Pay or Google Pay" (you can change this label).
3. A Test mode order: the test checkout is noted "TEST — not paid" and the order is put On Hold.

== Changelog ==

= 1.2.5 =
* If Easy Digital Downloads is not active, Caravel Pay now shows a notice in wp-admin instead of stopping admin pages with an error. Added the `Requires Plugins: easy-digital-downloads` header.
* Readme and plugin description wording; added screenshots.

= 1.2.4 =
* Replaced bundled cURL transport with native WordPress HTTP API (`wp_remote_request()`) and `wp_parse_url()`.
* Replaced generic SQL wrapper with direct `$wpdb->prepare()` queries using WordPress identifier placeholders (`%i`) and removed unused PDO helpers.
* Switched checkout redirects to `wp_safe_redirect()` with scoped `allowed_redirect_hosts`, derived webhook candidate paths from WordPress configuration, escaped exception messages and added `ABSPATH` direct-access guards to every PHP file.
* Verified compatibility with WordPress 7.2, PHP 7.4 and PHP 8.3.

= 1.2.3 =
* Added **Test mode**: run simulated checkouts and signed test webhooks (paid, underpaid, late or expired) without moving real funds or completing real orders. Visible to shop managers only while enabled.

= 1.2.2 =
* Automatically clears the Easy Digital Downloads cart on the purchase confirmation page when an order completes or is already complete.

= 1.2.1 =
* Standardized fee wording across settings and documentation (2% Caravel fee).

= 1.2.0 =
* Added multi-currency support (27 currencies) with automatic US dollar conversion at checkout and buyer estimate notice.
* Added "Exchange-rate buffer (%)" setting (0–5%, default 0).

= 1.1.0 =
* Added "Who pays the fees" setting: Seller pays everything (default), Split: buyer pays the card fee, or Buyer pays everything.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.2.5 =
Shows a notice instead of an error in wp-admin when Easy Digital Downloads is inactive. No settings changes required.

= 1.2.4 =
Switches to native WordPress HTTP API (`wp_remote_request()`), direct prepared `$wpdb` queries, `wp_safe_redirect()`, and adds WordPress 7.2 compatibility. No settings changes required.
