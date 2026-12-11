<?php
    header('Content-Type: application/json; charset=utf-8');
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    if (session_status() === PHP_SESSION_NONE) session_start();

    function couponResponse($status, $message, $data = null, $code = 200) {
        http_response_code($code);
        echo json_encode(compact('status', 'message', 'data'), JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    function couponQuery($conn, $sql, $types = '', ...$params) {
        $stmt = $conn->prepare($sql);
        if ($types !== '') $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        $stmt->close();
        return $result;
    }

    function couponInput($key) {
        $value = $_POST[$key] ?? '';
        if (!is_string($value)) throw new InvalidArgumentException('Invalid input');
        return trim($value);
    }

    function couponId($value) {
        if (!is_string($value) || !preg_match('/^[1-9][0-9]{0,19}$/D', $value)) throw new InvalidArgumentException('Invalid ID');
        return $value;
    }

    function couponMoney($key, $optional = false) {
        $value = couponInput($key);
        if ($optional && $value === '') return null;
        if (!preg_match('/^[0-9]{1,10}(?:\.[0-9]{1,2})?$/D', $value)) throw new InvalidArgumentException('Invalid amount: '.$key);
        return $value;
    }

    function couponDate($key) {
        $value = couponInput($key);
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value || $value < '1000-01-01') throw new InvalidArgumentException('Invalid date');
        return $value;
    }
    $transaction = false;
    try {
        if (empty($_SESSION['login_id'])) couponResponse('error', 'Login required', null, 401);
        require_once __DIR__.'/connection.php';
        $conn->set_charset('utf8mb4');
        $method = $_SERVER['REQUEST_METHOD'];
        if ($method === 'GET') {
            $action = $_GET['action'] ?? '';
            if ($action === 'add') couponResponse('success', 'Coupon form loaded', []);
            if (!in_array($action, ['view','edit'], true)) couponResponse('error', 'Invalid action', null, 400);
            $row = couponQuery($conn, 'SELECT * FROM coupons WHERE id=?', 's', couponId($_GET['id'] ?? ''))->fetch_assoc();
            if (!$row) couponResponse('error', 'Coupon not found', null, 404);
            couponResponse('success', 'Coupon loaded', $row);
        }
        if ($method !== 'POST') couponResponse('error', 'Method not allowed', null, 405);
        if (!is_string($_POST['csrf_token'] ?? null) || empty($_SESSION['coupon_csrf']) || !hash_equals($_SESSION['coupon_csrf'], $_POST['csrf_token'])) couponResponse('error', 'Invalid security token', null, 403);
        $action = couponInput('couponAction');
        if (!in_array($action, ['create','update','delete'], true)) throw new InvalidArgumentException('Invalid action');
        $conn->begin_transaction();
        $transaction = true;
        $id = $action === 'create' ? '0' : couponId(couponInput('couponId'));
        $existing = $id === '0' ? null : couponQuery($conn, 'SELECT * FROM coupons WHERE id=? FOR UPDATE', 's', $id)->fetch_assoc();
        if ($id !== '0' && !$existing) throw new InvalidArgumentException('Coupon not found');
        if ($action === 'delete') {
            if ((int)$existing['usage_count'] > 0) throw new InvalidArgumentException('Used coupons cannot be deleted. Deactivate instead.');
            couponQuery($conn, 'DELETE FROM coupons WHERE id=?', 's', $id);
        } else {
            $code = strtoupper(couponInput('couponCode'));
            if (!preg_match('/^[A-Z0-9][A-Z0-9_-]{2,49}$/D', $code)) throw new InvalidArgumentException('Coupon code must contain 3–50 letters, numbers, underscores or hyphens');
            $description = couponInput('couponDescription');
            if (mb_strlen($description) > 500) throw new InvalidArgumentException('Description is too long');
            $type = couponInput('couponType');
            if (!in_array($type, ['percentage','fixed'], true)) throw new InvalidArgumentException('Invalid discount type');
            $value = couponMoney('couponValue');
            $min = couponMoney('couponMinOrder');
            $max = couponMoney('couponMaxDiscount', true);
            if ((float)$value <= 0 || ($type === 'percentage' && (float)$value > 100)) throw new InvalidArgumentException('Invalid discount value');
            if ($max !== null && ($type !== 'percentage' || (float)$max <= 0)) throw new InvalidArgumentException('Maximum discount applies only to percentage coupons and must be positive');
            $start = couponDate('couponStart');
            $end = couponDate('couponEnd');
            if ($end < $start) throw new InvalidArgumentException('Expiry must be on or after start date');
            $limit = couponInput('couponLimit');
            if ($limit !== '' && (!ctype_digit($limit) || (float)$limit < 1 || (float)$limit > 4294967295 || (float)$limit < (int)($existing['usage_count'] ?? 0))) throw new InvalidArgumentException('Invalid usage limit');
            $limit = $limit === '' ? null : $limit;
            $status = couponInput('couponStatus');
            if (!in_array($status, ['1','2'], true)) throw new InvalidArgumentException('Invalid status');
            $args = [$code,$description,$type,$value,$min,$max,$start,$end,$limit,$status,(string)$_SESSION['login_id']];
            if ($action === 'create') {
                couponQuery($conn, 'INSERT INTO coupons (code,description,discount_type,discount_value,min_order,max_discount,starts_on,expires_on,usage_limit,status,created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)', 'sssssssssss', ...$args);
                $id = (string)$conn->insert_id;
            } else {
                $args[] = $id;
                couponQuery($conn, 'UPDATE coupons SET code=?,description=?,discount_type=?,discount_value=?,min_order=?,max_discount=?,starts_on=?,expires_on=?,usage_limit=?,status=?,updated_by=? WHERE id=?', 'ssssssssssss', ...$args);
            }
        }
        $conn->commit();
        $transaction = false;
        couponResponse('success', ['create'=>'Coupon created successfully','update'=>'Coupon updated successfully','delete'=>'Coupon deleted successfully'][$action], ['id'=>$id]);
    } catch (Throwable $e) {
        if ($transaction) $conn->rollback();
        if ($e instanceof InvalidArgumentException) couponResponse('error', $e->getMessage(), null, 422);
        if ($e instanceof mysqli_sql_exception && in_array($e->getCode(), [1062,1451], true)) couponResponse('error', 'Duplicate coupon code or dependent records', null, 409);
        error_log($e->getMessage());
        couponResponse('error', 'Unable to complete coupon operation', null, 500);
    }
