<?php
if (!defined('TIPSTER_ROOT')) exit;

/**
 * The five pages the site and the app link to. Their text lives in the normal page editor;
 * the switch here publishes or hides each one. The app only lists pages that are switched on.
 */
class TipsterPages {
    const PAGES = ['privacy'=>'Privacy Policy', 'terms'=>'Terms of Use', 'responsible-gambling'=>'Responsible Gambling', 'about'=>'About', 'contact'=>'Contact'];

    private static function t(): string { return TipsterConfig::get('db_prefix','tp_').'cms_pages'; }

    /** Page rows in the order above. */
    public static function rows(): array {
        $found = [];
        foreach (TipsterDB::rows("SELECT * FROM `".self::t()."` WHERE type='page' AND slug IN ('".implode("','", array_keys(self::PAGES))."')") as $r) $found[$r->slug] = $r;
        $out = [];
        foreach (self::PAGES as $slug => $label) if (isset($found[$slug])) $out[] = $found[$slug];
        return $out;
    }

    /** What the app shows. */
    public static function links(): array {
        $out = [];
        foreach (self::rows() as $r) if (TipsterCms::isLive($r)) $out[] = ['slug'=>$r->slug, 'title'=>$r->title, 'url'=>tp_url($r->slug)];
        return $out;
    }

    /** Draft text for the owner to edit. Anything in [square brackets] still has to be filled in. */
    private static function drafts(): array {
        return [
            'privacy' => "# Privacy Policy\n\nThis policy covers navalstakes.com and the Naval Stakes app, run by [business name], [country].\n\n## What we collect\n\n- Your username, email address and password. The password is stored scrambled and nobody can read it.\n- Your VIP plan, wallet balance and payment records.\n- Your IP address and device type when you sign in, to protect your account.\n- A share image, if you upload one.\n\n## How we use it\n\nTo run your account, give you the tips you have access to, take payments, and keep the service secure. We do not sell your information.\n\n## Who else handles it\n\nOur web host, and the payment company you pay through (for example Paystack). The app does not include advertising or tracking tools.\n\n## Keeping and deleting it\n\nYou can delete your account in the app, or by contacting us. Personal details are removed. Payment records are kept as long as the law requires.\n\n## Contact\n\n[email address]",
            'terms' => "# Terms of Use\n\nThese terms apply to navalstakes.com and the Naval Stakes app, run by [business name].\n\n## Who can use it\n\nYou must be 18 or older, and betting must be legal where you are.\n\n## What we offer\n\nTips are opinions, not guarantees. We do not take bets. You decide whether to bet and how much.\n\n## Your account\n\nKeep your password to yourself. One account per person. We may close accounts that are shared or misused.\n\n## VIP and payments\n\n[How VIP is paid for, how long it lasts, and the refund rule.]\n\n## Changes\n\nWe may update these terms. The current version is always on this page.\n\n## Contact\n\n[email address]",
            'responsible-gambling' => "# Responsible Gambling\n\nNaval Stakes is for adults aged 18 and over. Tips are opinions, not guarantees.\n\n- Only stake money you can afford to lose.\n- Set a limit before you start, and stop when you reach it.\n- Never chase losses.\n- Do not bet when upset or after drinking.\n\nIf betting stops being fun or starts to cause problems, take a break and talk to someone you trust. Free help and advice: [BeGambleAware](https://www.begambleaware.org).",
            'about' => "# About Naval Stakes\n\n[Who you are, what you post, and why members can trust your record.]",
            'contact' => "# Contact\n\n- Email: [email address]\n- WhatsApp: [number]\n\n[When you usually reply.]",
        ];
    }

    /** Run once by the database upgrade. Only untouched starter pages are rewritten. */
    public static function seedSql(\PDO $pdo, string $p): array {
        $sql = []; $order = 10;
        foreach (self::drafts() as $slug => $body) {
            $status = $slug === 'responsible-gambling' ? 'published' : 'draft';
            [$s, $title, $text] = [$pdo->quote($slug), $pdo->quote(self::PAGES[$slug]), $pdo->quote($body)];
            $sql[] = "UPDATE `{$p}cms_pages` SET `title`={$title}, `body`={$text}, `status`='{$status}', `noindex`=0, `updated_at`=NOW() WHERE `type`='page' AND `slug`={$s} AND `body` LIKE '%Replace this text%'";
            $sql[] = "INSERT IGNORE INTO `{$p}cms_pages` (`type`,`slug`,`title`,`body`,`status`,`noindex`,`in_footer`,`sort_order`,`published_at`,`created_at`,`updated_at`) VALUES ('page',{$s},{$title},{$text},'{$status}',0,1,{$order},NOW(),NOW(),NOW())";
            $order += 10;
        }
        return $sql;
    }

    public static function ajaxToggle(): void {
        TipsterCSRF::verify(); TipsterAuth::requirePerm('cms');
        $slug = (string)tp_post('slug'); $row = isset(self::PAGES[$slug]) ? TipsterCms::bySlug($slug) : null;
        if (!$row) tp_json(['success'=>false,'message'=>'That page was not found.']);
        $on = tp_post('on') === '1';
        TipsterDB::update(self::t(), $on ? ['status'=>'published','published_at'=>tp_now(),'in_footer'=>1,'updated_at'=>tp_now()] : ['status'=>'draft','updated_at'=>tp_now()], ['id'=>$row->id]);
        TipsterDB::audit('cms.page_switch', $slug.' '.($on ? 'on' : 'off'));
        tp_json(['success'=>true,'message'=>$on ? 'The page is now showing.' : 'The page is hidden.']);
    }
}
