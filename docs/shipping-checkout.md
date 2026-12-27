# Delivery setup

Checkout requires an active shipping method, zone and rate. The country must
match, the optional state and postal pattern must match, and the total cart
weight must be within the rate range. Product weight is read from
`product.weight` in kilograms and multiplied by quantity. Enter numeric
values such as `1.25` in product admin.

## Configure

1. Back up your database and confirm the root .env points to the intended DB.
2. Review `database/shipping-setup.sql`. Its example covers all India at INR
   50 per order, with no maximum weight. Change the fee and coverage to your
   actual policy before execution. The script creates missing shipping tables
   and inserts a separate example method, zone and rate. Existing matching
   records are left unchanged. DDL commits implicitly in MySQL.
3. Run the SQL in your database client. If your existing tables have different
   columns or constraints, review their definitions first. The script does not
   migrate existing tables.
4. Check Admin > Shipping Methods, Shipping Zones and Shipping Rates. All three
   statuses must be active (1). For India use country code IN. Leave state and
   postal pattern empty for all states/PINs, or enter the intended restrictions.
   A postal pattern can be an exact PIN or a prefix like 56*.
5. Set the rate's minimum weight to 0 and maximum to blank for an open-ended
   range, or configure your actual brackets. Add the fee and optional free
   shipping threshold. Check product weights and retry checkout.

The setup is optional if suitable active records already exist. Prefer adjusting
those records in admin. Nationwide coverage can make otherwise restricted
addresses eligible, so remove or restrict the example zone if necessary.
Specific matching zones take precedence over nationwide zones for the same
method. Separate methods can both appear.

## Troubleshooting

Run the SELECT at the end of the SQL. An empty result means there are no
linked rates. Check all three status columns, country, state, PIN pattern and
weight bounds. The PHP error log reports counts of rejected active country
rates by reason without recording the customer's address. If the SQL tables
are missing entirely, the database error will be logged by the existing
storefront error handler. Checkout still rejects unmatched rates.
