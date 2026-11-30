
<?php

require_once __DIR__ . '/../includes/init.php';
require_role(['admin']);


// ==========================================
// DATE RANGE: LAST SIX CALENDAR MONTHS
// ==========================================

$firstMonth = new DateTimeImmutable('first day of this month 00:00:00');
$firstMonth = $firstMonth->modify('-5 months');

$endMonth = $firstMonth->modify('+6 months');

$startDate = $firstMonth->format('Y-m-d H:i:s');
$endDate = $endMonth->format('Y-m-d H:i:s');


// ==========================================
// USER OVERVIEW
// ==========================================

$userStatsQuery = $pdo->query(
    "SELECT
        COUNT(*) AS total_users,

        COALESCE(SUM(role = 'student'), 0) AS students,

        COALESCE(SUM(role = 'contributor'), 0) AS contributors,

        COALESCE(SUM(role = 'admin'), 0) AS administrators,

        COALESCE(SUM(account_status = 'active'), 0) AS active_accounts,

        COALESCE(SUM(account_status = 'inactive'), 0) AS inactive_accounts,

        COALESCE(SUM(account_status = 'suspended'), 0) AS suspended_accounts

     FROM users"
);

$userStats = $userStatsQuery->fetch(PDO::FETCH_ASSOC);


// ==========================================
// MATERIAL OVERVIEW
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
// STUDENT DOWNLOAD OVERVIEW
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
// SIX-MONTH ACTIVITY INITIALISATION
// ==========================================

$userTrend = [];
$uploadTrend = [];
$downloadTrend = [];

for ($i = 0; $i < 6; $i++) {

    $month = $firstMonth->modify('+' . $i . ' months');

    $key = $month->format('Y-m');

    $entry = [
        'label' => $month->format('M Y'),
        'count' => 0
    ];

    $userTrend[$key] = $entry;
    $uploadTrend[$key] = $entry;
    $downloadTrend[$key] = $entry;
}


// ==========================================
// MONTHLY USER REGISTRATIONS
// ==========================================

$userTrendQuery = $pdo->prepare(
    "SELECT
        DATE_FORMAT(created_at, '%Y-%m') AS month_key,
        COUNT(*) AS total

     FROM users

     WHERE created_at >= :start_date
       AND created_at < :end_date

     GROUP BY DATE_FORMAT(created_at, '%Y-%m')"

);

$userTrendQuery->execute([
    'start_date' => $startDate,
    'end_date' => $endDate
]);

foreach ($userTrendQuery->fetchAll(PDO::FETCH_ASSOC) as $row) {

    if (isset($userTrend[$row['month_key']])) {
        $userTrend[$row['month_key']]['count'] = (int) $row['total'];
    }
}


// ==========================================
// MONTHLY MATERIAL SUBMISSIONS
// ==========================================

$uploadTrendQuery = $pdo->prepare(
    "SELECT
        DATE_FORMAT(created_at, '%Y-%m') AS month_key,
        COUNT(*) AS total

     FROM materials

     WHERE created_at >= :start_date
       AND created_at < :end_date

     GROUP BY DATE_FORMAT(created_at, '%Y-%m')"
);

$uploadTrendQuery->execute([
    'start_date' => $startDate,
    'end_date' => $endDate
]);

foreach ($uploadTrendQuery->fetchAll(PDO::FETCH_ASSOC) as $row) {

    if (isset($uploadTrend[$row['month_key']])) {
        $uploadTrend[$row['month_key']]['count'] = (int) $row['total'];
    }
}


// ==========================================
// MONTHLY STUDENT DOWNLOADS
// ==========================================

$downloadTrendQuery = $pdo->prepare(
    "SELECT
        DATE_FORMAT(d.downloaded_at, '%Y-%m') AS month_key,
        COUNT(d.id) AS total

     FROM downloads d

     INNER JOIN users u
        ON d.user_id = u.id

     WHERE u.role = 'student'
       AND d.downloaded_at >= :start_date
       AND d.downloaded_at < :end_date

     GROUP BY DATE_FORMAT(d.downloaded_at, '%Y-%m')"
);

$downloadTrendQuery->execute([
    'start_date' => $startDate,
    'end_date' => $endDate
]);

foreach ($downloadTrendQuery->fetchAll(PDO::FETCH_ASSOC) as $row) {

    if (isset($downloadTrend[$row['month_key']])) {
        $downloadTrend[$row['month_key']]['count'] = (int) $row['total'];
    }
}


// ==========================================
// CALCULATE CHART MAXIMUMS
// ==========================================

function samms_overview_max(array $trend): int
{
    $maximum = 1;

    foreach ($trend as $item) {
        $maximum = max($maximum, (int) $item['count']);
    }

    return $maximum;
}

$userMaximum = samms_overview_max($userTrend);

$uploadMaximum = samms_overview_max($uploadTrend);

$downloadMaximum = samms_overview_max($downloadTrend);


// ==========================================
// MOST DOWNLOADED COURSES
// ==========================================

$popularCoursesQuery = $pdo->query(
    "SELECT
        c.id,
        c.course_code,
        c.course_title,
        COUNT(d.id) AS download_count

     FROM courses c

     INNER JOIN materials m
        ON m.course_id = c.id
       AND m.status = 'approved'

     INNER JOIN downloads d
        ON d.material_id = m.id

     INNER JOIN users u
        ON d.user_id = u.id

     WHERE u.role = 'student'

     GROUP BY
        c.id,
        c.course_code,
        c.course_title

     ORDER BY download_count DESC, c.course_code ASC

     LIMIT 8"
);

$popularCourses = $popularCoursesQuery->fetchAll(PDO::FETCH_ASSOC);


// ==========================================
// MATERIAL CATEGORY DISTRIBUTION
// ==========================================

$categoryQuery = $pdo->query(
    "SELECT
        mt.id,
        mt.type_name,
        COUNT(m.id) AS total_materials

     FROM material_types mt

     LEFT JOIN materials m
        ON m.material_type_id = mt.id

     GROUP BY
        mt.id,
        mt.type_name

     ORDER BY total_materials DESC, mt.type_name ASC"
);

$categories = $categoryQuery->fetchAll(PDO::FETCH_ASSOC);


// ==========================================
// RECENT MATERIAL SUBMISSIONS
// ==========================================

$recentUploadsQuery = $pdo->query(
    "SELECT
        m.id,
        m.title,
        m.status,
        m.created_at,

        c.course_code,

        uploader.full_name AS uploader_name

     FROM materials m

     INNER JOIN courses c
        ON m.course_id = c.id

     INNER JOIN users uploader
        ON m.uploaded_by = uploader.id

     ORDER BY m.created_at DESC, m.id DESC

     LIMIT 8"
);

$recentUploads = $recentUploadsQuery->fetchAll(PDO::FETCH_ASSOC);


// ==========================================
// RECENT STUDENT DOWNLOADS
// ==========================================

$recentDownloadsQuery = $pdo->query(
    "SELECT
        d.id,
        d.downloaded_at,

        u.full_name AS student_name,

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

     LIMIT 8"
);

$recentDownloads = $recentDownloadsQuery->fetchAll(PDO::FETCH_ASSOC);


// ==========================================
// CATEGORY TOTAL FOR VISUALISATION
// ==========================================

$totalCategoryMaterials = 0;

foreach ($categories as $category) {
    $totalCategoryMaterials += (int) $category['total_materials'];
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>System Overview | SAMMS Administration</title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/app.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/admin.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/admin-overview.css">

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

            <a class="active"
               href="<?= BASE_URL ?>/admin/system-overview.php">
                System Overview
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

            <a href="<?= BASE_URL ?>/admin/material-review.php">
                Material Review
            </a>

            <a href="<?= BASE_URL ?>/admin/materials.php">
                All Materials
            </a>

            <a href="<?= BASE_URL ?>/admin/analytics.php">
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

                <h1>SAMMS System Overview</h1>

                <p>
                    A consolidated overview of users,
                    academic resources and student engagement.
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
             USER OVERVIEW
        =================================== -->

        <section class="admin-section">

            <div class="overview-section-heading">

                <div>

                    <h2>Platform Users</h2>

                    <p>
                        Registered accounts and account-status distribution.
                    </p>

                </div>

                <a href="<?= BASE_URL ?>/admin/users.php">
                    Manage Users
                </a>

            </div>


            <div class="overview-metric-grid">

                <div class="overview-metric">

                    <span>Total Users</span>

                    <strong>
                        <?= number_format((int) $userStats['total_users']) ?>
                    </strong>

                </div>


                <div class="overview-metric">

                    <span>Students</span>

                    <strong>
                        <?= number_format((int) $userStats['students']) ?>
                    </strong>

                </div>


                <div class="overview-metric">

                    <span>Contributors</span>

                    <strong>
                        <?= number_format((int) $userStats['contributors']) ?>
                    </strong>

                </div>


                <div class="overview-metric">

                    <span>Administrators</span>

                    <strong>
                        <?= number_format((int) $userStats['administrators']) ?>
                    </strong>

                </div>

            </div>


            <div class="overview-account-summary">

                <span>
                    Active accounts:
                    <strong><?= number_format((int) $userStats['active_accounts']) ?></strong>
                </span>

                <span>
                    Inactive accounts:
                    <strong><?= number_format((int) $userStats['inactive_accounts']) ?></strong>
                </span>

                <span>
                    Suspended accounts:
                    <strong><?= number_format((int) $userStats['suspended_accounts']) ?></strong>
                </span>

            </div>

        </section>


        <!-- ==================================
             MATERIAL OVERVIEW
        =================================== -->

        <section class="admin-section">

            <div class="overview-section-heading">

                <div>

                    <h2>Academic Resource Collection</h2>

                    <p>
                        Current status of all submitted academic materials.
                    </p>

                </div>

                <a href="<?= BASE_URL ?>/admin/materials.php">
                    Manage Materials
                </a>

            </div>


            <div class="overview-metric-grid">

                <div class="overview-metric">

                    <span>Total Materials</span>

                    <strong>
                        <?= number_format((int) $materialStats['total_materials']) ?>
                    </strong>

                </div>


                <div class="overview-metric">

                    <span>Pending</span>

                    <strong>
                        <?= number_format((int) $materialStats['pending']) ?>
                    </strong>

                </div>


                <div class="overview-metric">

                    <span>Approved</span>

                    <strong>
                        <?= number_format((int) $materialStats['approved']) ?>
                    </strong>

                </div>


                <div class="overview-metric">

                    <span>Rejected</span>

                    <strong>
                        <?= number_format((int) $materialStats['rejected']) ?>
                    </strong>

                </div>

            </div>

        </section>


        <!-- ==================================
             STUDENT ENGAGEMENT
        =================================== -->

        <section class="admin-section">

            <div class="overview-section-heading">

                <div>

                    <h2>Student Engagement</h2>

                    <p>
                        Recorded download activity across the platform.
                    </p>

                </div>

                <a href="<?= BASE_URL ?>/admin/analytics.php">
                    View Detailed Analytics
                </a>

            </div>


            <div class="overview-metric-grid">

                <div class="overview-metric">

                    <span>Total Downloads</span>

                    <strong>
                        <?= number_format((int) $downloadStats['total_downloads']) ?>
                    </strong>

                </div>


                <div class="overview-metric">

                    <span>Unique Students</span>

                    <strong>
                        <?= number_format((int) $downloadStats['unique_students']) ?>
                    </strong>

                </div>


                <div class="overview-metric">

                    <span>Different Materials</span>

                    <strong>
                        <?= number_format((int) $downloadStats['unique_materials']) ?>
                    </strong>

                </div>

            </div>

            <p class="overview-note">
                Download totals represent recorded student download requests,
                not independently verified completed transfers.
            </p>

        </section>


        <!-- ==================================
             MONTHLY USER REGISTRATIONS
        =================================== -->

        <section class="admin-section overview-chart-section">

            <div class="overview-section-heading">

                <div>

                    <h2>Monthly User Registrations</h2>

                    <p>
                        New user accounts registered during the last six months.
                    </p>

                </div>

            </div>


            <div class="overview-chart">

                <?php foreach ($userTrend as $trend): ?>

                    <?php

                    $width = (
                        $trend['count'] / $userMaximum
                    ) * 100;

                    ?>

                    <div class="overview-chart-row">

                        <span><?= e($trend['label']) ?></span>

                        <div class="overview-chart-track">

                            <div
                                class="overview-chart-bar user-chart-bar"
                                style="width: <?= (float) $width ?>%;"
                            ></div>

                        </div>

                        <strong><?= number_format($trend['count']) ?></strong>

                    </div>

                <?php endforeach; ?>

            </div>

        </section>


        <!-- ==================================
             MONTHLY MATERIAL SUBMISSIONS
        =================================== -->

        <section class="admin-section overview-chart-section">

            <div class="overview-section-heading">

                <div>

                    <h2>Monthly Material Submissions</h2>

                    <p>
                        New academic material submissions during the last six months.
                    </p>

                </div>

            </div>


            <div class="overview-chart">

                <?php foreach ($uploadTrend as $trend): ?>

                    <?php

                    $width = (
                        $trend['count'] / $uploadMaximum
                    ) * 100;

                    ?>

                    <div class="overview-chart-row">

                        <span><?= e($trend['label']) ?></span>

                        <div class="overview-chart-track">

                            <div
                                class="overview-chart-bar upload-chart-bar"
                                style="width: <?= (float) $width ?>%;"
                            ></div>

                        </div>

                        <strong><?= number_format($trend['count']) ?></strong>

                    </div>

                <?php endforeach; ?>

            </div>

        </section>


        <!-- ==================================
             MONTHLY DOWNLOAD ACTIVITY
        =================================== -->

        <section class="admin-section overview-chart-section">

            <div class="overview-section-heading">

                <div>

                    <h2>Monthly Student Downloads</h2>

                    <p>
                        Recorded student download requests during the last six months.
                    </p>

                </div>

            </div>


            <div class="overview-chart">

                <?php foreach ($downloadTrend as $trend): ?>

                    <?php

                    $width = (
                        $trend['count'] / $downloadMaximum
                    ) * 100;

                    ?>

                    <div class="overview-chart-row">

                        <span><?= e($trend['label']) ?></span>

                        <div class="overview-chart-track">

                            <div
                                class="overview-chart-bar download-chart-bar"
                                style="width: <?= (float) $width ?>%;"
                            ></div>

                        </div>

                        <strong><?= number_format($trend['count']) ?></strong>

                    </div>

                <?php endforeach; ?>

            </div>

        </section>


        <!-- ==================================
             MATERIAL CATEGORY DISTRIBUTION
        =================================== -->

        <section class="admin-section">

            <div class="overview-section-heading">

                <div>

                    <h2>Material Categories</h2>

                    <p>
                        Distribution of academic resources by category.
                    </p>

                </div>

                <a href="<?= BASE_URL ?>/admin/material-types.php">
                    Manage Categories
                </a>

            </div>


            <?php if (!empty($categories)): ?>

                <div class="overview-category-list">

                    <?php foreach ($categories as $category): ?>

                        <?php

                        $categoryTotal = (int) $category['total_materials'];

                        $percentage = $totalCategoryMaterials > 0
                            ? ($categoryTotal / $totalCategoryMaterials) * 100
                            : 0;

                        ?>

                        <div class="overview-category-item">

                            <div class="overview-category-heading">

                                <strong>
                                    <?= e($category['type_name']) ?>
                                </strong>

                                <span>
                                    <?= number_format($categoryTotal) ?>
                                    materials
                                </span>

                            </div>


                            <div class="overview-category-track">

                                <div
                                    class="overview-category-bar"
                                    style="width: <?= (float) $percentage ?>%;"
                                ></div>

                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>

            <?php else: ?>

                <div class="empty-state">
                    No material categories have been created.
                </div>

            <?php endif; ?>

        </section>


        <!-- ==================================
             MOST DOWNLOADED COURSES
        =================================== -->

        <section class="admin-section">

            <div class="overview-section-heading">

                <div>

                    <h2>Popular Academic Courses</h2>

                    <p>
                        Courses with the highest recorded student downloads.
                    </p>

                </div>

            </div>


            <?php if (!empty($popularCourses)): ?>

                <div class="overview-data-table-wrapper">

                    <table class="overview-data-table">

                        <thead>

                            <tr>
                                <th>Course Code</th>
                                <th>Course Title</th>
                                <th>Downloads</th>
                            </tr>

                        </thead>


                        <tbody>

                            <?php foreach ($popularCourses as $course): ?>

                                <tr>

                                    <td>
                                        <strong><?= e($course['course_code']) ?></strong>
                                    </td>

                                    <td>
                                        <?= e($course['course_title']) ?>
                                    </td>

                                    <td>
                                        <?= number_format((int) $course['download_count']) ?>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php else: ?>

                <div class="empty-state">
                    No student course downloads have been recorded yet.
                </div>

            <?php endif; ?>

        </section>


        <!-- ==================================
             RECENT MATERIAL SUBMISSIONS
        =================================== -->

        <section class="admin-section">

            <div class="overview-section-heading">

                <div>

                    <h2>Recent Material Submissions</h2>

                    <p>
                        Latest academic resources submitted by contributors.
                    </p>

                </div>

                <a href="<?= BASE_URL ?>/admin/materials.php">
                    View All Materials
                </a>

            </div>


            <?php if (!empty($recentUploads)): ?>

                <div class="overview-data-table-wrapper">

                    <table class="overview-data-table">

                        <thead>

                            <tr>
                                <th>Material</th>
                                <th>Course</th>
                                <th>Contributor</th>
                                <th>Status</th>
                                <th>Submitted</th>
                            </tr>

                        </thead>


                        <tbody>

                            <?php foreach ($recentUploads as $material): ?>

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

                                        <span class="admin-material-status status-<?= e($material['status']) ?>">

                                            <?= e(ucfirst($material['status'])) ?>

                                        </span>

                                    </td>

                                    <td>
                                        <?= e(date(
                                            'd M Y',
                                            strtotime($material['created_at'])
                                        )) ?>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php else: ?>

                <div class="empty-state">
                    No academic materials have been submitted yet.
                </div>

            <?php endif; ?>

        </section>


        <!-- ==================================
             RECENT STUDENT ACTIVITY
        =================================== -->

        <section class="admin-section">

            <div class="overview-section-heading">

                <div>

                    <h2>Recent Student Activity</h2>

                    <p>
                        Latest recorded downloads from student accounts.
                    </p>

                </div>

                <a href="<?= BASE_URL ?>/admin/analytics.php">
                    Detailed Analytics
                </a>

            </div>


            <?php if (!empty($recentDownloads)): ?>

                <div class="overview-data-table-wrapper">

                    <table class="overview-data-table">

                        <thead>

                            <tr>
                                <th>Student</th>
                                <th>Material</th>
                                <th>Course</th>
                                <th>Download Date</th>
                            </tr>

                        </thead>


                        <tbody>

                            <?php foreach ($recentDownloads as $download): ?>

                                <tr>

                                    <td>
                                        <?= e($download['student_name']) ?>
                                    </td>

                                    <td>
                                        <?= e($download['title']) ?>
                                    </td>

                                    <td>
                                        <?= e($download['course_code']) ?>
                                    </td>

                                    <td>
                                        <?= e(date(
                                            'd M Y, h:i A',
                                            strtotime($download['downloaded_at'])
                                        )) ?>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php else: ?>

                <div class="empty-state">
                    No student download activity has been recorded.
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
