<?php
// ============================================================
//  FraudGuard – Admin Deposit Management Page
//  Save as: C:\xampp\htdocs\fraudguard\admin_deposits.php
// ============================================================
require_once 'php/config.php';
startSession();
requireLogin();
if (!isAdmin()) { header('Location: dashboard.php'); exit; }
$user = currentUser();
$db   = getDB();

// ── Load ALL deposits directly in PHP — no AJAX needed ──
$allDeposits = [];
try {
    $stmt = $db->query("
        SELECT dr.*,
               u.full_name, u.email, u.phone, u.account_no,
               COALESCE(ddc.total_count,  1) AS user_daily_count,
               COALESCE(ddc.total_amount, dr.amount) AS user_daily_amount
        FROM deposit_requests dr
        JOIN users u ON dr.user_id = u.user_id
        LEFT JOIN deposit_daily_count ddc
               ON ddc.user_id = dr.user_id
              AND ddc.dep_date = DATE(dr.created_at)
        ORDER BY dr.requires_review DESC, dr.created_at DESC
    ");
    $allDeposits = $stmt->fetchAll();
} catch (Exception $e) {
    // deposit_daily_count might not exist — try simpler query
    try {
        $stmt = $db->query("
            SELECT dr.*, u.full_name, u.email, u.phone, u.account_no,
                   1 AS user_daily_count, dr.amount AS user_daily_amount
            FROM deposit_requests dr
            JOIN users u ON dr.user_id = u.user_id
            ORDER BY dr.created_at DESC
        ");
        $allDeposits = $stmt->fetchAll();
    } catch (Exception $e2) {
        $allDeposits = [];
    }
}

// ── Stats ─────────────────────────────────────────────────
$stReview   = 0;
$stPending  = 0;
$stAuto     = 0;
$stApproved = 0;
foreach ($allDeposits as $d) {
    if ($d['status'] === 'pending')                           $stPending++;
    if (($d['requires_review'] ?? 0) == 1 && $d['status'] === 'pending') $stReview++;
    if (($d['auto_approved']   ?? 0) == 1)                   $stAuto++;
    if ($d['status'] === 'approved' && !($d['auto_approved'] ?? 0))       $stApproved++;
}

// Helper: format UGX
function fmtUGX2(float $n): string {
    return 'UGX ' . number_format($n, 0);
}
function fmtDate2(string $s): string {
    if (!$s) return '—';
    return date('d M Y H:i', strtotime($s));
}

// ── Load fraud questions for modal display ─────────────────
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
        ['q_id'=>6,'question'=>'Have you recently received money from an unknown source?'],
        ['q_id'=>7,'question'=>'Is this your normal deposit amount?'],
        ['q_id'=>8,'question'=>'Can you confirm this is your own money and no one is forcing you?'],
    ];
}

// Encode all deposits + questions as JSON for JavaScript
$depositsJson  = json_encode($allDeposits,   JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
$questionsJson = json_encode($questions,     JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Deposit Requests – FraudGuard Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@300;400;500;600;700&family=Syne:wght@700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="css/style.css">
<style>
.risk-bar{height:6px;border-radius:3px;background:var(--border);overflow:hidden;margin-top:5px;}
.risk-fill{height:100%;border-radius:3px;}
.answer-card{background:var(--surface2);border:1px solid var(--border);border-radius:10px;padding:12px 14px;margin-bottom:10px;}
.answer-q{font-size:12px;color:var(--muted);margin-bottom:5px;line-height:1.5;}
.answer-a{font-size:13px;color:var(--text);font-weight:500;line-height:1.6;}
.answer-a.risky{color:var(--danger);background:rgba(255,68,68,.08);padding:6px 10px;border-radius:6px;border-left:3px solid var(--danger);}
.quick-btns{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px;}
.qb{padding:7px 14px;border-radius:8px;border:1px solid var(--border);background:var(--surface2);color:var(--text);font-family:'Space Grotesk',sans-serif;font-size:12px;font-weight:600;cursor:pointer;transition:all .2s;}
.qb:hover{border-color:var(--accent);color:var(--accent);}
.qb.full{border-color:var(--success)!important;color:var(--success)!important;}
.qb.half{border-color:var(--warning)!important;color:var(--warning)!important;}
.auto-row{background:rgba(0,230,118,.03);}
.review-row{background:rgba(255,68,68,.03);}
.risk-low{background:rgba(0,230,118,.15);color:var(--success);border:1px solid rgba(0,230,118,.3);}
.risk-med{background:rgba(255,179,0,.15);color:var(--warning);border:1px solid rgba(255,179,0,.3);}
.risk-high{background:rgba(255,68,68,.15);color:var(--danger);border:1px solid rgba(255,68,68,.3);}
.rbadge{padding:2px 8px;border-radius:20px;font-size:10px;font-weight:700;}
</style>
</head>
<body data-role="<?php echo $user['role']; ?>">
<div class="app-layout">

  <!-- SIDEBAR -->
  <aside class="sidebar">
    <div class="sidebar-brand"><div class="icon">&#128737;&#65039;</div><div class="name">Fraud<span>Guard</span></div></div>
    <div class="sidebar-user">
      <div class="avatar" style="background:linear-gradient(135deg,#ff6b35,#ff4444)"><?php echo strtoupper(substr($user['full_name'],0,1)); ?></div>
      <div class="uname"><?php echo htmlspecialchars($user['full_name']); ?></div>
      <div class="urole" style="color:var(--danger)"><?php echo ucfirst(str_replace('_',' ',$user['role'])); ?></div>
    </div>
    <nav class="sidebar-nav">
      <div class="nav-section-title">Overview</div>
      <a href="admin_dashboard.php"   class="nav-link"><span class="icon">&#128202;</span> Dashboard</a>
      <a href="transactions.php"      class="nav-link"><span class="icon">&#128179;</span> Transactions</a>
      <a href="admin_alerts.php"      class="nav-link"><span class="icon">&#9888;&#65039;</span> Fraud Alerts</a>
      <div class="nav-section-title">Management</div>
      <a href="admin_cases.php"       class="nav-link"><span class="icon">&#128193;</span> Refund Cases</a>
      <a href="admin_deposits.php"    class="nav-link active"><span class="icon">&#128176;</span> Deposit Requests</a>
      <a href="admin_withdrawals.php" class="nav-link"><span class="icon">&#128181;</span> Withdrawals</a>
      <a href="admin_users.php"       class="nav-link"><span class="icon">&#128101;</span> Users</a>
      <div class="nav-section-title">Account</div>
      <a href="notifications.php"     class="nav-link"><span class="icon">&#128276;</span> Notifications</a>
    </nav>
    <div class="sidebar-footer">
      <a href="php/auth.php?action=logout" class="nav-link"><span class="icon">&#128682;</span> Logout</a>
    </div>
  </aside>

  <!-- MAIN -->
  <div class="main-content">
    <div class="topbar">
      <div class="topbar-title">&#128176; Deposit Requests</div>
      <div class="topbar-actions">
        <select class="form-select" id="filter-status" style="width:150px" onchange="applyFilter()">
          <option value="">All Statuses</option>
          <option value="pending">Pending</option>
          <option value="approved">Approved</option>
          <option value="rejected">Rejected</option>
        </select>
        <select class="form-select" id="filter-risk" style="width:160px" onchange="applyFilter()">
          <option value="">All Types</option>
          <option value="review">Needs Review &#128680;</option>
          <option value="auto">Auto-Approved &#9889;</option>
          <option value="normal">Normal</option>
        </select>
        <button class="btn btn-secondary btn-sm" onclick="refreshDeposits()">&#128260; Refresh</button>
      </div>
    </div>

    <div class="page-content">
      <div id="toast-container"></div>

      <!-- Error banner -->
      <div id="error-banner" style="display:none" class="alert alert-error" style="margin-bottom:16px"></div>

      <!-- Stats — populated from PHP directly -->
      <div class="stats-grid" style="margin-bottom:24px">
        <div class="stat-card red">
          <div class="stat-icon">&#128680;</div>
          <div class="stat-value"><?php echo $stReview; ?></div>
          <div class="stat-label">Needs Review</div>
        </div>
        <div class="stat-card orange">
          <div class="stat-icon">&#9203;</div>
          <div class="stat-value"><?php echo $stPending; ?></div>
          <div class="stat-label">Pending</div>
        </div>
        <div class="stat-card green">
          <div class="stat-icon">&#9889;</div>
          <div class="stat-value"><?php echo $stAuto; ?></div>
          <div class="stat-label">Auto-Approved</div>
        </div>
        <div class="stat-card blue">
          <div class="stat-icon">&#9989;</div>
          <div class="stat-value"><?php echo $stApproved; ?></div>
          <div class="stat-label">Manually Approved</div>
        </div>
      </div>

      <div class="data-card">
        <div class="data-card-header">
          <div class="data-card-title">All Deposit Requests (<?php echo count($allDeposits); ?>)</div>
          <span id="dep-count" style="font-size:13px;color:var(--muted)"></span>
        </div>
        <div style="overflow-x:auto">
          <table class="data-table">
            <thead>
              <tr>
                <th>Reference</th>
                <th>Customer</th>
                <th>Amount</th>
                <th>Method</th>
                <th>Dep.#</th>
                <th>Risk</th>
                <th>Status</th>
                <th>Submitted</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody id="dep-body">
              <?php if (empty($allDeposits)): ?>
              <tr>
                <td colspan="9" style="text-align:center;padding:50px;color:var(--muted)">
                  <div class="empty-state">
                    <div class="icon">&#128176;</div>
                    <p>No deposit requests yet.</p>
                  </div>
                </td>
              </tr>
              <?php else: ?>
              <?php foreach ($allDeposits as $d):
                $risk      = (float)($d['fraud_risk_score'] ?? 0);
                $riskClass = $risk >= 60 ? 'risk-high' : ($risk >= 30 ? 'risk-med' : 'risk-low');
                $riskLabel = $risk >= 60 ? 'High &#128680;' : ($risk >= 30 ? 'Medium &#9888;' : 'Low &#9989;');
                $sc        = $d['status'] === 'approved' ? 'completed' : ($d['status'] === 'rejected' ? 'blocked' : 'pending');
                $rowClass  = ($d['requires_review'] ?? 0) == 1 ? 'review-row' : (($d['auto_approved'] ?? 0) == 1 ? 'auto-row' : '');
              ?>
              <tr class="<?php echo $rowClass; ?>" id="dep-row-<?php echo $d['deposit_id']; ?>">
                <td>
                  <div style="font-family:monospace;color:var(--accent);font-size:12px"><?php echo htmlspecialchars($d['deposit_reference']); ?></div>
                  <?php if(($d['auto_approved']??0)==1): ?>
                  <span style="background:rgba(0,230,118,.15);color:var(--success);border:1px solid rgba(0,230,118,.3);padding:1px 7px;border-radius:20px;font-size:10px;font-weight:700">&#9889; AUTO</span>
                  <?php endif; ?>
                  <?php if(($d['requires_review']??0)==1): ?>
                  <span style="background:rgba(255,68,68,.15);color:var(--danger);border:1px solid rgba(255,68,68,.3);padding:1px 7px;border-radius:20px;font-size:10px;font-weight:700">&#128680; REVIEW</span>
                  <?php endif; ?>
                </td>
                <td>
                  <strong><?php echo htmlspecialchars($d['full_name']); ?></strong><br>
                  <span style="font-size:12px;color:var(--muted)"><?php echo htmlspecialchars($d['phone']); ?></span>
                </td>
                <td style="font-weight:700;color:var(--warning)"><?php echo fmtUGX2($d['amount']); ?></td>
                <td style="font-size:13px"><?php echo htmlspecialchars($d['payment_method']); ?></td>
                <td>
                  <span style="background:rgba(0,212,255,.12);color:var(--accent);border:1px solid rgba(0,212,255,.25);padding:2px 8px;border-radius:20px;font-size:10px;font-weight:700">
                    #<?php echo (int)($d['deposit_count'] ?? 1); ?>
                  </span>
                  <?php if(($d['user_daily_count']??1) > 2): ?>
                  <br><span style="font-size:10px;color:var(--muted)"><?php echo $d['user_daily_count']; ?> today</span>
                  <?php endif; ?>
                </td>
                <td>
                  <span class="rbadge <?php echo $riskClass; ?>"><?php echo $riskLabel; ?></span>
                  <?php if($risk > 0): ?>
                  <div class="risk-bar" style="width:60px">
                    <div class="risk-fill" style="width:<?php echo $risk; ?>%;background:<?php echo $risk>=60?'var(--danger)':($risk>=30?'var(--warning)':'var(--success)'); ?>"></div>
                  </div>
                  <?php endif; ?>
                </td>
                <td><span class="badge badge-<?php echo $sc; ?>"><?php echo $d['status']; ?></span></td>
                <td style="font-size:12px;color:var(--muted)"><?php echo fmtDate2($d['created_at']); ?></td>
                <td>
                  <?php if ($d['status'] === 'pending'): ?>
                  <button class="btn btn-secondary btn-sm"
                    onclick="reviewDeposit(<?php echo $d['deposit_id']; ?>)">
                    Review &#8594;
                  </button>
                  <?php else: ?>
                  <span style="font-size:11px;color:var(--muted)">
                    <?php echo $d['admin_notes'] ? substr($d['admin_notes'],0,30).'...' : 'Processed'; ?>
                  </span>
                  <?php endif; ?>
                </td>
              </tr>
              <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- REVIEW MODAL -->
<div class="modal-overlay" id="depModal">
  <div class="modal" style="max-width:600px;max-height:90vh;overflow-y:auto">
    <div style="display:flex;justify-content:space-between;align-items:start;margin-bottom:20px">
      <div>
        <div class="modal-title" id="md-ref">Review Deposit</div>
        <div class="modal-sub"   id="md-sub"></div>
      </div>
      <button onclick="closeModal('depModal')" style="background:none;border:none;color:var(--muted);font-size:24px;cursor:pointer;line-height:1">&#215;</button>
    </div>

    <!-- Customer info panel -->
    <div style="background:var(--surface2);border-radius:12px;padding:16px;margin-bottom:20px;font-size:13px">
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
        <div><span style="color:var(--muted);font-size:12px">Customer</span><br><strong id="md-name"></strong></div>
        <div><span style="color:var(--muted);font-size:12px">Phone</span><br><span id="md-phone"></span></div>
        <div><span style="color:var(--muted);font-size:12px">Amount Requested</span><br><strong id="md-amount" style="color:var(--warning);font-size:18px"></strong></div>
        <div><span style="color:var(--muted);font-size:12px">Payment Method</span><br><span id="md-method"></span></div>
        <div><span style="color:var(--muted);font-size:12px">Payment Reference</span><br><span id="md-payref" style="font-family:monospace;color:var(--accent)"></span></div>
        <div><span style="color:var(--muted);font-size:12px">Deposit # Today</span><br><span id="md-depcount"></span></div>
        <div><span style="color:var(--muted);font-size:12px">Daily Total</span><br><span id="md-dailytotal" style="color:var(--warning)"></span></div>
        <div>
          <span style="color:var(--muted);font-size:12px">Fraud Risk Score</span><br>
          <span id="md-riskscore" style="font-weight:700"></span>
          <div class="risk-bar" style="width:100px;margin-top:4px"><div id="md-riskbar" class="risk-fill" style="width:0%"></div></div>
        </div>
      </div>
    </div>

    <!-- Fraud answers section -->
    <div id="md-answers-wrap" style="display:none;margin-bottom:20px">
      <div style="font-size:13px;font-weight:700;color:var(--danger);margin-bottom:10px">&#128269; Customer's Fraud Verification Answers</div>
      <div id="md-answers-list"></div>
    </div>

    <div id="modal-alert"></div>

    <!-- Amount quick-select -->
    <div class="form-group">
      <label class="form-label">Amount to Credit &#8212; Quick Select</label>
      <div class="quick-btns" id="quick-btns"></div>
      <input type="number" class="form-input" id="approve-amt" placeholder="Enter amount to credit">
      <div style="font-size:11px;color:var(--muted);margin-top:5px">Click a button to auto-fill or type a custom amount.</div>
    </div>

    <div class="form-group">
      <label class="form-label">Admin Notes (sent to customer)</label>
      <textarea class="form-textarea" id="approve-notes" style="min-height:75px"
        placeholder="e.g. Payment confirmed via MTN reference MTN2026XXXXXXX"></textarea>
    </div>

    <input type="hidden" id="md-dep-id">
    <input type="hidden" id="md-dep-amount">

    <div style="display:flex;gap:10px;margin-top:12px">
      <button class="btn btn-secondary" onclick="closeModal('depModal')" style="flex:1">Cancel</button>
      <button class="btn btn-danger"    onclick="processDeposit('reject')"  style="flex:1">&#10060; Reject</button>
      <button class="btn btn-primary"   onclick="processDeposit('approve')" style="flex:2">&#9989; Approve &amp; Credit</button>
    </div>
  </div>
</div>

<script>
// ── All deposits loaded from PHP — NO AJAX needed for initial load ──
const ALL_DEPOSITS = <?php echo $depositsJson; ?>;
const QUESTIONS    = <?php echo $questionsJson; ?>;
let filteredDeps   = [...ALL_DEPOSITS];

// ── Helpers ───────────────────────────────────────────────
function fmtUGX(n){ return 'UGX ' + Number(n).toLocaleString(); }
function fmtDate(s){ if(!s) return '—'; return new Date(s).toLocaleString('en-UG',{day:'2-digit',month:'short',year:'numeric',hour:'2-digit',minute:'2-digit'}); }
function openModal(id){ document.getElementById(id).classList.add('open'); }
function closeModal(id){ document.getElementById(id).classList.remove('open'); }
function toast(msg,type='success'){
  const t=document.createElement('div'); t.className='toast toast-'+type; t.textContent=msg;
  document.getElementById('toast-container').appendChild(t); setTimeout(()=>t.remove(),4000);
}
const RISKY=['someone else','not mine','forced','unknown','unexpected','stranger',
             'investment','prize','won','lottery','they said','friend asked'];
function isRisky(a){ return RISKY.some(r=>a.toLowerCase().includes(r)) || a.trim().length<5; }

// ── Filter table without AJAX ─────────────────────────────
function applyFilter(){
  const sf = document.getElementById('filter-status').value;
  const rf = document.getElementById('filter-risk').value;
  let deps = ALL_DEPOSITS;
  if(sf) deps = deps.filter(d => d.status === sf);
  if(rf === 'review') deps = deps.filter(d => d.requires_review == 1);
  else if(rf === 'auto')   deps = deps.filter(d => d.auto_approved == 1);
  else if(rf === 'normal') deps = deps.filter(d => d.requires_review != 1 && d.auto_approved != 1);

  filteredDeps = deps;
  document.getElementById('dep-count').textContent = deps.length + ' of ' + ALL_DEPOSITS.length + ' requests';

  const tbody = document.getElementById('dep-body');
  if(!deps.length){
    tbody.innerHTML = '<tr><td colspan="9" style="text-align:center;padding:40px;color:var(--muted)">No deposits match the selected filters.</td></tr>';
    return;
  }

  tbody.innerHTML = deps.map(d => {
    const risk      = parseFloat(d.fraud_risk_score)||0;
    const riskClass = risk>=60?'risk-high':risk>=30?'risk-med':'risk-low';
    const riskLabel = risk>=60?'High &#128680;':risk>=30?'Medium &#9888;':'Low &#9989;';
    const sc        = d.status==='approved'?'completed':d.status==='rejected'?'blocked':'pending';
    const rowClass  = d.requires_review==1?'review-row':d.auto_approved==1?'auto-row':'';
    return `<tr class="${rowClass}" id="dep-row-${d.deposit_id}">
      <td>
        <div style="font-family:monospace;color:var(--accent);font-size:12px">${d.deposit_reference}</div>
        ${d.auto_approved==1 ? '<span style="background:rgba(0,230,118,.15);color:var(--success);border:1px solid rgba(0,230,118,.3);padding:1px 7px;border-radius:20px;font-size:10px;font-weight:700">&#9889; AUTO</span>' : ''}
        ${d.requires_review==1 ? '<span style="background:rgba(255,68,68,.15);color:var(--danger);border:1px solid rgba(255,68,68,.3);padding:1px 7px;border-radius:20px;font-size:10px;font-weight:700">&#128680; REVIEW</span>' : ''}
      </td>
      <td><strong>${d.full_name}</strong><br><span style="font-size:12px;color:var(--muted)">${d.phone}</span></td>
      <td style="font-weight:700;color:var(--warning)">${fmtUGX(d.amount)}</td>
      <td style="font-size:13px">${d.payment_method}</td>
      <td><span style="background:rgba(0,212,255,.12);color:var(--accent);border:1px solid rgba(0,212,255,.25);padding:2px 8px;border-radius:20px;font-size:10px;font-weight:700">#${d.deposit_count||1}</span>
          ${d.user_daily_count>2?'<br><span style="font-size:10px;color:var(--muted)">'+d.user_daily_count+' today</span>':''}</td>
      <td>
        <span class="rbadge ${riskClass}">${riskLabel}</span>
        ${risk>0?`<div class="risk-bar" style="width:60px;margin-top:4px"><div class="risk-fill" style="width:${risk}%;background:${risk>=60?'var(--danger)':risk>=30?'var(--warning)':'var(--success)'}"></div></div>`:''}
      </td>
      <td><span class="badge badge-${sc}">${d.status}</span></td>
      <td style="font-size:12px;color:var(--muted)">${fmtDate(d.created_at)}</td>
      <td>${d.status==='pending'
        ? `<button class="btn btn-secondary btn-sm" onclick="reviewDeposit(${d.deposit_id})">Review &#8594;</button>`
        : `<span style="font-size:11px;color:var(--muted)">${d.admin_notes?d.admin_notes.substring(0,25)+'...':'Processed'}</span>`}
      </td>
    </tr>`;
  }).join('');
}

// ── Open review modal ─────────────────────────────────────
function reviewDeposit(id){
  const d = ALL_DEPOSITS.find(x => x.deposit_id == id);
  if(!d){ toast('Deposit not found','error'); return; }

  const risk  = parseFloat(d.fraud_risk_score)||0;
  const amt   = parseFloat(d.amount);

  document.getElementById('md-dep-id').value     = d.deposit_id;
  document.getElementById('md-dep-amount').value  = amt;
  document.getElementById('md-ref').textContent   = '&#128176; ' + d.deposit_reference;
  document.getElementById('md-sub').textContent   = d.payment_method + ' — ' + fmtUGX(amt);
  document.getElementById('md-name').textContent  = d.full_name;
  document.getElementById('md-phone').textContent = d.phone;
  document.getElementById('md-amount').textContent= fmtUGX(amt);
  document.getElementById('md-method').textContent= d.payment_method;
  document.getElementById('md-payref').textContent= d.payment_ref || 'Not provided';
  document.getElementById('md-depcount').textContent = 'Deposit #' + (d.deposit_count||1) + ' today';
  document.getElementById('md-dailytotal').textContent = fmtUGX(d.user_daily_amount||amt);

  const rsEl = document.getElementById('md-riskscore');
  rsEl.textContent = risk > 0 ? risk + '/100' : 'N/A (first 2 deposits)';
  rsEl.style.color = risk>=60?'var(--danger)':risk>=30?'var(--warning)':'var(--success)';
  const rb = document.getElementById('md-riskbar');
  rb.style.width      = risk + '%';
  rb.style.background = risk>=60?'var(--danger)':risk>=30?'var(--warning)':'var(--success)';

  // Build quick-amount buttons
  const qDiv = document.getElementById('quick-btns');
  const opts = [
    {label:'&#9989; Full — ' + fmtUGX(amt),         val:amt,                  cls:'full'},
    {label:'50% — ' + fmtUGX(Math.round(amt*0.5)),  val:Math.round(amt*0.5),  cls:'half'},
    {label:'25% — ' + fmtUGX(Math.round(amt*0.25)), val:Math.round(amt*0.25), cls:'half'},
  ];
  qDiv.innerHTML = opts.map(o =>
    `<button class="qb ${o.cls}" onclick="setApproveAmt(${o.val})">${o.label}</button>`
  ).join('');

  // Pre-fill full amount
  document.getElementById('approve-amt').value   = amt;
  document.getElementById('approve-notes').value = '';
  document.getElementById('modal-alert').innerHTML = '';

  // Show fraud answers if present
  const awrap = document.getElementById('md-answers-wrap');
  const alist = document.getElementById('md-answers-list');
  if(d.fraud_answers){
    try {
      const answers = JSON.parse(d.fraud_answers);
      alist.innerHTML = answers.map((a,i) => {
        const risky = isRisky(a);
        const q     = QUESTIONS[i] ? QUESTIONS[i].question : 'Question ' + (i+1);
        return `<div class="answer-card">
          <div class="answer-q">${i+1}. ${q}</div>
          <div class="answer-a ${risky?'risky':''}">${a||'(no answer given)'}</div>
          ${risky?'<div style="font-size:11px;color:var(--danger);margin-top:4px">&#9888; This answer contains suspicious keywords</div>':''}
        </div>`;
      }).join('');
      awrap.style.display = 'block';
    } catch(e){ awrap.style.display = 'none'; }
  } else {
    awrap.style.display = 'none';
  }

  openModal('depModal');
}

function setApproveAmt(v){
  document.getElementById('approve-amt').value = v;
}

// ── Process deposit (approve / reject) ────────────────────
async function processDeposit(action){
  const depId   = document.getElementById('md-dep-id').value;
  const amt     = parseFloat(document.getElementById('approve-amt').value) || 0;
  const notes   = document.getElementById('approve-notes').value.trim();
  const alertEl = document.getElementById('modal-alert');
  alertEl.innerHTML = '';

  if(action === 'approve' && (!amt || amt <= 0)){
    alertEl.innerHTML = '<div class="alert alert-error">&#9888; Please enter or select an amount to approve.</div>'; return;
  }
  if(action === 'reject' && !notes){
    alertEl.innerHTML = '<div class="alert alert-error">&#9888; Please enter a reason for rejection.</div>'; return;
  }

  const body = new FormData();
  body.append('action',          action === 'approve' ? 'approve_deposit' : 'reject_deposit');
  body.append('deposit_id',      depId);
  body.append('amount_approved', amt);
  body.append('admin_notes',     notes);

  try {
    const res  = await fetch('php/deposit.php', { method:'POST', body });
    const text = await res.text();
    let json;
    try { json = JSON.parse(text); }
    catch(e){
      alertEl.innerHTML = '<div class="alert alert-error">PHP error:<br><pre style="font-size:11px;white-space:pre-wrap">' + text.substring(0,300) + '</pre></div>';
      return;
    }
    if(json.success){
      alertEl.innerHTML = '<div class="alert alert-success">&#9989; ' + json.message + '</div>';
      // Update row in table without full reload
      const row = document.getElementById('dep-row-' + depId);
      if(row) row.style.opacity = '0.5';
      setTimeout(() => {
        closeModal('depModal');
        // Reload page to get fresh data from PHP
        window.location.reload();
      }, 1500);
    } else {
      alertEl.innerHTML = '<div class="alert alert-error">&#9888; ' + json.message + '</div>';
    }
  } catch(err){
    alertEl.innerHTML = '<div class="alert alert-error">Network error: ' + err.message + '</div>';
  }
}

// ── Refresh — reload the whole page to get fresh PHP data ─
function refreshDeposits(){
  window.location.reload();
}

// ── Init — apply filters on load ──────────────────────────
document.addEventListener('DOMContentLoaded', function(){
  document.getElementById('dep-count').textContent = ALL_DEPOSITS.length + ' requests';
});
</script>
</body>
</html>
