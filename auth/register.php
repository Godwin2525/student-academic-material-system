
<?php

require_once __DIR__ . '/../includes/init.php';

// Only visitors can register
if (!empty($_SESSION['user_id'])) {
    redirect(dashboard_path($_SESSION['role']));
}

$error = '';

// Get available departments from the database
$departments = $pdo->query(
    "SELECT id, department_name
     FROM departments
     ORDER BY department_name ASC"
)->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Verify form security token
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {

        $error = 'Your form session has expired. Please refresh and try again.';

    } else {

        $fullName = trim($_POST['full_name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $matricNumber = strtoupper(trim($_POST['matric_number'] ?? ''));
        $departmentId = filter_var(
            $_POST['department_id'] ?? '',
            FILTER_VALIDATE_INT
        );

        $password = $_POST['password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        // Validate required information
        if (
            $fullName === '' ||
            $email === '' ||
            $matricNumber === '' ||
            !$departmentId ||
            $password === '' ||
            $confirmPassword === ''
        ) {

            $error = 'Please complete all required fields.';

        } elseif (strlen($fullName) > 150) {

            $error = 'Your name is too long.';

        } elseif (
            strlen($email) > 190 ||
            !filter_var($email, FILTER_VALIDATE_EMAIL)
        ) {

            $error = 'Please enter a valid email address.';

        } elseif (strlen($matricNumber) > 60) {

            $error = 'Please check your matriculation number.';

        } elseif (strlen($password) < 8) {

            $error = 'Your password must contain at least 8 characters.';

        } elseif ($password !== $confirmPassword) {

            $error = 'Your passwords do not match.';

        } else {

            // Confirm the selected department exists
            $departmentCheck = $pdo->prepare(
                "SELECT id FROM departments WHERE id = ?"
            );

            $departmentCheck->execute([$departmentId]);

            if (!$departmentCheck->fetch()) {

                $error = 'Please select a valid department.';

            } else {

                // Check for existing email or matric number
                $duplicateCheck = $pdo->prepare(
                    "SELECT id
                     FROM users
                     WHERE email = :email
                        OR matric_number = :matric
                     LIMIT 1"
                );

                $duplicateCheck->execute([
                    'email' => $email,
                    'matric' => $matricNumber
                ]);

                if ($duplicateCheck->fetch()) {

                    $error = 'This email address or matric number is already registered.';

                } else {

                    try {

                        // Securely hash the password
                        $passwordHash = password_hash(
                            $password,
                            PASSWORD_DEFAULT
                        );

                        // Public registration always creates a student
                        $insert = $pdo->prepare(
                            "INSERT INTO users (
                                full_name,
                                email,
                                password_hash,
                                role,
                                department_id,
                                matric_number,
                                account_status
                            ) VALUES (
                                :full_name,
                                :email,
                                :password_hash,
                                'student',
                                :department_id,
                                :matric_number,
                                'active'
                            )"
                        );

                        $insert->execute([
                            'full_name' => $fullName,
                            'email' => $email,
                            'password_hash' => $passwordHash,
                            'department_id' => $departmentId,
                            'matric_number' => $matricNumber
                        ]);

                        // Show success message on login page
                        $_SESSION['flash_success'] =
                            'Registration successful! You can now log in.';

                        redirect('/auth/login.php');

                    } catch (PDOException $e) {

                        error_log($e->getMessage());

                        $error = 'Registration could not be completed. Please try again.';
                    }
                }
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

    <title>Student Registration | SAMMS</title>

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

        <h1>Create your student account</h1>

        <p class="muted">
            Register to access your academic learning materials.
        </p>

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

                <label for="full_name">Full Name</label>

                <input
                    type="text"
                    id="full_name"
                    name="full_name"
                    value="<?= e($_POST['full_name'] ?? '') ?>"
                    placeholder="Enter your full name"
                    maxlength="150"
                    required
                >

            </div>

            <div class="field">

                <label for="email">Email Address</label>

                <input
                    type="email"
                    id="email"
                    name="email"
                    value="<?= e($_POST['email'] ?? '') ?>"
                    placeholder="Enter your email address"
                    required
                >

            </div>

            <div class="field">

                <label for="matric_number">Matriculation Number</label>

                <input
                    type="text"
                    id="matric_number"
                    name="matric_number"
                    value="<?= e($_POST['matric_number'] ?? '') ?>"
                    placeholder="Enter your matric number"
                    maxlength="60"
                    required
                >

            </div>

            <div class="field">

                <label for="department_id">Department</label>

                <select
                    id="department_id"
                    name="department_id"
                    required
                >

                    <option value="">Select your department</option>

                    <?php foreach ($departments as $department): ?>

                        <option
                            value="<?= e($department['id']) ?>"
                            <?= (string)($department['id']) ===
                                (string)($_POST['department_id'] ?? '')
                                ? 'selected' : '' ?>
                        >
                            <?= e($department['department_name']) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="field">

                <label for="password">Password</label>

                <input
                    type="password"
                    id="password"
                    name="password"
                    placeholder="Minimum 8 characters"
                    minlength="8"
                    required
                >

            </div>

            <div class="field">

                <label for="confirm_password">Confirm Password</label>

                <input
                    type="password"
                    id="confirm_password"
                    name="confirm_password"
                    placeholder="Enter your password again"
                    minlength="8"
                    required
                >

            </div>

            <button type="submit" class="btn">
                Create Account
            </button>

        </form>

        <p class="auth-footer">
            Already have an account?
            <a href="<?= BASE_URL ?>/auth/login.php">Log in</a>
        </p>

        <p class="auth-footer">
            <a href="<?= BASE_URL ?>/">Back to Homepage</a>
        </p>

    </main>

</body>
</html>
