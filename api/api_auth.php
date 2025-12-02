<?php
require_once __DIR__ . '/config.php';

// POST /api/auth.php?action=login  { email, password }
// GET  /api/auth.php?action=me
// POST /api/auth.php?action=logout
// POST /api/auth.php?action=reset { email }

$action = $_GET['action'] ?? '';

if ($action === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = getJsonInput();
    $email = $data['email'] ?? '';
    $password = $data['password'] ?? '';

    if (!$email || !$password) json_response(['success' => false, 'message' => 'Email y contraseña requeridos'], 400);

    $pdo = getPDO();
    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = :email LIMIT 1");
    $stmt->execute(['email' => $email]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['pass'])) {
        json_response(['success' => false, 'message' => 'Credenciales inválidas'], 401);
    }

    // actualizar lastLogin
    $stmt = $pdo->prepare("UPDATE users SET lastLogin = NOW() WHERE id = :id");
    $stmt->execute(['id' => $user['id']]);

    // guardar session (simple)
    $_SESSION['user_id'] = $user['id'];

    // devolver datos públicos del user
    unset($user['pass']);
    json_response(['success' => true, 'user' => $user]);
}

if ($action === 'me' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    if (empty($_SESSION['user_id'])) json_response(['logged' => false], 200);
    $pdo = getPDO();
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = :id LIMIT 1");
    $stmt->execute(['id' => $_SESSION['user_id']]);
    $user = $stmt->fetch();
    if ($user) { unset($user['pass']); json_response(['logged' => true, 'user' => $user]); }
    json_response(['logged' => false], 200);
}

if ($action === 'logout' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    session_unset();
    session_destroy();
    json_response(['success' => true, 'message' => 'Sesión cerrada']);
}

if ($action === 'reset' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = getJsonInput();
    $email = $data['email'] ?? '';
    if (!$email) json_response(['success' => false, 'message' => 'Email requerido'], 400);
    $pdo = getPDO();
    $stmt = $pdo->prepare("SELECT id,email FROM users WHERE email = :email LIMIT 1");
    $stmt->execute(['email' => $email]);
    $user = $stmt->fetch();
    if (!$user) {
        json_response(['success' => false, 'message' => 'Correo no registrado'], 404);
    }
    // En producción enviar email con token. Aquí devolvemos simulación.
    json_response(['success' => true, 'message' => 'Instrucciones enviadas (simulado).']);
}

json_response(['success' => false, 'message' => 'Acción no encontrada'], 404);