<?php
require_once __DIR__ . '/config.php';

// Rutas básicas (REST-like):
// GET    api/users.php             -> lista usuarios (opcional ?role=pasante etc.)
// GET    api/users.php?id=5        -> obtener usuario
// POST   api/users.php             -> crear usuario (json body)
// PUT    api/users.php?id=5        -> actualizar usuario (json body)
// DELETE api/users.php?id=5        -> eliminar usuario
// POST   api/users.php?action=uploadAvatar&id=5  -> subir avatar multipart/form-data (file 'avatar')

$method = $_SERVER['REQUEST_METHOD'];
$pdo = getPDO();

if ($method === 'GET') {
    if (isset($_GET['id'])) {
        $id = (int)$_GET['id'];
        $stmt = $pdo->prepare("SELECT * FROM users WHERE id = :id");
        $stmt->execute(['id' => $id]);
        $user = $stmt->fetch();
        if ($user) { unset($user['pass']); json_response($user); }
        json_response(['error' => 'Usuario no encontrado'], 404);
    }

    // filtros simples
    $role = $_GET['role'] ?? null;
    if ($role) {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE role = :role ORDER BY name");
        $stmt->execute(['role' => $role]);
    } else {
        $stmt = $pdo->query("SELECT * FROM users ORDER BY name");
    }
    $users = $stmt->fetchAll();
    foreach ($users as &$u) unset($u['pass']);
    json_response($users);
}

if ($method === 'POST') {
    if (isset($_GET['action']) && $_GET['action'] === 'uploadAvatar') {
        $id = (int)($_GET['id'] ?? 0);
        if ($id <= 0) json_response(['error' => 'id requerido'], 400);
        if (!isset($_FILES['avatar'])) json_response(['error' => 'Archivo avatar requerido'], 400);

        $file = $_FILES['avatar'];
        if ($file['error'] !== UPLOAD_ERR_OK) json_response(['error' => 'Error subiendo archivo'], 400);
        if ($file['size'] > 2 * 1024 * 1024) json_response(['error' => 'Máx 2MB']);

        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg','jpeg','png','webp'])) json_response(['error' => 'Formato no permitido'], 400);

        $uploadDir = __DIR__ . '/../uploads/avatars';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
        $filename = 'avatar_u' . $id . '_' . time() . '.' . $ext;
        $target = $uploadDir . '/' . $filename;
        if (!move_uploaded_file($file['tmp_name'], $target)) json_response(['error' => 'No se pudo mover el archivo'], 500);

        $url = '/uploads/avatars/' . $filename; // ajustar según host
        $stmt = $pdo->prepare("UPDATE users SET avatar_url = :url WHERE id = :id");
        $stmt->execute(['url' => $url, 'id' => $id]);

        json_response(['success' => true, 'avatar_url' => $url]);
    }

    $data = getJsonInput();
    // validaciones mínimas
    if (empty($data['name']) || empty($data['email']) || empty($data['pass']) || empty($data['role'])) {
        json_response(['error' => 'Campos obligatorios faltan'], 400);
    }
    // verificar email único
    $stmt = $pdo->prepare("SELECT id FROM users WHERE email = :email");
    $stmt->execute(['email' => $data['email']]);
    if ($stmt->fetch()) json_response(['error' => 'Email ya existe'], 409);

    $passwordHash = password_hash($data['pass'], PASSWORD_DEFAULT);
    $stmt = $pdo->prepare("INSERT INTO users (name, email, pass, role, is_tutor, phone, company, cedula, mencion, average, target_hours, avatar) VALUES
        (:name, :email, :pass, :role, :is_tutor, :phone, :company, :cedula, :mencion, :average, :target_hours, :avatar)");
    $stmt->execute([
        'name' => $data['name'],
        'email' => $data['email'],
        'pass' => $passwordHash,
        'role' => $data['role'],
        'is_tutor' => !empty($data['is_tutor']) ? 1 : 0,
        'phone' => $data['phone'] ?? null,
        'company' => $data['company'] ?? null,
        'cedula' => $data['cedula'] ?? null,
        'mencion' => $data['mencion'] ?? 'N/A',
        'average' => isset($data['average']) ? $data['average'] : 0,
        'target_hours' => isset($data['target_hours']) ? $data['target_hours'] : 420,
        'avatar' => strtoupper(substr($data['name'],0,2))
    ]);
    json_response(['success' => true, 'id' => $pdo->lastInsertId()], 201);
}

if ($method === 'PUT') {
    parse_str(file_get_contents('php://input'), $putVars);
    $id = (int)($_GET['id'] ?? $putVars['id'] ?? 0);
    if ($id <= 0) json_response(['error' => 'id requerido'], 400);
    $data = $putVars ?: getJsonInput();
    $fields = [];
    $params = ['id' => $id];
    $allowed = ['name','role','phone','company','mencion','average','target_hours','supervisor_id','tutor_id'];
    foreach ($allowed as $f) {
        if (isset($data[$f])) { $fields[] = "$f = :$f"; $params[$f] = $data[$f]; }
    }
    if (empty($fields)) json_response(['error' => 'Nada para actualizar'], 400);
    $sql = "UPDATE users SET " . implode(',', $fields) . " WHERE id = :id";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    json_response(['success' => true]);
}

if ($method === 'DELETE') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) json_response(['error' => 'id requerido'], 400);
    $stmt = $pdo->prepare("DELETE FROM users WHERE id = :id");
    $stmt->execute(['id' => $id]);
    json_response(['success' => true]);
}

json_response(['error' => 'Método no soportado'], 405);