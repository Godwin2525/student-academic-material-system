
<?php

// Load application configuration and database connection
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';

// Load the system settings helper
require_once __DIR__ . '/settings.php';

// Retrieve system settings for the current request
$appSettings = samms_get_settings($pdo);

// Configure and start the session
if (session_status() !== PHP_SESSION_ACTIVE) {

    ini_set('session.use_strict_mode', '1');

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => BASE_URL . '/',
        'secure' => !empty($_SERVER['HTTPS'])
                    && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}

// Create a CSRF token for form protection
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}


// Escape values before displaying them in HTML
function e($value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}


// Redirect to another page in the application
function redirect(string $path): void
{
    header('Location: ' . BASE_URL . $path);
    exit;
}


// Check whether a form's CSRF token is valid
function verify_csrf($token): bool
{
    return is_string($token)
        && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}


// Check whether someone is logged in
function require_login(): void
{
    if (empty($_SESSION['user_id'])) {
        redirect('/auth/login.php');
    }
}



// Restrict a page to specified user roles
// Also enforce maintenance mode for students and contributors.
function require_role(array $allowedRoles): void
{
    global $pdo;

    require_login();

    // Always read the current role and account status from MySQL.
    // This makes administrator role changes and suspensions effective
    // even when the affected user already has an active session.
    $sessionUserId = (int) ($_SESSION['user_id'] ?? 0);

    try {
        $currentAccountQuery = $pdo->prepare(
            "SELECT id, full_name, email, role, department_id, account_status
             FROM users
             WHERE id = :user_id
             LIMIT 1"
        );
        $currentAccountQuery->execute(['user_id' => $sessionUserId]);
        $currentAccount = $currentAccountQuery->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $error) {
        error_log('SAMMS access verification error: ' . $error->getMessage());
        http_response_code(503);
        exit('SAMMS could not verify your account at this time. Please try again.');
    }

    if (!$currentAccount || $currentAccount['account_status'] !== 'active') {
        // Remove a stale or disabled account session before returning to login.
        $_SESSION = [];
        session_regenerate_id(true);
        redirect('/auth/login.php');
    }

    // Refresh session details from the authoritative database record.
    $_SESSION['full_name'] = $currentAccount['full_name'];
    $_SESSION['email'] = $currentAccount['email'];
    $_SESSION['role'] = $currentAccount['role'];
    $_SESSION['department_id'] = $currentAccount['department_id'];

    $userRole = $currentAccount['role'];

    // If a user's role changed while they were signed in, send them to
    // the dashboard that matches their current role instead of retaining
    // access to the previous role's pages.
    if (!in_array($userRole, $allowedRoles, true)) {
        $currentDashboard = dashboard_path($userRole);

        if ($currentDashboard !== '/auth/login.php') {
            redirect($currentDashboard);
        }

        http_response_code(403);
        exit('Access denied. You do not have permission to view this page.');
    }


    // ======================================
    // MAINTENANCE MODE PROTECTION
    // ======================================

    // Administrators are deliberately excluded.
    // They must always be able to access the admin portal
    // and disable maintenance mode.

    $restrictedRoles = [
        'student',
        'contributor'
    ];


    if (
        in_array($userRole, $restrictedRoles, true) &&
        samms_maintenance_enabled($pdo)
    ) {

        $maintenanceMessage = samms_get_setting(
            $pdo,
            'maintenance_message',
            'SAMMS is temporarily unavailable for scheduled maintenance. Please check back shortly.'
        );

        $portalName = samms_get_setting(
            $pdo,
            'portal_name',
            'SAMMS'
        );


        // Return the correct HTTP status.
        http_response_code(503);

        header('Content-Type: text/html; charset=UTF-8');

        header(
            'Cache-Control: no-store, no-cache, must-revalidate'
        );


        // Display the maintenance page.
        ?>
        <!DOCTYPE html>
        <html lang="en">

        <head>

            <meta charset="UTF-8">

            <meta name="viewport"
                  content="width=device-width, initial-scale=1.0">

            <title>
                Maintenance | <?= e($portalName) ?>
            </title>

            <style>

                * {
                    box-sizing: border-box;
                }

                body {
                    margin: 0;
                    min-height: 100vh;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    padding: 20px;
                    background: #f4f6fb;
                    font-family: Arial, sans-serif;
                    color: #1f2937;
                }

                .maintenance-card {
                    width: 100%;
                    max-width: 600px;
                    padding: 45px 35px;
                    text-align: center;
                    background: #ffffff;
                    border-radius: 14px;
                    box-shadow: 0 8px 30px rgba(0, 0, 0, 0.07);
                }

                .maintenance-icon {
                    width: 70px;
                    height: 70px;
                    margin: 0 auto 22px;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    background: #eef2ff;
                    border-radius: 50%;
                    color: #4056a1;
                    font-size: 32px;
                }

                h1 {
                    margin-bottom: 15px;
                    font-size: 27px;
                }

                .maintenance-message {
                    color: #606b7a;
                    font-size: 16px;
                    line-height: 1.8;
                    white-space: pre-line;
                }

                .maintenance-actions {
                    margin-top: 30px;
                    display: flex;
                    justify-content: center;
                    align-items: center;
                    gap: 15px;
                    flex-wrap: wrap;
                }

                .maintenance-actions a,
                .maintenance-actions button {
                    padding: 12px 20px;
                    border: none;
                    border-radius: 7px;
                    background: #4056a1;
                    color: #ffffff;
                    font-size: 14px;
                    text-decoration: none;
                    cursor: pointer;
                }

                .maintenance-actions button {
                    background: #475569;
                }

                .maintenance-footer {
                    margin-top: 30px;
                    color: #929aa6;
                    font-size: 12px;
                }

            </style>

        </head>

        <body>

            <main class="maintenance-card">

                <div class="maintenance-icon">
                    &#9881;
                </div>

                <h1>
                    Temporarily Unavailable
                </h1>

                <p class="maintenance-message">
                    <?= e($maintenanceMessage) ?>
                </p>

                <div class="maintenance-actions">

                    <a href="<?= e(BASE_URL) ?>/">
                        Return to Homepage
                    </a>

                    <form
                        method="POST"
                        action="<?= e(BASE_URL) ?>/auth/logout.php"
                    >

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= e($_SESSION['csrf_token']) ?>"
                        >

                        <button type="submit">
                            Log Out
                        </button>

                    </form>

                </div>

                <p class="maintenance-footer">
                    <?= e($portalName) ?>
                    · Yaba College of Technology
                </p>

            </main>

        </body>

        </html>
        <?php

        exit;
    }
}



// Determine the correct dashboard for each role
function dashboard_path(string $role): string
{
    switch ($role) {

        case 'student':
            return '/student/dashboard.php';

        case 'contributor':
            return '/contributor/dashboard.php';

        case 'admin':
            return '/admin/dashboard.php';

        default:
            return '/auth/login.php';
    }
}