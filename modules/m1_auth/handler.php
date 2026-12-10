
<?php

$pdo = db();
$method = http_method();
$route = trim($GLOBALS['__route']['rest'], '/');

if ($method === 'POST' && $route === 'register') {
    $data = json_body();

    $username = trim($data['username'] ?? '');
    $password = $data['password'] ?? '';
    $isAdmin = (int) !empty($data['is_admin']);

    $fields = [];

    if ($username === '') {
        $fields['username'] = 'required';
    }

    if ($password === '') {
        $fields['password'] = 'required';
    }

    if (!empty($fields)) {
        send_json(422, [
            'error' => 'VALIDATION',
            'fields' => $fields
        ]);
    }

    $stmt = $pdo->prepare(
        'SELECT id FROM users WHERE username = ?'
    );
    $stmt->execute([$username]);

    if ($stmt->fetch()) {
        send_json(409, ['error' => 'USERNAME_TAKEN']);
    }

    try {
        $id = db_insert_and_get_id($pdo, 'users', [
            'username' => $username,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'is_admin' => $isAdmin
        ]);
    } catch (PDOException $e) {
        if (in_array((string) $e->getCode(), ['23000', '23505'])) {
            send_json(409, ['error' => 'USERNAME_TAKEN']);
        }

        throw $e;
    }

    send_json(201, [
        'id' => (int) $id,
        'username' => $username,
        'is_admin' => $isAdmin
    ]);
}

if ($method === 'POST' && $route === 'login') {
    $data = json_body();

    $username = trim($data['username'] ?? '');
    $password = $data['password'] ?? '';

    $stmt = $pdo->prepare(
        'SELECT * FROM users WHERE username = ?'
    );
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        send_json(401, ['error' => 'INVALID_CREDENTIALS']);
    }

    session_regenerate_id(true);

    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['token'] = bin2hex(random_bytes(16));

    send_json(200, [
        'id' => (int) $user['id'],
        'username' => $user['username'],
        'is_admin' => (int) $user['is_admin'],
        'token' => $_SESSION['token']
    ]);
}

if ($method === 'POST' && $route === 'logout') {
    session_unset();
    session_destroy();

    send_json(200, ['ok' => true]);
}

if ($method === 'GET' && $route === 'me') {
    if (!isset($_SESSION['user_id'])) {
        send_json(401, ['error' => 'AUTH_REQUIRED']);
    }

    $stmt = $pdo->prepare(
        'SELECT id, username, is_admin FROM users WHERE id = ?'
    );
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();

    if (!$user) {
        send_json(401, ['error' => 'AUTH_REQUIRED']);
    }

    send_json(200, [
        'id' => (int) $user['id'],
        'username' => $user['username'],
        'is_admin' => (int) $user['is_admin']
    ]);
}

send_json(404, ['error' => 'NOT_FOUND']);
