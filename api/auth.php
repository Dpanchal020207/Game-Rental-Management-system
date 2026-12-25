<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

$conn = getDbConnection();
$body = getJsonBody();
$action = (string)($_GET['action'] ?? $body['action'] ?? '');

function sendHttpsJsonPost(string $url, array $payload, array $headers = []): array {
    $json = json_encode($payload);
    $allHeaders = array_merge(['Content-Type: application/json', 'Accept: application/json'], $headers);
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $json,
            CURLOPT_HTTPHEADER => $allHeaders,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_CONNECTTIMEOUT => 8,
        ]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        return ['ok' => ($err === '' && $code >= 200 && $code < 300), 'code' => $code, 'body' => (string)$body, 'error' => $err];
    }
    $ctx = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => implode("\r\n", $allHeaders) . "\r\n",
            'content' => $json,
            'timeout' => 15,
            'ignore_errors' => true,
        ],
    ]);
    $body = @file_get_contents($url, false, $ctx);
    return ['ok' => ($body !== false), 'code' => $body !== false ? 200 : 0, 'body' => (string)$body, 'error' => ''];
}

function sendTransactionalEmailHttps(string $toEmail, string $toName, string $subject, string $htmlBody, string $plainBody): array {
    // 1. Google Apps Script HTTPS Relay (Free, no custom domain, works on Render Free port 443!)
    $webhookUrl = trim((string)(getenv('EMAIL_WEBHOOK_URL') ?: ''));
    if ($webhookUrl !== '') {
        $secret = trim((string)(getenv('EMAIL_WEBHOOK_SECRET') ?: ''));
        $res = sendHttpsJsonPost($webhookUrl, [
            'secret' => $secret,
            'to' => $toEmail,
            'name' => $toName,
            'subject' => $subject,
            'html' => $htmlBody,
            'text' => $plainBody,
        ]);
        if ($res['ok']) {
            $parsed = json_decode($res['body'], true);
            if (is_array($parsed) && ($parsed['success'] ?? false) === true) {
                return ['sent' => true, 'provider' => 'webhook'];
            }
            $wErr = is_array($parsed) ? (string)($parsed['error'] ?? 'Webhook returned success=false') : 'Invalid JSON response from email webhook';
            return ['sent' => false, 'provider' => 'webhook', 'error' => $wErr];
        }
        return ['sent' => false, 'provider' => 'webhook', 'error' => $res['error'] ?: ('HTTP ' . $res['code'])];
    }

    // 2. Brevo HTTPS API (requires verified sender domain)
    $brevoKey = trim((string)(getenv('BREVO_API_KEY') ?: ''));
    if ($brevoKey !== '') {
        $fromEmail = trim((string)(getenv('MAIL_FROM') ?: 'noreply@onyxplay.app'));
        $fromName = trim((string)(getenv('MAIL_FROM_NAME') ?: 'ONYXPLAY'));
        $res = sendHttpsJsonPost('https://api.brevo.com/v3/smtp/email', [
            'sender' => ['name' => $fromName, 'email' => $fromEmail],
            'to' => [['email' => $toEmail, 'name' => $toName]],
            'subject' => $subject,
            'htmlContent' => $htmlBody,
            'textContent' => $plainBody,
        ], ['api-key: ' . $brevoKey]);
        return ['sent' => $res['ok'], 'provider' => 'brevo', 'error' => $res['ok'] ? '' : ($res['error'] ?: ('HTTP ' . $res['code']))];
    }

    // 3. Resend HTTPS API (requires verified sender domain)
    $resendKey = trim((string)(getenv('RESEND_API_KEY') ?: ''));
    if ($resendKey !== '') {
        $fromEmail = trim((string)(getenv('MAIL_FROM') ?: 'onboarding@resend.dev'));
        $fromName = trim((string)(getenv('MAIL_FROM_NAME') ?: 'ONYXPLAY'));
        $res = sendHttpsJsonPost('https://api.resend.com/emails', [
            'from' => "{$fromName} <{$fromEmail}>",
            'to' => [$toEmail],
            'subject' => $subject,
            'html' => $htmlBody,
            'text' => $plainBody,
        ], ['Authorization: Bearer ' . $resendKey]);
        return ['sent' => $res['ok'], 'provider' => 'resend', 'error' => $res['ok'] ? '' : ($res['error'] ?: ('HTTP ' . $res['code']))];
    }

    return ['sent' => false, 'provider' => 'none', 'error' => 'No HTTPS email provider configured'];
}

// Send OTP via HTTPS Email API (Render-safe!) or local SMTP fallback without PHP sessions
function sendApiOtp(mysqli $conn, int $userId, bool $ignoreCooldown = false): array {
    $stmt = mysqli_prepare($conn, 'SELECT id, name, email, phone, otp_expires_at FROM users WHERE id = ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $user = $res ? mysqli_fetch_assoc($res) : null;
    mysqli_stmt_close($stmt);

    if (!$user) {
        return ['success' => false, 'message' => 'User not found.'];
    }

    // Approximate cooldown check from otp_expires_at
    if (!$ignoreCooldown && !empty($user['otp_expires_at'])) {
        $expiresTs = strtotime((string)$user['otp_expires_at']);
        $sentTs = $expiresTs - API_OTP_EXPIRATION_SECONDS;
        $elapsed = time() - $sentTs;
        if ($elapsed >= 0 && $elapsed < API_OTP_COOLDOWN_SECONDS) {
            $wait = API_OTP_COOLDOWN_SECONDS - $elapsed;
            return [
                'success' => false,
                'message' => "Please wait {$wait}s before requesting another OTP.",
                'resend_cooldown' => $wait,
            ];
        }
    }

    $otpCode = (string)random_int(100000, 999999);
    $expiresTs = time() + API_OTP_EXPIRATION_SECONDS;
    $expiresAt = date('Y-m-d H:i:s', $expiresTs);

    $up = mysqli_prepare($conn, 'UPDATE users SET otp_code = ?, otp_expires_at = ? WHERE id = ?');
    mysqli_stmt_bind_param($up, 'ssi', $otpCode, $expiresAt, $userId);
    mysqli_stmt_execute($up);
    mysqli_stmt_close($up);

    $subject = "ONYXPLAY OTP Code: $otpCode";
    $plainBody = "Hello {$user['name']},\n\nYour 6-digit ONYXPLAY verification code is: $otpCode\nThis code is valid for 5 minutes.\n\nIf you did not request this code, ignore this email.\n- ONYXPLAY Rentals";
    $htmlBody = "<div style='font-family:Arial,sans-serif;max-width:480px;margin:0 auto;padding:24px;border:1px solid #e2e8f0;border-radius:10px;background:#ffffff;color:#0f172a;'>"
        . "<h2 style='margin:0 0 12px;color:#0284c7;'>ONYXPLAY Verification Code</h2>"
        . "<p style='font-size:14px;margin:0 0 16px;'>Hello <strong>" . htmlspecialchars($user['name']) . "</strong>,</p>"
        . "<p style='font-size:14px;margin:0 0 12px;'>Use the code below to verify your ONYXPLAY account:</p>"
        . "<div style='font-size:32px;font-weight:700;letter-spacing:6px;padding:14px;background:#f1f5f9;border-radius:8px;text-align:center;color:#0f172a;margin:16px 0;'>$otpCode</div>"
        . "<p style='font-size:12px;color:#64748b;margin:0;'>Valid for 5 minutes (expires at " . date('h:i A', $expiresTs) . "). If you did not request this, you can safely ignore this email.</p>"
        . "</div>";

    // Try HTTPS Email API first (works on Render Free Tier!)
    $httpsRes = sendTransactionalEmailHttps((string)$user['email'], (string)$user['name'], $subject, $htmlBody, $plainBody);
    $emailSent = !empty($httpsRes['sent']);
    $provider = $httpsRes['provider'];

    // Fallback to local PHPMailer SMTP (XAMPP / paid hosts with open port 587)
    if (!$emailSent && $provider === 'none') {
        $smtpFile = dirname(__DIR__) . '/smtp_config.php';
        if (file_exists($smtpFile)) {
            try {
                ob_start();
                require_once $smtpFile;
                if (function_exists('getMailer')) {
                    $mail = getMailer();
                    $mail->CharSet = 'UTF-8';
                    $mail->addAddress($user['email'], $user['name']);
                    $mail->isHTML(true);
                    $mail->Subject = $subject;
                    $mail->AltBody = $plainBody;
                    $mail->Body = $htmlBody;
                    $emailSent = (bool)$mail->send();
                    $provider = 'smtp';
                }
                ob_end_clean();
            } catch (Throwable $e) {
                if (ob_get_level() > 0) ob_end_clean();
                $emailSent = false;
            }
        }
    }

    // Write local log matching existing otp_log.txt convention
    $logLine = sprintf(
        "[%s] API OTP for %s (%s): %s | email_sent=%s | provider=%s\n",
        date('Y-m-d H:i:s'),
        $user['email'],
        $user['phone'],
        $otpCode,
        $emailSent ? 'yes' : 'no',
        $provider
    );
    @file_put_contents(dirname(__DIR__) . '/otp_log.txt', $logLine, FILE_APPEND);

    return [
        'success' => true,
        'email_sent' => $emailSent,
        'provider' => $provider,
        'expires_in' => API_OTP_EXPIRATION_SECONDS,
        'resend_cooldown' => API_OTP_COOLDOWN_SECONDS,
        'message' => $emailSent
            ? 'OTP sent to your registered email address.'
            : 'OTP created, but email delivery is not configured on the server yet. Please ask admin to set EMAIL_WEBHOOK_URL on Render.',
    ];
}

function maskEmail(string $email): string {
    $parts = explode('@', $email, 2);
    if (count($parts) !== 2) {
        return $email;
    }
    [$local, $domain] = $parts;
    $len = strlen($local);
    $masked = $len <= 2 ? substr($local, 0, 1) . '*' : substr($local, 0, 2) . str_repeat('*', max(1, $len - 2));
    return $masked . '@' . $domain;
}

switch ($action) {
    case 'login':
        $email = trim((string)getRequestParam($body, 'email', ''));
        $password = (string)getRequestParam($body, 'password', '');
        $deviceName = (string)getRequestParam($body, 'device_name', 'mobile-app');

        if ($email === '' || $password === '') {
            jsonError('Email and password are required.', 422);
        }

        $stmt = mysqli_prepare($conn, 'SELECT id, role, name, email, phone, password, is_verified, is_deleted FROM users WHERE email = ? LIMIT 1');
        mysqli_stmt_bind_param($stmt, 's', $email);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $user = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($stmt);

        if (!$user || !verifyPasswordCompatible($password, (string)$user['password'])) {
            jsonError('Invalid email or password.', 401);
        }
        if (!empty($user['is_deleted'])) {
            jsonError('This account has been deactivated by admin.', 403);
        }

        // Permanent 2FA OTP for customers (matches login.php behavior)
        $permanentOtp = true;
        $requiresOtp = ($user['role'] === 'customer') && ($permanentOtp || (int)$user['is_verified'] === 0);

        if ($requiresOtp) {
            $otpResult = sendApiOtp($conn, (int)$user['id'], true);
            jsonResponse([
                'success' => true,
                'requires_otp' => true,
                'email_sent' => !empty($otpResult['email_sent']),
                'user_id' => (int)$user['id'],
                'email_masked' => maskEmail((string)$user['email']),
                'expires_in' => $otpResult['expires_in'] ?? API_OTP_EXPIRATION_SECONDS,
                'resend_cooldown' => $otpResult['resend_cooldown'] ?? API_OTP_COOLDOWN_SECONDS,
                'message' => $otpResult['message'] ?? 'OTP sent.',
            ]);
        }

        $token = issueApiToken($conn, (int)$user['id'], $deviceName);
        jsonResponse([
            'success' => true,
            'requires_otp' => false,
            'token' => $token,
            'user' => [
                'id' => (int)$user['id'],
                'role' => $user['role'],
                'name' => $user['name'],
                'email' => $user['email'],
                'phone' => $user['phone'],
                'is_verified' => (int)$user['is_verified'] === 1,
            ],
        ]);
        break;

    case 'register':
        $name = trim((string)getRequestParam($body, 'name', ''));
        $email = trim((string)getRequestParam($body, 'email', ''));
        $phone = trim((string)getRequestParam($body, 'phone', ''));
        $password = (string)getRequestParam($body, 'password', '');
        $confirmPassword = (string)getRequestParam($body, 'confirm_password', '');

        if (!preg_match('/^[a-zA-Z\s]+$/', $name)) {
            jsonError('Invalid name. Only letters and spaces are allowed.', 422);
        }
        if (!isValidEmailDomain($email)) {
            jsonError('Please use a valid email address (Gmail, Outlook, Yahoo, @utu.ac.in, etc.).', 422);
        }
        if (!preg_match('/^[6-9][0-9]{9}$/', $phone)) {
            jsonError('Invalid phone number. Must be 10 digits starting with 6, 7, 8, or 9.', 422);
        }
        if (strlen($password) < 6) {
            jsonError('Password must be at least 6 characters long.', 422);
        }
        if ($password !== $confirmPassword) {
            jsonError('Passwords do not match.', 422);
        }

        $chk = mysqli_prepare($conn, 'SELECT id, is_verified, is_deleted FROM users WHERE email = ? LIMIT 1');
        mysqli_stmt_bind_param($chk, 's', $email);
        mysqli_stmt_execute($chk);
        $chkRes = mysqli_stmt_get_result($chk);
        $existing = $chkRes ? mysqli_fetch_assoc($chkRes) : null;
        mysqli_stmt_close($chk);

        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

        if ($existing) {
            if (!empty($existing['is_deleted'])) {
                jsonError('This account has been deactivated by admin. Please contact support.', 403);
            }
            if ((int)$existing['is_verified'] === 0) {
                $userId = (int)$existing['id'];
                $up = mysqli_prepare($conn, 'UPDATE users SET name = ?, phone = ?, password = ? WHERE id = ?');
                mysqli_stmt_bind_param($up, 'sssi', $name, $phone, $hashedPassword, $userId);
                mysqli_stmt_execute($up);
                mysqli_stmt_close($up);
            } else {
                jsonError('An account with this email already exists. Please login.', 409);
            }
        } else {
            $ins = mysqli_prepare($conn, "INSERT INTO users (role, name, email, phone, password, is_verified) VALUES ('customer', ?, ?, ?, ?, 0)");
            mysqli_stmt_bind_param($ins, 'ssss', $name, $email, $phone, $hashedPassword);
            if (!mysqli_stmt_execute($ins)) {
                mysqli_stmt_close($ins);
                jsonError('Registration failed. Please try again.', 500);
            }
            $userId = (int)mysqli_insert_id($conn);
            mysqli_stmt_close($ins);
        }

        $otpResult = sendApiOtp($conn, $userId, true);
        jsonResponse([
            'success' => true,
            'requires_otp' => true,
            'email_sent' => !empty($otpResult['email_sent']),
            'user_id' => $userId,
            'email_masked' => maskEmail($email),
            'expires_in' => $otpResult['expires_in'] ?? API_OTP_EXPIRATION_SECONDS,
            'resend_cooldown' => $otpResult['resend_cooldown'] ?? API_OTP_COOLDOWN_SECONDS,
            'message' => $otpResult['message'] ?? 'Account created. Please verify OTP.',
        ], 201);
        break;

    case 'verify_otp':
        $userId = (int)getRequestParam($body, 'user_id', 0);
        $otp = trim((string)getRequestParam($body, 'otp', ''));
        $deviceName = (string)getRequestParam($body, 'device_name', 'mobile-app');

        if ($userId <= 0 || !preg_match('/^\d{6}$/', $otp)) {
            jsonError('Please enter a valid 6-digit OTP.', 422);
        }

        $stmt = mysqli_prepare($conn, 'SELECT id, role, name, email, phone, otp_code, otp_expires_at, is_deleted FROM users WHERE id = ? LIMIT 1');
        mysqli_stmt_bind_param($stmt, 'i', $userId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $user = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($stmt);

        if (!$user || !empty($user['is_deleted'])) {
            jsonError('Account not found or deactivated.', 404);
        }

        $expiryTs = !empty($user['otp_expires_at']) ? strtotime((string)$user['otp_expires_at']) : 0;
        if ($expiryTs > 0 && time() > $expiryTs) {
            jsonError('This OTP has expired. Please tap Resend OTP.', 410);
        }
        if (empty($user['otp_code']) || !hash_equals((string)$user['otp_code'], $otp)) {
            jsonError('Invalid OTP. Please check the code and try again.', 401);
        }

        $up = mysqli_prepare($conn, 'UPDATE users SET is_verified = 1, otp_code = NULL, otp_expires_at = NULL WHERE id = ?');
        mysqli_stmt_bind_param($up, 'i', $userId);
        mysqli_stmt_execute($up);
        mysqli_stmt_close($up);

        $token = issueApiToken($conn, $userId, $deviceName);
        jsonResponse([
            'success' => true,
            'message' => 'OTP verified successfully.',
            'token' => $token,
            'user' => [
                'id' => (int)$user['id'],
                'role' => $user['role'],
                'name' => $user['name'],
                'email' => $user['email'],
                'phone' => $user['phone'],
                'is_verified' => true,
            ],
        ]);
        break;

    case 'resend_otp':
        $userId = (int)getRequestParam($body, 'user_id', 0);
        if ($userId <= 0) {
            jsonError('Invalid user ID.', 422);
        }
        $result = sendApiOtp($conn, $userId, false);
        jsonResponse($result, $result['success'] ? 200 : 429);
        break;

    case 'forgot_password':
        $email = trim((string)getRequestParam($body, 'email', ''));
        if ($email === '') {
            jsonError('Email address is required.', 422);
        }
        $stmt = mysqli_prepare($conn, 'SELECT id, is_deleted FROM users WHERE email = ? LIMIT 1');
        mysqli_stmt_bind_param($stmt, 's', $email);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($stmt);

        if (!$row) {
            jsonError('No account found with this email address.', 404);
        }
        if (!empty($row['is_deleted'])) {
            jsonError('This account has been deactivated by admin.', 403);
        }
        jsonResponse([
            'success' => true,
            'message' => 'A password reset link has been sent to your email (simulated).',
        ]);
        break;

    case 'me':
        $user = requireAuth($conn);
        jsonResponse(['success' => true, 'user' => $user]);
        break;

    case 'update_profile':
        $user = requireAuth($conn);
        $name = trim((string)getRequestParam($body, 'name', ''));
        $phone = trim((string)getRequestParam($body, 'phone', ''));
        $newPassword = (string)getRequestParam($body, 'new_password', '');
        $confirmPassword = (string)getRequestParam($body, 'confirm_password', '');

        if (!preg_match('/^[a-zA-Z\s]+$/', $name)) {
            jsonError('Invalid name. Only letters and spaces are allowed.', 422);
        }
        if (!preg_match('/^[6-9][0-9]{9}$/', $phone)) {
            jsonError('Invalid phone number. Must be 10 digits starting with 6-9.', 422);
        }

        if ($newPassword !== '') {
            if (strlen($newPassword) < 6) {
                jsonError('New password must be at least 6 characters.', 422);
            }
            if ($newPassword !== $confirmPassword) {
                jsonError('Passwords do not match.', 422);
            }
            $hashed = password_hash($newPassword, PASSWORD_DEFAULT);
            $stmt = mysqli_prepare($conn, 'UPDATE users SET name = ?, phone = ?, password = ? WHERE id = ?');
            mysqli_stmt_bind_param($stmt, 'sssi', $name, $phone, $hashed, $user['id']);
        } else {
            $stmt = mysqli_prepare($conn, 'UPDATE users SET name = ?, phone = ? WHERE id = ?');
            mysqli_stmt_bind_param($stmt, 'ssi', $name, $phone, $user['id']);
        }

        if (!mysqli_stmt_execute($stmt)) {
            mysqli_stmt_close($stmt);
            jsonError('Failed to update profile.', 500);
        }
        mysqli_stmt_close($stmt);

        jsonResponse([
            'success' => true,
            'message' => 'Profile updated successfully!',
            'user' => array_merge($user, ['name' => $name, 'phone' => $phone]),
        ]);
        break;

    case 'logout':
        revokeApiToken($conn, getBearerToken());
        jsonResponse(['success' => true, 'message' => 'Logged out successfully.']);
        break;

    default:
        jsonError('Unknown auth action.', 404);
}
