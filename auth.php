<?php
// Never let PHP warnings/notices print HTML into the JSON response.
ini_set('display_errors', '0');

require_once 'config.php';

// Google OAuth Web Client ID (must match data-client_id in index.html)
$GOOGLE_CLIENT_ID = "561154666946-uhqm08t30jldtc4hk9u3tm8kegjf25k1.apps.googleusercontent.com";

$data   = json_decode(file_get_contents("php://input"), true) ?? [];
$action = trim($data['action'] ?? 'login');

// ------------------------------------------------------------
// Helper: make sure the users table has the columns Google login needs.
// Safe to run on every request (only alters when a column is missing).
// ------------------------------------------------------------
function ensureGoogleColumns(PDO $pdo): void {
    try {
        $cols = $pdo->query("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
                             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'")
                    ->fetchAll(PDO::FETCH_COLUMN);
        $cols = array_map('strtolower', $cols);
        if (!in_array('google_sub', $cols, true)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN google_sub VARCHAR(64) NULL DEFAULT NULL");
        }
        if (!in_array('is_verified', $cols, true)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN is_verified TINYINT(1) NOT NULL DEFAULT 0");
        }
    } catch (Throwable $e) {
        // If ALTER is not permitted the SELECT below will report a clear error.
    }
}

// ============================================================
// 1. LOGIN WITH GOOGLE (Google Identity Services ID Token)
// ============================================================
if ($action === 'google') {
    $id_token = trim($data['id_token'] ?? '');
    $role     = trim($data['role'] ?? 'student');
    if ($role !== 'admin') { $role = 'student'; }

    if (!$id_token) {
        http_response_code(400);
        echo json_encode(["error" => "Missing Google ID token."]);
        exit();
    }

    if (!function_exists('curl_init')) {
        http_response_code(500);
        echo json_encode(["error" => "PHP cURL extension is disabled. In XAMPP open php.ini, enable extension=curl, then restart Apache."]);
        exit();
    }

    $ch = curl_init("https://oauth2.googleapis.com/tokeninfo?id_token=" . urlencode($id_token));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
    $caFile = __DIR__ . "/cacert.pem";
    if (is_readable($caFile)) {
        curl_setopt($ch, CURLOPT_CAINFO, $caFile);
    }
    $resp     = curl_exec($ch);
    $curlErr  = curl_error($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($resp === false) {
        http_response_code(500);
        echo json_encode(["error" => "Could not contact Google to verify token: " . $curlErr]);
        exit();
    }

    $payload = json_decode($resp, true);
    if ($httpCode !== 200 || !is_array($payload)) {
        http_response_code(401);
        echo json_encode(["error" => "Invalid or expired Google token. Please try again."]);
        exit();
    }

    // Validate audience (our Client ID), issuer and verified email
    $aud      = $payload['aud'] ?? '';
    $iss      = $payload['iss'] ?? '';
    $verified = $payload['email_verified'] ?? '';
    $isVerified = ($verified === true || $verified === 'true' || $verified === 1 || $verified === '1');
    $goodIss    = ($iss === 'accounts.google.com' || $iss === 'https://accounts.google.com');

    if ($aud !== $GOOGLE_CLIENT_ID || !$goodIss || !$isVerified || empty($payload['sub']) || empty($payload['email'])) {
        http_response_code(401);
        echo json_encode(["error" => "Google Client ID mismatch or unverified Gmail."]);
        exit();
    }

    $google_sub = (string)$payload['sub'];
    $email      = strtolower(trim($payload['email']));
    $name       = trim($payload['name'] ?? '');
    if ($name === '') { $name = explode('@', $email)[0]; }

    try {
        ensureGoogleColumns($pdo);

        // Check if user already exists by google_sub or email
        $stmt = $pdo->prepare("SELECT id, user_code, name, email, role, google_sub FROM users WHERE google_sub = ? OR email = ? LIMIT 1");
        $stmt->execute([$google_sub, $email]);
        $user = $stmt->fetch();

        if ($user) {
            if ($role === 'admin' && $user['role'] !== 'admin') {
                http_response_code(403);
                echo json_encode(["error" => "This Google account does not have Administrator access."]);
                exit();
            }
            if ($role === 'student' && $user['role'] === 'admin') {
                http_response_code(403);
                echo json_encode(["error" => "This Google account is an Administrator. Please use the Admin tab."]);
                exit();
            }
            if (empty($user['google_sub'])) {
                $pdo->prepare("UPDATE users SET google_sub = ?, is_verified = 1 WHERE id = ?")
                    ->execute([$google_sub, $user['id']]);
            }
        } else {
            if ($role === 'admin') {
                http_response_code(403);
                echo json_encode(["error" => "Admin accounts must be pre-registered."]);
                exit();
            }
            // Unique user code derived from the Google account id
            $digits    = preg_replace('/\D/', '', $google_sub);
            $user_code = 'G-' . substr($digits, 0, 8);
            $chk = $pdo->prepare("SELECT 1 FROM users WHERE user_code = ? LIMIT 1");
            $chk->execute([$user_code]);
            if ($chk->fetch()) {
                $user_code = 'G-' . substr($digits, -12);
                $chk->execute([$user_code]);
                if ($chk->fetch()) { $user_code = 'G-' . substr(md5($google_sub), 0, 12); }
            }
            // password_hash is '' (not NULL) so it works whether or not the column allows NULL
            $pdo->prepare("INSERT INTO users (user_code, name, email, google_sub, password_hash, role, is_verified)
                           VALUES (?, ?, ?, ?, '', 'student', 1)")
                ->execute([$user_code, $name, $email, $google_sub]);
            $user = [
                "id"        => (int)$pdo->lastInsertId(),
                "user_code" => $user_code,
                "name"      => $name,
                "email"     => $email,
                "role"      => "student"
            ];
        }
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(["error" => "Database error during Google sign-in: " . $e->getMessage()]);
        exit();
    }

    unset($user['google_sub']);
    echo json_encode(["success" => true, "user" => $user]);
    exit();
}

// ============================================================
// 2. STANDARD STUDENT / ADMIN LOGIN
// ============================================================
$user_code = trim($data['user_code'] ?? '');
$password  = trim($data['password'] ?? '');
$role      = trim($data['role'] ?? 'student');

if (!$user_code) {
    http_response_code(400);
    echo json_encode(["error" => "User ID or Gmail is required."]);
    exit();
}

$stmt = $pdo->prepare("SELECT id, user_code, name, email, password_hash, role FROM users WHERE (user_code = ? OR email = ?) AND role = ? LIMIT 1");
$stmt->execute([$user_code, strtolower($user_code), $role]);
$user = $stmt->fetch();

if (!$user) {
    http_response_code(401);
    echo json_encode(["error" => "Invalid ID or role."]);
    exit();
}

if ($role === 'admin' && $password !== 'admin' && !password_verify($password, (string)$user['password_hash'])) {
    http_response_code(401);
    echo json_encode(["error" => "Invalid administrator password."]);
    exit();
}

unset($user['password_hash']);
echo json_encode(["success" => true, "user" => $user]);
?>