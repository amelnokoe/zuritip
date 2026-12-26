# Zuri Tip v4.15.1 — Standalone Edition

**Built by KSN Studio. Powered by iCode**

## Requirements
- PHP **8.0+** (extensions: pdo_mysql, curl, mbstring, openssl, **sodium**, json)
- MySQL 5.7+ / MariaDB 10.3+
- Apache with `mod_rewrite` and `AllowOverride All` (cPanel and XAMPP both work out of the box)

## Install — XAMPP (localhost)
1. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Copy this folder to `C:\xampp\htdocs\tipster` (any folder name works; sub-folders are supported).
3. Open `http://localhost/tipster/` — the wizard starts automatically.
4. Database step: host `localhost`, user `root`, empty password. The wizard creates the database for you.
5. Localhost runs in development mode — no license is needed.

## Install — cPanel / shared hosting
1. cPanel → **MySQL® Databases**: create a database and a user, then *Add User To Database* with **ALL PRIVILEGES**.
2. Upload the files to `public_html` (or a sub-folder) and extract.
3. Choose **PHP 8.1+** in *MultiPHP Manager* and tick the extensions listed above in *Select PHP Version → Extensions*.
4. Open your domain; the wizard checks the server, tests the database (clear error messages), creates the tables, the admin account and the config file.
5. Add the cron job shown on the final screen (every 5 minutes).

The wizard never overwrites existing data: if the chosen table prefix already contains users it stops and asks for another prefix. Upgrades from v4.0.0 are automatic (versioned migrations run on first request).

## Licensing
Licenses are issued by the **KSN Studio Control Panel** (see `../zynkara-control-panel`). Activate in *Admin → License*.
Tokens are signed with Ed25519; this package only contains the public key, so keys cannot be forged from the source.
Developer / owner licenses are per-person keys issued from the Control Panel — there is no universal key.
Before a production release set `DEFAULT_PUBLIC_KEY` (or the `zynkara_public_key` config key). The licence-server address is derived from one place, `includes/license/Domains.php` (see "Domains" below).

## What's in this release
- Rebuilt installer (XAMPP + cPanel), automatic DB creation on XAMPP, versioned migrations
- Fixed: sub-folder routing, blocked admin JS, broken 404 page, missing Session class, nav highlighting, gateway top-ups that never reached Paystack/Flutterwave, double-crediting races, open cron endpoint, unsigned webhooks, open redirects
- Security: login throttling, hashed session tokens, CSRF on every POST, atomic wallet operations, audit log
- Local fonts (Manrope + Inter) and Lucide icons — no CDN requests (Google Analytics loads only if you enter an ID)
- Liquid Glass UI layer, mobile drawer + bottom tab bar, responsive admin
- PWA: manifest, service worker (static assets only; private pages are never cached), offline page, update prompt
- Native SEO: per-site title/description/OG, canonical, robots.txt, sitemap.xml, GSC verification, GA

## Modules (new in 4.2)
Admin → **Modules**: install from the KSN Studio Marketplace or upload a package. Packages are Ed25519-signed (production installs refuse unsigned ones), paid modules require your license to include them, a crashing module is auto-disabled instead of breaking the site, and updates keep a copy of the previous version for rollback. See `docs/MODULE-DEVELOPMENT.md`.

## Website CMS (new in 4.3)
Admin → **Pages & Blog**: pages (optional top-menu/footer placement) and blog posts with a Markdown editor, live preview, drafts, scheduled publishing, last 15 versions with restore, per-page SEO (title, description, social image, noindex), automatic sitemap entries, Article structured data, and an image library (Admin → Media; JPG/PNG/GIF/WebP only). Content is escaped before rendering, so raw HTML/scripts typed into a page are shown as text, never run. Starter Terms/Privacy/Responsible Gambling/Contact pages hold placeholder text and are noindex until you edit them.

## Support & chat (new in 4.4)
Admin → **Support**: contact KSN Studio from your dashboard — live chat (near-real-time, refreshes every few seconds), support tickets, screenshot/PDF/text attachments (3 per message, 3 MB each), conversation history, status, reply badge in the sidebar, and dedicated categories for module purchase enquiries, new-module requests, feature requests and technical help. Requires an activated license; messages go to the KSN Studio Control Panel inbox and your license key never reaches the browser.

## Backups, updates & health (new in 4.5)
Admin → **Backups & updates**:
- Database backups (pure PHP, no mysqldump needed) and database + uploads + modules backups; download, restore (type RESTORE to confirm), delete. Restores only run statements on your own tables and always take a safety copy first.
- Automatic scheduled backups via the cron job (default daily, weekly full), keep-last-N retention, and an automatic database snapshot before any schema migration.
- Signed core updates from the KSN Studio Control Panel: code + DB backed up first, signature verified, files replaced, new version health-tested, and the previous code restored automatically if it does not start. Manual rollback from any code snapshot.
- Health check: PHP/extensions, DB and schema, folder permissions, disk, cron, backups, license, HTTPS, config exposure, modules.
Backups never include `config.php`. Keep an off-server copy.

## Roles & languages (new in 4.6)
**Roles** (Admin → Team & roles, administrators only): Administrator (everything — what every existing install already has), Manager, Tipster, Content editor, Finance and Customer support. Each role sees only its own admin pages and is refused server-side on everything else (page access and every admin API). Roles never change the public site experience; you cannot change your own role.
**Languages** (Admin → Languages): French, Spanish, Portuguese and Arabic (right-to-left) packs for the public site — menus, sign-in, tips, plans, top-up, account, footer. Visitors switch in the footer; first-time visitors get their browser language when enabled. Add a language by dropping `lang/<code>.php` (copy `lang/fr.php`). Translations are a first draft for native-speaker review. Admin area, emails, JavaScript messages and CMS content are not translated.

## Advanced SEO (new in 4.7)
Admin → **SEO** (and the SEO panel in the page editor):
- Focus-keyword analysis with a 0–100 score (keyword in title/description/URL/intro/subheading, density, length, links, image alt text, duplicate keywords) and a live search-result preview.
- Title template, Organization and Breadcrumb schema, `sameAs` social profiles, Twitter/X and Bing/Google verification, per-page canonical URL.
- Redirects (301/302/307/410) with loop protection, automatic 301 when a published page's URL changes, and a 404 monitor with one-click redirect.
- CSV import/export of redirects and page SEO fields in a Rank Math-compatible layout (flexible column names; exact-match redirects only).
**Not Rank Math itself:** Rank Math is a WordPress plugin and cannot run on Zuri Tip. These are native equivalents plus import/export for migrations. No hreflang (language is chosen by cookie, not URL), no image/video sitemaps, no Google Search Console API, no regex redirects.

## Mobile & PWA polish (4.8)
- Settings tabs scroll sideways instead of widening the page; form fields are 16px on phones (no iOS zoom-on-focus); touch targets (language links, footer links, buttons) are at least 44px on touch screens; safe-area padding in the installed app.
- Manifest: follows the visitor's language and text direction, no forced portrait lock, Pricing shortcut.
- Fixed the service-worker scope header when the site is installed at a domain root.
**Not verified:** the service worker's install/offline behaviour could not be exercised in the built-in test browser, and nothing was tested on a real phone, iOS Safari or Android Chrome. The script passes a syntax check and is served correctly.

## Security & access (new in 4.9)
- **Two-factor authentication** (admin → Security): TOTP codes from any authenticator app (Google Authenticator, Authy, Microsoft Authenticator, 1Password…) plus 8 one-time recovery codes. Codes cannot be replayed, wrong guesses lock the step for 15 minutes, secrets are stored encrypted. Administrators can require it for all staff and reset a locked-out colleague (which signs them out everywhere). There is no QR code: you type the setup key into the app (works in every app).
- **Custom roles** (admin → Team & roles): build roles from the permission list. Custom roles can never manage roles or people. Built-in roles are unchanged.
- **Buying paid modules**: Modules → Marketplace → *Buy* opens the payment page configured in your KSN Studio Control Panel; once KSN Studio's server confirms payment the module installs automatically.

## Not yet built (planned phases)
Rank Math/WordPress bridge, live chat/support, customer provisioning automation, backups/restore UI, automatic module-update notifications; CMS: visual/drag-drop page builder, categories/tags, comments, multi-language.

## Directory structure
```
/config    generated config (web access blocked)
/core      bootstrap, router, CSRF, flash
/includes  auth, db + migrator, license client, payments, mailer, tips, PWA/SEO
/installer setup wizard
/admin     admin controller + JS
/templates all pages
/public    css (fonts, tipster, glass), js, fonts, icons, img
/cron      scheduled jobs (needs the secret key)
/storage   installed marker, logs, sessions (blocked)
```

## Sign-in changes (new in 4.10)
- **Username + password.** Sign-up asks for a username (3–24 letters, numbers, `_` or `.`), email and password — no full name, no phone, no confirm box. Login accepts the **username or the email**. Existing members have no username yet and keep signing in with their email.
- **Continue with Google** (optional): Admin → Settings → Sign-in. Create a "Web application" OAuth client in Google Cloud Console, add the redirect URI shown on that page, paste the Client ID and Secret, switch it on. Verified Google emails link to the matching member or create a new one; accounts with two-factor still enter their code.
- **Moving the licence server** (e.g. `control.zuritip.online` → `control.zuritip.com`): activations are tied to licence key + domain + install id and checked with the public key, not to the server's address, so nothing is re-activated. In the Control Panel → Keys & settings set *Public API URL* to the new address; installs learn it from their next signed licence refresh. Installs also fall back to the built-in address if the saved one is unreachable.
- **Connect a license server from Admin → License → License server.** Enter the panel's address (e.g. `https://control.zuritip.online/api/v1`), *Test connection*, then *Save*. If the build has no signing key built in, saving also trusts that server's key; if a key is built in and the server's differs, it is refused.

## Manual payment methods: Chipper Cash & Eversend (4.10)
Admin → Settings → Payments has two new cards. Switch one on, enter the recipient number and name, and edit the step-by-step instructions if you like (`{number}` and `{name}` are filled in). Members see the numbered steps on the Top-up page, send the money, and paste their transaction ID; an admin confirms it in Admin → Transactions like any other manual payment. No payee details are built in — each install enters its own.

## Subscription & trial notices (4.11)
When the licence is linked to a KSN Studio subscription, the admin area shows a banner: *free-trial days left*, *renewal due*, or — after the end date — the grace-period warning. If the licence lapses beyond grace the site is **locked** (data kept) and the License page says so; once the subscription is paid or extended, *Re-validate now* (or the automatic 6-hourly check) restores it. Needs Control Panel 0.9+; older panels simply show no banner.

## 4.11.1 — Central Deployment Agent + Modules menu
- **Central Deployment Agent** (`includes/modules/DeploymentAgent.php`, hooked from `core/bootstrap.php` and `TipsterModules::boot()`): once an installation has an active KSN Studio licence, it polls the Control Panel (`/deployments/poll`) at most every 5 minutes and installs/activates/deactivates modules KSN Studio has queued for *this* licence + installation. The poll runs after the visitor has received the page (shutdown phase), so it never slows a request. It needs cURL and an HTTPS KSN Studio address (plain http only on localhost). Packages are downloaded only for jobs assigned to this installation and are still verified with the KSN Studio module-signing public key by the normal package installer (unsigned packages are only accepted on a local development host).
- **Admin → Modules** is now a collapsible group: *Manage modules* plus one entry per installed module's settings page, a search box once there are more than 7, an internal scroll for long lists, remembered open/closed state, and it opens automatically on a module's own page. Existing permissions are unchanged (*Manage modules* still needs the `modules` permission).


## ZTL Account Security PIN integration
When the ZTL Account Security PIN module is enabled and a member has configured a PIN, password login, Google login and the existing authenticator 2FA flow require PIN confirmation before a session is issued. Wallet-funded VIP subscriptions require a short-lived, one-use PIN authorization grant. The module is optional; when it is disabled or no PIN is configured, existing login and purchase flows remain unchanged. This build does not add wallet withdrawals.


## 4.12.0 — Domains & licence server
Licence server: **https://control.zuritip.online/api/v1** (website `https://zuritip.online`, customer portal `https://portal.zuritip.online`, control panel `https://control.zuritip.online`).

All of it comes from `includes/license/Domains.php` — no other file names a domain.
- **Move to zuritip.com later:** change `BASE_DOMAIN` there (or put `'base_domain' => 'zuritip.com'` in `config/config.php`) and add the old control host to `RETIRED`. Installs that are already activated keep working: they learn the new address from the Control Panel's signed token.
- `zynkara_api` in `config/config.php` and the Admin → License → License server box still override the default (use them for local testing, e.g. `http://localhost/mycontrol/api/v1`).
- An address saved by an older version that points at `control.zynkaratech.online` or `control.zynkara.com` is re-pointed at the current server automatically — customers do nothing and no licence is touched.

## 4.13.0 — Rebrand: Tipster Pro → Zuri Tip
The product is now **Zuri Tip** (website `https://zuritip.online`, portal `https://portal.zuritip.online`, control panel `https://control.zuritip.online`, licence server `https://control.zuritip.online/api/v1`). All visible names, the installer, e-mails, PWA name, admin and docs say Zuri Tip.
- **What did NOT change on purpose:** the product slug `tipster-pro` inside licences/tokens/backups, class names, `TIPSTER_*` constants, the `tp_` table prefix and file/folder names inside the code. Renaming those would invalidate every existing licence, backup and install. Existing sites keep the name they saved under Settings → Site name.
- **Future domain move (zuritip.com, getzuritip.com, zuritip.africa) is configuration only.** In `config/config.php`:
  ```php
  'base_domain'   => 'zuritip.com',
  'retired_hosts' => ['control.zuritip.online'],   // the address you are leaving
  ```
  Anything saved against a retired host is re-pointed automatically; activated installs also learn the new address from the Control Panel's signed token, so no customer re-activates.


## 4.14.0 — Per-tipster social images
- Each account that can post tips has **Account → Your social share image**: upload a logo (shown whole on a dark or white background) or a photo/banner (cropped to fill). It is redrawn to 1200×630; the original file is not kept.
- Shareable pages: `/tip/{id}` and `/tipster/{id}` carry that image in their Open Graph / Twitter tags. Without one, the site's own social image (SEO settings) is used.
- VIP tips: the public preview shows the match and tipster only — never the pick, odds or booking code.
- Database migration 8 adds `users.share_image` (automatic, with the usual pre-migration backup). Needs PHP `gd`.
- Credit line is now "Built by KSN Studio. Powered by iCode".


## 4.15.0 — Company name
The company is shown as **KSN Studio** throughout. Internal identifiers are unchanged, so existing licences and installs keep working.

## 4.15.1 — Security PIN lockout

- Fixed: after a PIN lock expired, one wrong attempt locked the member again.
- Fixed: many guesses sent at once could get past the 5-attempt limit at sign-in and wallet purchase.
- Licence page shows "Activated" with a "Change license key" button; sign-in and sign-up forms show the KSN Studio / iCode credit.
