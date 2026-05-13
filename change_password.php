<?php
require_once 'php/config.php';
startSession(); requireLogin();
$user = currentUser(); $isAdmin = isAdmin();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Change Password – FraudGuard</title>
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@300;400;500;600;700&family=Syne:wght@700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="css/style.css">
<style>
.pwd-card { max-width:560px; margin:0 auto; }
.input-wrap { position:relative; }
.eye-btn { position:absolute; right:14px; top:50%; transform:translateY(-50%); background:none; border:none; color:var(--muted); cursor:pointer; font-size:18px; padding:0; }
.strength-bar { height:5px; border-radius:3px; background:var(--border); margin-top:8px; overflow:hidden; }
.strength-fill { height:100%; border-radius:3px; width:0; transition:width .3s, background .3s; }
.strength-label { font-size:12px; margin-top:5px; }
.security-tip { background:rgba(0,212,255,0.05); border:1px solid rgba(0,212,255,0.15); border-radius:10px; padding:14px 16px; margin-bottom:22px; font-size:13px; color:var(--muted); line-height:1.9; }
.spinner { width:18px; height:18px; border:2px solid rgba(0,0,0,0.3); border-top-color:#000; border-radius:50%; animation:spin .6s linear infinite; display:inline-block; }
@keyframes spin{to{transform:rotate(360deg)}}
</style>
</head>
<body data-role="<?=$user['role']?>">
<div class="app-layout">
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
      <a href="admin_dashboard.php" class="nav-link"><span class="icon">📊</span> Dashboard</a>
      <a href="admin_cases.php" class="nav-link"><span class="icon">📁</span> Refund Cases</a>
      <a href="admin_deposits.php" class="nav-link"><span class="icon">💰</span> Deposits</a>
      <a href="admin_withdrawals.php" class="nav-link"><span class="icon">💵</span> Withdrawals</a>
      <a href="admin_users.php" class="nav-link"><span class="icon">👥</span> Users</a>
      <?php else: ?>
      <div class="nav-section-title">Main</div>
      <a href="dashboard.php" class="nav-link"><span class="icon">📊</span> Dashboard</a>
      <a href="deposit.php" class="nav-link"><span class="icon">💰</span> Deposit Money</a>
      <a href="withdraw.php" class="nav-link"><span class="icon">💵</span> Withdraw Money</a>
      <a href="transactions.php" class="nav-link"><span class="icon">📋</span> Transactions</a>
      <a href="refunds.php" class="nav-link"><span class="icon">🔄</span> Refund Cases</a>
      <?php endif; ?>
      <div class="nav-section-title">Account</div>
      <a href="change_password.php" class="nav-link active"><span class="icon">🔐</span> Change Password</a>
      <a href="notifications.php" class="nav-link"><span class="icon">🔔</span> Notifications</a>
    </nav>
    <div class="sidebar-footer"><a href="php/auth.php?action=logout" class="nav-link"><span class="icon">🚪</span> Logout</a></div>
  </aside>

  <div class="main-content">
    <div class="topbar"><div class="topbar-title">🔐 Change Password</div></div>
    <div class="page-content">
      <div id="toast-container"></div>
      <div class="pwd-card">

        <!-- Profile card -->
        <div class="data-card" style="margin-bottom:22px">
          <div style="padding:22px;display:flex;align-items:center;gap:16px">
            <div style="width:54px;height:54px;border-radius:14px;background:<?= $isAdmin?'linear-gradient(135deg,#ff6b35,#ff4444)':'var(--grad)' ?>;display:flex;align-items:center;justify-content:center;font-size:22px;font-weight:700;color:#000;flex-shrink:0"><?= strtoupper(substr($user['full_name'],0,1)) ?></div>
            <div>
              <div style="font-size:17px;font-weight:700"><?= htmlspecialchars($user['full_name']) ?></div>
              <div style="font-size:13px;color:var(--muted);margin-top:2px"><?= htmlspecialchars($user['email']) ?></div>
              <div style="margin-top:6px"><span class="badge badge-<?= $user['role']==='customer'?'completed':'flagged' ?>"><?= ucfirst(str_replace('_',' ',$user['role'])) ?></span></div>
            </div>
          </div>
        </div>

        <!-- Security tips -->
        <div class="security-tip">
          <strong style="color:var(--accent)">🔒 Password Security Tips</strong><br>
          ✅ Use at least 8 characters &nbsp;|&nbsp; ✅ Mix uppercase, lowercase, numbers &amp; symbols<br>
          ✅ Never reuse passwords &nbsp;|&nbsp; ❌ Never share your password with anyone
        </div>

        <!-- Change Password Form -->
        <div class="data-card">
          <div class="data-card-header"><div class="data-card-title">🔑 Update Your Password</div></div>
          <div style="padding:26px">
            <div id="change-alert"></div>
            <div class="form-group">
              <label class="form-label">Current Password</label>
              <div class="input-wrap">
                <input type="password" class="form-input" id="cur-pwd" placeholder="Enter your current password">
                <button class="eye-btn" onclick="tog('cur-pwd',this)" type="button">👁️</button>
              </div>
            </div>
            <div style="height:1px;background:var(--border);margin:20px 0"></div>
            <div class="form-group">
              <label class="form-label">New Password</label>
              <div class="input-wrap">
                <input type="password" class="form-input" id="new-pwd" placeholder="Minimum 6 characters" oninput="chkStr(this.value);chkMatch()">
                <button class="eye-btn" onclick="tog('new-pwd',this)" type="button">👁️</button>
              </div>
              <div class="strength-bar"><div class="strength-fill" id="sfill"></div></div>
              <div class="strength-label" id="slabel"></div>
            </div>
            <div class="form-group">
              <label class="form-label">Confirm New Password</label>
              <div class="input-wrap">
                <input type="password" class="form-input" id="conf-pwd" placeholder="Re-enter new password" oninput="chkMatch()">
                <button class="eye-btn" onclick="tog('conf-pwd',this)" type="button">👁️</button>
              </div>
              <div id="match-lbl" style="font-size:12px;margin-top:5px"></div>
            </div>
            <button class="btn btn-primary" onclick="chgPwd()" id="change-btn" style="width:100%;padding:14px;font-size:15px;margin-top:8px">🔐 Update Password</button>
            <div style="text-align:center;margin-top:16px;font-size:13px;color:var(--muted)">
              Forgot your current password? <a href="forgot_password.php" style="color:var(--accent)">Reset via email →</a>
            </div>
          </div>
        </div>

        <?php if($isAdmin): ?>
        <!-- Admin Reset -->
        <div class="data-card" style="margin-top:24px">
          <div class="data-card-header"><div class="data-card-title">⚙️ Admin — Reset Any User's Password</div></div>
          <div style="padding:26px">
            <div style="background:rgba(255,107,53,0.08);border:1px solid rgba(255,107,53,0.2);border-radius:10px;padding:12px 14px;margin-bottom:20px;font-size:13px;color:var(--accent2)">
              ⚠️ Use this only when a customer contacts support and cannot access their account. The user will be notified immediately.
            </div>
            <div id="admin-alert"></div>
            <div class="form-group">
              <label class="form-label">User ID</label>
              <input type="number" class="form-input" id="admin-uid" placeholder="Enter the user ID e.g. 2">
            </div>
            <div class="form-group">
              <label class="form-label">New Temporary Password</label>
              <div class="input-wrap">
                <input type="password" class="form-input" id="admin-newpwd" placeholder="Set a temporary password">
                <button class="eye-btn" onclick="tog('admin-newpwd',this)" type="button">👁️</button>
              </div>
            </div>
            <button class="btn btn-secondary" onclick="admReset()" id="admin-btn" style="width:100%">🔄 Reset User Password</button>
          </div>
        </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<script>
function toast(msg,type='success'){const t=document.createElement('div');t.className='toast toast-'+type;t.textContent=msg;document.getElementById('toast-container').appendChild(t);setTimeout(()=>t.remove(),5000);}
function tog(id,btn){const el=document.getElementById(id);el.type=el.type==='password'?'text':'password';btn.textContent=el.type==='password'?'👁️':'🙈';}
function chkStr(pwd){const f=document.getElementById('sfill'),l=document.getElementById('slabel');let s=0;if(pwd.length>=6)s++;if(pwd.length>=10)s++;if(/[A-Z]/.test(pwd))s++;if(/[0-9]/.test(pwd))s++;if(/[^A-Za-z0-9]/.test(pwd))s++;const m=[{w:'0%',b:'transparent',t:''},{w:'20%',b:'var(--danger)',t:'Very weak'},{w:'40%',b:'#FF7043',t:'Weak'},{w:'60%',b:'var(--warning)',t:'Fair'},{w:'80%',b:'#66BB6A',t:'Strong'},{w:'100%',b:'var(--success)',t:'Very strong 💪'}][Math.min(s,5)];f.style.width=m.w;f.style.background=m.b;l.textContent=m.t;l.style.color=m.b;}
function chkMatch(){const p=document.getElementById('new-pwd').value,c=document.getElementById('conf-pwd').value,l=document.getElementById('match-lbl');if(!c){l.textContent='';return;}l.innerHTML=p===c?'<span style="color:var(--success)">✅ Passwords match</span>':'<span style="color:var(--danger)">❌ Passwords do not match</span>';}

async function chgPwd(){
  const ae=document.getElementById('change-alert'),btn=document.getElementById('change-btn');
  const cur=document.getElementById('cur-pwd').value,nw=document.getElementById('new-pwd').value,cf=document.getElementById('conf-pwd').value;
  ae.innerHTML='';
  if(!cur||!nw||!cf){ae.innerHTML='<div class="alert alert-error">⚠️ All three fields are required.</div>';return;}
  if(nw.length<6){ae.innerHTML='<div class="alert alert-error">⚠️ New password must be at least 6 characters.</div>';return;}
  if(nw!==cf){ae.innerHTML='<div class="alert alert-error">⚠️ New passwords do not match.</div>';return;}
  btn.innerHTML='<div class="spinner" style="border-top-color:var(--bg)"></div>';btn.disabled=true;
  const b=new FormData();b.append('action','change_password');b.append('current_password',cur);b.append('new_password',nw);b.append('confirm_password',cf);
  const j=await(await fetch('php/password.php',{method:'POST',body:b})).json();
  btn.innerHTML='🔐 Update Password';btn.disabled=false;
  if(j.success){ae.innerHTML='<div class="alert alert-success">✅ '+j.message+'</div>';document.getElementById('cur-pwd').value=document.getElementById('new-pwd').value=document.getElementById('conf-pwd').value='';document.getElementById('sfill').style.width='0';document.getElementById('slabel').textContent='';document.getElementById('match-lbl').textContent='';toast('Password updated!','success');}
  else ae.innerHTML='<div class="alert alert-error">⚠️ '+j.message+'</div>';
}

async function admReset(){
  const ae=document.getElementById('admin-alert'),btn=document.getElementById('admin-btn');
  const uid=document.getElementById('admin-uid').value,pwd=document.getElementById('admin-newpwd').value;
  ae.innerHTML='';
  if(!uid||!pwd||pwd.length<6){ae.innerHTML='<div class="alert alert-error">⚠️ User ID and password (min 6 chars) required.</div>';return;}
  if(!confirm('Reset password for User ID '+uid+'? They will be notified.'))return;
  btn.innerHTML='<div class="spinner"></div>';btn.disabled=true;
  const b=new FormData();b.append('action','admin_reset_user');b.append('target_user_id',uid);b.append('new_password',pwd);
  const j=await(await fetch('php/password.php',{method:'POST',body:b})).json();
  btn.innerHTML='🔄 Reset User Password';btn.disabled=false;
  if(j.success){ae.innerHTML='<div class="alert alert-success">✅ '+j.message+'</div>';document.getElementById('admin-uid').value=document.getElementById('admin-newpwd').value='';toast(j.message,'success');}
  else ae.innerHTML='<div class="alert alert-error">⚠️ '+j.message+'</div>';
}
</script>
<script src="js/realtime.js"></script>
</body>
</html>
