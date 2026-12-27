<?php
/**
 * Fetch all website settings grouped by setting_group.
 */
function getWebsiteSettings(mysqli $conn): array
{
    $sql = "SELECT setting_group, setting_key, setting_value
            FROM website_settings";

    $data = mysqli_query($conn, $sql);

    $website_settings = [];

    while ($row = mysqli_fetch_assoc($data)) {
        $website_settings[$row['setting_group']][$row['setting_key']]
            = $row['setting_value'];
    }

    return $website_settings;
}

/**
 * Get an individual website setting with HTML escaping.
 */
function getWebsiteSetting(
    array $settings,
    string $group,
    string $key,
    string $default = ''
): string {
    return htmlspecialchars(
        (string) ($settings[$group][$key] ?? $default),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

/**
 * Get an individual website setting with HTML escaping.
 */
function getWebsiteSettingMultiple(
    array $settings,
    string $group,
    string $default = ''
): array {
    return (array) ($settings[$group] ?? $default);
}

function wcHttpUrl(string $value): bool {
    if (!filter_var($value,FILTER_VALIDATE_URL) || preg_match('/[\x00-\x20\x7f\\\\]/',$value)) return false;
    $p = parse_url($value);
    return is_array($p) && in_array(strtolower($p['scheme'] ?? ''),['http','https'],true)
        && !empty($p['host']) && !isset($p['user']) && !isset($p['pass']);
}

// Accept a Font Awesome style prefix and one icon class, not HTML or arbitrary CSS classes.
function wcValidFaClass(string $value): bool {
    return preg_match('/^(?:fa|fab|fas|far|fal|fad|fat|fa-brands|fa-solid|fa-regular|fa-light|fa-thin|fa-duotone) fa-[a-z0-9]+(?:-[a-z0-9]+)*$/D', $value) === 1;
}

function wcEscape($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}