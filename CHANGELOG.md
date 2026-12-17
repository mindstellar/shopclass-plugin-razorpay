# Changelog

## 0.3.1

### Changed
- Tested with Shopclass 7.2.

## 0.3.0

### Changed
- Links and forms keep the visitor's language on Shopclass 7.3 and later.
- Shops use the site currency on Shopclass 7.0 and 7.1 as well.

### New
- Guests can pay and reopen their order by link on Shopclass 7.2 or later.

## 0.2.2

### Changed
- Admin pages are under Plugins → Razorpay.

## 0.2.1

### Changed
- The checks for cores older than 7.1 are removed.

## 0.2.0

### Changed
- Needs Shopclass 7.1.0 and PHP 8.2 or newer. The pay page shows the amount as orders do, such as ₹1,234.50.

## 0.1.9

### New
- Part refunds from the admin go through Razorpay on Shopclass 7.1.

## 0.1.8

### Changed
- On Shopclass 7.1 the test mode warning joins core's single payment notice.

## 0.1.7

### Fixed
- The pay page hides the Credits row for a shop order.

## 0.1.6

### Changed
- Docs: README rewritten in plain language.

## 0.1.5

### Changed
- A refund Razorpay is still processing shows as sent, not as an error, on Shopclass 7.1.
- A refused API call shows Razorpay's code, reason, source, step and field next to its message, and the whole error goes to the PHP error log.
- On Shopclass 7.0 Razorpay is offered for credit packages only when it takes the billing currency.
- Razorpay is offered for shop orders in INR whatever the billing currency; an empty Currencies setting now means INR and the billing currency.
- On Shopclass 7.0 the settings page stays reachable from the plugin list, since 7.0 has no Billing menu for plugin pages.
- On Shopclass 7.0 the daily check of pending orders is skipped instead of failing.
- In test mode Razorpay is offered with only the key id and secret; live mode still needs the webhook secret.
- The settings page moves under Billing.
- Test mode also shows at checkout for a signed-in admin on themes that pay through the API (Shopclass 7.1).
- A payment for an order already closed (failed or cancelled) is refunded at Razorpay instead of only e-mailing the admin.

## 0.1.4

### Changed
- Tests load the core container the registries now sit on.

## 0.1.3

### Changed
- The check for unanswered payments reads its orders through core's order store, oldest first.
- After paying, the buyer returns to the theme's own order page when the theme has one.
- The description and README say the plugin pays for shop orders as well as credit packages.
- The README covers install, settings, what the plugin stores and its hooks.
- The CI tests run against the core branch named by the `SHOPCLASS_CORE_REF` variable, `develop` by default.

## 0.1.2

### Fixed
- Shipped and delivered orders keep the payment link, a late payment for them is not reported as stuck, and goods orders are not told credits were added.

## 0.1.1

### Changed
- A shop order shows what was bought in Razorpay Checkout, not a credits count.

## 0.1.0

### New
- UPI, card, netbanking and wallet payments for credit packages through Razorpay Checkout; no card data on the site.
- The buyer sees the order paid as soon as Checkout closes: its signature is checked and the payment fetched from Razorpay.
- Webhook signatures are checked against the raw body before anything is acted on.
- Payments, refunds and failed attempts reported by webhook update the order; a replay credits nothing.
- A payment the site could not record is queued and fetched again; the admin is e-mailed if it still fails.
- A daily check settles pending orders Razorpay never reported and closes ones left unpaid for two days.
- Authorized payments are captured when the amount matches the order.
- The admin is e-mailed once when Razorpay took money core could not credit, such as a late payment for a closed order.
- Refunds from the admin order screen; full refunds made in Razorpay are recorded too.
- A "View payment" link on the admin order screen opens the payment in the Razorpay dashboard.
- Test and live mode with separate keys; test mode is offered only to signed-in admins.
- INR and Razorpay's international currencies, with zero- and three-decimal currencies charged in the right units.
- Translation template in `languages/razorpay.pot`.
