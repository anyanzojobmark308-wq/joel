<?php
// ============================================================
//  FraudGuard – Transactions Page
//  Save as: C:\xampp\htdocs\fraudguard\transactions.php
// ============================================================
require_once 'php/config.php';
startSession();
requireLogin();
$user    = currentUser();
$isAdmin = isAdmin();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Transactions – FraudGuard</title>
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@300;400;500;600;700&family=Syne:wght@700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="css/style.css">
</head>
<body data-role="<?= $user['role'] ?>">
<div class="app-layout">

  <!-- SIDEBAR -->
  <aside class="sidebar">
    <div class="sidebar-brand"><div class="icon">🛡️</div><div class="name">Fraud<span>Guard</span></div></div>
    <div class="sidebar-user">
      <div class="avatar" style="background:<?= $isAdmin?'linear-gradient(135deg,#ff6b35,#ff4444)':'var(--grad)' ?>"><?= strtoupper(substr($user['full_name'],0,1)) ?></div>
      <div class="uname"><?= htmlspecialchars($user['full_name']) ?></div>
      <div class="urole" style="color:<?= $isAdmin?'var(--danger)':'var(--accent)' ?>"><?= ucfirst(str_replace('_',' ',$user['role'])) ?></div>
    </div>
    <nav class="sidebar-nav">
      <?php if($isAdmin): ?>
      <div class="nav-section-title">Overview</div>
      <a href="admin_dashboard.php"   class="nav-link"><span class="icon">📊</span> Dashboard</a>
      <a href="transactions.php"      class="nav-link active"><span class="icon">💳</span> All Transactions</a>
      <a href="admin_alerts.php"      class="nav-link"><span class="icon">⚠️</span> Fraud Alerts</a>
      <a href="admin_cases.php"       class="nav-link"><span class="icon">📁</span> Refund Cases</a>
      <a href="admin_deposits.php"    class="nav-link"><span class="icon">💰</span> Deposits</a>
      <a href="admin_withdrawals.php" class="nav-link"><span class="icon">💵</span> Withdrawals</a>
      <?php else: ?>
      <div class="nav-section-title">Main</div>
      <a href="dashboard.php"    class="nav-link"><span class="icon">📊</span> Dashboard</a>
      <a href="deposit.php"      class="nav-link"><span class="icon">💰</span> Deposit Money</a>
      <a href="withdraw.php"     class="nav-link"><span class="icon">💵</span> Withdraw Money</a>
      <a href="transactions.php" class="nav-link active"><span class="icon">📋</span> Transactions</a>
      <div class="nav-section-title">Support</div>
      <a href="refunds.php"       class="nav-link"><span class="icon">🔄</span> Refund Cases</a>
      <a href="notifications.php" class="nav-link"><span class="icon">🔔</span> Notifications</a>
      <?php endif; ?>
      <div class="nav-section-title">Account</div>
      <a href="change_password.php" class="nav-link"><span class="icon">🔐</span> Change Password</a>
    </nav>
    <div class="sidebar-footer"><a href="php/auth.php?action=logout" class="nav-link"><span class="icon">🚪</span> Logout</a></div>
  </aside>

  <!-- MAIN -->
  <div class="main-content">
    <div class="topbar">
      <div class="topbar-title"><?= $isAdmin ? 'All Transactions' : 'My Transactions' ?></div>
      <div class="topbar-actions">
        <select class="form-select" id="filter-status" style="width:150px" onchange="applyFilter()">
          <option value="">All Statuses</option>
          <option value="completed">Completed</option>
          <option value="flagged">Flagged</option>
          <option value="blocked">Blocked</option>
          <option value="pending">Pending</option>
          <option value="refunded">Refunded</option>
        </select>
        <select class="form-select" id="filter-type" style="width:140px" onchange="applyFilter()">
          <option value="">All Types</option>
          <option value="transfer">Transfer</option>
          <option value="deposit">Deposit</option>
          <option value="withdrawal">Withdrawal</option>
        </select>
        <button class="btn btn-secondary btn-sm" onclick="loadTransactions()">🔄 Refresh</button>
        <?php if(!$isAdmin): ?>
        <button class="btn btn-primary btn-sm" onclick="openModal('transferModal')">+ New Transfer</button>
        <?php endif; ?>
      </div>
    </div>

    <div class="page-content">
      <div id="toast-container"></div>

      <!-- Error banner (hidden by default) -->
      <div id="error-banner" style="display:none" class="alert alert-error" style="margin-bottom:16px"></div>

      <!-- Stats row -->
      <div class="stats-grid" style="margin-bottom:20px">
        <div class="stat-card green">
          <div class="stat-icon">✅</div>
          <div class="stat-value" id="st-completed">—</div>
          <div class="stat-label">Completed</div>
        </div>
        <div class="stat-card orange">
          <div class="stat-icon">🟠</div>
          <div class="stat-value" id="st-flagged">—</div>
          <div class="stat-label">Flagged</div>
        </div>
        <div class="stat-card red">
          <div class="stat-icon">🚫</div>
          <div class="stat-value" id="st-blocked">—</div>
          <div class="stat-label">Blocked</div>
        </div>
        <div class="stat-card blue">
          <div class="stat-icon">💰</div>
          <div class="stat-value" id="st-total">—</div>
          <div class="stat-label">Total Volume (UGX)</div>
        </div>
      </div>

      <div class="data-card">
        <div class="data-card-header">
          <div class="data-card-title">💳 Transaction History</div>
          <span id="txn-count" style="font-size:13px;color:var(--muted)"></span>
        </div>
        <div style="overflow-x:auto">
          <table class="data-table">
            <thead>
              <tr>
                <th>Reference</th>
                <?php if($isAdmin): ?>
                <th>Sender</th><th>Receiver</th>
                <?php else: ?>
                <th>Type</th><th>Other Party</th>
                <?php endif; ?>
                <th>Amount</th>
                <th>Channel</th>
                <th>Fraud Score</th>
                <th>Status</th>
                <th>Date & Time</th>
              </tr>
            </thead>
            <tbody id="txn-body">
              <tr>
                <td colspan="8" style="text-align:center;color:var(--muted);padding:40px">
                  <div class="spinner" style="margin:0 auto 12px"></div>
                  Loading transactions...
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- TRANSFER MODAL (customer only) -->
<?php if(!$isAdmin): ?>
<div class="modal-overlay" id="transferModal">
  <div class="modal">
    <div style="display:flex;justify-content:space-between;align-items:start;margin-bottom:20px">
      <div><div class="modal-title">💸 New Transfer</div><div class="modal-sub">Send money to another account</div></div>
      <button onclick="closeModal('transferModal')" style="background:none;border:none;color:var(--muted);font-size:24px;cursor:pointer">×</button>
    </div>
    <div id="transfer-result"></div>
    <div class="form-group">
      <label class="form-label">Receiver Account Number</label>
      <input type="text" class="form-input" id="recv-acc" placeholder="e.g. FG-2025-0002">
    </div>
    <div class="form-group">
      <label class="form-label">Amount (UGX)</label>
      <input type="number" class="form-input" id="txn-amount" placeholder="Enter amount" min="100">
    </div>
    <div class="form-group">
      <label class="form-label">Channel</label>
      <select class="form-select" id="txn-channel">
        <option value="mobile_money">Mobile Money</option>
        <option value="online_banking">Online Banking</option>
        <option value="agent">Agent</option>
      </select>
    </div>
    <div class="form-group">
      <label class="form-label">Your Location</label>
      <input type="text" class="form-input" id="txn-location" placeholder="e.g. Kampala, UG" value="Kampala, UG">
    </div>
    <div style="display:flex;gap:12px;margin-top:8px">
      <button class="btn btn-secondary" onclick="closeModal('transferModal')" style="flex:1">Cancel</button>
      <button class="btn btn-primary" onclick="submitTransfer()" id="transfer-btn" style="flex:1">Send Money →</button>
    </div>
  </div>
</div>
<?php endif; ?>

<script>
const IS_ADMIN = <?= $isAdmin ? 'true' : 'false' ?>;
let allTxns = [];

// ── Helpers ───────────────────────────────────────────────
function fmtUGX(n){ return 'UGX ' + Number(n).toLocaleString(); }
function fmtDate(s){
  if(!s) return '—';
  return new Date(s).toLocaleString('en-UG',{day:'2-digit',month:'short',year:'numeric',hour:'2-digit',minute:'2-digit'});
}
function scoreClass(s){
  s = parseFloat(s);
  if(s >= 80) return 'critical';
  if(s >= 60) return 'high';
  if(s >= 35) return 'medium';
  return 'low';
}
function openModal(id) { document.getElementById(id).classList.add('open'); }
function closeModal(id){ document.getElementById(id).classList.remove('open'); }
function toast(msg, type='success'){
  const t = document.createElement('div');
  t.className = `toast toast-${type}`;
  t.textContent = msg;
  document.getElementById('toast-container').appendChild(t);
  setTimeout(() => t.remove(), 5000);
}

// ── Load transactions ─────────────────────────────────────
async function loadTransactions(){
  const body = new FormData();
  body.append('action', IS_ADMIN ? 'admin_transactions' : 'get_transactions');

  try {
    const res  = await fetch('php/transaction.php', { method:'POST', body });

    // Check the response is valid JSON
    const text = await res.text();
    let json;
    try {
      json = JSON.parse(text);
    } catch(e) {
      // Show the raw PHP error to help debug
      document.getElementById('error-banner').style.display = 'block';
      document.getElementById('error-banner').innerHTML =
        '<strong>PHP Error detected. Copy this and fix it:</strong><br><pre style="font-size:11px;white-space:pre-wrap;margin-top:8px">' +
        text.substring(0, 500) + '</pre>';
      document.getElementById('txn-body').innerHTML =
        '<tr><td colspan="8" style="text-align:center;color:var(--danger);padding:30px">❌ Error loading transactions. See banner above.</td></tr>';
      return;
    }

    document.getElementById('error-banner').style.display = 'none';

    if(!json.success){
      document.getElementById('txn-body').innerHTML =
        `<tr><td colspan="8" style="text-align:center;color:var(--danger);padding:30px">❌ ${json.message}</td></tr>`;
      return;
    }

    allTxns = json.data || [];
    updateStats();
    applyFilter();

  } catch(err) {
    document.getElementById('txn-body').innerHTML =
      `<tr><td colspan="8" style="text-align:center;color:var(--danger);padding:30px">❌ Network error: ${err.message}. Make sure XAMPP is running.</td></tr>`;
  }
}

// ── Update stat cards ─────────────────────────────────────
function updateStats(){
  const completed = allTxns.filter(t => t.status === 'completed').length;
  const flagged   = allTxns.filter(t => t.status === 'flagged').length;
  const blocked   = allTxns.filter(t => t.status === 'blocked').length;
  const total     = allTxns.reduce((s, t) => s + parseFloat(t.amount||0), 0);

  document.getElementById('st-completed').textContent = completed;
  document.getElementById('st-flagged').textContent   = flagged;
  document.getElementById('st-blocked').textContent   = blocked;
  document.getElementById('st-total').textContent     = fmtUGX(total);
}

// ── Apply filters ─────────────────────────────────────────
function applyFilter(){
  const sf = document.getElementById('filter-status').value;
  const tf = document.getElementById('filter-type').value;

  let txns = allTxns;
  if(sf) txns = txns.filter(t => t.status   === sf);
  if(tf) txns = txns.filter(t => t.txn_type === tf);

  document.getElementById('txn-count').textContent = txns.length + ' records';

  const tbody = document.getElementById('txn-body');

  if(!txns.length){
    tbody.innerHTML = '<tr><td colspan="8" style="text-align:center;color:var(--muted);padding:50px"><div class="empty-state"><div class="icon">📋</div><p>No transactions found.</p></div></td></tr>';
    return;
  }

  const myId = <?= $user['user_id'] ?>;

  tbody.innerHTML = txns.map(t => {
    const score      = parseFloat(t.fraud_score || 0);
    const sc         = scoreClass(score);
    const isReceiver = !IS_ADMIN && parseInt(t.receiver_id) === myId;

    // Other party label
    let otherParty = '—';
    if(IS_ADMIN){
      // handled in separate columns
    } else {
      otherParty = isReceiver
        ? (t.sender_name   || 'Unknown') + (t.sender_acc   ? `<br><span style="font-size:11px;color:var(--muted)">${t.sender_acc}</span>`   : '')
        : (t.receiver_name || 'Unknown') + (t.receiver_acc ? `<br><span style="font-size:11px;color:var(--muted)">${t.receiver_acc}</span>` : '');
    }

    const typeIcon = {
      transfer:   isReceiver ? '📥' : '📤',
      deposit:    '💰',
      withdrawal: '💵',
    }[t.txn_type] || '💳';

    return `
    <tr>
      <td>
        <div style="font-family:monospace;color:var(--accent);font-size:12px">${t.txn_reference}</div>
        ${t.location ? `<div style="font-size:11px;color:var(--muted);margin-top:2px">📍 ${t.location}</div>` : ''}
      </td>

      ${IS_ADMIN ? `
        <td><strong>${t.sender_name||'—'}</strong><br><span style="font-size:11px;color:var(--muted)">${t.sender_acc||''}</span></td>
        <td>${t.receiver_name||'—'}</td>
      ` : `
        <td>${typeIcon} <span style="text-transform:capitalize">${t.txn_type||'—'}</span></td>
        <td>${otherParty}</td>
      `}

      <td style="font-weight:700;font-size:15px;color:${isReceiver?'var(--success)':'var(--text)'}">
        ${isReceiver ? '+' : ''}${fmtUGX(t.amount)}
      </td>

      <td style="font-size:12px;color:var(--muted);text-transform:capitalize">
        ${(t.channel||'').replace(/_/g,' ')}
      </td>

      <td>
        <div style="display:flex;align-items:center;gap:8px">
          <div style="
            width:38px;height:38px;border-radius:50%;
            display:flex;align-items:center;justify-content:center;
            font-size:12px;font-weight:700;
            border:2px solid ${sc==='critical'?'var(--danger)':sc==='high'?'var(--accent2)':sc==='medium'?'var(--warning)':'var(--success)'};
            color:${sc==='critical'?'var(--danger)':sc==='high'?'var(--accent2)':sc==='medium'?'var(--warning)':'var(--success)'};
            background:${sc==='critical'?'rgba(255,68,68,.1)':sc==='high'?'rgba(255,107,53,.1)':sc==='medium'?'rgba(255,179,0,.1)':'rgba(0,230,118,.1)'};
          ">${score}</div>
        </div>
      </td>

      <td>
        <span class="badge badge-${t.status||'pending'}">${(t.status||'pending').replace('_',' ')}</span>
      </td>

      <td style="font-size:12px;color:var(--muted)">${fmtDate(t.created_at)}</td>
    </tr>`;
  }).join('');
}

// ── Submit Transfer ───────────────────────────────────────
async function submitTransfer(){
  const btn    = document.getElementById('transfer-btn');
  const result = document.getElementById('transfer-result');
  const acc    = document.getElementById('recv-acc').value.trim();
  const amt    = document.getElementById('txn-amount').value;
  const chan   = document.getElementById('txn-channel').value;
  const loc    = document.getElementById('txn-location').value || 'Kampala, UG';

  result.innerHTML = '';

  if(!acc){ result.innerHTML='<div class="alert alert-error">⚠️ Please enter the receiver account number.</div>'; return; }
  if(!amt || parseFloat(amt) <= 0){ result.innerHTML='<div class="alert alert-error">⚠️ Please enter a valid amount.</div>'; return; }

  btn.innerHTML = '<div class="spinner" style="border-top-color:var(--bg)"></div>';
  btn.disabled  = true;

  const body = new FormData();
  body.append('action',      'transfer');
  body.append('receiver_acc', acc);
  body.append('amount',       amt);
  body.append('channel',      chan);
  body.append('location',     loc);

  try {
    const res  = await fetch('php/transaction.php', { method:'POST', body });
    const text = await res.text();

    let json;
    try { json = JSON.parse(text); }
    catch(e) {
      result.innerHTML = `<div class="alert alert-error">PHP error:<br><pre style="font-size:11px;white-space:pre-wrap">${text.substring(0,400)}</pre></div>`;
      btn.innerHTML = 'Send Money →'; btn.disabled = false; return;
    }

    if(json.success){
      const typeClass = json.status === 'flagged' ? 'warning' : 'success';
      result.innerHTML = `<div class="alert alert-${typeClass}">✅ ${json.message}</div>`;
      document.getElementById('recv-acc').value    = '';
      document.getElementById('txn-amount').value  = '';
      setTimeout(() => { closeModal('transferModal'); loadTransactions(); }, 2500);
    } else {
      result.innerHTML = `<div class="alert alert-error">⚠️ ${json.message}</div>`;
    }
  } catch(err) {
    result.innerHTML = `<div class="alert alert-error">Network error: ${err.message}</div>`;
  }

  btn.innerHTML = 'Send Money →';
  btn.disabled  = false;
}

// ── Boot ──────────────────────────────────────────────────
loadTransactions();
</script>
</body>
</html>
