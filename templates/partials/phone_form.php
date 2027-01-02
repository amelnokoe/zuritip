<?php if (!defined('TIPSTER_ROOT')) exit;
/* The member's own number and alert choice. $phoneCard = true shows it as a dismissible reminder. */
$me = TipsterAuth::currentUser();
if (!$me) return;
$card = !empty($phoneCard);
?>
<form class="ns-phone<?php echo $card ? ' ns-phone-card' : ''; ?>"<?php echo $card ? ' hidden' : ''; ?> style="<?php echo $card ? 'position:fixed;left:12px;right:12px;bottom:76px;max-width:420px;margin:0 auto;z-index:900;background:#0f1424;border:1px solid rgba(245,166,35,.4);border-radius:12px;padding:14px' : 'margin:0'; ?>">
  <div style="font-weight:700;margin-bottom:8px"><?php tp_et($card ? 'Add your phone number' : 'Phone number and SMS alerts'); ?></div>
  <input class="tp-input" name="phone" inputmode="tel" autocomplete="tel" placeholder="0241234567" value="<?php tp_e($me->phone ?? ''); ?>" aria-label="<?php tp_et('Phone number'); ?>">
  <label style="display:flex;gap:8px;align-items:center;margin:10px 0;font-size:13px"><input type="checkbox" name="optin"<?php echo !empty($me->sms_optin) ? ' checked' : ''; ?>> <?php tp_et('Send me SMS alerts about predictions and results'); ?></label>
  <button type="submit" class="tp-btn tp-btn-gold"><?php tp_et('Save'); ?></button>
  <?php if ($card): ?><button type="button" class="tp-btn tp-btn-outline ns-phone-later"><?php tp_et('Later'); ?></button><?php endif; ?>
  <div role="status" style="font-size:12px;margin-top:8px"></div>
</form>
<script>
(function () {
  var f = document.currentScript.previousElementSibling, card = f.classList.contains('ns-phone-card');
  if (card) {
    var later = false; try { later = sessionStorage.getItem('ns_phone_later') === '1'; } catch (e) {}
    f.hidden = later;
    f.querySelector('.ns-phone-later').addEventListener('click', function () { f.hidden = true; try { sessionStorage.setItem('ns_phone_later', '1'); } catch (e) {} });
  }
  f.addEventListener('submit', function (e) {
    e.preventDefault();
    var fd = new FormData(); fd.append('phone', f.elements.phone.value); fd.append('optin', f.elements.optin.checked ? '1' : '0');
    fd.append('_csrf', <?php echo json_encode(TipsterCSRF::token()); ?>);
    var out = f.querySelector('[role=status]');
    fetch(<?php echo json_encode(tp_url('api/account/phone')); ?>, {method: 'POST', body: fd}).then(function (r) { return r.json(); })
      .then(function (r) { out.textContent = r.message; if (r.success && card) setTimeout(function () { f.hidden = true; }, 900); })
      .catch(function () { out.textContent = 'Network error.'; });
  });
})();
</script>
