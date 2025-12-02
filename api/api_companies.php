<?php
require_once __DIR__ . '/config.php';
// GET all or ?id=, POST create, PUT ?id= update, DELETE ?id=

$method = $_SERVER['REQUEST_METHOD'];
$pdo = getPDO();

if ($method === 'GET') {
    if (isset($_GET['id'])) {
        $stmt = $pdo->prepare("SELECT * FROM companies WHERE id = :id");
        $stmt->execute(['id' => (int)$_GET['id']]);
        $c = $stmt->fetch();
        if ($c) {
            $c['menciones_requeridas'] = json_decode($c['menciones_requeridas'] ?? '[]');
            json_response($c);
        }
        json_response(['error'=>'Empresa no encontrada'],404);
    }
    $stmt = $pdo->query("SELECT * FROM companies ORDER BY name");
    $rows = $stmt->fetchAll();
    foreach ($rows as &$r) $r['menciones_requeridas'] = json_decode($r['menciones_requeridas'] ?? '[]');
    json_response($rows);
}

if ($method === 'POST') {
    $data = getJsonInput();
    if (empty($data['name']) || !isset($data['cupo_disponible']) || empty($data['menciones_requeridas'])) {
        json_response(['error'=>'Campos obligatorios faltan'],400);
    }
    $stmt = $pdo->prepare("INSERT INTO companies (name, rif, location, contact, importance, menciones_requeridas, cupo_disponible) VALUES (:name, :rif, :location, :contact, :importance, :menciones, :cupo)");
    $stmt->execute([
        'name'=>$data['name'],
        'rif'=>$data['rif'] ?? null,
        'location'=>$data['location'] ?? null,
        'contact'=>$data['contact'] ?? null,
        'importance'=>$data['importance'] ?? 'media',
        'menciones'=>json_encode($data['menciones_requeridas']),
        'cupo'=> (int)$data['cupo_disponible']
    ]);
    json_response(['success'=>true,'id'=>$pdo->lastInsertId()],201);
}

if ($method === 'PUT') {
    parse_str(file_get_contents('php://input'), $putVars);
    $id = (int)($_GET['id'] ?? $putVars['id'] ?? 0);
    if ($id<=0) json_response(['error'=>'id requerido'],400);
    $data = $putVars ?: getJsonInput();
    $fields = [];
    $params = ['id'=>$id];
    $allowed = ['name','rif','location','contact','importance','cupo_disponible','menciones_requeridas'];
    foreach ($allowed as $k) {
        if (isset($data[$k])) {
            if ($k === 'menciones_requeridas') { $fields[] = "menciones_requeridas = :menciones"; $params['menciones'] = json_encode($data[$k]); }
            else { $fields[] = "$k = :$k"; $params[$k] = $data[$k]; }
        }
    }
    if (empty($fields)) json_response(['error'=>'Nada para actualizar'],400);
    $sql = "UPDATE companies SET ".implode(',',$fields)." WHERE id = :id";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    json_response(['success'=>true]);
}

if ($method === 'DELETE') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id<=0) json_response(['error'=>'id requerido'],400);
    $stmt = $pdo->prepare("DELETE FROM companies WHERE id = :id");
    $stmt->execute(['id'=>$id]);
    json_response(['success'=>true]);
}

json_response(['error'=>'Método no soportado'],405);