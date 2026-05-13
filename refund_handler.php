<?php
//  FraudGuard – Refund Handler UPDATED with instant responses
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auto_respond.php';
startSession(); requireLogin();

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$user   = currentUser();
$db     = getDB();

if ($action === 'submit_case') {
    $txnRef      = sanitize($_POST['txn_reference'] ?? '');
    $fraudType   = sanitize($_POST['fraud_type'] ?? '');
    $description = sanitize($_POST['description'] ?? '');
    $amountClaimed = (float)($_POST['amount_claimed'] ?? 0);

    if (!$txnRef || !$fraudType || !$description || $amountClaimed <= 0) {
        echo json_encode(['success'=>false,'message'=>'All fields are required.']); exit;
    }

    $txnStmt = $db->prepare("SELECT txn_id, amount FROM transactions WHERE txn_reference = ? AND sender_id = ?");
    $txnStmt->execute([$txnRef, $user['user_id']]);
    $txn = $txnStmt->fetch();
    if (!$txn) { echo json_encode(['success'=>false,'message'=>'Transaction not found or not linked to your account.']); exit; }

    $dupCheck = $db->prepare("SELECT case_id FROM refund_cases WHERE txn_id=? AND complainant_id=?");
    $dupCheck->execute([$txn['txn_id'], $user['user_id']]);
    if ($dupCheck->fetch()) { echo json_encode(['success'=>false,'message'=>'A refund case already exists for this transaction.']); exit; }

    $caseRef  = generateRef('CASE');
    $priority = $amountClaimed >= 5000000 ? 'high' : ($amountClaimed >= 1000000 ? 'medium' : 'low');

    $stmt = $db->prepare("INSERT INTO refund_cases (txn_id,complainant_id,case_reference,fraud_type,description,amount_claimed,priority) VALUES (?,?,?,?,?,?,?)");
    $stmt->execute([$txn['txn_id'], $user['user_id'], $caseRef, $fraudType, $description, $amountClaimed, $priority]);
    $caseId = (int)$db->lastInsertId();

    // ── Instant auto-respond ─────────────────────────────
    // Acknowledge to customer
    instantNotify($user['user_id'],
        '📁 Refund Case Submitted Successfully',
        "Your fraud report (Case: $caseRef) for " . formatUGX($amountClaimed) . " has been received. Priority: $priority. Our team has been alerted and will review it immediately.",
        'info', '📁', 'refunds.php', 'refund'
    );

    // Alert all admins with case details
    notifyAdmins(
        "📁 New Refund Case [$priority] — $caseRef",
        "{$user['full_name']} reported $fraudType fraud. Claiming " . formatUGX($amountClaimed) . ". TXN: $txnRef. Please review immediately.",
        'warning', '📁', 'admin_cases.php', 'refund'
    );

    feedLog($user['user_id'], $user['full_name'], 'case_submitted',
        "Refund Case Submitted: $caseRef", "Fraud type: $fraudType | Amount: " . formatUGX($amountClaimed) . " | Priority: $priority",
        '📁', 'amber', $caseId, 'refund_case');

    logAudit($user['user_id'], "Refund case $caseRef submitted", 'refund');
    echo json_encode(['success'=>true,'message'=>"Case submitted! Reference: $caseRef. You will receive real-time updates as it is reviewed.",'case_reference'=>$caseRef]);
    exit;
}

if ($action === 'get_my_cases') {
    $stmt = $db->prepare("SELECT rc.*,t.txn_reference,t.amount as txn_amount FROM refund_cases rc JOIN transactions t ON rc.txn_id=t.txn_id WHERE rc.complainant_id=? ORDER BY rc.submitted_at DESC");
    $stmt->execute([$user['user_id']]);
    echo json_encode(['success'=>true,'data'=>$stmt->fetchAll()]);
    exit;
}

if ($action === 'admin_get_cases' && isAdmin()) {
    $stmt = $db->query("SELECT rc.*,t.txn_reference,t.amount as txn_amount,u.full_name as complainant_name,u.email as complainant_email,u.phone as complainant_phone FROM refund_cases rc JOIN transactions t ON rc.txn_id=t.txn_id JOIN users u ON rc.complainant_id=u.user_id ORDER BY rc.submitted_at DESC");
    echo json_encode(['success'=>true,'data'=>$stmt->fetchAll()]);
    exit;
}

if ($action === 'update_case' && isAdmin()) {
    $caseId         = (int)($_POST['case_id'] ?? 0);
    $status         = sanitize($_POST['status'] ?? '');
    $amountApproved = (float)($_POST['amount_approved'] ?? 0);
    $adminNotes     = sanitize($_POST['admin_notes'] ?? '');

    $allowed = ['under_review','approved','rejected','refunded'];
    if (!in_array($status, $allowed)) { echo json_encode(['success'=>false,'message'=>'Invalid status.']); exit; }

    $resolved = in_array($status, ['approved','rejected','refunded']) ? 'NOW()' : 'NULL';

    $db->prepare("UPDATE refund_cases SET status=?,amount_approved=?,admin_notes=?,assigned_to=?,updated_at=NOW(),resolved_at=$resolved WHERE case_id=?")
       ->execute([$status, $amountApproved, $adminNotes, $user['user_id'], $caseId]);

    $caseInfo = $db->prepare("SELECT * FROM refund_cases WHERE case_id=?");
    $caseInfo->execute([$caseId]);
    $c = $caseInfo->fetch();

    if ($c) {
        // Credit balance if refunded
        if ($status === 'refunded' && $amountApproved > 0) {
            $db->prepare("UPDATE users SET balance = balance + ? WHERE user_id=?")->execute([$amountApproved, $c['complainant_id']]);
        }

        // ── INSTANT auto-respond ─────────────────────────
        $c['admin_notes']     = $adminNotes;
        $c['amount_approved'] = $amountApproved;
        autoRespondCaseUpdate($c, $user['full_name']);
    }

    logAudit($user['user_id'], "Case $caseId updated to $status", 'refund');
    echo json_encode(['success'=>true,'message'=>"Case updated to '$status'. Customer notified instantly."]);
    exit;
}

echo json_encode(['success'=>false,'message'=>'Invalid or unauthorized action.']);
