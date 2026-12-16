# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/).

---

## [Unreleased]

### Added

- **XO-3198** — Repair an incomplete module installation from the configuration page
  - A failed module reset or installation can leave the module installed without its admin tab and hooks, so the configuration page no longer works
  - The configuration page now detects a missing admin tab or a module without any registered hook, and shows a warning with a **Repair** button
  - Repair creates what is missing (tables, default configuration, order states, funding sources), then registers the missing admin tabs and the module hooks
  - Existing settings are kept: configuration values saved as disabled, the status and order of payment methods, and order state mappings to an order state that still exists
  - Hooks are only registered in the shops where the module has none, so hooks removed on purpose are not added again
  - As on installation, countries and currencies not supported by PayPal are removed from the module restrictions
  - Repair only runs when the installation is incomplete
  - When a step fails, the warning lists the failed steps. The Repair button stays available as long as the installation is incomplete
  - In the shops where the hooks were missing, the module is put first among the payment options
  - Default configuration is now created for every shop of a multistore, not only the first one
  - Each repair step is logged in the module logs
  - Translations added for the warning in: English, French, German, Spanish, Italian, Dutch, Polish, Portuguese
- **XO-3014** — Handle 422 MDU registration error on order creation
  - Detect `SHOP_NOT_REGISTERED_IN_MDU` error code returned by `order-api` with HTTP 422
  - Display a polite, generic message to the buyer: *"This payment method is temporarily unavailable, please choose another one."*
  - Log an explicit error message on the merchant side when the shop is not registered in the PrestaShop Checkout services
  - Persist a `PS_CHECKOUT_SHOP_NOT_REGISTERED_IN_MDU` configuration flag when the error occurs
  - Display a persistent danger alert on the module configuration page in the back-office when the flag is set
  - Translations added for the admin alert in: English, French, German, Spanish, Italian, Dutch, Polish, Portuguese
  - New `PsCheckoutException::SHOP_NOT_REGISTERED_IN_MDU` exception code (`82`)

### Fixed

- **XO-3131** — Validate the vault ID ownership before creating the PayPal order
  - The check that the vault ID belongs to the current customer now runs before any call to PayPal, instead of after the order creation
  - A vault ID that is unknown, belongs to another PayPal customer, or is sent by a guest / customer without PayPal customer ID is rejected without creating a PayPal order
- **XO-3132** — Do not expose visitor-specific data in the HTML of cacheable pages
  - Saved payment methods (vault ID and label), the PayPal order ID of the cart, the express checkout flag and the cart product count are now only injected on the checkout pages (`order`, `order-opc`)
  - Product, cart and other pages no longer leak these values to other visitors when served from a full-page cache
- **XO-3137** — Mask vault IDs in module and HTTP logs
  - HTTP request and response bodies are now scrubbed by `SensitiveDataProcessor` (they were logged as raw JSON strings)
  - `vault_id`, `vaultId`, `customer_id`, the `id` / `customer.id` of a `vault` node and `attributes.customer.id` are masked, keeping the last 4 characters
  - The token segment of payment-token URLs (module `payment-token/<merchant>/<id>` route and PayPal `/v3/vault/payment-tokens/<id>` / `setup-tokens/<id>` links) is masked in every logged string, including the `links[].href` of the `vault` node of capture and order responses
  - The PayPal `id_token` of the identity response is redacted
  - Exceptions logged in a context are normalized by the processor so their messages (and the `previous` chain) get the same masking, e.g. a Guzzle connection error that embeds the payment-token URL
  - The `resource` / `resourceId` of `VAULT.PAYMENT-TOKEN.*` webhooks and the rejected `details[].value` of a PayPal validation error on a payment identifier are masked, including inside the truncated body of a Guzzle error message
- **XO-3174** — Use the card 3D Secure result again when validating a payment (regression since v5.3.2)
  - `PayPalOrderResponse::getAuthenticationResult()` always returned `null`, so the 3D Secure decision was always "no decision"
  - With `SCA_ALWAYS`, every card payment was rejected, even after a successful 3D Secure
  - With `SCA_WHEN_REQUIRED`, payments with a failed (`NO` liability shift + `N`/`R`) 3D Secure are rejected again, and `UNKNOWN` results ask the customer to retry
  - The `3DS_NOT_REQUIRED` tag is only added again to orders that really had no 3D Secure. Orders saved since v5.3.2 with `SCA_WHEN_REQUIRED` keep a wrong tag
  - Log a warning when a `CHECKOUT.ORDER.APPROVED` webhook does not capture because the order validation failed
  - Log a warning in the `payment` front controller when the order is not captured after the 3D Secure step (failed 3D Secure, no 3D Secure result with `SCA_ALWAYS`, retry without a `payer-action` link)
- **XO-3156** — Do not charge a customer twice for one cart
  - A `CHECKOUT.ORDER.APPROVED` webhook no longer captures a PayPal order when the cart already has a PrestaShop order. A warning is logged with the PayPal order ID and the cart ID
  - It still captures when that order was created by the module before the buyer approved and is still in the "waiting for payment" state, so such an order does not stay unpaid
  - No new PayPal order is created for a cart that already has a PrestaShop order, or whose previous PayPal order is paid at PayPal (for example after a capture that timed out on the module side). A previous order with a declined or failed capture does not block a new payment
  - In that last case the capture PayPal reports is applied as after a normal capture (local PayPal order, capture, PrestaShop order), and the customer sees: *"Your payment for this cart was already received. Please check your order confirmation email before paying again."*
  - Express checkout from the product page: a paid cart is refused before the product is added, so the cart keeps what was paid
  - A previous PayPal order cancelled on the shop side is still read from PayPal before a new one is created: a cancel request does not prove that PayPal did not capture it
  - New `PsCheckoutException::CART_ALREADY_PAID` exception code (`84`)
- **XO-3161** — Hide the Express Checkout and Pay Later buttons when guest checkout is disabled (regression from v7.4.4.1)
  - With `PS_GUEST_CHECKOUT_ENABLED` off, the buttons were shown on the product page, the cart page and the checkout personal-information step, but `/ExpressCheckout` refused the payment with a 403 after the PayPal approval
  - The six `ps_checkout*Enabled` front-office flags for these buttons are now `false`, and the `buttons` SDK component is no longer loaded for them on the cart and product pages
  - Display and server check now use the same rule: `PayPalExpressCheckoutConfiguration::isButtonEnabled()`
  - Payment methods on the payment step are not affected
- Integration tests: create a fresh `test_prestashop` database automatically before each run (`make create-test-db`)
- Integration tests: add `stderr="true"` to `phpunit-integration.xml` to prevent "headers already sent" errors caused by PHPUnit output conflicting with PHP session start
- **XO-3255** — A back-office partial refund is no longer blocked by shipping tracking when the order contains a deleted product
  - Every partial refund updates the order carrier, which rebuilds the PayPal shipping tracking. A product deleted from the catalog (or an order line not linked to a product) made the tracking payload builder throw a `TypeError`, so the refund was aborted before the credit slip was created
  - Tracking items of a product that cannot be loaded are now sent without `url` and `image_url` (based on community PR #1585)
  - Their `sku` is taken from the order line (`product_reference`, the reference sent when the PayPal order was created): the catalog reference is empty once the product is deleted, and an item without `sku` made the tracking API answer 422
  - The tracking hooks (`actionObjectOrderCarrierUpdateAfter`, `actionGetOrderShipments`), `AddTrackingAction` and `ShipmentProcessor` now catch every `\Throwable`, so a tracking failure is logged (and saved as `PROCESSING_FAILED`) and never stops the back-office action
