<?php
// ============================================================
//  FraudGuard – Enhanced Deposit Handler
//  Save as: C:\xampp\htdocs\fraudguard\php\deposit.php
// ============================================================
require_once __DIR__ . '/config.php';
startSession();
requireLogin();

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$user   = currentUser();
$db     = getDB();

// ─── Helper: today's deposit info ─────────────────────────
function getTodayInfo(int $uid): array {
    $db   = getDB();
    $stmt = $db->prepare("SELECT total_count, total_amount FROM deposit_daily_count WHERE user_id=? AND dep_date=CURDATE()");
    $stmt->execute([$uid]);
    return $stmt->fetch() ?: ['total_count'=>0,'total_amount'=>0];
}

// ─── Helper: bump daily count ─────────────────────────────
function bumpCount(int $uid, float $amt): void {
    $db = getDB();
    $db->prepare("INSERT INTO deposit_daily_count (user_id,dep_date,total_count,total_amount) VALUES (?,CURDATE(),1,?) ON DUPLICATE KEY UPDATE total_count=total_count+1, total_amount=total_amount+?")->execute([$uid,$amt,$amt]);
}

// ─── Helper: score fraud answers ──────────────────────────
function scoreAnswers(array $answers): float {
    $risky = ['someone else','not mine','friend asked','forced','unknown','unexpected','stranger','online','investment','prize','won','lottery','they said','not sure','agent told'];
    $score = 0;
    foreach ($answers as $a) {
        $low = strtolower($a);
        foreach ($risky as $r) { if (str_contains($low,$r)) { $score += 20; break; } }
        if (strlen(trim($a)) < 5) $score += 10;
    }
    return min(100, $score);
}

// ─── 1. GET DEPOSIT STATUS ────────────────────────────────
if ($action === 'get_deposit_status') {
    $info  = getTodayInfo($user['user_id']);
    $count = (int)$info['total_count'];
    $qs    = $db->query("SELECT * FROM fraud_questions WHERE is_active=1 ORDER BY risk_weight DESC")->fetchAll();
    echo json_encode([
        'success'            => true,
        'today_count'        => $count,
        'today_amount'       => (float)$info['total_amount'],
        'requires_questions' => $count >= 2,
        'questions'          => $qs,
        'status_message'     => match(true) {
            $count === 0 => '✅ First deposit today — will be auto-approved if ≤ UGX 2M.',
            $count === 1 => '✅ Second deposit today — auto-approved if ≤ UGX 2M.',
            $count === 2 => '⚠️ Third deposit today — fraud verification questions required.',
            default      => "⚠️ Deposit #{$count+1} today — fraud verification questions required.",
        },
    ]);
    exit;
}

// ─── 2. REQUEST DEPOSIT ───────────────────────────────────
if ($action === 'request_deposit') {
    $amount  = (float)($_POST['amount']       ?? 0);
    $method  = sanitize($_POST['method']      ?? '');
    $ref     = sanitize($_POST['payment_ref'] ?? '');
    $notes   = sanitize($_POST['notes']       ?? '');
    $answers = $_POST['fraud_answers']        ?? [];

    if ($amount < 1000)  { echo json_encode(['success'=>false,'message'=>'Minimum deposit is UGX 1,000.']); exit; }
    if (!$method)        { echo json_encode(['success'=>false,'message'=>'Please select a payment method.']); exit; }

    $info  = getTodayInfo($user['user_id']);
    $count = (int)$info['total_count'];
    $needsQ = $count >= 2;

    // Enforce questions on 3rd+ deposit
    if ($needsQ) {
        $filled = array_filter($answers, fn($a) => strlen(trim($a)) >= 3);
        if (count($filled) < 3) {
            echo json_encode(['success'=>false,'message'=>'Please answer at least 3 fraud verification questions to continue.','needs_questions'=>true]);
            exit;
        }
    }

    $riskScore    = $needsQ ? scoreAnswers($answers) : 0;
    $needsReview  = $riskScore >= 30;
    $answersJson  = $needsQ ? json_encode($answers) : null;
    $depRef       = generateRef('DEP');

    // Auto-approve: first 2 deposits of the day AND amount ≤ 2M AND ref provided
    $autoApprove  = !$needsQ && $amount <= 2000000 && !empty($ref);

    $db->prepare("
        INSERT INTO deposit_requests
          (user_id,deposit_reference,amount,payment_method,payment_ref,notes,
           status,deposit_count,requires_review,fraud_answers,fraud_risk_score,auto_approved)
        VALUES (?,?,?,?,?,?,'pending',?,?,?,?,?)
    ")->execute([
        $user['user_id'],$depRef,$amount,$method,$ref,$notes,
        $count+1, $needsReview?1:0, $answersJson, $riskScore, $autoApprove?1:0,
    ]);
    $depId = (int)$db->lastInsertId();

    bumpCount($user['user_id'], $amount);

    // ── Auto-approve flow ──────────────────────────────────
    if ($autoApprove) {
        $db->prepare("UPDATE deposit_requests SET status='approved',amount_approved=?,approved_at=NOW(),reviewer_note='Auto-approved: routine low-risk deposit' WHERE deposit_id=?")
           ->execute([$amount,$depId]);
        $db->prepare("UPDATE users SET balance=balance+? WHERE user_id=?")->execute([$amount,$user['user_id']]);
        $txnRef = generateRef('TXN');
        $db->prepare("INSERT INTO transactions (sender_id,receiver_id,txn_reference,txn_type,amount,channel,status,fraud_score) VALUES (?,?,?,'deposit',?,'mobile_money','completed',0)")
           ->execute([$user['user_id'],$user['user_id'],$txnRef,$amount]);
        $db->prepare("INSERT INTO notifications (user_id,title,message,type) VALUES (?,?,?,?)")
           ->execute([$user['user_id'],'✅ Deposit Auto-Approved!',
               formatUGX($amount)." (Ref: $depRef) instantly credited to your account. No action needed!",'success']);
        logAudit($user['user_id'],"Deposit $depRef auto-approved – ".formatUGX($amount),'deposit');
        echo json_encode(['success'=>true,'auto_approved'=>true,'message'=>"✅ ".formatUGX($amount)." instantly credited to your account! Reference: $depRef",'reference'=>$depRef]);
        exit;
    }

    // ── Manual review flow ────────────────────────────────
    $admins = $db->query("SELECT user_id FROM users WHERE role IN ('admin','fraud_officer') AND status='active'")->fetchAll();
    foreach ($admins as $a) {
        $db->prepare("INSERT INTO notifications (user_id,title,message,type) VALUES (?,?,?,?)")
           ->execute([$a['user_id'],
               $needsReview ? '🚨 High-Risk Deposit — Review Now' : '💰 New Deposit Request',
               "{$user['full_name']} requests ".formatUGX($amount)." via $method (Deposit #{$count+1} today)" .
               ($needsReview ? " ⚠️ Risk score: {$riskScore}/100" : '') . ". Ref: $depRef",
               $needsReview ? 'warning' : 'info']);
    }
    $db->prepare("INSERT INTO notifications (user_id,title,message,type) VALUES (?,?,?,?)")
       ->execute([$user['user_id'],'📥 Deposit Request Received',
           "Your deposit of ".formatUGX($amount)." (Ref: $depRef) is being reviewed. You will be notified instantly once verified.",
           'info']);
    logAudit($user['user_id'],"Deposit $depRef submitted (count:".($count+1).", risk:$riskScore)",'deposit');
    echo json_encode([
        'success'         => true,
        'auto_approved'   => false,
        'requires_review' => $needsReview,
        'risk_score'      => $riskScore,
        'message'         => $needsReview
            ? "⚠️ Deposit flagged for additional verification (risk score: $riskScore/100). Ref: $depRef. Our team will review it now."
            : "📥 Deposit request received! Ref: $depRef. You will be notified when approved.",
        'reference'       => $depRef,
    ]);
    exit;
}

// ─── 3. MY DEPOSITS ───────────────────────────────────────
if ($action === 'my_deposits') {
    $stmt = $db->prepare("SELECT * FROM deposit_requests WHERE user_id=? ORDER BY created_at DESC");
    $stmt->execute([$user['user_id']]);
    echo json_encode(['success'=>true,'data'=>$stmt->fetchAll()]);
    exit;
}

// ─── 4. ADMIN: ALL DEPOSITS ───────────────────────────────
if ($action === 'admin_get_deposits' && isAdmin()) {
    $stmt = $db->query("
        SELECT dr.*, u.full_name, u.email, u.phone, u.account_no,
               ddc.total_count as user_daily_count,
               ddc.total_amount as user_daily_amount
        FROM deposit_requests dr
        JOIN users u ON dr.user_id=u.user_id
        LEFT JOIN deposit_daily_count ddc ON ddc.user_id=dr.user_id AND ddc.dep_date=DATE(dr.created_at)
        ORDER BY dr.requires_review DESC, dr.created_at DESC
    ");
    echo json_encode(['success'=>true,'data'=>$stmt->fetchAll()]);
    exit;
}

// ─── 5. ADMIN: APPROVE ────────────────────────────────────
if ($action === 'approve_deposit' && isAdmin()) {
    $depId  = (int)($_POST['deposit_id']      ?? 0);
    $amt    = (float)($_POST['amount_approved']?? 0);
    $notes  = sanitize($_POST['admin_notes']  ?? '');
    if (!$depId || $amt <= 0) { echo json_encode(['success'=>false,'message'=>'Invalid deposit or amount.']); exit; }
    $d = $db->prepare("SELECT * FROM deposit_requests WHERE deposit_id=? AND status='pending'");
    $d->execute([$depId]); $dep = $d->fetch();
    if (!$dep) { echo json_encode(['success'=>false,'message'=>'Not found or already processed.']); exit; }
    $db->prepare("UPDATE deposit_requests SET status='approved',amount_approved=?,admin_notes=?,approved_by=?,approved_at=NOW() WHERE deposit_id=?")
       ->execute([$amt,$notes,currentUser()['user_id'],$depId]);
    $db->prepare("UPDATE users SET balance=balance+? WHERE user_id=?")->execute([$amt,$dep['user_id']]);
    $txnRef = generateRef('TXN');
    $db->prepare("INSERT INTO transactions (sender_id,receiver_id,txn_reference,txn_type,amount,channel,status,fraud_score) VALUES (?,?,?,'deposit',?,'online_banking','completed',0)")
       ->execute([$dep['user_id'],$dep['user_id'],$txnRef,$amt]);
    $db->prepare("INSERT INTO notifications (user_id,title,message,type) VALUES (?,?,?,?)")
       ->execute([$dep['user_id'],'✅ Deposit Approved!',formatUGX($amt)." (Ref: {$dep['deposit_reference']}) credited to your account.",'success']);
    logAudit(currentUser()['user_id'],"Deposit {$dep['deposit_reference']} approved",'deposit');
    echo json_encode(['success'=>true,'message'=>"Deposit approved. ".formatUGX($amt)." credited."]);
    exit;
}

// ─── 6. ADMIN: REJECT ─────────────────────────────────────
if ($action === 'reject_deposit' && isAdmin()) {
    $depId = (int)($_POST['deposit_id']??0);
    $notes = sanitize($_POST['admin_notes']??'');
    $d = $db->prepare("SELECT * FROM deposit_requests WHERE deposit_id=? AND status='pending'");
    $d->execute([$depId]); $dep = $d->fetch();
    if (!$dep) { echo json_encode(['success'=>false,'message'=>'Not found or already processed.']); exit; }
    $db->prepare("UPDATE deposit_requests SET status='rejected',admin_notes=?,approved_by=?,approved_at=NOW() WHERE deposit_id=?")
       ->execute([$notes,currentUser()['user_id'],$depId]);
    $db->prepare("INSERT INTO notifications (user_id,title,message,type) VALUES (?,?,?,?)")
       ->execute([$dep['user_id'],'❌ Deposit Rejected',"Your deposit (Ref: {$dep['deposit_reference']}) was rejected. Reason: $notes",'warning']);
    logAudit(currentUser()['user_id'],"Deposit {$dep['deposit_reference']} rejected",'deposit');
    echo json_encode(['success'=>true,'message'=>'Deposit rejected. Customer notified.']);
    exit;
}

echo json_encode(['success'=>false,'message'=>'Invalid action.']);
