<?php
declare(strict_types=1);

// m5_admin — product create/update/delete + sales report (contracts/admin.md).
// All endpoints need an admin: not logged in -> 401, not admin -> 403.

$rest   = $GLOBALS['__route']['rest'] ?? '';
$method = http_method();
$pdo    = db();

function admin_check(PDO $pdo): int
{
    if (empty($_SESSION['user_id'])) send_error(401, 'AUTH_REQUIRED');
    $stmt = $pdo->prepare('SELECT is_admin FROM users WHERE id = ?');
    $stmt->execute([(int) $_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user || (int) $user['is_admin'] !== 1) send_error(403, 'FORBIDDEN');
    return (int) $_SESSION['user_id'];
}

function admin_log(PDO $pdo, int $adminId, string $action): void
{
    db_insert_and_get_id($pdo, 'admin_log', [
        'admin_id' => $adminId, 'action' => $action, 'created_at' => gmdate('Y-m-d\TH:i:s\Z'),
    ]);
}

function admin_find(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT id, category_id, name, price, stock FROM products WHERE id = ?');
    $stmt->execute([$id]);
    $r = $stmt->fetch();
    if (!$r) return null;
    return ['id' => (int) $r['id'], 'category_id' => (int) $r['category_id'], 'name' => $r['name'],
            'price' => (float) $r['price'], 'stock' => (int) $r['stock']];
}

// Validate the JSON body; sends 422 on bad input, otherwise returns clean data.
function admin_input(PDO $pdo): array
{
    $b = json_body();
    $errors = [];
    $name = trim((string) ($b['name'] ?? ''));
    if ($name === '') $errors['name'] = 'required';
    if (!is_numeric($b['price'] ?? null) || $b['price'] < 0) $errors['price'] = 'must be >= 0';
    if (!is_numeric($b['stock'] ?? 0) || ($b['stock'] ?? 0) < 0) $errors['stock'] = 'must be >= 0';
    $stmt = $pdo->prepare('SELECT id FROM categories WHERE id = ?');
    $stmt->execute([(int) ($b['category_id'] ?? 0)]);
    if (!$stmt->fetch()) $errors['category_id'] = 'not found';
    if ($errors) send_error(422, 'VALIDATION', ['fields' => $errors]);

    return ['category_id' => (int) $b['category_id'], 'name' => $name,
            'price' => (float) $b['price'], 'stock' => (int) ($b['stock'] ?? 0)];
}

$adminId = admin_check($pdo);
$id = preg_match('#^/products/(\d+)$#', $rest, $m) ? (int) $m[1] : null;

if ($method === 'POST' && $rest === '/products') {
    $data = admin_input($pdo);
    $newId = db_insert_and_get_id($pdo, 'products', $data);
    admin_log($pdo, $adminId, "create product $newId");
    send_json(201, ['id' => $newId] + $data);
}

if ($method === 'PUT' && $id !== null) {
    if (!admin_find($pdo, $id)) send_error(404, 'NOT_FOUND');
    $d = admin_input($pdo);
    $pdo->prepare('UPDATE products SET category_id = ?, name = ?, price = ?, stock = ? WHERE id = ?')
        ->execute([$d['category_id'], $d['name'], $d['price'], $d['stock'], $id]);
    admin_log($pdo, $adminId, "update product $id");
    send_json(200, admin_find($pdo, $id));
}

if ($method === 'DELETE' && $id !== null) {
    if (!admin_find($pdo, $id)) send_error(404, 'NOT_FOUND');
    try {
        $pdo->prepare('DELETE FROM products WHERE id = ?')->execute([$id]);
    } catch (PDOException $e) {
        send_error(409, 'PRODUCT_IN_USE'); // still in a cart or an order
    }
    admin_log($pdo, $adminId, "delete product $id");
    send_json(200, ['deleted' => true]);
}

if ($method === 'GET' && $rest === '/reports/sales') {
    $rows = $pdo->query('SELECT order_id, user_id, total, created_at FROM v_sales ORDER BY order_id')->fetchAll();
    $data = array_map(fn($r) => ['order_id' => (int) $r['order_id'], 'user_id' => (int) $r['user_id'],
                                 'total' => (float) $r['total'], 'created_at' => $r['created_at']], $rows);
    send_json(200, ['data' => $data, 'revenue' => round(array_sum(array_column($data, 'total')), 2)]);
}

send_error(404, 'NOT_FOUND');