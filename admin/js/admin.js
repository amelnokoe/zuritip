/* Zuri Tip v4 — Admin JS */
(function () {
'use strict';

// Auto-dismiss alerts
document.querySelectorAll('.adm-alert[data-auto]').forEach(el => {
    setTimeout(() => { el.style.opacity = '0'; setTimeout(() => el.remove(), 400); }, 4000);
});

// Confirm dangerous actions
document.querySelectorAll('[data-confirm]').forEach(btn => {
    btn.addEventListener('click', e => {
        if (!confirm(btn.dataset.confirm)) e.preventDefault();
    });
});

// Toggle section visibility
document.querySelectorAll('[data-toggle-section]').forEach(btn => {
    btn.addEventListener('click', () => {
        const target = document.getElementById(btn.dataset.toggleSection);
        if (target) target.style.display = target.style.display === 'none' ? 'block' : 'none';
    });
});

})();

/* Admin mobile drawer */
(function(){
  var b=document.querySelector('.adm-burger'); if(!b) return;
  b.addEventListener('click',function(){document.body.classList.toggle('adm-nav-open');});
  document.addEventListener('click',function(e){ if(document.body.classList.contains('adm-nav-open') && !e.target.closest('.adm-sidebar') && !e.target.closest('.adm-burger')) document.body.classList.remove('adm-nav-open'); });
})();
