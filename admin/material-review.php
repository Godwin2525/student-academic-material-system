
<?php

require_once __DIR__ . '/../includes/init.php';
require_role(['admin']);

$adminId = (int) ($_SESSION['user_id'] ?? 0);

if ($adminId <= 0) {
    http_response_code(403);
    exit('Administrator session could not be verified.');
}

$errors = [];
$successMessage = '';


// ==========================================
// SUCCESS MESSAGES
// ==========================================

$result = $_GET['result'] ?? '';

if ($result === 'approved') {
    $successMessage = 'Material successfully approved.';
} elseif ($result === 'rejected') {
    $successMessage = 'Material successfully rejected.';
}


// ==========================================
// PROCESS APPROVAL AND REJECTION
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedToken = (string) ($_POST['csrf_token'] ?? '');
    $sessionToken = (string) ($_SESSION['csrf_token'] ?? '');

    if (
        $sessionToken === '' ||
        !hash_equals($sessionToken, $submittedToken)
    ) {
        $errors[] = 'Security verification failed. Refresh the page and try again.';
    } else {

        $materialId = (int) ($_POST['material_id'] ?? 0);
        $action = (string) ($_POST['action'] ?? '');

        if ($materialId <= 0) {

            $errors[] = 'Invalid material selected.';

        } elseif (!in_array($action, ['approve', 'reject'], true)) {

            $errors[] = 'Invalid review action.';

        } else {

            try {

                if ($action === 'approve') {

                    $reviewQuery = $pdo->prepare(
                        "UPDATE materials
                         SET
                            status = 'approved',
                            reviewed_by = :admin_id,
                            reviewed_at = NOW(),
                            rejection_reason = NULL
                         WHERE id = :material_id
                         AND status = 'pending'"
                    );

                    $reviewQuery->execute([
                        'admin_id' => $adminId,
                        'material_id' => $materialId
                    ]);

                    if ($reviewQuery->rowCount() === 1) {

                        header(
                            'Location: '
                            . BASE_URL
                            . '/admin/material-review.php?result=approved'
                        );

                        exit;

                    } else {

                        $errors[] = 'This material is no longer pending review. Refresh the page.';
                    }
                }


                if ($action === 'reject') {

                    $rejectionReason = trim(
                        (string) ($_POST['rejection_reason'] ?? '')
                    );

                    $reasonLength = function_exists('mb_strlen')
                        ? mb_strlen($rejectionReason, 'UTF-8')
                        : strlen($rejectionReason);

                    if ($rejectionReason === '') {

                        $errors[] = 'Please provide a reason for rejecting this material.';

                    } elseif ($reasonLength > 2000) {

                        $errors[] = 'The rejection reason cannot exceed 2,000 characters.';

                    } else {

                        $reviewQuery = $pdo->prepare(
                            "UPDATE materials
                             SET
                                status = 'rejected',
                                reviewed_by = :admin_id,
                                reviewed_at = NOW(),
                                rejection_reason = :reason
                             WHERE id = :material_id
                             AND status = 'pending'"
                        );

                        $reviewQuery->execute([
                            'admin_id' => $adminId,
                            'reason' => $rejectionReason,
                            'material_id' => $materialId
                        ]);

                        if ($reviewQuery->rowCount() === 1) {

                            header(
                                'Location: '
                                . BASE_URL
                                . '/admin/material-review.php?result=rejected'
                            );

                            exit;

                        } else {

                            $errors[] = 'This material is no longer pending review. Refresh the page.';
                        }
                    }
                }

            } catch (Throwable $error) {

                error_log(
                    'SAMMS material review error: '
                    . $error->getMessage()
                );

                $errors[] = 'The review action failed. Please try again.';
            }
        }
    }
}


// ==========================================
// LOAD PENDING MATERIALS
// ==========================================

$pendingQuery = $pdo->query(
    "SELECT
        materials.id,
        materials.title,
        materials.description,
        materials.original_filename,
        materials.file_size_bytes,
        materials.academic_session,
        materials.created_at,

        courses.course_code,
        courses.course_title,
        courses.level,
        courses.semester,

        material_types.type_name,

        users.full_name AS uploader_name,
        users.email AS uploader_email

     FROM materials

     INNER JOIN courses
        ON materials.course_id = courses.id

     INNER JOIN material_types
        ON materials.material_type_id = material_types.id

     INNER JOIN users
        ON materials.uploaded_by = users.id

     WHERE materials.status = 'pending'

     ORDER BY materials.created_at ASC"
);

$pendingMaterials = $pendingQuery->fetchAll(PDO::FETCH_ASSOC);


// ==========================================
// FORMATTERS
// ==========================================

function review_date($date): string
{
    return date('d M Y, h:i A', strtotime($date));
}

function review_file_size($bytes): string
{
    $bytes = (int) $bytes;

    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    }

    return number_format($bytes / 1024, 2) . ' KB';
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Material Review | SAMMS Administration</title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/app.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/admin.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/admin-review.css">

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

            <a href="<?= BASE_URL ?>/admin/users.php">
                User Management
            </a>

            <a href="<?= BASE_URL ?>/admin/departments.php">
                Departments Management
            </a>

            <a href="<?= BASE_URL ?>/admin/courses.php">
                Courses Management
            </a>

            <a class="active"
               href="<?= BASE_URL ?>/admin/material-review.php">
                Material Review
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


    <!-- MAIN CONTENT -->

    <main class="admin-main">

        <header class="admin-header">

            <div>

                <h1>Academic Material Review</h1>

                <p>
                    Inspect, approve or reject submitted academic resources.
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


        <!-- FEEDBACK -->

        <?php if ($successMessage !== ''): ?>

            <div class="review-success">
                <?= e($successMessage) ?>
            </div>

        <?php endif; ?>


        <?php if (!empty($errors)): ?>

            <div class="review-error">

                <strong>Unable to complete the action:</strong>

                <ul>

                    <?php foreach ($errors as $error): ?>

                        <li><?= e($error) ?></li>

                    <?php endforeach; ?>

                </ul>

            </div>

        <?php endif; ?>


        <!-- REVIEW QUEUE -->

        <section class="admin-section">

            <div class="review-heading">

                <div>

                    <h2>Pending Submissions</h2>

                    <p>
                        Review each document before making it available
                        to students.
                    </p>

                </div>

                <span class="review-count">
                    <?= count($pendingMaterials) ?> Pending
                </span>

            </div>


            <?php if (!empty($pendingMaterials)): ?>

                <?php foreach ($pendingMaterials as $material): ?>

                    <article class="review-card">

                        <div class="review-card-header">

                            <div>

                                <h3>
                                    <?= e($material['title']) ?>
                                </h3>

                                <span class="status status-pending">
                                    Pending Review
                                </span>

                            </div>

                            <small>
                                Submitted:
                                <?= e(review_date($material['created_at'])) ?>
                            </small>

                        </div>


                        <div class="review-information">

                            <div>
                                <strong>Course</strong>
                                <span>
                                    <?= e($material['course_code']) ?>
                                    - <?= e($material['course_title']) ?>
                                </span>
                            </div>

                            <div>
                                <strong>Level</strong>
                                <span><?= e($material['level']) ?></span>
                            </div>

                            <div>
                                <strong>Semester</strong>
                                <span>
                                    <?= e(ucfirst($material['semester'])) ?>
                                </span>
                            </div>

                            <div>
                                <strong>Category</strong>
                                <span><?= e($material['type_name']) ?></span>
                            </div>

                            <div>
                                <strong>Academic Session</strong>
                                <span>
                                    <?= e($material['academic_session'] ?: 'Not specified') ?>
                                </span>
                            </div>

                            <div>
                                <strong>File</strong>
                                <span>
                                    <?= e($material['original_filename']) ?>
                                    (<?= e(review_file_size($material['file_size_bytes'])) ?>)
                                </span>
                            </div>

                            <div>
                                <strong>Submitted By</strong>
                                <span><?= e($material['uploader_name']) ?></span>
                            </div>

                            <div>
                                <strong>Contributor Email</strong>
                                <span><?= e($material['uploader_email']) ?></span>
                            </div>

                        </div>


                        <?php if (!empty($material['description'])): ?>

                            <div class="review-description">

                                <strong>Description</strong>

                                <p>
                                    <?= nl2br(e($material['description'])) ?>
                                </p>

                            </div>

                        <?php endif; ?>


                        <!-- DOWNLOAD -->

                        <div class="review-download-area">

                            <a
                                class="review-download"
                                href="<?= BASE_URL ?>/admin/material-file.php?id=<?= (int) $material['id'] ?>"
                            >
                                Download Document for Inspection
                            </a>

                        </div>


                        <!-- APPROVAL -->

                        <div class="review-actions">

                            <form method="POST"
                                  action="<?= BASE_URL ?>/admin/material-review.php">

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= e($_SESSION['csrf_token']) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="material_id"
                                    value="<?= (int) $material['id'] ?>"
                                >

                                <input
                                    type="hidden"
                                    name="action"
                                    value="approve"
                                >

                                <button
                                    type="submit"
                                    class="review-approve"
                                >
                                    Approve Material
                                </button>

                            </form>

                        </div>


                        <!-- REJECTION -->

                        <form
                            method="POST"
                            action="<?= BASE_URL ?>/admin/material-review.php"
                            class="review-rejection-form"
                        >

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= e($_SESSION['csrf_token']) ?>"
                            >

                            <input
                                type="hidden"
                                name="material_id"
                                value="<?= (int) $material['id'] ?>"
                            >

                            <input
                                type="hidden"
                                name="action"
                                value="reject"
                            >

                            <label for="reason-<?= (int) $material['id'] ?>">
                                Rejection Reason
                            </label>

                            <textarea
                                id="reason-<?= (int) $material['id'] ?>"
                                name="rejection_reason"
                                rows="3"
                                maxlength="2000"
                                required
                                placeholder="Explain why this material cannot be approved..."
                            ></textarea>

                            <button
                                type="submit"
                                class="review-reject"
                            >
                                Reject Material
                            </button>

                        </form>

                    </article>

                <?php endforeach; ?>

            <?php else: ?>

                <div class="empty-state">

                    <h3>No Pending Materials</h3>

                    <p>
                        All submitted materials have been reviewed.
                        New submissions will appear here.
                    </p>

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
