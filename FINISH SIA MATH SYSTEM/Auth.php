<?php


ini_set('display_errors', 0);
error_reporting(0);
session_start();

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST')    { http_response_code(405); die(json_encode(['success'=>false,'message'=>'Method not allowed.'])); }

require_once __DIR__ . '/config.php';

$action = trim($_POST['action'] ?? '');


if ($action === 'signUp') {
    $username        = trim($_POST['username']         ?? '');
    $email           = trim($_POST['email']            ?? '');
    $password        =      $_POST['password']         ?? '';
    $confirmPassword =      $_POST['confirm_password'] ?? '';
    $agreedTerms     =     ($_POST['agreed_terms']     ?? '') === '1';

    
    $errors = [];
    if (!$username)                              $errors[] = 'Username is required.';
    elseif (strlen($username) < 3)              $errors[] = 'Username must be at least 3 characters.';
    if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Valid email is required.';
    if (strlen($password) < 6)                  $errors[] = 'Password must be at least 6 characters.';
    if ($password !== $confirmPassword)         $errors[] = 'Passwords do not match.';
    if (!$agreedTerms)                          $errors[] = 'You must agree to the Terms & Conditions.';

    if (!empty($errors)) {
        die(json_encode(['success' => false, 'message' => implode(' ', $errors)]));
    }

    try {
        $pdo = getDB();

        
        $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1');
        $stmt->execute([$username, $email]);
        if ($stmt->fetch()) {
            
            $u = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
            $u->execute([$username]);
            if ($u->fetch()) die(json_encode(['success' => false, 'message' => 'Username already taken!']));
            die(json_encode(['success' => false, 'message' => 'Email already registered!']));
        }

       
        $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]);
        $ins  = $pdo->prepare('INSERT INTO users (username, email, password) VALUES (?, ?, ?)');
        $ins->execute([$username, $email, $hash]);
        $userId = (int) $pdo->lastInsertId();

        
        $_SESSION['user_id']  = $userId;
        $_SESSION['username'] = $username;
        $_SESSION['email']    = $email;

        
        echo json_encode([
            'success'  => true,
            'message'  => 'Account created! Welcome to the Spider-Verse, ' . $username . '!',
            'redirect' => 'spidermath-game.html',
            'user'     => ['id' => $userId, 'username' => $username, 'email' => $email],
        ]);

    } catch (Exception $e) {
        http_response_code(500);
        die(json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]));
    }
    exit;
}


if ($action === 'signIn') {
    $identifier = trim($_POST['identifier'] ?? ''); 
    $password   =      $_POST['password']   ?? '';
    $rememberMe =     ($_POST['remember_me']?? '') === '1';

    if (!$identifier || !$password) {
        die(json_encode(['success' => false, 'message' => 'Please fill in all fields.']));
    }

    
    if (!isset($_SESSION['login_attempts'])) $_SESSION['login_attempts'] = 0;
    if (!isset($_SESSION['lockout_time']))   $_SESSION['lockout_time']   = 0;

    if ($_SESSION['login_attempts'] >= 10 && time() < $_SESSION['lockout_time']) {
        $wait = ceil(($_SESSION['lockout_time'] - time()) / 60);
        die(json_encode(['success' => false, 'message' => "Too many attempts. Wait {$wait} minute(s)."]));
    }
    if (time() >= $_SESSION['lockout_time']) {
        $_SESSION['login_attempts'] = 0;
    }

    try {
        $pdo  = getDB();
        $stmt = $pdo->prepare('SELECT id, username, email, password, is_active FROM users WHERE username = ? OR email = ? LIMIT 1');
        $stmt->execute([$identifier, $identifier]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password'])) {
            $_SESSION['login_attempts']++;
            if ($_SESSION['login_attempts'] >= 10) {
                $_SESSION['lockout_time'] = time() + 900; 
            }
            die(json_encode(['success' => false, 'message' => 'Incorrect username/email or password.']));
        }

        if (!$user['is_active']) {
            die(json_encode(['success' => false, 'message' => 'This account has been deactivated.']));
        }

        
        $_SESSION['login_attempts'] = 0;
        $_SESSION['user_id']        = $user['id'];
        $_SESSION['username']       = $user['username'];
        $_SESSION['email']          = $user['email'];

        
        $pdo->prepare('UPDATE users SET last_login = NOW() WHERE id = ?')->execute([$user['id']]);

        
        $token = bin2hex(random_bytes(32));
        if ($rememberMe) {
            setcookie('sv_remember', $token, [
                'expires'  => time() + (30 * 24 * 3600),
                'path'     => '/',
                'secure'   => false,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }

        echo json_encode([
            'success'  => true,
            'message'  => 'Welcome back, ' . $user['username'] . '!',
            'redirect' => 'spidermath-game.html',
            'user'     => ['id' => $user['id'], 'username' => $user['username'], 'email' => $user['email']],
        ]);

    } catch (Exception $e) {
        http_response_code(500);
        die(json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]));
    }
    exit;
}


if ($action === 'logout') {
    session_destroy();
    setcookie('sv_remember', '', ['expires' => time() - 3600, 'path' => '/']);
    echo json_encode(['success' => true, 'message' => 'Logged out.']);
    exit;
}


http_response_code(400);
echo json_encode(['success' => false, 'message' => 'Unknown action.']);