<?php
// ============================================================
//  FraudGuard – Auto Responder (auto_respond.php)
//  Called after every transaction/deposit/withdrawal submit
//  Sends instant automated responses WITHOUT waiting for admin
// ============================================================
require_once __DIR__ . '/config.php';

/**
 * Log to activity feed (admin live feed)
 */
function feedLog(int $userId, string $actorName, string $eventType,
                 string $title, string $desc, string $icon = '📋',
                 string $color = 'blue', int $refId = 0, string $refType = ''): void
{
    $db = getDB();
    $db->prepare("
        INSERT INTO activity_feed
          (user_id, actor_name, event_type, title, description, icon, color, ref_id, ref_type)
        VALUES (?,?,?,?,?,?,?,?,?)
    ")->execute([$userId, $actorName, $eventType, $title, $desc, $icon, $color, $refId, $refType]);
}

/**
 * Send an instant notification to a user with optional action URL
 */
function instantNotify(int $userId, string $title, string $message,
                       string $type = 'info', string $icon = '🔔',
                       string $actionUrl = '', string $category = 'general'): void
{
    $db = getDB();
    $db->prepare("
        INSERT INTO notifications
          (user_id, title, message, type, is_instant, icon, action_url, category)
        VALUES (?,?,?,?,1,?,?,?)
    ")->execute([$userId, $title, $message, $type, $icon, $actionUrl, $category]);
}

/**
 * Notify all admins instantly
 */
function notifyAdmins(string $title, string $message, string $type = 'info',
                      string $icon = '🔔', string $actionUrl = '', string $category = 'general'): void
{
    $db    = getDB();
    $admins= $db->query("SELECT user_id FROM users WHERE role IN ('admin','fraud_officer') AND status='active'")->fetchAll();
    foreach ($admins as $admin) {
        instantNotify((int)$admin['user_id'], $title, $message, $type, $icon, $actionUrl, $category);
    }
}

// ════════════════════════════════════════════════════════════
//  AUTO RESPONSES PER EVENT TYPE
// ════════════════════════════════════════════════════════════

/**
 * Called when a transfer is submitted
 * $txn = transaction row, $fraudResult = engine output
 */
function autoRespondTransfer(array $txn, array $fraudResult, string $senderName, int $senderId): void
{
    $amt    = 'UGX ' . number_format($txn['amount'], 0);
    $ref    = $txn['txn_reference'];
    $score  = $fraudResult['score'];
    $action = $fraudResult['action'];

    switch ($action) {
        case 'allow':
        case 'alert':
            // ── Instant success response to sender ────────
            instantNotify($senderId,
                '✅ Transfer Sent Successfully',
                "Your transfer of $amt (Ref: $ref) has been processed successfully. The recipient has been credited.",
                'success', '✅', 'transactions.php', 'transfer'
            );
            // ── Notify receiver ───────────────────────────
            if (!empty($txn['receiver_id'])) {
                $db = getDB();
                $receiverRow = $db->prepare("SELECT full_name FROM users WHERE user_id=?");
                $receiverRow->execute([$txn['receiver_id']]);
                $receiver = $receiverRow->fetch();
                instantNotify((int)$txn['receiver_id'],
                    '💰 Money Received!',
                    "You have received $amt from $senderName. Ref: $ref. Check your updated balance.",
                    'success', '💰', 'transactions.php', 'transfer'
                );
            }
            if ($action === 'alert') {
                instantNotify($senderId,
                    '⚠️ Low-Risk Alert on Your Transfer',
                    "Your transfer of $amt was allowed but a minor security flag was raised (score: $score/100). If you did not make this transfer, report it immediately.",
                    'warning', '⚠️', 'refunds.php', 'security'
                );
            }
            feedLog($senderId, $senderName, 'transfer_success',
                "Transfer Completed: $amt", "Ref: $ref | Score: $score/100", '✅', 'green',
                (int)$txn['txn_id'], 'transaction');
            break;

        case 'flag':
            instantNotify($senderId,
                '🟠 Transfer Flagged for Review',
                "Your transfer of $amt (Ref: $ref) has been flagged due to a suspicious pattern (score: $score/100). Funds are held pending review. You will be notified within minutes.",
                'warning', '🟠', 'transactions.php', 'security'
            );
            notifyAdmins(
                '🟠 Flagged Transaction — Action Required',
                "Transfer of $amt by $senderName flagged (score: $score/100). Ref: $ref. Review required.",
                'warning', '🟠', 'transactions.php', 'fraud'
            );
            feedLog($senderId, $senderName, 'transfer_flagged',
                "Transfer Flagged: $amt", "Ref: $ref | Fraud score: $score/100 — Awaiting review",
                '🟠', 'amber', (int)$txn['txn_id'], 'transaction');
            break;

        case 'block':
            instantNotify($senderId,
                '🚫 Transfer Blocked — Fraud Detected',
                "Your transfer of $amt (Ref: $ref) was BLOCKED automatically. Fraud score: $score/100. Reason: " . implode(', ', array_column($fraudResult['flags'] ?? [], 'detail')) . ". No money was deducted. If this was a mistake, contact support.",
                'warning', '🚫', 'refunds.php', 'security'
            );
            notifyAdmins(
                '🚨 HIGH RISK — Transfer Blocked',
                "Transfer of $amt by $senderName BLOCKED. Score: $score/100. Ref: $ref. Fraud detection triggered.",
                'warning', '🚨', 'admin_alerts.php', 'fraud'
            );
            feedLog($senderId, $senderName, 'transfer_blocked',
                "Transfer BLOCKED: $amt", "Ref: $ref | Score: $score/100 — Automatically blocked",
                '🚨', 'red', (int)$txn['txn_id'], 'transaction');
            break;
    }
}

/**
 * Called when a deposit request is submitted
 */
function autoRespondDeposit(array $dep, string $userName, int $userId): void
{
    $amt = 'UGX ' . number_format($dep['amount'], 0);
    $ref = $dep['deposit_reference'];

    // ── Instant acknowledgement to customer ───────────────
    instantNotify($userId,
        '📥 Deposit Request Received',
        "Your deposit request of $amt via {$dep['payment_method']} (Ref: $ref) has been received. Our team is verifying your payment now. You will be notified immediately once it is confirmed — usually within a few minutes during business hours.",
        'info', '📥', 'deposit.php', 'deposit'
    );

    // ── Instant alert to all admins ───────────────────────
    notifyAdmins(
        '💰 New Deposit Request — Verify Now',
        "Customer $userName requests a deposit of $amt via {$dep['payment_method']}. Payment Ref: {$dep['payment_ref']}. Please verify and approve.",
        'info', '💰', 'admin_deposits.php', 'deposit'
    );

    feedLog($userId, $userName, 'deposit_request',
        "Deposit Request: $amt", "Via {$dep['payment_method']} | Payment ref: {$dep['payment_ref']} | Ref: $ref",
        '💰', 'blue', (int)$dep['deposit_id'], 'deposit');
}

/**
 * Called when a deposit is approved or rejected
 */
function autoRespondDepositDecision(array $dep, string $adminName, string $decision): void
{
    $amt = 'UGX ' . number_format($dep['amount_approved'] ?: $dep['amount'], 0);
    $ref = $dep['deposit_reference'];

    if ($decision === 'approved') {
        instantNotify((int)$dep['user_id'],
            '✅ Deposit Approved — Balance Updated!',
            "Great news! Your deposit of $amt (Ref: $ref) has been verified and CREDITED to your account right now. Your balance has been updated. You can transfer or withdraw immediately.",
            'success', '✅', 'dashboard.php', 'deposit'
        );
        feedLog((int)$dep['user_id'], $adminName, 'deposit_approved',
            "Deposit Approved: $amt", "Ref: $ref | Credited by $adminName", '✅', 'green',
            (int)$dep['deposit_id'], 'deposit');
    } else {
        instantNotify((int)$dep['user_id'],
            '❌ Deposit Request Rejected',
            "Your deposit request of $amt (Ref: $ref) was not approved. Reason: {$dep['admin_notes']}. Please contact support if you believe this is an error.",
            'warning', '❌', 'deposit.php', 'deposit'
        );
        feedLog((int)$dep['user_id'], $adminName, 'deposit_rejected',
            "Deposit Rejected: $amt", "Ref: $ref | Reason: {$dep['admin_notes']}", '❌', 'red',
            (int)$dep['deposit_id'], 'deposit');
    }
}

/**
 * Called when a withdrawal is submitted
 */
function autoRespondWithdrawal(array $wd, string $userName, int $userId): void
{
    $amt    = 'UGX ' . number_format($wd['amount'], 0);
    $payout = 'UGX ' . number_format($wd['amount'] * 0.99, 0);
    $ref    = $wd['withdrawal_reference'];

    instantNotify($userId,
        '📤 Withdrawal Request Received',
        "Your withdrawal of $amt (payout $payout after 1% fee) to {$wd['method']} account {$wd['account_number']} (Ref: $ref) is being processed. Funds have been held from your balance. You will be notified immediately when it is approved and sent.",
        'info', '📤', 'withdraw.php', 'withdrawal'
    );

    notifyAdmins(
        '💵 New Withdrawal — Process Now',
        "Customer $userName wants to withdraw $amt to {$wd['method']} ({$wd['account_number']}). Ref: $ref. Please verify and approve.",
        'info', '💵', 'admin_withdrawals.php', 'withdrawal'
    );

    feedLog($userId, $userName, 'withdrawal_request',
        "Withdrawal Request: $amt", "To {$wd['method']}: {$wd['account_number']} | Ref: $ref",
        '💵', 'blue', (int)$wd['withdrawal_id'], 'withdrawal');
}

/**
 * Called when a withdrawal is approved or rejected
 */
function autoRespondWithdrawalDecision(array $wd, string $adminName, string $decision): void
{
    $amt = 'UGX ' . number_format($wd['amount'], 0);
    $ref = $wd['withdrawal_reference'];

    if ($decision === 'approved') {
        instantNotify((int)$wd['user_id'],
            '✅ Withdrawal Approved — Money Sent!',
            "Your withdrawal of $amt (Ref: $ref) has been APPROVED. The money is being sent to your {$wd['method']} account ({$wd['account_number']}) now. You will receive it shortly depending on your network.",
            'success', '💵', 'withdraw.php', 'withdrawal'
        );
        feedLog((int)$wd['user_id'], $adminName, 'withdrawal_approved',
            "Withdrawal Approved: $amt", "Sent to {$wd['method']}: {$wd['account_number']} | Ref: $ref",
            '✅', 'green', (int)$wd['withdrawal_id'], 'withdrawal');
    } else {
        instantNotify((int)$wd['user_id'],
            '❌ Withdrawal Rejected — Funds Refunded',
            "Your withdrawal of $amt (Ref: $ref) was rejected. Reason: {$wd['admin_notes']}. Your $amt has been immediately refunded back to your account balance.",
            'warning', '❌', 'withdraw.php', 'withdrawal'
        );
        feedLog((int)$wd['user_id'], $adminName, 'withdrawal_rejected',
            "Withdrawal Rejected + Refunded: $amt", "Reason: {$wd['admin_notes']} | Ref: $ref",
            '❌', 'red', (int)$wd['withdrawal_id'], 'withdrawal');
    }
}

/**
 * Called when a refund case status changes
 */
function autoRespondCaseUpdate(array $case, string $adminName): void
{
    $amt = $case['amount_approved'] > 0 ? 'UGX ' . number_format($case['amount_approved'], 0) : '';
    $ref = $case['case_reference'];

    $messages = [
        'under_review' => [
            'title'   => '🔍 Your Case is Under Review',
            'message' => "Your refund case $ref is now being reviewed by our fraud team. We will update you as soon as a decision is made.",
            'type'    => 'info', 'icon' => '🔍',
        ],
        'approved' => [
            'title'   => '✅ Refund Approved!',
            'message' => "Your refund case $ref has been APPROVED! Amount: $amt. The money will be credited to your account shortly.",
            'type'    => 'success', 'icon' => '✅',
        ],
        'rejected' => [
            'title'   => '❌ Refund Case Rejected',
            'message' => "Your refund case $ref was rejected. Admin notes: {$case['admin_notes']}. Contact support if you have additional evidence.",
            'type'    => 'warning', 'icon' => '❌',
        ],
        'refunded' => [
            'title'   => '💰 Refund Processed — Money Back!',
            'message' => "Your refund of $amt for case $ref has been PROCESSED and CREDITED to your account. Check your balance now!",
            'type'    => 'success', 'icon' => '💰',
        ],
    ];

    $m = $messages[$case['status']] ?? null;
    if (!$m) return;

    instantNotify((int)$case['complainant_id'],
        $m['title'], $m['message'], $m['type'], $m['icon'], 'refunds.php', 'refund'
    );

    feedLog((int)$case['complainant_id'], $adminName, 'case_' . $case['status'],
        "Case {$case['status']}: $ref", $m['message'], $m['icon'],
        in_array($case['status'], ['approved','refunded']) ? 'green' : 'amber',
        (int)$case['case_id'], 'refund_case');
}

/**
 * Called when a new user registers
 */
function autoRespondRegistration(int $userId, string $userName, string $accNo): void
{
    instantNotify($userId,
        '🎉 Welcome to FraudGuard!',
        "Hello $userName! Your account ($accNo) is ready. You can now deposit money, make transfers, and enjoy 24/7 fraud protection. Your account is monitored in real-time for security.",
        'success', '🎉', 'dashboard.php', 'account'
    );

    notifyAdmins(
        '👤 New User Registered',
        "New customer: $userName | Account: $accNo. Registration successful.",
        'info', '👤', 'admin_users.php', 'users'
    );

    feedLog($userId, $userName, 'registration',
        "New User: $userName", "Account $accNo created and activated", '👤', 'blue', $userId, 'user');
}
