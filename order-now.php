<?php

require_once __DIR__ . '/site_connection.php';
require_once __DIR__ . '/includes/commerce/razorpay.php';

if (!sfUserId()) {
    sfRedirect('login_cart.php');
}

$sfForm = [];
$sfQuoteData = null;
$sfCheckout = $_SESSION['sf_checkout'] ?? null;
$sfError = null;
$sfAddresses = [];

try {
    if (sfGuestKey()) {
        sfAdoptGuest($conn);
    }

    $sfCartData = sfCart($conn);

    if (!$sfCartData || !sfLines($conn, (string) $sfCartData['id'])) {
        sfRedirect('shoping-cart.php');
    }

    $sfUser = sfOne(
        $conn,
        'SELECT * FROM `user` WHERE id=?',
        [sfUserId()]
    );

    if (!$sfUser) {
        sfRedirect('login_home.php');
    }

    $sfCid = sfCustomer($conn);

    if ($sfCid) {
        $sfAddresses = sfRows(
            $conn,
            'SELECT * FROM customer_addresses WHERE customer_id=? ORDER BY id DESC',
            [$sfCid]
        );
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        sfCheckCsrf($_POST['csrf'] ?? null);

        $sfAction = $_POST['action'] ?? '';

        if ($sfAction === 'quote') {
            $sfForm = $_POST;
            $sfAddress = sfAddress($_POST);
            $sfQ = sfQuote($conn, $sfCartData, $sfAddress);

            $_SESSION['sf_checkout'] = [
                'address'      => $sfAddress,
                'rate_id'      => $sfQ['shipping'][0]['id'],
                'hash'         => sfQuoteHash($sfCartData, $sfAddress, $sfQ),
                'token'        => bin2hex(random_bytes(32)),
                'save_address' => isset($_POST['save_address']),
            ];

            sfRedirect('order-now.php?review=1');

        } elseif ($sfAction === 'delivery' && is_array($sfCheckout)) {
            if (
                !is_string($_POST['quote_token'] ?? null) ||
                !hash_equals(
                    $sfCheckout['token'] ?? '',
                    $_POST['quote_token']
                )
            ) {
                throw new SfError('Please review checkout again.');
            }

            $sfQ = sfQuote($conn, $sfCartData, $sfCheckout['address']);
            $sfRate = sfId($_POST['rate_id'] ?? '');

            if (!in_array($sfRate, array_column($sfQ['shipping'], 'id'), true)) {
                throw new SfError('Delivery method is unavailable.');
            }

            $_SESSION['sf_checkout']['token'] = bin2hex(random_bytes(32));
            $_SESSION['sf_checkout']['rate_id'] = $sfRate;
            $_SESSION['sf_checkout']['hash'] = sfQuoteHash(
                $sfCartData,
                $sfCheckout['address'],
                $sfQ
            );

            sfRedirect('order-now.php?review=1');

        } elseif ($sfAction === 'place') {
            if (
                !is_array($sfCheckout) ||
                !is_string($_POST['quote_token'] ?? null) ||
                !hash_equals(
                    $sfCheckout['token'] ?? '',
                    $_POST['quote_token']
                )
            ) {
                throw new SfError('Please review checkout again.');
            }

            $sfOid = sfPlace(
                $conn,
                $sfCheckout['address'],
                $sfCheckout['rate_id'],
                sfId($_POST['payment_id'] ?? ''),
                $sfCheckout['hash'],
                !empty($sfCheckout['save_address'])
            );

            unset($_SESSION['sf_checkout']);

            $_SESSION['sf_last_order_id'] = $sfOid;

            sfRedirect('order.php?id=' . $sfOid);

        } else {
            throw new SfError('Invalid checkout action.');
        }
    }

} catch (Throwable $e) {
    $sfError = sfPublicError($e);
}

$sfReview = isset($_GET['review'])
    || (($_POST['action'] ?? '') === 'place')
    || (($_POST['action'] ?? '') === 'delivery');

$sfCheckout = $_SESSION['sf_checkout'] ?? null;

if ($sfReview && is_array($sfCheckout) && isset($sfCartData)) {
    try {
        $sfQuoteData = sfQuote(
            $conn,
            $sfCartData,
            $sfCheckout['address']
        );

        $sfSelected = null;

        foreach ($sfQuoteData['shipping'] as $sfS) {
            if ($sfS['id'] === $sfCheckout['rate_id']) {
                $sfSelected = $sfS;
            }
        }

        if (!$sfSelected) {
            $sfSelected = $sfQuoteData['shipping'][0];
            $sfCheckout['rate_id'] = $sfSelected['id'];
        }

        $sfNewHash = sfQuoteHash(
            $sfCartData,
            $sfCheckout['address'],
            $sfQuoteData
        );

        if (!hash_equals($sfCheckout['hash'], $sfNewHash)) {
            $sfError = 'Your checkout details changed. Review the updated totals before placing the order.';

            $sfCheckout['hash'] = $sfNewHash;
            $sfCheckout['token'] = bin2hex(random_bytes(32));
        }

        $_SESSION['sf_checkout'] = $sfCheckout;

    } catch (Throwable $e) {
        $sfError = sfPublicError($e);
        $sfQuoteData = null;
    }
}

if (!$sfQuoteData) {
    $sfDefaults = [
        'name'         => $sfUser['name'] ?? '',
        'email'        => $sfUser['email'] ?? '',
        'phone'        => $sfUser['mobile_number'] ?? '',
        'country_code' => 'IN',
    ];

    if (isset($_GET['address_id']) && $sfAddresses) {
        foreach ($sfAddresses as $sfA) {
            if ((string) $sfA['id'] !== (string) $_GET['address_id']) {
                continue;
            }

            $sfDefaults = array_merge(
                $sfDefaults,
                [
                    'name' => trim(
                        $sfA['first_name'] . ' ' . ($sfA['last_name'] ?? '')
                    ),
                    'phone'        => $sfA['phone'],
                    'address1'     => $sfA['address_line1'],
                    'address2'     => $sfA['address_line2'],
                    'city'         => $sfA['city'],
                    'state'        => $sfA['state'],
                    'postal_code'  => $sfA['postal_code'],
                    'country_code' => $sfA['country_code'],
                ]
            );
        }
    }

    $sfForm = array_merge(
        $sfDefaults,
        $sfCheckout['address'] ?? [],
        isset($_GET['address_id']) ? $sfDefaults : [],
        $sfForm
    );
}

include_once __DIR__ . '/header.php';
?>

<main class="container nt-commerce p-t-35 p-b-70">

    <nav class="bread-crumb p-b-25">
        <a href="index.php">Home</a> /
        <a href="shoping-cart.php">Shopping cart</a> /
        Checkout
    </nav>

    <h1 class="mtext-109 cl2 p-b-20">Checkout</h1>

    <?php if ($sfError): ?>
        <div class="alert alert-warning" role="alert">
            <?= sfEscape($sfError) ?>
        </div>
    <?php endif; ?>

    <?php if (!$sfQuoteData): ?>

        <div class="row">

            <section class="col-lg-7">

                <h2 class="mtext-106 mb-3">Delivery details</h2>

                <?php if ($sfAddresses): ?>
                    <div class="mb-3">
                        Saved addresses

                        <?php foreach ($sfAddresses as $sfA): ?>
                            <a
                                class="btn btn-sm btn-outline-dark m-1"
                                href="order-now.php?edit=1&amp;address_id=<?= sfEscape($sfA['id']) ?>"
                            >
                                <?= sfEscape($sfA['address_type'] . ' · ' . $sfA['city']) ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <form method="post" action="order-now.php">

                    <input
                        type="hidden"
                        name="csrf"
                        value="<?= sfEscape(sfCsrf()) ?>"
                    >

                    <input type="hidden" name="action" value="quote">

                    <?php
                    $sfFields = [
                        'name' => [
                            'Full name', 100, 'text', 'name'
                        ],
                        'email' => [
                            'Email', 254, 'email', 'email'
                        ],
                        'phone' => [
                            'Phone', 30, 'tel', 'tel'
                        ],
                        'address1' => [
                            'Street address', 255, 'text', 'address-line1'
                        ],
                        'address2' => [
                            'Apartment or address line 2', 255, 'text', 'address-line2'
                        ],
                        'city' => [
                            'City', 100, 'text', 'address-level2'
                        ],
                        'state' => [
                            'State', 100, 'text', 'address-level1'
                        ],
                        'postal_code' => [
                            'Postal code / PIN', 20, 'text', 'postal-code'
                        ],
                        'country_code' => [
                            'Country code (e.g. IN)', 2, 'text', 'country'
                        ],
                    ];
                    ?>

                    <?php foreach ($sfFields as $sfKey => [$sfLabel, $sfMax, $sfType, $sfAuto]): ?>

                        <div class="form-group">
                            <label for="sf-<?= $sfKey ?>">
                                <?= sfEscape($sfLabel) ?>
                            </label>

                            <input
                                class="form-control"
                                id="sf-<?= $sfKey ?>"
                                name="<?= $sfKey ?>"
                                type="<?= $sfType ?>"
                                maxlength="<?= $sfMax ?>"
                                autocomplete="<?= $sfAuto ?>"
                                value="<?= sfEscape($sfForm[$sfKey] ?? '') ?>"
                                <?= $sfKey !== 'address2' ? 'required' : '' ?>
                            >
                        </div>

                    <?php endforeach; ?>

                    <label class="d-block mb-3">
                        <input
                            type="checkbox"
                            name="save_address"
                            value="1"
                            <?= !empty($sfCheckout['save_address']) ? 'checked' : '' ?>
                        >
                        Save this delivery address
                    </label>

                    <button class="btn btn-dark" type="submit">
                        Review delivery and totals
                    </button>

                    <a class="btn btn-link" href="shoping-cart.php">
                        Back to cart
                    </a>

                </form>

            </section>

            <aside class="col-lg-5 mt-4 mt-lg-0">

                <h2 class="mtext-106">Cart summary</h2>

                <?php foreach (sfLines($conn, (string) $sfCartData['id']) as $sfL): ?>
                    <p>
                        <?= sfEscape($sfL['variant']['product_name'] ?? 'Unavailable product') ?>
                        × <?= $sfL['quantity'] ?>

                        <span class="float-right">
                            <?= sfEscape(sfMoney($sfL['total'])) ?>
                        </span>
                    </p>
                <?php endforeach; ?>

                <p class="text-muted">
                    Shipping and tax are calculated after you enter your address.
                </p>

            </aside>

        </div>

    <?php else: ?>

        <div class="row">

            <section class="col-lg-7">

                <h2 class="mtext-106">Deliver to</h2>

                <p>
                    <?= sfEscape($sfCheckout['address']['name']) ?><br>

                    <?= sfEscape($sfCheckout['address']['address1']) ?>
                    <?= sfEscape($sfCheckout['address']['address2']) ?><br>

                    <?= sfEscape(
                        $sfCheckout['address']['city'] . ', ' .
                        $sfCheckout['address']['state'] . ' ' .
                        $sfCheckout['address']['postal_code'] . ' ' .
                        $sfCheckout['address']['country_code']
                    ) ?><br>

                    <?= sfEscape($sfCheckout['address']['email']) ?> ·
                    <?= sfEscape($sfCheckout['address']['phone']) ?>
                </p>

                <a class="btn btn-link pl-0" href="order-now.php?edit=1">
                    Edit address
                </a>

                <!-- Delivery method form -->
                <form method="post" action="order-now.php" class="my-3">

                    <input
                        type="hidden"
                        name="csrf"
                        value="<?= sfEscape(sfCsrf()) ?>"
                    >

                    <input type="hidden" name="action" value="delivery">

                    <input
                        type="hidden"
                        name="quote_token"
                        value="<?= sfEscape($sfCheckout['token']) ?>"
                    >

                    <label for="rate">Delivery method</label>

                    <select class="form-control" name="rate_id" id="rate" required>

                        <?php foreach ($sfQuoteData['shipping'] as $sfS): ?>
                            <option
                                value="<?= sfEscape($sfS['id']) ?>"
                                <?= $sfS['id'] === $sfSelected['id'] ? 'selected' : '' ?>
                            >
                                <!-- <?=sfEscape($sfS['name'] . ' · ' . sfMoney($sfS['amount']))?> -->
                                <?= sfEscape($sfS['name'] . ' · ' . sfMoney($sfS['amount'])) ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                    <button class="btn btn-outline-dark mt-2" type="submit">
                        Update delivery
                    </button>

                </form>

                <!-- Payment and order placement form -->
                <form method="post" action="order-now.php" class="my-4">

                    <input
                        type="hidden"
                        name="csrf"
                        value="<?= sfEscape(sfCsrf()) ?>"
                    >

                    <input type="hidden" name="action" value="place">

                    <input
                        type="hidden"
                        name="quote_token"
                        value="<?= sfEscape($sfCheckout['token']) ?>"
                    >

                    <fieldset>

                        <legend class="mtext-106">Payment method</legend>

                        <?php foreach ($sfQuoteData['methods'][$sfSelected['id']] as $sfIndex => $sfP): ?>

                            <label class="d-block my-2">
                                <input
                                    type="radio"
                                    name="payment_id"
                                    value="<?= sfEscape($sfP['id']) ?>"
                                    required
                                    <?= $sfIndex === 0 ? 'checked' : '' ?>
                                >

                                <?= sfEscape($sfP['name']) ?>
                            </label>

                        <?php endforeach; ?>

                    </fieldset>

                    <?php if ($sfQuoteData['methods'][$sfSelected['id']]): ?>

                        <button class="btn btn-dark mt-3" type="submit">
                            Place order
                        </button>

                    <?php else: ?>

                        <p class="text-danger">
                            No payment method is available for this order.
                            Ask the store to activate Cash on Delivery or configure
                            Razorpay credentials.
                        </p>

                    <?php endif; ?>

                </form>

            </section>

            <aside class="col-lg-5">

                <div class="border rounded p-4">

                    <h2 class="mtext-106">Order summary</h2>

                    <?php foreach ($sfQuoteData['lines'] as $sfL): ?>

                        <p>
                            <?= sfEscape($sfL['variant']['product_name']) ?>
                            × <?= $sfL['quantity'] ?>

                            <span class="float-right">
                                <?= sfEscape(sfMoney($sfL['total'])) ?>
                            </span>
                        </p>

                    <?php endforeach; ?>

                    <hr>

                    <?php
                    $sfTotals = [
                        'Subtotal' => $sfQuoteData['subtotal'],
                        'Discount' => -$sfQuoteData['discount'],
                        'Tax'      => $sfQuoteData['tax'],
                        'Delivery' => $sfSelected['amount'],
                        'Total'    => $sfQuoteData['subtotal']
                            - $sfQuoteData['discount']
                            + $sfQuoteData['tax']
                            + $sfSelected['amount'],
                    ];
                    ?>

                    <?php foreach ($sfTotals as $sfLabel => $sfAmount): ?>

                        <p>
                            <?= sfEscape($sfLabel) ?>

                            <strong class="float-right">
                                <?= $sfAmount < 0 ? '−' : '' ?>
                                <?= sfEscape(sfMoney(abs($sfAmount))) ?>
                            </strong>
                        </p>

                    <?php endforeach; ?>

                </div>

            </aside>

        </div>

    <?php endif; ?>

</main>
<?php
    include_once __DIR__ . '/footer.php';
    include_once __DIR__ . '/scripts.php';
?>