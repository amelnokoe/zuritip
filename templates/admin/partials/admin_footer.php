<?php if (!defined('TIPSTER_ROOT')) exit; ?>
</main>
<script src="<?php echo tp_asset('public/js/admin-ui.js'); ?>"></script>
<script>(function(){ if(!window.TP) return; var b=document.getElementById('sup-badge'); if(!b) return;
 function p(){ var fd=new FormData(); fd.append('_csrf',TP.csrf); fetch(TP.apiBase+'/admin/support/poll',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(j){ if(j&&j.success&&j.unread>0){ b.textContent=j.unread; b.style.display=''; } else b.style.display='none'; }).catch(function(){}); }
 p(); setInterval(p,60000); })();</script>
<script src="<?php echo tp_url('public/js/tipster.js'); ?>?v=<?php echo TIPSTER_VER; ?>"></script>
<script src="<?php echo tp_url('admin/js/admin.js'); ?>?v=<?php echo TIPSTER_VER; ?>"></script>
</body>
</html>
