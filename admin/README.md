# CMS Management — AdminLTE 3 / PHP / MySQL 8

Based on the uploaded `products.php` and `product-src.php`: session login check, server-rendered DataTables list, Bootstrap 4 modal, AJAX GET and multipart POST, jQuery Validate, JSON status/message/data, CSRF, prepared statements, transaction and error handling.

## Installation

1. Back up the database and admin directory. The package does not replace the existing product files or modify the schema.
2. Copy ALL 12 PHP/JS files into the existing `admin/` directory alongside `products.php`, `product-src.php`, `admin.php`, `connection.php` and `plugins/`. The 8 module files use the 4 shared implementation files; do not copy the wrappers alone.
3. The view expects `$conn` from `admin.php`; endpoints load the existing `connection.php`, which must provide a mysqli `$conn`. PHP 8.2+ with mysqli (mysqlnd), mbstring, fileinfo and session is required. Existing AdminLTE assets and paths are reused exactly as in the product module. If the main layout already loads jQuery or Bootstrap, remove duplicate script imports in `cms-view.php` as appropriate for that layout.
4. Ensure the tables `menus`, `menu_items`, `pages`, `page_sections` exist. The pages table is assumed to have `id` BIGINT UNSIGNED, `title` VARCHAR(150), `slug` VARCHAR(150) UNIQUE, `content` TEXT NOT NULL, `status` (1/2), `created_at`, `updated_at`, matching your earlier pages definition. If creating from scratch, create `pages`, then `menus`, then `menu_items` and `page_sections`. Do not execute the supplied duplicate DROP/CREATE statements on a live database.
5. Add the four route mappings from `admin-routes.txt` to your existing allowlist and insert `sidebar-menu.txt` inside your AdminLTE sidebar navigation. Do not replace your whole admin.php or use an arbitrary query-string filename as an include path.
6. Create `admin/image/page-sections/` with ownership/permissions allowing the PHP worker to write (the upload code also attempts to create it). Configure the web server to serve this directory as static images only, never executable scripts. Configure `upload_max_filesize` >= 2M and `post_max_size` >= 8M. Example Linux command: `mkdir -p image/page-sections && chmod 755 image/page-sections` (set ownership to your deployment's PHP worker or appropriate writable group).
7. Open `admin.php?pg-url=menus`, `admin.php?pg-url=menu-items`, `admin.php?pg-url=pages`, `admin.php?pg-url=page-sections`.

## Behavior and assumptions

- Create, View, Edit, Clone, Delete and Active/In-Active status on every module. New records default to inactive, as in the product UI.
- Menu code and page slug are globally unique; section slug is unique per page. Names/titles generate editable codes/slugs on create. Menu codes/section types allow lowercase letters, digits, hyphens and underscores.
- Menu items can be top-level or nested. Parent must belong to the same menu. Cycles are rejected; moving an item with children to another menu is blocked. A menu item can use either a page link or custom URL, or neither for a heading. Related inactive records remain selectable for draft content.
- Cloning a menu copies its entire item tree, keeping page references. Cloning a page copies all sections and their physical images. Cloning a menu item copies only that item, not descendants; cloning a section copies its image. The new root record is inactive; child statuses are preserved when cloning menus/pages.
- Section image is optional and singular because the schema has one image column. The form supports preview, replace, and remove. New files use random names. Existing image fields are assumed to contain basenames relative to `admin/image/page-sections/`; older images stored elsewhere require migration or path adaptation. Only generated filenames are deleted automatically, after commit, and only if no other section references them.
- The schema restricts deleting menus with items, parent items with children, or pages linked by menu items. Deleting an unlinked page cascades to all its sections; the UI warns before doing so.
- Content is stored in textareas without rendering HTML in the admin. Before rendering publicly, escape plain text or sanitize HTML with a proper allowlist sanitizer. The storefront must resolve linked page slugs, honor active menus/items/pages/sections, order children by sort_order and id, and escape URLs and labels. Storefront rendering is not part of this package. Suggested section types are editable values, not implemented storefront templates.
- Page content is required by this form; section content is optional (limited to 2 MB by the module). A database-scoped MySQL named lock serializes writes through these endpoints; external writers must independently preserve hierarchy rules. Authentication follows the existing `login_id` convention; if the application has role/permission checks, apply its admin authorization guard to both shared files.

## Verification

PHP lint passed for all 11 PHP files; Node syntax check passed for the JS. Basic URL validation checks passed. Live MySQL integration, HTTP uploads and browser testing were not performed because the database, PHP mysqli/mbstring extensions, connection.php, main layout and AdminLTE assets were not available in the generation environment.

Recommended smoke tests: create a page, add two sections and an image, edit without replacing image, replace/remove image, create a menu with nested items, attempt a circular parent, attempt duplicate slugs, clone a menu and page, confirm FK-protected deletes fail, delete an unlinked page and verify section cleanup. Test with a non-admin/expired session as appropriate to your existing authorization scheme.
