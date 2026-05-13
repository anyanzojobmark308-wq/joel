<?php
// ============================================================
//  FraudGuard – Withdrawal Handler UPDATED with instant responses
// ============================================================
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auto_respond.php';
startSession(); requireLogin();

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$user   = currentUser();
$db     = getDB();

if ($action === 'request_withdrawal') {
    $amount    = (float)($_POST['amount'] ?? 0);
    $method    = sanitize($_POST['method'] ?? '');
    $accName   = sanitize($_POST['account_name'] ?? '');
    $accNumber = sanitize($_POST['account_number'] ?? '');
    $notes     = sanitize($_POST['notes'] ?? '');

    if ($amount < 5000)       { echo json_encode(['success'=>false,'message'=>'Minimum withdrawal is UGX 5,000.']); exit; }
    if ($amount > 1000000)    { echo json_encode(['success'=>false,'message'=>'Maximum withdrawal per request is UGX 1,000,000. For larger amounts please submit multiple requests.']); exit; }
    if (!$method)        { echo json_encode(['success'=>false,'message'=>'Please select a withdrawal method.']); exit; }
    if (!$accNumber)     { echo json_encode(['success'=>false,'message'=>'Please enter your account/phone number.']); exit; }
    if (!$accName)       { echo json_encode(['success'=>false,'message'=>'Please enter the account holder name.']); exit; }

    $balStmt = $db->prepare("SELECT balance FROM users WHERE user_id = ?");
    $balStmt->execute([$user['user_id']]);
    $balance = (float)$balStmt->fetchColumn();
    if ($balance < $amount) { echo json_encode(['success'=>false,'message'=>'Insufficient balance. Your balance is ' . formatUGX($balance) . '.']); exit; }

    $pendingStmt = $db->prepare("SELECT COUNT(*) FROM withdrawal_requests WHERE user_id=? AND status='pending'");
    $pendingStmt->execute([$user['user_id']]);
    if ((int)$pendingStmt->fetchColumn() >= 3) { echo json_encode(['success'=>false,'message'=>'You have too many pending withdrawals. Please wait for them to be processed.']); exit; }

    $wdRef = generateRef('WD');

    // Hold funds immediately
    $db->prepare("UPDATE users SET balance = balance - ? WHERE user_id = ?")->execute([$amount, $user['user_id']]);

    $stmt = $db->prepare("INSERT INTO withdrawal_requests (user_id,withdrawal_reference,amount,method,account_name,account_number,notes,status) VALUES (?,?,?,?,?,?,?,'pending')");
    $stmt->execute([$user['user_id'], $wdRef, $amount, $method, $accName, $accNumber, $notes]);
    $wdId = (int)$db->lastInsertId();

    $txnRef = generateRef('TXN');
    $db->prepare("INSERT INTO transactions (sender_id,txn_reference,txn_type,amount,channel,status,fraud_score) VALUES (?,?,?,?,'mobile_money','pending',0)")
       ->execute([$user['user_id'], $txnRef, 'withdrawal', $amount]);

    // ── INSTANT auto-respond ──────────────────────────────
    $wdRow = ['withdrawal_id'=>$wdId,'withdrawal_reference'=>$wdRef,'amount'=>$amount,'method'=>$method,'account_name'=>$accName,'account_number'=>$accNumber];
    autoRespondWithdrawal($wdRow, $user['full_name'], $user['user_id']);

    logAudit($user['user_id'], "Withdrawal request $wdRef – " . formatUGX($amount), 'withdrawal');
    echo json_encode(['success'=>true,'message'=>"Withdrawal request submitted! Reference: $wdRef. You will be notified immediately when processed.",'reference'=>$wdRef,'new_balance'=>$balance - $amount]);
    exit;
}

if ($action === 'my_withdrawals') {
    $stmt = $db->prepare("SELECT * FROM withdrawal_requests WHERE user_id=? ORDER BY created_at DESC");
    $stmt->execute([$user['user_id']]);
    echo json_encode(['success'=>true,'data'=>$stmt->fetchAll()]);
    exit;
}

if ($action === 'admin_get_withdrawals' && isAdmin()) {
    $stmt = $db->query("SELECT wr.*,u.full_name,u.email,u.phone,u.account_no,u.balance FROM withdrawal_requests wr JOIN users u ON wr.user_id=u.user_id ORDER BY wr.created_at DESC");
    echo json_encode(['success'=>true,'data'=>$stmt->fetchAll()]);
    exit;
}

if ($action === 'approve_withdrawal' && isAdmin()) {
    $wdId      = (int)($_POST['withdrawal_id'] ?? 0);
    $adminNotes= sanitize($_POST['admin_notes'] ?? '');

    if (!$wdId) { echo json_encode(['success'=>false,'message'=>'Invalid withdrawal ID.']); exit; }

    $wdStmt = $db->prepare("SELECT * FROM withdrawal_requests WHERE withdrawal_id=? AND status='pending'");
    $wdStmt->execute([$wdId]);
    $wd = $wdStmt->fetch();
    if (!$wd) { echo json_encode(['success'=>false,'message'=>'Withdrawal not found or already processed.']); exit; }

    $db->prepare("UPDATE withdrawal_requests SET status='approved',admin_notes=?,processed_by=?,processed_at=NOW() WHERE withdrawal_id=?")
       ->execute([$adminNotes, $user['user_id'], $wdId]);

    $db->prepare("UPDATE transactions SET status='completed' WHERE sender_id=? AND txn_type='withdrawal' AND status='pending' ORDER BY created_at DESC LIMIT 1")
       ->execute([$wd['user_id']]);

    // ── INSTANT auto-respond ──────────────────────────────
    $wd['admin_notes'] = $adminNotes;
    autoRespondWithdrawalDecision($wd, $user['full_name'], 'approved');

    logAudit($user['user_id'], "Withdrawal {$wd['withdrawal_reference']} approved", 'withdrawal');
    echo json_encode(['success'=>true,'message'=>"Withdrawal approved. Customer notified instantly. UGX " . number_format($wd['amount'],0) . " being sent to {$wd['account_number']}."]);
    exit;
}

if ($action === 'reject_withdrawal' && isAdmin()) {
    $wdId      = (int)($_POST['withdrawal_id'] ?? 0);
    $adminNotes= sanitize($_POST['admin_notes'] ?? '');

    if (!$wdId)         { echo json_encode(['success'=>false,'message'=>'Invalid withdrawal ID.']); exit; }
    if (!$adminNotes)   { echo json_encode(['success'=>false,'message'=>'Please provide a reason for rejection.']); exit; }

    $wdStmt = $db->prepare("SELECT * FROM withdrawal_requests WHERE withdrawal_id=? AND status='pending'");
    $wdStmt->execute([$wdId]);
    $wd = $wdStmt->fetch();
    if (!$wd) { echo json_encode(['success'=>false,'message'=>'Withdrawal not found or already processed.']); exit; }

    $db->prepare("UPDATE withdrawal_requests SET status='rejected',admin_notes=?,processed_by=?,processed_at=NOW() WHERE withdrawal_id=?")
       ->execute([$adminNotes, $user['user_id'], $wdId]);

    // Refund balance
    $db->prepare("UPDATE users SET balance = balance + ? WHERE user_id=?")->execute([$wd['amount'], $wd['user_id']]);
    $db->prepare("UPDATE transactions SET status='flagged' WHERE sender_id=? AND txn_type='withdrawal' AND status='pending' ORDER BY created_at DESC LIMIT 1")->execute([$wd['user_id']]);

    // ── INSTANT auto-respond ──────────────────────────────
    $wd['admin_notes'] = $adminNotes;
    autoRespondWithdrawalDecision($wd, $user['full_name'], 'rejected');

    logAudit($user['user_id'], "Withdrawal {$wd['withdrawal_reference']} rejected and refunded", 'withdrawal');
    echo json_encode(['success'=>true,'message'=>"Withdrawal rejected. " . formatUGX($wd['amount']) . " refunded to customer. Customer notified instantly."]);
    exit;
}

if ($action === 'cancel_withdrawal') {
    $wdId = (int)($_POST['withdrawal_id'] ?? 0);
    $wdStmt = $db->prepare("SELECT * FROM withdrawal_requests WHERE withdrawal_id=? AND user_id=? AND status='pending'");
    $wdStmt->execute([$wdId, $user['user_id']]);
    $wd = $wdStmt->fetch();
    if (!$wd) { echo json_encode(['success'=>false,'message'=>'Withdrawal not found or cannot be cancelled.']); exit; }

    $db->prepare("UPDATE withdrawal_requests SET status='cancelled' WHERE withdrawal_id=?")->execute([$wdId]);
    $db->prepare("UPDATE users SET balance = balance + ? WHERE user_id=?")->execute([$wd['amount'], $user['user_id']]);

    $amt = formatUGX($wd['amount']);
    instantNotify($user['user_id'], '🚫 Withdrawal Cancelled',
        "Your withdrawal of $amt (Ref: {$wd['withdrawal_reference']}) has been cancelled and $amt returned to your balance.",
        'info', '🚫', 'withdraw.php', 'withdrawal');

    logAudit($user['user_id'], "Withdrawal {$wd['withdrawal_reference']} cancelled by user", 'withdrawal');
    echo json_encode(['success'=>true,'message'=>"Withdrawal cancelled. " . formatUGX($wd['amount']) . " returned to your account."]);
    exit;
}

echo json_encode(['success'=>false,'message'=>'Invalid action.']);
