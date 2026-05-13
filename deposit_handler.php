<?php
//  FraudGuard – Deposit Handler UPDATED with instant responses
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auto_respond.php';
startSession(); requireLogin();

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$user   = currentUser();
$db     = getDB();

if ($action === 'request_deposit') {
    $amount  = (float)($_POST['amount'] ?? 0);
    $method  = sanitize($_POST['method'] ?? '');
    $ref     = sanitize($_POST['payment_ref'] ?? '');
    $notes   = sanitize($_POST['notes'] ?? '');

    if ($amount < 1000) { echo json_encode(['success'=>false,'message'=>'Minimum deposit is UGX 1,000.']); exit; }
    if (!$method)       { echo json_encode(['success'=>false,'message'=>'Please select a payment method.']); exit; }

    $depRef = generateRef('DEP');
    $stmt   = $db->prepare("INSERT INTO deposit_requests (user_id,deposit_reference,amount,payment_method,payment_ref,notes,status) VALUES (?,?,?,?,?,?,'pending')");
    $stmt->execute([$user['user_id'], $depRef, $amount, $method, $ref, $notes]);
    $depId  = (int)$db->lastInsertId();

    // ── INSTANT auto-respond ──────────────────────────────
    $depRow = ['deposit_id'=>$depId,'deposit_reference'=>$depRef,'amount'=>$amount,'payment_method'=>$method,'payment_ref'=>$ref];
    autoRespondDeposit($depRow, $user['full_name'], $user['user_id']);

    logAudit($user['user_id'], "Deposit request $depRef – " . formatUGX($amount), 'deposit');
    echo json_encode(['success'=>true,'message'=>"Deposit request submitted! Reference: $depRef. You will receive an instant notification once verified.",'reference'=>$depRef]);
    exit;
}

if ($action === 'my_deposits') {
    $stmt = $db->prepare("SELECT * FROM deposit_requests WHERE user_id=? ORDER BY created_at DESC");
    $stmt->execute([$user['user_id']]);
    echo json_encode(['success'=>true,'data'=>$stmt->fetchAll()]);
    exit;
}

if ($action === 'admin_get_deposits' && isAdmin()) {
    $stmt = $db->query("SELECT dr.*,u.full_name,u.email,u.phone,u.account_no FROM deposit_requests dr JOIN users u ON dr.user_id=u.user_id ORDER BY dr.created_at DESC");
    echo json_encode(['success'=>true,'data'=>$stmt->fetchAll()]);
    exit;
}

if ($action === 'approve_deposit' && isAdmin()) {
    $depId          = (int)($_POST['deposit_id'] ?? 0);
    $amountApproved = (float)($_POST['amount_approved'] ?? 0);
    $adminNotes     = sanitize($_POST['admin_notes'] ?? '');

    if (!$depId || $amountApproved <= 0) { echo json_encode(['success'=>false,'message'=>'Invalid deposit or amount.']); exit; }

    $depStmt = $db->prepare("SELECT * FROM deposit_requests WHERE deposit_id=? AND status='pending'");
    $depStmt->execute([$depId]);
    $dep = $depStmt->fetch();
    if (!$dep) { echo json_encode(['success'=>false,'message'=>'Deposit not found or already processed.']); exit; }

    $db->prepare("UPDATE deposit_requests SET status='approved',amount_approved=?,admin_notes=?,approved_by=?,approved_at=NOW() WHERE deposit_id=?")
       ->execute([$amountApproved, $adminNotes, $user['user_id'], $depId]);

    $db->prepare("UPDATE users SET balance = balance + ? WHERE user_id=?")->execute([$amountApproved, $dep['user_id']]);

    $txnRef = generateRef('TXN');
    $db->prepare("INSERT INTO transactions (sender_id,receiver_id,txn_reference,txn_type,amount,channel,status,fraud_score) VALUES (?,?,?,'deposit',?,'online_banking','completed',0)")
       ->execute([$dep['user_id'], $dep['user_id'], $txnRef, $amountApproved]);

    // ── INSTANT auto-respond ──────────────────────────────
    $dep['amount_approved'] = $amountApproved;
    $dep['admin_notes']     = $adminNotes;
    autoRespondDepositDecision($dep, $user['full_name'], 'approved');

    logAudit($user['user_id'], "Deposit {$dep['deposit_reference']} approved", 'deposit');
    echo json_encode(['success'=>true,'message'=>"Deposit approved. UGX " . number_format($amountApproved,0) . " credited. Customer notified instantly."]);
    exit;
}

if ($action === 'reject_deposit' && isAdmin()) {
    $depId      = (int)($_POST['deposit_id'] ?? 0);
    $adminNotes = sanitize($_POST['admin_notes'] ?? '');

    $depStmt = $db->prepare("SELECT * FROM deposit_requests WHERE deposit_id=? AND status='pending'");
    $depStmt->execute([$depId]);
    $dep = $depStmt->fetch();
    if (!$dep) { echo json_encode(['success'=>false,'message'=>'Deposit not found or already processed.']); exit; }

    $db->prepare("UPDATE deposit_requests SET status='rejected',admin_notes=?,approved_by=?,approved_at=NOW() WHERE deposit_id=?")
       ->execute([$adminNotes, $user['user_id'], $depId]);

    // ── INSTANT auto-respond ──────────────────────────────
    $dep['admin_notes'] = $adminNotes;
    autoRespondDepositDecision($dep, $user['full_name'], 'rejected');

    logAudit($user['user_id'], "Deposit {$dep['deposit_reference']} rejected", 'deposit');
    echo json_encode(['success'=>true,'message'=>'Deposit rejected. Customer notified instantly.']);
    exit;
}

echo json_encode(['success'=>false,'message'=>'Invalid action.']);
