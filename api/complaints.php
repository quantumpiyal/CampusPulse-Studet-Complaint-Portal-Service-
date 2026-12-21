<?php
require_once 'config.php';

$method = $_SERVER['REQUEST_METHOD'];

// GET: Fetch all complaints for the Feed (sorted by priority & latest)
if ($method === 'GET') {
    $sql = "SELECT c.*, u.name AS author_name, d.name AS department_name,
            (SELECT COUNT(*) FROM votes v WHERE v.complaint_id = c.id) AS vote_count,
            (SELECT COUNT(*) FROM seen_logs s WHERE s.complaint_id = c.id) AS seen_count,
            (SELECT MAX(is_admin_seen) FROM seen_logs s WHERE s.complaint_id = c.id) AS admin_seen,
            (NOW() > c.sla_deadline AND c.status != 'Resolved') AS sla_breached
            FROM complaints c
            JOIN users u ON c.student_id = u.id
            JOIN departments d ON c.department_id = d.id
            ORDER BY FIELD(c.priority, 'Critical', 'High', 'Medium', 'Low'), c.created_at DESC";
    
    $complaints = $pdo->query($sql)->fetchAll();

    // Attach comments & audit logs to each complaint
    foreach ($complaints as &$c) {
        $stmtC = $pdo->prepare("SELECT cm.*, u.name AS author FROM comments cm JOIN users u ON cm.user_id = u.id WHERE cm.complaint_id = ? ORDER BY cm.created_at ASC");
        $stmtC->execute([$c['id']]);
        $c['comments'] = $stmtC->fetchAll();

        $stmtA = $pdo->prepare("SELECT * FROM audit_logs WHERE complaint_id = ? ORDER BY created_at ASC");
        $stmtA->execute([$c['id']]);
        $c['audit_logs'] = $stmtA->fetchAll();
    }

    echo json_encode($complaints);
    exit();
}

// POST: Lodge a new complaint (supports multipart/form-data for photo upload)
if ($method === 'POST') {
    $student_id  = $_POST['student_id'] ?? 2;
    $title       = trim($_POST['title'] ?? 'Service Issue');
    $description = trim($_POST['description'] ?? '');
    $category    = trim($_POST['category'] ?? 'Wi-Fi');
    $priority    = trim($_POST['priority'] ?? 'Medium');
    $sentiment   = trim($_POST['sentiment'] ?? 'Neutral');
    $building    = trim($_POST['building'] ?? 'SAC');
    $floor_label = trim($_POST['floor_label'] ?? 'Floor 3');
    $room_code   = trim($_POST['room_code'] ?? 'SAC302');

    if (!$description) {
        http_response_code(400);
        echo json_encode(["error" => "Complaint description is required."]);
        exit();
    }

    // Handle optional photo upload
    $photo_url = null;
    if (!empty($_FILES['photo']['name'])) {
        $ext = pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION);
        $filename = "cmp_" . time() . "_" . rand(100, 999) . "." . $ext;
        $target = "../uploads/" . $filename;
        if (move_uploaded_file($_FILES['photo']['tmp_name'], $target)) {
            $photo_url = "uploads/" . $filename;
        }
    }

    // Auto-route to department & calculate SLA deadline
    $stmtD = $pdo->prepare("SELECT id, name, target_sla_hours FROM departments WHERE routed_category = ? LIMIT 1");
    $stmtD->execute([$category]);
    $dept = $stmtD->fetch() ?: ['id' => 1, 'name' => 'IT Infrastructure', 'target_sla_hours' => 24];

    $code = "CMP-" . rand(1050, 9999);
    $sla_deadline = date('Y-m-d H:i:s', strtotime("+{$dept['target_sla_hours']} hours"));

    $stmt = $pdo->prepare("INSERT INTO complaints 
        (complaint_code, student_id, department_id, title, description, category, priority, sentiment, building, floor_label, room_code, photo_url, sla_deadline)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute([$code, $student_id, $dept['id'], $title, $description, $category, $priority, $sentiment, $building, $floor_label, $room_code, $photo_url, $sla_deadline]);
    $newId = $pdo->lastInsertId();

    // Initial Audit Log
    $stmtLog = $pdo->prepare("INSERT INTO audit_logs (complaint_id, status_label, note, updated_by) VALUES (?, 'Pending', ?, 'System Auto-Router')");
    $stmtLog->execute([$newId, "Complaint lodged and routed to {$dept['name']} (SLA: {$dept['target_sla_hours']}h)"]);

    http_response_code(201);
    echo json_encode(["success" => true, "complaint_id" => $newId, "complaint_code" => $code]);
    exit();
}

// PUT: Admin updates status or priority
if ($method === 'PUT') {
    $data = json_decode(file_get_contents("php://input"), true);
    $id       = $data['id'] ?? null;
    $status   = $data['status'] ?? null;
    $priority = $data['priority'] ?? null;
    $admin    = $data['updated_by'] ?? 'System Administrator';

    if (!$id) {
        http_response_code(400);
        echo json_encode(["error" => "Complaint ID is required."]);
        exit();
    }

    $stmt = $pdo->prepare("UPDATE complaints SET status = COALESCE(?, status), priority = COALESCE(?, priority) WHERE id = ?");
    $stmt->execute([$status, $priority, $id]);

    $note = "Updated status to " . ($status ?? 'unchanged') . ($priority ? " | Priority: $priority" : "");
    $stmtLog = $pdo->prepare("INSERT INTO audit_logs (complaint_id, status_label, note, updated_by) VALUES (?, ?, ?, ?)");
    $stmtLog->execute([$id, $status ?? 'Updated', $note, $admin]);

    echo json_encode(["success" => true]);
    exit();
}
?>