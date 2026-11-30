
<?php

require_once __DIR__ . '/../includes/init.php';

// Only administrators can access this page.
require_role(['admin']);


// ==========================================
// DATABASE STATISTICS
// ==========================================

$stats = [];

// Total users
$stats['users'] = (int) $pdo->query(
    "SELECT COUNT(*) FROM users"
)->fetchColumn();

// Students
$stats['students'] = (int) $pdo->query(
    "SELECT COUNT(*) FROM users WHERE role = 'student'"
)->fetchColumn();

// Contributors
$stats['contributors'] = (int) $pdo->query(
    "SELECT COUNT(*) FROM users WHERE role = 'contributor'"
)->fetchColumn();

// Courses
$stats['courses'] = (int) $pdo->query(
    "SELECT COUNT(*) FROM courses"
)->fetchColumn();

// All uploaded materials
$stats['materials'] = (int) $pdo->query(
    "SELECT COUNT(*) FROM materials"
)->fetchColumn();

// Pending materials
$stats['pending'] = (int) $pdo->query(
    "SELECT COUNT(*) FROM materials WHERE status = 'pending'"
)->fetchColumn();

// Approved materials
$stats['approved'] = (int) $pdo->query(
    "SELECT COUNT(*) FROM materials WHERE status = 'approved'"
)->fetchColumn();

// Total downloads
$stats['downloads'] = (int) $pdo->query(
    "SELECT COUNT(*) FROM downloads"
)->fetchColumn();


// ==========================================
// RECENT REGISTERED USERS
// ==========================================

$recentUsersQuery = $pdo->query(
    "SELECT
        full_name,
        email,
        role,
        created_at
     FROM users
     ORDER BY created_at DESC
     LIMIT 5"
);

$recentUsers = $recentUsersQuery->fetchAll();


// ==========================================
// RECENT ACADEMIC MATERIALS
// ==========================================

$recentMaterialsQuery = $pdo->query(
    "SELECT
        materials.title,
        materials.status,
        materials.created_at,
        courses.course_code,
        users.full_name AS uploader_name
     FROM materials
     INNER JOIN courses
        ON materials.course_id = courses.id
     INNER JOIN users
        ON materials.uploaded_by = users.id
     ORDER BY materials.created_at DESC
     LIMIT 5"
);

$recentMaterials = $recentMaterialsQuery->fetchAll();


// Format date
function admin_date($date): string
{
    return date('d M Y', strtotime($date));
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Administrator Dashboard | SAMMS</title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/app.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/admin.css">

</head>

<body>

<div class="admin-layout">


    <!-- ==================================
         SIDEBAR
    =================================== -->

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

            <a class="active"
            href="<?= BASE_URL ?>/admin/dashboard.php">
                Dashboard
            </a>

            <a href="<?= BASE_URL ?>/admin/analytics.php">
                Analytics
            </a>

            <a href="<?= BASE_URL ?>/admin/users.php">
                User Management
            </a>

            <a href="<?= BASE_URL ?>/admin/contributors.php">
                Contributors
            </a>

            <a href="<?= BASE_URL ?>/admin/departments.php">
                Departments Management
            </a>

            <a href="<?= BASE_URL ?>/admin/courses.php">
                Courses Management
            </a>

            <a href="#recent-users">
                Recent Users
            </a>

            <a href="#recent-materials">
                Recent Materials
            </a>

            <a href="<?= BASE_URL ?>/admin/material-types.php">
                Material Categories
            </a>
            <a href="<?= BASE_URL ?>/admin/material-review.php">
                Material Review
            </a>
            <a href="<?= BASE_URL ?>/admin/materials.php">
                All Materials
            </a>
            <a href="<?= BASE_URL ?>/admin/system-overview.php">
                System Overview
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


    <!-- ==================================
         MAIN DASHBOARD
    =================================== -->

    <main class="admin-main">


        <!-- Header -->

        <header class="admin-header">

            <div>

                <h1>Administrator Dashboard</h1>

                <p>
                    Overview of your academic resource management system.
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
                        class="admin-logout"
                        type="submit"
                    >
                        Log Out
                    </button>

                </form>

            </div>

        </header>



        <!-- ==================================
             STATISTICS
        =================================== -->

        <section class="admin-stats">


            <div class="admin-stat-card">

                <span>Total Users</span>

                <h2>
                    <?= number_format($stats['users']) ?>
                </h2>

                <small>All registered accounts</small>

            </div>


            <div class="admin-stat-card">

                <span>Students</span>

                <h2>
                    <?= number_format($stats['students']) ?>
                </h2>

                <small>Registered students</small>

            </div>


            <div class="admin-stat-card">

                <span>Contributors</span>

                <h2>
                    <?= number_format($stats['contributors']) ?>
                </h2>

                <small>Academic material contributors</small>

            </div>


            <div class="admin-stat-card">

                <span>Courses</span>

                <h2>
                    <?= number_format($stats['courses']) ?>
                </h2>

                <small>Registered courses</small>

            </div>


            <div class="admin-stat-card">

                <span>Academic Materials</span>

                <h2>
                    <?= number_format($stats['materials']) ?>
                </h2>

                <small>All uploaded materials</small>

            </div>


            <div class="admin-stat-card">

                <span>Pending Approvals</span>

                <h2>
                    <?= number_format($stats['pending']) ?>
                </h2>

                <small>Awaiting administrator review</small>

            </div>


            <div class="admin-stat-card">

                <span>Approved Materials</span>

                <h2>
                    <?= number_format($stats['approved']) ?>
                </h2>

                <small>Approved academic resources</small>

            </div>


            <div class="admin-stat-card">

                <span>Total Downloads</span>

                <h2>
                    <?= number_format($stats['downloads']) ?>
                </h2>

                <small>Recorded material downloads</small>

            </div>


        </section>



        <!-- ==================================
             RECENT USERS
        =================================== -->

        <section
            class="admin-section"
            id="recent-users"
        >

            <h2>Recently Registered Users</h2>


            <?php if (count($recentUsers) > 0): ?>

                <table class="admin-table">

                    <thead>

                        <tr>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Registration Date</th>
                        </tr>

                    </thead>


                    <tbody>

                        <?php foreach ($recentUsers as $user): ?>

                            <tr>

                                <td>
                                    <?= e($user['full_name']) ?>
                                </td>

                                <td>
                                    <?= e($user['email']) ?>
                                </td>

                                <td>
                                    <?= e(ucfirst($user['role'])) ?>
                                </td>

                                <td>
                                    <?= e(admin_date($user['created_at'])) ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            <?php else: ?>

                <div class="empty-state">
                    No registered users found.
                </div>

            <?php endif; ?>

        </section>



        <!-- ==================================
             RECENT MATERIALS
        =================================== -->

        <section
            class="admin-section"
            id="recent-materials"
        >

            <h2>Recently Uploaded Materials</h2>


            <?php if (count($recentMaterials) > 0): ?>

                <table class="admin-table">

                    <thead>

                        <tr>
                            <th>Material Title</th>
                            <th>Course</th>
                            <th>Uploaded By</th>
                            <th>Status</th>
                            <th>Date</th>
                        </tr>

                    </thead>


                    <tbody>

                        <?php foreach ($recentMaterials as $material): ?>

                            <tr>

                                <td>
                                    <?= e($material['title']) ?>
                                </td>

                                <td>
                                    <?= e($material['course_code']) ?>
                                </td>

                                <td>
                                    <?= e($material['uploader_name']) ?>
                                </td>

                                <td>

                                    <span class="status status-<?= e($material['status']) ?>">

                                        <?= e(ucfirst($material['status'])) ?>

                                    </span>

                                </td>

                                <td>
                                    <?= e(admin_date($material['created_at'])) ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            <?php else: ?>

                <div class="empty-state">

                    No academic materials have been uploaded yet.

                    Materials will appear here when contributors submit them.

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
