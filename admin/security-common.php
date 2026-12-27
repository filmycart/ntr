<?php
// Shared helpers for AdminLTE pages, AJAX handlers and admin route guards.

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function securityEscape($value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function securityQuery(
    $conn,
    string $sql,
    string $types = '',
    ...$params
) {
    $stmt = $conn->prepare($sql);

    try {
        if ($types !== '') {
            $stmt->bind_param($types, ...$params);
        }

        $stmt->execute();

        return $stmt->get_result();
    } finally {
        $stmt->close();
    }
}

function securityRows(
    $conn,
    string $sql,
    string $types = '',
    ...$params
): array {
    return securityQuery(
        $conn,
        $sql,
        $types,
        ...$params
    )->fetch_all(MYSQLI_ASSOC);
}

function securityId($value): string
{
    if (
        (!is_string($value) && !is_int($value))
        || !preg_match('/^[1-9][0-9]{0,19}$/D', (string) $value)
        || (
            strlen((string) $value) === 20
            && strcmp((string) $value, '18446744073709551615') > 0
        )
    ) {
        throw new InvalidArgumentException('Invalid ID');
    }

    return (string) $value;
}

function securityActor($conn): ?array
{
    $login = $_SESSION['login_id'] ?? null;

    try {
        $login = securityId($login);
    } catch (InvalidArgumentException $e) {
        return null;
    }

    $sql = "
        SELECT
            u.id,
            u.login_id,
            u.display_name
        FROM admin_users AS u
        INNER JOIN admin_user AS l
            ON l.id = u.login_id
        WHERE u.login_id = ?
            AND u.status = 1
    ";

    return securityQuery(
        $conn,
        $sql,
        's',
        $login
    )->fetch_assoc() ?: null;
}

function securityIsSuper($conn, array $actor): bool
{
    $sql = "
        SELECT
            r.id
        FROM roles AS r
        INNER JOIN admin_user_roles AS ur
            ON ur.role_id = r.id
        WHERE ur.admin_user_id = ?
            AND r.code = 'super_admin'
            AND r.status = 1
    ";

    return (bool) securityQuery(
        $conn,
        $sql,
        's',
        $actor['id']
    )->fetch_assoc();
}

function securityCan($conn, string $permission): bool
{
    $actor = securityActor($conn);

    if (!$actor) {
        return false;
    }

    if (securityIsSuper($conn, $actor)) {
        return true;
    }

    // Security administration is reserved for Super Admin,
    // even if a custom permission code is created.
    if (
        str_starts_with($permission, 'security.')
        || preg_match(
            '/^(admin_users|admin_user_roles|roles|permissions|role_permissions)\./',
            $permission
        )
    ) {
        return false;
    }

    $sql = "
        SELECT
            p.id
        FROM admin_user_roles AS ur
        INNER JOIN roles AS r
            ON r.id = ur.role_id
            AND r.status = 1
        INNER JOIN role_permissions AS rp
            ON rp.role_id = r.id
        INNER JOIN permissions AS p
            ON p.id = rp.permission_id
        WHERE ur.admin_user_id = ?
            AND p.code = ?
        LIMIT 1
    ";

    return (bool) securityQuery(
        $conn,
        $sql,
        'ss',
        $actor['id'],
        $permission
    )->fetch_assoc();
}

function securityResponse(
    string $status,
    string $message,
    $data = null,
    int $code = 200
): never {
    http_response_code($code);

    echo json_encode(
        compact('status', 'message', 'data'),
        JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}

function securityConfig(string $module): array
{
    return match ($module) {
        'admin-users' => [
            'title'        => 'Users',
            'singular'     => 'User',
            'prefix'       => 'adminUser',
            'endpoint'     => 'admin-user-src.php',

            'fields' => [
                'Name'     => ['Display Name', 'text', 100],
                'Email'    => ['Email', 'email', 100],
                'Password' => ['Password', 'password', 72]
            ],

            'columns' => [
                'id'           => 'ID',
                'display_name' => 'Name',
                'email'        => 'Email',
                'role_names'   => 'Roles',
                'status'       => 'Status'
            ],

            'selection'    => 'Roles',
            'selectionKey' => 'roles'
        ],

        'roles' => [
            'title'        => 'Roles',
            'singular'     => 'Role',
            'prefix'       => 'role',
            'endpoint'     => 'role-src.php',

            'fields' => [
                'Name' => ['Role Name', 'text', 100],
                'Code' => ['Role Code', 'text', 100],
                'Desc' => ['Description', 'textarea', 500]
            ],

            'columns' => [
                'id'               => 'ID',
                'name'             => 'Name',
                'code'             => 'Code',
                'permission_count' => 'Permissions',
                'user_count'       => 'Users',
                'status'           => 'Status'
            ],

            'selection'    => 'Permissions',
            'selectionKey' => 'permissions'
        ],

        'permissions' => [
            'title'        => 'Permissions',
            'singular'     => 'Permission',
            'prefix'       => 'permission',
            'endpoint'     => 'permission-src.php',

            'fields' => [
                'Code' => ['Permission Code', 'text', 150],
                'Desc' => ['Description', 'textarea', 255]
            ],

            'columns' => [
                'id'          => 'ID',
                'code'        => 'Code',
                'description' => 'Description',
                'role_count'  => 'Roles'
            ],

            'selection'    => null,
            'selectionKey' => null
        ],

        default => throw new InvalidArgumentException('Invalid module')
    };
}

function securityList($conn, string $module): array
{
    return match ($module) {
        'admin-users' => securityRows(
            $conn,
            "
                SELECT
                    u.*,
                    (
                        SELECT
                            GROUP_CONCAT(
                                CONCAT(
                                    r.name,
                                    IF(r.status = 2, ' (Inactive)', '')
                                )
                                ORDER BY r.name
                                SEPARATOR ', '
                            )
                        FROM admin_user_roles AS ur
                        INNER JOIN roles AS r
                            ON r.id = ur.role_id
                        WHERE ur.admin_user_id = u.id
                    ) AS role_names
                FROM admin_users AS u
                ORDER BY u.id DESC
            "
        ),

        'roles' => securityRows(
            $conn,
            "
                SELECT
                    r.*,
                    (
                        SELECT COUNT(*)
                        FROM role_permissions AS rp
                        WHERE rp.role_id = r.id
                    ) AS permission_count,
                    (
                        SELECT COUNT(*)
                        FROM admin_user_roles AS ur
                        WHERE ur.role_id = r.id
                    ) AS user_count
                FROM roles AS r
                ORDER BY r.id DESC
            "
        ),

        'permissions' => securityRows(
            $conn,
            "
                SELECT
                    p.*,
                    (
                        SELECT COUNT(*)
                        FROM role_permissions AS rp
                        WHERE rp.permission_id = p.id
                    ) AS role_count
                FROM permissions AS p
                ORDER BY p.id DESC
            "
        )
    };
}