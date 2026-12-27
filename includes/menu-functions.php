<?php

function menuEscape($value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

/**
 * Get all active menus and menu items.
 */
function getMenus($conn): array
{
    $sql = "
        SELECT
            m.id AS menu_id,
            m.name AS menu_name,
            m.code AS menu_code,

            mi.id AS menu_item_id,
            mi.group,
            mi.parent_id,
            mi.label,
            mi.url,
            mi.page_id,
            mi.sort_order,

            p.title AS page_title,
            p.slug AS page_slug

        FROM menus AS m

        LEFT JOIN menu_items AS mi
            ON mi.menu_id = m.id
            AND mi.status = 1

        LEFT JOIN pages AS p
            ON p.id = mi.page_id
            AND p.status = 1

        WHERE m.status = 1

        ORDER BY
            m.id,
            mi.sort_order,
            mi.id
    ";

    $result = $conn->query($sql);

    $menus = [];

    while ($row = $result->fetch_assoc()) {
        $menuId = $row['menu_id'];

        if (!isset($menus[$menuId])) {

            $menus[$menuId] = [
                'id'    => $menuId,
                'name'  => $row['menu_name'],
                'code'  => $row['menu_code'],
                'items' => []
            ];
        }

        if ($row['menu_item_id'] === null) {
            continue;
        }

        // Do not display links to inactive pages.
        if (
            $row['page_id'] !== null &&
            $row['page_slug'] === null
        ) {
            continue;
        }

        $menus[$menuId]['items'][] = [
            'id'         => $row['menu_item_id'],
            'parent_id'  => $row['parent_id'],
            'group'      => $row['group'],
            'label'      => $row['label'],
            'url'        => $row['url'],
            'page_id'    => $row['page_id'],
            'page_title' => $row['page_title'],
            'page_slug'  => $row['page_slug'],
            'sort_order' => $row['sort_order']
        ];
    }

    return $menus;
}

/**
 * Convert flat menu items into a nested tree.
 */
function buildMenuTree(
    array $items,
    $parentId = null,
    array $visited = []
): array {

    $tree = [];

    foreach ($items as $item) {
        if (
            (string) $item['parent_id'] !==
            (string) $parentId
        ) {
            continue;
        }

        $id = (string) $item['id'];

        // Prevent circular parent relationships.
        if (isset($visited[$id])) {
            continue;
        }

        $path = $visited;
        $path[$id] = true;

        $item['children'] = buildMenuTree(
            $items,
            $id,
            $path
        );

        $tree[] = $item;
    }

    return $tree;
}

/**
 * Validate custom navigation URLs.
 */
function safeMenuUrl($value): string
{
    $url = trim((string) $value);

    if (
        $url === '' ||
        preg_match('/[\x00-\x20\x7f\\\\]/', $url) ||
        strpos($url, '//') === 0
    ) {
        return '#';
    }

    $scheme = parse_url($url, PHP_URL_SCHEME);

    if ($scheme === false) {
        return '#';
    }

    if ($scheme !== null) {

        if (
            !in_array(
                strtolower($scheme),
                ['http', 'https'],
                true
            ) ||
            !filter_var($url, FILTER_VALIDATE_URL)
        ) {
            return '#';
        }
    }

    return $url;
}

/**
 * Generate menu item URL.
 */
function getMenuUrl(array $item): string
{
    if (!empty($item['page_slug'])) {

        return 'page.php?slug=' .
            rawurlencode($item['page_slug']);
    }

    return safeMenuUrl($item['url'] ?? '');
}

/**
 * Find menu by unique code.
 */
/*function getMenuByCode(
    array $menus,
    string $code
): array {

    foreach ($menus as $menu) {

        if ($menu['code'] === $code) {
            return buildMenuTree($menu['items']);
        }
    }

    return [];
}*/

/**
 * Find menu by unique code and optional group.
 */
function getMenuByCode(
    array $menus,
    string $code,
    ?string $group = null
): array {

    foreach ($menus as $menu) {

        if ($menu['code'] === $code) {

            $items = $menu['items'] ?? [];

            if ($group !== null) {

                $items = array_filter(
                    $items,
                    function ($item) use ($group) {
                        return strcasecmp(
                            $item['group'] ?? '',
                            $group
                        ) === 0;
                    }
                );
            }

            return buildMenuTree(array_values($items));
        }
    }

    return [];
}

function renderMenu(
    array $items,
    int $level = 0
): void {

    foreach ($items as $item) {

        $label = menuEscape($item['label']);

        $url = menuEscape(getMenuUrl($item));

        $hasChildren = !empty($item['children']);

        $liClass = $level === 0
            ? 'nav-item'
            : 'dropdown-submenu';

        $linkClass = $level === 0
            ? 'nav-link'
            : 'dropdown-item';

        if ($hasChildren) {
            $liClass .= ' dropdown';
        }

        echo '<li class="' . $liClass . '">';
        echo '<a class="' . $linkClass . '"
                 href="' . $url . '">'
                 . $label .
             '</a>';

        if ($hasChildren) {
            echo '<button type="button"
                    class="btn btn-sm menu-toggle"
                    aria-label="Toggle submenu"
                    aria-expanded="false">
                    <i class="fa fa-angle-down"></i>
                  </button>';

            echo '<ul class="dropdown-menu">';
            renderMenu(
                $item['children'],
                $level + 1
            );
            echo '</ul>';
        }
        echo '</li>';
    }
}

/** Render the header menu as touch-friendly, native expandable lists. */
function renderMobileMenu(array $items): void
{
    foreach ($items as $item) {
        $label = menuEscape($item['label']);
        $url = menuEscape(getMenuUrl($item));
        if (!empty($item['children'])) {
            echo '<li><details><summary>' . $label . '</summary><ul>';
            if (getMenuUrl($item) !== '#') {
                echo '<li><a href="' . $url . '">View ' . $label . '</a></li>';
            }
            renderMobileMenu($item['children']);
            echo '</ul></details></li>';
        } else {
            echo '<li><a href="' . $url . '">' . $label . '</a></li>';
        }
    }
}
