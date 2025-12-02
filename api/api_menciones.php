<?php
require_once __DIR__ . '/config.php';
// CRUD simple para menciones

$method = $_SERVER['REQUEST_METHOD'];
$pdo = getPDO();

if ($method === 'GET') {
    $stmt = $pdo->query("SELECT * FROM menciones ORDER BY name");
    json_response($stmt->fetchAll());
}
if ($method === 'POST') {
    $data = getJsonInput();
    if (empty($data['name']) || empty($data['required_hours'])) json_response(['error'=>'Campos faltan'],400);
    $stmt = $pdo->prepare("INSERT INTO menciones (name, required_hours) VALUES (:name, :hours)");
    $stmt->execute(['name'=>$data['name'],'hours'=>$data['required_hours']]);
    json_response(['success'=>true,'id'=>$pdo->lastInsertId()],201);
}
if ($method === 'PUT') {
    parse_str(file_get_contents('php://input'), $putVars);
    $id = (int)($_GET['id'] ?? $putVars['id'] ?? 0);
    if ($id<=0) json_response(['error'=>'id requerido'],400);
    $data = $putVars ?: getJsonInput();
    $stmt = $pdo->prepare("UPDATE menciones SET name = :name, required_hours = :hours WHERE id = :id");
    $stmt->execute(['name'=>$data['name'],'hours'=>$data['required_hours'],'id'=>$id]);
    json_response(['success'=>true]);
}
if ($method === 'DELETE') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id<=0) json_response(['error'=>'id requerido'],400);
    // Limpiar usos en companies y users
    $stmt = $pdo->prepare("SELECT name FROM menciones WHERE id = :id");
    $stmt->execute(['id'=>$id]);
    $m = $stmt->fetch();
    if ($m) {
        $name = $m['name'];
        $db = getPDO();
        // eliminar la mención
        $stmt = $db->prepare("DELETE FROM menciones WHERE id = :id");
        $stmt->execute(['id'=>$id]);
        // actualizar companies: quitar la mención
        $rows = $db->query("SELECT id, menciones_requeridas FROM companies")->fetchAll();
        foreach ($rows as $r) {
            $arr = json_decode($r['menciones_requeridas'] ?? '[]', true);
            $new = array_values(array_filter($arr, function($x) use ($name){ return $x !== $name; }));
            $stmt2 = $db->prepare("UPDATE companies SET menciones_requeridas = :m WHERE id = :id");
            $stmt2->execute(['m'=>json_encode($new),'id'=>$r['id']]);
        }
        // actualizar users: si tienen esa mención, poner N/A
        $stmt3 = $db->prepare("UPDATE users SET mencion = 'N/A' WHERE mencion = :m");
        $stmt3->execute(['m'=>$name]);
        json_response(['success'=>true]);
    }
    json_response(['error'=>'Mención no encontrada'],404);
}
json_response(['error'=>'Método no soportado'],405);