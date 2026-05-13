<?php
// ============================================================
//  FraudGuard – Transaction Handler
//  Save as: C:\xampp\htdocs\fraudguard\php\transaction.php
// ============================================================
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/fraud_engine.php';
startSession();
requireLogin();

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$user   = currentUser();
$db     = getDB();

// ── Safe notification (works even if extra columns missing) ─
function safeNotify(int $userId, string $title, string $msg, string $type = 'info'): void {
    try {
        $db   = getDB();
        $cols = $db->query("SHOW COLUMNS FROM notifications LIKE 'icon'")->fetchColumn();
        if ($cols) {
            $db->prepare("INSERT INTO notifications (user_id,title,message,type,is_instant) VALUES (?,?,?,?,1)")->execute([$userId,$title,$msg,$type]);
        } else {
            $db->prepare("INSERT INTO notifications (user_id,title,message,type) VALUES (?,?,?,?)")->execute([$userId,$title,$msg,$type]);
        }
    } catch (Exception $e) { error_log("Notify error: ".$e->getMessage()); }
}

// ── Safe activity log (works even if table missing) ─────────
function safeLog(int $uid, string $actor, string $type, string $title, string $desc, string $icon='💳', string $col='blue'): void {
    try {
        $db    = getDB();
        $table = $db->query("SHOW TABLES LIKE 'activity_feed'")->fetchColumn();
        if ($table) {
            $db->prepare("INSERT INTO activity_feed (user_id,actor_name,event_type,title,description,icon,color) VALUES (?,?,?,?,?,?,?)")->execute([$uid,$actor,$type,$title,$desc,$icon,$col]);
        }
    } catch (Exception $e) { error_log("ActivityLog error: ".$e->getMessage()); }
}

// ── Notify all admins safely ────────────────────────────────
function notifyAdmins(string $title, string $msg, string $type = 'info'): void {
    try {
        $db     = getDB();
        $admins = $db->query("SELECT user_id FROM users WHERE role IN ('admin','fraud_officer') AND status='active'")->fetchAll();
        foreach ($admins as $a) { safeNotify((int)$a['user_id'], $title, $msg, $type); }
    } catch (Exception $e) { error_log("AdminNotify error: ".$e->getMessage()); }
}

// ════════════════════════════════════════════════════════════
//  TRANSFER
// ════════════════════════════════════════════════════════════
if ($action === 'transfer') {

    $receiverAcc = sanitize($_POST['receiver_acc'] ?? '');
    $amount      = (float)($_POST['amount']        ?? 0);
    $channel     = sanitize($_POST['channel']      ?? 'mobile_money');
    $location    = sanitize($_POST['location']     ?? 'Kampala, UG');
    $ip          = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $deviceId    = sanitize($_POST['device_id']    ?? 'WEB-'.substr(md5($_SERVER['HTTP_USER_AGENT']??''),0,8));

    if ($amount <= 0) {
        echo json_encode(['success'=>false,'message'=>'Please enter a valid amount.']); exit;
    }
    if (empty($receiverAcc)) {
        echo json_encode(['success'=>false,'message'=>'Please enter the receiver account number.']); exit;
    }

    // Find receiver
    $r = $db->prepare("SELECT user_id,full_name,account_no FROM users WHERE account_no=? AND status='active'");
    $r->execute([$receiverAcc]);
    $receiver = $r->fetch();
    if (!$receiver) {
        echo json_encode(['success'=>false,'message'=>'Receiver account not found or inactive. Please check the account number.']); exit;
    }
    if ((int)$receiver['user_id'] === (int)$user['user_id']) {
        echo json_encode(['success'=>false,'message'=>'You cannot transfer money to your own account.']); exit;
    }

    // Check balance
    $b = $db->prepare("SELECT balance FROM users WHERE user_id=?");
    $b->execute([$user['user_id']]);
    $balance = (float)$b->fetchColumn();
    if ($balance < $amount) {
        echo json_encode(['success'=>false,'message'=>'Insufficient balance. Your balance is '.formatUGX($balance).'.']); exit;
    }

    // Fraud detection
    $detector    = new FraudDetector();
    $fraudResult = $detector->evaluate([
        'sender_id'  => $user['user_id'],
        'amount'     => $amount,
        'location'   => $location,
        'ip_address' => $ip,
        'device_id'  => $deviceId,
    ]);

    $txnStatus = match($fraudResult['action']) {
        'block' => 'blocked',
        'flag'  => 'flagged',
        default => 'completed',
    };

    $ref = generateRef('TXN');

    // Save transaction
    $db->prepare("
        INSERT INTO transactions
          (sender_id,receiver_id,txn_reference,txn_type,amount,channel,device_id,ip_address,location,status,fraud_score)
        VALUES (?,?,?,'transfer',?,?,?,?,?,?,?)
    ")->execute([
        $user['user_id'], $receiver['user_id'], $ref, $amount,
        $channel, $deviceId, $ip, $location, $txnStatus, $fraudResult['score']
    ]);
    $txnId = (int)$db->lastInsertId();

    // Save fraud alerts
    if (!empty($fraudResult['flags'])) {
        try { $detector->saveAlerts($txnId, $user['user_id'], $fraudResult); }
        catch (Exception $e) { error_log("Alert save error: ".$e->getMessage()); }
    }

    $amt = formatUGX($amount);

    // Debit/credit if completed
    if ($txnStatus === 'completed') {
        $db->prepare("UPDATE users SET balance=balance-? WHERE user_id=?")->execute([$amount,$user['user_id']]);
        $db->prepare("UPDATE users SET balance=balance+? WHERE user_id=?")->execute([$amount,$receiver['user_id']]);
        safeNotify((int)$receiver['user_id'],'💰 Money Received!',"You received $amt from {$user['full_name']}. Ref: $ref.",'success');
        safeNotify($user['user_id'],'✅ Transfer Successful',"$amt sent to {$receiver['full_name']}. Ref: $ref.",'success');
        safeLog($user['user_id'],$user['full_name'],'transfer_success',"Transfer: $amt","Ref: $ref | Score: {$fraudResult['score']}/100",'✅','green');

    } elseif ($txnStatus === 'flagged') {
        safeNotify($user['user_id'],'🟠 Transfer Flagged',"Your transfer of $amt was flagged (score: {$fraudResult['score']}/100). Funds held pending review. Ref: $ref.",'warning');
        notifyAdmins('🟠 Flagged Transaction',"{$user['full_name']} transfer of $amt flagged. Score: {$fraudResult['score']}/100. Ref: $ref",'warning');
        safeLog($user['user_id'],$user['full_name'],'transfer_flagged',"Flagged: $amt","Ref: $ref | Score: {$fraudResult['score']}/100",'🟠','amber');

    } elseif ($txnStatus === 'blocked') {
        $flags = implode(', ', array_column($fraudResult['flags']??[], 'detail'));
        safeNotify($user['user_id'],'🚫 Transfer Blocked',"Transfer of $amt BLOCKED (score: {$fraudResult['score']}/100). No money deducted. Ref: $ref.",'warning');
        notifyAdmins('🚨 Transfer Blocked',"{$user['full_name']} transfer of $amt BLOCKED. Score: {$fraudResult['score']}/100. Ref: $ref",'warning');
        safeLog($user['user_id'],$user['full_name'],'transfer_blocked',"BLOCKED: $amt","Score: {$fraudResult['score']}/100 | $flags",'🚨','red');
    }

    logAudit($user['user_id'], "Transfer $ref – $txnStatus (score:{$fraudResult['score']})", 'transaction');

    $message = match($txnStatus) {
        'completed' => "Transfer of $amt to {$receiver['full_name']} completed successfully. Reference: $ref",
        'flagged'   => "Transfer of $amt flagged for review (fraud score: {$fraudResult['score']}/100). Funds held. Reference: $ref",
        'blocked'   => "Transfer BLOCKED — high fraud risk (score: {$fraudResult['score']}/100). No money deducted. Reference: $ref",
        default     => "Transfer processed. Reference: $ref",
    };

    echo json_encode([
        'success'     => $txnStatus !== 'blocked',
        'message'     => $message,
        'status'      => $txnStatus,
        'fraud_score' => $fraudResult['score'],
        'reference'   => $ref,
        'receiver'    => $receiver['full_name'],
    ]);
    exit;
}

// ════════════════════════════════════════════════════════════
//  GET TRANSACTIONS — customer sees their own
// ════════════════════════════════════════════════════════════
if ($action === 'get_transactions') {
    $uid   = $user['user_id'];
    $limit = min((int)($_GET['limit'] ?? $_POST['limit'] ?? 50), 100);

    $stmt = $db->prepare("
        SELECT
            t.txn_id, t.txn_reference, t.txn_type, t.amount,
            t.channel, t.status, t.fraud_score, t.location, t.created_at,
            s.full_name  AS sender_name,   s.account_no AS sender_acc,
            r.full_name  AS receiver_name, r.account_no AS receiver_acc
        FROM transactions t
        LEFT JOIN users s ON t.sender_id   = s.user_id
        LEFT JOIN users r ON t.receiver_id = r.user_id
        WHERE t.sender_id = ? OR t.receiver_id = ?
        ORDER BY t.created_at DESC
        LIMIT ?
    ");
    $stmt->execute([$uid, $uid, $limit]);
    echo json_encode(['success'=>true, 'data'=>$stmt->fetchAll()]);
    exit;
}

// ════════════════════════════════════════════════════════════
//  ADMIN — ALL TRANSACTIONS
// ════════════════════════════════════════════════════════════
if ($action === 'admin_transactions' && isAdmin()) {
    $limit = min((int)($_GET['limit'] ?? $_POST['limit'] ?? 200), 500);

    $stmt = $db->prepare("
        SELECT
            t.txn_id, t.txn_reference, t.txn_type, t.amount,
            t.channel, t.status, t.fraud_score, t.location,
            t.ip_address, t.created_at,
            s.full_name  AS sender_name,   s.account_no AS sender_acc,
            r.full_name  AS receiver_name, r.account_no AS receiver_acc
        FROM transactions t
        LEFT JOIN users s ON t.sender_id   = s.user_id
        LEFT JOIN users r ON t.receiver_id = r.user_id
        ORDER BY t.created_at DESC
        LIMIT ?
    ");
    $stmt->execute([$limit]);
    echo json_encode(['success'=>true, 'data'=>$stmt->fetchAll()]);
    exit;
}

// ════════════════════════════════════════════════════════════
//  UNKNOWN ACTION
// ════════════════════════════════════════════════════════════
echo json_encode([
    'success' => false,
    'message' => "Unknown action '$action'. Use: transfer, get_transactions, or admin_transactions.",
]);
