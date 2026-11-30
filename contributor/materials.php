
<?php

require_once __DIR__ . '/../includes/init.php';
require_role(['contributor']);

require_once __DIR__ . '/../includes/contributor-access.php';
require_active_contributor($pdo);

$contributorId = (int) ($_SESSION['user_id'] ?? 0);

if ($contributorId <= 0) {
    http_response_code(403);
    exit('Your contributor session could not be verified. Please log in again.');
}


// ==========================================
// LOAD THIS CONTRIBUTOR'S MATERIALS
// ==========================================

$materialsQuery = $pdo->prepare(
    "SELECT
        materials.id,
        materials.title,
        materials.description,
        materials.original_filename,
        materials.file_size_bytes,
        materials.academic_session,
        materials.status,
        materials.rejection_reason,
        materials.created_at,
        materials.reviewed_at,

        courses.course_code,
        courses.course_title,
        courses.level,
        courses.semester,

        material_types.type_name

     FROM materials

     INNER JOIN courses
        ON materials.course_id = courses.id

     INNER JOIN material_types
        ON materials.material_type_id = material_types.id

     WHERE materials.uploaded_by = :user_id

     ORDER BY materials.created_at DESC, materials.id DESC"
);

$materialsQuery->execute([
    'user_id' => $contributorId
]);

$materials = $materialsQuery->fetchAll(PDO::FETCH_ASSOC);


// ==========================================
// CALCULATE STATISTICS
// ==========================================

$stats = [
    'total' => count($materials),
    'pending' => 0,
    'approved' => 0,
    'rejected' => 0
];

foreach ($materials as $material) {

    $status = $material['status'];

    if (array_key_exists($status, $stats)) {
        $stats[$status]++;
    }
}


// ==========================================
// FORMAT FILE SIZE
// ==========================================

function samms_material_size($bytes): string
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

    <title>My Materials | SAMMS Contributor Portal</title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/app.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/admin.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/contributor.css">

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
                <small>Contributor Portal</small>
            </div>

        </div>


        <p class="admin-menu-title">Main Menu</p>

        <nav class="admin-nav">

            <a href="<?= BASE_URL ?>/contributor/dashboard.php">
                Dashboard
            </a>

            <a href="<?= BASE_URL ?>/contributor/upload.php">
                Upload Material
            </a>

            <a class="active"
               href="<?= BASE_URL ?>/contributor/materials.php">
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
         MAIN CONTENT
    =================================== -->

    <main class="admin-main">


        <!-- HEADER -->

        <header class="admin-header">

            <div>

                <h1>My Materials</h1>

                <p>
                    View and track your academic material submissions.
                </p>

            </div>


            <div>

                <span class="admin-user">
                    <?= e($_SESSION['full_name'] ?? 'Contributor') ?>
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
                    <?= number_format($stats['total']) ?>
                </h2>

                <small>All your submissions</small>

            </div>


            <div class="admin-stat-card">

                <span>Pending</span>

                <h2>
                    <?= number_format($stats['pending']) ?>
                </h2>

                <small>Awaiting review</small>

            </div>


            <div class="admin-stat-card">

                <span>Approved</span>

                <h2>
                    <?= number_format($stats['approved']) ?>
                </h2>

                <small>Passed administrator review</small>

            </div>


            <div class="admin-stat-card">

                <span>Rejected</span>

                <h2>
                    <?= number_format($stats['rejected']) ?>
                </h2>

                <small>Require attention</small>

            </div>

        </section>


        <!-- ==================================
             PAGE ACTION
        =================================== -->

        <section class="materials-page-heading">

            <div>

                <h2>Your Academic Submissions</h2>

                <p>
                    The list below contains materials submitted
                    through your contributor account.
                </p>

            </div>

            <a
                href="<?= BASE_URL ?>/contributor/upload.php"
                class="materials-upload-button"
            >
                Upload New Material
            </a>

        </section>


        <!-- ==================================
             MATERIAL LIST
        =================================== -->

        <?php if (!empty($materials)): ?>

            <section class="my-materials-list">

                <?php foreach ($materials as $material): ?>

                    <?php

                    $status = $material['status'];

                    $statusClass = in_array(
                        $status,
                        ['pending', 'approved', 'rejected'],
                        true
                    ) ? $status : 'unknown';

                    $statusLabel = ucfirst($statusClass);

                    ?>

                    <article class="my-material-card">


                        <!-- CARD HEADER -->

                        <div class="my-material-header">

                            <div>

                                <h3>
                                    <?= e($material['title']) ?>
                                </h3>

                                <span class="my-material-status my-material-status-<?= e($statusClass) ?>">

                                    <?= e($statusLabel) ?>

                                </span>

                            </div>

                            <span class="my-material-date">

                                Submitted:
                                <?= e(date('d M Y', strtotime($material['created_at']))) ?>

                            </span>

                        </div>


                        <!-- COURSE INFORMATION -->

                        <div class="my-material-information">

                            <div>

                                <strong>Course</strong>

                                <span>
                                    <?= e($material['course_code']) ?>
                                    - <?= e($material['course_title']) ?>
                                </span>

                            </div>


                            <div>

                                <strong>Level</strong>

                                <span>
                                    <?= e($material['level']) ?>
                                </span>

                            </div>


                            <div>

                                <strong>Semester</strong>

                                <span>
                                    <?= e(ucfirst($material['semester'])) ?>
                                </span>

                            </div>


                            <div>

                                <strong>Category</strong>

                                <span>
                                    <?= e($material['type_name']) ?>
                                </span>

                            </div>


                            <div>

                                <strong>Academic Session</strong>

                                <span>
                                    <?= e($material['academic_session'] ?: 'Not specified') ?>
                                </span>

                            </div>


                            <div>

                                <strong>File Name</strong>

                                <span class="material-filename">
                                    <?= e($material['original_filename']) ?>
                                </span>

                            </div>


                            <div>

                                <strong>File Size</strong>

                                <span>
                                    <?= e(samms_material_size($material['file_size_bytes'])) ?>
                                </span>

                            </div>

                        </div>


                        <!-- DESCRIPTION -->

                        <?php if (!empty($material['description'])): ?>

                            <div class="my-material-description">

                                <strong>Description</strong>

                                <p>
                                    <?= nl2br(e($material['description'])) ?>
                                </p>

                            </div>

                        <?php endif; ?>


                        <!-- PENDING STATUS MESSAGE -->

                        <?php if ($status === 'pending'): ?>

                            <div class="my-material-notice pending-notice">

                                <strong>Awaiting Administrator Review</strong>

                                <p>
                                    Your document has been submitted successfully
                                    and is waiting for the administrator's review.
                                </p>

                            </div>

                        <?php endif; ?>


                        <!-- APPROVED STATUS MESSAGE -->

                        <?php if ($status === 'approved'): ?>

                            <div class="my-material-notice approved-notice">

                                <strong>Material Approved</strong>

                                <p>
                                    Your document has passed administrator review.

                                    Student download access will be enabled after
                                    the secure student download system is implemented.
                                </p>

                            </div>

                        <?php endif; ?>


                        <!-- REJECTION REASON -->

                        <?php if ($status === 'rejected'): ?>

                            <div class="my-material-notice rejected-notice">

                                <strong>
                                    Administrator's Rejection Feedback
                                </strong>

                                <?php if (!empty($material['rejection_reason'])): ?>

                                    <p>
                                        <?= nl2br(e($material['rejection_reason'])) ?>
                                    </p>

                                <?php else: ?>

                                    <p>
                                        No rejection explanation was recorded.
                                        Please contact the administrator.
                                    </p>

                                <?php endif; ?>

                                <div class="rejection-instruction">

                                    Review the feedback and prepare a corrected
                                    document before submitting it again through
                                    Upload Material.

                                </div>

                                <a
                                    href="<?= BASE_URL ?>/contributor/upload.php"
                                    class="resubmit-material-button"
                                >
                                    Submit Corrected Material
                                </a>

                            </div>

                        <?php endif; ?>


                        <!-- REVIEW DATE -->

                        <?php if (!empty($material['reviewed_at'])): ?>

                            <div class="my-material-review-date">

                                Reviewed on:
                                <?= e(date('d M Y, h:i A', strtotime($material['reviewed_at']))) ?>

                            </div>

                        <?php endif; ?>


                    </article>

                <?php endforeach; ?>

            </section>


        <?php else: ?>


            <!-- EMPTY STATE -->

            <section class="materials-empty-state">

                <h2>No Materials Yet</h2>

                <p>
                    You haven't submitted any academic materials.
                    Your uploaded documents will appear here.
                </p>

                <a
                    href="<?= BASE_URL ?>/contributor/upload.php"
                    class="materials-upload-button"
                >
                    Upload Your First Material
                </a>

            </section>


        <?php endif; ?>


        <p class="muted">
            SAMMS Contributor Portal · Yaba College of Technology
        </p>


    </main>

</div>

</body>
</html>
