
<?php

require_once __DIR__ . '/../includes/init.php';
require_role(['student']);

$studentId = (int) ($_SESSION['user_id'] ?? 0);

if ($studentId <= 0) {
    http_response_code(403);
    exit('Your student session could not be verified.');
}


// ==========================================
// VERIFY STUDENT ACCOUNT
// ==========================================

$studentQuery = $pdo->prepare(
    "SELECT id, full_name, role, account_status, department_id
     FROM users
     WHERE id = :user_id
     LIMIT 1"
);

$studentQuery->execute([
    'user_id' => $studentId
]);

$student = $studentQuery->fetch(PDO::FETCH_ASSOC);

if (
    !$student ||
    $student['role'] !== 'student' ||
    $student['account_status'] !== 'active'
) {
    http_response_code(403);
    exit('Your student account is not authorised.');
}

$departmentId = (int) ($student['department_id'] ?? 0);


// ==========================================
// DASHBOARD STATISTICS
// ==========================================

$totalAvailable = 0;
$totalDownloads = 0;
$uniqueDownloads = 0;

if ($departmentId > 0) {

    // Approved materials available in the department.
    $availableQuery = $pdo->prepare(
        "SELECT COUNT(*)
         FROM materials m
         INNER JOIN courses c
            ON m.course_id = c.id
         WHERE m.status = 'approved'
         AND c.department_id = :department_id"
    );

    $availableQuery->execute([
        'department_id' => $departmentId
    ]);

    $totalAvailable = (int) $availableQuery->fetchColumn();
}


// Total download records belonging to this student.
$downloadsQuery = $pdo->prepare(
    "SELECT
        COUNT(*) AS total_downloads,
        COUNT(DISTINCT material_id) AS unique_downloads
     FROM downloads
     WHERE user_id = :user_id"
);

$downloadsQuery->execute([
    'user_id' => $studentId
]);

$downloadStats = $downloadsQuery->fetch(PDO::FETCH_ASSOC);

$totalDownloads = (int) $downloadStats['total_downloads'];
$uniqueDownloads = (int) $downloadStats['unique_downloads'];


// ==========================================
// RECENT DOWNLOADS
// ==========================================

$recentDownloadsQuery = $pdo->prepare(
    "SELECT
        d.downloaded_at,

        m.id AS material_id,
        m.title,
        m.status,
        m.file_size_bytes,

        c.course_code,
        c.course_title,
        c.department_id,

        mt.type_name

     FROM downloads d

     INNER JOIN materials m
        ON d.material_id = m.id

     INNER JOIN courses c
        ON m.course_id = c.id

     INNER JOIN material_types mt
        ON m.material_type_id = mt.id

     WHERE d.user_id = :user_id

     ORDER BY d.downloaded_at DESC, d.id DESC

     LIMIT 5"
);

$recentDownloadsQuery->execute([
    'user_id' => $studentId
]);

$recentDownloads = $recentDownloadsQuery->fetchAll(PDO::FETCH_ASSOC);


// ==========================================
// RECENTLY ADDED APPROVED MATERIALS
// ==========================================

$recentMaterials = [];

if ($departmentId > 0) {

    $recentMaterialsQuery = $pdo->prepare(
        "SELECT
            m.id,
            m.title,
            m.file_size_bytes,
            m.created_at,
            c.course_code,
            c.course_title,
            mt.type_name

         FROM materials m

         INNER JOIN courses c
            ON m.course_id = c.id

         INNER JOIN material_types mt
            ON m.material_type_id = mt.id

         WHERE m.status = 'approved'
         AND c.department_id = :department_id

         ORDER BY m.created_at DESC, m.id DESC

         LIMIT 5"
    );

    $recentMaterialsQuery->execute([
        'department_id' => $departmentId
    ]);

    $recentMaterials = $recentMaterialsQuery->fetchAll(PDO::FETCH_ASSOC);
}


// ==========================================
// FILE SIZE FORMATTER
// ==========================================

function samms_student_size($bytes): string
{
    $bytes = (int) $bytes;

    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    }

    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 2) . ' KB';
    }

    return $bytes . ' bytes';
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Student Dashboard | SAMMS</title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/app.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/admin.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/student.css">

</head>

<body>

<div class="admin-layout">


    <!-- SIDEBAR -->

    <aside class="admin-sidebar">

        <div class="admin-brand">




            <div>
                <strong>SAMMS</strong>
                <small>Student Portal</small>
            </div>

        </div>


        <p class="admin-menu-title">Main Menu</p>

        <nav class="admin-nav">

            <a class="active"
               href="<?= BASE_URL ?>/student/dashboard.php">
                Dashboard
            </a>

            <a href="<?= BASE_URL ?>/student/materials.php">
                Academic Materials
            </a>

            <a href="<?= BASE_URL ?>/student/downloads.php">
                Download History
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


        <!-- HEADER -->

        <header class="admin-header">

            <div>

                <h1>Student Dashboard</h1>

                <p>
                    Welcome back,
                    <?= e($student['full_name']) ?>.
                    Explore your academic resources.
                </p>

            </div>


            <div>

                <span class="admin-user">
                    <?= e($student['full_name']) ?>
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


        <!-- STATISTICS -->

        <section class="admin-stats">


            <div class="admin-stat-card">

                <span>Available Materials</span>

                <h2>
                    <?= number_format($totalAvailable) ?>
                </h2>

                <small>
                    Approved resources in your department
                </small>

            </div>


            <div class="admin-stat-card">

                <span>Total Downloads</span>

                <h2>
                    <?= number_format($totalDownloads) ?>
                </h2>

                <small>
                    Your recorded download requests
                </small>

            </div>


            <div class="admin-stat-card">

                <span>Unique Materials</span>

                <h2>
                    <?= number_format($uniqueDownloads) ?>
                </h2>

                <small>
                    Different materials downloaded
                </small>

            </div>


        </section>


        <!-- QUICK ACTIONS -->

        <section class="student-dashboard-actions">

            <div>

                <h2>Explore Academic Resources</h2>

                <p>
                    Find lecture notes, assignments, handouts,
                    past questions and other approved resources.
                </p>

            </div>

            <a
                href="<?= BASE_URL ?>/student/materials.php"
                class="student-search-button"
            >
                Browse Materials
            </a>

        </section>


        <!-- RECENT DOWNLOADS -->

        <section class="student-dashboard-section">

            <div class="student-dashboard-section-heading">

                <div>

                    <h2>Recent Downloads</h2>

                    <p>
                        Your latest academic material download records.
                    </p>

                </div>

                <a href="<?= BASE_URL ?>/student/downloads.php">
                    View Download History
                </a>

            </div>


            <?php if (!empty($recentDownloads)): ?>

                <div class="student-dashboard-list">

                    <?php foreach ($recentDownloads as $download): ?>

                        <article class="student-dashboard-item">

                            <div>

                                <h3>
                                    <?= e($download['title']) ?>
                                </h3>

                                <p>
                                    <?= e($download['course_code']) ?>
                                    ·
                                    <?= e($download['type_name']) ?>
                                </p>

                                <small>
                                    Downloaded:
                                    <?= e(date(
                                        'd M Y, h:i A',
                                        strtotime($download['downloaded_at'])
                                    )) ?>
                                </small>

                            </div>


                            <div>

                                <?php if (
                                    $download['status'] === 'approved' &&
                                    (int) $download['department_id'] === $departmentId
                                ): ?>

                                    <a
                                        href="<?= BASE_URL ?>/student/download.php?id=<?= (int) $download['material_id'] ?>"
                                        class="student-download-button"
                                    >
                                        Download Again
                                    </a>

                                <?php else: ?>

                                    <span class="student-download-unavailable">
                                        Currently unavailable
                                    </span>

                                <?php endif; ?>

                            </div>

                        </article>

                    <?php endforeach; ?>

                </div>

            <?php else: ?>

                <div class="student-dashboard-empty">
                    You have not downloaded any academic materials yet.
                </div>

            <?php endif; ?>

        </section>


        <!-- RECENTLY ADDED MATERIALS -->

        <section class="student-dashboard-section">

            <div class="student-dashboard-section-heading">

                <div>

                    <h2>Recently Added Materials</h2>

                    <p>
                        The latest approved academic resources in your department.
                    </p>

                </div>

                <a href="<?= BASE_URL ?>/student/materials.php">
                    Browse All Materials
                </a>

            </div>


            <?php if (!empty($recentMaterials)): ?>

                <div class="student-dashboard-list">

                    <?php foreach ($recentMaterials as $material): ?>

                        <article class="student-dashboard-item">

                            <div>

                                <h3>
                                    <?= e($material['title']) ?>
                                </h3>

                                <p>
                                    <?= e($material['course_code']) ?>
                                    ·
                                    <?= e($material['type_name']) ?>
                                </p>

                                <small>
                                    Added:
                                    <?= e(date(
                                        'd M Y',
                                        strtotime($material['created_at'])
                                    )) ?>

                                    ·
                                    <?= e(samms_student_size($material['file_size_bytes'])) ?>
                                </small>

                            </div>


                            <div>

                                <a
                                    href="<?= BASE_URL ?>/student/download.php?id=<?= (int) $material['id'] ?>"
                                    class="student-download-button"
                                >
                                    Download
                                </a>

                            </div>

                        </article>

                    <?php endforeach; ?>

                </div>

            <?php else: ?>

                <div class="student-dashboard-empty">
                    There are currently no approved materials in your department.
                </div>

            <?php endif; ?>

        </section>


        <p class="muted">
            SAMMS Student Portal · Yaba College of Technology
        </p>

    </main>

</div>

</body>
</html>
