
<?php

require_once __DIR__ . '/../includes/init.php';

// Only administrators can access this page.
require_role(['admin']);


// ==========================================
// FLASH MESSAGES
// ==========================================

$success = $_SESSION['flash_success'] ?? '';
$error = $_SESSION['flash_error'] ?? '';

unset($_SESSION['flash_success']);
unset($_SESSION['flash_error']);


// ==========================================
// HANDLE ACCOUNT STATUS AND ROLE CHANGES
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $_SESSION['flash_error'] = 'Invalid form session. Please try again.';
        redirect('/admin/users.php');
    }

    $action = (string) ($_POST['action'] ?? '');
    $userId = filter_var($_POST['user_id'] ?? '', FILTER_VALIDATE_INT);

    if (!$userId || $userId <= 0) {
        $_SESSION['flash_error'] = 'Please select a valid user account.';
        redirect('/admin/users.php');
    }

    try {
        $checkUser = $pdo->prepare(
            "SELECT id, full_name, role, account_status
             FROM users
             WHERE id = :id
             LIMIT 1"
        );
        $checkUser->execute(['id' => $userId]);
        $targetUser = $checkUser->fetch(PDO::FETCH_ASSOC);

        if (!$targetUser) {
            $_SESSION['flash_error'] = 'The selected user could not be found.';
        } elseif ((int) $targetUser['id'] === (int) $_SESSION['user_id']) {
            $_SESSION['flash_error'] = 'You cannot change your own account from this page.';
        } elseif ($targetUser['role'] === 'admin') {
            $_SESSION['flash_error'] = 'Existing administrator accounts are protected from changes on this page.';
        } elseif (!in_array($targetUser['role'], ['student', 'contributor'], true)) {
            $_SESSION['flash_error'] = 'This account cannot be changed from this page.';
        } elseif ($action === 'update_status') {
            $newStatus = (string) ($_POST['account_status'] ?? '');

            if (!in_array($newStatus, ['active', 'suspended'], true)) {
                $_SESSION['flash_error'] = 'Please select a valid account status.';
            } else {
                $updateStatus = $pdo->prepare(
                    "UPDATE users
                     SET account_status = :status
                     WHERE id = :id
                       AND role IN ('student', 'contributor')"
                );
                $updateStatus->execute([
                    'status' => $newStatus,
                    'id' => $userId
                ]);
                $_SESSION['flash_success'] = 'Account status updated for ' . $targetUser['full_name'] . '.';
            }
        } elseif ($action === 'update_role') {
            $newRole = (string) ($_POST['new_role'] ?? '');

            if (!in_array($newRole, ['student', 'contributor', 'admin'], true)) {
                $_SESSION['flash_error'] = 'Please select a valid user role.';
            } elseif ($newRole === $targetUser['role']) {
                $_SESSION['flash_success'] = $targetUser['full_name'] . ' already has the ' . $newRole . ' role.';
            } else {
                $updateRole = $pdo->prepare(
                    "UPDATE users
                     SET role = :role
                     WHERE id = :id
                       AND role IN ('student', 'contributor')"
                );
                $updateRole->execute([
                    'role' => $newRole,
                    'id' => $userId
                ]);

                if ($updateRole->rowCount() === 1) {
                    $_SESSION['flash_success'] =
                        'Role updated for ' . $targetUser['full_name'] . '. The new permissions take effect on their next protected-page request.';
                } else {
                    $_SESSION['flash_error'] = 'The role could not be changed. Refresh the page and try again.';
                }
            }
        } else {
            $_SESSION['flash_error'] = 'Invalid action.';
        }

    } catch (Throwable $error) {
        error_log('SAMMS user management error: ' . $error->getMessage());
        $_SESSION['flash_error'] = 'The account could not be updated. Please try again.';
    }

    redirect('/admin/users.php');
}


// ==========================================
// SEARCH AND FILTER USERS
// ==========================================

$search = trim($_GET['search'] ?? '');

$allowedRoles = [
    'student',
    'contributor',
    'admin'
];

$allowedStatuses = [
    'active',
    'inactive',
    'suspended'
];

$roleFilter = $_GET['role'] ?? '';

$statusFilter = $_GET['status'] ?? '';

if (!in_array($roleFilter, $allowedRoles, true)) {
    $roleFilter = '';
}

if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}


// Build the database query.
$conditions = [];
$params = [];

if ($search !== '') {

    $conditions[] = "(
        u.full_name LIKE :search_name
        OR u.email LIKE :search_email
        OR u.matric_number LIKE :search_matric
    )";

    $searchValue = '%' . $search . '%';

    $params['search_name'] = $searchValue;
    $params['search_email'] = $searchValue;
    $params['search_matric'] = $searchValue;
}

if ($roleFilter !== '') {

    $conditions[] = "u.role = :role";

    $params['role'] = $roleFilter;
}

if ($statusFilter !== '') {

    $conditions[] = "u.account_status = :status";

    $params['status'] = $statusFilter;
}


$sql = "
    SELECT
        u.id,
        u.full_name,
        u.email,
        u.matric_number,
        u.role,
        u.account_status,
        u.created_at,
        d.department_name

    FROM users u

    LEFT JOIN departments d
        ON u.department_id = d.id
";

if (count($conditions) > 0) {

    $sql .= " WHERE " . implode(' AND ', $conditions);
}

$sql .= "
    ORDER BY u.created_at DESC
    LIMIT 100
";

$userQuery = $pdo->prepare($sql);

$userQuery->execute($params);

$users = $userQuery->fetchAll();


// Page heading
$pageTitle = 'User Management';

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>User Management | SAMMS</title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/app.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/admin.css">

</head>

<body>

<div class="admin-layout">


    <!-- SIDEBAR -->

    <aside class="admin-sidebar">

        <div class="admin-brand">

            <img class="admin-brand-logo" src="<?= BASE_URL ?>/assets/images/samms-logo.png" alt="SAMMS logo">

            <div>
                <strong>SAMMS</strong>
                <small>Administration Portal</small>
            </div>

        </div>

        <p class="admin-menu-title">Main Menu</p>



        <nav class="admin-nav">

            <a href="<?= BASE_URL ?>/admin/dashboard.php">
                Dashboard
            </a>

            <a class="active"
            href="<?= BASE_URL ?>/admin/users.php">
                User Management
            </a>

            <a href="<?= BASE_URL ?>/admin/departments.php">
                Departments Management
            </a>

            <a href="<?= BASE_URL ?>/admin/courses.php">
                Courses Management
            </a>

            <a href="<?= BASE_URL ?>/admin/material-types.php">
                Material Categories
            </a>
            <a href="<?= BASE_URL ?>/admin/settings.php">
                System Settings
            </a>

        </nav>


        <p class="admin-menu-title">Website</p>

        <nav class="admin-nav">

            <a href="<?= BASE_URL ?>/">
                Visit Homepage
            </a>

        </nav>

    </aside>


    <!-- MAIN CONTENT -->

    <main class="admin-main">


        <header class="admin-header">

            <div>

                <h1>User Management</h1>

                <p>
                    View and manage SAMMS registered accounts.
                </p>

            </div>

            <div>

                <span class="admin-user">
                    <?= e($_SESSION['full_name']) ?>
                </span>

                <form
                    action="<?= BASE_URL ?>/auth/logout.php"
                    method="POST"
                    style="display:inline;"
                >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($_SESSION['csrf_token']) ?>"
                    >

                    <button
                        type="submit"
                        class="admin-logout"
                    >
                        Log Out
                    </button>

                </form>

            </div>

        </header>


        <!-- NOTIFICATIONS -->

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


        <!-- SEARCH AND FILTER -->

        <section class="admin-section">

            <h2>Search and Filter Users</h2>

            <form
                method="GET"
                action=""
                class="admin-filter-form"
            >

                <input
                    type="search"
                    name="search"
                    placeholder="Search name, email or matric number"
                    value="<?= e($search) ?>"
                >

                <select name="role">

                    <option value="">All Roles</option>

                    <option value="student"
                        <?= $roleFilter === 'student' ? 'selected' : '' ?>>
                        Student
                    </option>

                    <option value="contributor"
                        <?= $roleFilter === 'contributor' ? 'selected' : '' ?>>
                        Contributor
                    </option>

                    <option value="admin"
                        <?= $roleFilter === 'admin' ? 'selected' : '' ?>>
                        Administrator
                    </option>

                </select>

                <select name="status">

                    <option value="">All Statuses</option>

                    <option value="active"
                        <?= $statusFilter === 'active' ? 'selected' : '' ?>>
                        Active
                    </option>

                    <option value="inactive"
                        <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>
                        Inactive
                    </option>

                    <option value="suspended"
                        <?= $statusFilter === 'suspended' ? 'selected' : '' ?>>
                        Suspended
                    </option>

                </select>

                <button type="submit" class="admin-button">
                    Search
                </button>

                <a
                    href="<?= BASE_URL ?>/admin/users.php"
                    class="admin-reset"
                >
                    Reset
                </a>

            </form>

        </section>


        <!-- USER TABLE -->

        <section class="admin-section">

            <h2>Registered Users</h2>

            <p class="muted">
                Showing up to 100 matching accounts. You can change student and contributor roles here.
                Administrator accounts and your own account are protected. Administrator access grants full system control, so assign it only to trusted users.
            </p>


            <?php if (count($users) > 0): ?>

                <table class="admin-table">

                    <thead>

                        <tr>

                            <th>Name</th>

                            <th>Email</th>

                            <th>Matric Number</th>

                            <th>Department</th>

                            <th>Role</th>

                            <th>Status</th>

                            <th>Registered</th>

                            <th>Action</th>

                        </tr>

                    </thead>


                    <tbody>

                        <?php foreach ($users as $user): ?>

                            <tr>

                                <td>
                                    <?= e($user['full_name']) ?>
                                </td>

                                <td>
                                    <?= e($user['email']) ?>
                                </td>

                                <td>
                                    <?= e($user['matric_number'] ?: '—') ?>
                                </td>

                                <td>
                                    <?= e($user['department_name'] ?: '—') ?>
                                </td>

                                <td>
                                    <?= e(ucfirst($user['role'])) ?>
                                </td>

                                <td>

                                    <span class="status status-<?= e($user['account_status']) ?>">

                                        <?= e(ucfirst($user['account_status'])) ?>

                                    </span>

                                </td>

                                <td>
                                    <?= e(date('d M Y', strtotime($user['created_at']))) ?>
                                </td>

                                <td>

                                    <?php if (
                                        $user['role'] === 'admin' ||
                                        (int) $user['id'] === (int) $_SESSION['user_id']
                                    ): ?>

                                        <span class="muted">Protected</span>

                                    <?php else: ?>

                                        <div class="admin-user-actions">

                                            <form method="POST" action="" class="admin-role-form">
                                                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                                <input type="hidden" name="action" value="update_role">
                                                <input type="hidden" name="user_id" value="<?= e($user['id']) ?>">

                                                <label class="sr-only" for="role-<?= (int) $user['id'] ?>">Change role for <?= e($user['full_name']) ?></label>
                                                <select id="role-<?= (int) $user['id'] ?>" name="new_role" aria-label="Change user role">
                                                    <option value="student" <?= $user['role'] === 'student' ? 'selected' : '' ?>>Student</option>
                                                    <option value="contributor" <?= $user['role'] === 'contributor' ? 'selected' : '' ?>>Contributor</option>
                                                    <option value="admin">Administrator</option>
                                                </select>

                                                <button type="submit" class="admin-button">Save Role</button>
                                            </form>

                                            <form method="POST" action="" class="admin-action-form">
                                                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                                <input type="hidden" name="action" value="update_status">
                                                <input type="hidden" name="user_id" value="<?= e($user['id']) ?>">

                                                <select name="account_status" aria-label="Account status">
                                                    <option value="active" <?= $user['account_status'] === 'active' ? 'selected' : '' ?>>Active</option>
                                                    <option value="suspended" <?= $user['account_status'] === 'suspended' ? 'selected' : '' ?>>Suspended</option>
                                                </select>

                                                <button type="submit" class="admin-button">Update Status</button>
                                            </form>

                                        </div>

                                    <?php endif; ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            <?php else: ?>

                <div class="empty-state">
                    No matching users were found.
                </div>

            <?php endif; ?>

        </section>


        <p class="muted">
            SAMMS Administration Portal · Yaba College of Technology
        </p>

    </main>

</div>

</body>

</html>
