<?php if (!defined('TIPSTER_ROOT')) exit; ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<title>Naval Stakes — Setup</title>
<link rel="stylesheet" href="<?php echo tp_asset('public/css/fonts.css'); ?>">
<link rel="stylesheet" href="<?php echo tp_asset('public/css/glass.css'); ?>">
<style>
:root{--gold:#f5a623;--golddim:rgba(245,166,35,.12);--goldline:rgba(245,166,35,.3);--white:#f4f6fa;--white2:#c8d0e0;--white3:#a1a9ba;--white4:#7a869b;--white5:#475167;--green:#10b981;--red:#f43f5e;--border:rgba(255,255,255,.1)}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:var(--font-body);color:var(--white2);min-height:100vh;display:flex;align-items:flex-start;justify-content:center;padding:max(24px,env(safe-area-inset-top)) 16px 40px}
.wz{width:100%;max-width:680px;margin-top:3vh}
.wz-header{text-align:center;margin-bottom:26px}
.wz-logo{display:inline-flex;align-items:center;gap:10px;font-family:var(--font-display);font-size:26px;font-weight:800;color:var(--white)}
.wz-logo span{width:38px;height:38px;border-radius:12px;background:linear-gradient(180deg,#ffc24d,#f5a623);color:#17120a;display:inline-flex;align-items:center;justify-content:center}
.wz-subtitle{font-size:13px;color:var(--white4);margin-top:6px}
.wz-steps{display:flex;gap:6px;margin-bottom:18px}
.wz-step{flex:1;text-align:center;padding:10px 4px;border-radius:14px;border:1px solid var(--border);background:rgba(255,255,255,.04);font-size:11px;font-weight:700;color:var(--white5)}
.wz-step .tp-i{display:block;margin:0 auto 4px}
.wz-step.done{background:var(--golddim);border-color:var(--goldline);color:var(--gold)}
.wz-step.active{background:linear-gradient(180deg,#ffc24d,#f5a623);border-color:transparent;color:#17120a}
.wz-card{padding:30px 32px}
.wz-card h2{font-size:23px;color:var(--white);margin-bottom:8px}
.wz-card p{color:var(--white3);font-size:14px;line-height:1.65;margin-bottom:20px}
.wz-field{margin-bottom:16px}
.wz-label{display:block;font-size:11px;font-weight:700;color:var(--white4);text-transform:uppercase;letter-spacing:.8px;margin-bottom:7px}
.wz-input{width:100%;border-radius:12px;padding:12px 14px;font-size:15px;font-family:var(--font-body)}
.wz-row{display:grid;grid-template-columns:1fr 1fr;gap:14px}
.wz-btn{width:100%;padding:14px;border:none;border-radius:14px;font-family:var(--font-display);font-size:15px;font-weight:800;cursor:pointer;margin-top:6px}
.wz-btn-outline{display:block;text-align:center;text-decoration:none;background:rgba(255,255,255,.05);color:var(--white3);border:1px solid var(--border);margin-top:10px;box-shadow:none}
.alert{padding:12px 16px;border-radius:12px;font-size:13px;font-weight:600;margin-bottom:18px;line-height:1.55}
.alert.error{background:rgba(244,63,94,.09);border:1px solid rgba(244,63,94,.3);color:#fb7185}
.alert.success{background:rgba(16,185,129,.09);border:1px solid rgba(16,185,129,.3);color:#34d399}
.wz-tip{background:rgba(245,166,35,.07);border:1px solid var(--goldline);border-radius:12px;padding:13px 15px;font-size:13px;color:var(--white3);margin-bottom:18px;line-height:1.6}
.wz-tip strong{color:var(--gold)}
.check-list{list-style:none;display:flex;flex-direction:column;gap:8px;margin-bottom:20px}
.check-list li{display:flex;gap:11px;font-size:14px;padding:9px 12px;border-radius:12px;background:rgba(255,255,255,.035)}
.ck{width:22px;height:22px;border-radius:50%;display:flex;align-items:center;justify-content:center;flex-shrink:0;margin-top:1px}
.ck-ok{background:rgba(16,185,129,.18);color:#34d399}.ck-warn{background:rgba(245,166,35,.18);color:var(--gold)}.ck-err{background:rgba(244,63,94,.16);color:#fb7185}
.check-list small{display:block;color:var(--white4);font-size:12px;margin-top:2px;line-height:1.5}
.cred-box{background:rgba(16,185,129,.06);border:1px solid rgba(16,185,129,.22);border-radius:12px;padding:14px 16px;margin:18px 0;text-align:left;font-size:13px}
.cred-box div{display:flex;justify-content:space-between;gap:12px;padding:6px 0;border-bottom:1px solid rgba(255,255,255,.05);flex-wrap:wrap}
.cred-box div:last-child{border:none}
.cred-box span:first-child{color:var(--white4)}.cred-box span:last-child{color:#34d399;font-weight:700;font-family:var(--font-mono);word-break:break-all}
pre.code{background:rgba(0,0,0,.35);border:1px solid var(--border);border-radius:12px;padding:12px;font-family:var(--font-mono);font-size:12px;overflow:auto;color:#c8d0e0;white-space:pre-wrap;word-break:break-all;margin-bottom:14px}
details{margin:6px 0 16px}summary{cursor:pointer;font-size:13px;color:var(--white3);font-weight:600}
.wz-foot{text-align:center;margin-top:20px;font-size:11px;color:var(--white5)}
@media(max-width:520px){.wz-card{padding:22px 18px}.wz-row{grid-template-columns:1fr}.wz-step{font-size:0}.wz-step .tp-i{margin:0 auto}}
</style>
</head>
<body>
<div class="wz">
  <div class="wz-header">
    <div class="wz-logo"><img src="public/icons/naval-logo.png" alt="Naval Stakes" style="height:64px;width:auto"></div>
    <div class="wz-subtitle">Setup wizard · <?php echo $envName === 'xampp' ? 'XAMPP / localhost detected' : ($envName === 'cpanel' ? 'cPanel / shared hosting detected' : 'Web server detected'); ?></div>
  </div>

  <div class="wz-steps" aria-label="Progress">
    <?php foreach ($steps as $n => $s): ?>
    <div class="wz-step <?php echo $n < $step ? 'done' : ($n === $step ? 'active' : ''); ?>">
      <?php echo tp_icon($n < $step ? 'check' : $s['icon'], 18); ?><?php tp_e($s['title']); ?>
    </div>
    <?php endforeach; ?>
  </div>

  <div class="wz-card">
    <?php if (!empty($flash)): ?><div class="alert <?php tp_e($flash['type']); ?>" role="alert"><?php tp_e($flash['msg']); ?></div><?php endif; ?>
    <?php require TIPSTER_ROOT.'/installer/views/'.($step === 5 ? 'done' : 'step'.$step).'.php'; ?>
  </div>

  <div class="wz-foot">Naval Stakes v<?php echo TIPSTER_VER; ?> · <?php tp_e(tp_brand()); ?></div>
</div>
</body>
</html>
