<?php
require_once 'php/config.php';
startSession(); requireLogin();
$user = currentUser();
if (isAdmin()) { header('Location: admin_deposits.php'); exit; }

$db = getDB();
$bs = $db->prepare("SELECT balance, account_no FROM users WHERE user_id=?");
$bs->execute([$user['user_id']]);
$acct    = $bs->fetch();
$balance = (float)($acct['balance']     ?? 0);
$accNo   = (string)($acct['account_no'] ?? '---');

$todayCount = 0;
try {
    $cs = $db->prepare("SELECT total_count FROM deposit_daily_count WHERE user_id=? AND dep_date=CURDATE()");
    $cs->execute([$user['user_id']]);
    $cr = $cs->fetch();
    $todayCount = (int)($cr['total_count'] ?? 0);
} catch (Exception $e) { $todayCount = 0; }

$needsQs = ($todayCount >= 2);
$questions = [];
try {
    $questions = $db->query("SELECT * FROM fraud_questions WHERE is_active=1 ORDER BY risk_weight DESC")->fetchAll();
} catch (Exception $e) { $questions = []; }
if (empty($questions)) {
    $questions = [
        ['q_id'=>1,'question'=>'Where did the money you are depositing come from?'],
        ['q_id'=>2,'question'=>'What is the purpose of this deposit?'],
        ['q_id'=>3,'question'=>'Is this money from your personal income or savings?'],
        ['q_id'=>4,'question'=>'Did someone ask or instruct you to make this deposit?'],
        ['q_id'=>5,'question'=>'Are you making this deposit on behalf of someone else?'],
        ['q_id'=>6,'question'=>'Have you recently received money from an unknown or unexpected source?'],
        ['q_id'=>7,'question'=>'Is this your normal deposit amount compared to previous deposits?'],
        ['q_id'=>8,'question'=>'Can you confirm this is your own money and no one is forcing you?'],
    ];
}
$qCount = count($questions);

$depositHistory = [];
try {
    $hStmt = $db->prepare("SELECT deposit_id,deposit_reference,amount,amount_approved,payment_method,status,deposit_count,auto_approved,admin_notes,created_at FROM deposit_requests WHERE user_id=? ORDER BY created_at DESC LIMIT 20");
    $hStmt->execute([$user['user_id']]);
    $depositHistory = $hStmt->fetchAll();
} catch (Exception $e) {
    try {
        $hStmt = $db->prepare("SELECT deposit_id,deposit_reference,amount,amount_approved,payment_method,status,admin_notes,created_at FROM deposit_requests WHERE user_id=? ORDER BY created_at DESC LIMIT 20");
        $hStmt->execute([$user['user_id']]);
        $depositHistory = $hStmt->fetchAll();
    } catch (Exception $e2) { $depositHistory = []; }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Deposit Money – FraudGuard</title>
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@300;400;500;600;700&family=Syne:wght@700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="css/style.css">
<style>
/* ── Step wizard ── */
.wizard-wrap { max-width: 500px; margin: 0 auto; }

.step-indicator {
  display: flex; align-items: center; gap: 0;
  margin-bottom: 32px;
}
.step-bubble {
  width: 36px; height: 36px; border-radius: 50%;
  display: flex; align-items: center; justify-content: center;
  font-size: 13px; font-weight: 700; flex-shrink: 0;
  border: 2px solid var(--border);
  background: var(--surface2); color: var(--muted);
  transition: all .3s; position: relative; z-index: 1;
}
.step-bubble.active { background: var(--accent); border-color: var(--accent); color: #000; box-shadow: 0 0 0 4px rgba(0,212,255,.15); }
.step-bubble.done   { background: var(--success); border-color: var(--success); color: #000; }
.step-line  { flex: 1; height: 2px; background: var(--border); transition: background .4s; }
.step-line.done { background: var(--success); }
.step-label-row {
  display: flex; justify-content: space-between;
  margin-top: 8px; margin-bottom: 24px;
  padding: 0 4px;
}
.step-label { font-size: 10px; color: var(--muted); text-align: center; flex: 1; text-transform: uppercase; letter-spacing: .4px; transition: color .3s; }
.step-label.active { color: var(--accent); font-weight: 700; }
.step-label.done   { color: var(--success); }

/* ── Panels ── */
.panel { display: none; }
.panel.active { display: block; animation: panelIn .3s ease; }
@keyframes panelIn { from{opacity:0;transform:translateY(8px)} to{opacity:1;transform:none} }

/* ── Method cards ── */
.method-grid { display: flex; flex-direction: column; gap: 12px; margin-bottom: 8px; }
.mcard {
  padding: 18px 20px;
  background: var(--surface2);
  border: 2px solid var(--border);
  border-radius: 16px;
  cursor: pointer;
  transition: all .2s;
  display: flex; align-items: center; gap: 16px;
  position: relative; overflow: hidden;
}
.mcard::before {
  content: ''; position: absolute; inset: 0;
  opacity: 0; transition: opacity .2s;
}
.mcard.mtn::before   { background: linear-gradient(135deg, rgba(255,179,0,.06), transparent); }
.mcard.airtel::before{ background: linear-gradient(135deg, rgba(229,57,53,.06), transparent); }
.mcard.bank::before  { background: linear-gradient(135deg, rgba(0,212,255,.06), transparent); }
.mcard:hover { transform: translateY(-2px); box-shadow: 0 8px 24px rgba(0,0,0,.3); }
.mcard:hover::before { opacity: 1; }
.mcard.mtn:hover   { border-color: #FFB300; }
.mcard.airtel:hover{ border-color: #E53935; }
.mcard.bank:hover  { border-color: var(--accent); }

.mcard-icon {
  width: 52px; height: 52px; border-radius: 14px;
  display: flex; align-items: center; justify-content: center;
  font-size: 26px; flex-shrink: 0;
}
.mcard.mtn   .mcard-icon { background: rgba(255,179,0,.12); }
.mcard.airtel .mcard-icon{ background: rgba(229,57,53,.12); }
.mcard.bank  .mcard-icon { background: rgba(0,212,255,.12); }
.mcard-name  { font-size: 16px; font-weight: 700; margin-bottom: 3px; }
.mcard.mtn   .mcard-name  { color: #FFB300; }
.mcard.airtel .mcard-name { color: #E53935; }
.mcard.bank  .mcard-name  { color: var(--accent); }
.mcard-desc  { font-size: 12px; color: var(--muted); line-height: 1.5; }
.mcard-arrow { margin-left: auto; color: var(--muted); font-size: 20px; flex-shrink: 0; }

/* ── Amount input ── */
.amount-display {
  background: var(--surface2);
  border: 2px solid var(--border);
  border-radius: 16px;
  padding: 24px;
  text-align: center;
  margin-bottom: 20px;
  transition: border-color .2s;
}
.amount-display:focus-within { border-color: var(--accent); }
.amount-label { font-size: 12px; color: var(--muted); text-transform: uppercase; letter-spacing: 1px; margin-bottom: 10px; }
.amount-prefix { font-size: 22px; font-weight: 700; color: var(--muted); }
.amount-input {
  font-family: 'Syne', sans-serif; font-size: 44px; font-weight: 800;
  background: transparent; border: none; color: var(--white);
  width: 200px; text-align: center; caret-color: var(--accent);
  outline: none;
}
.amount-input::placeholder { color: var(--border); }
.fee-note { font-size: 12px; color: var(--muted); margin-top: 10px; }
.quick-row { display: flex; gap: 8px; flex-wrap: wrap; justify-content: center; margin-bottom: 20px; }
.quick-pill {
  padding: 6px 14px; background: var(--surface2);
  border: 1px solid var(--border); border-radius: 20px;
  font-size: 13px; font-weight: 600; color: var(--muted);
  cursor: pointer; transition: all .2s;
}
.quick-pill:hover { border-color: var(--accent); color: var(--accent); }

/* ── Phone input ── */
.phone-wrap {
  background: var(--surface2); border: 2px solid var(--border);
  border-radius: 14px; padding: 18px 20px; margin-bottom: 16px;
  transition: border-color .2s;
}
.phone-wrap:focus-within { border-color: var(--accent); }
.phone-flag { font-size: 22px; }
.phone-code { font-size: 15px; font-weight: 700; color: var(--muted); }
.phone-input {
  flex: 1; background: transparent; border: none;
  font-family: 'Space Grotesk', sans-serif; font-size: 20px;
  font-weight: 700; color: var(--white); outline: none;
  letter-spacing: 2px;
}
.phone-input::placeholder { color: var(--border); letter-spacing: 1px; }

/* ── MoMo push screen ── */
.phone-mockup {
  width: 260px; margin: 0 auto 24px;
  background: #1a1a2e; border-radius: 30px;
  padding: 20px; border: 2px solid #333;
  box-shadow: 0 20px 60px rgba(0,0,0,.5);
  position: relative;
}
.phone-mockup::before {
  content: ''; position: absolute; top: 12px; left: 50%; transform: translateX(-50%);
  width: 60px; height: 5px; background: #333; border-radius: 3px;
}
.momo-screen {
  background: #FFB300; border-radius: 18px;
  padding: 20px 16px; text-align: center;
  font-family: Arial, sans-serif;
}
.momo-logo { font-size: 28px; font-weight: 900; color: #000; letter-spacing: -1px; }
.momo-logo span { color: #fff; }
.momo-title { font-size: 12px; font-weight: 700; color: #000; margin: 6px 0; text-transform: uppercase; }
.momo-msg { font-size: 11px; color: #333; line-height: 1.6; margin: 10px 0; text-align: left; background: rgba(0,0,0,.08); padding: 10px; border-radius: 8px; }
.momo-amount { font-size: 24px; font-weight: 900; color: #000; margin: 8px 0; }
.momo-pin-row { display: flex; gap: 8px; justify-content: center; margin-top: 12px; }
.momo-pin-box {
  width: 36px; height: 44px; background: #fff; border-radius: 8px;
  display: flex; align-items: center; justify-content: center;
  font-size: 22px; font-weight: 900; color: #333;
  border: 2px solid rgba(0,0,0,.1);
}
.momo-pin-box.filled { background: #000; color: #FFB300; }
.momo-ok-btn {
  width: 100%; margin-top: 14px; padding: 10px;
  background: #000; color: #FFB300;
  border: none; border-radius: 10px; font-size: 14px; font-weight: 800;
  cursor: pointer; letter-spacing: .5px;
}

.airtel-screen {
  background: linear-gradient(160deg,#E53935,#b71c1c);
  border-radius: 18px; padding: 20px 16px; text-align: center;
  font-family: Arial, sans-serif;
}
.airtel-logo { font-size: 22px; font-weight: 900; color: #fff; }
.airtel-pin-box.filled { background: #E53935; color: #fff; border-color: #fff; }

.bank-screen {
  background: linear-gradient(160deg,#1a237e,#283593);
  border-radius: 18px; padding: 20px 16px; text-align: center;
}
.bank-ref { font-family: monospace; font-size: 22px; font-weight: 700; color: #fff; letter-spacing: 4px; background: rgba(255,255,255,.1); padding: 10px; border-radius: 8px; margin: 12px 0; }
.bank-desc { font-size: 12px; color: rgba(255,255,255,.7); line-height: 1.7; }

/* ── PIN input dots ── */
.pin-dots { display: flex; gap: 12px; justify-content: center; margin: 16px 0; }
.pin-dot { width: 16px; height: 16px; border-radius: 50%; border: 2px solid var(--border); transition: all .2s; }
.pin-dot.filled { background: var(--accent); border-color: var(--accent); }
.pin-hidden { position: absolute; opacity: 0; width: 1px; height: 1px; }
.numpad { display: grid; grid-template-columns: repeat(3,1fr); gap: 10px; max-width: 220px; margin: 0 auto 16px; }
.numpad-key {
  padding: 14px; background: var(--surface2); border: 1px solid var(--border);
  border-radius: 12px; text-align: center; font-size: 18px; font-weight: 700;
  cursor: pointer; transition: all .15s; user-select: none;
}
.numpad-key:hover { background: var(--border); }
.numpad-key:active { transform: scale(.94); }
.numpad-key.del { font-size: 16px; color: var(--danger); }

/* ── Processing spinner ── */
.processing-wrap { text-align: center; padding: 20px 0; }
.big-spinner {
  width: 64px; height: 64px; margin: 0 auto 20px;
  border: 4px solid var(--border);
  border-top-color: var(--accent);
  border-radius: 50%;
  animation: spin .8s linear infinite;
}
@keyframes spin { to { transform: rotate(360deg); } }
.processing-steps { display: flex; flex-direction: column; gap: 10px; margin-top: 20px; }
.proc-step { display: flex; align-items: center; gap: 12px; font-size: 13px; color: var(--muted); }
.proc-step.done   { color: var(--success); }
.proc-step.active { color: var(--text); }
.proc-icon { width: 24px; height: 24px; border-radius: 50%; border: 2px solid var(--border); display: flex; align-items: center; justify-content: center; font-size: 12px; flex-shrink: 0; }
.proc-step.done   .proc-icon { background: var(--success); border-color: var(--success); color: #000; }
.proc-step.active .proc-icon { border-color: var(--accent); animation: borderPulse 1s ease-in-out infinite; }
@keyframes borderPulse { 0%,100%{border-color:var(--accent)} 50%{border-color:transparent} }

/* ── Success screen ── */
.success-circle {
  width: 90px; height: 90px; margin: 0 auto 20px;
  background: rgba(0,230,118,.12); border: 2px solid var(--success);
  border-radius: 50%; display: flex; align-items: center; justify-content: center;
  font-size: 40px; animation: popIn .4s cubic-bezier(.34,1.56,.64,1);
}
@keyframes popIn { from{transform:scale(0)} to{transform:scale(1)} }

/* ── Fraud questions ── */
.fq-section { background: rgba(255,68,68,.04); border: 1px solid rgba(255,68,68,.2); border-radius: 14px; padding: 18px; margin-bottom: 18px; }
.fq-item { margin-bottom: 14px; }
.fq-label { font-size: 13px; font-weight: 600; margin-bottom: 7px; display: flex; gap: 8px; align-items: flex-start; line-height: 1.5; }
.fq-num { background: var(--danger); color: #fff; border-radius: 50%; width: 22px; height: 22px; min-width: 22px; display: flex; align-items: center; justify-content: center; font-size: 11px; font-weight: 700; }
.fq-input { width: 100%; padding: 10px 14px; background: var(--surface2); border: 1px solid var(--border); border-radius: 8px; color: var(--text); font-family: 'Space Grotesk', sans-serif; font-size: 14px; resize: vertical; min-height: 52px; }
.fq-input:focus { outline: none; border-color: var(--warning); }
.risk-bar { height: 5px; border-radius: 3px; background: var(--border); overflow: hidden; margin: 6px 0; }
.risk-fill { height: 100%; border-radius: 3px; transition: width .4s, background .4s; }

/* History */
.hist-item { padding: 14px 20px; border-bottom: 1px solid var(--border); }
.hist-item:last-child { border-bottom: none; }
.auto-tag { background: rgba(0,230,118,.15); color: var(--success); border: 1px solid rgba(0,230,118,.3); padding: 1px 7px; border-radius: 20px; font-size: 10px; font-weight: 700; margin-left: 6px; }
</style>
</head>
<body data-role="<?php echo $user['role']; ?>">
<div class="app-layout">

  <!-- SIDEBAR -->
  <aside class="sidebar">
    <div class="sidebar-brand"><div class="icon">🛡️</div><div class="name">Fraud<span>Guard</span></div></div>
    <div class="sidebar-user">
      <div class="avatar"><?php echo strtoupper(substr($user['full_name'],0,1)); ?></div>
      <div class="uname"><?php echo htmlspecialchars($user['full_name']); ?></div>
      <div class="urole"><?php echo ucfirst($user['role']); ?></div>
    </div>
    <nav class="sidebar-nav">
      <div class="nav-section-title">Main</div>
      <a href="dashboard.php"    class="nav-link"><span class="icon">📊</span> Dashboard</a>
      <a href="deposit.php"      class="nav-link active"><span class="icon">💰</span> Deposit Money</a>
      <a href="withdraw.php"     class="nav-link"><span class="icon">💵</span> Withdraw Money</a>
      <a href="transactions.php" class="nav-link"><span class="icon">📋</span> Transactions</a>
      <div class="nav-section-title">Support</div>
      <a href="refunds.php"       class="nav-link"><span class="icon">🔄</span> Refund Cases</a>
      <a href="notifications.php" class="nav-link"><span class="icon">🔔</span> Notifications</a>
      <div class="nav-section-title">Account</div>
      <a href="security.php"        class="nav-link"><span class="icon">🔒</span> Security &amp; 2FA</a>
      <a href="change_password.php" class="nav-link"><span class="icon">🔐</span> Change Password</a>
      <a href="ai_assistant.php"    class="nav-link"><span class="icon">🤖</span> AI Assistant</a>
    </nav>
    <div class="sidebar-footer">
      <a href="php/auth.php?action=logout" class="nav-link"><span class="icon">🚪</span> Logout</a>
    </div>
  </aside>

  <!-- MAIN -->
  <div class="main-content">
    <div class="topbar">
      <div class="topbar-title" id="topbar-title">💰 Deposit Money</div>
      <div class="topbar-actions">
        <div style="font-size:14px;color:var(--muted)">
          Balance: <strong style="color:var(--accent)" id="bal-display">UGX <?php echo number_format($balance,0); ?></strong>
        </div>
      </div>
    </div>

    <div class="page-content">
      <div id="toast-container"></div>
      <div class="grid-2" style="align-items:start;gap:24px">

        <!-- LEFT: Wizard -->
        <div>
          <div class="data-card" style="padding:28px">

            <!-- Step indicator -->
            <div class="step-indicator" id="step-indicator">
              <div class="step-bubble active" id="sb1">1</div>
              <div class="step-line" id="sl1"></div>
              <div class="step-bubble" id="sb2">2</div>
              <div class="step-line" id="sl2"></div>
              <div class="step-bubble" id="sb3">3</div>
              <div class="step-line" id="sl3"></div>
              <div class="step-bubble" id="sb4">4</div>
            </div>
            <div class="step-label-row">
              <div class="step-label active" id="lbl1">Method</div>
              <div class="step-label" id="lbl2">Amount</div>
              <div class="step-label" id="lbl3">Confirm</div>
              <div class="step-label" id="lbl4">Done</div>
            </div>

            <!-- ═══ STEP 1: Choose Method ═══ -->
            <div class="panel active" id="panel1">
              <div style="font-size:18px;font-weight:700;margin-bottom:6px">Choose Payment Method</div>
              <div style="font-size:13px;color:var(--muted);margin-bottom:22px">Select how you want to deposit money into your FraudGuard account.</div>

              <div class="method-grid">

                <div class="mcard mtn" onclick="chooseMethod('MTN Mobile Money','mtn','#FFB300')">
                  <div class="mcard-icon">📱</div>
                  <div style="flex:1">
                    <div class="mcard-name">MTN Mobile Money</div>
                    <div class="mcard-desc">Pay via MTN MoMo. You'll get an instant push notification on your phone to enter your PIN and confirm.</div>
                  </div>
                  <div class="mcard-arrow">›</div>
                </div>

                <div class="mcard airtel" onclick="chooseMethod('Airtel Money','airtel','#E53935')">
                  <div class="mcard-icon">📱</div>
                  <div style="flex:1">
                    <div class="mcard-name">Airtel Money</div>
                    <div class="mcard-desc">Pay via Airtel Money. Instant push notification sent to your Airtel number to confirm with your PIN.</div>
                  </div>
                  <div class="mcard-arrow">›</div>
                </div>

                <div class="mcard bank" onclick="chooseMethod('Bank Transfer','bank','#00d4ff')">
                  <div class="mcard-icon">🏦</div>
                  <div style="flex:1">
                    <div class="mcard-name">Bank Transfer</div>
                    <div class="mcard-desc">Transfer from any Ugandan bank. You'll get a reference number to use when sending via your bank app or teller.</div>
                  </div>
                  <div class="mcard-arrow">›</div>
                </div>

              </div>

              <!-- Today's deposit counter -->
              <div style="background:var(--surface2);border-radius:12px;padding:14px 16px;margin-top:16px;display:flex;align-items:center;gap:14px;font-size:13px">
                <div style="font-size:24px"><?php echo $todayCount < 2 ? '⚡' : '🔍'; ?></div>
                <div>
                  <div style="font-weight:600;color:<?php echo $todayCount < 2 ? 'var(--success)' : 'var(--warning)'; ?>">
                    <?php echo $todayCount < 2 ? 'Auto-approval active' : 'Verification required'; ?>
                  </div>
                  <div style="color:var(--muted);font-size:12px;margin-top:2px">
                    <?php if($todayCount === 0): ?>First deposit today — instantly credited if ≤ UGX 2M
                    <?php elseif($todayCount === 1): ?>Second deposit today — instantly credited if ≤ UGX 2M
                    <?php else: ?>Deposit #<?php echo $todayCount+1; ?> today — security questions required below
                    <?php endif; ?>
                  </div>
                </div>
              </div>
            </div>

            <!-- ═══ STEP 2: Amount + Phone ═══ -->
            <div class="panel" id="panel2">
              <button onclick="goStep(1)" style="background:none;border:none;color:var(--muted);cursor:pointer;font-size:13px;margin-bottom:18px;display:flex;align-items:center;gap:6px;padding:0">‹ Back</button>

              <div style="display:flex;align-items:center;gap:10px;margin-bottom:20px">
                <div id="method-icon-big" style="width:48px;height:48px;border-radius:14px;display:flex;align-items:center;justify-content:center;font-size:24px;flex-shrink:0"></div>
                <div>
                  <div id="method-name-big" style="font-size:17px;font-weight:700"></div>
                  <div id="method-sub"      style="font-size:12px;color:var(--muted)"></div>
                </div>
              </div>

              <!-- Amount -->
              <div class="amount-display">
                <div class="amount-label">Amount to Deposit</div>
                <div style="display:flex;align-items:center;justify-content:center;gap:4px">
                  <span class="amount-prefix">UGX</span>
                  <input class="amount-input" id="dep-amount" type="number" placeholder="0" min="1000" oninput="previewAmt()">
                </div>
                <div id="amt-note" class="fee-note"></div>
              </div>

              <div class="quick-row">
                <div class="quick-pill" onclick="setAmt(10000)">10K</div>
                <div class="quick-pill" onclick="setAmt(50000)">50K</div>
                <div class="quick-pill" onclick="setAmt(100000)">100K</div>
                <div class="quick-pill" onclick="setAmt(500000)">500K</div>
                <div class="quick-pill" onclick="setAmt(1000000)">1M</div>
                <div class="quick-pill" onclick="setAmt(2000000)">2M</div>
              </div>

              <!-- Mobile money phone number (hidden for bank) -->
              <div id="phone-section">
                <label class="form-label" id="phone-label-txt">MTN Phone Number</label>
                <div class="phone-wrap" style="display:flex;align-items:center;gap:12px">
                  <div class="phone-flag">🇺🇬</div>
                  <div class="phone-code">+256</div>
                  <input class="phone-input" id="dep-phone" type="tel" placeholder="7XX XXX XXX" maxlength="9" oninput="formatPhone(this)">
                </div>
                <div style="font-size:12px;color:var(--muted);margin-top:6px" id="phone-hint">Enter your MTN number (without country code). A push notification will be sent to this number.</div>
              </div>

              <!-- Bank transfer fields (hidden initially) -->
              <div id="bank-section" style="display:none">
                <div class="form-group">
                  <label class="form-label">Your Bank Name</label>
                  <select class="form-select" id="bank-name">
                    <option value="">Select your bank</option>
                    <option>Stanbic Bank Uganda</option>
                    <option>Centenary Bank</option>
                    <option>DFCU Bank</option>
                    <option>Equity Bank Uganda</option>
                    <option>Absa Bank Uganda</option>
                    <option>PostBank Uganda</option>
                    <option>Housing Finance Bank</option>
                    <option>Other Ugandan Bank</option>
                  </select>
                </div>
                <div class="form-group">
                  <label class="form-label">Your Bank Account Number</label>
                  <input type="text" class="form-input" id="bank-acc" placeholder="e.g. 9030123456789">
                </div>
                <div style="background:rgba(0,212,255,.06);border:1px solid rgba(0,212,255,.15);border-radius:10px;padding:12px 14px;font-size:12px;color:var(--muted);line-height:1.8">
                  📋 After clicking Continue, you will receive a <strong style="color:var(--accent)">payment reference number</strong>. Use it when making the bank transfer so we can match your payment.
                </div>
              </div>

              <!-- Fraud questions (3rd+ deposit) -->
              <?php if($needsQs): ?>
              <div class="fq-section" style="margin-top:18px">
                <div style="font-size:13px;font-weight:700;color:var(--danger);margin-bottom:8px">🔍 Security Verification Required</div>
                <div style="font-size:12px;color:var(--muted);margin-bottom:14px;line-height:1.6">You have made <?php echo $todayCount; ?> deposits today. Please answer at least 3 questions to continue.</div>
                <?php foreach($questions as $i => $q): ?>
                <div class="fq-item">
                  <div class="fq-label">
                    <span class="fq-num"><?php echo $i+1; ?></span>
                    <?php echo htmlspecialchars($q['question']); ?>
                  </div>
                  <textarea class="fq-input" id="qa-<?php echo $i; ?>" placeholder="Your answer..." oninput="liveRisk()" rows="2"></textarea>
                </div>
                <?php endforeach; ?>
                <div id="risk-wrap" style="display:none;margin-top:12px">
                  <div style="display:flex;justify-content:space-between;margin-bottom:4px">
                    <span style="font-size:12px;color:var(--muted);font-weight:600">Answer Risk Level</span>
                    <span style="font-size:12px;font-weight:700" id="risk-label"></span>
                  </div>
                  <div class="risk-bar"><div class="risk-fill" id="risk-fill" style="width:0%"></div></div>
                </div>
              </div>
              <?php endif; ?>

              <div id="step2-alert"></div>

              <button class="btn btn-primary" onclick="goStep3()" id="step2-btn" style="width:100%;padding:14px;font-size:15px;margin-top:16px">
                Continue →
              </button>
            </div>

            <!-- ═══ STEP 3: MoMo PIN Simulation ═══ -->
            <div class="panel" id="panel3">
              <button onclick="goStep(2)" style="background:none;border:none;color:var(--muted);cursor:pointer;font-size:13px;margin-bottom:18px;display:flex;align-items:center;gap:6px;padding:0">‹ Back</button>

              <!-- MTN screen -->
              <div id="mtn-screen" style="display:none">
                <div class="phone-mockup">
                  <div class="momo-screen">
                    <div class="momo-logo">MTN <span>MoMo</span></div>
                    <div class="momo-title">Payment Request</div>
                    <div class="momo-msg" id="mtn-msg">FraudGuard Uganda is requesting<br><strong>UGX 0</strong> from your account<br>+256 <span id="mtn-display-phone">7XX XXX XXX</span></div>
                    <div class="momo-amount" id="mtn-display-amount">UGX 0</div>
                    <div style="font-size:10px;color:#555;margin-bottom:4px">Enter PIN to approve</div>
                    <div class="momo-pin-row" id="mtn-pin-dots">
                      <div class="momo-pin-box" id="mtn-p1">•</div>
                      <div class="momo-pin-box" id="mtn-p2">•</div>
                      <div class="momo-pin-box" id="mtn-p3">•</div>
                      <div class="momo-pin-box" id="mtn-p4">•</div>
                    </div>
                  </div>
                </div>
                <div style="text-align:center;font-size:13px;color:var(--muted);margin-bottom:14px">Enter your MTN MoMo PIN to confirm</div>
              </div>

              <!-- Airtel screen -->
              <div id="airtel-screen" style="display:none">
                <div class="phone-mockup">
                  <div class="airtel-screen">
                    <div class="airtel-logo">Airtel Money</div>
                    <div style="font-size:11px;color:rgba(255,255,255,.8);margin:4px 0 10px;text-transform:uppercase;letter-spacing:1px">Payment Request</div>
                    <div style="background:rgba(255,255,255,.12);padding:10px;border-radius:8px;font-size:11px;color:#fff;line-height:1.7;margin-bottom:10px;text-align:left" id="airtel-msg">
                      FraudGuard Uganda requests UGX 0 from +256 <span id="airtel-display-phone">7XX</span>
                    </div>
                    <div id="airtel-display-amount" style="font-size:26px;font-weight:900;color:#fff;margin:8px 0">UGX 0</div>
                    <div style="font-size:10px;color:rgba(255,255,255,.7);margin-bottom:8px">Enter your Airtel PIN</div>
                    <div class="momo-pin-row" id="airtel-pin-dots">
                      <div class="momo-pin-box airtel-pin-box" id="airtel-p1">•</div>
                      <div class="momo-pin-box airtel-pin-box" id="airtel-p2">•</div>
                      <div class="momo-pin-box airtel-pin-box" id="airtel-p3">•</div>
                      <div class="momo-pin-box airtel-pin-box" id="airtel-p4">•</div>
                    </div>
                  </div>
                </div>
                <div style="text-align:center;font-size:13px;color:var(--muted);margin-bottom:14px">Enter your Airtel Money PIN to confirm</div>
              </div>

              <!-- Bank transfer screen -->
              <div id="bank-screen-confirm" style="display:none">
                <div class="phone-mockup">
                  <div class="bank-screen">
                    <div style="font-size:13px;color:rgba(255,255,255,.7);text-transform:uppercase;letter-spacing:1px;margin-bottom:8px">Bank Transfer Details</div>
                    <div style="font-size:11px;color:rgba(255,255,255,.8);line-height:1.8;text-align:left;margin-bottom:10px">
                      Bank: <strong style="color:#fff">Stanbic Bank Uganda</strong><br>
                      Account: <strong style="color:#fff">9030012345678</strong><br>
                      Name: <strong style="color:#fff">FraudGuard Uganda Ltd</strong>
                    </div>
                    <div style="font-size:11px;color:rgba(255,255,255,.7);margin-bottom:4px">Your Payment Reference:</div>
                    <div class="bank-ref" id="bank-ref-display">FG-2026-XXXX</div>
                    <div id="bank-display-amount" style="font-size:22px;font-weight:800;color:#fff">UGX 0</div>
                    <div class="bank-desc">Use this reference when making your bank transfer so we can match your payment automatically.</div>
                  </div>
                </div>
                <div style="text-align:center;font-size:13px;color:var(--muted);margin-bottom:14px">Transfer the amount shown above using your bank app or visit any branch.</div>
              </div>

              <!-- PIN numpad (for mobile money) -->
              <div id="pin-section">
                <div class="pin-dots" id="pin-dots">
                  <div class="pin-dot" id="pd1"></div>
                  <div class="pin-dot" id="pd2"></div>
                  <div class="pin-dot" id="pd3"></div>
                  <div class="pin-dot" id="pd4"></div>
                </div>

                <div class="numpad" id="numpad">
                  <div class="numpad-key" onclick="pinPress('1')">1</div>
                  <div class="numpad-key" onclick="pinPress('2')">2<div style="font-size:8px;color:var(--muted)">ABC</div></div>
                  <div class="numpad-key" onclick="pinPress('3')">3<div style="font-size:8px;color:var(--muted)">DEF</div></div>
                  <div class="numpad-key" onclick="pinPress('4')">4<div style="font-size:8px;color:var(--muted)">GHI</div></div>
                  <div class="numpad-key" onclick="pinPress('5')">5<div style="font-size:8px;color:var(--muted)">JKL</div></div>
                  <div class="numpad-key" onclick="pinPress('6')">6<div style="font-size:8px;color:var(--muted)">MNO</div></div>
                  <div class="numpad-key" onclick="pinPress('7')">7<div style="font-size:8px;color:var(--muted)">PQRS</div></div>
                  <div class="numpad-key" onclick="pinPress('8')">8<div style="font-size:8px;color:var(--muted)">TUV</div></div>
                  <div class="numpad-key" onclick="pinPress('9')">9<div style="font-size:8px;color:var(--muted)">WXYZ</div></div>
                  <div class="numpad-key" style="opacity:.3"></div>
                  <div class="numpad-key" onclick="pinPress('0')">0</div>
                  <div class="numpad-key del" onclick="pinDel()">⌫</div>
                </div>
                <div style="text-align:center;font-size:12px;color:var(--muted);margin-bottom:12px">
                  🔒 Your PIN is never stored or transmitted — this simulates the mobile money confirmation step.
                </div>
              </div>

              <!-- Bank confirm button -->
              <div id="bank-confirm-section" style="display:none">
                <button class="btn btn-primary" onclick="submitDeposit()" id="bank-confirm-btn" style="width:100%;padding:14px;font-size:15px">
                  ✅ I Have Made the Bank Transfer
                </button>
                <div style="font-size:12px;color:var(--muted);text-align:center;margin-top:10px">Click after you have completed the bank transfer using the reference above.</div>
              </div>
            </div>

            <!-- ═══ STEP 3B: Processing ═══ -->
            <div class="panel" id="panel-processing">
              <div class="processing-wrap">
                <div class="big-spinner"></div>
                <div style="font-size:17px;font-weight:700;margin-bottom:8px" id="proc-title">Processing your deposit...</div>
                <div style="font-size:13px;color:var(--muted)" id="proc-sub">Please wait, do not close this page</div>
                <div class="processing-steps">
                  <div class="proc-step" id="proc1">
                    <div class="proc-icon">1</div>
                    <span id="proc1-txt">Sending payment request...</span>
                  </div>
                  <div class="proc-step" id="proc2">
                    <div class="proc-icon">2</div>
                    <span id="proc2-txt">Verifying payment confirmation...</span>
                  </div>
                  <div class="proc-step" id="proc3">
                    <div class="proc-icon">3</div>
                    <span id="proc3-txt">Crediting your FraudGuard account...</span>
                  </div>
                </div>
              </div>
            </div>

            <!-- ═══ STEP 4: Success ═══ -->
            <div class="panel" id="panel4">
              <div style="text-align:center;padding:10px 0">
                <div class="success-circle">✅</div>
                <div style="font-size:22px;font-weight:800;margin-bottom:8px" id="success-title">Deposit Successful!</div>
                <div style="font-size:14px;color:var(--muted);line-height:1.7;margin-bottom:20px" id="success-msg"></div>

                <div style="background:var(--surface2);border-radius:14px;padding:16px;margin-bottom:22px;text-align:left">
                  <div style="display:flex;justify-content:space-between;margin-bottom:8px">
                    <span style="font-size:12px;color:var(--muted)">Reference</span>
                    <span style="font-family:monospace;color:var(--accent);font-size:12px" id="success-ref"></span>
                  </div>
                  <div style="display:flex;justify-content:space-between;margin-bottom:8px">
                    <span style="font-size:12px;color:var(--muted)">Amount</span>
                    <span style="font-weight:700;color:var(--warning)" id="success-amount"></span>
                  </div>
                  <div style="display:flex;justify-content:space-between">
                    <span style="font-size:12px;color:var(--muted)">New Balance</span>
                    <span style="font-weight:700;color:var(--success)" id="success-balance"></span>
                  </div>
                </div>

                <div style="display:flex;gap:10px">
                  <button class="btn btn-secondary" onclick="resetWizard()" style="flex:1">+ New Deposit</button>
                  <a href="dashboard.php" class="btn btn-primary" style="flex:1;text-decoration:none;display:flex;align-items:center;justify-content:center">Go to Dashboard</a>
                </div>
              </div>
            </div>

          </div>
        </div>

        <!-- RIGHT: Info + History -->
        <div>
          <!-- Info card -->
          <div class="data-card" style="margin-bottom:20px">
            <div class="data-card-header"><div class="data-card-title">ℹ️ How It Works</div></div>
            <div style="padding:16px;font-size:13px;color:var(--muted)">
              <div style="display:flex;gap:10px;margin-bottom:12px;padding:10px;background:var(--surface2);border-radius:8px">
                <span>1️⃣</span><div><strong style="color:var(--text)">Choose Method</strong> — MTN MoMo, Airtel Money, or Bank Transfer</div>
              </div>
              <div style="display:flex;gap:10px;margin-bottom:12px;padding:10px;background:var(--surface2);border-radius:8px">
                <span>2️⃣</span><div><strong style="color:var(--text)">Enter Amount & Number</strong> — type the amount and your mobile money number</div>
              </div>
              <div style="display:flex;gap:10px;margin-bottom:12px;padding:10px;background:var(--surface2);border-radius:8px">
                <span>3️⃣</span><div><strong style="color:var(--text)">Confirm with PIN</strong> — a push notification appears on your phone, enter your PIN to approve</div>
              </div>
              <div style="display:flex;gap:10px;padding:10px;background:rgba(0,230,118,.06);border-radius:8px">
                <span>4️⃣</span><div><strong style="color:var(--success)">Money Credited</strong> — your FraudGuard balance updates instantly</div>
              </div>
            </div>
          </div>

          <!-- Deposit History -->
          <div class="data-card">
            <div class="data-card-header">
              <div class="data-card-title">📜 Deposit History</div>
              <button class="btn btn-secondary btn-sm" onclick="window.location.reload()">🔄 Refresh</button>
            </div>
            <div id="history-area">
              <?php if (empty($depositHistory)): ?>
              <div class="empty-state" style="padding:40px 20px">
                <div class="icon">💰</div>
                <p>No deposits yet.</p>
              </div>
              <?php else: ?>
              <?php foreach ($depositHistory as $d):
                $sc = $d['status']==='approved'?'completed':($d['status']==='rejected'?'blocked':'pending');
                $si = $d['status']==='approved'?'✅':($d['status']==='rejected'?'❌':'⏳');
              ?>
              <div class="hist-item">
                <div style="display:flex;justify-content:space-between;align-items:start;margin-bottom:5px">
                  <span style="font-family:monospace;color:var(--accent);font-size:12px"><?php echo htmlspecialchars($d['deposit_reference']); ?></span>
                  <span class="badge badge-<?php echo $sc; ?>"><?php echo $si; ?> <?php echo $d['status']; ?></span>
                </div>
                <div style="font-size:19px;font-weight:700;color:var(--warning)">UGX <?php echo number_format($d['amount'],0); ?></div>
                <div style="font-size:12px;color:var(--muted);margin-top:3px">
                  <?php echo htmlspecialchars($d['payment_method'] ?? ''); ?>
                  <?php if(!empty($d['auto_approved']) && $d['auto_approved']==1): ?><span class="auto-tag">⚡ AUTO</span><?php endif; ?>
                </div>
                <div style="font-size:11px;color:var(--muted)"><?php echo $d['created_at'] ? date('d M Y H:i', strtotime($d['created_at'])) : ''; ?></div>
                <?php if(!empty($d['amount_approved']) && $d['amount_approved']>0): ?>
                <div style="font-size:12px;color:var(--success);margin-top:3px">✅ Credited: UGX <?php echo number_format($d['amount_approved'],0); ?></div>
                <?php endif; ?>
                <?php if(!empty($d['admin_notes'])): ?>
                <div style="font-size:11px;color:var(--muted);font-style:italic">"<?php echo htmlspecialchars($d['admin_notes']); ?>"</div>
                <?php endif; ?>
              </div>
              <?php endforeach; ?>
              <?php endif; ?>
            </div>
          </div>
        </div>

      </div>
    </div>
  </div>
</div>

<script>
// ── State ─────────────────────────────────────────────────
const NEEDS_QS  = <?php echo $needsQs ? 'true' : 'false'; ?>;
const Q_COUNT   = <?php echo $qCount; ?>;
let currentStep = 1;
let selectedMethod = '';
let selectedColor  = '';
let selectedType   = ''; // mtn | airtel | bank
let pinValue       = '';
let depRef         = '';

// ── Helpers ───────────────────────────────────────────────
function fmtUGX(n){ return 'UGX ' + Number(n).toLocaleString(); }
function toast(msg, type='success'){
  const t = document.createElement('div'); t.className='toast toast-'+type; t.textContent=msg;
  document.getElementById('toast-container').appendChild(t); setTimeout(()=>t.remove(),5000);
}
function setAmt(v){ document.getElementById('dep-amount').value=v; previewAmt(); }
function formatPhone(el){ el.value = el.value.replace(/\D/g,'').slice(0,9); }

function previewAmt(){
  const v = parseFloat(document.getElementById('dep-amount').value)||0;
  const el = document.getElementById('amt-note');
  if(v >= 1000){
    const auto = !NEEDS_QS && v <= 2000000;
    el.innerHTML = `<span style="color:${auto?'var(--success)':'var(--warning)'}">
      ${auto?'⚡ Will be credited instantly':'📋 Requires admin verification'}
    </span>`;
  } else if(v > 0){
    el.innerHTML = '<span style="color:var(--danger)">Minimum deposit is UGX 1,000</span>';
  } else el.textContent = '';
}

// ── Step navigation ───────────────────────────────────────
function goStep(n){
  document.querySelectorAll('.panel').forEach(p=>p.classList.remove('active'));
  if(n === 'processing'){
    document.getElementById('panel-processing').classList.add('active');
    return;
  }
  document.getElementById('panel'+n).classList.add('active');
  currentStep = n;
  updateStepUI(n);
}

function updateStepUI(n){
  for(let i=1;i<=4;i++){
    const sb  = document.getElementById('sb'+i);
    const lbl = document.getElementById('lbl'+i);
    if(i < n) { sb.className='step-bubble done'; sb.textContent='✓'; lbl.className='step-label done'; }
    else if(i===n){ sb.className='step-bubble active'; sb.textContent=i; lbl.className='step-label active'; }
    else { sb.className='step-bubble'; sb.textContent=i; lbl.className='step-label'; }
    if(i < 4){
      const sl = document.getElementById('sl'+i);
      sl.className = 'step-line' + (i<n?' done':'');
    }
  }
}

// ── STEP 1: Choose method ─────────────────────────────────
function chooseMethod(name, type, color){
  selectedMethod = name;
  selectedType   = type;
  selectedColor  = color;

  // Update step 2 header
  const icons = { mtn:'📱', airtel:'📱', bank:'🏦' };
  const subs  = { mtn:'Enter amount and your MTN number', airtel:'Enter amount and your Airtel number', bank:'Enter amount and your bank details' };
  document.getElementById('method-icon-big').style.background = color + '22';
  document.getElementById('method-icon-big').textContent = icons[type];
  document.getElementById('method-name-big').textContent  = name;
  document.getElementById('method-sub').textContent       = subs[type];
  document.getElementById('method-name-big').style.color  = color;

  // Show/hide phone vs bank fields
  if(type === 'bank'){
    document.getElementById('phone-section').style.display = 'none';
    document.getElementById('bank-section').style.display  = 'block';
  } else {
    document.getElementById('phone-section').style.display = 'block';
    document.getElementById('bank-section').style.display  = 'none';
    document.getElementById('phone-label-txt').textContent  = name + ' Number';
    document.getElementById('phone-hint').textContent       = `Enter your ${name} number. A push request will be sent instantly.`;
  }
  goStep(2);
}

// ── Fraud question risk meter ─────────────────────────────
const RISKY_WORDS=['someone else','not mine','forced','unknown','unexpected','stranger','investment','prize','won','lottery','they said'];
function liveRisk(){
  const answers=Array.from({length:Q_COUNT},(_,i)=>document.getElementById('qa-'+i)?.value||'');
  const filled=answers.filter(a=>a.trim().length>2);
  if(filled.length<2){document.getElementById('risk-wrap').style.display='none';return;}
  let score=0;
  answers.forEach(a=>{if(RISKY_WORDS.some(r=>a.toLowerCase().includes(r)))score+=20;if(a.trim().length<5&&a.trim().length>0)score+=10;});
  score=Math.min(100,score);
  const fill=document.getElementById('risk-fill');const label=document.getElementById('risk-label');
  document.getElementById('risk-wrap').style.display='block';
  const info=score===0?{b:'var(--success)',l:'Low Risk ✅'}:score<30?{b:'var(--warning)',l:'Elevated ⚠️'}:score<60?{b:'var(--accent2)',l:'Medium Risk 🟠'}:{b:'var(--danger)',l:'High Risk 🚨'};
  fill.style.width=score+'%';fill.style.background=info.b;label.textContent=info.l;label.style.color=info.b;
}

// ── STEP 2 → 3 validation ────────────────────────────────
function goStep3(){
  const amt   = parseFloat(document.getElementById('dep-amount').value)||0;
  const alertEl = document.getElementById('step2-alert');
  alertEl.innerHTML='';

  if(amt < 1000){ alertEl.innerHTML='<div class="alert alert-error">⚠️ Minimum deposit is UGX 1,000.</div>'; return; }

  if(selectedType !== 'bank'){
    const phone = document.getElementById('dep-phone').value.replace(/\D/g,'');
    if(phone.length < 9){ alertEl.innerHTML='<div class="alert alert-error">⚠️ Please enter a valid 9-digit phone number.</div>'; return; }
  } else {
    if(!document.getElementById('bank-name').value){ alertEl.innerHTML='<div class="alert alert-error">⚠️ Please select your bank.</div>'; return; }
    if(!document.getElementById('bank-acc').value){ alertEl.innerHTML='<div class="alert alert-error">⚠️ Please enter your bank account number.</div>'; return; }
  }

  if(NEEDS_QS){
    const answers=Array.from({length:Q_COUNT},(_,i)=>document.getElementById('qa-'+i)?.value||'');
    if(answers.filter(a=>a.trim().length>=3).length<3){ alertEl.innerHTML='<div class="alert alert-error">⚠️ Please answer at least 3 security questions.</div>'; document.querySelector('.fq-section')?.scrollIntoView({behavior:'smooth'}); return; }
  }

  // Generate a display reference for bank
  depRef = 'FG-' + Date.now().toString().slice(-6);

  // Setup step 3 screens
  const fmtAmt = fmtUGX(amt);
  const phone  = selectedType !== 'bank' ? '+256 ' + document.getElementById('dep-phone').value : '';

  document.querySelectorAll('#mtn-screen,#airtel-screen,#bank-screen-confirm,#pin-section,#bank-confirm-section').forEach(el=>el.style.display='none');

  if(selectedType === 'mtn'){
    document.getElementById('mtn-msg').innerHTML = `FraudGuard Uganda is requesting<br><strong>${fmtAmt}</strong> from your account<br>${phone}`;
    document.getElementById('mtn-display-amount').textContent = fmtAmt;
    document.getElementById('mtn-display-phone').textContent  = document.getElementById('dep-phone').value;
    document.getElementById('mtn-screen').style.display  = 'block';
    document.getElementById('pin-section').style.display = 'block';
  } else if(selectedType === 'airtel'){
    document.getElementById('airtel-msg').innerHTML = `FraudGuard Uganda requests ${fmtAmt} from<br>+256 ${document.getElementById('dep-phone').value}`;
    document.getElementById('airtel-display-amount').textContent = fmtAmt;
    document.getElementById('airtel-display-phone').textContent  = document.getElementById('dep-phone').value;
    document.getElementById('airtel-screen').style.display = 'block';
    document.getElementById('pin-section').style.display   = 'block';
  } else {
    document.getElementById('bank-ref-display').textContent     = depRef;
    document.getElementById('bank-display-amount').textContent  = fmtAmt;
    document.getElementById('bank-screen-confirm').style.display= 'block';
    document.getElementById('bank-confirm-section').style.display= 'block';
  }

  pinValue = '';
  updatePinDots();
  goStep(3);
}

// ── PIN numpad ────────────────────────────────────────────
function pinPress(d){
  if(pinValue.length >= 4) return;
  pinValue += d;
  updatePinDots();
  if(pinValue.length === 4) setTimeout(()=>submitDeposit(), 400);
}
function pinDel(){
  pinValue = pinValue.slice(0,-1);
  updatePinDots();
}
function updatePinDots(){
  // Main pin dots
  for(let i=1;i<=4;i++){
    const el = document.getElementById('pd'+i);
    if(el) el.classList.toggle('filled', i<=pinValue.length);
  }
  // Phone mockup dots
  const prefix = selectedType === 'mtn' ? 'mtn' : 'airtel';
  for(let i=1;i<=4;i++){
    const el = document.getElementById(prefix+'-p'+i);
    if(el){ el.classList.toggle('filled', i<=pinValue.length); el.textContent = i<=pinValue.length?'●':'•'; }
  }
}

// ── SUBMIT DEPOSIT ────────────────────────────────────────
async function submitDeposit(){
  const amt    = parseFloat(document.getElementById('dep-amount').value)||0;
  const phone  = selectedType!=='bank' ? document.getElementById('dep-phone').value.replace(/\D/g,'') : '';
  const payRef = selectedType==='bank'
    ? depRef
    : (selectedType==='mtn'?'MTN':selectedType==='airtel'?'AIRTEL':'') + Date.now();

  // Collect fraud answers
  let answers = [];
  if(NEEDS_QS){
    answers = Array.from({length:Q_COUNT},(_,i)=>document.getElementById('qa-'+i)?.value||'');
  }

  // Show processing screen with animated steps
  goStep('processing');
  const steps = [
    {id:'proc1', txt:'proc1-txt', msg: selectedType==='bank'?'Recording bank transfer request...':'Sending push notification to your phone...', delay:800},
    {id:'proc2', txt:'proc2-txt', msg: selectedType==='bank'?'Waiting for payment match...':'Verifying PIN confirmation...', delay:1800},
    {id:'proc3', txt:'proc3-txt', msg:'Crediting your FraudGuard account...', delay:2800},
  ];

  // Animate steps
  steps.forEach((s,i) => {
    setTimeout(()=>{
      if(i>0) { document.getElementById(steps[i-1].id).className='proc-step done'; document.getElementById(steps[i-1].id).querySelector('.proc-icon').textContent='✓'; }
      document.getElementById(s.id).className = 'proc-step active';
      document.getElementById(s.txt).textContent = s.msg;
    }, s.delay);
  });

  // Build form data
  const body = new FormData();
  body.append('action',       'request_deposit');
  body.append('amount',       amt);
  body.append('method',       selectedMethod);
  body.append('payment_ref',  payRef);
  body.append('notes',        selectedType!=='bank' ? `Phone: +256${phone}` : `Bank: ${document.getElementById('bank-name').value}, Acc: ${document.getElementById('bank-acc').value}`);
  answers.forEach((a,i)=>body.append(`fraud_answers[${i}]`,a));

  try {
    await new Promise(r=>setTimeout(r,3400)); // Let animation play

    const res  = await fetch('php/deposit.php',{method:'POST',body});
    const text = await res.text();
    let json;
    try { json = JSON.parse(text); }
    catch(e){ goStep(3); toast('Server error. Check php/deposit.php','error'); return; }

    if(json.success){
      // Last step done
      setTimeout(()=>{
        document.getElementById('proc3').className='proc-step done';
        document.getElementById('proc3').querySelector('.proc-icon').textContent='✓';
      },200);

      setTimeout(()=>{
        // Move to step 4: success
        updateStepUI(4);
        document.querySelectorAll('.panel').forEach(p=>p.classList.remove('active'));
        document.getElementById('panel4').classList.add('active');

        const isAuto = json.auto_approved;
        document.getElementById('success-title').textContent = isAuto ? '⚡ Deposit Credited Instantly!' : '✅ Deposit Request Submitted!';
        document.getElementById('success-msg').innerHTML = isAuto
          ? `<strong style="color:var(--success)">${fmtUGX(amt)}</strong> has been <strong>instantly credited</strong> to your FraudGuard account.<br>Your balance has been updated.`
          : `Your deposit of <strong style="color:var(--warning)">${fmtUGX(amt)}</strong> is being verified.<br>You will receive a notification once it is confirmed.`;

        document.getElementById('success-ref').textContent = json.reference || payRef;
        document.getElementById('success-amount').textContent = fmtUGX(amt);

        // Fetch new balance
        fetch('php/analytics.php?action=dashboard_stats').then(r=>r.json()).then(bj=>{
          if(bj.success && bj.data){
            const nb = fmtUGX(bj.data.balance);
            document.getElementById('success-balance').textContent = nb;
            document.getElementById('bal-display').textContent     = nb;
          }
        }).catch(()=>{ document.getElementById('success-balance').textContent='Updated'; });

      },800);
    } else {
      goStep(3);
      toast('⚠️ ' + (json.message||'Deposit failed. Please try again.'), 'error');
    }
  } catch(err){
    goStep(3);
    toast('Network error: ' + err.message,'error');
  }
}

// ── Reset wizard ──────────────────────────────────────────
function resetWizard(){
  selectedMethod=''; selectedType=''; selectedColor=''; pinValue=''; depRef='';
  document.getElementById('dep-amount').value='';
  document.getElementById('dep-phone').value='';
  document.getElementById('step2-alert').innerHTML='';
  document.getElementById('amt-note').textContent='';
  if(NEEDS_QS) document.querySelectorAll('.fq-input').forEach(t=>t.value='');
  goStep(1);
}
</script>
</body>
</html>
