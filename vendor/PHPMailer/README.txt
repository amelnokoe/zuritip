PHPMailer is not bundled to keep this package lean.

To enable SMTP email sending:

1. Download PHPMailer from:
   https://github.com/PHPMailer/PHPMailer/releases

2. Copy these 3 files into this directory (/vendor/PHPMailer/):
   - PHPMailer.php
   - SMTP.php
   - Exception.php

3. Configure SMTP in Admin → Settings → Email

Without PHPMailer, Zuri Tip falls back to PHP's built-in mail()
function which works on most cPanel hosts without any setup.
