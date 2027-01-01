# Today's Offers

## Installation

1. Back up the application database.
2. Import `database/today-offers.sql` into the same database configured in the root `.env`. Run it before deploying the PHP changes. It requires the existing admin `permissions` table.
3. Deploy the updated project files.
4. In Roles, grant `today_offers.view` and `today_offers.manage` to the appropriate staff roles. Super admins have access automatically.

## Use

Open **Admin → Marketing → Today's Offers** and select **Create**. Enter an offer title, the product variant ID (the input suggests IDs with product names and SKUs), an offer price in INR, start and end dates, and Active status. Dates include the full start and end days in India time. An offer for today uses today's date for both fields.

One offer record is supported per variant. Edit the existing record to change its schedule or price. The offer price must be positive and below the variant's current sale price, or its regular price when no sale price is set. Inactive, expired, or no-longer-discounted offers are ignored. Products and variants must be active and in stock to appear in the offer catalogue.

The storefront's Today's offers link lists eligible products. The same scheduled price is calculated on the server for product variants, cart and checkout. Existing order totals remain unchanged. Other cart discounts may still apply under the existing discount rules.

## Verification

Check the offer page with an active offer, an expired offer and an inactive offer. Add an eligible variant to the cart and verify the unit price at checkout. Disable the offer and verify the normal variant price returns.
