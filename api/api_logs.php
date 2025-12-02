<?php
require_once __DIR__ . '/config.php';
// POST create log, GET list (?user_id= or ?status=), PUT approve/reject ?id= & status=approved/rejected

$method = $_SERVER['REQUEST_METHOD'];
$pdo = getPDO();

if ($method === 'GET') {
    $user_id = isset($_GET['user_id']) ? (int)$_GET['user_id'] : null;
    $status = $_GET['status'] ?? null;
    $sql = "SELECT * FROM logs";
    $clauses = [];
    $params = [];
    if ($user_id) { $clauses[] = "user_id = :user_id"; $params['user_id'] = $user_id; }
    if ($status) { $clauses[] = "status = :status"; $params['status'] = $status; }
    if ($clauses) $sql .= " WHERE " . implode(' AND ', $clauses);
    $sql .= " ORDER BY date DESC, id DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    json_response($stmt->fetchAll());
}

if ($method === 'POST') {
    $data = getJsonInput();
    foreach (['user_id','date','start','end','activity','hours'] as $k) {
        if (empty($data[$k])) json_response(['error'=>"$k requerido"],400);
    }
    $stmt = $pdo->prepare("INSERT INTO logs (user_id, date, start, end, activity, hours, status) VALUES (:uid, :date, :start, :end, :activity, :hours, 'pending')");
    $stmt->execute([
        'uid'=>$data['user_id'],
        'date'=>$data['date'],
        'start'=>$data['start'],
        'end'=>$data['end'],
        'activity'=>$data['activity'],
        'hours'=>$data['hours']
    ]);
    json_response(['success'=>true,'id'=>$pdo->lastInsertId()],201);
}

if ($method === 'PUT') {
    parse_str(file_get_contents('php://input'), $putVars);
    $id = (int)($_GET['id'] ?? $putVars['id'] ?? 0);
    $status = $_GET['status'] ?? $putVars['status'] ?? null;
    if ($id<=0 || !$status) json_response(['error'=>'id y status requeridos'],400);
    if (!in_array($status, ['approved','rejected','pending'])) json_response(['error'=>'status inválido'],400);
    $stmt = $pdo->prepare("UPDATE logs SET status = :status, validation_date = NOW() WHERE id = :id");
    $stmt->execute(['status'=>$status,'id'=>$id]);
    if ($status === 'approved') {
        // actualizar approved_hours del pasante
        $stmt2 = $pdo->prepare("SELECT user_id, hours FROM logs WHERE id = :id");
        $stmt2->execute(['id'=>$id]);
        $l = $stmt2->fetch();
        if ($l) {
            $stmt3 = $pdo->prepare("UPDATE users SET approved_hours = approved_hours + :h WHERE id = :uid");
            $stmt3->execute(['h'=>$l['hours'],'uid'=>$l['user_id']]);
        }
    }
    json_response(['success'=>true]);
}

json_response(['error'=>'Método no soportado'],405);