<?php
// ============================================================
//  FraudGuard – Real-Time SSE Stream (stream.php)
//  Save as: C:\xampp\htdocs\fraudguard\php\stream.php
//
//  Server-Sent Events — browser stays connected and receives
//  live pushes without polling. No websocket server needed.
// ============================================================
require_once __DIR__ . '/config.php';
startSession();

// Must be logged in
if (!isLoggedIn()) {
    http_response_code(401);
    echo "data: " . json_encode(['type' => 'auth_error']) . "\n\n";
    exit;
}

$user   = currentUser();
$userId = $user['user_id'];
$role   = $user['role'];
$db     = getDB();

// ── SSE headers ───────────────────────────────────────────
header('Content-Type: text/event-stream');
header('Cache-Control: no-cache');
header('X-Accel-Buffering: no');   // disable nginx buffering
header('Connection: keep-alive');
header('Access-Control-Allow-Origin: *');

// Disable output buffering
if (ob_get_level()) ob_end_clean();
ob_implicit_flush(true);

// ── Helper: send one SSE event ────────────────────────────
function sendEvent(string $type, array $data): void {
    echo "event: $type\n";
    echo "data: " . json_encode($data) . "\n\n";
    flush();
}

// ── Track last-seen IDs to avoid re-sending ───────────────
$lastNotifId  = (int)$db->query("SELECT COALESCE(MAX(notif_id),0) FROM notifications")->fetchColumn();
$lastFeedId   = (int)$db->query("SELECT COALESCE(MAX(feed_id),0)  FROM activity_feed")->fetchColumn();
$lastAlertId  = (int)$db->query("SELECT COALESCE(MAX(alert_id),0) FROM fraud_alerts")->fetchColumn();
$lastDepId    = (int)$db->query("SELECT COALESCE(MAX(deposit_id),0) FROM deposit_requests")->fetchColumn();
$lastWdId     = 0;
// Check if withdrawal_requests table exists
$wdCheck = $db->query("SHOW TABLES LIKE 'withdrawal_requests'")->fetchColumn();
if ($wdCheck) {
    $lastWdId = (int)$db->query("SELECT COALESCE(MAX(withdrawal_id),0) FROM withdrawal_requests")->fetchColumn();
}
$lastTxnId    = (int)$db->query("SELECT COALESCE(MAX(txn_id),0) FROM transactions")->fetchColumn();

// ── Send initial state ────────────────────────────────────
$unreadCount = (int)$db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0")
                        ->execute([$userId]) ? $db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0")->execute([$userId]) : 0;
$stmt = $db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0");
$stmt->execute([$userId]);
$unreadCount = (int)$stmt->fetchColumn();

sendEvent('connected', [
    'message'      => 'Real-time connection established',
    'user_id'      => $userId,
    'role'         => $role,
    'unread_count' => $unreadCount,
    'timestamp'    => date('Y-m-d H:i:s'),
]);

// ── Main loop – check for new events every 2 seconds ─────
$iterations  = 0;
$maxIter     = 150; // auto-reconnect after 5 minutes (150 × 2s)

while ($iterations < $maxIter) {
    $iterations++;

    // Re-ping DB connection
    try { $db->query("SELECT 1"); }
    catch (Exception $e) { $db = getDB(); }

    // ── 1. Personal notifications for this user ───────────
    $notifStmt = $db->prepare("
        SELECT * FROM notifications
        WHERE user_id = ? AND notif_id > ?
        ORDER BY created_at ASC
    ");
    $notifStmt->execute([$userId, $lastNotifId]);
    $newNotifs = $notifStmt->fetchAll();

    foreach ($newNotifs as $n) {
        $lastNotifId = max($lastNotifId, (int)$n['notif_id']);
        sendEvent('notification', [
            'notif_id'   => $n['notif_id'],
            'title'      => $n['title'],
            'message'    => $n['message'],
            'type'       => $n['type'],
            'icon'       => $n['icon'] ?? '🔔',
            'action_url' => $n['action_url'] ?? null,
            'category'   => $n['category'] ?? 'general',
            'created_at' => $n['created_at'],
        ]);
    }

    // ── 2. New transactions for this user (instant feedback) ─
    $txnStmt = $db->prepare("
        SELECT t.*, u.full_name as receiver_name
        FROM transactions t
        LEFT JOIN users u ON t.receiver_id = u.user_id
        WHERE (t.sender_id = ? OR t.receiver_id = ?)
          AND t.txn_id > ?
        ORDER BY t.created_at ASC
        LIMIT 10
    ");
    $txnStmt->execute([$userId, $userId, $lastTxnId]);
    $newTxns = $txnStmt->fetchAll();

    foreach ($newTxns as $t) {
        $lastTxnId = max($lastTxnId, (int)$t['txn_id']);
        $isReceiver = ((int)$t['receiver_id'] === $userId);
        $amt = 'UGX ' . number_format($t['amount'], 0);

        $msg = match($t['status']) {
            'completed' => $isReceiver
                ? "You received $amt from a transfer"
                : "Your transfer of $amt was completed successfully",
            'blocked'   => "Your transfer of $amt was BLOCKED (fraud score: {$t['fraud_score']}/100)",
            'flagged'   => "Your transfer of $amt was flagged for review (fraud score: {$t['fraud_score']}/100)",
            default     => "Transaction of $amt is {$t['status']}"
        };

        $icon = match($t['status']) {
            'completed' => $isReceiver ? '💰' : '✅',
            'blocked'   => '🚫',
            'flagged'   => '⚠️',
            default     => '💳'
        };

        sendEvent('transaction_update', [
            'txn_id'      => $t['txn_id'],
            'reference'   => $t['txn_reference'],
            'type'        => $t['txn_type'],
            'amount'      => $t['amount'],
            'status'      => $t['status'],
            'fraud_score' => $t['fraud_score'],
            'message'     => $msg,
            'icon'        => $icon,
            'is_receiver' => $isReceiver,
            'created_at'  => $t['created_at'],
        ]);
    }

    // ── 3. Deposit status changes ─────────────────────────
    $depStmt = $db->prepare("
        SELECT * FROM deposit_requests
        WHERE user_id = ? AND deposit_id > ?
        ORDER BY created_at ASC
        LIMIT 10
    ");
    $depStmt->execute([$userId, $lastDepId]);
    $newDeps = $depStmt->fetchAll();

    foreach ($newDeps as $d) {
        $lastDepId = max($lastDepId, (int)$d['deposit_id']);
    }

    // Check for deposit approvals/rejections (status changed)
    $depUpdateStmt = $db->prepare("
        SELECT * FROM deposit_requests
        WHERE user_id = ? AND status != 'pending'
          AND approved_at > DATE_SUB(NOW(), INTERVAL 5 SECOND)
        ORDER BY approved_at DESC
        LIMIT 5
    ");
    $depUpdateStmt->execute([$userId]);
    $depUpdates = $depUpdateStmt->fetchAll();

    foreach ($depUpdates as $d) {
        $amt = 'UGX ' . number_format($d['amount_approved'] ?: $d['amount'], 0);
        if ($d['status'] === 'approved') {
            sendEvent('deposit_update', [
                'reference' => $d['deposit_reference'],
                'status'    => 'approved',
                'amount'    => $d['amount_approved'],
                'icon'      => '✅',
                'message'   => "Your deposit of $amt has been APPROVED and credited to your account!",
                'type'      => 'success',
            ]);
        } elseif ($d['status'] === 'rejected') {
            sendEvent('deposit_update', [
                'reference' => $d['deposit_reference'],
                'status'    => 'rejected',
                'icon'      => '❌',
                'message'   => "Your deposit request was rejected. Reason: {$d['admin_notes']}",
                'type'      => 'warning',
            ]);
        }
    }

    // ── 4. Withdrawal status changes ─────────────────────
    if ($wdCheck) {
        $wdUpdateStmt = $db->prepare("
            SELECT * FROM withdrawal_requests
            WHERE user_id = ? AND status != 'pending'
              AND processed_at > DATE_SUB(NOW(), INTERVAL 5 SECOND)
            ORDER BY processed_at DESC
            LIMIT 5
        ");
        $wdUpdateStmt->execute([$userId]);
        $wdUpdates = $wdUpdateStmt->fetchAll();

        foreach ($wdUpdates as $w) {
            $amt = 'UGX ' . number_format($w['amount'], 0);
            if ($w['status'] === 'approved') {
                sendEvent('withdrawal_update', [
                    'reference' => $w['withdrawal_reference'],
                    'status'    => 'approved',
                    'amount'    => $w['amount'],
                    'icon'      => '💵',
                    'message'   => "Your withdrawal of $amt has been APPROVED! Sending to {$w['account_number']}.",
                    'type'      => 'success',
                ]);
            } elseif ($w['status'] === 'rejected') {
                sendEvent('withdrawal_update', [
                    'reference' => $w['withdrawal_reference'],
                    'status'    => 'rejected',
                    'icon'      => '❌',
                    'message'   => "Your withdrawal was rejected and $amt refunded. Reason: {$w['admin_notes']}",
                    'type'      => 'warning',
                ]);
            }
        }
    }

    // ── 5. Refund case updates ────────────────────────────
    $caseStmt = $db->prepare("
        SELECT * FROM refund_cases
        WHERE complainant_id = ?
          AND updated_at > DATE_SUB(NOW(), INTERVAL 5 SECOND)
          AND status != 'submitted'
        ORDER BY updated_at DESC
        LIMIT 5
    ");
    $caseStmt->execute([$userId]);
    $caseUpdates = $caseStmt->fetchAll();

    foreach ($caseUpdates as $c) {
        $icon = match($c['status']) {
            'approved', 'refunded' => '✅',
            'rejected'             => '❌',
            default                => '📋'
        };
        $amt = $c['amount_approved'] > 0 ? ' UGX ' . number_format($c['amount_approved'], 0) : '';
        sendEvent('case_update', [
            'case_reference' => $c['case_reference'],
            'status'         => $c['status'],
            'icon'           => $icon,
            'message'        => "Your refund case {$c['case_reference']} is now: " . strtoupper($c['status']) . ($amt ? " — $amt" : ''),
            'type'           => in_array($c['status'], ['approved','refunded']) ? 'success' : 'info',
        ]);
    }

    // ── 6. Admin: new fraud alerts ────────────────────────
    if (in_array($role, ['admin', 'fraud_officer'])) {
        $alertStmt = $db->prepare("
            SELECT fa.*, u.full_name, t.txn_reference, t.amount
            FROM fraud_alerts fa
            JOIN users u ON fa.user_id = u.user_id
            JOIN transactions t ON fa.txn_id = t.txn_id
            WHERE fa.alert_id > ?
            ORDER BY fa.created_at ASC
            LIMIT 10
        ");
        $alertStmt->execute([$lastAlertId]);
        $newAlerts = $alertStmt->fetchAll();

        foreach ($newAlerts as $a) {
            $lastAlertId = max($lastAlertId, (int)$a['alert_id']);
            $amt = 'UGX ' . number_format($a['amount'], 0);
            sendEvent('fraud_alert', [
                'alert_id'  => $a['alert_id'],
                'severity'  => $a['severity'],
                'user'      => $a['full_name'],
                'txn_ref'   => $a['txn_reference'],
                'amount'    => $a['amount'],
                'type'      => $a['alert_type'],
                'message'   => "🚨 {$a['severity']} fraud alert: {$a['full_name']} — $amt — {$a['alert_type']}",
                'icon'      => $a['severity'] === 'critical' ? '🚨' : '⚠️',
                'created_at'=> $a['created_at'],
            ]);
        }

        // ── 7. Admin: new deposit requests ────────────────
        $adminDepStmt = $db->prepare("
            SELECT dr.*, u.full_name, u.phone
            FROM deposit_requests dr
            JOIN users u ON dr.user_id = u.user_id
            WHERE dr.deposit_id > ? AND dr.status = 'pending'
            ORDER BY dr.created_at ASC
            LIMIT 10
        ");
        $adminDepStmt->execute([$lastDepId]);
        $adminNewDeps = $adminDepStmt->fetchAll();

        foreach ($adminNewDeps as $d) {
            $lastDepId = max($lastDepId, (int)$d['deposit_id']);
            $amt = 'UGX ' . number_format($d['amount'], 0);
            sendEvent('admin_deposit', [
                'deposit_id' => $d['deposit_id'],
                'reference'  => $d['deposit_reference'],
                'user'       => $d['full_name'],
                'phone'      => $d['phone'],
                'amount'     => $d['amount'],
                'method'     => $d['payment_method'],
                'message'    => "💰 New deposit request: {$d['full_name']} — $amt via {$d['payment_method']}",
                'icon'       => '💰',
                'action_url' => 'admin_deposits.php',
            ]);
        }

        // ── 8. Admin: new withdrawal requests ─────────────
        if ($wdCheck) {
            $adminWdStmt = $db->prepare("
                SELECT wr.*, u.full_name, u.phone
                FROM withdrawal_requests wr
                JOIN users u ON wr.user_id = u.user_id
                WHERE wr.withdrawal_id > ? AND wr.status = 'pending'
                ORDER BY wr.created_at ASC
                LIMIT 10
            ");
            $adminWdStmt->execute([$lastWdId]);
            $adminNewWds = $adminWdStmt->fetchAll();

            foreach ($adminNewWds as $w) {
                $lastWdId = max($lastWdId, (int)$w['withdrawal_id']);
                $amt = 'UGX ' . number_format($w['amount'], 0);
                sendEvent('admin_withdrawal', [
                    'withdrawal_id' => $w['withdrawal_id'],
                    'reference'     => $w['withdrawal_reference'],
                    'user'          => $w['full_name'],
                    'phone'         => $w['phone'],
                    'amount'        => $w['amount'],
                    'method'        => $w['method'],
                    'account'       => $w['account_number'],
                    'message'       => "💵 New withdrawal: {$w['full_name']} — $amt to {$w['method']}",
                    'icon'          => '💵',
                    'action_url'    => 'admin_withdrawals.php',
                ]);
            }
        }

        // ── 9. Admin: new refund cases ─────────────────────
        $caseNewStmt = $db->prepare("
            SELECT rc.*, u.full_name, u.phone
            FROM refund_cases rc
            JOIN users u ON rc.complainant_id = u.user_id
            WHERE rc.submitted_at > DATE_SUB(NOW(), INTERVAL 5 SECOND)
              AND rc.status = 'submitted'
            ORDER BY rc.submitted_at ASC
            LIMIT 5
        ");
        $caseNewStmt->execute();
        $newCases = $caseNewStmt->fetchAll();

        foreach ($newCases as $c) {
            $amt = 'UGX ' . number_format($c['amount_claimed'], 0);
            sendEvent('admin_case', [
                'case_id'   => $c['case_id'],
                'reference' => $c['case_reference'],
                'user'      => $c['full_name'],
                'amount'    => $c['amount_claimed'],
                'priority'  => $c['priority'],
                'message'   => "📁 New refund case [{$c['priority']}]: {$c['full_name']} — $amt",
                'icon'      => '📁',
                'action_url'=> 'admin_cases.php',
            ]);
        }

        // ── 10. Admin: activity feed ──────────────────────
        $feedStmt = $db->prepare("
            SELECT * FROM activity_feed
            WHERE feed_id > ?
            ORDER BY created_at ASC
            LIMIT 20
        ");
        $feedStmt->execute([$lastFeedId]);
        $newFeed = $feedStmt->fetchAll();

        foreach ($newFeed as $f) {
            $lastFeedId = max($lastFeedId, (int)$f['feed_id']);
            sendEvent('activity', [
                'feed_id'     => $f['feed_id'],
                'event_type'  => $f['event_type'],
                'title'       => $f['title'],
                'description' => $f['description'],
                'actor'       => $f['actor_name'],
                'icon'        => $f['icon'],
                'color'       => $f['color'],
                'created_at'  => $f['created_at'],
            ]);
        }
    }

    // ── Send heartbeat every 10 iterations (20s) ─────────
    if ($iterations % 10 === 0) {
        $stmt2 = $db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0");
        $stmt2->execute([$userId]);
        $cnt = (int)$stmt2->fetchColumn();
        sendEvent('heartbeat', [
            'timestamp'    => date('Y-m-d H:i:s'),
            'unread_count' => $cnt,
        ]);
    }

    // Check if connection is still alive
    if (connection_aborted()) break;

    sleep(2); // Poll every 2 seconds
}

// Tell client to reconnect after auto-close
sendEvent('reconnect', ['message' => 'Stream refreshing...']);
