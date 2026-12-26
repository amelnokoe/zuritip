<?php
if (!defined('TIPSTER_ROOT')) exit;

class TipsterCSRF {
    public static function token(): string {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
    public static function field(): string {
        return '<input type="hidden" name="_csrf" value="'.htmlspecialchars(self::token(),ENT_QUOTES).'">';
    }
    public static function check(): bool {
        $token = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        return is_string($token) && $token !== '' && hash_equals(self::token(), $token);
    }
    /** JSON endpoints */
    public static function verify(): void {
        if (!self::check()) tp_json(['success'=>false,'message'=>'Session expired. Please refresh the page and try again.'], 403);
    }
    /** HTML form endpoints */
    public static function verifyForm(string $redirect): void {
        if (!self::check()) { TipsterFlash::set('error','Session expired. Please try again.'); tp_redirect($redirect); }
    }
}
