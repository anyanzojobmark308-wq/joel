<?php
// ============================================================
//  FraudGuard – Email Helper (email_helper.php)
//  Save as: C:\xampp\htdocs\fraudguard\php\email_helper.php
//
//  Uses PHP mail() with Gmail SMTP via php.ini configuration
//  OR direct SMTP via the built-in stream socket approach
// ============================================================

// ─── Gmail SMTP Configuration ─────────────────────────────
// IMPORTANT: Fill in your Gmail details below
// You must enable "App Passwords" in your Google Account:
// 1. Go to myaccount.google.com
// 2. Security → 2-Step Verification (enable it)
// 3. Security → App Passwords
// 4. Select "Mail" and "Windows Computer"
// 5. Google gives you a 16-character password — paste it below

define('MAIL_HOST',     'smtp.gmail.com');
define('MAIL_PORT',     587);
define('MAIL_USERNAME', 'anyanzojobmark308@gmail.com');  // ← change this
define('MAIL_PASSWORD', '0776881814');   // ← paste App Password here (no spaces)
define('MAIL_FROM',     'anyanzojobmark308@gmail.com');  // ← same email
define('MAIL_FROM_NAME','FraudGuard Uganda');

/**
 * Send an email via Gmail SMTP using socket
 * Returns true on success, error string on failure
 */
function sendEmail(string $toEmail, string $toName, string $subject, string $htmlBody): bool|string
{
    $host     = MAIL_HOST;
    $port     = MAIL_PORT;
    $username = base64_encode(MAIL_USERNAME);
    $password = base64_encode(MAIL_PASSWORD);
    $from     = MAIL_FROM;
    $fromName = MAIL_FROM_NAME;

    // Plain text fallback
    $plainText = strip_tags(str_replace(['<br>', '<br/>', '</p>'], "\n", $htmlBody));

    // Build MIME email
    $boundary  = md5(uniqid());
    $headers   = "From: =?UTF-8?B?" . base64_encode($fromName) . "?= <$from>\r\n";
    $headers  .= "To: =?UTF-8?B?" . base64_encode($toName) . "?= <$toEmail>\r\n";
    $headers  .= "Subject: =?UTF-8?B?" . base64_encode($subject) . "?=\r\n";
    $headers  .= "MIME-Version: 1.0\r\n";
    $headers  .= "Content-Type: multipart/alternative; boundary=\"$boundary\"\r\n";
    $headers  .= "X-Mailer: FraudGuard PHP Mailer\r\n";

    $body  = "--$boundary\r\n";
    $body .= "Content-Type: text/plain; charset=UTF-8\r\n";
    $body .= "Content-Transfer-Encoding: base64\r\n\r\n";
    $body .= chunk_split(base64_encode($plainText)) . "\r\n";
    $body .= "--$boundary\r\n";
    $body .= "Content-Type: text/html; charset=UTF-8\r\n";
    $body .= "Content-Transfer-Encoding: base64\r\n\r\n";
    $body .= chunk_split(base64_encode($htmlBody)) . "\r\n";
    $body .= "--$boundary--\r\n";

    // ── Connect to Gmail SMTP via TLS ──────────────────────
    try {
        $socket = fsockopen("ssl://$host", 465, $errno, $errstr, 30);
        if (!$socket) {
            // Try STARTTLS on port 587
            $socket = fsockopen($host, $port, $errno, $errstr, 30);
            if (!$socket) {
                return "Cannot connect to SMTP server: $errstr ($errno)";
            }
            $response = fgets($socket, 512);
            fputs($socket, "EHLO localhost\r\n");
            while ($line = fgets($socket, 512)) { if ($line[3] == ' ') break; }
            fputs($socket, "STARTTLS\r\n");
            fgets($socket, 512);
            stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
        } else {
            $response = fgets($socket, 512);
        }

        fputs($socket, "EHLO localhost\r\n");
        while ($line = fgets($socket, 512)) { if ($line[3] == ' ') break; }

        fputs($socket, "AUTH LOGIN\r\n");
        fgets($socket, 512);
        fputs($socket, "$username\r\n");
        fgets($socket, 512);
        fputs($socket, "$password\r\n");
        $authResponse = fgets($socket, 512);

        if (strpos($authResponse, '235') === false) {
            fclose($socket);
            return "SMTP authentication failed. Check your Gmail App Password.";
        }

        fputs($socket, "MAIL FROM: <$from>\r\n");
        fgets($socket, 512);
        fputs($socket, "RCPT TO: <$toEmail>\r\n");
        fgets($socket, 512);
        fputs($socket, "DATA\r\n");
        fgets($socket, 512);
        fputs($socket, $headers . "\r\n" . $body . "\r\n.\r\n");
        $dataResponse = fgets($socket, 512);
        fputs($socket, "QUIT\r\n");
        fclose($socket);

        if (strpos($dataResponse, '250') !== false) {
            return true;
        }
        return "Email send failed: $dataResponse";

    } catch (Exception $e) {
        return "Email error: " . $e->getMessage();
    }
}

/**
 * Build the verification code email HTML
 */
function buildVerificationEmail(string $name, string $code, string $expiresIn = '15 minutes'): string
{
    return "
<!DOCTYPE html>
<html>
<head><meta charset='UTF-8'></head>
<body style='margin:0;padding:0;background:#f4f6f8;font-family:Arial,sans-serif'>
  <table width='100%' cellpadding='0' cellspacing='0' style='background:#f4f6f8;padding:40px 0'>
    <tr><td align='center'>
      <table width='560' cellpadding='0' cellspacing='0'
             style='background:#ffffff;border-radius:12px;overflow:hidden;box-shadow:0 2px 12px rgba(0,0,0,0.08)'>

        <!-- Header -->
        <tr>
          <td style='background:#1F4E79;padding:32px 40px;text-align:center'>
            <div style='font-size:28px;font-weight:800;color:#ffffff;letter-spacing:-0.5px'>
              🛡️ FraudGuard
            </div>
            <div style='font-size:13px;color:rgba(255,255,255,0.7);margin-top:6px'>
              Financial Security Platform — Uganda
            </div>
          </td>
        </tr>

        <!-- Body -->
        <tr>
          <td style='padding:40px'>
            <p style='font-size:17px;font-weight:700;color:#1F4E79;margin:0 0 12px'>
              Hello, $name 👋
            </p>
            <p style='font-size:15px;color:#444;line-height:1.7;margin:0 0 24px'>
              We received a request to reset the password for your FraudGuard account.
              Use the verification code below to proceed. The code expires in
              <strong>$expiresIn</strong>.
            </p>

            <!-- Code Box -->
            <div style='background:#EBF3FB;border:2px dashed #2E75B6;border-radius:12px;
                        padding:24px;text-align:center;margin:0 0 28px'>
              <div style='font-size:11px;text-transform:uppercase;letter-spacing:2px;
                          color:#2E75B6;font-weight:700;margin-bottom:10px'>
                Your Verification Code
              </div>
              <div style='font-size:48px;font-weight:900;letter-spacing:12px;
                          color:#1F4E79;font-family:Courier New,monospace'>
                $code
              </div>
              <div style='font-size:12px;color:#888;margin-top:10px'>
                This code expires in $expiresIn
              </div>
            </div>

            <!-- Security notice -->
            <div style='background:#FFF8E7;border-left:4px solid #BF8F00;
                        border-radius:0 8px 8px 0;padding:14px 16px;margin-bottom:24px'>
              <strong style='color:#BF8F00;font-size:13px'>⚠️ Security Notice</strong><br>
              <span style='font-size:13px;color:#666'>
                If you did not request a password reset, please ignore this email.
                Your account remains secure. Never share this code with anyone.
              </span>
            </div>

            <p style='font-size:13px;color:#999;margin:0'>
              This email was sent from FraudGuard Uganda — Kampala International University.
            </p>
          </td>
        </tr>

        <!-- Footer -->
        <tr>
          <td style='background:#f8f9fb;padding:20px 40px;text-align:center;
                     border-top:1px solid #e8ecf0'>
            <p style='font-size:12px;color:#aaa;margin:0'>
              © 2026 FraudGuard Uganda | Kampala International University<br>
              This is an automated message — please do not reply to this email.
            </p>
          </td>
        </tr>

      </table>
    </td></tr>
  </table>
</body>
</html>";
}

/**
 * Build the password changed confirmation email
 */
function buildPasswordChangedEmail(string $name): string
{
    $time = date('d M Y H:i') . ' EAT';
    return "
<!DOCTYPE html>
<html>
<head><meta charset='UTF-8'></head>
<body style='margin:0;padding:0;background:#f4f6f8;font-family:Arial,sans-serif'>
  <table width='100%' cellpadding='0' cellspacing='0' style='background:#f4f6f8;padding:40px 0'>
    <tr><td align='center'>
      <table width='560' cellpadding='0' cellspacing='0'
             style='background:#ffffff;border-radius:12px;overflow:hidden;box-shadow:0 2px 12px rgba(0,0,0,0.08)'>
        <tr>
          <td style='background:#1F4E79;padding:32px 40px;text-align:center'>
            <div style='font-size:28px;font-weight:800;color:#ffffff'>🛡️ FraudGuard</div>
            <div style='font-size:13px;color:rgba(255,255,255,0.7);margin-top:6px'>Financial Security Platform</div>
          </td>
        </tr>
        <tr>
          <td style='padding:40px'>
            <p style='font-size:17px;font-weight:700;color:#1F4E79;margin:0 0 12px'>Hello, $name</p>
            <div style='background:#E2EFDA;border-left:4px solid #375623;border-radius:0 8px 8px 0;padding:16px;margin-bottom:24px'>
              <strong style='color:#375623;font-size:14px'>✅ Password Changed Successfully</strong><br>
              <span style='font-size:13px;color:#555;margin-top:4px;display:block'>
                Your FraudGuard account password was changed on <strong>$time</strong>.
              </span>
            </div>
            <p style='font-size:14px;color:#444;line-height:1.7'>
              If you made this change, no further action is required.<br>
              If you did NOT make this change, please contact support immediately and secure your account.
            </p>
          </td>
        </tr>
        <tr>
          <td style='background:#f8f9fb;padding:20px 40px;text-align:center;border-top:1px solid #e8ecf0'>
            <p style='font-size:12px;color:#aaa;margin:0'>© 2026 FraudGuard Uganda | KIU</p>
          </td>
        </tr>
      </table>
    </td></tr>
  </table>
  <script src="js/realtime.js"></script>
</body>
</html>";
}
