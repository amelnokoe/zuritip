# Writing a Zuri Tip module

A module is a folder (zipped for distribution):

```
my-module/
  module.json      required
  module.php       required (entry; receives $m, a TipsterModuleContext)
  install.php      optional – runs on install/update ($m, $fromVersion): create your tables here
  uninstall.php    optional – runs when removed with "purge data"
  assets/          optional – css/js/images, served at /module-assets/<slug>/<file>
```

`module.json`
```json
{ "slug":"my-module", "name":"My Module", "version":"1.0.0", "description":"…", "author":"…",
  "category":"Marketing", "icon":"puzzle", "paid":false,
  "requires": { "tipster":">=4.2.0", "php":"8.0", "modules":["other-slug"] } }
```
Allowed file types: php json css js svg png jpg jpeg gif webp woff2 txt md sql html ico map. No hidden files, no `.htaccess`.

## The `$m` API
| Call | Purpose |
|---|---|
| `$m->on($hook, $callable, $priority=10)` | subscribe to a hook |
| `$m->route('GET','path',cb)` | public page at `/m/<slug>/path` |
| `$m->api('POST','path',cb)` | AJAX at `/api/m/<slug>/path` (call `TipsterCSRF::verify()` yourself) |
| `$m->adminPage($title,$icon,cb)` | admin-only page `/admin/module/<slug>` + sidebar link |
| `$m->setting($k,$default)` / `$m->setSetting($k,$v)` | per-module settings |
| `$m->table('x')` | reserved table name `{prefix}m_{slug}_x` |
| `$m->db()` | PDO |
| `$m->asset('file.css')` | URL of a file in `assets/` |
| `$m->license()` | true if the license includes this module |
| `$m->log('text')` | write to the audit log |

## Hooks
`head`, `footer` (echo markup) · `admin_head` · `admin_nav` (filter) · `admin_dashboard` (echo) · `cron` · `tip_posted($id)` · `payment_completed($tx,$userId,$amount)`.

Routes are namespaced, so a module can never replace a core page. Escape all output (`tp_h()`), use prepared statements, verify CSRF on POST.

## Safety net
Exceptions, parse errors and fatal errors (including memory exhaustion) raised by a module are caught, logged, and the module is switched off with the reason shown in Admin → Modules; the rest of the site keeps working.

## Packaging & publishing
```
php tools/build-module.php sample-modules/my-module out/
```
Upload the zip in the Control Panel → Modules → "Sign & publish". The panel signs it; installs verify the signature against the KSN Studio public key. For paid modules add the slug (or `*`) to the customer's license → Modules.

Limitation: a file rollback does not undo database changes made by `install.php`; write migrations that are safe to re-run.