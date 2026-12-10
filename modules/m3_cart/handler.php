<?php
declare(strict_types=1);

// m3_cart — the logged-in user's shopping cart (contracts/cart.md).
//   GET    /api/cart        list my cart lines + total
//   POST   /api/cart        add a product      { product_id, qty }
//   PATCH  /api/cart/{id}   change quantity    { qty }
//   DELETE /api/cart/{id}   remove a line
// Every endpoint needs a logged-in user (401 AUTH_REQUIRED otherwise).

$rest   = $GLOBALS['__route']['rest'] ?? '';
$method = http_method();
$pdo    = db();

// Must be logged in; returns the user's id.
if (empty($_SESSION['user_id'])) send_error(401, 'AUTH_REQUIRED');
$userId = (int) $_SESSION['user_id'];

// Build one cart line in the contract shape.
function cart_line(int $id, int $productId, int $qty, float $price): array
{
    return ['id' => $id, 'product_id' => $productId, 'qty' => $qty,
            'unit_price' => $price, 'subtotal' => round($price * $qty, 2)];
}

// Load one of MY cart lines (with the product price), or null.
function cart_find(PDO $pdo, int $lineId, int $userId): ?array
{
    $stmt = $pdo->prepare('SELECT c.id, c.product_id, c.qty, p.price
                           FROM cart_items c JOIN products p ON p.id = c.product_id
                           WHERE c.id = ? AND c.user_id = ?');
    $stmt->execute([$lineId, $userId]);
    return $stmt->fetch() ?: null;
}

// qty must be a whole number >= 1; sends 422 otherwise.
function cart_qty(array $body): int
{
    $qty = $body['qty'] ?? null;
    if (!is_numeric($qty) || (int) $qty < 1) {
        send_error(422, 'VALIDATION', ['fields' => ['qty' => 'must be >= 1']]);
    }
    return (int) $qty;
}

$lineId = preg_match('#^/(\d+)$#', $rest, $m) ? (int) $m[1] : null;

// GET /api/cart — all my lines + total
if ($method === 'GET' && $rest === '') {
    $stmt = $pdo->prepare('SELECT c.id, c.product_id, c.qty, p.price
                           FROM cart_items c JOIN products p ON p.id = c.product_id
                           WHERE c.user_id = ? ORDER BY c.id');
    $stmt->execute([$userId]);
    $lines = [];
    $total = 0.0;
    foreach ($stmt->fetchAll() as $r) {
        $line = cart_line((int) $r['id'], (int) $r['product_id'], (int) $r['qty'], (float) $r['price']);
        $lines[] = $line;
        $total += $line['subtotal'];
    }
    send_json(200, ['data' => $lines, 'total' => round($total, 2)]);
}

// POST /api/cart — add a product (if it's already in my cart, add to its qty)
if ($method === 'POST' && $rest === '') {
    $body = json_body();
    $productId = param_id(isset($body['product_id']) ? (string) $body['product_id'] : null);
    if ($productId === null) {
        send_error(422, 'VALIDATION', ['fields' => ['product_id' => 'required']]);
    }
    $qty = cart_qty($body);

    $stmt = $pdo->prepare('SELECT price FROM products WHERE id = ?');
    $stmt->execute([$productId]);
    $product = $stmt->fetch();
    if (!$product) send_error(404, 'PRODUCT_NOT_FOUND');

    $stmt = $pdo->prepare('SELECT id, qty FROM cart_items WHERE user_id = ? AND product_id = ?');
    $stmt->execute([$userId, $productId]);
    $existing = $stmt->fetch();

    if ($existing) {
        $qty += (int) $existing['qty'];
        $id = (int) $existing['id'];
        $pdo->prepare('UPDATE cart_items SET qty = ? WHERE id = ?')->execute([$qty, $id]);
    } else {
        $id = db_insert_and_get_id($pdo, 'cart_items',
            ['user_id' => $userId, 'product_id' => $productId, 'qty' => $qty]);
    }
    send_json(201, cart_line($id, $productId, $qty, (float) $product['price']));
}

// PATCH /api/cart/{id} — change quantity
if ($method === 'PATCH' && $lineId !== null) {
    $qty  = cart_qty(json_body());
    $line = cart_find($pdo, $lineId, $userId);
    if (!$line) send_error(404, 'NOT_FOUND');
    $pdo->prepare('UPDATE cart_items SET qty = ? WHERE id = ?')->execute([$qty, $lineId]);
    send_json(200, cart_line($lineId, (int) $line['product_id'], $qty, (float) $line['price']));
}

// DELETE /api/cart/{id} — remove a line (only my own)
if ($method === 'DELETE' && $lineId !== null) {
    $stmt = $pdo->prepare('DELETE FROM cart_items WHERE id = ? AND user_id = ?');
    $stmt->execute([$lineId, $userId]);
    if ($stmt->rowCount() === 0) send_error(404, 'NOT_FOUND');
    send_json(200, ['deleted' => true]);
}

send_error(404, 'NOT_FOUND');