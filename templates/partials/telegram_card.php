<?php if (!defined('TIPSTER_ROOT')) exit;
/* "Join the VIP Telegram" card. Shown to active VIP members only, and only once an invite link is saved. */
if (!TipsterAccess::isVip() || TipsterTelegram::url() === '') return;
?>
<style>
.ns-tg{display:flex;align-items:center;gap:16px;flex-wrap:wrap;width:calc(100% - 24px);max-width:960px;margin:16px auto;padding:16px 20px;box-sizing:border-box;border-radius:14px;border:1px solid rgba(42,171,238,.45);background:linear-gradient(100deg,rgba(42,171,238,.16),#0f1424 60%)}
.ns-tg-icon{flex:none;width:46px;height:46px;border-radius:50%;background:#2aabee;display:flex;align-items:center;justify-content:center}
.ns-tg-words{flex:1;min-width:200px}
.ns-tg-title{font-weight:800;color:#fff;font-size:16px}
.ns-tg-text{font-size:13px;color:#b8c2d9;margin-top:2px;line-height:1.5}
.ns-tg-join{background:#2aabee;color:#fff;font-weight:800;font-size:14px;padding:12px 22px;border-radius:10px;text-decoration:none;white-space:nowrap;text-align:center}
.ns-tg-join:hover{background:#1c93d1;color:#fff}
@media(max-width:600px){.ns-tg-join{width:100%;box-sizing:border-box}}
</style>
<aside class="ns-tg" aria-label="<?php tp_et('VIP Telegram'); ?>">
  <span class="ns-tg-icon" aria-hidden="true"><svg width="24" height="24" viewBox="0 0 24 24" fill="#fff"><path d="M21.9 4.3 18.7 19.4c-.2 1.1-.9 1.3-1.8.8l-4.9-3.6-2.4 2.3c-.3.3-.5.5-1 .5l.4-5 9.1-8.2c.4-.4-.1-.5-.6-.2L6.2 13.1l-4.8-1.5c-1-.3-1.1-1 .2-1.5l18.9-7.3c.9-.3 1.6.2 1.4 1.5z"/></svg></span>
  <div class="ns-tg-words">
    <div class="ns-tg-title"><?php tp_et('Join the VIP Telegram'); ?></div>
    <div class="ns-tg-text"><?php tp_et('Members only. Celebrate the wins with fellow VIPs.'); ?></div>
  </div>
  <a class="ns-tg-join" href="<?php tp_e(tp_url('vip/telegram')); ?>" target="_blank" rel="noopener noreferrer nofollow"><?php tp_et('Join now'); ?> →</a>
</aside>
