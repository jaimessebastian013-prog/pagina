<?php
require_once __DIR__ . '/config.php';
// GET ?user1=&user2=  -> conversaciones entre dos usuarios
// GET ?user= -> lista de mensajes enviados/recibidos para ese usuario (opcional simpler)
// POST -> { sender_id, receiver_id, message }

$method = $_SERVER['REQUEST_METHOD'];
$pdo = getPDO();

if ($method === 'GET') {
    if (isset($_GET['user1']) && isset($_GET['user2'])) {
        $u1 = (int)$_GET['user1']; $u2 = (int)$_GET['user2'];
        $stmt = $pdo->prepare("SELECT * FROM chats WHERE (sender_id = :u1 AND receiver_id = :u2) OR (sender_id = :u2 AND receiver_id = :u1) ORDER BY timestamp ASC");
        $stmt->execute(['u1'=>$u1,'u2'=>$u2]);
        json_response($stmt->fetchAll());
    }
    if (isset($_GET['user'])) {
        $uid = (int)$_GET['user'];
        $stmt = $pdo->prepare("SELECT * FROM chats WHERE sender_id = :uid OR receiver_id = :uid ORDER BY timestamp DESC");
        $stmt->execute(['uid'=>$uid]);
        json_response($stmt->fetchAll());
    }
    json_response([],200);
}

if ($method === 'POST') {
    $data = getJsonInput();
    foreach (['sender_id','receiver_id','message'] as $k) if (empty($data[$k])) json_response(['error'=>"$k requerido"],400);
    $stmt = $pdo->prepare("INSERT INTO chats (sender_id, receiver_id, message) VALUES (:s,:r,:m)");
    $stmt->execute(['s'=>$data['sender_id'],'r'=>$data['receiver_id'],'m'=>$data['message']]);
    json_response(['success'=>true,'id'=>$pdo->lastInsertId()],201);
}

json_response(['error'=>'Método no soportado'],405);