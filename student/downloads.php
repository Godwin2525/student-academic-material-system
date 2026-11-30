
<?php

require_once __DIR__ . '/../includes/init.php';
require_role(['student']);

$studentId = (int) ($_SESSION['user_id'] ?? 0);

if ($studentId <= 0) {
    http_response_code(403);
    exit('Your student session could not be verified.');
}


// ==========================================
// VERIFY ACTIVE STUDENT
// ==========================================

$studentQuery = $pdo->prepare(
    "SELECT id, role, account_status, department_id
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
    exit('Your account is not authorised to access this page.');
}

$departmentId = (int) ($student['department_id'] ?? 0);


// ==========================================
// COUNT DOWNLOAD HISTORY
// ==========================================

$countQuery = $pdo->prepare(
    "SELECT COUNT(*)
     FROM downloads
     WHERE user_id = :user_id"
);

$countQuery->execute([
    'user_id' => $studentId
]);

$totalDownloads = (int) $countQuery->fetchColumn();


// ==========================================
// PAGINATION
// ==========================================

$perPage = 15;

$requestedPage = filter_var(
    $_GET['page'] ?? 1,
    FILTER_VALIDATE_INT
);

$currentPage = (
    $requestedPage !== false &&
    $requestedPage !== null &&
    $requestedPage > 0
) ? (int) $requestedPage : 1;

$totalPages = max(
    1,
    (int) ceil($totalDownloads / $perPage)
);

$currentPage = min($currentPage, $totalPages);

$offset = ($currentPage - 1) * $perPage;


// ==========================================
// FETCH STUDENT DOWNLOAD HISTORY
// ==========================================

$historyQuery = $pdo->prepare(
    "SELECT
        d.id AS download_id,
        d.downloaded_at,

        m.id AS material_id,
        m.title,
        m.original_filename,
        m.file_size_bytes,
        m.status,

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

     LIMIT {$perPage}
     OFFSET {$offset}"
);

$historyQuery->execute([
    'user_id' => $studentId
]);

$downloads = $historyQuery->fetchAll(PDO::FETCH_ASSOC);


// ==========================================
// FILE SIZE FORMATTER
// ==========================================

function samms_history_size($bytes): string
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

    <title>Download History | SAMMS</title>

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

            <img class="admin-brand-logo" src="<?= BASE_URL ?>/assets/images/samms-logo.png" alt="SAMMS logo">

            <div>
                <strong>SAMMS</strong>
                <small>Student Portal</small>
            </div>

        </div>


        <p class="admin-menu-title">Main Menu</p>

        <nav class="admin-nav">

            <a href="<?= BASE_URL ?>/student/dashboard.php">
                Dashboard
            </a>

            <a href="<?= BASE_URL ?>/student/materials.php">
                Academic Materials
            </a>

            <a class="active"
               href="<?= BASE_URL ?>/student/downloads.php">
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

                <h1>Download History</h1>

                <p>
                    View your previously downloaded academic resources.
                </p>

            </div>


            <div>

                <span class="admin-user">
                    <?= e($_SESSION['full_name'] ?? 'Student') ?>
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


        <!-- DOWNLOAD SUMMARY -->

        <section class="student-history-summary">

            <div>

                <span>Total Download Records</span>

                <h2>
                    <?= number_format($totalDownloads) ?>
                </h2>

            </div>

            <p>
                This is your personal download history.
                Each successful download request is recorded separately.
            </p>

        </section>


        <!-- HISTORY LIST -->

        <section class="student-dashboard-section">

            <div class="student-dashboard-section-heading">

                <div>

                    <h2>Your Downloaded Materials</h2>

                    <p>
                        Most recent downloads appear first.
                    </p>

                </div>

                <a href="<?= BASE_URL ?>/student/materials.php">
                    Browse Materials
                </a>

            </div>


            <?php if (!empty($downloads)): ?>

                <div class="student-dashboard-list">

                    <?php foreach ($downloads as $download): ?>

                        <article class="student-history-card">


                            <div class="student-history-information">

                                <h3>
                                    <?= e($download['title']) ?>
                                </h3>

                                <p>
                                    <?= e($download['course_code']) ?>
                                    -
                                    <?= e($download['course_title']) ?>
                                </p>

                                <div class="student-history-details">

                                    <span>
                                        Category:
                                        <?= e($download['type_name']) ?>
                                    </span>

                                    <span>
                                        File:
                                        <?= e($download['original_filename']) ?>
                                    </span>

                                    <span>
                                        Size:
                                        <?= e(samms_history_size($download['file_size_bytes'])) ?>
                                    </span>

                                    <span>
                                        Downloaded:
                                        <?= e(date(
                                            'd M Y, h:i A',
                                            strtotime($download['downloaded_at'])
                                        )) ?>
                                    </span>

                                </div>

                            </div>


                            <div class="student-history-action">

                                <?php if (
                                    $download['status'] === 'approved' &&
                                    $departmentId > 0 &&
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


                <!-- PAGINATION -->

                <?php if ($totalPages > 1): ?>

                    <nav class="student-pagination"
                         aria-label="Download history pages">


                        <?php if ($currentPage > 1): ?>

                            <a href="<?= BASE_URL ?>/student/downloads.php?page=<?= $currentPage - 1 ?>">
                                Previous
                            </a>

                        <?php endif; ?>


                        <span>
                            Page <?= $currentPage ?>
                            of <?= $totalPages ?>
                        </span>


                        <?php if ($currentPage < $totalPages): ?>

                            <a href="<?= BASE_URL ?>/student/downloads.php?page=<?= $currentPage + 1 ?>">
                                Next
                            </a>

                        <?php endif; ?>


                    </nav>

                <?php endif; ?>


            <?php else: ?>

                <div class="student-dashboard-empty">

                    <h3>No Download History</h3>

                    <p>
                        You haven't downloaded any academic materials yet.
                        Your download records will appear here.
                    </p>

                    <a
                        href="<?= BASE_URL ?>/student/materials.php"
                        class="student-search-button"
                        style="display:inline-block; text-decoration:none;"
                    >
                        Browse Academic Materials
                    </a>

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
