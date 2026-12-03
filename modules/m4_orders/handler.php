<?php
declare(strict_types=1);

/**
 * ITCS333 Project starter — m4_orders handler (module under construction).
 * Implement the endpoints in contracts/ for your module.
 * The routing context is in $GLOBALS['__route'] ('area', 'rest', 'uri').
 * Use db() from src/db.php and the helpers in src/http.php.
 */

$rest = $GLOBALS['__route']['rest'] ?? '';

$method = http_method();
$pdo = db();

if (!isset($_SESSION['user_id'])) {
    send_error(401, 'AUTH_REQUIRED');
}

$userId = (int) $_SESSION['user_id'];

if ($method === 'GET' && $rest === '') {
    $stmt = $pdo->prepare(
        "SELECT id, total, created_at
         FROM orders
         WHERE user_id = ?
         ORDER BY id"
    );

    $stmt->execute([$userId]);
    $orders = $stmt->fetchAll();

    $data = [];

    foreach ($orders as $order) {
        $data[] = [
            'id' => (int) $order['id'],
            'total' => (float) $order['total'],
            'created_at' => $order['created_at']
        ];
    }

    send_json(200, ['data' => $data]);
}

if ($method === 'GET' && $rest !== '') {
    $id = (int) trim($rest, '/');

    $stmt = $pdo->prepare(
        "SELECT id, user_id, total, created_at
         FROM orders WHERE id = ?"
    );
    $stmt->execute([$id]);
    $order = $stmt->fetch();

    if (!$order) {
        send_error(404, 'NOT_FOUND');
    }

    $stmt = $pdo->prepare(
        "SELECT is_admin FROM users WHERE id = ?"
    );
    $stmt->execute([$userId]);
    $user = $stmt->fetch();

    if ((int) $order['user_id'] !== $userId && !$user['is_admin']) {
        send_error(403, 'FORBIDDEN');
    }

    $stmt = $pdo->prepare(
        "SELECT product_id, qty, unit_price
         FROM order_items WHERE order_id = ?"
    );
    $stmt->execute([$id]);
    $items = $stmt->fetchAll();

    $data = [];

    foreach ($items as $item) {
        $data[] = [
            'product_id' => (int) $item['product_id'],
            'qty' => (int) $item['qty'],
            'unit_price' => (float) $item['unit_price']
        ];
    }

    send_json(200, [
        'id' => (int) $order['id'],
        'user_id' => (int) $order['user_id'],
        'total' => (float) $order['total'],
        'created_at' => $order['created_at'],
        'items' => $data
    ]);
}

if ($method === 'POST' && $rest === '') {

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            "SELECT c.product_id, c.qty, p.price
             FROM cart_items c
             JOIN products p ON c.product_id = p.id
             WHERE c.user_id = ?
             ORDER BY c.id"
        );

        $stmt->execute([$userId]);
        $cart = $stmt->fetchAll();

        if (empty($cart)) {
            $pdo->rollBack();
            send_error(400, 'CART_EMPTY');
        }

        $total = 0;
        $items = [];

        foreach ($cart as $item) {
            $productId = (int) $item['product_id'];
            $qty = (int) $item['qty'];
            $price = (float) $item['price'];

            $stmt = $pdo->prepare(
                "UPDATE products
                 SET stock = stock - ?
                 WHERE id = ? AND stock >= ?"
            );

            $stmt->execute([$qty, $productId, $qty]);

            if ($stmt->rowCount() === 0) {
                $pdo->rollBack();
                send_error(409, 'INSUFFICIENT_STOCK', [
                    'product_id' => $productId
                ]);
            }

            $total += $qty * $price;

            $items[] = [
                'product_id' => $productId,
                'qty' => $qty,
                'unit_price' => $price
            ];
        }

        $total = round($total, 2);
        $createdAt = gmdate('Y-m-d\TH:i:s\Z');

        $orderId = db_insert_and_get_id($pdo, 'orders', [
            'user_id' => $userId,
            'total' => $total,
            'created_at' => $createdAt
        ]);

        foreach ($items as $item) {
            $stmt = $pdo->prepare(
                "INSERT INTO order_items
                 (order_id, product_id, qty, unit_price)
                 VALUES (?, ?, ?, ?)"
            );

            $stmt->execute([
                $orderId,
                $item['product_id'],
                $item['qty'],
                $item['unit_price']
            ]);
        }

        $stmt = $pdo->prepare(
            "DELETE FROM cart_items WHERE user_id = ?"
        );

        $stmt->execute([$userId]);

        $pdo->commit();

        send_json(201, [
            'id' => $orderId,
            'user_id' => $userId,
            'total' => $total,
            'created_at' => $createdAt,
            'items' => $items
        ]);

    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        send_error(500, 'INTERNAL_ERROR');
    }
}

send_error(501, 'NOT_IMPLEMENTED');