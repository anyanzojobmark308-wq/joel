<?php
//  FraudGuard – Password Management Handler
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/email_helper.php';
startSession();

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$db     = getDB();

// ─── 1. CHANGE PASSWORD (logged-in users) ─────────────────
if ($action === 'change_password') {
    requireLogin();
    $user       = currentUser();
    $currentPwd = $_POST['current_password'] ?? '';
    $newPwd     = $_POST['new_password']     ?? '';
    $confirmPwd = $_POST['confirm_password'] ?? '';

    if (!$currentPwd || !$newPwd || !$confirmPwd) {
        echo json_encode(['success'=>false,'message'=>'All fields are required.']); exit;
    }
    if (strlen($newPwd) < 6) {
        echo json_encode(['success'=>false,'message'=>'New password must be at least 6 characters.']); exit;
    }
    if ($newPwd !== $confirmPwd) {
        echo json_encode(['success'=>false,'message'=>'New passwords do not match.']); exit;
    }

    // Verify current password
    $stmt = $db->prepare("SELECT password_hash, full_name, email FROM users WHERE user_id = ?");
    $stmt->execute([$user['user_id']]);
    $row = $stmt->fetch();

    if (!$row || !password_verify($currentPwd, $row['password_hash'])) {
        echo json_encode(['success'=>false,'message'=>'Current password is incorrect.']); exit;
    }

    if (password_verify($newPwd, $row['password_hash'])) {
        echo json_encode(['success'=>false,'message'=>'New password cannot be the same as your current password.']); exit;
    }

    // Update password
    $newHash = password_hash($newPwd, PASSWORD_BCRYPT);
    $db->prepare("UPDATE users SET password_hash = ? WHERE user_id = ?")
       ->execute([$newHash, $user['user_id']]);

    // Audit log
    logAudit($user['user_id'], 'Password changed by user', 'password');

    // Send confirmation email
    $html = buildPasswordChangedEmail($row['full_name']);
    sendEmail($row['email'], $row['full_name'], '🔐 Your FraudGuard Password Was Changed', $html);

    echo json_encode(['success'=>true,'message'=>'Password changed successfully! A confirmation has been sent to your email.']);
    exit;
}

// ─── 2. FORGOT PASSWORD – Send code to Gmail ──────────────
if ($action === 'forgot_password') {
    $email = filter_var(trim($_POST['email'] ?? ''), FILTER_SANITIZE_EMAIL);

    if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['success'=>false,'message'=>'Please enter a valid email address.']); exit;
    }

    // Check user exists
    $stmt = $db->prepare("SELECT user_id, full_name, status FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user) {
        // Security: don't reveal if email exists or not
        echo json_encode(['success'=>true,'message'=>"If that email is registered, a verification code has been sent to it."]);
        exit;
    }

    if ($user['status'] === 'locked') {
        echo json_encode(['success'=>false,'message'=>'This account is locked. Please contact support.']); exit;
    }

    // Invalidate any existing unused tokens for this email
    $db->prepare("UPDATE password_reset_tokens SET is_used = 1 WHERE email = ? AND is_used = 0")
       ->execute([$email]);

    // Generate a 6-digit code
    $code      = str_pad((string)random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
    $codeHash  = password_hash($code, PASSWORD_BCRYPT);
    $expiresAt = date('Y-m-d H:i:s', strtotime('+15 minutes'));

    $db->prepare("
        INSERT INTO password_reset_tokens (user_id, email, token, token_hash, expires_at)
        VALUES (?, ?, ?, ?, ?)
    ")->execute([$user['user_id'], $email, $code, $codeHash, $expiresAt]);

    // Send email
    $html   = buildVerificationEmail($user['full_name'], $code, '15 minutes');
    $result = sendEmail($email, $user['full_name'], '🔐 FraudGuard Password Reset Code', $html);

    if ($result !== true) {
        // If email fails, log it but still confirm (for demo mode)
        error_log("FraudGuard email error: $result");
        // For demo/localhost: return code in response so you can test without real email
        echo json_encode([
            'success' => true,
            'message' => "Verification code sent! Check your email ($email).",
            'demo_code' => $code, // Remove this line in production
        ]);
    } else {
        echo json_encode([
            'success' => true,
            'message' => "A 6-digit verification code has been sent to $email. It expires in 15 minutes.",
        ]);
    }
    exit;
}

// ─── 3. VERIFY CODE ───────────────────────────────────────
if ($action === 'verify_code') {
    $email = filter_var(trim($_POST['email'] ?? ''), FILTER_SANITIZE_EMAIL);
    $code  = trim($_POST['code'] ?? '');

    if (!$email || !$code) {
        echo json_encode(['success'=>false,'message'=>'Email and code are required.']); exit;
    }

    // Get latest unused, non-expired token
    $stmt = $db->prepare("
        SELECT * FROM password_reset_tokens
        WHERE email = ? AND is_used = 0 AND expires_at > NOW()
        ORDER BY created_at DESC LIMIT 1
    ");
    $stmt->execute([$email]);
    $token = $stmt->fetch();

    if (!$token) {
        echo json_encode(['success'=>false,'message'=>'Verification code has expired or is invalid. Please request a new one.']); exit;
    }

    if (!password_verify($code, $token['token_hash'])) {
        echo json_encode(['success'=>false,'message'=>'Incorrect verification code. Please check and try again.']); exit;
    }

    // Code is valid – generate a temporary session key for the reset step
    $resetKey = bin2hex(random_bytes(32));
    $_SESSION['reset_email']   = $email;
    $_SESSION['reset_key']     = $resetKey;
    $_SESSION['reset_user_id'] = $token['user_id'];
    $_SESSION['reset_valid']   = true;

    echo json_encode(['success'=>true,'message'=>'Code verified successfully!','reset_key'=>$resetKey]);
    exit;
}

// ─── 4. RESET PASSWORD (after code verified) ──────────────
if ($action === 'reset_password') {
    $email      = filter_var(trim($_POST['email'] ?? ''), FILTER_SANITIZE_EMAIL);
    $resetKey   = sanitize($_POST['reset_key']       ?? '');
    $newPwd     = $_POST['new_password']              ?? '';
    $confirmPwd = $_POST['confirm_password']          ?? '';

    // Validate session
    if (empty($_SESSION['reset_valid']) ||
        $_SESSION['reset_email'] !== $email ||
        $_SESSION['reset_key']   !== $resetKey) {
        echo json_encode(['success'=>false,'message'=>'Session expired. Please start the password reset process again.']); exit;
    }

    if (strlen($newPwd) < 6) {
        echo json_encode(['success'=>false,'message'=>'Password must be at least 6 characters.']); exit;
    }
    if ($newPwd !== $confirmPwd) {
        echo json_encode(['success'=>false,'message'=>'Passwords do not match.']); exit;
    }

    $userId  = $_SESSION['reset_user_id'];
    $newHash = password_hash($newPwd, PASSWORD_BCRYPT);

    // Update password
    $db->prepare("UPDATE users SET password_hash = ? WHERE user_id = ?")
       ->execute([$newHash, $userId]);

    // Mark all reset tokens as used
    $db->prepare("UPDATE password_reset_tokens SET is_used = 1 WHERE email = ?")
       ->execute([$email]);

    // Clear reset session
    unset($_SESSION['reset_valid'], $_SESSION['reset_email'],
          $_SESSION['reset_key'],   $_SESSION['reset_user_id']);

    // Get user info for confirmation email
    $userRow = $db->prepare("SELECT full_name, email FROM users WHERE user_id = ?");
    $userRow->execute([$userId]);
    $userData = $userRow->fetch();

    // Send confirmation email
    if ($userData) {
        $html = buildPasswordChangedEmail($userData['full_name']);
        sendEmail($userData['email'], $userData['full_name'], '✅ FraudGuard Password Reset Successful', $html);
    }

    logAudit($userId, 'Password reset via email verification', 'password');

    echo json_encode(['success'=>true,'message'=>'Password reset successfully! You can now log in with your new password.']);
    exit;
}

// ─── 5. ADMIN: Reset any user's password ──────────────────
if ($action === 'admin_reset_user' && isLoggedIn() && isAdmin()) {
    $targetUserId = (int)($_POST['target_user_id'] ?? 0);
    $newPwd       = $_POST['new_password'] ?? '';

    if (!$targetUserId || strlen($newPwd) < 6) {
        echo json_encode(['success'=>false,'message'=>'User ID and password (min 6 chars) required.']); exit;
    }

    $userRow = $db->prepare("SELECT full_name, email FROM users WHERE user_id = ?");
    $userRow->execute([$targetUserId]);
    $targetUser = $userRow->fetch();

    if (!$targetUser) {
        echo json_encode(['success'=>false,'message'=>'User not found.']); exit;
    }

    $newHash = password_hash($newPwd, PASSWORD_BCRYPT);
    $db->prepare("UPDATE users SET password_hash = ? WHERE user_id = ?")
       ->execute([$newHash, $targetUserId]);

    logAudit(currentUser()['user_id'], "Admin reset password for user $targetUserId ({$targetUser['email']})", 'password');

    // Notify the user
    $db->prepare("INSERT INTO notifications (user_id,title,message,type) VALUES (?,?,?,?)")
       ->execute([$targetUserId, 'Password Reset by Admin',
           'An administrator has reset your account password. Please login and change it immediately.', 'warning']);

    echo json_encode(['success'=>true,'message'=>"Password reset successfully for {$targetUser['full_name']}."]);
    exit;
}

echo json_encode(['success'=>false,'message'=>'Invalid action.']);
