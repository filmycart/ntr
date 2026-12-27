<?php
// Only these hard-coded table/column identifiers are used to construct SQL.
function cmsConfig(string $module): array
{
    $configs = [
        'menus' => [
            'title' => 'Menu', 'plural' => 'Menus', 'endpoint' => 'menu-src.php',
            'fields' => [
                'name' => ['Name', 'text', 100, true],
                'code' => ['Code', 'code', 50, true],
                'status' => ['Status', 'status', 0, true],
            ],
            'columns' => ['id'=>'ID','name'=>'Name','code'=>'Code','item_count'=>'Items','status'=>'Status'],
            'list' => 'SELECT m.*, (SELECT COUNT(*) FROM menu_items i WHERE i.menu_id=m.id) AS item_count FROM menus m ORDER BY m.id DESC',
            'unique' => 'code', 'source' => 'name',
        ],
        'menu_items' => [
            'title' => 'Menu Item', 'plural' => 'Menu Items', 'endpoint' => 'menu-item-src.php',
            'fields' => [
                'menu_id' => ['Menu', 'menu', 0, true],
                'parent_id' => ['Parent Item', 'parent', 0, false],
                'label' => ['Label', 'text', 100, true],
                'group' => ['Group', 'text', 50, true],
                'url' => ['Custom URL', 'url', 500, false],
                'page_id' => ['Linked Page', 'page', 0, false],
                'sort_order' => ['Sort Order', 'number', 0, true],
                'status' => ['Status', 'status', 0, true],
            ],
            'columns' => ['id'=>'ID','menu_name'=>'Menu','parent_label'=>'Parent','label'=>'Label','url'=>'URL','page_title'=>'Page','sort_order'=>'Sort Order','status'=>'Status'],
            'list' => 'SELECT i.*,m.name AS menu_name,p.label AS parent_label,pg.title AS page_title FROM menu_items i JOIN menus m ON m.id=i.menu_id LEFT JOIN menu_items p ON p.id=i.parent_id LEFT JOIN pages pg ON pg.id=i.page_id ORDER BY i.id DESC',
            'source' => 'label',
        ],
        'pages' => [
            'title' => 'Page', 'plural' => 'Pages', 'endpoint' => 'page-src.php',
            'fields' => [
                'title' => ['Title', 'text', 150, true],
                'slug' => ['Slug', 'slug', 150, true],
                'image' => ['Page Banner Image', 'image', 0, true],
                'content' => ['Content', 'textarea', 0, true],
                'status' => ['Status', 'status', 0, true],
            ],
            'columns' => ['id'=>'ID','title'=>'Title','slug'=>'Slug','image'=>'Banner','section_count'=>'Sections','status'=>'Status'],
            'list' => 'SELECT p.*, (SELECT COUNT(*) FROM page_sections s WHERE s.page_id=p.id) AS section_count FROM pages p ORDER BY p.id DESC',
            'unique' => 'slug', 'source' => 'title',
        ],
        'page_sections' => [
            'title' => 'Page Section', 'plural' => 'Page Sections', 'endpoint' => 'page-section-src.php',
            'fields' => [
                'page_id' => ['Page', 'page', 0, true],
                'title' => ['Title', 'text', 150, true],
                'slug' => ['Slug', 'slug', 150, true],
                'subtitle' => ['Subtitle', 'text', 255, false],
                'section_type' => ['Section Type', 'code', 50, true],
                'image' => ['Section Image', 'image', 0, false],
                'button_text' => ['Button Text', 'text', 100, false],
                'button_url' => ['Button URL', 'url', 500, false],
                'css_class' => ['CSS Class', 'css', 150, false],
                'sort_order' => ['Sort Order', 'number', 0, true],
                'status' => ['Status', 'status', 0, true],
                'content' => ['Content', 'textarea', 0, false],
            ],
            'columns' => ['id'=>'ID','page_title'=>'Page','title'=>'Title','slug'=>'Slug','section_type'=>'Type','image'=>'Image','sort_order'=>'Sort Order','status'=>'Status'],
            'list' => 'SELECT s.*,p.title AS page_title FROM page_sections s JOIN pages p ON p.id=s.page_id ORDER BY s.id DESC',
            'unique' => 'slug', 'source' => 'title',
        ],
    ];
    if (!isset($configs[$module])) { throw new LogicException('Unknown CMS module'); }
    $config = $configs[$module];
    $config['table'] = $module;
    $config['route'] = str_replace('_', '-', $module);
    return $config;
}

function cmsEscape($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function cmsImageName($value): bool
{
    return is_string($value) && preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.-]{0,249}\.(?:jpg|jpeg|png|webp)$/iD', $value) === 1;
}
