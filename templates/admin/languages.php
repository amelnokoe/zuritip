<?php if (!defined('TIPSTER_ROOT')) exit; require TIPSTER_ROOT.'/templates/admin/partials/admin_header.php'; ?>
<div class="adm-content">
  <div class="adm-page-title">Languages</div>
  <div id="lg-msg" class="adm-alert"></div>
  <div class="adm-card">
    <p style="color:var(--white3);font-size:13px;margin:0 0 12px">The public site (menus, sign-in, tips, plans, account, footer) can be shown in several languages. Visitors choose with the language links in the footer; first-time visitors get their browser language if it is enabled. Pages and blog posts you write in Pages &amp; Blog stay in the language you wrote them. This admin area is English only.</p>
    <form id="lg-form" onsubmit="return false">
      <div class="adm-table-wrap"><table class="adm-table"><thead><tr><th>On</th><th>Language</th><th>Code</th><th>Coverage</th><th>Default</th></tr></thead><tbody>
      <?php foreach ($avail as $c => $m): $pct = $c === 'en' ? 100 : (int)round($m['count'] / $total * 100); ?>
        <tr><td><input type="checkbox" name="langs[]" value="<?php echo tp_h($c); ?>" <?php echo in_array($c,$on,true)?'checked':''; ?> <?php echo $c==='en'?'disabled checked':''; ?>></td><td><?php tp_e($m['name']); ?><?php echo $m['dir']==='rtl'?' <span class="adm-badge adm-badge-gray">right-to-left</span>':''; ?></td><td><code><?php tp_e($c); ?></code></td><td><?php echo $pct; ?>%<?php echo ($c !== 'en' && $pct < 100) ? ' — untranslated text shows in English' : ''; ?></td><td><input type="radio" name="default" value="<?php echo tp_h($c); ?>" <?php echo $c===$def?'checked':''; ?>></td></tr>
      <?php endforeach; ?></tbody></table></div>
      <label style="display:block;margin:14px 0;font-size:13px"><input type="checkbox" id="lg-auto" <?php echo $auto==='1'?'checked':''; ?>> Use the visitor's browser language on their first visit</label>
      <button class="adm-btn adm-btn-gold" id="lg-save">Save</button>
    </form>
    <p style="color:var(--white4);font-size:12px;margin:14px 0 0">Add a language by uploading <code>lang/&lt;code&gt;.php</code> (copy <code>lang/fr.php</code> and translate the values). Translations are a first draft — have a native speaker review before launch.</p>
  </div>
</div>
<script>document.getElementById('lg-save').onclick=function(){ var f=document.getElementById('lg-form'), fd=new FormData(); fd.append('_csrf',TP.csrf); f.querySelectorAll('input[name="langs[]"]:checked').forEach(function(i){ fd.append('langs[]',i.value); }); var d=f.querySelector('input[name=default]:checked'); fd.append('default',d?d.value:'en'); fd.append('auto',document.getElementById('lg-auto').checked?'1':'0');
 fetch(TP.apiBase+'/admin/languages',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(r){ var m=document.getElementById('lg-msg'); m.className='adm-alert '+(r.success?'success':'error'); m.style.display='block'; m.textContent=r.message; }); };</script>
<?php require TIPSTER_ROOT.'/templates/admin/partials/admin_footer.php'; ?>
