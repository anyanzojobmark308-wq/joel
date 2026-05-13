<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Reset Password – FraudGuard</title>
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@300;400;500;600;700&family=Syne:wght@700;800&display=swap" rel="stylesheet">
<style>
:root {
  --bg:      #0a0e1a;
  --surface: #111827;
  --surface2:#1a2332;
  --border:  #1f2d42;
  --accent:  #00d4ff;
  --danger:  #ff4444;
  --success: #00e676;
  --warning: #ffb300;
  --text:    #e8eaf0;
  --muted:   #6b7fa3;
  --white:   #ffffff;
  --grad:    linear-gradient(135deg,#00d4ff 0%,#0066ff 100%);
}
* { margin:0; padding:0; box-sizing:border-box; }
body {
  font-family: 'Space Grotesk', sans-serif;
  background: var(--bg);
  color: var(--text);
  min-height: 100vh;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 20px;
}
body::before {
  content: '';
  position: fixed;
  width: 600px; height: 600px;
  background: radial-gradient(circle, rgba(0,212,255,0.06) 0%, transparent 70%);
  top: -100px; left: -100px;
  pointer-events: none;
}

.card {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: 20px;
  padding: 40px;
  width: 100%;
  max-width: 460px;
  position: relative;
  overflow: hidden;
}
.card::before {
  content: '';
  position: absolute;
  top: 0; left: 0; right: 0; height: 3px;
  background: var(--grad);
}

.brand {
  display: flex; align-items: center; gap: 12px;
  margin-bottom: 32px;
}
.brand-icon {
  width: 44px; height: 44px;
  background: var(--grad);
  border-radius: 12px;
  display: flex; align-items: center; justify-content: center;
  font-size: 20px;
}
.brand-name {
  font-family: 'Syne', sans-serif;
  font-size: 22px; font-weight: 800;
}
.brand-name span { color: var(--accent); }

/* ── Step indicator ── */
.steps {
  display: flex; gap: 8px; margin-bottom: 32px;
  align-items: center;
}
.step {
  flex: 1; height: 4px; border-radius: 2px;
  background: var(--border);
  transition: background .4s;
}
.step.done   { background: var(--success); }
.step.active { background: var(--accent); }

.step-label {
  font-size: 12px; color: var(--muted);
  text-align: center; margin-bottom: 20px;
  text-transform: uppercase; letter-spacing: 0.5px;
}

/* ── Panels ── */
.panel { display: none; }
.panel.active { display: block; }

.panel-title { font-size: 22px; font-weight: 700; margin-bottom: 6px; }
.panel-sub   { font-size: 14px; color: var(--muted); margin-bottom: 26px; line-height: 1.6; }

/* ── Form ── */
.form-group { margin-bottom: 18px; }
.form-label {
  display: block; font-size: 12px; font-weight: 600;
  color: var(--muted); margin-bottom: 8px;
  text-transform: uppercase; letter-spacing: 0.5px;
}
.form-input {
  width: 100%; padding: 13px 16px;
  background: var(--surface2);
  border: 1px solid var(--border);
  border-radius: 10px;
  color: var(--text);
  font-family: 'Space Grotesk', sans-serif;
  font-size: 15px;
  transition: border-color .2s;
}
.form-input:focus { outline: none; border-color: var(--accent); }

/* ── Code input ── */
.code-inputs {
  display: flex; gap: 10px; justify-content: center; margin-bottom: 8px;
}
.code-digit {
  width: 52px; height: 64px;
  background: var(--surface2);
  border: 2px solid var(--border);
  border-radius: 12px;
  text-align: center;
  font-family: 'Syne', sans-serif;
  font-size: 28px; font-weight: 800;
  color: var(--accent);
  caret-color: var(--accent);
  transition: border-color .2s;
}
.code-digit:focus { outline: none; border-color: var(--accent); background: rgba(0,212,255,0.06); }

/* ── Password strength ── */
.strength-bar {
  height: 4px; border-radius: 2px;
  background: var(--border);
  margin-top: 8px; overflow: hidden;
}
.strength-fill {
  height: 100%; border-radius: 2px;
  width: 0%; transition: width .3s, background .3s;
}
.strength-label {
  font-size: 12px; margin-top: 5px; color: var(--muted);
}

/* ── Buttons ── */
.btn-primary {
  width: 100%; padding: 14px;
  background: var(--grad);
  border: none; border-radius: 10px;
  color: #000; font-family: 'Space Grotesk', sans-serif;
  font-size: 15px; font-weight: 700;
  cursor: pointer; transition: opacity .2s;
  margin-top: 8px;
  display: flex; align-items: center; justify-content: center; gap: 8px;
}
.btn-primary:hover    { opacity: 0.88; }
.btn-primary:disabled { opacity: 0.5; cursor: not-allowed; }
.btn-link {
  background: none; border: none;
  color: var(--accent); font-family: 'Space Grotesk', sans-serif;
  font-size: 13px; cursor: pointer; text-decoration: underline;
}

/* ── Alert ── */
.alert {
  padding: 12px 16px; border-radius: 8px;
  font-size: 14px; margin-bottom: 16px;
  line-height: 1.5;
}
.alert-error   { background:rgba(255,68,68,0.12); border:1px solid rgba(255,68,68,0.3); color:#ff8a80; }
.alert-success { background:rgba(0,230,118,0.12); border:1px solid rgba(0,230,118,0.3); color:#69f0ae; }
.alert-info    { background:rgba(0,212,255,0.10); border:1px solid rgba(0,212,255,0.2); color:#80d8ff; }
.alert-warning { background:rgba(255,179,0,0.10); border:1px solid rgba(255,179,0,0.3); color:#ffe082; }

/* ── Demo code box ── */
.demo-box {
  background: rgba(255,179,0,0.08);
  border: 1px solid rgba(255,179,0,0.25);
  border-radius: 10px; padding: 14px 16px;
  margin-bottom: 16px; display: none;
}
.demo-box.show { display: block; }
.demo-code {
  font-family: monospace; font-size: 32px; font-weight: 700;
  color: var(--warning); letter-spacing: 8px;
  text-align: center; margin-top: 6px;
}

/* ── Success screen ── */
.success-icon {
  width: 72px; height: 72px;
  background: rgba(0,230,118,0.15);
  border-radius: 50%;
  display: flex; align-items: center; justify-content: center;
  font-size: 32px; margin: 0 auto 20px;
}
.spinner {
  width: 18px; height: 18px;
  border: 2px solid rgba(0,0,0,0.3);
  border-top-color: #000;
  border-radius: 50%;
  animation: spin .6s linear infinite;
}
@keyframes spin { to { transform: rotate(360deg); } }

/* ── Timer ── */
.timer { font-size: 13px; color: var(--muted); text-align: center; margin-top: 10px; }
.timer span { color: var(--accent); font-weight: 700; }

/* ── Eye toggle ── */
.input-wrap { position: relative; }
.eye-btn {
  position: absolute; right: 14px; top: 50%;
  transform: translateY(-50%);
  background: none; border: none;
  color: var(--muted); cursor: pointer; font-size: 18px;
  padding: 0; line-height: 1;
}

/* ── Back link ── */
.back-link {
  display: flex; align-items: center; gap: 6px;
  color: var(--muted); font-size: 13px; text-decoration: none;
  margin-top: 20px; justify-content: center;
  transition: color .2s;
}
.back-link:hover { color: var(--accent); }
</style>
</head>
<body data-role="<?=$user['role']?>">

<div class="card">

  <!-- Brand -->
  <div class="brand">
    <div class="brand-icon">🛡️</div>
    <div class="brand-name">Fraud<span>Guard</span></div>
  </div>

  <!-- Step bar -->
  <div class="steps">
    <div class="step active" id="s1"></div>
    <div class="step"        id="s2"></div>
    <div class="step"        id="s3"></div>
  </div>
  <div class="step-label" id="step-label">Step 1 of 3 — Enter your email</div>

  <!-- ══ PANEL 1: Enter Email ══════════════════════════════ -->
  <div class="panel active" id="panel1">
    <div class="panel-title">Forgot Password?</div>
    <div class="panel-sub">No worries! Enter the Gmail you used to register and we will send a 6-digit verification code to it.</div>

    <div id="alert1"></div>
    <div class="demo-box" id="demo-box1">
      <div style="font-size:12px;color:var(--warning);font-weight:600;text-transform:uppercase;letter-spacing:0.5px">
        📧 Demo Mode — Email code (copy this):
      </div>
      <div class="demo-code" id="demo-code1">——</div>
      <div style="font-size:11px;color:var(--muted);text-align:center;margin-top:6px">
        In production, this code goes to the user's Gmail only.
      </div>
    </div>

    <div class="form-group">
      <label class="form-label">Your Gmail Address</label>
      <input type="email" class="form-input" id="fp-email"
        placeholder="you@gmail.com"
        onkeydown="if(event.key==='Enter') sendCode()">
    </div>

    <button class="btn-primary" onclick="sendCode()" id="btn-send">
      Send Verification Code →
    </button>

    <a href="index.php" class="back-link">← Back to Login</a>
  </div>

  <!-- ══ PANEL 2: Enter Code ═══════════════════════════════ -->
  <div class="panel" id="panel2">
    <div class="panel-title">Enter Verification Code</div>
    <div class="panel-sub">A 6-digit code was sent to <strong id="show-email" style="color:var(--accent)"></strong>. Enter it below. It expires in 15 minutes.</div>

    <div id="alert2"></div>

    <div class="code-inputs">
      <input class="code-digit" id="d1" maxlength="1" type="text" inputmode="numeric" oninput="moveNext(this,'d2')" onkeydown="movePrev(event,'d1','')">
      <input class="code-digit" id="d2" maxlength="1" type="text" inputmode="numeric" oninput="moveNext(this,'d3')" onkeydown="movePrev(event,'d2','d1')">
      <input class="code-digit" id="d3" maxlength="1" type="text" inputmode="numeric" oninput="moveNext(this,'d4')" onkeydown="movePrev(event,'d3','d2')">
      <input class="code-digit" id="d4" maxlength="1" type="text" inputmode="numeric" oninput="moveNext(this,'d5')" onkeydown="movePrev(event,'d4','d3')">
      <input class="code-digit" id="d5" maxlength="1" type="text" inputmode="numeric" oninput="moveNext(this,'d6')" onkeydown="movePrev(event,'d5','d4')">
      <input class="code-digit" id="d6" maxlength="1" type="text" inputmode="numeric" oninput="checkAutoSubmit()" onkeydown="movePrev(event,'d6','d5')">
    </div>

    <div class="timer">Code expires in: <span id="countdown">15:00</span></div>

    <button class="btn-primary" onclick="verifyCode()" id="btn-verify" style="margin-top:20px">
      Verify Code →
    </button>

    <div style="text-align:center;margin-top:16px;font-size:13px;color:var(--muted)">
      Didn't receive the code?
      <button class="btn-link" onclick="resendCode()" id="btn-resend">Resend</button>
    </div>
    <a href="index.php" class="back-link">← Back to Login</a>
  </div>

  <!-- ══ PANEL 3: New Password ════════════════════════════ -->
  <div class="panel" id="panel3">
    <div class="panel-title">Create New Password</div>
    <div class="panel-sub">Code verified! Now create a strong new password for your account.</div>

    <div id="alert3"></div>

    <div class="form-group">
      <label class="form-label">New Password</label>
      <div class="input-wrap">
        <input type="password" class="form-input" id="new-pwd"
          placeholder="Minimum 6 characters"
          oninput="checkStrength(this.value)">
        <button class="eye-btn" onclick="toggleEye('new-pwd',this)" type="button">👁️</button>
      </div>
      <div class="strength-bar"><div class="strength-fill" id="strength-fill"></div></div>
      <div class="strength-label" id="strength-label"></div>
    </div>

    <div class="form-group">
      <label class="form-label">Confirm New Password</label>
      <div class="input-wrap">
        <input type="password" class="form-input" id="confirm-pwd"
          placeholder="Re-enter new password"
          oninput="checkMatch()">
        <button class="eye-btn" onclick="toggleEye('confirm-pwd',this)" type="button">👁️</button>
      </div>
      <div id="match-label" style="font-size:12px;margin-top:5px"></div>
    </div>

    <button class="btn-primary" onclick="resetPassword()" id="btn-reset">
      Reset Password →
    </button>
    <a href="index.php" class="back-link">← Back to Login</a>
  </div>

  <!-- ══ PANEL 4: Success ══════════════════════════════════ -->
  <div class="panel" id="panel4">
    <div class="success-icon">✅</div>
    <div style="text-align:center">
      <div class="panel-title" style="text-align:center">Password Reset!</div>
      <div class="panel-sub"  style="text-align:center">
        Your password has been reset successfully.<br>
        A confirmation has been sent to your email.<br>
        Redirecting you to login in <span id="redirect-count" style="color:var(--accent);font-weight:700">5</span>s…
      </div>
      <a href="index.php" class="btn-primary" style="text-decoration:none;display:inline-flex;margin-top:16px;width:auto;padding:12px 32px">
        Login Now →
      </a>
    </div>
  </div>

</div>

<script>
// ── State ─────────────────────────────────────────────────
let userEmail  = '';
let resetKey   = '';
let timerInterval = null;
let secondsLeft = 900; // 15 min

// ── Step bar ──────────────────────────────────────────────
function setStep(n) {
  const labels = ['', 'Step 1 of 3 — Enter your email', 'Step 2 of 3 — Verify your code', 'Step 3 of 3 — Create new password'];
  document.getElementById('step-label').textContent = labels[n] || '';
  [1,2,3].forEach(i => {
    const el = document.getElementById('s'+i);
    el.className = 'step' + (i < n ? ' done' : i === n ? ' active' : '');
  });
}

function showPanel(id) {
  document.querySelectorAll('.panel').forEach(p => p.classList.remove('active'));
  document.getElementById('panel'+id).classList.add('active');
}

// ── Spinner helper ────────────────────────────────────────
function setLoading(btnId, loading, label = '') {
  const btn = document.getElementById(btnId);
  if (!btn) return;
  btn.disabled = loading;
  btn.innerHTML = loading
    ? '<div class="spinner"></div>'
    : label;
}

// ── Panel 1: Send Code ────────────────────────────────────
async function sendCode() {
  const email   = document.getElementById('fp-email').value.trim();
  const alertEl = document.getElementById('alert1');
  alertEl.innerHTML = '';
  document.getElementById('demo-box1').classList.remove('show');

  if (!email || !email.includes('@')) {
    alertEl.innerHTML = '<div class="alert alert-error">⚠️ Please enter a valid email address.</div>';
    return;
  }

  setLoading('btn-send', true);

  const body = new FormData();
  body.append('action', 'forgot_password');
  body.append('email',  email);

  const res  = await fetch('php/password.php', { method:'POST', body });
  const json = await res.json();

  setLoading('btn-send', false, 'Send Verification Code →');

  if (json.success) {
    userEmail = email;
    alertEl.innerHTML = `<div class="alert alert-success">✅ ${json.message}</div>`;

    // Demo mode: show the code on screen
    if (json.demo_code) {
      document.getElementById('demo-code1').textContent = json.demo_code;
      document.getElementById('demo-box1').classList.add('show');
    }

    setTimeout(() => {
      document.getElementById('show-email').textContent = email;
      showPanel(2);
      setStep(2);
      startTimer();
      document.getElementById('d1').focus();
    }, 1500);
  } else {
    alertEl.innerHTML = `<div class="alert alert-error">⚠️ ${json.message}</div>`;
  }
}

// ── Panel 2: Code inputs ──────────────────────────────────
function moveNext(el, nextId) {
  el.value = el.value.replace(/[^0-9]/g, '');
  if (el.value && nextId) document.getElementById(nextId)?.focus();
}
function movePrev(e, curId, prevId) {
  if (e.key === 'Backspace' && !document.getElementById(curId).value && prevId) {
    document.getElementById(prevId).focus();
  }
}
function getCode() {
  return ['d1','d2','d3','d4','d5','d6'].map(id => document.getElementById(id).value).join('');
}
function checkAutoSubmit() {
  if (getCode().length === 6) setTimeout(verifyCode, 300);
}

// ── Countdown timer ───────────────────────────────────────
function startTimer() {
  secondsLeft = 900;
  clearInterval(timerInterval);
  timerInterval = setInterval(() => {
    secondsLeft--;
    const m = String(Math.floor(secondsLeft / 60)).padStart(2,'0');
    const s = String(secondsLeft % 60).padStart(2,'0');
    document.getElementById('countdown').textContent = `${m}:${s}`;
    if (secondsLeft <= 0) {
      clearInterval(timerInterval);
      document.getElementById('countdown').textContent = 'Expired';
      document.getElementById('alert2').innerHTML =
        '<div class="alert alert-warning">⏰ Code expired. Please request a new one.</div>';
    }
  }, 1000);
}

async function resendCode() {
  document.getElementById('btn-resend').disabled = true;
  document.getElementById('fp-email').value = userEmail;
  await sendCode();
  setTimeout(() => { document.getElementById('btn-resend').disabled = false; }, 30000);
}

// ── Panel 2: Verify Code ──────────────────────────────────
async function verifyCode() {
  const code    = getCode();
  const alertEl = document.getElementById('alert2');
  alertEl.innerHTML = '';

  if (code.length < 6) {
    alertEl.innerHTML = '<div class="alert alert-error">⚠️ Please enter all 6 digits of the verification code.</div>';
    return;
  }

  setLoading('btn-verify', true);

  const body = new FormData();
  body.append('action', 'verify_code');
  body.append('email',  userEmail);
  body.append('code',   code);

  const res  = await fetch('php/password.php', { method:'POST', body });
  const json = await res.json();

  setLoading('btn-verify', false, 'Verify Code →');

  if (json.success) {
    resetKey = json.reset_key;
    clearInterval(timerInterval);

    // Highlight digits green
    document.querySelectorAll('.code-digit').forEach(d => {
      d.style.borderColor = 'var(--success)';
      d.style.color       = 'var(--success)';
    });

    alertEl.innerHTML = '<div class="alert alert-success">✅ Code verified!</div>';
    setTimeout(() => { showPanel(3); setStep(3); document.getElementById('new-pwd').focus(); }, 1000);
  } else {
    alertEl.innerHTML = `<div class="alert alert-error">⚠️ ${json.message}</div>`;
    // Shake animation
    document.querySelectorAll('.code-digit').forEach(d => {
      d.style.borderColor = 'var(--danger)';
      d.value = '';
    });
    document.getElementById('d1').focus();
    setTimeout(() => {
      document.querySelectorAll('.code-digit').forEach(d => d.style.borderColor = '');
    }, 1500);
  }
}

// ── Panel 3: Password Strength ────────────────────────────
function checkStrength(pwd) {
  const fill  = document.getElementById('strength-fill');
  const label = document.getElementById('strength-label');
  let score = 0;
  if (pwd.length >= 6)  score++;
  if (pwd.length >= 10) score++;
  if (/[A-Z]/.test(pwd)) score++;
  if (/[0-9]/.test(pwd)) score++;
  if (/[^A-Za-z0-9]/.test(pwd)) score++;

  const map = [
    { w:'0%',   bg:'var(--border)', lbl:'' },
    { w:'20%',  bg:'var(--danger)', lbl:'Very weak' },
    { w:'40%',  bg:' #FF7043',      lbl:'Weak' },
    { w:'60%',  bg:'var(--warning)',lbl:'Fair' },
    { w:'80%',  bg:'#66BB6A',       lbl:'Strong' },
    { w:'100%', bg:'var(--success)',lbl:'Very strong 💪' },
  ];
  const m = map[Math.min(score, 5)];
  fill.style.width      = m.w;
  fill.style.background = m.bg;
  label.textContent     = m.lbl;
  label.style.color     = m.bg;
}

function checkMatch() {
  const pwd  = document.getElementById('new-pwd').value;
  const conf = document.getElementById('confirm-pwd').value;
  const lbl  = document.getElementById('match-label');
  if (!conf) { lbl.textContent = ''; return; }
  if (pwd === conf) {
    lbl.innerHTML = '<span style="color:var(--success)">✅ Passwords match</span>';
  } else {
    lbl.innerHTML = '<span style="color:var(--danger)">❌ Passwords do not match</span>';
  }
}

function toggleEye(inputId, btn) {
  const inp = document.getElementById(inputId);
  if (inp.type === 'password') { inp.type = 'text'; btn.textContent = '🙈'; }
  else                         { inp.type = 'password'; btn.textContent = '👁️'; }
}

// ── Panel 3: Reset Password ───────────────────────────────
async function resetPassword() {
  const newPwd  = document.getElementById('new-pwd').value;
  const confPwd = document.getElementById('confirm-pwd').value;
  const alertEl = document.getElementById('alert3');
  alertEl.innerHTML = '';

  if (newPwd.length < 6) {
    alertEl.innerHTML = '<div class="alert alert-error">⚠️ Password must be at least 6 characters.</div>';
    return;
  }
  if (newPwd !== confPwd) {
    alertEl.innerHTML = '<div class="alert alert-error">⚠️ Passwords do not match.</div>';
    return;
  }

  setLoading('btn-reset', true);

  const body = new FormData();
  body.append('action',           'reset_password');
  body.append('email',            userEmail);
  body.append('reset_key',        resetKey);
  body.append('new_password',     newPwd);
  body.append('confirm_password', confPwd);

  const res  = await fetch('php/password.php', { method:'POST', body });
  const json = await res.json();

  setLoading('btn-reset', false, 'Reset Password →');

  if (json.success) {
    showPanel(4);
    let n = 5;
    const el = document.getElementById('redirect-count');
    const t  = setInterval(() => {
      n--;
      el.textContent = n;
      if (n <= 0) { clearInterval(t); window.location.href = 'index.php'; }
    }, 1000);
  } else {
    alertEl.innerHTML = `<div class="alert alert-error">⚠️ ${json.message}</div>`;
  }
}
</script>
<script src="js/realtime.js"></script>
</body>
</html>
