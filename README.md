# Caravel Pay for Easy Digital Downloads

- Docs: <https://caravelpay.app/docs/integrations#edd>
- Download and checksums: <https://caravelpay.app/plugins/#edd>
- Status: beta. It passes our tests against a stand-in of the platform and has not yet run on a production install. Tell us if anything looks off.
- Questions: [hello@caravelpay.app](mailto:hello@caravelpay.app)

A payment gateway for **Easy Digital Downloads 3.x** (WordPress 6.2+, PHP 7.4+). Buyers pay by card, Apple Pay, Google Pay or USDC on the hosted checkout. Each payment goes to your own Polygon wallet, minus the 2% Caravel fee, in the token the buyer paid with (card payments arrive as USDC).

## Install

1. Download `caravel-pay-edd.zip`.
2. In WordPress, go to **Plugins › Add New Plugin › Upload Plugin**, choose the zip and click **Install Now**. Then click **Activate**.
3. Go to **Downloads › Settings › Payments › Caravel Pay**, paste your **Payout wallet (Polygon)** and click **Save Changes**. A notice confirms *Caravel Pay is connected as mch_…*.
4. Under **Downloads › Settings › Payments › General**, tick **Caravel Pay** in **Active Gateways**.

Easy Digital Downloads must be active. From version 1.2.5, if it is not, the plugin only shows a notice in wp-admin (*needs Easy Digital Downloads 3.x*) and does nothing else; WordPress 6.5+ also lists Easy Digital Downloads as a required plugin.

Requirements: a store currency Caravel Pay supports (**US dollars**, or EUR, GBP, CAD, AUD, SEK, NOK, DKK, CHF, PLN, CZK, JPY and more: those orders are converted to US dollars when the buyer pays), and a site served over **HTTPS**. Also allow `POST` requests to `/wp-json/caravel-pay-edd/v1/webhook`: check your security plugin, firewall or page cache.

## How orders update

At checkout the buyer chooses Caravel Pay. EDD creates a **Pending** order and the buyer is sent to the hosted checkout. When Caravel Pay sends a webhook, the plugin verifies it and **re-fetches the checkout** from the API before changing the order:

| Checkout | EDD order |
|---|---|
| `paid` | **Complete**. The transaction id is the payout tx hash, and a note gives the payout and an explorer link |
| `underpaid` | **On Hold** (Pending if your EDD has no On Hold status), with a note showing how much arrived |
| `review` | **On Hold** / Pending, with a note |
| `expired` | **Failed**, with a note. A payment found later still completes the order |

The confirmation page also checks a pending order with one signed request, so the buyer sees *Complete* even before the webhook arrives. Gateway problems are written to **Downloads › Tools › Logs** (payment errors, and the debug log when enabled).

## Test mode

From version 1.2.3: turn on **Test mode** to create test checkouts with no real payment. The payment page shows a test panel instead of payment options (pay in full, pay part, pay after expiry, let it expire), and the same signed webhooks arrive, marked as test. A test checkout never marks an order or invoice paid: it is noted "TEST — not paid". While test mode is on, only shop managers (manage_shop_settings) see Caravel Pay at checkout; the filter caravel_pay_edd_test_mode_public can open it on a staging site. Turn it off before taking real payments. See https://caravelpay.app/docs/test-mode

## Switching from PayGate

PayGate's EDD gateway can stay active while you switch. If it is configured, the Caravel Pay settings show the Polygon wallet it pays out to, so you can paste the same one. Nothing is copied or changed automatically. Try it with Test mode on (see Test mode above), then with a small real order ($45 or more by card, since some payment options are hidden below that, or $1 from a crypto wallet), then untick PayGate under Active Gateways.

There is no "fees tolerance" setting. A short payment is reported as `underpaid` and the order is held, never completed.

## Notes

- **Changing your wallet:** paste the new one and save. New keys are created for it. Checkouts already started finish on the old wallet, and their webhooks still verify for 7 days.
- **Who pays the fees:** the **Who pays the fees** setting under Downloads › Settings › Payments › Caravel Pay. *Seller pays everything* (default): your buyer pays the order total and both fees come off what you receive. *Split: buyer pays the card fee*: the card provider adds its fee to your buyer's total and you pay the 2% Caravel fee. *Buyer pays everything*: the 2% Caravel fee is added to your buyer's total as well, so you receive the full order total. Buyers see a line about it before they pay. Card surcharges are restricted in some countries (for example on consumer cards in the EU and the UK): check your local rules first.
- **Staging:** the `caravel_pay_edd_gateway_config` filter (or a `CARAVEL_PAY_API_BASE` constant) sets another API host.
- **Data:** the plugin keeps its credentials and checkout state in `{prefix}caravelpay_edd_*` tables.

- **Address check (1.2.8):** `includes/class-address-check.php`. The kit's `startPayment()` returns `refused` (code, param, whether Caravel Pay itself refused) and `process_purchase()` hands it over. On an `invalid_url` the plugin first reads Caravel Pay's own list of accepted addresses (`GET /v1/merchant`, once per refused order), because the address stored in this store changes too when a move rewrites the whole database. An address that is not on it is kept per address (`caravel_pay_edd_address`, at most five, only while there is one), hides the method there for one hour through `edd_enabled_payment_gateways_before_sort` (then one buyer can try again; refused again, another hour), and shows the notice on the Plugins screen and our settings page only. One checkout created there, "Check again" (the same list) or a new connection clears it. An order on an address without https is refused before it is sent, with the same result. A connected address is never hidden, whatever is stored. The kit now compares sites as Caravel Pay does (domain with or without www, any path), so a language folder makes no new connection.
- **Review request (1.2.7):** `includes/class-review-prompt.php` counts paid orders locally (`caravel_pay_edd_paid_orders`, autoload off; refunds, test orders and orders completed by hand don't count) and asks shop managers for an honest review after 3 paid orders and 3 days, or 5 paid orders: only on the Caravel Pay settings, the EDD orders list and an order paid with Caravel Pay. Looking stores nothing; "Not now" and the × wait 30 days (twice at most), the review link and "Don't ask again" end it. No remote call.

## Download

- [Latest release](https://github.com/caravelpay/caravel-pay-edd/releases/latest): `caravel-pay-edd.zip`, with `SHA256SUMS`.
- The same file is at <https://caravelpay.app/plugins/#edd>, and its checksum is in <https://caravelpay.app/download/SHA256SUMS>.

## Docs and support

- Guide: <https://caravelpay.app/docs/integrations#edd>
- API reference: <https://caravelpay.app/docs/>
- Questions and bug reports: [hello@caravelpay.app](mailto:hello@caravelpay.app), or open an issue here.

## Licence

GPL-2.0-or-later. See `license.txt`.
