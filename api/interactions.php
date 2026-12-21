<?php
require_once 'config.php';

$data = json_decode(file_get_contents("php://input"), true);
$action       = $data['action'] ?? '';
$complaint_id = $data['complaint_id'] ?? null;
$user_id      = $data['user_id'] ?? null;

if (!$complaint_id || !$user_id) {
    http_response_code(400);
    echo json_encode(["error" => "complaint_id and user_id are required."]);
    exit();
}

if ($action === 'vote') {
    $check = $pdo->prepare("SELECT 1 FROM votes WHERE complaint_id = ? AND user_id = ?");
    $check->execute([$complaint_id, $user_id]);
    if ($check->fetch()) {
        $pdo->prepare("DELETE FROM votes WHERE complaint_id = ? AND user_id = ?")->execute([$complaint_id, $user_id]);
        echo json_encode(["voted" => false]);
    } else {
        $pdo->prepare("INSERT INTO votes (complaint_id, user_id) VALUES (?, ?)")->execute([$complaint_id, $user_id]);
        echo json_encode(["voted" => true]);
    }
} elseif ($action === 'seen') {
    $is_admin = !empty($data['is_admin']) ? 1 : 0;
    $stmt = $pdo->prepare("INSERT INTO seen_logs (complaint_id, user_id, is_admin_seen) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE is_admin_seen = GREATEST(is_admin_seen, VALUES(is_admin_seen))");
    $stmt->execute([$complaint_id, $user_id, $is_admin]);
    echo json_encode(["seen" => true, "admin_seen" => (bool)$is_admin]);
} elseif ($action === 'comment') {
    $body = trim($data['body'] ?? '');
    $is_admin = !empty($data['is_admin']) ? 1 : 0;
    $stmt = $pdo->prepare("INSERT INTO comments (complaint_id, user_id, body, is_admin_reply) VALUES (?, ?, ?, ?)");
    $stmt->execute([$complaint_id, $user_id, $body, $is_admin]);
    echo json_encode(["success" => true, "comment_id" => $pdo->lastInsertId()]);
} else {
    http_response_code(400);
    echo json_encode(["error" => "Invalid action."]);
}
?>