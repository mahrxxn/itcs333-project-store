<?php
declare(strict_types=1);

/**
 * m2_catalog — Product catalog module (read-only for shoppers).
 * Contract: contracts/catalog.md
 *
 *   GET /api/catalog/products            list (optional ?category_id=N, ?q=text)
 *   GET /api/catalog/products/{id}       one product, or 404 NOT_FOUND
 *   GET /api/catalog/categories          list of categories
 */

$rest   = $GLOBALS['__route']['rest'] ?? '';
$method = http_method();

// The catalog is read-only: only GET is allowed.
if ($method !== 'GET') {
    send_error(405, 'METHOD_NOT_ALLOWED');
}

/** Convert a database row into the exact product shape from the contract. */
function catalog_format_product(array $row): array
{
    return [
        'id'          => (int) $row['id'],
        'category_id' => (int) $row['category_id'],
        'name'        => (string) $row['name'],
        'price'       => (float) $row['price'],
        'stock'       => (int) $row['stock'],
    ];
}

/** GET /products — optional filters: category_id and q (search by name). */
function catalog_list_products(): void
{
    $sql    = 'SELECT id, category_id, name, price, stock FROM products';
    $where  = [];
    $params = [];

    $categoryId = param_id($_GET['category_id'] ?? null);
    if ($categoryId !== null) {
        $where[]  = 'category_id = ?';
        $params[] = $categoryId;
    }

    $search = trim((string) ($_GET['q'] ?? ''));
    if ($search !== '') {
        // LOWER() on both sides makes the search case-insensitive on
        // SQLite, MySQL and PostgreSQL alike.
        $where[]  = 'LOWER(name) LIKE ?';
        $params[] = '%' . strtolower($search) . '%';
    }

    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY id';

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $products = array_map('catalog_format_product', $stmt->fetchAll());

    send_json(200, ['data' => $products]);
}

/** GET /products/{id} — one product or 404. */
function catalog_get_product(int $id): void
{
    $stmt = db()->prepare('SELECT id, category_id, name, price, stock FROM products WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();

    if (!$row) {
        send_error(404, 'NOT_FOUND');
    }
    send_json(200, catalog_format_product($row));
}

/** GET /categories — all categories. */
function catalog_list_categories(): void
{
    $rows = db()->query('SELECT id, name FROM categories ORDER BY id')->fetchAll();

    $categories = [];
    foreach ($rows as $row) {
        $categories[] = ['id' => (int) $row['id'], 'name' => (string) $row['name']];
    }
    send_json(200, ['data' => $categories]);
}

// ---- Router: match the part of the URL after /api/catalog ----
if ($rest === '/products' || $rest === '/products/') {
    catalog_list_products();
} elseif (preg_match('#^/products/(\d+)$#', $rest, $match)) {
    catalog_get_product((int) $match[1]);
} elseif ($rest === '/categories' || $rest === '/categories/') {
    catalog_list_categories();
} else {
    send_error(404, 'NOT_FOUND');
}