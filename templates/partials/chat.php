<?php if (!defined('TIPSTER_ROOT')) exit;
/* The Naval AI bubble. Visitors get it once the AI is running; before that only staff see it, so the owner can check it. */
$_aiReady = TipsterAi::ready();
if (!$_aiReady && !TipsterAuth::can('tips')) return;
$_aiUid = (int)(TipsterAccess::uid() ?? 0);
$_aiVip = $_aiUid && TipsterAccess::isVip();
$_aiCfg = [
    'ready'    => $_aiReady,
    'signedIn' => (bool)$_aiUid,
    'vip'      => (bool)$_aiVip,
    'messages' => $_aiVip && $_aiReady ? TipsterAi::messages($_aiUid) : [],
    'chat'     => $_aiVip && $_aiReady ? TipsterAi::allowance($_aiUid, 'chat') : null,
    'send'     => tp_url('api/ai/chat'),
    'csrf'     => TipsterCSRF::token(),
    'avatar'   => tp_asset('public/img/naval-ai.png'),
    'signIn'   => tp_url('auth?tab=login'),
    'join'     => tp_url('pricing'),
    'picks'    => tp_url('ai'),
];
?>
<link rel="stylesheet" href="<?php echo tp_asset('public/css/naval-chat.css'); ?>">
<script>window.navalChat = <?php echo json_encode($_aiCfg, JSON_HEX_TAG | JSON_HEX_AMP); ?>;</script>
<script src="<?php echo tp_asset('public/js/naval-chat.js'); ?>" defer></script>
