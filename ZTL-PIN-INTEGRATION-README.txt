ZTL ACCOUNT SECURITY PIN — CORE INTEGRATION
Build: Tipster Pro 4.11.1
Author: Amel-Nokoe & Tipster Pro

INSTALL ORDER
1. Keep the ZTL Account Security PIN module installed and enabled (v1.0.1 is compatible).
2. Back up the site files and database.
3. Replace the Tipster Pro core files with this matching build, preserving config/, storage/, uploads/, and any custom files.
4. Clear browser cache / service-worker cache if the login JS is cached.

ENFORCED WHEN THE MODULE IS ENABLED AND THE USER HAS A PIN
- Password login: PIN is required after password verification.
- Existing authenticator 2FA: TOTP/recovery code is completed first, then PIN.
- Google OAuth login: PIN is required after Google identity verification (and after 2FA if enabled).
- Remembered browser session restoration: a configured PIN is required before the remembered session is restored.
- Wallet-funded VIP plan purchase: a short-lived, one-use PIN grant is required before the wallet deduction.

NOT ADDED
- No wallet withdrawals.
- No new withdrawal workflow.
- No PIN requirement for browsing, viewing tips, wallet top-ups, or registration.
- This source contains no member self-service password/email/phone-change handlers to attach; those can be gated if/when such handlers are added.

FAIL-SAFE
If the PIN module is disabled or no PIN is configured for a member, the existing core login and subscription behavior remains unchanged. Do not disable/uninstall the PIN module while relying on PIN enforcement.

QA
PHP syntax checks and JavaScript syntax checks passed. ZIP integrity passed. Live authentication, OAuth, 2FA and database integration tests require a running installation and were not possible in this offline build environment.
