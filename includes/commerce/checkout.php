<?php
    require_once __DIR__ . '/commerce.php';
    require_once __DIR__ . '/shiprocket.php';
    require_once '././functions/common_functions.php';

    $getEnvArr = parse_ini_file('././.env', false, INI_SCANNER_RAW);

    function sfToday(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))
            ->format('Y-m-d');
    }

    function sfInput($v, int $max, string $label, bool $required = true): string
    {
        if (!is_string($v)) {
            throw new SfError('Invalid ' . $label . '.');
        }

        $v = trim($v);

        if (
            ($required && $v === '') ||
            mb_strlen($v, 'UTF-8') > $max ||
            preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $v)
        ) {
            throw new SfError('Enter a valid ' . $label . '.');
        }

        return $v;
    }

    function sfAddress(array $input): array
    {
        $a = [];

        $fields = [
            'name'         => [100, 'name'],
            'email'        => [254, 'email'],
            'phone'        => [30, 'phone'],
            'address1'     => [255, 'street address'],
            'address2'     => [255, 'address line 2'],
            'city'         => [100, 'city'],
            'state'        => [100, 'state'],
            'postal_code'  => [20, 'postal code'],
            'country_code' => [2, 'country code'],
        ];

        foreach ($fields as $key => [$max, $label]) {
            $a[$key] = sfInput(
                $input[$key] ?? '',
                $max,
                $label,
                $key !== 'address2'
            );
        }

        $a['country_code'] = strtoupper($a['country_code']);

        if (!filter_var($a['email'], FILTER_VALIDATE_EMAIL)) {
            throw new SfError('Enter a valid email address.');
        }

        if (!preg_match('/^[+0-9 ()-]{7,30}$/D', $a['phone'])) {
            throw new SfError('Enter a valid phone number.');
        }

        if (!preg_match('/^[A-Z]{2}$/D', $a['country_code'])) {
            throw new SfError('Enter a two-letter country code.');
        }

        if (
            $a['country_code'] === 'IN' &&
            !preg_match('/^[1-9][0-9]{5}$/D', $a['postal_code'])
        ) {
            throw new SfError('Enter a valid six-digit Indian PIN code.');
        }

        return $a;
    }

    function sfDiscountValue(array $rule, int $subtotal): int
    {
        $value = sfMinor($rule['discount_value']);

        if ($rule['discount_type'] === 'percentage') {
            if ($value > 10000) {
                throw new SfError('Invalid discount configuration.');
            }

            $discount = (int) round($subtotal * ($value / 10000));
        } elseif ($rule['discount_type'] === 'fixed') {
            $discount = $value;
        } else {
            throw new SfError('Invalid discount configuration.');
        }

        if (
            isset($rule['max_discount']) &&
            $rule['max_discount'] !== ''
        ) {
            $discount = min($discount, sfMinor($rule['max_discount']));
        }

        return min($subtotal, max(0, $discount));
    }

    function sfCoupon(
        mysqli $db,
        string $id,
        int $subtotal,
        bool $lock = false
    ): array {
        $c = sfOne(
            $db,
            'SELECT * FROM coupons WHERE id=?' . ($lock ? ' FOR UPDATE' : ''),
            [$id]
        );

        $today = sfToday();

        if (
            !$c ||
            (int) $c['status'] !== 1 ||
            $c['start_date'] > $today ||
            $c['end_date'] < $today ||
            $subtotal < sfMinor($c['min_order_amount'])
        ) {
            throw new SfError(
                'This coupon is unavailable for the current cart.'
            );
        }

        if ($c['usage_limit'] !== null) {
            $used = sfRows(
                $db,
                "SELECT u.id
                 FROM coupon_usage u
                 JOIN orders o ON o.id = u.order_id
                 WHERE u.coupon_id = ?
                   AND o.status <> 'cancelled'" .
                ($lock ? ' FOR UPDATE' : ''),
                [$id]
            );

            if (count($used) >= (int) $c['usage_limit']) {
                throw new SfError('This coupon has reached its usage limit.');
            }
        }

        return $c;
    }

    function sfSetCoupon(mysqli $db, string $code): void
    {
        sfTransaction($db, function () use ($db, $code) {
            $cart = sfCart($db, true, true);

            if (!$cart) {
                throw new SfError('Cart not found.');
            }

            if ($code === '') {
                sfWrite(
                    $db,
                    'UPDATE storefront_carts SET coupon_id=NULL WHERE id=?',
                    [$cart['id']]
                );

                return;
            }

            if (!preg_match('/^[A-Z0-9_-]{1,50}$/D', $code)) {
                throw new SfError('Enter a valid coupon code.');
            }

            $c = sfOne(
                $db,
                'SELECT id FROM coupons WHERE code=?',
                [$code]
            );

            if (!$c) {
                throw new SfError('Coupon not found.');
            }

            $lines = sfLines($db, (string) $cart['id'], true);

            if (!$lines) {
                throw new SfError('Add a product before applying a coupon.');
            }

            sfCoupon(
                $db,
                (string) $c['id'],
                sfSubtotal($lines),
                true
            );

            sfWrite(
                $db,
                'UPDATE storefront_carts SET coupon_id=? WHERE id=?',
                [$c['id'], $cart['id']]
            );
        });
    }

    function sfAutoDiscount(mysqli $db, int $subtotal): int
    {
        $today = sfToday();

        $rules = sfRows(
            $db,
            'SELECT *
             FROM discount_rules
             WHERE status = 1
               AND start_date <= ?
               AND end_date >= ?
             ORDER BY priority DESC, id ASC',
            [$today, $today]
        );

        foreach ($rules as $rule) {
            // Only unconditioned rules are supported.
            // Never apply an unknown condition globally.
            $conditions = $rule['conditions'] ?? null;

            if (
                $conditions !== null &&
                !in_array(
                    trim((string) $conditions),
                    ['', 'null', '[]', '{}'],
                    true
                )
            ) {
                continue;
            }

            if ($subtotal >= sfMinor($rule['min_order_amount'])) {
                return sfDiscountValue($rule, $subtotal);
            }
        }

        return 0;
    }

    function sfPostalMatches(?string $pattern, string $postal): bool
    {
        $pattern = strtoupper(trim((string) $pattern));
        $postal = strtoupper(trim($postal));

        if ($pattern === '' || $pattern === '*') {
            return true;
        }

        if (
            str_ends_with($pattern, '*') &&
            !str_contains(substr($pattern, 0, -1), '*')
        ) {
            return str_starts_with($postal, substr($pattern, 0, -1));
        }

        return !str_contains($pattern, '*') && $pattern === $postal;
    }

    // Product weight and rate bounds are in kilograms.
    // Keep the same units in admin.
    function sfRegionName(?string $value): string
    {
        return strtolower(
            preg_replace('/\s+/u', ' ', trim((string) $value)) ?? ''
        );
    }

    function sfShippingMatchReason(
        array $rate,
        array $address,
        float $weight
    ): ?string {
        if (!is_finite($weight) || $weight <= 0) {
            return 'invalid_weight';
        }

        if (
            strtoupper(trim((string) $rate['zone_country_code'])) !==
            strtoupper(trim((string) $address['country_code']))
        ) {
            return 'country';
        }

        $state = sfRegionName($rate['state'] ?? null);

        if (
            $state !== '' &&
            $state !== sfRegionName($address['state'] ?? null)
        ) {
            return 'state';
        }

        if (
            !sfPostalMatches(
                $rate['postal_pattern'] ?? null,
                (string) $address['postal_code']
            )
        ) {
            return 'postal';
        }

        // Avoid rejecting a boundary because of floating-point multiplication.
        $epsilon = 0.000000001;

        if (
            $weight + $epsilon < (float) $rate['min_weight'] ||
            (
                $rate['max_weight'] !== null &&
                $weight - $epsilon > (float) $rate['max_weight']
            )
        ) {
            return 'weight';
        }

        return null;
    }

    function sfShipping(
        mysqli $db,
        array $address,
        float $weight,
        int $discounted
    ): array {
        $rows = sfRows(
            $db,
            'SELECT
                r.*,
                m.name AS method_name,
                z.country_code AS zone_country_code,
                z.state,
                z.postal_pattern
             FROM shipping_rates r
             JOIN shipping_methods m
               ON m.id = r.shipping_method_id
              AND m.status = 1
             JOIN shipping_zones z
               ON z.id = r.shipping_zone_id
              AND z.status = 1
             WHERE r.status = 1
               AND UPPER(TRIM(z.country_code)) = ?
             ORDER BY r.id',
            [strtoupper(trim((string) $address['country_code']))]
        );

        $choices = [];
        $rejected = [];

        foreach ($rows as $r) {
            $reason = sfShippingMatchReason($r, $address, $weight);

            if ($reason !== null) {
                $rejected[$reason] = ($rejected[$reason] ?? 0) + 1;
                continue;
            }

            $state = sfRegionName($r['state']);
            $pattern = trim((string) $r['postal_pattern']);

            $specificity =
                ($state !== '' ? 1 : 0) +
                ($pattern !== '' && $pattern !== '*' ? 2 : 0);

            $rank = [
                $specificity,
                (float) $r['min_weight'],
            ];

            $method = (string) $r['shipping_method_id'];

            if (
                isset($choices[$method]) &&
                $choices[$method]['rank'] >= $rank
            ) {
                continue;
            }

            $cost = sfMinor($r['rate']);

            if (
                $r['free_shipping_threshold'] !== null &&
                $discounted >= sfMinor($r['free_shipping_threshold'])
            ) {
                $cost = 0;
            }

            $choices[$method] = [
                'id'        => (string) $r['id'],
                'method_id' => $method,
                'name'      => $r['method_name'],
                'amount'    => $cost,
                'rank'      => $rank,
            ];
        }

        if (!$choices) {
            // Log counts only. Customer address and PIN must not be written to logs.
            error_log(
                'Storefront shipping: no matching rate; active country rates=' .
                count($rows) .
                '; rejections=' .
                json_encode($rejected)
            );
        }

        return array_values($choices);
    }

    function sfTaxRate(
        mysqli $db,
        string $productId,
        array $address
    ): int {
        $mapping = sfOne(
            $db,
            'SELECT tax_class_id
             FROM storefront_product_tax_classes
             WHERE product_id=?',
            [$productId]
        );

        $class = $mapping['tax_class_id'] ??
            sfConfig('STOREFRONT_DEFAULT_TAX_CLASS_ID');

        if ($class === '') {
            throw new SfError(
                'Store tax configuration is incomplete. Please contact the store.'
            );
        }

        if ((string) $class === '0') {
            return 0;
        }

        $class = sfId($class);

        if (
            !sfOne(
                $db,
                'SELECT id FROM tax_classes WHERE id=? AND status=1',
                [$class]
            )
        ) {
            throw new SfError(
                'Store tax configuration is unavailable. Please contact the store.'
            );
        }

        $rows = sfRows(
            $db,
            "SELECT state, rate
             FROM tax_rates
             WHERE tax_class_id = ?
               AND status = 1
               AND UPPER(country_code) = ?
               AND (
                   state IS NULL
                   OR state = ''
                   OR LOWER(state) = LOWER(?)
               )
             ORDER BY id",
            [
                $class,
                $address['country_code'],
                $address['state'],
            ]
        );

        $local = array_filter(
            $rows,
            fn($r) => trim((string) $r['state']) !== ''
        );

        if ($local) {
            $rows = $local;
        }

        if (!$rows) {
            throw new SfError(
                'No tax rate is configured for this delivery address.'
            );
        }

        $rate = 0;

        foreach ($rows as $r) {
            $rate += sfMinor($r['rate']);
        }

        if ($rate > 10000) {
            throw new SfError('Store tax configuration is invalid.');
        }

        return $rate;
    }

    // Return a reason for store diagnostics as well as checkout filtering.
    function sfPaymentUnavailableReason(
        array $method,
        int $total,
        bool $razorConfigured
    ): ?string {
        if ((int) ($method['status'] ?? 0) !== 1) {
            return 'inactive';
        }

        if ($total < sfMinor($method['min_amount'])) {
            return 'below_minimum';
        }

        if (
            $method['max_amount'] !== null &&
            $total > sfMinor($method['max_amount'])
        ) {
            return 'above_maximum';
        }

        $provider = strtolower(trim((string) $method['provider']));
        $mode = strtolower(trim((string) $method['mode']));
        $provider = str_replace([' ', '-'], '_', $provider);

        if (
            $mode === 'offline' &&
            in_array($provider, ['cod', 'cash_on_delivery'], true)
        ) {
            return null;
        }

        if ($mode === 'online' && $provider === 'razorpay') {
            if ($total <= 0) {
                return 'zero_online_total';
            }

            return $razorConfigured ? null : 'razorpay_unconfigured';
        }

        return 'unsupported_provider_or_mode';
    }

    function sfPayments(mysqli $db, int $total): array
    {
        $rows = sfRows(
            $db,
            'SELECT *
             FROM payment_methods
             WHERE status=1
             ORDER BY sort_order, id'
        );

        $razorConfigured = sfRazorConfigured();

        return array_values(
            array_filter(
                $rows,
                fn($row) => sfPaymentUnavailableReason(
                    $row,
                    $total,
                    $razorConfigured
                ) === null
            )
        );
    }

    // When locking, the caller owns the transaction.
    // All prices and taxes are server calculated.
    function sfQuote(
        mysqli $db,
        array $cart,
        array $address,
        bool $lock = false
    ): array {
        if (($cart['currency'] ?? '') !== 'INR') {
            throw new SfError('This cart currency is unsupported.');
        }

        $lines = sfLines($db, (string) $cart['id'], $lock);

        if (!$lines) {
            throw new SfError('Your cart is empty.');
        }

        foreach ($lines as $line) {
            if (!$line['available']) {
                throw new SfError(
                    'A cart item is unavailable. Update your cart before checkout.'
                );
            }
        }

        $subtotal = sfSubtotal($lines);
        $coupon = null;

        if ($cart['coupon_id'] !== null) {
            $coupon = sfCoupon(
                $db,
                (string) $cart['coupon_id'],
                $subtotal,
                $lock
            );

            $discount = sfDiscountValue($coupon, $subtotal);
        } else {
            $discount = sfAutoDiscount($db, $subtotal);
        }

        $weight = 0.0;
        $tax = 0;
        $allocated = 0;
        $running = 0;

        foreach ($lines as &$line) {
            $running += $line['total'];

            $target = $subtotal
                ? (int) round($discount * ($running / $subtotal))
                : 0;

            $line['discount'] = $target - $allocated;
            $allocated = $target;

            $rate = sfTaxRate(
                $db,
                (string) $line['variant']['product_id'],
                $address
            );

            $line['tax'] = (int) round(
                ($line['total'] - $line['discount']) * ($rate / 10000)
            );

            $line['net'] =
                $line['total'] -
                $line['discount'] +
                $line['tax'];

            $tax += $line['tax'];
            $w = $line['variant']['weight'];

            if (!is_numeric($w) || (float) $w <= 0) {
                throw new SfError(
                    'A product has no valid shipping weight. Please contact the store.'
                );
            }

            $weight += (float) $w * $line['quantity'];
        }

        unset($line);

        $shipping = sfShipping(
            $db,
            $address,
            $weight,
            $subtotal - $discount
        );

        if (!$shipping) {
            throw new SfError(
                'Delivery is currently unavailable for this address or cart weight. ' .
                'Check your address or contact the store.'
            );
        }

        $methods = [];

        foreach ($shipping as $s) {
            $total =
                $subtotal -
                $discount +
                $tax +
                $s['amount'];

            sfDecimal($total);

            $payments = sfPayments($db, $total);

            if (
                sfConfig('SHIPROCKET_LIVE_CHECKOUT', '0') === '1' &&
                SfShiprocket::enabled()
            ) {
                $payments = array_values(
                    array_filter(
                        $payments,
                        function ($p) use ($address, $weight, $total) {
                            $provider = strtolower(
                                str_replace(
                                    [' ', '-'],
                                    '_',
                                    trim((string) $p['provider'])
                                )
                            );

                            $cod =
                                $p['mode'] === 'offline' &&
                                in_array(
                                    $provider,
                                    ['cod', 'cash_on_delivery'],
                                    true
                                );

                            return sfShiprocketEligible(
                                $address,
                                $weight,
                                $cod,
                                $total
                            );
                        }
                    )
                );
            }

            $methods[$s['id']] = $payments;
        }

        if (
            sfConfig('SHIPROCKET_LIVE_CHECKOUT', '0') === '1' &&
            SfShiprocket::enabled()
        ) {
            $shipping = array_values(
                array_filter(
                    $shipping,
                    fn($s) => !empty($methods[$s['id']])
                )
            );

            if (!$shipping) {
                throw new SfError(
                    'No payment and delivery combination is currently available for this address.'
                );
            }
        }

        return compact(
            'lines',
            'subtotal',
            'discount',
            'tax',
            'shipping',
            'methods',
            'coupon'
        );
    }

    function sfQuoteHash(
        array $cart,
        array $address,
        array $quote
    ): string {
        $lines = array_map(
            fn($l) => [
                (string) $l['item']['variant_id'],
                $l['quantity'],
                $l['price'],
                $l['discount'],
                $l['tax'],
            ],
            $quote['lines']
        );

        $shipping = array_map(
            fn($s) => [
                $s['id'],
                $s['method_id'],
                $s['name'],
                $s['amount'],
            ],
            $quote['shipping']
        );

        $payments = [];

        foreach ($quote['methods'] as $id => $rows) {
            $payments[$id] = array_map(
                fn($p) => [
                    (string) $p['id'],
                    $p['name'],
                    $p['provider'],
                    $p['mode'],
                ],
                $rows
            );
        }

        return hash(
            'sha256',
            json_encode(
                [
                    (string) $cart['id'],
                    $cart['coupon_id'],
                    $address,
                    $lines,
                    $shipping,
                    $payments,
                ],
                JSON_THROW_ON_ERROR
            )
        );
    }

    function sfPlace(
        mysqli $db,
        array $address,
        string $rateId,
        string $paymentId,
        string $expectedHash,
        bool $saveAddress = false,
        float $roundedShippingCharge
    ): string {
        if (!sfUserId()) {
            throw new SfError('Please sign in before placing an order.');
        }

        return sfTransaction(
            $db,
            function () use (
                $db,
                $address,
                $rateId,
                $paymentId,
                $expectedHash,
                $saveAddress,
                $roundedShippingCharge
            ) {
                $cart = sfCart($db, false, true);

                if (!$cart || !$cart['customer_id']) {
                    throw new SfError(
                        'Cart not found. Please sign in again.'
                    );
                }

                $q = sfQuote($db, $cart, $address, true);

                if (
                    !hash_equals(
                        $expectedHash,
                        sfQuoteHash($cart, $address, $q)
                    )
                ) {
                    throw new SfError(
                        'Your cart or delivery prices changed. Please review checkout again.'
                    );
                }

                $shipping = null;

                foreach ($q['shipping'] as $s) {
                    if ($s['id'] === $rateId) {
                        $shipping = $s;
                    }
                }

                if (!$shipping) {
                    throw new SfError(
                        'Select an available delivery method.'
                    );
                }

                $payment = null;

                foreach ($q['methods'][$rateId] ?? [] as $p) {
                    if ((string) $p['id'] === $paymentId) {
                        $payment = $p;
                    }
                }

                if (!$payment) {
                    throw new SfError(
                        'Select an available payment method.'
                    );
                }

                $total =
                    $q['subtotal'] -
                    $q['discount'] +
                    $q['tax'] +
                    $shipping['amount'];

                $number =
                    'NT-' .
                    (new DateTimeImmutable(
                        'now',
                        new DateTimeZone('Asia/Kolkata')
                    ))->format('Ymd') .
                    '-' .
                    strtoupper(bin2hex(random_bytes(6)));

                $snapshot = json_encode(
                    $address,
                    JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
                );

                $delivery = json_encode(
                    [
                        'address'           => $address,
                        'method_id'         => $shipping['method_id'],
                        'method'            => $shipping['name'],
                        'payment_method_id' => $paymentId,
                        'payment_method'    => $payment['name'],
                        'provider'          => $payment['provider'],
                        'mode'              => $payment['mode'],
                    ],
                    JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
                );

                if ($saveAddress) {
                    $exists = sfOne(
                        $db,
                        "SELECT id
                         FROM customer_addresses
                         WHERE customer_id = ?
                           AND address_type = 'shipping'
                           AND address_line1 = ?
                           AND COALESCE(address_line2, '') = ?
                           AND city = ?
                           AND state = ?
                           AND postal_code = ?
                           AND country_code = ?",
                        [
                            $cart['customer_id'],
                            $address['address1'],
                            $address['address2'],
                            $address['city'],
                            $address['state'],
                            $address['postal_code'],
                            $address['country_code'],
                        ]
                    );

                    if (!$exists) {
                        $names = preg_split(
                            '/\s+/',
                            $address['name'],
                            2
                        ) ?: [];

                        sfWrite(
                            $db,
                            "INSERT INTO customer_addresses (
                                customer_id,
                                address_type,
                                first_name,
                                last_name,
                                phone,
                                address_line1,
                                address_line2,
                                city,
                                state,
                                postal_code,
                                country_code
                             )
                             VALUES (?,'shipping',?,?,?,?,?,?,?,?,?)",
                            [
                                $cart['customer_id'],
                                $names[0] ?? $address['name'],
                                $names[1] ?? null,
                                $address['phone'],
                                $address['address1'],
                                $address['address2'] ?: null,
                                $address['city'],
                                $address['state'],
                                $address['postal_code'],
                                $address['country_code'],
                            ]
                        );
                    }
                }

                $finalShippingAmount = (!empty($roundedShippingCharge)?$roundedShippingCharge:$shipping['amount']);

                $oid = sfWrite(
                    $db,
                    "INSERT INTO orders (
                        order_number,
                        customer_id,
                        status,
                        subtotal,
                        discount_amount,
                        tax_amount,
                        shipping_amount,
                        grand_total,
                        currency,
                        billing_snapshot,
                        shipping_snapshot
                     )
                     VALUES (?,?,'pending',?,?,?,?,?,'INR',?,?)",
                    [
                        $number,
                        $cart['customer_id'],
                        sfDecimal($q['subtotal']),
                        sfDecimal($q['discount']),
                        sfDecimal($q['tax']),
                        sfDecimal($finalShippingAmount),
                        sfDecimal($total+$finalShippingAmount),
                        $snapshot,
                        $delivery,
                    ]
                );

                foreach ($q['lines'] as $l) {
                    $v = $l['variant'];

                    sfWrite(
                        $db,
                        'INSERT INTO order_items (
                            order_id,
                            product_id,
                            variant_id,
                            sku,
                            product_name,
                            quantity,
                            unit_price,
                            discount_amount,
                            tax_amount,
                            line_total
                         )
                         VALUES (?,?,?,?,?,?,?,?,?,?)',
                        [
                            $oid,
                            $v['product_id'],
                            $v['id'],
                            $v['sku'],
                            $v['product_name'],
                            $l['quantity'],
                            sfDecimal($l['price']),
                            sfDecimal($l['discount']),
                            sfDecimal($l['tax']),
                            sfDecimal($l['net']),
                        ]
                    );

                    $before = (int) $v['stock'];
                    $after = $before - $l['quantity'];

                    if ($after < 0) {
                        throw new SfError(
                            'Stock changed. Please review your cart.'
                        );
                    }

                    sfWrite(
                        $db,
                        'UPDATE product_variants SET stock=? WHERE id=?',
                        [
                            $after,
                            $v['id'],
                        ]
                    );

                    sfWrite(
                        $db,
                        "INSERT INTO inventory_transactions (
                            variant_id,
                            movement,
                            delta,
                            stock_before,
                            stock_after,
                            reference_type,
                            reference_id,
                            reason
                         )
                         VALUES (?,'sale',?,?,?,'orders',?,'Storefront order')",
                        [
                            $v['id'],
                            -$l['quantity'],
                            $before,
                            $after,
                            $oid,
                        ]
                    );
                }

                if ($q['coupon']) {
                    sfWrite(
                        $db,
                        'INSERT INTO coupon_usage (
                            coupon_id,
                            customer_id,
                            order_id,
                            discount_amount
                         )
                         VALUES (?,?,?,?)',
                        [
                            $q['coupon']['id'],
                            $cart['customer_id'],
                            $oid,
                            sfDecimal($q['discount']),
                        ]
                    );
                }

                sfWrite(
                    $db,
                    "INSERT INTO order_status_history (
                        order_id,
                        old_status,
                        new_status,
                        comment
                     )
                     VALUES (?,'none','pending','Storefront checkout')",
                    [$oid]
                );

                sfWrite(
                    $db,
                    "INSERT INTO payment_transactions (
                        order_id,
                        payment_method_id,
                        provider,
                        transaction_reference,
                        amount,
                        currency,
                        status
                     )
                     VALUES (?,?,?,?,?,'INR','pending')",
                    [
                        $oid,
                        $paymentId,
                        strtolower($payment['provider']),
                        $number,
                        sfDecimal($total),
                    ]
                );

                sfWrite(
                    $db,
                    "UPDATE storefront_carts
                     SET status='converted', session_key=NULL
                     WHERE id=?",
                    [$cart['id']]
                );

                return $oid;
            }
        );
    }