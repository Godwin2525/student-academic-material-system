
<?php

require_once __DIR__ . '/../includes/init.php';

require_role(['admin']);


// ==========================================
// FLASH MESSAGES
// ==========================================

$success = $_SESSION['flash_success'] ?? '';
$error = $_SESSION['flash_error'] ?? '';

unset($_SESSION['flash_success']);
unset($_SESSION['flash_error']);


// ==========================================
// HANDLE DEPARTMENT ACTIONS
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {

        $_SESSION['flash_error'] =
            'Invalid form session. Please try again.';

        redirect('/admin/departments.php');
    }

    $action = $_POST['action'] ?? '';

    $departmentId = filter_var(
        $_POST['department_id'] ?? '',
        FILTER_VALIDATE_INT
    );

    $departmentName = trim(
        $_POST['department_name'] ?? ''
    );

    $description = trim(
        $_POST['description'] ?? ''
    );


    try {

        // CREATE DEPARTMENT
        if ($action === 'create') {

            if ($departmentName === '') {

                $_SESSION['flash_error'] =
                    'Department name is required.';

            } elseif (strlen($departmentName) > 150) {

                $_SESSION['flash_error'] =
                    'Department name is too long.';

            } else {

                $stmt = $pdo->prepare(
                    "INSERT INTO departments
                    (department_name, description)
                    VALUES (:name, :description)"
                );

                $stmt->execute([
                    'name' => $departmentName,
                    'description' => $description ?: null
                ]);

                $_SESSION['flash_success'] =
                    'Department created successfully.';
            }
        }


        // UPDATE DEPARTMENT
        elseif ($action === 'update') {

            if (!$departmentId || $departmentName === '') {

                $_SESSION['flash_error'] =
                    'Please provide valid department information.';

            } elseif (strlen($departmentName) > 150) {

                $_SESSION['flash_error'] =
                    'Department name is too long.';

            } else {

                $stmt = $pdo->prepare(
                    "UPDATE departments
                     SET department_name = :name,
                         description = :description
                     WHERE id = :id"
                );

                $stmt->execute([
                    'name' => $departmentName,
                    'description' => $description ?: null,
                    'id' => $departmentId
                ]);

                $_SESSION['flash_success'] =
                    'Department updated successfully.';
            }
        }


        // DELETE DEPARTMENT
        elseif ($action === 'delete') {

            if (!$departmentId) {

                $_SESSION['flash_error'] =
                    'Invalid department selected.';

            } else {

                // Check whether courses belong to this department.
                $courseCheck = $pdo->prepare(
                    "SELECT COUNT(*)
                     FROM courses
                     WHERE department_id = :id"
                );

                $courseCheck->execute([
                    'id' => $departmentId
                ]);

                $courseCount = (int) $courseCheck->fetchColumn();


                // Check whether users belong to this department.
                $userCheck = $pdo->prepare(
                    "SELECT COUNT(*)
                     FROM users
                     WHERE department_id = :id"
                );

                $userCheck->execute([
                    'id' => $departmentId
                ]);

                $userCount = (int) $userCheck->fetchColumn();


                if ($courseCount > 0 || $userCount > 0) {

                    $_SESSION['flash_error'] =
                        'This department cannot be deleted because it is assigned to users or courses.';

                } else {

                    $delete = $pdo->prepare(
                        "DELETE FROM departments
                         WHERE id = :id"
                    );

                    $delete->execute([
                        'id' => $departmentId
                    ]);

                    $_SESSION['flash_success'] =
                        'Department deleted successfully.';
                }
            }
        }

        else {

            $_SESSION['flash_error'] = 'Invalid action.';

        }

    } catch (PDOException $e) {

        error_log($e->getMessage());

        if ($e->getCode() === '23000') {

            $_SESSION['flash_error'] =
                'A department with that name already exists.';

        } else {

            $_SESSION['flash_error'] =
                'The operation could not be completed.';

        }
    }

    redirect('/admin/departments.php');
}


// ==========================================
// LOAD DEPARTMENT FOR EDITING
// ==========================================

$editingDepartment = null;

if (isset($_GET['edit'])) {

    $editId = filter_var(
        $_GET['edit'],
        FILTER_VALIDATE_INT
    );

    if (!$editId) {
        redirect('/admin/departments.php');
    }

    $stmt = $pdo->prepare(
        "SELECT *
         FROM departments
         WHERE id = :id"
    );

    $stmt->execute(['id' => $editId]);

    $editingDepartment = $stmt->fetch();

    if (!$editingDepartment) {
        redirect('/admin/departments.php');
    }
}


// ==========================================
// SEARCH DEPARTMENTS
// ==========================================

$search = trim($_GET['search'] ?? '');

$sql = "
    SELECT
        d.*,

        (
            SELECT COUNT(*)
            FROM courses c
            WHERE c.department_id = d.id
        ) AS course_count,

        (
            SELECT COUNT(*)
            FROM users u
            WHERE u.department_id = d.id
        ) AS user_count

    FROM departments d
";

$params = [];

if ($search !== '') {

    $sql .= " WHERE d.department_name LIKE :search";

    $params['search'] = '%' . $search . '%';
}

$sql .= " ORDER BY d.department_name ASC LIMIT 100";

$stmt = $pdo->prepare($sql);

$stmt->execute($params);

$departments = $stmt->fetchAll();

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Department Management | SAMMS</title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/app.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/admin.css">

</head>

<body>

<div class="admin-layout">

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

            <a href="<?= BASE_URL ?>/admin/users.php">
                User Management
            </a>

            <a class="active"
               href="<?= BASE_URL ?>/admin/departments.php">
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


    <main class="admin-main">

        <header class="admin-header">

            <div>

                <h1>Department Management</h1>

                <p>
                    Create and manage academic departments.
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


        <!-- DEPARTMENT FORM -->

        <section class="admin-section">

            <h2>
                <?= $editingDepartment
                    ? 'Edit Department'
                    : 'Add New Department' ?>
            </h2>

            <form method="POST" action="">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION['csrf_token']) ?>"
                >

                <input
                    type="hidden"
                    name="action"
                    value="<?= $editingDepartment ? 'update' : 'create' ?>"
                >

                <?php if ($editingDepartment): ?>

                    <input
                        type="hidden"
                        name="department_id"
                        value="<?= e($editingDepartment['id']) ?>"
                    >

                <?php endif; ?>


                <div class="field">

                    <label for="department_name">
                        Department Name
                    </label>

                    <input
                        type="text"
                        id="department_name"
                        name="department_name"
                        maxlength="150"
                        value="<?= e($editingDepartment['department_name'] ?? '') ?>"
                        placeholder="Enter department name"
                        required
                    >

                </div>


                <div class="field">

                    <label for="description">
                        Department Description
                    </label>

                    <textarea
                        id="description"
                        name="description"
                        rows="4"
                        placeholder="Enter department description"
                    ><?= e($editingDepartment['description'] ?? '') ?></textarea>

                </div>


                <button
                    type="submit"
                    class="admin-button"
                >
                    <?= $editingDepartment
                        ? 'Update Department'
                        : 'Add Department' ?>
                </button>


                <?php if ($editingDepartment): ?>

                    <a
                        href="<?= BASE_URL ?>/admin/departments.php"
                        class="admin-reset"
                    >
                        Cancel Editing
                    </a>

                <?php endif; ?>

            </form>

        </section>


        <!-- SEARCH -->

        <section class="admin-section">

            <h2>Search Departments</h2>

            <form
                method="GET"
                action=""
                class="admin-filter-form"
            >

                <input
                    type="search"
                    name="search"
                    placeholder="Search department name"
                    value="<?= e($search) ?>"
                >

                <button
                    type="submit"
                    class="admin-button"
                >
                    Search
                </button>

                <a
                    href="<?= BASE_URL ?>/admin/departments.php"
                    class="admin-reset"
                >
                    Reset
                </a>

            </form>

        </section>


        <!-- DEPARTMENT TABLE -->

        <section class="admin-section">

            <h2>Registered Departments</h2>

            <?php if (count($departments) > 0): ?>

                <table class="admin-table">

                    <thead>

                        <tr>
                            <th>Department</th>
                            <th>Description</th>
                            <th>Courses</th>
                            <th>Users</th>
                            <th>Actions</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach ($departments as $department): ?>

                            <tr>

                                <td>
                                    <?= e($department['department_name']) ?>
                                </td>

                                <td>
                                    <?= e($department['description'] ?: '—') ?>
                                </td>

                                <td>
                                    <?= number_format((int)$department['course_count']) ?>
                                </td>

                                <td>
                                    <?= number_format((int)$department['user_count']) ?>
                                </td>

                                <td>

                                    <div class="admin-inline-actions">

                                        <a
                                            class="admin-small-link"
                                            href="<?= BASE_URL ?>/admin/departments.php?edit=<?= e($department['id']) ?>"
                                        >
                                            Edit
                                        </a>


                                        <form
                                            method="POST"
                                            action=""
                                            onsubmit="return confirm('Delete this department?');"
                                        >

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= e($_SESSION['csrf_token']) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="delete"
                                            >

                                            <input
                                                type="hidden"
                                                name="department_id"
                                                value="<?= e($department['id']) ?>"
                                            >

                                            <button
                                                type="submit"
                                                class="admin-danger-button"
                                            >
                                                Delete
                                            </button>

                                        </form>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            <?php else: ?>

                <div class="empty-state">
                    No departments found.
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
