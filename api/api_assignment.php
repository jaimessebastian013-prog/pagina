<?php
require_once __DIR__ . '/config.php';
// POST ejecuta asignación automática (similar a la lógica JS)
// Responde con listado de asignaciones y no asignados.

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['error'=>'Método no soportado'],405);
}

$pdo = getPDO();

try {
    $pdo->beginTransaction();

    // obtener pasantes sin company
    $stmt = $pdo->query("SELECT * FROM users WHERE role = 'pasante' AND (company IS NULL OR company = '') ORDER BY CAST(average AS DECIMAL(5,2)) DESC");
    $students = $stmt->fetchAll();

    // empresas con cupo > 0
    $stmt = $pdo->query("SELECT * FROM companies WHERE cupo_disponible > 0");
    $companies = $stmt->fetchAll();
    // decode menciones
    foreach ($companies as &$c) {
        $c['menciones_requeridas'] = json_decode($c['menciones_requeridas'] ?? '[]', true);
    }

    // tutores (is_tutor)
    $tutorsStmt = $pdo->query("SELECT * FROM users WHERE role = 'supervisor' AND is_tutor = 1");
    $tutors = $tutorsStmt->fetchAll();

    // helper prestige score
    $getPrestige = function($imp) {
        if ($imp === 'alta') return 3;
        if ($imp === 'media') return 2;
        return 1;
    };

    $assignments = [];
    $unassigned = [];

    foreach ($students as $s) {
        $qualified = array_filter($companies, function($c) use ($s) {
            return ($c['cupo_disponible'] > 0) && in_array($s['mencion'], $c['menciones_requeridas']);
        });

        if (empty($qualified)) {
            $unassigned[] = $s['name'];
            continue;
        }

        // ordenar por prestigio
        usort($qualified, function($a,$b) use ($getPrestige) {
            return $getPrestige($b['importance']) - $getPrestige($a['importance']);
        });

        $best = $qualified[0];

        // encontrar supervisor de la empresa
        $stmt = $pdo->prepare("SELECT * FROM users WHERE role = 'supervisor' AND is_tutor = 0 AND company = :company LIMIT 1");
        $stmt->execute(['company'=>$best['name']]);
        $supervisor = $stmt->fetch();

        // seleccionar tutor con menor assigned_count
        $tutorSelected = null;
        if (!empty($tutors)) {
            usort($tutors, function($a,$b){ return ($a['assigned_count'] ?? 0) - ($b['assigned_count'] ?? 0); });
            $tutorSelected = $tutors[0];
            // incrementar contado local y en BD
            $stmt = $pdo->prepare("UPDATE users SET assigned_count = assigned_count + 1 WHERE id = :id");
            $stmt->execute(['id' => $tutorSelected['id']]);
            // reflect locally
            $tutors[0]['assigned_count'] = ($tutors[0]['assigned_count'] ?? 0) + 1;
        }

        // asignar al pasante
        $stmt = $pdo->prepare("UPDATE users SET company = :company, supervisor_id = :sup, tutor_id = :tut WHERE id = :id");
        $stmt->execute([
            'company' => $best['name'],
            'sup' => $supervisor['id'] ?? null,
            'tut' => $tutorSelected['id'] ?? null,
            'id' => $s['id']
        ]);

        // decrementar cupo
        $stmt = $pdo->prepare("UPDATE companies SET cupo_disponible = cupo_disponible - 1 WHERE id = :id");
        $stmt->execute(['id' => $best['id']]);

        $assignments[] = [
            'student' => $s['name'],
            'company' => $best['name'],
            'tutor' => $tutorSelected['name'] ?? 'N/A'
        ];

        // refresh companies list for iteration
        $stmt = $pdo->query("SELECT * FROM companies WHERE cupo_disponible > 0");
        $companies = $stmt->fetchAll();
        foreach ($companies as &$c) $c['menciones_requeridas'] = json_decode($c['menciones_requeridas'] ?? '[]', true);
    }

    $pdo->commit();
    json_response(['assignmentsMade' => $assignments, 'unassignedStudents' => $unassigned]);

} catch (Exception $e) {
    $pdo->rollBack();
    json_response(['error' => 'Error ejecutando asignación', 'detail' => $e->getMessage()], 500);
}