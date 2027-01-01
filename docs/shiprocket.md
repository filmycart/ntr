# Shiprocket integration

Domestic Indian forward shipments are managed from Admin > Shiprocket fulfilment.
Use Account, documents and tracking tools on that page for the additional
operations from the supplied Postman collection. The sanitized collection is in
integrations/shiprocket/shiprocket.postman_collection.json.

## Setup

1. Back up the application and database. Import database/shiprocket.sql into
   the same MySQL database as the storefront. The table maps local orders to
   Shiprocket IDs. The existing storefront schema and shipping/payment setup
   must already be installed.
2. Configure the root .env with your database and Razorpay settings as needed.
   Create a dedicated Shiprocket API user and activate a pickup location.
3. Set SHIPROCKET_EMAIL and SHIPROCKET_PASSWORD to the API user's credentials.
   Set SHIPROCKET_PICKUP_LOCATION to the exact pickup nickname and
   SHIPROCKET_PICKUP_PIN to its six-digit PIN. Set SHIPROCKET_ENABLED=1.
   Tokens are obtained server-side and held in memory for the request.
4. Install PHP extensions mysqli with mysqlnd, curl and mbstring. Allow
   outbound HTTPS to apiv2.shiprocket.in. Keep .env out of source control and
   deny web access to it. The delivered .env contains placeholders.
5. Optionally set SHIPROCKET_LENGTH_CM, SHIPROCKET_BREADTH_CM,
   SHIPROCKET_HEIGHT_CM and SHIPROCKET_WEIGHT_KG as admin form defaults.
   Enter actual packed parcel dimensions and weight for each shipment.

## Fulfilment

An admin with orders.manage permission or the super_admin role can open
admin/shiprocket.php. Confirm the local order first. Online orders require a
captured payment. COD requires the configured COD provider. Create the
Shiprocket order, load couriers, select one and assign the AWB. Assignment
can debit the Shiprocket wallet. Request pickup after checking the remote
queue, supplying the e-way bill number when applicable. Refresh status to
update the customer order page. Tracking refresh is manual.

The tools page provides account pickup locations, wallet balance, remote order
listing, order and shipment details, both tracking methods, labels, invoices
and manifests. Document URLs are returned by Shiprocket and may expire.
Manifest generation requires an assigned AWB and pickup request.

Remote cancellation is limited to new unassigned orders. It does not cancel
the local order, restore inventory or issue a refund. Local cancellation is
blocked while a Shiprocket mapping exists. Review the remote and local state
with the store's payment and inventory processes before correcting a mapping.
A timeout may leave a pending operation. Inspect Shiprocket before retrying.
Never remove a mapping while a request is in flight.

## Checkout

Local shipping methods and rates determine the customer charge. Set
SHIPROCKET_LIVE_CHECKOUT=1 to also check courier eligibility for the address,
cart weight and payment type. This can delay checkout and removes options if
the API is unavailable. Eligibility is cached in the customer session for
60 seconds. Set SHIPROCKET_PACKAGING_KG to the additional packed weight for live checks.
Leave the flag at 0 until
your pickup and parcel configuration has been tested.

The authenticated calculate-shipping.php endpoint accepts POST with the
checkout CSRF token and uses the saved checkout address and server-side cart.

## Postman

Import the collection from integrations/shiprocket. Set apiEmail and
apiPassword locally, run Generate token, then run read operations. Set
enableWrites=true only for a deliberate live write. Creating orders,
assigning couriers, requesting pickup and cancelling orders can affect your
Shiprocket account. Clear credentials and tokens before sharing a collection.

API reference https://apidocs.shiprocket.in/
