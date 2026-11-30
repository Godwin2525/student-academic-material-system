<?php

require_once __DIR__ . '/../includes/init.php';

// Verify the live role first so a recently changed account is redirected
// to its current dashboard before contributor-specific checks run.
require_role(['contributor']);

require_once __DIR__ . '/../includes/contributor-access.php';
require_active_contributor($pdo);

// Get the logged-in contributor's ID.
// This assumes your login process stores the ID in $_SESSION['user_id'].
$contributorId = (int) ($_SESSION['user_id'] ?? 0);

if ($contributorId <= 0) {
    http_response_code(403);
    exit('Contributor account session could not be verified. Please log out and log in again.');
}


// ==========================================
// CONTRIBUTOR MATERIAL STATISTICS
// ==========================================

$statsQuery = $pdo->prepare(
    "SELECT
        COUNT(*) AS total,
        COALESCE(SUM(status = 'pending'), 0) AS pending,
        COALESCE(SUM(status = 'approved'), 0) AS approved,
        COALESCE(SUM(status = 'rejected'), 0) AS rejected
     FROM materials
     WHERE uploaded_by = :user_id"
);

$statsQuery->execute([
    'user_id' => $contributorId
]);

$stats = $statsQuery->fetch(PDO::FETCH_ASSOC);


// ==========================================
// RECENT CONTRIBUTOR MATERIALS
// ==========================================

$recentMaterialsQuery = $pdo->prepare(
    "SELECT
        materials.title,
        materials.status,
        materials.created_at,
        courses.course_code,
        material_types.type_name
     FROM materials

     INNER JOIN courses
        ON materials.course_id = courses.id

     INNER JOIN material_types
        ON materials.material_type_id = material_types.id

     WHERE materials.uploaded_by = :user_id

     ORDER BY materials.created_at DESC

     LIMIT 8"
);

$recentMaterialsQuery->execute([
    'user_id' => $contributorId
]);

$recentMaterials = $recentMaterialsQuery->fetchAll(PDO::FETCH_ASSOC);


// ==========================================
// DATE FORMATTER
// ==========================================

function contributor_date($date): string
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

    <title>Contributor Dashboard | SAMMS</title>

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




            <div>
                <strong>SAMMS</strong>
                <small>Contributor Portal</small>
            </div>

        </div>


        <p class="admin-menu-title">Main Menu</p>

        <nav class="admin-nav">

            <a class="active"
               href="<?= BASE_URL ?>/contributor/dashboard.php">
                Dashboard
            </a>

            <a href="<?= BASE_URL ?>/contributor/upload.php">
                Upload Material
            </a>

            <a href="<?= BASE_URL ?>/contributor/materials.php">
                My Materials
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


        <!-- HEADER -->

        <header class="admin-header">

            <div>

                <h1>Contributor Dashboard</h1>

                <p>
                    Manage your academic material submissions.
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

                <span>Total Uploads</span>

                <h2>
                    <?= number_format((int) $stats['total']) ?>
                </h2>

                <small>All your submitted materials</small>

            </div>


            <div class="admin-stat-card">

                <span>Pending Review</span>

                <h2>
                    <?= number_format((int) $stats['pending']) ?>
                </h2>

                <small>Awaiting administrator approval</small>

            </div>


            <div class="admin-stat-card">

                <span>Approved Materials</span>

                <h2>
                    <?= number_format((int) $stats['approved']) ?>
                </h2>

                <small>Approved academic resources</small>

            </div>


            <div class="admin-stat-card">

                <span>Rejected Materials</span>

                <h2>
                    <?= number_format((int) $stats['rejected']) ?>
                </h2>

                <small>Materials requiring attention</small>

            </div>


        </section>


        <!-- ==================================
             UPLOAD ACTION
        =================================== -->

        <section class="admin-section">

            <h2>Submit Academic Materials</h2>

            <p>
                Upload lecture notes, handouts, assignments,
                past questions and other academic resources
                for administrator review.
            </p>

            <p>
                <a href="<?= BASE_URL ?>/contributor/upload.php">
                    Upload New Material
                </a>
            </p>

        </section>


        <!-- ==================================
             RECENT MATERIALS
        =================================== -->

        <section
            class="admin-section"
            id="recent-materials"
        >

            <h2>My Recent Submissions</h2>


            <?php if (count($recentMaterials) > 0): ?>

                <table class="admin-table">

                    <thead>

                        <tr>
                            <th>Material Title</th>
                            <th>Course</th>
                            <th>Category</th>
                            <th>Status</th>
                            <th>Date Submitted</th>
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
                                    <?= e($material['type_name']) ?>
                                </td>

                                <td>

                                    <span class="status status-<?= e($material['status']) ?>">

                                        <?= e(ucfirst($material['status'])) ?>

                                    </span>

                                </td>

                                <td>
                                    <?= e(contributor_date($material['created_at'])) ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            <?php else: ?>

                <div class="empty-state">

                    You have not uploaded any academic materials yet.

                    Your submissions will appear here after you upload them.

                </div>

            <?php endif; ?>


        </section>


        <p class="muted">
            SAMMS Contributor Portal · Yaba College of Technology
        </p>


    </main>

</div>

</body>
</html>