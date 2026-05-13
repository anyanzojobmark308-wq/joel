<?php
require_once 'php/config.php';
startSession(); requireLogin();
$user = currentUser();
if (isAdmin()) { header('Location: admin_withdrawals.php'); exit; }
$db = getDB();
$bs = $db->prepare("SELECT balance, account_no FROM users WHERE user_id=?");
$bs->execute([$user['user_id']]);
$acct    = $bs->fetch();
$balance = (float)($acct['balance']     ?? 0);
$accNo   = (string)($acct['account_no'] ?? '---');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Withdraw Money - FraudGuard</title>
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@300;400;500;600;700&family=Syne:wght@700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="css/style.css">
<style>
.method-card{padding:14px 16px;background:var(--surface2);border:1.5px solid var(--border);border-radius:12px;margin-bottom:10px;cursor:pointer;transition:all .2s;display:flex;align-items:center;gap:14px;}
.method-card:hover{border-color:var(--accent);}
.method-card.active{border-color:var(--accent);background:rgba(0,212,255,0.06);}
.method-check{margin-left:auto;width:22px;height:22px;border-radius:50%;border:2px solid var(--border);display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;transition:all .2s;flex-shrink:0;}
.method-card.active .method-check{background:var(--accent);border-color:var(--accent);color:#000;}
.quick-btn{padding:7px 14px;background:var(--surface2);border:1px solid var(--border);border-radius:8px;color:var(--text);font-family:'Space Grotesk',sans-serif;font-size:13px;font-weight:600;cursor:pointer;transition:all .2s;}
.quick-btn:hover{border-color:var(--accent);color:var(--accent);}
.hist-item{padding:14px 20px;border-bottom:1px solid var(--border);}
.hist-item:last-child{border-bottom:none;}
.limit-notice{background:rgba(255,179,0,0.08);border:1px solid rgba(255,179,0,0.25);border-radius:10px;padding:12px 14px;font-size:13px;color:var(--warning);margin-bottom:18px;line-height:1.7;}
</style>
</head>
<body data-role="<?php echo $user['role']; ?>">
<div class="app-layout">
  <aside class="sidebar">
    <div class="sidebar-brand"><div class="icon">&#128737;&#65039;</div><div class="name">Fraud<span>Guard</span></div></div>
    <div class="sidebar-user">
      <div class="avatar"><?php echo strtoupper(substr($user['full_name'],0,1)); ?></div>
      <div class="uname"><?php echo htmlspecialchars($user['full_name']); ?></div>
      <div class="urole"><?php echo ucfirst($user['role']); ?></div>
    </div>
    <nav class="sidebar-nav">
      <div class="nav-section-title">Main</div>
      <a href="dashboard.php"    class="nav-link"><span class="icon">&#128202;</span> Dashboard</a>
      <a href="deposit.php"      class="nav-link"><span class="icon">&#128176;</span> Deposit Money</a>
      <a href="withdraw.php"     class="nav-link active"><span class="icon">&#128181;</span> Withdraw Money</a>
      <a href="transactions.php" class="nav-link"><span class="icon">&#128203;</span> Transactions</a>
      <div class="nav-section-title">Support</div>
      <a href="refunds.php"       class="nav-link"><span class="icon">&#128260;</span> Refund Cases</a>
      <a href="notifications.php" class="nav-link"><span class="icon">&#128276;</span> Notifications</a>
      <div class="nav-section-title">Account</div>
      <a href="change_password.php" class="nav-link"><span class="icon">&#128274;</span> Change Password</a>
    </nav>
    <div class="sidebar-footer">
      <a href="php/auth.php?action=logout" class="nav-link"><span class="icon">&#128682;</span> Logout</a>
    </div>
  </aside>

  <div class="main-content">
    <div class="topbar">
      <div class="topbar-title">&#128181; Withdraw Money</div>
      <div class="topbar-actions">
        <div style="font-size:14px;color:var(--muted)">
          Available: <strong style="color:var(--success)" id="bal-display">UGX <?php echo number_format($balance,0); ?></strong>
        </div>
      </div>
    </div>

    <div class="page-content">
      <div id="toast-container"></div>
      <div class="grid-2" style="align-items:start;gap:24px">

        <!-- LEFT: Form -->
        <div>
          <!-- Balance card -->
          <div class="data-card" style="margin-bottom:20px">
            <div style="padding:22px">
              <div style="font-size:12px;color:var(--muted);text-transform:uppercase;letter-spacing:1px;margin-bottom:6px">Available Balance</div>
              <div id="bal-big" style="font-size:36px;font-weight:700;color:var(--white);margin-bottom:6px">UGX <?php echo number_format($balance,0); ?></div>
              <div style="font-size:12px;color:var(--muted)">Account: <strong style="color:var(--accent);font-family:monospace"><?php echo htmlspecialchars($accNo); ?></strong></div>
              <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:16px">
                <button class="quick-btn" onclick="setAmt(10000)">10K</button>
                <button class="quick-btn" onclick="setAmt(50000)">50K</button>
                <button class="quick-btn" onclick="setAmt(100000)">100K</button>
                <button class="quick-btn" onclick="setAmt(500000)">500K</button>
                <button class="quick-btn" onclick="setAmt(1000000)">1M (Max)</button>
              </div>
            </div>
          </div>

          <!-- Form card -->
          <div class="data-card">
            <div class="data-card-header"><div class="data-card-title">&#128181; Withdrawal Request</div></div>
            <div style="padding:22px">

              <!-- Limit notice -->
              <div class="limit-notice">
                &#9888;&#65039; <strong>Withdrawal Limits:</strong> Minimum UGX 5,000 &bull; Maximum <strong>UGX 1,000,000</strong> per request.<br>
                A <strong>1% processing fee</strong> applies. Funds are held from your balance immediately on submission.
              </div>

              <div id="form-alert"></div>

              <!-- Amount -->
              <div class="form-group">
                <label class="form-label">Amount to Withdraw (UGX)</label>
                <input type="number" class="form-input" id="wd-amount" placeholder="Min UGX 5,000 — Max UGX 1,000,000" min="5000" max="1000000" oninput="previewWd()">
                <div id="wd-preview" style="font-size:12px;margin-top:6px"></div>
              </div>

              <!-- Method -->
              <div class="form-group">
                <label class="form-label">Withdrawal Method</label>
                <div class="method-card" id="mc-mtn" onclick="selWdMethod('MTN Mobile Money','mc-mtn')">
                  <span style="font-size:22px">&#128242;</span>
                  <div><div style="font-size:13px;font-weight:600;color:#FFB300">MTN Mobile Money</div><div style="font-size:12px;color:var(--muted)">Receive on your MTN number (~5 min)</div></div>
                  <div class="method-check" id="wchk-mtn"></div>
                </div>
                <div class="method-card" id="mc-airtel" onclick="selWdMethod('Airtel Money','mc-airtel')">
                  <span style="font-size:22px">&#128242;</span>
                  <div><div style="font-size:13px;font-weight:600;color:#E53935">Airtel Money</div><div style="font-size:12px;color:var(--muted)">Receive on your Airtel number (~5 min)</div></div>
                  <div class="method-check" id="wchk-airtel"></div>
                </div>
                <div class="method-card" id="mc-bank" onclick="selWdMethod('Bank Transfer','mc-bank')">
                  <span style="font-size:22px">&#127970;</span>
                  <div><div style="font-size:13px;font-weight:600;color:var(--accent)">Bank Transfer</div><div style="font-size:12px;color:var(--muted)">Sent to your bank account (1-2 days)</div></div>
                  <div class="method-check" id="wchk-bank"></div>
                </div>
                <div class="method-card" id="mc-agent" onclick="selWdMethod('Agent Pickup','mc-agent')">
                  <span style="font-size:22px">&#127978;</span>
                  <div><div style="font-size:13px;font-weight:600;color:var(--success)">Agent Pickup (Cash)</div><div style="font-size:12px;color:var(--muted)">Collect cash from a FraudGuard agent</div></div>
                  <div class="method-check" id="wchk-agent"></div>
                </div>
              </div>

              <!-- Account details — shown after method selected -->
              <div id="acc-fields" style="display:none">
                <div id="fields-mobile" style="display:none">
                  <div class="form-group">
                    <label class="form-label" id="phone-label">Phone Number</label>
                    <input type="text" class="form-input" id="wd-acc-number" placeholder="e.g. 0701234567" maxlength="15">
                  </div>
                  <div class="form-group">
                    <label class="form-label">Account Holder Name</label>
                    <input type="text" class="form-input" id="wd-acc-name" placeholder="Name as registered on mobile money">
                  </div>
                </div>
                <div id="fields-bank" style="display:none">
                  <div class="form-group">
                    <label class="form-label">Bank Name</label>
                    <select class="form-select" id="bank-select">
                      <option value="">-- Select your bank --</option>
                      <option>Stanbic Bank Uganda</option>
                      <option>Centenary Bank</option>
                      <option>DFCU Bank</option>
                      <option>Equity Bank Uganda</option>
                      <option>Absa Bank Uganda</option>
                      <option>PostBank Uganda</option>
                      <option>Housing Finance Bank</option>
                      <option>Other</option>
                    </select>
                  </div>
                  <div class="form-group">
                    <label class="form-label">Bank Account Number</label>
                    <input type="text" class="form-input" id="wd-acc-number" placeholder="e.g. 9030123456789">
                  </div>
                  <div class="form-group">
                    <label class="form-label">Account Holder Name</label>
                    <input type="text" class="form-input" id="wd-acc-name" placeholder="Exactly as on your bank account">
                  </div>
                </div>
                <div id="fields-agent" style="display:none">
                  <div style="background:rgba(0,230,118,0.06);border:1px solid rgba(0,230,118,0.2);border-radius:10px;padding:12px;margin-bottom:14px;font-size:13px;color:var(--muted);line-height:1.8">
                    &#127978; Submit this form &rarr; Admin approves and sends a <strong style="color:var(--text)">pickup code</strong> &rarr; Visit any agent with your ID + code &rarr; Collect cash.
                  </div>
                  <div class="form-group">
                    <label class="form-label">Your Phone Number (for pickup code)</label>
                    <input type="text" class="form-input" id="wd-acc-number" placeholder="e.g. 0701234567">
                  </div>
                  <div class="form-group">
                    <label class="form-label">Your Full Name (must match National ID)</label>
                    <input type="text" class="form-input" id="wd-acc-name" placeholder="As on your National ID">
                  </div>
                </div>
              </div>

              <div class="form-group" id="notes-group" style="display:none">
                <label class="form-label">Notes <span style="color:var(--muted);font-weight:400">(optional)</span></label>
                <textarea class="form-textarea" id="wd-notes" placeholder="Any extra info..." style="min-height:60px"></textarea>
              </div>

              <button class="btn btn-primary" id="wd-btn" onclick="submitWithdrawal()"
                style="width:100%;padding:14px;font-size:15px;display:none">
                &#128181; Submit Withdrawal Request
              </button>

            </div>
          </div>
        </div>

        <!-- RIGHT: Info + History -->
        <div>
          <div class="data-card" style="margin-bottom:20px">
            <div class="data-card-header"><div class="data-card-title">&#9200;&#65039; Processing Times</div></div>
            <div style="padding:16px;display:flex;flex-direction:column;gap:10px;font-size:13px">
              <div style="display:flex;justify-content:space-between;padding:10px 12px;background:var(--surface2);border-radius:8px">
                <div>&#128242; <strong style="color:#FFB300">MTN Mobile Money</strong></div>
                <span class="badge badge-completed">~5 min</span>
              </div>
              <div style="display:flex;justify-content:space-between;padding:10px 12px;background:var(--surface2);border-radius:8px">
                <div>&#128242; <strong style="color:#E53935">Airtel Money</strong></div>
                <span class="badge badge-completed">~5 min</span>
              </div>
              <div style="display:flex;justify-content:space-between;padding:10px 12px;background:var(--surface2);border-radius:8px">
                <div>&#127970; <strong style="color:var(--accent)">Bank Transfer</strong></div>
                <span class="badge badge-pending">1-2 days</span>
              </div>
              <div style="display:flex;justify-content:space-between;padding:10px 12px;background:var(--surface2);border-radius:8px">
                <div>&#127978; <strong style="color:var(--success)">Agent Pickup</strong></div>
                <span class="badge badge-pending">~1 hour</span>
              </div>
              <div style="font-size:12px;color:var(--muted);padding:8px;background:rgba(255,179,0,0.06);border-radius:8px;line-height:1.7">
                &#9888; Funds are held from your balance when you submit. If rejected, money is returned automatically.
              </div>
            </div>
          </div>

          <div class="data-card">
            <div class="data-card-header">
              <div class="data-card-title">&#128220; Withdrawal History</div>
              <button class="btn btn-secondary btn-sm" onclick="loadWdHistory()">&#128260; Refresh</button>
            </div>
            <div id="wd-history-area">
              <div style="text-align:center;padding:30px;color:var(--muted)">Loading...</div>
            </div>
          </div>
        </div>

      </div>
    </div>
  </div>
</div>

<script>
const MAX_WD   = 1000000;
const MIN_WD   = 5000;
const FEE_RATE = 0.01;
let wdMethod   = '';
let wdAccNum   = '';
let wdAccName  = '';

function fmtUGX(n){ return 'UGX ' + Number(n).toLocaleString(); }
function fmtDate(s){ if(!s) return ''; return new Date(s).toLocaleString('en-UG',{day:'2-digit',month:'short',year:'numeric',hour:'2-digit',minute:'2-digit'}); }
function toast(m,t='success'){const el=document.createElement('div');el.className='toast toast-'+t;el.textContent=m;document.getElementById('toast-container').appendChild(el);setTimeout(()=>el.remove(),5000);}

function setAmt(v){
  document.getElementById('wd-amount').value = v;
  previewWd();
}

function previewWd(){
  const v   = parseFloat(document.getElementById('wd-amount').value) || 0;
  const el  = document.getElementById('wd-preview');
  const bal = parseFloat('<?php echo $balance; ?>');
  if(v > MAX_WD){
    el.innerHTML = '<span style="color:var(--danger)">&#10060; Maximum withdrawal is UGX 1,000,000 per request</span>';
  } else if(v > bal){
    el.innerHTML = '<span style="color:var(--danger)">&#10060; Exceeds your balance of ' + fmtUGX(bal) + '</span>';
  } else if(v >= MIN_WD){
    const fee     = Math.round(v * FEE_RATE);
    const payout  = v - fee;
    el.innerHTML  = '<span style="color:var(--success)">&#9989; You will receive: <strong>' + fmtUGX(payout) + '</strong> (after 1% fee of ' + fmtUGX(fee) + ')</span>';
  } else if(v > 0){
    el.innerHTML = '<span style="color:var(--danger)">&#9888; Minimum withdrawal is UGX 5,000</span>';
  } else {
    el.textContent = '';
  }
}

function selWdMethod(m, id){
  wdMethod = m;
  document.querySelectorAll('.method-card').forEach(c => c.classList.remove('active'));
  document.querySelectorAll('.method-check').forEach(c => c.textContent = '');
  document.getElementById(id).classList.add('active');
  document.getElementById(id).querySelector('.method-check').textContent = '✓';

  document.getElementById('acc-fields').style.display   = 'block';
  document.getElementById('fields-mobile').style.display = 'none';
  document.getElementById('fields-bank').style.display   = 'none';
  document.getElementById('fields-agent').style.display  = 'none';
  document.querySelectorAll('#wd-acc-number').forEach(el => el.value = '');
  document.querySelectorAll('#wd-acc-name').forEach(el => el.value = '');

  if(m === 'MTN Mobile Money'){ document.getElementById('fields-mobile').style.display='block'; document.getElementById('phone-label').textContent='MTN Phone Number'; }
  else if(m === 'Airtel Money'){ document.getElementById('fields-mobile').style.display='block'; document.getElementById('phone-label').textContent='Airtel Phone Number'; }
  else if(m === 'Bank Transfer'){ document.getElementById('fields-bank').style.display='block'; }
  else if(m === 'Agent Pickup'){ document.getElementById('fields-agent').style.display='block'; }

  document.getElementById('notes-group').style.display = 'block';
  document.getElementById('wd-btn').style.display      = 'block';
  setTimeout(() => document.getElementById('acc-fields').scrollIntoView({behavior:'smooth',block:'nearest'}), 100);
}

function getAccDetails(){
  let num = '', name = '';
  if(wdMethod === 'Bank Transfer'){
    const bank = document.getElementById('bank-select')?.value || '';
    const accN = document.querySelectorAll('#wd-acc-number');
    accN.forEach(el => { if(el.offsetParent!==null) num = (bank ? bank + ' - ' : '') + el.value.trim(); });
    document.querySelectorAll('#wd-acc-name').forEach(el => { if(el.offsetParent!==null) name = el.value.trim(); });
  } else {
    document.querySelectorAll('#wd-acc-number').forEach(el => { if(el.offsetParent!==null) num = el.value.trim(); });
    document.querySelectorAll('#wd-acc-name').forEach(el => { if(el.offsetParent!==null) name = el.value.trim(); });
  }
  return { num, name };
}

async function loadWdHistory(){
  const area = document.getElementById('wd-history-area');
  try {
    const r    = await fetch('php/withdraw.php?action=my_withdrawals');
    const text = await r.text();
    let json;
    try { json = JSON.parse(text); } catch(e){ area.innerHTML='<div style="padding:14px;font-size:12px;color:var(--danger)">Error: '+text.substring(0,200)+'</div>'; return; }
    if(!json.success || !json.data || !json.data.length){
      area.innerHTML = '<div class="empty-state" style="padding:40px 20px"><div class="icon">&#128181;</div><p>No withdrawals yet.</p></div>'; return;
    }
    area.innerHTML = json.data.map(w => {
      const fee    = Math.round(parseFloat(w.amount) * FEE_RATE);
      const payout = parseFloat(w.amount) - fee;
      const sc = w.status==='approved'?'completed':w.status==='rejected'?'blocked':w.status==='cancelled'?'pending':'pending';
      const si = w.status==='approved'?'&#9989;':w.status==='rejected'?'&#10060;':w.status==='cancelled'?'&#128683;':'&#9203;';
      return '<div class="hist-item">' +
        '<div style="display:flex;justify-content:space-between;align-items:start;margin-bottom:6px">' +
          '<span style="font-family:monospace;color:var(--accent);font-size:12px">'+w.withdrawal_reference+'</span>' +
          '<span class="badge badge-'+sc+'">'+si+' '+w.status+'</span>' +
        '</div>' +
        '<div style="font-size:20px;font-weight:700;color:var(--warning)">'+fmtUGX(w.amount)+'</div>' +
        '<div style="font-size:12px;color:var(--success)">Payout: '+fmtUGX(payout)+' <span style="color:var(--danger)">(fee: '+fmtUGX(fee)+')</span></div>' +
        '<div style="font-size:12px;color:var(--muted);margin-top:2px">'+w.method+' &rarr; '+w.account_number+'</div>' +
        '<div style="font-size:12px;color:var(--muted)">'+fmtDate(w.created_at)+'</div>' +
        (w.admin_notes?'<div style="font-size:12px;color:var(--muted);font-style:italic">&ldquo;'+w.admin_notes+'&rdquo;</div>':'') +
        (w.status==='pending'?'<button class="btn btn-danger btn-xs" style="margin-top:6px" onclick="cancelWd('+w.withdrawal_id+')">Cancel &amp; Refund</button>':'') +
      '</div>';
    }).join('');
  } catch(err){ area.innerHTML='<div style="padding:14px;font-size:12px;color:var(--danger)">Network error: '+err.message+'</div>'; }
}

async function submitWithdrawal(){
  const alertEl = document.getElementById('form-alert');
  const btn     = document.getElementById('wd-btn');
  const amount  = parseFloat(document.getElementById('wd-amount').value) || 0;
  const notes   = document.getElementById('wd-notes').value.trim();
  const { num, name } = getAccDetails();
  alertEl.innerHTML = '';

  if(amount < MIN_WD){ alertEl.innerHTML='<div class="alert alert-error">&#9888; Minimum withdrawal is UGX 5,000.</div>'; return; }
  if(amount > MAX_WD){ alertEl.innerHTML='<div class="alert alert-error">&#9888; Maximum withdrawal is UGX 1,000,000 per request.</div>'; return; }
  if(!wdMethod){ alertEl.innerHTML='<div class="alert alert-error">&#9888; Please select a withdrawal method.</div>'; return; }
  if(!num){ alertEl.innerHTML='<div class="alert alert-error">&#9888; Please enter your account or phone number.</div>'; return; }
  if(!name){ alertEl.innerHTML='<div class="alert alert-error">&#9888; Please enter the account holder name.</div>'; return; }

  btn.innerHTML = '<div class="spinner" style="border-top-color:var(--bg)"></div>&nbsp;Submitting...';
  btn.disabled  = true;

  const body = new FormData();
  body.append('action',         'request_withdrawal');
  body.append('amount',         amount);
  body.append('method',         wdMethod);
  body.append('account_name',   name);
  body.append('account_number', num);
  body.append('notes',          notes);

  try {
    const r    = await fetch('php/withdraw.php', { method:'POST', body });
    const text = await r.text();
    let json;
    try { json = JSON.parse(text); } catch(e){ alertEl.innerHTML='<div class="alert alert-error">PHP error:<br><pre style="font-size:11px;white-space:pre-wrap">'+text.substring(0,300)+'</pre></div>'; btn.innerHTML='&#128181; Submit Withdrawal Request'; btn.disabled=false; return; }
    if(json.success){
      alertEl.innerHTML = '<div class="alert alert-success">&#9989; '+json.message+'</div>';
      document.getElementById('wd-amount').value = '';
      document.getElementById('wd-notes').value  = '';
      document.querySelectorAll('.method-card').forEach(c=>c.classList.remove('active'));
      document.querySelectorAll('.method-check').forEach(c=>c.textContent='');
      document.getElementById('acc-fields').style.display='none';
      document.getElementById('notes-group').style.display='none';
      document.getElementById('wd-btn').style.display='none';
      wdMethod='';
      document.getElementById('wd-preview').textContent='';
      if(json.new_balance !== undefined){
        document.getElementById('bal-big').textContent     = fmtUGX(json.new_balance);
        document.getElementById('bal-display').textContent = fmtUGX(json.new_balance);
      }
      setTimeout(() => loadWdHistory(), 600);
    } else {
      alertEl.innerHTML = '<div class="alert alert-error">&#9888; '+json.message+'</div>';
    }
  } catch(err){ alertEl.innerHTML='<div class="alert alert-error">Network error: '+err.message+'</div>'; }
  btn.innerHTML = '&#128181; Submit Withdrawal Request'; btn.disabled = false;
}

async function cancelWd(wdId){
  if(!confirm('Cancel this withdrawal? Your funds will be returned to your account.')) return;
  const body = new FormData();
  body.append('action','cancel_withdrawal');
  body.append('withdrawal_id', wdId);
  const r    = await fetch('php/withdraw.php',{method:'POST',body});
  const json = await r.json();
  if(json.success){ toast(json.message,'success'); loadWdHistory(); } else { toast(json.message,'error'); }
}

loadWdHistory();
</script>
</body>
</html>
