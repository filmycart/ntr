<?php
	header('Content-Type: application/json; charset=utf-8');
	header('Cache-Control: no-store');

	require_once __DIR__ . '/site_connection.php';
	require_once __DIR__ . '/includes/commerce/razorpay.php';
    require_once __DIR__ . '/functions/common_functions.php';

	$getEnvArr = parse_ini_file(__DIR__ . '/.env', false, INI_SCANNER_RAW);

	try {
        if ($getEnvArr === false) {
            throw new RuntimeException('Unable to load configuration.');
        }

        $delivertPostalCode = "";
        if((isset($_POST['postal_code'])) && (!empty($_POST['postal_code']))){
            $delivertPostalCode = $_POST['postal_code'];
        }
    
		$token = getShipRocketToken($getEnvArr);

		$shipmentArray = [];
		$shipRateArray = [];

		$courierArray = json_decode(
		    getServiceAbilityAndRates($getEnvArr, $token, $delivertPostalCode),
		    true
		);

		foreach ($courierArray['data']['available_courier_companies'] ?? [] as $shipVal) {
		    $id = $shipVal['courier_company_id'];

		    $shipmentArray[$id] = [
		        'id'      => $id,
		        'name'    => $shipVal['courier_name'],
		        'amount'  => $shipVal['freight_charge'],
		        'estdays' => $shipVal['estimated_delivery_days'],
		        'etdate'  => $shipVal['etd'],
		    ];

		    $shipRateArray[$id] = $shipVal['freight_charge'];
		}

		// Sort by lowest freight charge
		asort($shipRateArray, SORT_NUMERIC);

		// Get lowest rate and corresponding courier ID
		$lowestCourierId = array_key_last($shipRateArray);

		$lowestRate = $lowestCourierId !== null
		    ? $shipRateArray[$lowestCourierId]
		    : null;

		$lowestCourier = $lowestCourierId !== null
		    ? $shipmentArray[$lowestCourierId]
		    : null;

	    echo json_encode([
	        'success'  => true,
	        'shipping' => $lowestCourier,
	    ], JSON_THROW_ON_ERROR);

	} catch (Throwable $e) {
	    http_response_code($e instanceof SfError ? 422 : 500);

	    echo json_encode([
	        'success' => false,
	        'message' => sfPublicError($e),
	    ]);
	}	