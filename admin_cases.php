<?php
require_once 'php/config.php';
startSession(); requireLogin();
if(!isAdmin()){header('Location: dashboard.php');exit;}
$user=currentUser();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Refund Cases – FraudGuard Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@300;400;500;600;700&family=Syne:wght@700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="css/style.css">
<style>
.quick-btns{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px;}
.qb{padding:7px 14px;border-radius:8px;border:1px solid var(--border);background:var(--surface2);color:var(--text);font-family:'Space Grotesk',sans-serif;font-size:12px;font-weight:600;cursor:pointer;transition:all .2s;}
.qb:hover{border-color:var(--accent);color:var(--accent);}
.qb.full{border-color:var(--success);color:var(--success);}
.qb.partial{border-color:var(--warning);color:var(--warning);}
.amt-display{background:var(--surface2);border-radius:10px;padding:14px;margin-bottom:16px;text-align:center;}
.amt-requested{font-size:13px;color:var(--muted);}
.amt-value{font-size:28px;font-weight:700;color:var(--warning);margin:4px 0;}
.amt-approve{font-size:14px;color:var(--success);font-weight:600;}
</style>
</head>
<body>
<div class="app-layout">
  <aside class="sidebar">
    <div class="sidebar-brand"><div class="icon">🛡️</div><div class="name">Fraud<span>Guard</span></div></div>
    <div class="sidebar-user">
      <div class="avatar" style="background:linear-gradient(135deg,#ff6b35,#ff4444)"><?= strtoupper(substr($user['full_name'],0,1)) ?></div>
      <div class="uname"><?= htmlspecialchars($user['full_name']) ?></div>
      <div class="urole" style="color:var(--danger)"><?= ucfirst(str_replace('_',' ',$user['role'])) ?></div>
    </div>
    <nav class="sidebar-nav">
      <div class="nav-section-title">Overview</div>
      <a href="admin_dashboard.php"   class="nav-link"><span class="icon">📊</span> Dashboard</a>
      <a href="transactions.php"      class="nav-link"><span class="icon">💳</span> Transactions</a>
      <a href="admin_alerts.php"      class="nav-link"><span class="icon">⚠️</span> Fraud Alerts</a>
      <div class="nav-section-title">Management</div>
      <a href="admin_cases.php"       class="nav-link active"><span class="icon">📁</span> Refund Cases</a>
      <a href="admin_deposits.php"    class="nav-link"><span class="icon">💰</span> Deposits</a>
      <a href="admin_withdrawals.php" class="nav-link"><span class="icon">💵</span> Withdrawals</a>
      <a href="admin_users.php"       class="nav-link"><span class="icon">👥</span> Users</a>
    </nav>
    <div class="sidebar-footer"><a href="php/auth.php?action=logout" class="nav-link"><span class="icon">🚪</span> Logout</a></div>
  </aside>

  <div class="main-content">
    <div class="topbar">
      <div class="topbar-title">📁 Refund Cases</div>
      <div class="topbar-actions">
        <select class="form-select" id="filter-status" style="width:160px" onchange="loadCases()">
          <option value="">All Statuses</option>
          <option value="submitted">Submitted</option>
          <option value="under_review">Under Review</option>
          <option value="approved">Approved</option>
          <option value="rejected">Rejected</option>
          <option value="refunded">Refunded</option>
        </select>
      </div>
    </div>

    <div class="page-content">
      <div id="toast-container"></div>
      <div class="data-card">
        <div class="data-card-header">
          <div class="data-card-title">All Refund Cases</div>
          <span id="case-count" style="font-size:13px;color:var(--muted)"></span>
        </div>
        <div style="overflow-x:auto">
          <table class="data-table">
            <thead><tr>
              <th>Case Ref</th><th>Complainant</th><th>Transaction</th>
              <th>Fraud Type</th><th>Claimed</th><th>Priority</th>
              <th>Status</th><th>Submitted</th><th>Action</th>
            </tr></thead>
            <tbody id="cases-body">
              <tr><td colspan="9" style="text-align:center;color:var(--muted);padding:40px">Loading...</td></tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- CASE MODAL -->
<div class="modal-overlay" id="caseModal">
  <div class="modal" style="max-width:620px;max-height:90vh;overflow-y:auto">
    <div style="display:flex;justify-content:space-between;align-items:start;margin-bottom:20px">
      <div>
        <div class="modal-title" id="md-case-ref">Case Details</div>
        <div class="modal-sub"   id="md-case-sub"></div>
      </div>
      <button onclick="closeModal('caseModal')" style="background:none;border:none;color:var(--muted);font-size:24px;cursor:pointer">×</button>
    </div>

    <!-- Case info -->
    <div style="background:var(--surface2);border-radius:12px;padding:16px;margin-bottom:20px;font-size:13px">
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px">
        <div><span style="color:var(--muted);font-size:12px">Complainant</span><br><strong id="md-cname"></strong></div>
        <div><span style="color:var(--muted);font-size:12px">Phone</span><br><span id="md-cphone"></span></div>
        <div><span style="color:var(--muted);font-size:12px">Email</span><br><span id="md-cemail" style="color:var(--accent)"></span></div>
        <div><span style="color:var(--muted);font-size:12px">Transaction</span><br><span id="md-txnref" style="font-family:monospace;font-size:12px"></span></div>
        <div><span style="color:var(--muted);font-size:12px">Fraud Type</span><br><span id="md-ftype" style="font-weight:600"></span></div>
        <div><span style="color:var(--muted);font-size:12px">Priority</span><br><span id="md-priority"></span></div>
      </div>
      <div><span style="color:var(--muted);font-size:12px">Description</span><br>
        <div id="md-desc" style="margin-top:6px;line-height:1.6;font-size:13px;padding:10px;background:var(--surface);border-radius:8px"></div>
      </div>
    </div>

    <!-- Amount section with auto-fill -->
    <div class="amt-display">
      <div class="amt-requested">Customer claimed</div>
      <div class="amt-value" id="md-claimed">—</div>
      <div class="amt-approve" id="md-txn-amt"></div>
    </div>

    <div id="modal-alert"></div>

    <div class="form-group">
      <label class="form-label">Update Status</label>
      <select class="form-select" id="update-status" onchange="onStatusChange()">
        <option value="under_review">Under Review</option>
        <option value="approved">Approved</option>
        <option value="rejected">Rejected</option>
        <option value="refunded">Refunded (Money Returned)</option>
      </select>
    </div>

    <!-- Amount to approve with quick-select buttons -->
    <div id="amount-section" style="display:none">
      <label class="form-label">Amount to Approve / Refund</label>
      <div class="quick-btns" id="case-quick-btns"></div>
      <input type="number" class="form-input" id="update-amount" placeholder="Amount" style="margin-bottom:6px">
      <div style="font-size:12px;color:var(--muted)">
        Click a button above to auto-fill, or type a custom amount.
      </div>
    </div>

    <div class="form-group" style="margin-top:14px">
      <label class="form-label">Admin Notes (visible to customer)</label>
      <textarea class="form-textarea" id="update-notes" style="min-height:80px" placeholder="Explain your decision to the customer..."></textarea>
    </div>

    <input type="hidden" id="md-case-id">
    <input type="hidden" id="md-case-claimed">
    <input type="hidden" id="md-case-txn-amt">

    <div style="display:flex;gap:10px;margin-top:8px">
      <button class="btn btn-secondary" onclick="closeModal('caseModal')" style="flex:1">Cancel</button>
      <button class="btn btn-primary"   onclick="updateCase()" style="flex:2">💾 Save Decision</button>
    </div>
  </div>
</div>

<script>
let allCases=[];
function fmtUGX(n){return 'UGX '+Number(n).toLocaleString();}
function fmtDate(s){return new Date(s).toLocaleDateString('en-UG',{day:'2-digit',month:'short',year:'numeric'});}
function openModal(id){document.getElementById(id).classList.add('open');}
function closeModal(id){document.getElementById(id).classList.remove('open');}

async function loadCases(){
  const res=await fetch('php/refund.php?action=admin_get_cases');
  const json=await res.json();
  if(!json.success)return;
  allCases=json.data;
  const filter=document.getElementById('filter-status').value;
  const cases=filter?allCases.filter(c=>c.status===filter):allCases;
  document.getElementById('case-count').textContent=cases.length+' case(s)';
  const tbody=document.getElementById('cases-body');
  if(!cases.length){tbody.innerHTML='<tr><td colspan="9" style="text-align:center;color:var(--muted);padding:40px">No cases found.</td></tr>';return;}
  tbody.innerHTML=cases.map(c=>`
    <tr>
      <td><span style="font-family:monospace;color:var(--accent);font-size:12px">${c.case_reference}</span></td>
      <td><strong>${c.complainant_name}</strong><br><span style="font-size:12px;color:var(--muted)">${c.complainant_phone}</span></td>
      <td style="font-family:monospace;font-size:12px;color:var(--muted)">${c.txn_reference}</td>
      <td style="font-size:13px">${c.fraud_type}</td>
      <td style="font-weight:600;color:var(--warning)">${fmtUGX(c.amount_claimed)}</td>
      <td><span class="badge badge-${c.priority}">${c.priority}</span></td>
      <td><span class="badge badge-${c.status.replace(' ','_')}">${c.status.replace('_',' ')}</span></td>
      <td style="color:var(--muted);font-size:12px">${fmtDate(c.submitted_at)}</td>
      <td><button class="btn btn-secondary btn-sm" onclick="openCase(${c.case_id})">Review →</button></td>
    </tr>`).join('');
}

function openCase(id){
  const c=allCases.find(x=>x.case_id==id);
  if(!c)return;
  const claimed=parseFloat(c.amount_claimed);
  const txnAmt=parseFloat(c.txn_amount||0);

  document.getElementById('md-case-id').value    = c.case_id;
  document.getElementById('md-case-claimed').value= claimed;
  document.getElementById('md-case-txn-amt').value= txnAmt;
  document.getElementById('md-case-ref').textContent='📁 '+c.case_reference;
  document.getElementById('md-case-sub').textContent=c.fraud_type+' — '+fmtUGX(claimed);
  document.getElementById('md-cname').textContent  = c.complainant_name;
  document.getElementById('md-cphone').textContent = c.complainant_phone;
  document.getElementById('md-cemail').textContent = c.complainant_email;
  document.getElementById('md-txnref').textContent = c.txn_reference;
  document.getElementById('md-ftype').textContent  = c.fraud_type;
  document.getElementById('md-priority').innerHTML=`<span class="badge badge-${c.priority}">${c.priority}</span>`;
  document.getElementById('md-desc').textContent   = c.description;
  document.getElementById('md-claimed').textContent= fmtUGX(claimed);
  document.getElementById('md-txn-amt').textContent= txnAmt>0?'Original transaction: '+fmtUGX(txnAmt):'';
  document.getElementById('update-status').value  = c.status;
  document.getElementById('update-amount').value  = c.amount_approved>0?c.amount_approved:claimed;
  document.getElementById('update-notes').value   = c.admin_notes||'';
  document.getElementById('modal-alert').innerHTML= '';

  buildCaseQuickBtns(claimed, txnAmt);
  onStatusChange();
  openModal('caseModal');
}

function buildCaseQuickBtns(claimed, txnAmt){
  const div=document.getElementById('case-quick-btns');
  const opts=[
    {label:'✅ Full claimed — '+fmtUGX(claimed), val:claimed, cls:'full'},
    {label:'50% — '+fmtUGX(claimed*0.5), val:Math.round(claimed*0.5), cls:'partial'},
    {label:'25% — '+fmtUGX(claimed*0.25), val:Math.round(claimed*0.25), cls:'partial'},
  ];
  if(txnAmt>0&&txnAmt!==claimed){
    opts.push({label:'Full TXN — '+fmtUGX(txnAmt), val:txnAmt, cls:'full'});
  }
  div.innerHTML=opts.map(o=>`
    <button class="qb ${o.cls}" onclick="setCaseAmt(${o.val})">${o.label}</button>
  `).join('');
}

function setCaseAmt(v){
  document.getElementById('update-amount').value=v;
}

function onStatusChange(){
  const status=document.getElementById('update-status').value;
  const amtSection=document.getElementById('amount-section');
  amtSection.style.display=['approved','refunded'].includes(status)?'block':'none';
}

async function updateCase(){
  const caseId =document.getElementById('md-case-id').value;
  const status =document.getElementById('update-status').value;
  const amt    =document.getElementById('update-amount').value;
  const notes  =document.getElementById('update-notes').value.trim();
  const alertEl=document.getElementById('modal-alert');
  alertEl.innerHTML='';

  if(['approved','refunded'].includes(status)&&(!amt||parseFloat(amt)<=0)){
    alertEl.innerHTML='<div class="alert alert-error">⚠️ Please enter or select an amount to approve.</div>';return;
  }
  if(status==='rejected'&&!notes){
    alertEl.innerHTML='<div class="alert alert-error">⚠️ Please enter a reason for rejection.</div>';return;
  }

  const body=new FormData();
  body.append('action','update_case');
  body.append('case_id',caseId);
  body.append('status',status);
  body.append('amount_approved',amt||0);
  body.append('admin_notes',notes);

  const res=await fetch('php/refund.php',{method:'POST',body});
  const json=await res.json();

  if(json.success){
    alertEl.innerHTML='<div class="alert alert-success">✅ '+json.message+'</div>';
    setTimeout(()=>{closeModal('caseModal');loadCases();},1500);
  } else {
    alertEl.innerHTML='<div class="alert alert-error">⚠️ '+json.message+'</div>';
  }
}

loadCases();
</script>
</body>
</html>
