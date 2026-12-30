<?php
declare(strict_types=1);
require_once __DIR__.'/commerce.php';

/** Shiprocket v1 client. Credentials and tokens remain on the server. */
final class SfShiprocket {
    private const BASE = 'https://apiv2.shiprocket.in/v1/external';
    private ?string $token = null;

    public static function enabled(): bool { return sfConfig('SHIPROCKET_ENABLED', '0') === '1'; }
    public static function configured(): bool {
        return self::enabled() && sfConfig('SHIPROCKET_EMAIL') !== '' &&
            sfConfig('SHIPROCKET_PASSWORD') !== '' && sfConfig('SHIPROCKET_PICKUP_LOCATION') !== '' &&
            preg_match('/^[1-9][0-9]{5}$/D', sfConfig('SHIPROCKET_PICKUP_PIN')) === 1;
    }
    private function send(string $method, string $path, ?array $body, bool $auth): array {
        if (!extension_loaded('curl')) throw new SfError('Shiprocket requires the PHP cURL extension.');
        $headers = ['Accept: application/json', 'Content-Type: application/json'];
        if ($auth) {
            if ($this->token === null) {
                $login = $this->send('POST', '/auth/login', [
                    'email'=>sfConfig('SHIPROCKET_EMAIL'), 'password'=>sfConfig('SHIPROCKET_PASSWORD')
                ], false);
                if (!is_string($login['token'] ?? null) || $login['token'] === '') throw new SfError('Shiprocket authentication failed. Check API user credentials.');
                $this->token = $login['token'];
            }
            $headers[] = 'Authorization: Bearer '.$this->token;
        }
        $ch = curl_init(self::BASE.$path);
        if ($ch === false) throw new SfError('Unable to initialize Shiprocket connection.');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER=>true, CURLOPT_CUSTOMREQUEST=>$method, CURLOPT_HTTPHEADER=>$headers,
            CURLOPT_CONNECTTIMEOUT=>5, CURLOPT_TIMEOUT=>15, CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2
        ]);
        if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_THROW_ON_ERROR));
        $raw = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($raw === false) throw new SfError('Shiprocket connection timed out or failed. Check the remote order before retrying a write.');
        $data = json_decode($raw, true);
        // Do not expose raw responses, credentials or customer data.
        if ($status < 200 || $status >= 300 || !is_array($data)) {
            throw new SfError('Shiprocket request failed (HTTP '.$status.'). Check account configuration and the Shiprocket panel.');
        }
        return $data;
    }
    public function get(string $path, array $query = []): array {
        if (!self::configured()) throw new SfError('Shiprocket is not configured.');
        return $this->send('GET', $path.($query ? '?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986) : ''), null, true);
    }
    public function post(string $path, array $body): array {
        if (!self::configured()) throw new SfError('Shiprocket is not configured.');
        return $this->send('POST', $path, $body, true);
    }
    public function couriers(string $pin, float $weight, bool $cod, string $value, array $dimensions = []): array {
        if (!preg_match('/^[1-9][0-9]{5}$/D', $pin) || !is_finite($weight) || $weight <= 0) {
            throw new SfError('A valid Indian PIN and shipping weight are required.');
        }
        $result = $this->get('/courier/serviceability/', [
            'pickup_postcode'=>sfConfig('SHIPROCKET_PICKUP_PIN'), 'delivery_postcode'=>$pin,
            'weight'=>$weight, 'cod'=>$cod ? 1 : 0, 'declared_value'=>$value, 'is_return'=>0
        ] + $dimensions);
        $rows = $result['data']['available_courier_companies'] ?? null;
        if (!is_array($rows)) {
            if (isset($result['data']) && $result['data'] === []) return [];
            throw new SfError('Shiprocket could not verify courier availability.');
        }
        return array_values(array_filter($rows, fn($r) => is_array($r) && empty($r['blocked']) && !empty($r['courier_company_id'])));
    }
    public function findOrder(string $reference): ?array {
        $result = $this->get('/orders', ['search'=>$reference]);
        if (!isset($result['data']) || !is_array($result['data'])) throw new SfError('Unable to reconcile the Shiprocket order.');
        $matches = array_values(array_filter($result['data'], fn($r) => (string)($r['channel_order_id'] ?? '') === $reference && ($r['channel_name'] ?? '') === 'CUSTOM'));
        if (count($matches) > 1) throw new SfError('Multiple Shiprocket orders match. Review the Shiprocket panel.');
        return $matches[0] ?? null;
    }
}

// Optional live eligibility check. Rates charged to customers remain the store's configured rates.
function sfShiprocketEligible(array $address, float $weight, bool $cod, int $value): bool {
    if (sfConfig('SHIPROCKET_LIVE_CHECKOUT', '0') !== '1' || !SfShiprocket::enabled()) return true;
    if (!SfShiprocket::configured() || ($address['country_code'] ?? '') !== 'IN') return false;
    $packaging = sfConfig('SHIPROCKET_PACKAGING_KG', '0');
    if (!is_numeric($packaging) || !is_finite((float)$packaging) || (float)$packaging < 0) return false;
    $weight += (float)$packaging;
    if (!is_finite($weight) || $weight <= 0) return false;
    $key = hash('sha256', json_encode([$address['postal_code'], $weight, $cod, $value,
        sfConfig('SHIPROCKET_PICKUP_PIN'), sfConfig('SHIPROCKET_EMAIL')], JSON_THROW_ON_ERROR));
    $cached = $_SESSION['sf_sr_eligibility'][$key] ?? null;
    if (is_array($cached) && $cached['expires'] > time()) return $cached['ok'];
    try {
        $ok = count((new SfShiprocket())->couriers($address['postal_code'], $weight, $cod, sfDecimal($value))) > 0;
    } catch (Throwable $e) {
        error_log('Shiprocket checkout availability failed: '.get_class($e));
        return false;
    }
    if (count($_SESSION['sf_sr_eligibility'] ?? []) > 30) unset($_SESSION['sf_sr_eligibility']);
    $_SESSION['sf_sr_eligibility'][$key] = ['expires'=>time()+60, 'ok'=>$ok];
    return $ok;
}

// Migration is optional until Shiprocket is enabled. Existing orders remain usable before installation.
function sfShiprocketRow(mysqli $db, string $orderId): ?array {
    try { return sfOne($db, 'SELECT * FROM shiprocket_shipments WHERE order_id=?', [$orderId]); }
    catch (mysqli_sql_exception $e) {
        if ((int)$e->getCode() === 1146 && !SfShiprocket::enabled()) return null;
        throw $e;
    }
}
