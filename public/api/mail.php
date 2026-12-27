<?php
declare(strict_types=1);
require_once __DIR__.'/db.php';

function vora_app_url(): string {
    $configured = (string)(getenv('APP_URL') ?: (vora_config()['app_url'] ?? ''));
    if ($configured === '') $configured = PHP_SAPI === 'cli-server' && is_file(dirname(__DIR__, 2).'/.local/config.php') ? 'http://localhost:5173' : 'https://voramarkets.com.ng';
    $parts = parse_url($configured);
    if (!is_array($parts) || !isset($parts['scheme'], $parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment']) || !in_array(strtolower($parts['scheme']), ['http','https'], true) || ($parts['scheme'] !== 'https' && !in_array(strtolower($parts['host']), ['localhost','127.0.0.1'], true))) throw new RuntimeException('APP_URL must be a valid HTTPS site URL.');
    return rtrim($configured, '/');
}
function vora_mail_template(string $kind, array $data): array {
    $escape = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $name = trim((string)($data['name'] ?? '')) ?: 'there';
    $greeting = 'Hi '.$name.',';
    $safeName = $escape($greeting);
    $action = ''; $callout = ''; $note = ''; $label = ''; $url = '';
    if ($kind === 'verification') {
        $code = (string)($data['code'] ?? '');
        if (!preg_match('/^\d{4}$/D', $code)) throw new InvalidArgumentException('Invalid verification code.');
        $subject = 'Verify your email | VoraMarket';
        $title = 'Your store starts here.';
        $intro = 'Use this code to verify your email and continue setting up your store.';
        $callout = '<div style="margin:24px 0;padding:18px;text-align:center;border:1px solid #cce7d5;border-radius:12px;background:#f0f9f3;color:#075638;font-size:30px;font-weight:800;letter-spacing:9px;">'.$escape($code).'</div>';
        $note = 'This code expires in 10 minutes. If you didn’t request it, you can ignore this email.';
        $text = "$greeting\n\n$intro\n\nYour verification code: $code\n\n$note";
    } elseif ($kind === 'reset') {
        $url = (string)($data['url'] ?? '');
        if (!str_starts_with($url, vora_app_url().'/reset-password#token=')) throw new InvalidArgumentException('Invalid reset link.');
        $subject = 'Reset your password | VoraMarket';
        $title = 'Let’s get you back in.';
        $intro = 'We received a request to reset your VoraMarket password.';
        $label = 'Reset password';
        $note = 'This link expires in 30 minutes and can be used once. If you didn’t request it, you can ignore this email.';
        $text = "$greeting\n\n$intro\n\nReset your password: $url\n\n$note";
    } elseif ($kind === 'welcome') {
        $seller = ($data['role'] ?? '') === 'seller';
        $subject = 'Welcome to VoraMarket';
        $title = 'Welcome to VoraMarket.';
        $intro = $seller ? 'Your account is ready. Let’s bring your business and customers closer together.' : 'Your account is ready. Discover products and independent businesses you’ll love.';
        $label = $seller ? 'Continue setting up your store' : 'Explore the marketplace';
        $url = vora_app_url().($seller ? '/seller/onboarding' : '/marketplace');
        $note = 'We’re glad you’re here. Shop. Sell. Grow.';
        $text = "$greeting\n\n$intro\n\n$label: $url\n\n$note";
    } else throw new InvalidArgumentException('Unknown email template.');
    if ($label !== '') $action = '<table role="presentation" cellspacing="0" cellpadding="0" style="margin:24px 0;"><tr><td style="border-radius:24px;background:#087957;"><a href="'.$escape($url).'" style="display:inline-block;padding:14px 24px;color:#ffffff;text-decoration:none;font-size:14px;font-weight:700;">'.$escape($label).'</a></td></tr></table>';
    $safeTitle = $escape($title); $safeIntro = $escape($intro); $safeNote = $escape($note);
    $html = '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head><body style="margin:0;padding:0;background:#f3f7f4;color:#173b2c;font-family:Arial,Helvetica,sans-serif;"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f3f7f4;"><tr><td align="center" style="padding:28px 14px;"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;background:#ffffff;border:1px solid #dfece3;border-radius:16px;overflow:hidden;"><tr><td style="height:6px;background:#087957;font-size:0;line-height:0;">&nbsp;</td></tr><tr><td style="padding:28px 30px 12px;"><img src="cid:vora-logo" width="184" alt="VoraMarket" style="display:block;width:184px;max-width:100%;height:auto;border:0;"></td></tr><tr><td style="padding:20px 30px 30px;"><span style="font-size:11px;font-weight:700;letter-spacing:1.5px;color:#087957;">SHOP. SELL. GROW.</span><h1 style="margin:12px 0 20px;color:#103b2b;font-size:28px;line-height:1.15;">'.$safeTitle.'</h1><p style="font-size:15px;line-height:1.6;">'.$safeName.'</p><p style="font-size:15px;line-height:1.6;">'.$safeIntro.'</p>'.$callout.$action.'<p style="font-size:13px;line-height:1.6;color:#65796c;">'.$safeNote.'</p></td></tr><tr><td style="padding:20px 30px;background:#f7faf8;border-top:1px solid #e3eee6;color:#65796c;font-size:12px;line-height:1.5;">VoraMarket &nbsp; <span style="color:#d3b800;">●</span> &nbsp; Shop. Sell. Grow.<br>Need help? <a href="mailto:hello@voramarket.com" style="color:#087957;">Contact us</a></td></tr></table></td></tr></table></body></html>';
    return ['subject'=>$subject,'text'=>$text."\n\nVoraMarket · Shop. Sell. Grow.", 'html'=>$html];
}
function vora_send_mail(string $email, string $kind, array $data): bool {
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return false;
    try { $message = vora_mail_template($kind, $data); } catch (Throwable $e) { error_log('Vora email template error: '.$e->getMessage()); return false; }
    $local = PHP_SAPI === 'cli-server' && is_file(dirname(__DIR__, 2).'/.local/config.php');
    if (getenv('VORA_VERIFICATION_SMTP') === '1' || ($local && !getenv('VORA_VERIFICATION_MAIL_LOG') && getenv('SMTP_HOST') && getenv('SMTP_USER') && getenv('SMTP_PASS'))) {
        $process = proc_open(['yarn','node',dirname(__DIR__,2).'/scripts/send-verification.js'], [['pipe','r'],['pipe','w'],['pipe','w']], $pipes, dirname(__DIR__,2));
        if (!is_resource($process)) return false;
        fwrite($pipes[0], json_encode(['email'=>$email, ...$message], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)); fclose($pipes[0]);
        stream_get_contents($pipes[1]); fclose($pipes[1]);
        $error = stream_get_contents($pipes[2]); fclose($pipes[2]);
        $status = proc_close($process);
        if ($status !== 0) error_log('Vora email delivery failed: '.substr($error, 0, 300));
        return $status === 0;
    }
    if ($local && ($log = (getenv('VORA_VERIFICATION_MAIL_LOG') ?: dirname(__DIR__,2).'/.local/verification-mail.log'))) {
        $line = date('c')." To: $email".($kind === 'verification' ? ' Code: '.$data['code'] : '')." Type: $kind\n".$message['text']."\n\n";
        $old = umask(0077); $written = file_put_contents($log, $line, FILE_APPEND | LOCK_EX); umask($old);
        if ($written !== false) @chmod($log, 0600);
        return $written !== false;
    }
    $from = (string)(vora_config()['mail_from'] ?? '');
    $logo = @file_get_contents(dirname(__DIR__).'/images/vora-email-logo.png');
    if (!filter_var($from, FILTER_VALIDATE_EMAIL) || $logo === false) return false;
    $related = 'vora_'.bin2hex(random_bytes(16)); $alternative = 'vora_alt_'.bin2hex(random_bytes(16));
    $headers = "From: VoraMarket <$from>\r\nMIME-Version: 1.0\r\nContent-Type: multipart/related; boundary=\"$related\"";
    $body = "--$related\r\nContent-Type: multipart/alternative; boundary=\"$alternative\"\r\n\r\n--$alternative\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($message['text']))."\r\n--$alternative\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($message['html']))."\r\n--$alternative--\r\n--$related\r\nContent-Type: image/png\r\nContent-Transfer-Encoding: base64\r\nContent-ID: <vora-logo>\r\nContent-Disposition: inline; filename=\"vora-logo.png\"\r\n\r\n".chunk_split(base64_encode($logo))."\r\n--$related--\r\n";
    return mail($email, $message['subject'], $body, $headers);
}
