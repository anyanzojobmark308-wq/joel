// ============================================================
//  FraudGuard – Real-Time Notification Client (realtime.js)
//  Include on every page: <script src="js/realtime.js"></script>
// ============================================================

(function () {
  'use strict';

  // ── Config ───────────────────────────────────────────────
  const STREAM_URL     = 'php/stream.php';
  const RECONNECT_DELAY = 3000;  // 3s before reconnecting
  const MAX_TOASTS      = 5;     // max toasts on screen at once
  const TOAST_DURATION  = 7000;  // 7s before auto-dismiss

  // ── State ────────────────────────────────────────────────
  let eventSource   = null;
  let reconnectTimer= null;
  let unreadCount   = 0;
  let toastQueue    = [];
  let isConnected   = false;

  // ── DOM setup ─────────────────────────────────────────────
  function injectStyles() {
    if (document.getElementById('rt-styles')) return;
    const s = document.createElement('style');
    s.id = 'rt-styles';
    s.textContent = `
      /* ── Toast container ── */
      #rt-toasts {
        position: fixed; bottom: 24px; right: 24px;
        z-index: 99999; display: flex; flex-direction: column-reverse;
        gap: 10px; max-width: 380px; pointer-events: none;
      }
      .rt-toast {
        background: #111827;
        border: 1px solid #1f2d42;
        border-radius: 14px;
        padding: 0;
        box-shadow: 0 8px 32px rgba(0,0,0,.5);
        overflow: hidden;
        animation: rt-slide-in .35s cubic-bezier(.34,1.56,.64,1);
        pointer-events: all;
        max-width: 380px;
        min-width: 300px;
      }
      .rt-toast.rt-hide { animation: rt-slide-out .3s ease forwards; }
      .rt-toast-inner {
        display: flex; align-items: flex-start; gap: 12px;
        padding: 14px 16px;
      }
      .rt-toast-icon {
        font-size: 22px; flex-shrink: 0; margin-top: 1px;
        width: 32px; text-align: center;
      }
      .rt-toast-body { flex: 1; min-width: 0; }
      .rt-toast-title {
        font-size: 13px; font-weight: 700;
        color: #e8eaf0; margin-bottom: 4px;
        font-family: 'Space Grotesk', sans-serif;
      }
      .rt-toast-msg {
        font-size: 12px; color: #6b7fa3; line-height: 1.5;
        font-family: 'Space Grotesk', sans-serif;
        word-break: break-word;
      }
      .rt-toast-close {
        background: none; border: none; color: #6b7fa3;
        cursor: pointer; font-size: 16px; padding: 0;
        flex-shrink: 0; margin-top: -2px; line-height: 1;
      }
      .rt-toast-close:hover { color: #e8eaf0; }
      .rt-toast-bar {
        height: 3px; width: 100%;
        animation: rt-bar var(--dur, 7s) linear forwards;
      }
      .rt-toast.success .rt-toast-bar { background: #00e676; }
      .rt-toast.warning .rt-toast-bar { background: #ffb300; }
      .rt-toast.info    .rt-toast-bar { background: #00d4ff; }
      .rt-toast.error   .rt-toast-bar { background: #ff4444; }
      .rt-toast.success { border-left: 3px solid #00e676; }
      .rt-toast.warning { border-left: 3px solid #ffb300; }
      .rt-toast.info    { border-left: 3px solid #00d4ff; }
      .rt-toast.error   { border-left: 3px solid #ff4444; }

      /* ── Bell badge ── */
      #rt-bell-badge {
        position: fixed; top: 16px; right: 20px;
        z-index: 9999; display: none;
      }
      .rt-badge-pill {
        background: #ff4444; color: #fff;
        font-size: 11px; font-weight: 800;
        padding: 3px 8px; border-radius: 20px;
        font-family: 'Space Grotesk', sans-serif;
        animation: rt-pulse 2s ease-in-out infinite;
        cursor: pointer; user-select: none;
      }

      /* ── Connection indicator ── */
      #rt-status-dot {
        position: fixed; bottom: 8px; left: 8px;
        width: 8px; height: 8px; border-radius: 50%;
        background: #ff4444; z-index: 9999;
        transition: background .5s;
        title: 'Connecting...';
      }
      #rt-status-dot.connected   { background: #00e676; }
      #rt-status-dot.connecting  { background: #ffb300; animation: rt-pulse 1s infinite; }

      /* ── Activity sidebar (admin) ── */
      #rt-activity-sidebar {
        position: fixed; right: 0; top: 64px; bottom: 0;
        width: 320px; background: #111827;
        border-left: 1px solid #1f2d42;
        z-index: 9990; transform: translateX(100%);
        transition: transform .3s cubic-bezier(.4,0,.2,1);
        display: flex; flex-direction: column;
        overflow: hidden;
      }
      #rt-activity-sidebar.open { transform: translateX(0); }
      #rt-activity-header {
        padding: 16px 18px;
        border-bottom: 1px solid #1f2d42;
        display: flex; align-items: center; justify-content: space-between;
        flex-shrink: 0;
      }
      #rt-activity-title {
        font-size: 15px; font-weight: 700;
        color: #e8eaf0; font-family: 'Space Grotesk', sans-serif;
      }
      #rt-activity-close {
        background: none; border: none; color: #6b7fa3;
        cursor: pointer; font-size: 20px;
      }
      #rt-activity-list {
        flex: 1; overflow-y: auto; padding: 8px 0;
      }
      .rt-activity-item {
        padding: 12px 16px;
        border-bottom: 1px solid rgba(31,45,66,.5);
        display: flex; gap: 12px; align-items: flex-start;
        animation: rt-fade-in .3s ease;
      }
      .rt-activity-item:hover { background: rgba(255,255,255,.02); }
      .rt-act-icon { font-size: 20px; flex-shrink: 0; margin-top: 1px; }
      .rt-act-title { font-size: 13px; font-weight: 600; color: #e8eaf0; font-family: 'Space Grotesk', sans-serif; }
      .rt-act-desc  { font-size: 11px; color: #6b7fa3; margin-top: 3px; line-height: 1.4; font-family: 'Space Grotesk', sans-serif; }
      .rt-act-time  { font-size: 10px; color: #404e63; margin-top: 4px; font-family: 'Space Grotesk', sans-serif; }

      /* ── Live toggle button ── */
      #rt-feed-btn {
        position: fixed; bottom: 24px; left: 24px;
        background: #1F4E79; color: #fff;
        border: none; border-radius: 50%;
        width: 48px; height: 48px;
        font-size: 20px; cursor: pointer;
        z-index: 9998; box-shadow: 0 4px 20px rgba(0,0,0,.4);
        display: none; align-items: center; justify-content: center;
        transition: background .2s;
      }
      #rt-feed-btn:hover { background: #2E75B6; }
      #rt-feed-btn .rt-feed-count {
        position: absolute; top: -4px; right: -4px;
        background: #ff4444; color: #fff;
        font-size: 10px; font-weight: 800;
        width: 18px; height: 18px; border-radius: 50%;
        display: flex; align-items: center; justify-content: center;
        font-family: 'Space Grotesk', sans-serif;
      }

      /* ── Keyframes ── */
      @keyframes rt-slide-in  { from{transform:translateX(110%);opacity:0} to{transform:none;opacity:1} }
      @keyframes rt-slide-out { from{transform:none;opacity:1} to{transform:translateX(110%);opacity:0} }
      @keyframes rt-fade-in   { from{opacity:0;transform:translateY(-6px)} to{opacity:1;transform:none} }
      @keyframes rt-pulse     { 0%,100%{opacity:1} 50%{opacity:.5} }
      @keyframes rt-bar       { from{width:100%} to{width:0%} }
    `;
    document.head.appendChild(s);
  }

  function createDOM() {
    // Toast container
    if (!document.getElementById('rt-toasts')) {
      const d = document.createElement('div');
      d.id = 'rt-toasts';
      document.body.appendChild(d);
    }
    // Status dot
    if (!document.getElementById('rt-status-dot')) {
      const dot = document.createElement('div');
      dot.id = 'rt-status-dot';
      dot.title = 'Real-time: connecting...';
      document.body.appendChild(dot);
    }
    // Admin: activity sidebar + toggle button
    if (document.body.dataset.role === 'admin' || document.body.dataset.role === 'fraud_officer') {
      if (!document.getElementById('rt-activity-sidebar')) {
        const sidebar = document.createElement('div');
        sidebar.id = 'rt-activity-sidebar';
        sidebar.innerHTML = `
          <div id="rt-activity-header">
            <div id="rt-activity-title">🔴 Live Activity Feed</div>
            <button id="rt-activity-close" onclick="window.rtCloseActivity()">×</button>
          </div>
          <div id="rt-activity-list">
            <div style="text-align:center;padding:40px 20px;color:#6b7fa3;font-size:13px;font-family:'Space Grotesk',sans-serif">
              ⏳ Waiting for live events...
            </div>
          </div>
        `;
        document.body.appendChild(sidebar);

        const btn = document.createElement('button');
        btn.id = 'rt-feed-btn';
        btn.innerHTML = '📡<span class="rt-feed-count" id="rt-feed-count" style="display:none">0</span>';
        btn.style.display = 'flex';
        btn.title = 'Live Activity Feed';
        btn.onclick = () => window.rtToggleActivity();
        document.body.appendChild(btn);
      }
    }
  }

  // ── Toast display ─────────────────────────────────────────
  function showToast(title, message, type = 'info', icon = '🔔', actionUrl = '', duration = TOAST_DURATION) {
    const container = document.getElementById('rt-toasts');
    if (!container) return;

    // Limit toasts
    const existing = container.querySelectorAll('.rt-toast');
    if (existing.length >= MAX_TOASTS) {
      existing[0].remove();
    }

    const toast = document.createElement('div');
    toast.className = `rt-toast ${type}`;
    toast.style.setProperty('--dur', duration + 'ms');
    toast.innerHTML = `
      <div class="rt-toast-inner">
        <div class="rt-toast-icon">${icon}</div>
        <div class="rt-toast-body">
          <div class="rt-toast-title">${title}</div>
          <div class="rt-toast-msg">${message}</div>
          ${actionUrl ? `<a href="${actionUrl}" style="font-size:11px;color:#00d4ff;margin-top:4px;display:inline-block;font-family:'Space Grotesk',sans-serif">View details →</a>` : ''}
        </div>
        <button class="rt-toast-close" onclick="this.closest('.rt-toast').remove()">×</button>
      </div>
      <div class="rt-toast-bar"></div>
    `;

    container.appendChild(toast);

    // Auto remove
    setTimeout(() => {
      toast.classList.add('rt-hide');
      setTimeout(() => toast.remove(), 300);
    }, duration);

    // Play sound (soft beep)
    playBeep(type);
  }

  // ── Soft audio beep ───────────────────────────────────────
  function playBeep(type) {
    try {
      const ctx  = new (window.AudioContext || window.webkitAudioContext)();
      const osc  = ctx.createOscillator();
      const gain = ctx.createGain();
      osc.connect(gain);
      gain.connect(ctx.destination);
      osc.frequency.value = type === 'success' ? 880 : type === 'warning' ? 440 : 660;
      osc.type = 'sine';
      gain.gain.setValueAtTime(0.08, ctx.currentTime);
      gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.4);
      osc.start(ctx.currentTime);
      osc.stop(ctx.currentTime + 0.4);
    } catch (e) { /* silent fail */ }
  }

  // ── Update badge counts ───────────────────────────────────
  function updateBadge(count) {
    unreadCount = count;
    // Update existing nav badges
    document.querySelectorAll('#notif-count, #notif-badge, .notif-badge').forEach(el => {
      el.textContent = count;
      el.style.display = count > 0 ? 'inline' : 'none';
    });
    document.querySelectorAll('#notif-dot, .notif-dot').forEach(el => {
      el.style.display = count > 0 ? 'block' : 'none';
    });
    // Update page title
    if (count > 0) {
      document.title = `(${count}) ${document.title.replace(/^\(\d+\) /, '')}`;
    } else {
      document.title = document.title.replace(/^\(\d+\) /, '');
    }
  }

  // ── Activity feed ─────────────────────────────────────────
  let feedCount = 0;
  function addActivityItem(icon, title, desc, time) {
    const list = document.getElementById('rt-activity-list');
    if (!list) return;
    feedCount++;

    // Remove placeholder
    const placeholder = list.querySelector('div[style*="text-align:center"]');
    if (placeholder) placeholder.remove();

    const item = document.createElement('div');
    item.className = 'rt-activity-item';
    item.innerHTML = `
      <div class="rt-act-icon">${icon}</div>
      <div>
        <div class="rt-act-title">${title}</div>
        <div class="rt-act-desc">${desc}</div>
        <div class="rt-act-time">${time || 'Just now'}</div>
      </div>
    `;
    list.insertBefore(item, list.firstChild);

    // Keep max 50 items
    const items = list.querySelectorAll('.rt-activity-item');
    if (items.length > 50) items[items.length - 1].remove();

    // Update feed count badge
    const countEl = document.getElementById('rt-feed-count');
    if (countEl) {
      countEl.textContent = feedCount;
      countEl.style.display = feedCount > 0 ? 'flex' : 'none';
    }
  }

  // ── Status dot ────────────────────────────────────────────
  function setStatus(status) {
    const dot = document.getElementById('rt-status-dot');
    if (!dot) return;
    dot.className = status;
    dot.title = status === 'connected'
      ? '🟢 Real-time: Connected'
      : status === 'connecting'
      ? '🟡 Real-time: Connecting...'
      : '🔴 Real-time: Disconnected';
  }

  // ── Event handlers ────────────────────────────────────────
  function handleEvent(type, data) {
    switch (type) {

      case 'connected':
        isConnected = true;
        setStatus('connected');
        updateBadge(data.unread_count || 0);
        break;

      case 'heartbeat':
        updateBadge(data.unread_count || 0);
        break;

      case 'notification':
        updateBadge(unreadCount + 1);
        showToast(data.title, data.message, data.type || 'info',
                  data.icon || '🔔', data.action_url || '');
        addActivityItem(data.icon || '🔔', data.title, data.message, data.created_at);
        // Refresh notification list if on that page
        if (typeof loadHistory === 'function') loadHistory();
        if (typeof loadNotifications === 'function') loadNotifications();
        break;

      case 'transaction_update':
        showToast(
          data.status === 'blocked' ? '🚫 Transfer Blocked' :
          data.status === 'flagged' ? '⚠️ Transfer Flagged' :
          data.is_receiver           ? '💰 Money Received!'  : '✅ Transfer Complete',
          data.message,
          data.status === 'blocked' ? 'warning' :
          data.status === 'flagged' ? 'warning'  : 'success',
          data.icon || '💳',
          'transactions.php',
          data.status === 'blocked' ? 10000 : 7000
        );
        addActivityItem(data.icon||'💳', `Transfer ${data.status}: UGX ${Number(data.amount).toLocaleString()}`,
                        `Ref: ${data.reference} | Score: ${data.fraud_score}/100`, data.created_at);
        if (typeof loadBalance === 'function') setTimeout(loadBalance, 500);
        if (typeof loadTransactions === 'function') setTimeout(loadTransactions, 500);
        break;

      case 'deposit_update':
        showToast(
          data.status === 'approved' ? '✅ Deposit Credited!' : '❌ Deposit Rejected',
          data.message, data.type || 'info', data.icon || '💰', 'deposit.php', 9000
        );
        if (typeof loadBalance === 'function') setTimeout(loadBalance, 500);
        if (typeof loadDeposits === 'function') setTimeout(loadDeposits, 500);
        break;

      case 'withdrawal_update':
        showToast(
          data.status === 'approved' ? '💵 Withdrawal Approved!' : '❌ Withdrawal Rejected',
          data.message, data.type || 'info', data.icon || '💵', 'withdraw.php', 9000
        );
        if (typeof loadBalance === 'function') setTimeout(loadBalance, 500);
        if (typeof loadHistory === 'function') setTimeout(loadHistory, 500);
        break;

      case 'case_update':
        showToast('📁 Refund Case Updated', data.message,
                  data.type || 'info', data.icon || '📁', 'refunds.php', 9000);
        if (typeof loadCases === 'function') setTimeout(loadCases, 500);
        break;

      // ── Admin-only events ──────────────────────────────
      case 'fraud_alert':
        showToast(
          `🚨 ${data.severity?.toUpperCase()} Fraud Alert`,
          data.message, 'error', data.icon || '🚨', 'admin_alerts.php', 12000
        );
        addActivityItem(data.icon||'🚨', `Fraud Alert: ${data.user}`,
                        `${data.message} | TXN: ${data.txn_ref}`, data.created_at);
        // Flash page title
        let titleFlash = 0;
        const orig = document.title;
        const flashT = setInterval(() => {
          document.title = titleFlash++ % 2 === 0 ? '🚨 FRAUD ALERT!' : orig;
          if (titleFlash > 10) { clearInterval(flashT); document.title = orig; }
        }, 600);
        // Update alert badge in sidebar
        const ab = document.getElementById('alert-badge');
        if (ab) ab.textContent = (parseInt(ab.textContent)||0) + 1;
        break;

      case 'admin_deposit':
        showToast('💰 New Deposit Request', data.message,
                  'info', '💰', data.action_url || 'admin_deposits.php', 10000);
        addActivityItem('💰', `Deposit Request: ${data.user}`,
                        `UGX ${Number(data.amount).toLocaleString()} via ${data.method}`);
        // Update pending count badge if visible
        if (typeof loadDeposits === 'function') setTimeout(loadDeposits, 300);
        break;

      case 'admin_withdrawal':
        showToast('💵 New Withdrawal Request', data.message,
                  'info', '💵', data.action_url || 'admin_withdrawals.php', 10000);
        addActivityItem('💵', `Withdrawal Request: ${data.user}`,
                        `UGX ${Number(data.amount).toLocaleString()} to ${data.method}: ${data.account}`);
        if (typeof loadWithdrawals === 'function') setTimeout(loadWithdrawals, 300);
        break;

      case 'admin_case':
        showToast(`📁 New Refund Case [${data.priority?.toUpperCase()}]`, data.message,
                  'warning', '📁', data.action_url || 'admin_cases.php', 10000);
        addActivityItem('📁', `Refund Case: ${data.user}`,
                        `UGX ${Number(data.amount).toLocaleString()} | Priority: ${data.priority}`);
        if (typeof loadCases === 'function') setTimeout(loadCases, 300);
        break;

      case 'activity':
        addActivityItem(data.icon||'📋', data.title, data.description || '', data.created_at);
        break;

      case 'reconnect':
        setTimeout(connect, 1000);
        break;
    }
  }

  // ── SSE connection ────────────────────────────────────────
  function connect() {
    if (eventSource) { eventSource.close(); eventSource = null; }
    setStatus('connecting');

    try {
      eventSource = new EventSource(STREAM_URL);

      // Handle named events
      const events = ['connected','heartbeat','notification','transaction_update',
                      'deposit_update','withdrawal_update','case_update',
                      'fraud_alert','admin_deposit','admin_withdrawal',
                      'admin_case','activity','reconnect'];

      events.forEach(ev => {
        eventSource.addEventListener(ev, e => {
          try { handleEvent(ev, JSON.parse(e.data)); }
          catch (err) { console.warn('RT parse error:', err); }
        });
      });

      eventSource.onerror = () => {
        isConnected = false;
        setStatus('connecting');
        if (eventSource) { eventSource.close(); eventSource = null; }
        clearTimeout(reconnectTimer);
        reconnectTimer = setTimeout(connect, RECONNECT_DELAY);
      };

    } catch (e) {
      console.warn('SSE not supported, falling back to polling');
      startPolling();
    }
  }

  // ── Polling fallback (for older browsers) ─────────────────
  let lastPollId = 0;
  function startPolling() {
    setInterval(async () => {
      try {
        const res  = await fetch(`php/analytics.php?action=notifications`);
        const json = await res.json();
        if (json.success && json.data) {
          json.data.forEach(n => {
            if (n.notif_id > lastPollId) {
              lastPollId = n.notif_id;
              handleEvent('notification', { ...n, type: n.type || 'info', icon: n.icon || '🔔' });
            }
          });
        }
      } catch (e) { /* silent */ }
    }, 5000);
  }

  // ── Public API ────────────────────────────────────────────
  window.rtToggleActivity = function () {
    const s = document.getElementById('rt-activity-sidebar');
    if (s) {
      s.classList.toggle('open');
      feedCount = 0;
      const c = document.getElementById('rt-feed-count');
      if (c) c.style.display = 'none';
    }
  };
  window.rtCloseActivity = function () {
    const s = document.getElementById('rt-activity-sidebar');
    if (s) s.classList.remove('open');
  };
  window.rtShowToast = showToast;

  // ── Boot ──────────────────────────────────────────────────
  function boot() {
    injectStyles();
    createDOM();
    connect();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }

})();
