
<?php

require_once __DIR__ . '/../includes/init.php';
require_role(['admin']);


// ==========================================
// DOWNLOAD STATISTICS
// ==========================================

$downloadStatsQuery = $pdo->query(
    "SELECT
        COUNT(d.id) AS total_downloads,
        COUNT(DISTINCT d.user_id) AS unique_students,
        COUNT(DISTINCT d.material_id) AS unique_materials

     FROM downloads d

     INNER JOIN users u
        ON d.user_id = u.id

     WHERE u.role = 'student'"
);

$downloadStats = $downloadStatsQuery->fetch(PDO::FETCH_ASSOC);


// ==========================================
// MATERIAL STATISTICS
// ==========================================

$materialStatsQuery = $pdo->query(
    "SELECT
        COUNT(*) AS total_materials,

        COALESCE(SUM(status = 'pending'), 0) AS pending,

        COALESCE(SUM(status = 'approved'), 0) AS approved,

        COALESCE(SUM(status = 'rejected'), 0) AS rejected

     FROM materials"
);

$materialStats = $materialStatsQuery->fetch(PDO::FETCH_ASSOC);


// ==========================================
// ACTIVE CONTRIBUTOR STATISTICS
// ==========================================

$contributorCountQuery = $pdo->query(
    "SELECT COUNT(*)
     FROM users
     WHERE role = 'contributor'
     AND account_status = 'active'"
);

$activeContributors = (int) $contributorCountQuery->fetchColumn();


// ==========================================
// MONTHLY DOWNLOAD ACTIVITY
// LAST SIX MONTHS
// ==========================================

$firstMonth = new DateTimeImmutable('first day of this month 00:00:00');

$firstMonth = $firstMonth->modify('-5 months');

$endMonth = $firstMonth->modify('+6 months');

$downloadTrend = [];

for ($i = 0; $i < 6; $i++) {

    $month = $firstMonth->modify('+' . $i . ' months');

    $key = $month->format('Y-m');

    $downloadTrend[$key] = [
        'label' => $month->format('M Y'),
        'count' => 0
    ];
}


$trendQuery = $pdo->prepare(
    "SELECT
        DATE_FORMAT(d.downloaded_at, '%Y-%m') AS month_key,
        COUNT(d.id) AS total_downloads

     FROM downloads d

     INNER JOIN users u
        ON d.user_id = u.id

     WHERE u.role = 'student'
       AND d.downloaded_at >= :start_date
       AND d.downloaded_at < :end_date

     GROUP BY DATE_FORMAT(d.downloaded_at, '%Y-%m')

     ORDER BY month_key ASC"
);

$trendQuery->execute([
    'start_date' => $firstMonth->format('Y-m-d H:i:s'),
    'end_date' => $endMonth->format('Y-m-d H:i:s')
]);

$trendResults = $trendQuery->fetchAll(PDO::FETCH_ASSOC);

foreach ($trendResults as $trend) {

    $key = $trend['month_key'];

    if (isset($downloadTrend[$key])) {
        $downloadTrend[$key]['count'] = (int) $trend['total_downloads'];
    }
}

$maximumDownloads = 1;

foreach ($downloadTrend as $trend) {
    $maximumDownloads = max(
        $maximumDownloads,
        $trend['count']
    );
}


// ==========================================
// MOST DOWNLOADED MATERIALS
// ==========================================

$topMaterialsQuery = $pdo->query(
    "SELECT
        m.id,
        m.title,
        m.status,
        c.course_code,
        mt.type_name,
        COUNT(d.id) AS download_count

     FROM downloads d

     INNER JOIN users u
        ON d.user_id = u.id

     INNER JOIN materials m
        ON d.material_id = m.id

     INNER JOIN courses c
        ON m.course_id = c.id

     INNER JOIN material_types mt
        ON m.material_type_id = mt.id

     WHERE u.role = 'student'

     GROUP BY
        m.id,
        m.title,
        m.status,
        c.course_code,
        mt.type_name

     ORDER BY download_count DESC, m.title ASC

     LIMIT 10"
);

$topMaterials = $topMaterialsQuery->fetchAll(PDO::FETCH_ASSOC);


// ==========================================
// CONTRIBUTOR SUBMISSION STATISTICS
// ==========================================

$contributorsQuery = $pdo->query(
    "SELECT
        u.id,
        u.full_name,
        u.email,
        u.account_status,

        COUNT(m.id) AS total_uploads,

        COALESCE(
            SUM(m.status = 'pending'),
            0
        ) AS pending_uploads,

        COALESCE(
            SUM(m.status = 'approved'),
            0
        ) AS approved_uploads,

        COALESCE(
            SUM(m.status = 'rejected'),
            0
        ) AS rejected_uploads

     FROM users u

     LEFT JOIN materials m
        ON m.uploaded_by = u.id

     WHERE u.role = 'contributor'

     GROUP BY
        u.id,
        u.full_name,
        u.email,
        u.account_status

     ORDER BY total_uploads DESC, u.full_name ASC

     LIMIT 10"
);

$contributors = $contributorsQuery->fetchAll(PDO::FETCH_ASSOC);


// ==========================================
// RECENT STUDENT DOWNLOAD ACTIVITY
// ==========================================

$recentActivityQuery = $pdo->query(
    "SELECT
        d.id,
        d.downloaded_at,

        u.full_name AS student_name,
        u.email AS student_email,

        m.title,

        c.course_code

     FROM downloads d

     INNER JOIN users u
        ON d.user_id = u.id

     INNER JOIN materials m
        ON d.material_id = m.id

     INNER JOIN courses c
        ON m.course_id = c.id

     WHERE u.role = 'student'

     ORDER BY d.downloaded_at DESC, d.id DESC

     LIMIT 10"
);

$recentActivity = $recentActivityQuery->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Administrator Analytics | SAMMS</title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/app.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/admin.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/admin-analytics.css">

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

            <a href="<?= BASE_URL ?>/admin/dashboard.php">
                Dashboard
            </a>

            <a href="<?= BASE_URL ?>/admin/users.php">
                User Management
            </a>

            <a href="<?= BASE_URL ?>/admin/departments.php">
                Departments Management
            </a>

            <a href="<?= BASE_URL ?>/admin/courses.php">
                Courses Management
            </a>

            <a href="<?= BASE_URL ?>/admin/material-review.php">
                Material Review
            </a>

            <a href="<?= BASE_URL ?>/admin/materials.php">
                All Materials
            </a>

            <a class="active"
               href="<?= BASE_URL ?>/admin/analytics.php">
                Analytics
            </a>

            <a href="<?= BASE_URL ?>/admin/material-types.php">
                Material Categories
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
         MAIN CONTENT
    =================================== -->

    <main class="admin-main">


        <!-- HEADER -->

        <header class="admin-header">

            <div>

                <h1>SAMMS Analytics</h1>

                <p>
                    Monitor academic resource usage,
                    contributor activity and student downloads.
                </p>

            </div>


            <div>

                <span class="admin-user">
                    <?= e($_SESSION['full_name'] ?? 'Administrator') ?>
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
             OVERVIEW STATISTICS
        =================================== -->

        <section class="admin-stats">

            <div class="admin-stat-card">

                <span>Total Downloads</span>

                <h2>
                    <?= number_format((int) $downloadStats['total_downloads']) ?>
                </h2>

                <small>Recorded student download requests</small>

            </div>


            <div class="admin-stat-card">

                <span>Student Downloaders</span>

                <h2>
                    <?= number_format((int) $downloadStats['unique_students']) ?>
                </h2>

                <small>Different students with download records</small>

            </div>


            <div class="admin-stat-card">

                <span>Materials Downloaded</span>

                <h2>
                    <?= number_format((int) $downloadStats['unique_materials']) ?>
                </h2>

                <small>Different materials downloaded</small>

            </div>


            <div class="admin-stat-card">

                <span>Active Contributors</span>

                <h2>
                    <?= number_format($activeContributors) ?>
                </h2>

                <small>Contributors with active accounts</small>

            </div>

        </section>


        <!-- ==================================
             MATERIAL OVERVIEW
        =================================== -->

        <section class="analytics-material-summary">

            <div>

                <span>Total Materials</span>

                <strong>
                    <?= number_format((int) $materialStats['total_materials']) ?>
                </strong>

            </div>


            <div>

                <span>Pending Review</span>

                <strong>
                    <?= number_format((int) $materialStats['pending']) ?>
                </strong>

            </div>


            <div>

                <span>Approved Materials</span>

                <strong>
                    <?= number_format((int) $materialStats['approved']) ?>
                </strong>

            </div>


            <div>

                <span>Rejected Materials</span>

                <strong>
                    <?= number_format((int) $materialStats['rejected']) ?>
                </strong>

            </div>

        </section>


        <!-- ==================================
             DOWNLOAD TREND
        =================================== -->

        <section class="admin-section analytics-section">

            <div class="analytics-section-heading">

                <div>

                    <h2>Monthly Download Activity</h2>

                    <p>
                        Recorded student download requests
                        over the last six calendar months.
                    </p>

                </div>

            </div>


            <div class="analytics-chart">

                <?php foreach ($downloadTrend as $trend): ?>

                    <?php

                    $barWidth = (
                        $trend['count'] / $maximumDownloads
                    ) * 100;

                    ?>

                    <div class="analytics-bar-row">

                        <span class="analytics-month">
                            <?= e($trend['label']) ?>
                        </span>


                        <div class="analytics-bar-track">

                            <div
                                class="analytics-bar"
                                style="width: <?= (float) $barWidth ?>%;"
                            ></div>

                        </div>


                        <strong class="analytics-bar-value">
                            <?= number_format($trend['count']) ?>
                        </strong>

                    </div>

                <?php endforeach; ?>

            </div>

        </section>


        <!-- ==================================
             TOP DOWNLOADED MATERIALS
        =================================== -->

        <section class="admin-section analytics-section">

            <div class="analytics-section-heading">

                <div>

                    <h2>Most Downloaded Materials</h2>

                    <p>
                        Academic resources with the highest
                        number of recorded student downloads.
                    </p>

                </div>

                <a href="<?= BASE_URL ?>/admin/materials.php">
                    View All Materials
                </a>

            </div>


            <?php if (!empty($topMaterials)): ?>

                <div class="analytics-table-wrapper">

                    <table class="analytics-table">

                        <thead>

                            <tr>

                                <th>Rank</th>
                                <th>Material Title</th>
                                <th>Course</th>
                                <th>Category</th>
                                <th>Downloads</th>

                            </tr>

                        </thead>


                        <tbody>

                            <?php foreach ($topMaterials as $index => $material): ?>

                                <tr>

                                    <td>
                                        <?= $index + 1 ?>
                                    </td>

                                    <td>
                                        <strong>
                                            <?= e($material['title']) ?>
                                        </strong>
                                    </td>

                                    <td>
                                        <?= e($material['course_code']) ?>
                                    </td>

                                    <td>
                                        <?= e($material['type_name']) ?>
                                    </td>

                                    <td>
                                        <strong>
                                            <?= number_format((int) $material['download_count']) ?>
                                        </strong>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php else: ?>

                <div class="analytics-empty">
                    No student downloads have been recorded yet.
                </div>

            <?php endif; ?>

        </section>


        <!-- ==================================
             CONTRIBUTOR STATISTICS
        =================================== -->

        <section class="admin-section analytics-section">

            <div class="analytics-section-heading">

                <div>

                    <h2>Contributor Activity</h2>

                    <p>
                        Submission statistics for contributor accounts.
                    </p>

                </div>

                <a href="<?= BASE_URL ?>/admin/users.php">
                    Manage Users
                </a>

            </div>


            <?php if (!empty($contributors)): ?>

                <div class="analytics-table-wrapper">

                    <table class="analytics-table">

                        <thead>

                            <tr>

                                <th>Contributor</th>
                                <th>Total Uploads</th>
                                <th>Pending</th>
                                <th>Approved</th>
                                <th>Rejected</th>
                                <th>Account</th>

                            </tr>

                        </thead>


                        <tbody>

                            <?php foreach ($contributors as $contributor): ?>

                                <tr>

                                    <td>

                                        <strong>
                                            <?= e($contributor['full_name']) ?>
                                        </strong>

                                        <small>
                                            <?= e($contributor['email']) ?>
                                        </small>

                                    </td>


                                    <td>
                                        <?= number_format((int) $contributor['total_uploads']) ?>
                                    </td>


                                    <td>
                                        <?= number_format((int) $contributor['pending_uploads']) ?>
                                    </td>


                                    <td>
                                        <?= number_format((int) $contributor['approved_uploads']) ?>
                                    </td>


                                    <td>
                                        <?= number_format((int) $contributor['rejected_uploads']) ?>
                                    </td>


                                    <td>

                                        <span class="analytics-account-status">

                                            <?= e(ucfirst($contributor['account_status'])) ?>

                                        </span>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php else: ?>

                <div class="analytics-empty">
                    No contributor accounts found.
                </div>

            <?php endif; ?>

        </section>


        <!-- ==================================
             RECENT DOWNLOAD ACTIVITY
        =================================== -->

        <section class="admin-section analytics-section">

            <div class="analytics-section-heading">

                <div>

                    <h2>Recent Student Activity</h2>

                    <p>
                        The latest recorded student download requests.
                    </p>

                </div>

            </div>


            <?php if (!empty($recentActivity)): ?>

                <div class="analytics-table-wrapper">

                    <table class="analytics-table">

                        <thead>

                            <tr>

                                <th>Student</th>
                                <th>Material</th>
                                <th>Course</th>
                                <th>Date and Time</th>

                            </tr>

                        </thead>


                        <tbody>

                            <?php foreach ($recentActivity as $activity): ?>

                                <tr>

                                    <td>

                                        <strong>
                                            <?= e($activity['student_name']) ?>
                                        </strong>

                                        <small>
                                            <?= e($activity['student_email']) ?>
                                        </small>

                                    </td>


                                    <td>
                                        <?= e($activity['title']) ?>
                                    </td>


                                    <td>
                                        <?= e($activity['course_code']) ?>
                                    </td>


                                    <td>
                                        <?= e(date(
                                            'd M Y, h:i A',
                                            strtotime($activity['downloaded_at'])
                                        )) ?>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php else: ?>

                <div class="analytics-empty">
                    No student download activity has been recorded yet.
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
