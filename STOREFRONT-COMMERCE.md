# Storefront cart and checkout

The cart and checkout use the admin catalog variants, coupons, delivery rates, tax classes, payment methods, orders, inventory history and customer profiles. Guest carts merge after sign-in. Customers can optionally save a delivery address at checkout. The original `cart`, `user` and `order` tables remain in place. The admin Cart and Cart Items screens now read the new storefront cart tables.

## Install

1. Back up the project and database. Deploy to staging first. Requirements are PHP 8.2+, 64-bit PHP, mysqli with mysqlnd, mbstring, MySQL 8 with InnoDB, and sessions. Enable PHP curl for Razorpay. Use HTTPS in production.
2. Keep your existing root `.env` and add the settings shown in `.env.example`. The archive omits the original `.env` and Git history. Protect `.env`, `database/` and `tests/` from web access. Apache denial files are included for the latter two. Configure equivalent rules on other servers.
3. From the project root run `php database/storefront-preflight.php`. Resolve reported schema conflicts before proceeding. The preflight checks tables, required columns, engines and selected unique indexes. Review any existing schema and constraints with your DBA.
4. Apply `database/storefront-commerce.sql` to the intended database using your normal MySQL migration process. It creates missing tables and leaves existing tables unchanged. It does not alter incompatible existing tables. Run `php database/storefront-preflight.php --after` afterward.
5. Configure active variants with SKU, price, stock and product weight. Weight and shipping rate ranges must use the same unit. Configure active shipping methods, zones and rates in admin. A zone's country is a two-letter code, state is an optional exact match, and postal pattern supports an exact value or a trailing `*` prefix. Blank matches all. More specific zones and then higher minimum weight take precedence for each method. Free-shipping thresholds use the discounted subtotal.
6. Set `STOREFRONT_DEFAULT_TAX_CLASS_ID` to an active tax class ID. Map exceptions in `storefront_product_tax_classes`. Set the default to `0` only when unmapped products are tax-exempt. Configure active tax rates for each destination. State-specific rates take precedence over country-wide rates and matching rates are summed. Taxes are calculated on discounted item values. Shipping tax is not calculated.
7. Configure an active offline payment method with provider `cod` or `cash_on_delivery`. For online payment, configure an active online method with provider `razorpay`, set the three Razorpay environment values, enable automatic capture in the provider dashboard and register the HTTPS `commerce-razorpay-webhook.php` endpoint for `payment.captured` or `order.paid`. Test using test-mode keys first. The server verifies the payment signature, amount, currency and captured status. See [Razorpay integration](https://razorpay.com/docs/payments/payment-gateway/web-integration/standard/integration-steps) and [webhook documentation](https://razorpay.com/docs/webhooks/orders).
8. Test product selection, guest and signed-in carts, quantity changes, coupons, delivery quotes, COD, online capture, cancellation and admin order visibility.

## Payment method availability

Checkout only offers active methods whose minimum and maximum amounts include the final total, including tax and delivery. The supported combinations are `cod` (or `cash_on_delivery`) with `offline` and `razorpay` with `online`. Other provider names need an integration before they can be offered.

If you accept cash on delivery, open Admin → Payment Methods and create or edit a method with code `cod`, provider **Cash on delivery**, mode **Offline**, minimum **1.00**, maximum blank and status **Active**. Only enable COD if your store accepts it. Keep the existing Razorpay method if needed.

For Razorpay, enable PHP curl for the web server and set `RAZORPAY_KEY_ID` and `RAZORPAY_KEY_SECRET` in the server environment or root `.env`. Set `RAZORPAY_WEBHOOK_SECRET` and configure the HTTPS webhook as described in the installation steps. Use test credentials in staging and live credentials in production. Never put secrets in client-side code or commit them.

From the project root run `php database/payment-check.php 499.00` with the actual final order total. The read-only check reports why each method is unavailable without printing credentials. CLI and web PHP can use different configurations, so verify curl and environment settings in the web server too. Reload checkout and review delivery and totals after changing methods.

## Existing installations missing shipments

If the admin Shipments page reports that the shipments table does not exist, back up the database and import `database/shipments-fix.sql` into the application database. This creates the table if it is missing and leaves any existing table and records unchanged. Reload the Shipments page afterward. The page is view-only and will be empty until shipment records are created by an authorized workflow.

For a full schema check, run `php database/storefront-preflight.php --after` from the project root. If an existing shipments table has incompatible columns, review the reported differences before changing it.

## Accounts and old carts

The storefront uses the existing `user` login. A new `customers` record and a unique link are created on first cart use. If a customer with the same email already exists, the application stops and asks the store to link the verified account. After verifying identity, insert the correct `user_id, customer_id` pair into `storefront_customer_links`. Email matching alone never links existing customer records.

Signed-in customers can import matching items from the old cart. Only a uniquely matching active variant with sufficient stock is imported. Unmatched items remain in the old cart and must be added again. Existing legacy orders remain accessible from the order list.

## Pricing and operations

- Coupons use the admin's fixed or percentage settings, date range, minimum and usage limit. A selected coupon replaces automatic discounts. Without a coupon, the highest-priority eligible unconditional discount rule applies. Rules with unrecognized conditions are skipped.
- Prices, stock, discounts, shipping, taxes and payment eligibility are recalculated on the server before order placement. A changed quote requires review. Orders and stock movements are written in one transaction.
- COD orders start pending. Verified Razorpay captures confirm the order. Stock is deducted at order placement. Cancelling an eligible pending/confirmed COD order restores stock. An online order can be cancelled automatically only before a gateway order exists. Once a gateway order exists, reconcile it with Razorpay before manually handling cancellation or stock release. Abandoned online orders need operational review.
- Refunds, payment disputes, shipment labels, automated notifications and online payment reconciliation jobs are outside this integration. Configure your operational process before going live. Do not release stock for an online order that could still receive a payment.

## Verification

Run `php tests/commerce/unit.php` for calculation and validation checks. For the integration test, create a new, empty, disposable database named `sf_test_*`, then set `SF_TEST_ALLOW_CREATE=1`, `SF_TEST_DB`, `SF_TEST_USER`, `SF_TEST_PASSWORD` and optionally `SF_TEST_HOST` and `SF_TEST_PORT` before running `php tests/commerce/integration.php`. It creates fixture tables and test orders in that database and leaves them for inspection. Remove the disposable database afterward using your normal database process.
