<?php
// Accept HTTP(S) URLs and local paths, including product-detail.php?id=1.
function ntSliderLink(string $value): string
{
    $value = trim($value);
    if ($value === '') {
        return '';
    }
    if (strlen($value) > 500 || preg_match('/[\x00-\x20\x7f\\\\]/', $value)) {
        throw new InvalidArgumentException('Enter a valid slider link (maximum 500 bytes).');
    }
    if (str_starts_with($value, '//')) {
        throw new InvalidArgumentException('Use an HTTP(S) URL or a local path.');
    }
    if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $value)) {
        $parts = parse_url($value);
        if (!is_array($parts) || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
            || filter_var($value, FILTER_VALIDATE_URL) === false) {
            throw new InvalidArgumentException('Use an HTTP(S) URL or a local path.');
        }
    }
    return $value;
}
