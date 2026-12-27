<?php
require_once __DIR__ . '/cms-config.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
if (session_status() === PHP_SESSION_NONE) { session_start(); }

function cmsResponse($status, $message, $data = null, $code = 200): void
{
    http_response_code($code);
    echo json_encode(compact('status', 'message', 'data'), JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function cmsQuery($conn, $sql, ...$params)
{
    $stmt = $conn->prepare($sql);
    try {
        if ($params) { $stmt->bind_param(str_repeat('s', count($params)), ...$params); }
        $stmt->execute();
        return $stmt->get_result();
    } finally { $stmt->close(); }
}
function cmsId($value, bool $nullable = false): ?string
{
    if ($nullable && ($value === null || $value === '')) { return null; }
    if (!is_string($value) && !is_int($value)) { throw new InvalidArgumentException('Invalid ID'); }
    $value = (string) $value;
    if (!preg_match('/^[1-9][0-9]{0,19}$/D', $value) || (strlen($value) === 20 && strcmp($value, '18446744073709551615') > 0)) {
        throw new InvalidArgumentException('Invalid ID');
    }
    return $value;
}
function cmsRow($conn, string $table, string $id, bool $lock = false): ?array
{
    // Table names come only from cmsConfig() or fixed literals.
    return cmsQuery($conn, "SELECT * FROM `$table` WHERE id = ?" . ($lock ? ' FOR UPDATE' : ''), $id)->fetch_assoc() ?: null;
}
function cmsStringIds(array $row): array
{
    foreach (['id','menu_id','parent_id','page_id'] as $key) {
        if (isset($row[$key])) { $row[$key] = (string) $row[$key]; }
    }
    return $row;
}
function cmsOptions($conn, string $table): array
{
    $result = [];
    if (in_array($table, ['menu_items','page_sections'], true)) {
        $result['pages'] = array_map('cmsStringIds', $conn->query('SELECT id,title,slug,status FROM pages ORDER BY title,id')->fetch_all(MYSQLI_ASSOC));
    }
    if ($table === 'menu_items') {
        $result['menus'] = array_map('cmsStringIds', $conn->query('SELECT id,name,status FROM menus ORDER BY name,id')->fetch_all(MYSQLI_ASSOC));
        $result['parents'] = array_map('cmsStringIds', $conn->query('SELECT id,menu_id,parent_id,label,status FROM menu_items ORDER BY sort_order,id')->fetch_all(MYSQLI_ASSOC));
    }
    return $result;
}
function cmsUrl(string $url): bool
{
    // Accept site-relative paths, slugs, fragments, query strings, HTTP(S), mailto and tel.
    // Reject controls, whitespace, backslashes, protocol-relative URLs and executable schemes.
    if (preg_match('/[\x00-\x20\x7f\\\\]/', $url) || str_starts_with($url, '//')) { return false; }
    if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $url)) {
        if (preg_match('/^https?:\/\//i', $url)) { return filter_var($url, FILTER_VALIDATE_URL) !== false; }
        return preg_match('/^(?:mailto|tel):[^\s]+$/iD', $url) === 1;
    }
    // Disallow a colon in the first path segment (including malformed schemes).
    return !preg_match('/^[^\/?#]*:/', $url);
}
function cmsValues(array $config): array
{
    $values = [];
    foreach ($config['fields'] as $key => [$label, $type, $max, $required]) {
        if ($type === 'image') { continue; }
        $raw = $_POST[$key] ?? '';
        if (!is_string($raw) || !mb_check_encoding($raw, 'UTF-8')) { throw new InvalidArgumentException("Invalid $label"); }
        $value = trim($raw);
        if ($required && $value === '') { throw new InvalidArgumentException("$label is required"); }
        if ($value === '' && !$required) { $values[$key] = null; continue; }
        if ($max && mb_strlen($value, 'UTF-8') > $max) { throw new InvalidArgumentException("$label must not exceed $max characters"); }
        switch ($type) {
            case 'menu': case 'parent': case 'page': $value = cmsId($value); break;
            case 'status':
                if (!in_array($value, ['1','2'], true)) { throw new InvalidArgumentException('Invalid status'); }
                break;
            case 'number':
                if (!preg_match('/^[0-9]{1,10}$/D', $value) || (float) $value > 4294967295) { throw new InvalidArgumentException('Sort Order must be an integer from 0 to 4294967295'); }
                break;
            case 'slug':
                if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $value)) { throw new InvalidArgumentException('Use lowercase letters, numbers and hyphens for slug'); }
                break;
            case 'code':
                if (!preg_match('/^[a-z0-9]+(?:[-_][a-z0-9]+)*$/D', $value)) { throw new InvalidArgumentException("Use lowercase letters, numbers, hyphens or underscores for $label"); }
                break;
            case 'url':
                if (!cmsUrl($value)) { throw new InvalidArgumentException("Invalid $label"); }
                break;
            case 'css':
                if (!preg_match('/^[a-zA-Z0-9_-]+(?: +[a-zA-Z0-9_-]+)*$/D', $value)) { throw new InvalidArgumentException('Enter space-separated CSS class names'); }
                break;
            case 'textarea':
                if ($config['table'] === 'pages' && strlen($value) > 10000000000) { throw new InvalidArgumentException('Page content exceeds the TEXT column limit (10000000000 bytes)'); }
                if ($config['table'] === 'page_sections' && strlen($value) > 2097152) { throw new InvalidArgumentException('Section content must be at most 2 MB'); }
                break;
        }
        $values[$key] = $value;
    }
    return $values;
}
function cmsRelations($conn, array $config, array $v, ?string $id, ?array $old): void
{
    $table = $config['table'];
    if (isset($v['page_id']) && !cmsRow($conn, 'pages', $v['page_id'], true)) { throw new InvalidArgumentException('Selected page does not exist'); }
    if ($table === 'menu_items') {
        if (!cmsRow($conn, 'menus', $v['menu_id'], true)) { throw new InvalidArgumentException('Selected menu does not exist'); }
        if ($v['url'] !== null && $v['page_id'] !== null) { throw new InvalidArgumentException('Choose either a linked page or a custom URL, not both'); }
        if ($old && (string) $old['menu_id'] !== $v['menu_id'] && cmsQuery($conn, 'SELECT id FROM menu_items WHERE parent_id=? LIMIT 1 FOR UPDATE', $id)->fetch_assoc()) {
            throw new InvalidArgumentException('Move or remove child items before changing this item’s menu');
        }
        $parent = $v['parent_id'];
        $seen = [];
        while ($parent !== null) {
            if ($parent === $id || isset($seen[$parent])) { throw new InvalidArgumentException('Parent selection creates a circular menu hierarchy'); }
            $seen[$parent] = true;
            $row = cmsRow($conn, 'menu_items', $parent, true);
            if (!$row || (string) $row['menu_id'] !== $v['menu_id']) { throw new InvalidArgumentException('Parent must belong to the selected menu'); }
            $parent = isset($row['parent_id']) ? (string) $row['parent_id'] : null;
        }
    }
    if (isset($config['unique'])) {
        $field = $config['unique'];
        $sql = "SELECT id FROM `$table` WHERE `$field`=? AND id<>?";
        $params = [$v[$field], $id ?? '0'];
        if ($table === 'page_sections') { $sql .= ' AND page_id=?'; $params[] = $v['page_id']; }
        if (cmsQuery($conn, $sql, ...$params)->fetch_assoc()) { throw new InvalidArgumentException(ucfirst($field) . ' already exists' . ($table === 'page_sections' ? ' on this page' : '')); }
    }
}
function cmsSave($conn, array $config, array $values, ?string $id = null): string
{
    $table = $config['table'];
    // Values only contain fields whitelisted by config (or existing clone data).
    $allowed = array_intersect_key($values, $config['fields']);
    $keys = array_keys($allowed);
    $params = array_values($allowed);
    if ($id === null) {
        $columns = '`' . implode('`,`', $keys) . '`';
        $placeholders = implode(',', array_fill(0, count($keys), '?'));
        cmsQuery($conn, "INSERT INTO `$table` ($columns) VALUES ($placeholders)", ...$params);
        return (string) $conn->insert_id;
    }
    $set = implode(',', array_map(fn($key) => "`$key`=?", $keys));
    $params[] = $id;
    cmsQuery($conn, "UPDATE `$table` SET $set WHERE id=?", ...$params);
    return $id;
}
function cmsImageDir(string $table = 'page_sections'): string
{
    if (!in_array($table, ['pages', 'page_sections'], true)) { throw new LogicException('Invalid image directory'); }
    return __DIR__ . '/image/' . ($table === 'pages' ? 'pages' : 'page-sections') . '/';
}
function cmsEnsureImageDir(string $table = 'page_sections'): void
{
    $dir = cmsImageDir($table);
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) { throw new RuntimeException('Image directory unavailable'); }
}
function cmsUpload(array &$newFiles, string $table = 'page_sections'): ?string
{
    $file = $_FILES['image'] ?? null;
    if ($file === null) { return null; }
    if (!is_array($file) || !isset($file['error']) || !is_int($file['error'])) { throw new InvalidArgumentException('Invalid image upload'); }
    if ($file['error'] === UPLOAD_ERR_NO_FILE) { return null; }
    if ($file['error'] !== UPLOAD_ERR_OK || !isset($file['tmp_name'], $file['size']) || !is_string($file['tmp_name']) || $file['size'] > 22097152 || !is_uploaded_file($file['tmp_name'])) { throw new InvalidArgumentException('Upload a valid image up to 22 MB'); }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $extensions = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
    if (!isset($extensions[$mime]) || !@getimagesize($file['tmp_name'])) { throw new InvalidArgumentException('Only valid JPG, PNG and WEBP images are allowed'); }
    cmsEnsureImageDir($table);
    $name = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
    if (!move_uploaded_file($file['tmp_name'], cmsImageDir($table) . $name)) { throw new RuntimeException('Image upload failed'); }
    $newFiles[] = $name;
    return $name;
}
function cmsCopyImage($name, array &$newFiles, string $table = 'page_sections'): ?string
{
    if ($name === null || $name === '') { return null; }
    if (!cmsImageName($name) || !is_file(cmsImageDir($table) . $name) || is_link(cmsImageDir($table) . $name)) { throw new InvalidArgumentException('Cannot clone: source image is missing or invalid'); }
    $source = cmsImageDir($table) . $name;
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($source);
    $extensions = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
    if (!isset($extensions[$mime]) || !@getimagesize($source)) { throw new InvalidArgumentException('Cannot clone: invalid source image'); }
    $copy = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
    $newFiles[] = $copy;
    if (!copy($source, cmsImageDir($table) . $copy)) { throw new RuntimeException('Unable to copy image'); }
    return $copy;
}
function cmsRemoveFiles(array $files, string $table = 'page_sections'): void
{
    foreach (array_unique($files) as $name) {
        if (!is_string($name) || !preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/D', $name)) { continue; }
        $path = cmsImageDir($table) . $name;
        if (is_file($path) && !is_link($path) && !@unlink($path)) { error_log('Unable to remove CMS image: ' . $path); }
    }
}
// Staged banners are owned by this login session and cannot be selected by filename.
function cmsDiscardBanner($conn, string $token): void
{
    $entry = $_SESSION['cms_banners'][$token] ?? null;
    if (!$entry) { return; }
    $name = $entry['name'];
    // A save may have committed before its response reached the browser.
    if (!cmsQuery($conn, 'SELECT id FROM pages WHERE image=? LIMIT 1', $name)->fetch_assoc()) {
        cmsRemoveFiles([$name], 'pages');
    }
    unset($_SESSION['cms_banners'][$token]);
}
function cmsBannerFromToken($conn): ?string
{
    $token = $_POST['bannerToken'] ?? '';
    if ($token === '') { return null; }
    if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token)) { throw new InvalidArgumentException('Invalid banner upload'); }
    $entry = $_SESSION['cms_banners'][$token] ?? null;
    if (!$entry || time() - $entry['time'] > 3600) { throw new InvalidArgumentException('Banner upload expired. Select the image again.'); }
    $name = $entry['name'];
    if (!cmsImageName($name) || !is_file(cmsImageDir('pages') . $name) || is_link(cmsImageDir('pages') . $name)) { throw new InvalidArgumentException('Banner image is unavailable'); }
    return $name;
}
function cmsCloneValues(array $config, array $row, bool $inactive = true): array
{
    $v = array_intersect_key(cmsStringIds($row), $config['fields']);
    if ($inactive) { $v['status'] = '2'; }
    return $v;
}
function cmsClone($conn, array $config, array $row, array &$newFiles, array &$sectionCopies): string
{
    $table = $config['table'];
    $v = cmsCloneValues($config, $row);
    $source = $config['source'];
    $max = $config['fields'][$source][2];
    $v[$source] = mb_substr($row[$source], 0, $max - 7, 'UTF-8') . ' (Copy)';
    if (isset($config['unique'])) {
        $key = $config['unique'];
        $suffix = '-copy-' . bin2hex(random_bytes(6));
        $base = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($row[$key])), '-');
        $v[$key] = rtrim(substr($base ?: 'item', 0, $config['fields'][$key][2] - strlen($suffix)), '-') . $suffix;
    }
    if ($table === 'page_sections' || $table === 'pages') { $v['image'] = cmsCopyImage($row['image'], $newFiles, $table); }
    cmsRelations($conn, $config, $v, null, null);
    $id = cmsSave($conn, $config, $v);
    if ($table === 'pages') {
        $childConfig = cmsConfig('page_sections');
        $sections = cmsQuery($conn, 'SELECT * FROM page_sections WHERE page_id=? ORDER BY sort_order,id FOR UPDATE', (string) $row['id'])->fetch_all(MYSQLI_ASSOC);
        foreach ($sections as $section) {
            $child = cmsCloneValues($childConfig, $section, false);
            $child['page_id'] = $id;
            $child['image'] = cmsCopyImage($section['image'], $sectionCopies);
            cmsSave($conn, $childConfig, $child);
        }
    } elseif ($table === 'menus') {
        $childConfig = cmsConfig('menu_items');
        $items = cmsQuery($conn, 'SELECT * FROM menu_items WHERE menu_id=? ORDER BY sort_order,id FOR UPDATE', (string) $row['id'])->fetch_all(MYSQLI_ASSOC);
        $groups = [];
        foreach ($items as $item) { $groups[(string) ($item['parent_id'] ?? 'root')][] = $item; }
        $queue = [['root', null]];
        $count = 0;
        for ($i=0; $i<count($queue); $i++) {
            [$oldParent,$newParent] = $queue[$i];
            foreach ($groups[$oldParent] ?? [] as $item) {
                $child = cmsCloneValues($childConfig, $item, false);
                $child['menu_id'] = $id;
                $child['parent_id'] = $newParent;
                $newId = cmsSave($conn, $childConfig, $child);
                $queue[] = [(string) $item['id'], $newId];
                $count++;
            }
        }
        if ($count !== count($items)) { throw new InvalidArgumentException('Cannot clone: source menu contains an invalid hierarchy'); }
    }
    return $id;
}

$config = cmsConfig($cmsModule);
$table = $config['table'];
$transaction = false;
$lockName = null;
$newFiles = $oldFiles = $sectionFiles = $sectionCopies = [];
try {
    if (empty($_SESSION['login_id'])) { cmsResponse('error','Login required',null,401); }
    require_once __DIR__ . '/connection.php';
    $conn->set_charset('utf8mb4');
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    if ($method === 'GET') {
        $action = $_GET['action'] ?? '';
        if (!in_array($action, ['add','view','edit'], true)) { cmsResponse('error','Invalid action',null,400); }
        $row = $action === 'add' ? null : cmsRow($conn, $table, cmsId($_GET['id'] ?? ''));
        if ($action !== 'add' && !$row) { cmsResponse('error','Record not found',null,404); }
        cmsResponse('success','Record loaded',['record'=>$row ? cmsStringIds($row) : null,'options'=>cmsOptions($conn,$table)]);
    }
    if ($method !== 'POST') { cmsResponse('error','Method not allowed',null,405); }
    if (!is_string($_POST['csrf_token'] ?? null) || empty($_SESSION['cms_csrf']) || !hash_equals($_SESSION['cms_csrf'], $_POST['csrf_token'])) { cmsResponse('error','Invalid security token. Reload the page.',null,403); }
    $action = $_POST['cmsAction'] ?? '';
    if ($table === 'pages' && $action === 'upload_image') {
        // Expire abandoned uploads on the next upload from this session.
        foreach ($_SESSION['cms_banners'] ?? [] as $token => $entry) {
            if (time() - $entry['time'] > 3600) { cmsDiscardBanner($conn, $token); }
        }
        if (count($_SESSION['cms_banners'] ?? []) >= 10) { throw new InvalidArgumentException('Too many pending uploads. Close unused forms and try again later.'); }
        $uploaded = cmsUpload($newFiles, 'pages');
        if (!$uploaded) { throw new InvalidArgumentException('Select a banner image'); }
        $token = bin2hex(random_bytes(32));
        $_SESSION['cms_banners'][$token] = ['name'=>$uploaded, 'time'=>time()];
        cmsResponse('success', 'Banner uploaded', ['token'=>$token, 'image'=>$uploaded]);
    }
    if ($table === 'pages' && $action === 'discard_image') {
        $token = $_POST['bannerToken'] ?? '';
        if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token)) { throw new InvalidArgumentException('Invalid banner upload'); }
        cmsDiscardBanner($conn, $token);
        cmsResponse('success', 'Banner discarded');
    }
    if (!in_array($action, ['create','update','delete','clone'], true)) { throw new InvalidArgumentException('Invalid action'); }
    $id = $action === 'create' ? null : cmsId($_POST['cmsId'] ?? '');
    // Serialize these CMS endpoints per database, including hierarchy moves and image cleanup.
    $db = $conn->query('SELECT DATABASE() AS db')->fetch_assoc()['db'];
    $candidate = 'cms-' . substr(hash('sha256', (string) $db), 0, 48);
    if ((int) cmsQuery($conn, 'SELECT GET_LOCK(?,5) AS acquired', $candidate)->fetch_assoc()['acquired'] !== 1) { cmsResponse('error','CMS is busy. Try again.',null,409); }
    $lockName = $candidate;
    $conn->begin_transaction();
    $transaction = true;
    $old = $id === null ? null : cmsRow($conn, $table, $id, true);
    if ($id !== null && !$old) { throw new InvalidArgumentException('Record not found'); }
    if ($action === 'clone') {
        $id = cmsClone($conn, $config, $old, $newFiles, $sectionCopies);
    } elseif ($action === 'delete') {
        if ($table === 'page_sections' || $table === 'pages') { $oldFiles[] = $old['image']; }
        if ($table === 'pages') {
            $sectionFiles = array_column(cmsQuery($conn, 'SELECT image FROM page_sections WHERE page_id=? FOR UPDATE', $id)->fetch_all(MYSQLI_ASSOC), 'image');
        }
        // RESTRICT blocks deletion of referenced menus, parent items and linked pages.
        // Deleting an unlinked page cascades to its sections per the supplied schema.
        cmsQuery($conn, "DELETE FROM `$table` WHERE id=?", $id);
    } else {
        $v = cmsValues($config);
        cmsRelations($conn, $config, $v, $id, $old);
        if ($table === 'pages') {
            $upload = cmsBannerFromToken($conn);
            $previous = $old['image'] ?? null;
            $v['image'] = $upload ?? $previous;
            if (!$v['image']) { throw new InvalidArgumentException('Page banner image is required'); }
            if ($previous && $previous !== $v['image']) { $oldFiles[] = $previous; }
        }
        if ($table === 'page_sections') {
            $upload = cmsUpload($newFiles);
            $previous = $old['image'] ?? null;
            $remove = ($_POST['removeImage'] ?? '') === '1';
            $v['image'] = $upload ?? ($remove ? null : $previous);
            if ($previous && $previous !== $v['image']) { $oldFiles[] = $previous; }
        }
        $id = cmsSave($conn, $config, $v, $id);
    }
    $conn->commit();
    $transaction = false;
    if ($table === 'pages' && in_array($action, ['create','update'], true) && !empty($_POST['bannerToken'])) {
        unset($_SESSION['cms_banners'][$_POST['bannerToken']]);
    }
    // Remove old generated images only when no section still references them.
    foreach (array_unique($oldFiles) as $name) {
        if (!$name) { continue; }
        try {
            if ($table === 'pages') {
                if (!cmsQuery($conn, 'SELECT id FROM pages WHERE image=? LIMIT 1', $name)->fetch_assoc()) { cmsRemoveFiles([$name], 'pages'); }
            } else {
                if (!cmsQuery($conn, 'SELECT id FROM page_sections WHERE image=? LIMIT 1', $name)->fetch_assoc()) { cmsRemoveFiles([$name]); }
            }
        } catch (Throwable $e) { error_log('CMS image cleanup: ' . $e->getMessage()); }
    }
    foreach (array_unique($sectionFiles) as $name) {
        if (!$name) { continue; }
        try {
            if (!cmsQuery($conn, 'SELECT id FROM page_sections WHERE image=? LIMIT 1', $name)->fetch_assoc()) { cmsRemoveFiles([$name]); }
        } catch (Throwable $e) { error_log('CMS section image cleanup: ' . $e->getMessage()); }
    }
    $status = 'success';
    $message = $config['title'] . ' ' . ['create'=>'created','update'=>'updated','delete'=>'deleted','clone'=>'cloned'][$action] . ' successfully';
    $payload = ['id'=>$id]; $httpCode = 200;
} catch (Throwable $e) {
    if ($transaction) {
        try { $conn->rollback(); cmsRemoveFiles($newFiles, $table === 'pages' ? 'pages' : 'page_sections'); cmsRemoveFiles($sectionCopies); }
        catch (Throwable $rollbackError) { error_log('CMS rollback: ' . $rollbackError->getMessage()); }
    }
    $status = 'error'; $payload = null;
    if ($e instanceof InvalidArgumentException) { $message = $e->getMessage(); $httpCode = 422; }
    elseif ($e instanceof mysqli_sql_exception && $e->getCode() === 1062) { $message = 'Duplicate code or slug'; $httpCode = 409; }
    elseif ($e instanceof mysqli_sql_exception && $e->getCode() === 1451) { $message = 'This record has dependent records. Remove or reassign them before deleting.'; $httpCode = 409; }
    elseif ($e instanceof mysqli_sql_exception && $e->getCode() === 1000452) { $message = 'Selected related record no longer exists'; $httpCode = 409; }
    else { error_log('CMS: ' . $e->getMessage()); $message = 'Unable to complete CMS operation'; $httpCode = 500; }
} finally {
    if ($lockName !== null) {
        try { cmsQuery($conn, 'SELECT RELEASE_LOCK(?)', $lockName); }
        catch (Throwable $e) { error_log('CMS lock release: ' . $e->getMessage()); }
    }
}
cmsResponse($status,$message,$payload,$httpCode);
