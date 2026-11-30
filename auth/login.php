
<?php

require_once __DIR__ . '/../includes/init.php';

// Redirect already authenticated users
if (!empty($_SESSION['user_id'])) {
    redirect(dashboard_path($_SESSION['role']));
}

$error = '';

$success = $_SESSION['flash_success'] ?? '';
unset($_SESSION['flash_success']);

$emailValue = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {

        $error = 'Your form session has expired. Please refresh and try again.';

    } else {

        $email = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';

        $emailValue = $email;

        if ($email === '' || $password === '') {

            $error = 'Please enter your email and password.';

        } else {

            // Find the account by email
            $stmt = $pdo->prepare(
                "SELECT
                    id,
                    full_name,
                    email,
                    password_hash,
                    role,
                    department_id,
                    account_status
                 FROM users
                 WHERE email = :email
                 LIMIT 1"
            );

            $stmt->execute(['email' => $email]);

            $user = $stmt->fetch();

            // Verify password and account status
            if (
                $user &&
                password_verify($password, $user['password_hash']) &&
                $user['account_status'] === 'active'
            ) {

                // Protect against session fixation
                session_regenerate_id(true);

                // Store authenticated user information
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['full_name'] = $user['full_name'];
                $_SESSION['email'] = $user['email'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['department_id'] = $user['department_id'];

                // Send user to their appropriate dashboard
                redirect(dashboard_path($user['role']));

            } else {

                $error = 'Invalid email or password, or your account is unavailable.';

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

    <title>Login | SAMMS</title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/app.css">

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

        <h1>Welcome back</h1>

        <p class="muted">
            Log in to access your academic resources.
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
                    placeholder="Enter your email address"
                    required
                >

            </div>

            <div class="field">

                <label for="password">Password</label>

                <input
                    type="password"
                    id="password"
                    name="password"
                    placeholder="Enter your password"
                    required
                >

            </div>

            <button type="submit" class="btn">
                Log In
            </button>

        </form>

        <p class="auth-footer">
            <a href="<?= BASE_URL ?>/auth/forgot-password.php">Forgot your password?</a>
        </p>

        <p class="auth-footer">
            Don't have an account?
            <a href="<?= BASE_URL ?>/auth/register.php">Register here</a>
        </p>

        <p class="auth-footer">
            <a href="<?= BASE_URL ?>/">Back to Homepage</a>
        </p>

    </main>

</body>
</html>
