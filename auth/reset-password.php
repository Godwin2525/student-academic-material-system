<?php

require_once __DIR__ . '/../includes/init.php';

// Prevent reset tokens from being cached or sent as referrer information.
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

if (!empty($_SESSION['user_id'])) {
    redirect(dashboard_path($_SESSION['role']));
}

$error = '';
$token = '';
$tokenIsValid = false;

$submittedToken = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? ($_POST['token'] ?? '')
    : ($_GET['token'] ?? '');

if (is_string($submittedToken) && preg_match('/\A[a-f0-9]{64}\z/i', $submittedToken)) {
    $token = strtolower($submittedToken);

    try {
        $tokenCheck = $pdo->prepare(
            "SELECT id
             FROM password_resets
             WHERE token_hash = :token_hash
               AND used_at IS NULL
               AND expires_at > NOW()
             LIMIT 1"
        );
        $tokenCheck->execute([
            'token_hash' => hash('sha256', $token)
        ]);
        $tokenIsValid = (bool) $tokenCheck->fetchColumn();
    } catch (Throwable $exception) {
        error_log('SAMMS reset-token validation failed: ' . $exception->getMessage());
        $error = 'The password reset service is temporarily unavailable. Please try again later.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $error === '') {

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {

        $error = 'Your form session has expired. Please refresh and try again.';

    } elseif (!$tokenIsValid) {

        $error = 'This password reset link is invalid, expired or has already been used. Request a new link.';

    } else {

        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        $confirmPassword = is_string($_POST['confirm_password'] ?? null)
            ? $_POST['confirm_password']
            : '';

        if (strlen($password) < 8) {

            $error = 'Your new password must contain at least 8 characters.';

        } elseif ($password !== $confirmPassword) {

            $error = 'Your password confirmation does not match.';

        } else {

            try {

                $pdo->beginTransaction();

                // Lock the token row so it cannot be used twice concurrently.
                $tokenStmt = $pdo->prepare(
                    "SELECT id, user_id
                     FROM password_resets
                     WHERE token_hash = :token_hash
                       AND used_at IS NULL
                       AND expires_at > NOW()
                     LIMIT 1
                     FOR UPDATE"
                );
                $tokenStmt->execute([
                    'token_hash' => hash('sha256', $token)
                ]);
                $resetRecord = $tokenStmt->fetch();

                if (!$resetRecord) {

                    $pdo->rollBack();
                    $tokenIsValid = false;
                    $error = 'This password reset link is invalid, expired or has already been used. Request a new link.';

                } else {

                    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

                    if ($passwordHash === false) {
                        throw new RuntimeException('Password hashing failed.');
                    }

                    $updateUser = $pdo->prepare(
                        "UPDATE users
                         SET password_hash = :password_hash
                         WHERE id = :user_id"
                    );
                    $updateUser->execute([
                        'password_hash' => $passwordHash,
                        'user_id' => $resetRecord['user_id']
                    ]);

                    // Mark all outstanding reset links for this account as used.
                    $invalidateTokens = $pdo->prepare(
                        "UPDATE password_resets
                         SET used_at = NOW()
                         WHERE user_id = :user_id
                           AND used_at IS NULL"
                    );
                    $invalidateTokens->execute([
                        'user_id' => $resetRecord['user_id']
                    ]);

                    $pdo->commit();

                    $_SESSION['flash_success'] =
                        'Your password has been reset successfully. You can now log in with your new password.';

                    redirect('/auth/login.php');
                }

            } catch (Throwable $exception) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log('SAMMS password update failed: ' . $exception->getMessage());
                $error = 'Your password could not be reset. Please request a new reset link and try again.';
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
    <title>Reset Password | SAMMS</title>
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

        <h1>Set a new password</h1>
        <p class="muted">
            Choose a new password for your SAMMS account. Your reset link can only be used once.
        </p>

        <?php if ($error): ?>
            <div class="alert error">
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        <?php if ($tokenIsValid): ?>
            <form method="POST" action="">
                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION['csrf_token']) ?>"
                >
                <input
                    type="hidden"
                    name="token"
                    value="<?= e($token) ?>"
                >

                <div class="field">
                    <label for="password">New Password</label>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        minlength="8"
                        autocomplete="new-password"
                        placeholder="Enter your new password"
                        required
                    >
                </div>

                <div class="field">
                    <label for="confirm_password">Confirm New Password</label>
                    <input
                        type="password"
                        id="confirm_password"
                        name="confirm_password"
                        minlength="8"
                        autocomplete="new-password"
                        placeholder="Re-enter your new password"
                        required
                    >
                </div>

                <button type="submit" class="btn">Reset Password</button>
            </form>
        <?php else: ?>
            <?php if ($error === ''): ?>
                <div class="alert error">
                    This password reset link is invalid, expired or has already been used. Request a new link.
                </div>
            <?php endif; ?>

            <p class="auth-footer">
                <a href="<?= BASE_URL ?>/auth/forgot-password.php">Request a new reset link</a>
            </p>
        <?php endif; ?>

        <p class="auth-footer">
            <a href="<?= BASE_URL ?>/auth/login.php">Back to Login</a>
        </p>

    </main>

</body>
</html>
