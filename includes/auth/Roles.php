<?php
if (!defined('TIPSTER_ROOT')) exit;

/**
 * Role-based access for the Zuri Tip admin area.
 * 'admin' is the site owner and can do everything (this is the role every existing install already uses).
 * Other staff roles get only the permissions listed here; they have no effect on the public site.
 */
class TipsterRoles {
    const ROLES = [
        'admin'   => ['Administrator',     'Full access, including settings, backups, updates, license and role management.', ['*']],
        'manager' => ['Manager',           'Day-to-day running: tips, pages, media, members, transactions, support and audit log. No settings, backups, updates, license or roles.', ['tips','cms','seo','members','transactions','support','audit']],
        'tipster' => ['Tipster',           'Posts and manages tips only.', ['tips']],
        'editor'  => ['Content editor',    'Pages, blog and media only.', ['cms']],
        'finance' => ['Finance',           'Transactions and member wallets/VIP.', ['transactions','members']],
        'agent'   => ['Customer support',  'Looks up members and grants VIP; no money movement.', ['members']],
    ];
    const PERMS = [
        'tips'=>'Post & manage tips','cms'=>'Pages, blog & media','members'=>'Members & VIP','transactions'=>'Transactions & wallets','support'=>'Contact KSN Studio support',
        'audit'=>'Audit log','settings'=>'Site settings','system'=>'Backups & updates','license'=>'License','modules'=>'Modules','roles'=>'Team & roles','languages'=>'Languages','seo'=>'SEO tools (redirects, 404s, schema)',
    ];
    /** admin page → permission ('' = any staff) */
    const PAGES = [
        'dashboard'=>'','security'=>'','tips'=>'tips','banger'=>'tips','ai'=>'tips','ai-post'=>'tips','results'=>'tips','transactions'=>'transactions','members'=>'members','settings'=>'settings','license'=>'license','audit'=>'audit','modules'=>'modules',
        'support'=>'support','support-file'=>'support','system'=>'system','backup-download'=>'system','cms'=>'cms','cms-edit'=>'cms','media'=>'cms','team'=>'roles','languages'=>'languages','seo'=>'seo','seo-export'=>'seo',
    ];

    /** Built-in roles plus the custom roles an administrator created (table roles). Same shape as ROLES: [label, description, perms]. */
    private static ?array $all = null;
    public static function all(): array {
        if (self::$all !== null) return self::$all;
        $out = self::ROLES;
        try { foreach (TipsterDB::rows("SELECT * FROM `".TipsterConfig::get('db_prefix','tp_')."roles` ORDER BY label") as $r) { $pp = json_decode((string)$r->perms, true); if (is_array($pp) && !isset($out[$r->slug])) $out[$r->slug] = [$r->label, (string)$r->description, array_values(array_intersect($pp, array_keys(self::PERMS)))]; } } catch (\Throwable $e) {}
        return self::$all = $out;
    }
    public static function isCustom(string $r): bool { return !isset(self::ROLES[$r]) && isset(self::all()[$r]); }
    public static function isRole(string $r): bool { return isset(self::all()[$r]); }
    public static function label(string $r): string { return self::all()[$r][0] ?? ucfirst($r); }
    public static function perms(string $role): array { return self::all()[$role][2] ?? []; }
    public static function can(?string $role, string $perm): bool {
        if ($role === null || !isset(self::all()[$role])) return false;
        $p = self::all()[$role][2]; return $p === ['*'] || in_array($perm, $p, true);
    }

    /* ── Custom role management (administrators only) ── */
    const FORBIDDEN = ['roles'];   // only the built-in Administrator can manage roles/people; keeps custom roles from becoming a privilege-escalation path
    public static function saveCustom(string $slug, string $label, string $desc, array $perms): array {
        if (!TipsterAuth::can('roles')) return ['success'=>false,'message'=>'Only administrators can manage roles.'];
        $slug = strtolower(trim($slug)); $label = trim($label);
        if (!preg_match('/^[a-z][a-z0-9_]{2,24}$/', $slug)) return ['success'=>false,'message'=>'Role key must be 3–25 letters/numbers/underscores, starting with a letter.'];
        if (isset(self::ROLES[$slug]) || $slug === 'member') return ['success'=>false,'message'=>'That key is reserved.'];
        if ($label === '' || mb_strlen($label) > 60) return ['success'=>false,'message'=>'Enter a role name (60 characters max).'];
        $perms = array_values(array_unique(array_intersect($perms, array_keys(self::PERMS)))); if (array_intersect($perms, self::FORBIDDEN)) return ['success'=>false,'message'=>'Custom roles cannot manage roles.'];
        if (!$perms) return ['success'=>false,'message'=>'Choose at least one permission.'];
        $T = TipsterConfig::get('db_prefix','tp_').'roles'; $exists = TipsterDB::val("SELECT COUNT(*) FROM `{$T}` WHERE slug=?", [$slug]);
        $d = ['label'=>$label,'description'=>mb_substr(trim($desc),0,255),'perms'=>json_encode($perms)];
        if ($exists) TipsterDB::update($T, $d, ['slug'=>$slug]); else TipsterDB::insert($T, $d + ['slug'=>$slug,'created_at'=>tp_now()]);
        self::$all = null; TipsterDB::audit($exists ? 'role.update' : 'role.create', $slug.': '.implode(',', $perms)); return ['success'=>true,'message'=>'Role saved.'];
    }
    public static function deleteCustom(string $slug): array {
        if (!TipsterAuth::can('roles')) return ['success'=>false,'message'=>'Only administrators can manage roles.'];
        if (!self::isCustom($slug)) return ['success'=>false,'message'=>'Not a custom role.'];
        $p = TipsterConfig::get('db_prefix','tp_'); $n = (int)TipsterDB::val("SELECT COUNT(*) FROM `{$p}users` WHERE role=?", [$slug]);
        if ($n) return ['success'=>false,'message'=>"{$n} person(s) still have this role. Give them another role first."];
        TipsterDB::delete($p.'roles', ['slug'=>$slug]); self::$all = null; TipsterDB::audit('role.delete', $slug); return ['success'=>true,'message'=>'Role deleted.'];
    }
    public static function adminCount(): int { return (int)TipsterDB::val("SELECT COUNT(*) FROM `".TipsterConfig::get('db_prefix','tp_')."users` WHERE role='admin' AND status='active'"); }

    /** Change a user's role. Only callable by an admin; protects against lock-out. */
    public static function assign(int $uid, string $role): array {
        $me = TipsterAuth::currentUser();
        if (!TipsterAuth::can('roles')) return ['success'=>false,'message'=>'Only administrators can change roles.'];
        if ($role !== 'member' && !self::isRole($role)) return ['success'=>false,'message'=>'Unknown role.'];
        $p = TipsterConfig::get('db_prefix','tp_'); $u = TipsterDB::row("SELECT * FROM `{$p}users` WHERE id=?", [$uid]);
        if (!$u) return ['success'=>false,'message'=>'User not found.'];
        if ((int)$u->id === (int)$me->id) return ['success'=>false,'message'=>'You cannot change your own role. Ask another administrator.'];
        if ($u->role === 'admin' && $role !== 'admin' && self::adminCount() <= 1) return ['success'=>false,'message'=>'This is the last administrator.'];
        TipsterDB::update("{$p}users", ['role'=>$role], ['id'=>$uid]);
        TipsterDB::audit('role.assign', "user #{$uid} {$u->role} → {$role}");
        return ['success'=>true,'message'=>'Role updated.'];
    }
}
