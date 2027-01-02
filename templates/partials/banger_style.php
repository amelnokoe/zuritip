<?php if (!defined('TIPSTER_ROOT')) exit;
/* The Naval Banger look: ember red to violet on near-black, so it never reads as a gold VIP slip. */
if (!empty($GLOBALS['ns_bng_css'])) return;
$GLOBALS['ns_bng_css'] = true;
?>
<style>
.bng-box{position:relative;width:calc(100% - 24px);max-width:720px;margin:16px auto;box-sizing:border-box;border-radius:20px;padding:2px;background:linear-gradient(120deg,#ff8a3d,#ff2d6b 45%,#8b3dff)}
.bng-in{position:relative;border-radius:18px;padding:20px;color:#f6eefb;overflow:hidden;background:radial-gradient(110% 90% at 0% 0%,rgba(255,45,107,.22),transparent 60%),radial-gradient(90% 90% at 100% 100%,rgba(139,61,255,.22),transparent 60%),#0b0710}
.bng-tag{display:inline-block;font-size:10px;font-weight:800;letter-spacing:.24em;text-transform:uppercase;padding:5px 12px;border-radius:30px;background:linear-gradient(90deg,#ff8a3d,#ff2d6b);color:#fff}
.bng-title{font-family:var(--font-display);font-weight:800;font-size:clamp(26px,7vw,40px);line-height:1.05;text-transform:uppercase;margin:12px 0 6px;background:linear-gradient(90deg,#ffb26b,#ff5c8a 55%,#b98cff);-webkit-background-clip:text;background-clip:text;color:transparent}
.bng-text{font-size:13px;line-height:1.6;color:#c9bcd6;margin:0}
.bng-btn{display:inline-block;margin-top:14px;padding:13px 24px;border:0;border-radius:12px;cursor:pointer;font-weight:800;font-size:14px;letter-spacing:.06em;text-transform:uppercase;text-decoration:none;color:#fff;background:linear-gradient(90deg,#ff6a2d,#ff2d6b 55%,#8b3dff);box-shadow:0 8px 24px rgba(255,45,107,.28)}
.bng-btn:hover{color:#fff;filter:brightness(1.1)}
.bng-head{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:12px}
.bng-odds{font-family:var(--font-display);font-weight:800;font-size:46px;line-height:1;color:#fff;text-shadow:0 0 24px rgba(255,45,107,.6)}
.bng-odds small{display:block;font-size:9px;letter-spacing:.24em;text-transform:uppercase;color:#c9bcd6;text-shadow:none}
.bng-code{font-family:var(--font-mono);font-weight:800;letter-spacing:.14em;border:1px dashed #ff5c8a;background:rgba(255,45,107,.1);color:#fff;border-radius:10px;padding:10px 16px;cursor:pointer}
.bng-game{display:flex;align-items:center;gap:12px;padding:12px 0;border-top:1px solid rgba(255,255,255,.09)}
.bng-num{flex:none;width:30px;height:30px;border-radius:9px;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:13px;background:linear-gradient(135deg,#ff8a3d,#ff2d6b);color:#fff}
.bng-match{flex:1;min-width:0;font-weight:700;font-size:14px}
.bng-match small{display:block;font-weight:500;font-size:11px;color:#a596b5;margin-top:2px}
.bng-pick{display:inline-block;margin-top:5px;font-size:12px;font-weight:700;color:#ffb3c8;border:1px solid rgba(255,92,138,.45);border-radius:8px;padding:3px 9px}
.bng-side{text-align:right;font-weight:800;font-size:18px}
.bng-res{display:block;font-size:10px;letter-spacing:.14em;margin-top:3px;color:#a596b5}
.bng-res.won{color:#34d399}.bng-res.lost{color:#f87171}
</style>
