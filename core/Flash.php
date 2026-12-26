<?php
if (!defined('TIPSTER_ROOT')) exit;

class TipsterFlash {
    public static function set(string $type, string $msg): void { $_SESSION['flash'] = ['type'=>$type, 'msg'=>$msg]; }
    public static function get(): ?array {
        if (!empty($_SESSION['flash'])) { $f = $_SESSION['flash']; unset($_SESSION['flash']); return $f; }
        return null;
    }
    public static function html(): string {
        $f = self::get();
        if (!$f) return '';
        return '<div class="tp-alert '.tp_h($f['type']).'">'.tp_h($f['msg']).'</div>';
    }
}
