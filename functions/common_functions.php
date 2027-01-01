<?php 
	if (!function_exists('getShipRocketToken')) {
	    function getShipRocketToken($envArray) {
	        $shipRocketUrl = $envArray['SHIPROCKET_API_BASE_URL']
	            . $envArray['SHIPROCKET_API_AUTH_URL'];

	        $payload = [
	            'email'    => $envArray['SHIPROCKET_EMAIL'] ?? '',
	            'password' => $envArray['SHIPROCKET_PASSWORD'] ?? '',
	        ];

	        if (!$payload['email'] || !$payload['password']) {
	            exit('Shiprocket credentials are missing.');
	        }

	        $curl = curl_init($shipRocketUrl);

	        curl_setopt_array($curl, [
	            CURLOPT_RETURNTRANSFER => true,
	            CURLOPT_POST           => true,
	            CURLOPT_POSTFIELDS     => json_encode($payload),
	            CURLOPT_TIMEOUT        => 30,
	            CURLOPT_HTTPHEADER     => [
	                'Accept: application/json',
	                'Content-Type: application/json',
	            ],
	        ]);

	        $response = curl_exec($curl);
	        $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
	        $error    = curl_error($curl);

	        curl_close($curl);

	        if ($response === false) {
	            exit('cURL error: ' . $error);
	        }

	        $data = json_decode($response, true);

	        if ($httpCode < 200 || $httpCode >= 300) {
	            exit('Shiprocket login failed. HTTP ' . $httpCode);
	        }

	        $token = $data['token'] ?? null;

	        if (!$token) {
	            exit('Shiprocket token missing in response.');
	        }

	        return $token;
	    }
	}

	if (!function_exists('getServiceAbilityAndRates')) {
	    function getServiceAbilityAndRates($envArray, $token, $deliveryPostalCode) {
	        $params = [
	            'pickup_postcode'   => '560076',
	            'delivery_postcode' => $deliveryPostalCode,
	            'weight'            => 0.5,
	            'cod'               => 0,
	        ];

	        $shipRocketUrl = $envArray['SHIPROCKET_API_BASE_URL']
	            . $envArray['SHIPROCKET_API_SERVICE_ABILITY_RATES_URL']
	            . '?'
	            . http_build_query($params);

	        if (!$token) {
	            exit('Shiprocket token is missing.');
	        }

	        $curl = curl_init($shipRocketUrl);

	        curl_setopt_array($curl, [
	            CURLOPT_RETURNTRANSFER => true,
	            CURLOPT_HTTPGET        => true,
	            CURLOPT_TIMEOUT        => 30,
	            CURLOPT_HTTPHEADER     => [
	                'Accept: application/json',
	                'Authorization: Bearer ' . $token,
	            ],
	        ]);

	        $response = curl_exec($curl);
	        $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
	        $error    = curl_error($curl);

	        curl_close($curl);

	        if ($response === false) {
	            exit('cURL error: ' . $error);
	        }

	        $data = json_decode($response, true);

	        if ($httpCode < 200 || $httpCode >= 300) {
	            exit('Shiprocket API error. HTTP: ' . $httpCode);
	        }

	        return json_encode($data);
	    }
	}
?>