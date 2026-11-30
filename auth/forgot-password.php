<?php

require_once __DIR__ . '/../includes/init.php';

// Password recovery is available to visitors who are not already signed in.
if (!empty($_SESSION['user_id'])) {
    redirect(dashboard_path($_SESSION['role']));
}

$success = '';
$error = '';
$emailValue = '';
$developmentResetUrl = '';

// Only reveal a reset URL in a genuinely local XAMPP session.
$requestHost = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
$requestHost = preg_replace('/:\d+$/', '', $requestHost);
$remoteAddress = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
$isLocalDevelopment =
    defined('APP_ENV') &&
    APP_ENV === 'development' &&
    in_array($requestHost, ['localhost', '127.0.0.1', '[::1]'], true) &&
    in_array($remoteAddress, ['127.0.0.1', '::1'], true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {

        $error = 'Your form session has expired. Please refresh and try again.';

    } else {

        $email = strtolower(trim(
            is_string($_POST['email'] ?? null) ? $_POST['email'] : ''
        ));
        $emailValue = $email;

        if (
            $email === '' ||
            strlen($email) > 190 ||
            !filter_var($email, FILTER_VALIDATE_EMAIL)
        ) {

            $error = 'Please enter a valid registered email address.';

        } else {

            // Keep this response generic to prevent account/email discovery.
            $success = 'If an account exists for that email address, password reset instructions will be sent.';

            try {

                // Remove expired or already-used reset records.
                $pdo->exec(
                    "DELETE FROM password_resets
                     WHERE expires_at <= NOW() OR used_at IS NOT NULL"
                );

                $userStmt = $pdo->prepare(
                    "SELECT id, email, full_name
                     FROM users
                     WHERE email = :email
                     LIMIT 1"
                );
                $userStmt->execute(['email' => $email]);
                $user = $userStmt->fetch();

                if ($user) {

                    // Allow a maximum of one new request per account per minute.
                    $recentRequest = $pdo->prepare(
                        "SELECT id
                         FROM password_resets
                         WHERE user_id = :user_id
                           AND created_at >= DATE_SUB(NOW(), INTERVAL 1 MINUTE)
                         ORDER BY id DESC
                         LIMIT 1"
                    );
                    $recentRequest->execute(['user_id' => $user['id']]);
                    $canCreateRequest = !$recentRequest->fetchColumn();

                    if ($canCreateRequest) {

                        // Invalidate any older token belonging to this account.
                        $deleteOld = $pdo->prepare(
                            "DELETE FROM password_resets WHERE user_id = :user_id"
                        );
                        $deleteOld->execute(['user_id' => $user['id']]);

                        // Generate a random token; store only its SHA-256 hash.
                        $token = bin2hex(random_bytes(32));
                        $tokenHash = hash('sha256', $token);

                        $insert = $pdo->prepare(
                            "INSERT INTO password_resets (
                                user_id,
                                token_hash,
                                expires_at
                             ) VALUES (
                                :user_id,
                                :token_hash,
                                DATE_ADD(NOW(), INTERVAL 30 MINUTE)
                             )"
                        );
                        $insert->execute([
                            'user_id' => $user['id'],
                            'token_hash' => $tokenHash
                        ]);

                        $resetUrl = APP_URL
                            . '/auth/reset-password.php?token='
                            . rawurlencode($token);

                        // Send the reset instructions through authenticated Gmail SMTP.
                        // On localhost, also show the one-time link as a testing fallback.
                        require_once __DIR__ . '/../includes/mailer.php';

                        $subject = 'Reset your SAMMS password';
                        $safeName = htmlspecialchars(
                            (string) $user['full_name'],
                            ENT_QUOTES | ENT_SUBSTITUTE,
                            'UTF-8'
                        );
                        $safeResetUrl = htmlspecialchars(
                            $resetUrl,
                            ENT_QUOTES | ENT_SUBSTITUTE,
                            'UTF-8'
                        );

                        $htmlMessage = '<!doctype html>'
                            . '<html lang="en"><head><meta charset="UTF-8"></head>'
                            . '<body style="font-family:Arial,sans-serif;line-height:1.6;color:#222;">'
                            . '<h2>Reset your SAMMS password</h2>'
                            . '<p>Hello ' . $safeName . ',</p>'
                            . '<p>We received a request to reset your SAMMS password.</p>'
                            . '<p>Use the button below within <strong>30 minutes</strong> to choose a new password:</p>'
                            . '<p><a href="' . $safeResetUrl . '" '
                            . 'style="display:inline-block;padding:12px 20px;background:#174ea6;color:#fff;'
                            . 'text-decoration:none;border-radius:5px;">Reset my password</a></p>'
                            . '<p>If the button does not work, copy and paste this link into your browser:</p>'
                            . '<p style="overflow-wrap:anywhere;">' . $safeResetUrl . '</p>'
                            . '<p>This link can only be used once. If you did not request this change, '
                            . 'you can ignore this email.</p>'
                            . '<p>Regards,<br>SAMMS Academic Resource Portal</p>'
                            . '</body></html>';

                        $plainMessage = "Hello {$user['full_name']},\n\n"
                            . "We received a request to reset your SAMMS password.\n"
                            . "Open the link below within 30 minutes to choose a new password:\n\n"
                            . $resetUrl . "\n\n"
                            . "This link can only be used once. If you did not request this change, "
                            . "you can ignore this email.\n\n"
                            . "SAMMS Academic Resource Portal\n";

                        $mailSent = samms_send_email(
                            (string) $user['email'],
                            (string) $user['full_name'],
                            $subject,
                            $htmlMessage,
                            $plainMessage
                        );

                        if (!$mailSent) {
                            error_log(
                                'SAMMS password reset email delivery failed for user ID '
                                . (int) $user['id']
                            );
                        }

                        if ($isLocalDevelopment) {
                            $developmentResetUrl = $resetUrl;
                        }
                    }
                }

            } catch (Throwable $exception) {

                error_log(
                    'SAMMS password reset request failed: '
                    . $exception->getMessage()
                );

                // Keep the same public response to avoid revealing account details.
            }
        }
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="referrer" content="no-referrer">
    <title>Forgot Password | SAMMS</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/app.css">
</head>
<body class="auth-page">

    <main class="auth-card">

        <div class="brand">
            <img class="brand-logo" src="<?= BASE_URL ?>/assets/images/samms-logo.png" alt="SAMMS logo">
            <div>
                <strong>SAMMS</strong>
                <small>Academic Resource Portal</small>
            </div>
        </div>

        <h1>Forgot your password?</h1>
        <p class="muted">
            Enter the email address linked to your SAMMS account. We will help you reset your password.
        </p>

        <?php if ($success): ?>
            <div class="alert success">
                <?= e($success) ?>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert error">
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        <?php if ($developmentResetUrl): ?>
            <div class="alert success">
                <strong>Local development reset link</strong><br>
                This link is shown only when SAMMS is accessed locally on this computer.
                It expires in 30 minutes and can be used once.
                <p style="margin-bottom:0; overflow-wrap:anywhere;">
                    <a href="<?= e($developmentResetUrl) ?>">Open password reset page</a>
                </p>
            </div>
        <?php endif; ?>

        <form method="POST" action="">
            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION['csrf_token']) ?>"
            >

            <div class="field">
                <label for="email">Email Address</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    value="<?= e($emailValue) ?>"
                    placeholder="Enter your registered email address"
                    maxlength="190"
                    autocomplete="email"
                    required
                >
            </div>

            <button type="submit" class="btn">Request Password Reset</button>
        </form>

        <p class="auth-footer">
            Remembered your password?
            <a href="<?= BASE_URL ?>/auth/login.php">Back to Login</a>
        </p>

        <p class="auth-footer">
            <a href="<?= BASE_URL ?>/">Back to Homepage</a>
        </p>

    </main>

</body>
</html>
