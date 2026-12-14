<?php
	header('Content-Type: application/json; charset=utf-8');
	header('Cache-Control: no-store');

	mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

	if (session_status() === PHP_SESSION_NONE) {
	    session_start();
	}

	function contactResponse(
	    string $status,
	    string $message,
	    $data = null,
	    int $code = 200
	): void {
	    http_response_code($code);

	    echo json_encode([
	        'status'  => $status,
	        'message' => $message,
	        'data'    => $data
	    ], JSON_INVALID_UTF8_SUBSTITUTE);

	    exit;
	}

	try {

	    // Validate admin login
	    if (empty($_SESSION['login_id'])) {
	        contactResponse(
	            'error',
	            'Login required',
	            null,
	            401
	        );
	    }

	    // Allow only POST requests
	    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	        header('Allow: POST');

	        contactResponse(
	            'error',
	            'Invalid request method',
	            null,
	            405
	        );
	    }

	    // Validate CSRF token
	    $csrfToken = $_POST['csrf_token'] ?? '';
	    $sessionToken = $_SESSION['ecommerce_admin_csrf'] ?? '';

	    if (
	        !is_string($csrfToken) ||
	        empty($sessionToken) ||
	        !hash_equals($sessionToken, $csrfToken)
	    ) {
	        contactResponse(
	            'error',
	            'Invalid CSRF token',
	            null,
	            403
	        );
	    }

	    // Get request parameters
	    $action = $_POST['recordAction'] ?? '';
	    $id = $_POST['recordId'] ?? '';

	    // Validate action
	    if ($action !== 'delete') {
	        contactResponse(
	            'error',
	            'Invalid action',
	            null,
	            400
	        );
	    }

	    // Validate Contact ID
	    $contactId = filter_var(
	        $id,
	        FILTER_VALIDATE_INT,
	        ['options' => ['min_range' => 1]]
	    );

	    if ($contactId === false) {
	        contactResponse(
	            'error',
	            'Invalid Contact ID',
	            null,
	            400
	        );
	    }

	    // Database connection
	    require_once __DIR__ . '/connection.php';

	    $conn->set_charset('utf8mb4');

	    // Enforce your contact-management role permission here.

	    // Delete Contact
	    $stmt = $conn->prepare(
	        'DELETE FROM `contact` WHERE `id` = ?'
	    );

	    $stmt->bind_param('i', $contactId);
	    $stmt->execute();

	    $affectedRows = $stmt->affected_rows;

	    $stmt->close();

	    // Validate deletion
	    if ($affectedRows === 0) {
	        contactResponse(
	            'error',
	            'Contact not found or already deleted',
	            null,
	            404
	        );
	    }

	    // Success response
	    contactResponse(
	        'success',
	        'Contact deleted successfully',
	        ['id' => $contactId]
	    );

	} catch (Throwable $e) {

	    error_log(
	        'Contact management error: ' . $e->getMessage()
	    );

	    contactResponse(
	        'error',
	        'Unable to complete Contact operation',
	        null,
	        500
	    );
	}