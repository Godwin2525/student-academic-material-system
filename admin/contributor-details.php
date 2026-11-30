
<?php

require_once __DIR__ . '/../includes/init.php';
require_role(['admin']);


// ==========================================
// VALIDATE CONTRIBUTOR ID
// ==========================================

$rawId = (string) ($_GET['id'] ?? '');

$contributorId = (
    ctype_digit($rawId) && (int) $rawId > 0
) ? (int) $rawId : 0;

if ($contributorId <= 0) {
    http_response_code(400);
    exit('Invalid contributor ID.');
}


// ==========================================
// LOAD CONTRIBUTOR PROFILE
// ==========================================

$profileQuery = $pdo->prepare(
    "SELECT
        id,
        full_name,
        email,
        role,
        account_status,
        created_at

     FROM users

     WHERE id = :contributor_id
       AND role = 'contributor'

     LIMIT 1"
);

$profileQuery->execute([
    'contributor_id' => $contributorId
]);

$contributor = $profileQuery->fetch(PDO::FETCH_ASSOC);


if (!$contributor) {
    http_response_code(404);
    exit('Contributor account not found.');
}


// ==========================================
// LOAD CONTRIBUTOR SUBMISSION STATISTICS
// ==========================================

$statsQuery = $pdo->prepare(
    "SELECT
        COUNT(*) AS total,

        COALESCE(
            SUM(status = 'pending'),
            0
        ) AS pending,

        COALESCE(
            SUM(status = 'approved'),
            0
        ) AS approved,

        COALESCE(
            SUM(status = 'rejected'),
            0
        ) AS rejected

     FROM materials

     WHERE uploaded_by = :contributor_id"
);

$statsQuery->execute([
    'contributor_id' => $contributorId
]);

$stats = $statsQuery->fetch(PDO::FETCH_ASSOC);


// ==========================================
// MATERIAL HISTORY PAGINATION
// ==========================================

$totalMaterials = (int) $stats['total'];

$perPage = 15;

$rawPage = (string) ($_GET['page'] ?? '1');

$currentPage = ctype_digit($rawPage)
    ? max(1, (int) $rawPage)
    : 1;

$totalPages = max(
    1,
    (int) ceil($totalMaterials / $perPage)
);

$currentPage = min($currentPage, $totalPages);

$offset = ($currentPage - 1) * $perPage;


// ==========================================
// FETCH CONTRIBUTOR'S MATERIAL HISTORY
// ==========================================

$materialsQuery = $pdo->prepare(
    "SELECT
        m.id,
        m.title,
        m.original_filename,
        m.file_size_bytes,
        m.academic_session,
        m.status,
        m.rejection_reason,
        m.created_at,
        m.reviewed_at,

        c.course_code,
        c.course_title,
        c.level,
        c.semester,

        mt.type_name,

        reviewer.full_name AS reviewer_name

     FROM materials m

     INNER JOIN courses c
        ON m.course_id = c.id

     INNER JOIN material_types mt
        ON m.material_type_id = mt.id

     LEFT JOIN users reviewer
        ON m.reviewed_by = reviewer.id

     WHERE m.uploaded_by = :contributor_id

     ORDER BY m.created_at DESC, m.id DESC

     LIMIT {$perPage}
     OFFSET {$offset}"
);

$materialsQuery->execute([
    'contributor_id' => $contributorId
]);

$materials = $materialsQuery->fetchAll(PDO::FETCH_ASSOC);


// ==========================================
// FILE SIZE FORMATTER
// ==========================================

function contributor_detail_size($bytes): string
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


// ==========================================
// STATUS CLASS
// ==========================================

function contributor_detail_status_class($status): string
{
    if (in_array(
        $status,
        ['pending', 'approved', 'rejected'],
        true
    )) {
        return $status;
    }

    return 'unknown';
}


// ==========================================
// PAGINATION URL
// ==========================================

function contributor_detail_page_url(
    int $contributorId,
    int $page
): string {

    return BASE_URL
        . '/admin/contributor-details.php?'
        . http_build_query([
            'id' => $contributorId,
            'page' => $page
        ]);
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>
        <?= e($contributor['full_name']) ?> | Contributor Profile | SAMMS
    </title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/app.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/admin.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/admin-contributors.css">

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

            <a class="active"
               href="<?= BASE_URL ?>/admin/contributors.php">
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

                <h1>Contributor Profile</h1>

                <p>
                    View contributor account information
                    and academic material submissions.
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
             BACK NAVIGATION
        =================================== -->

        <div class="contributor-profile-back">

            <a href="<?= BASE_URL ?>/admin/contributors.php">
                &larr; Back to Contributors
            </a>

        </div>


        <!-- ==================================
             CONTRIBUTOR PROFILE
        =================================== -->

        <section class="admin-section contributor-profile-card">

            <div class="contributor-profile-heading">

                <div class="contributor-avatar">

                    <?= e(strtoupper(
                        function_exists('mb_substr')
                            ? mb_substr($contributor['full_name'], 0, 1, 'UTF-8')
                            : substr($contributor['full_name'], 0, 1)
                    )) ?>

                </div>


                <div class="contributor-profile-identity">

                    <h2>
                        <?= e($contributor['full_name']) ?>
                    </h2>

                    <p>
                        <?= e($contributor['email']) ?>
                    </p>

                    <span class="contributor-account-status account-<?= e($contributor['account_status']) ?>">

                        <?= e(ucfirst($contributor['account_status'])) ?>

                    </span>

                </div>


            </div>


            <div class="contributor-profile-details">

                <div>

                    <strong>Contributor ID</strong>

                    <span>
                        <?= (int) $contributor['id'] ?>
                    </span>

                </div>


                <div>

                    <strong>Account Role</strong>

                    <span>
                        Contributor
                    </span>

                </div>


                <div>

                    <strong>Registration Date</strong>

                    <span>
                        <?= e(date(
                            'd M Y',
                            strtotime($contributor['created_at'])
                        )) ?>
                    </span>

                </div>


                <div>

                    <strong>Account Status</strong>

                    <span>
                        <?= e(ucfirst($contributor['account_status'])) ?>
                    </span>

                </div>

            </div>


        </section>

<!-- ==========================================
     CONTRIBUTOR ACCOUNT ACCESS MANAGEMENT
========================================== -->

    <?php if (($_GET['result'] ?? '') === 'status_updated'): ?>

        <div class="contributor-status-success">
            Contributor account status updated successfully.
        </div>

    <?php endif; ?>


    <section class="admin-section contributor-access-section">

        <div class="contributor-access-heading">

            <div>

                <h2>Account Access Management</h2>

                <p>
                    Manage this contributor's access to the
                    SAMMS contributor portal.
                </p>

            </div>

            <span class="contributor-account-status account-<?= e($contributor['account_status']) ?>">

                Current Status:
                <?= e(ucfirst($contributor['account_status'])) ?>

            </span>

        </div>


        <form
            method="POST"
            action="<?= BASE_URL ?>/admin/update-contributor-status.php"
            class="contributor-access-form"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION['csrf_token']) ?>"
            >

            <input
                type="hidden"
                name="contributor_id"
                value="<?= (int) $contributor['id'] ?>"
            >


            <div class="contributor-access-field">

                <label for="account_status">
                    Select Account Status
                </label>

                <select
                    name="account_status"
                    id="account_status"
                    required
                >

                    <option
                        value="active"
                        <?= $contributor['account_status'] === 'active' ? 'selected' : '' ?>
                    >
                        Active
                    </option>

                    <option
                        value="inactive"
                        <?= $contributor['account_status'] === 'inactive' ? 'selected' : '' ?>
                    >
                        Inactive
                    </option>

                    <option
                        value="suspended"
                        <?= $contributor['account_status'] === 'suspended' ? 'selected' : '' ?>
                    >
                        Suspended
                    </option>

                </select>

            </div>


            <button type="submit" class="contributor-status-update-button">
                Update Account Status
            </button>

        </form>


        <div class="contributor-access-explanation">

            <strong>Important</strong>

            <p>
                Changing a contributor's account status does not delete,
                approve, reject or modify any of their previously submitted
                academic materials.
            </p>

        </div>

    </section>


        <!-- ==================================
             SUBMISSION STATISTICS
        =================================== -->

        <section class="admin-stats">


            <div class="admin-stat-card">

                <span>Total Uploads</span>

                <h2>
                    <?= number_format((int) $stats['total']) ?>
                </h2>

                <small>All submitted materials</small>

            </div>


            <div class="admin-stat-card">

                <span>Pending</span>

                <h2>
                    <?= number_format((int) $stats['pending']) ?>
                </h2>

                <small>Awaiting administrator review</small>

            </div>


            <div class="admin-stat-card">

                <span>Approved</span>

                <h2>
                    <?= number_format((int) $stats['approved']) ?>
                </h2>

                <small>Approved academic materials</small>

            </div>


            <div class="admin-stat-card">

                <span>Rejected</span>

                <h2>
                    <?= number_format((int) $stats['rejected']) ?>
                </h2>

                <small>Materials not approved</small>

            </div>


        </section>


        <!-- ==================================
             SUBMISSION HISTORY
        =================================== -->

        <section class="admin-section contributor-submission-history">

            <div class="contributor-history-heading">

                <div>

                    <h2>Submission History</h2>

                    <p>
                        All academic materials submitted by
                        <?= e($contributor['full_name']) ?>.
                    </p>

                </div>


                <span>
                    <?= number_format($totalMaterials) ?> record(s)
                </span>

            </div>


            <?php if (!empty($materials)): ?>


                <div class="contributor-detail-list">


                    <?php foreach ($materials as $material): ?>

                        <?php

                        $statusClass = contributor_detail_status_class(
                            $material['status']
                        );

                        ?>


                        <article class="contributor-detail-material">


                            <!-- MATERIAL HEADER -->

                            <div class="contributor-detail-material-heading">

                                <div>

                                    <h3>
                                        <?= e($material['title']) ?>
                                    </h3>

                                    <span class="contributor-detail-status status-<?= e($statusClass) ?>">

                                        <?= e(ucfirst($material['status'])) ?>

                                    </span>

                                </div>


                                <span class="contributor-detail-submitted">

                                    Submitted:

                                    <?= e(date(
                                        'd M Y',
                                        strtotime($material['created_at'])
                                    )) ?>

                                </span>

                            </div>


                            <!-- MATERIAL DETAILS -->

                            <div class="contributor-detail-grid">

                                <div>

                                    <strong>Course</strong>

                                    <span>
                                        <?= e($material['course_code']) ?>
                                        -
                                        <?= e($material['course_title']) ?>
                                    </span>

                                </div>


                                <div>

                                    <strong>Level and Semester</strong>

                                    <span>
                                        <?= e($material['level']) ?>
                                        ·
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

                                    <strong>Original Filename</strong>

                                    <span>
                                        <?= e($material['original_filename']) ?>
                                    </span>

                                </div>


                                <div>

                                    <strong>File Size</strong>

                                    <span>
                                        <?= e(contributor_detail_size($material['file_size_bytes'])) ?>
                                    </span>

                                </div>

                            </div>


                            <!-- REVIEW INFORMATION -->

                            <?php if ($material['reviewed_at']): ?>

                                <div class="contributor-review-information">

                                    <strong>Administrator Review</strong>

                                    <p>

                                        Reviewed on:

                                        <?= e(date(
                                            'd M Y, h:i A',
                                            strtotime($material['reviewed_at'])
                                        )) ?>

                                    </p>


                                    <?php if (!empty($material['reviewer_name'])): ?>

                                        <p>
                                            Reviewed by:
                                            <?= e($material['reviewer_name']) ?>
                                        </p>

                                    <?php endif; ?>

                                </div>

                            <?php elseif ($material['status'] === 'pending'): ?>

                                <div class="contributor-pending-information">

                                    This submission is awaiting administrator review.

                                </div>

                            <?php endif; ?>


                            <!-- REJECTION REASON -->

                            <?php if ($material['status'] === 'rejected'): ?>

                                <div class="contributor-detail-rejection">

                                    <strong>Rejection Reason</strong>

                                    <p>

                                        <?= !empty($material['rejection_reason'])
                                            ? nl2br(e($material['rejection_reason']))
                                            : 'No rejection explanation was recorded.' ?>

                                    </p>

                                </div>

                            <?php endif; ?>


                            <!-- FILE ACTION -->

                            <div class="contributor-detail-actions">

                                <a
                                    href="<?= BASE_URL ?>/admin/material-file.php?id=<?= (int) $material['id'] ?>"
                                    class="contributor-inspect-file"
                                >
                                    Inspect Document
                                </a>


                                <?php if ($material['status'] === 'pending'): ?>

                                    <a
                                        href="<?= BASE_URL ?>/admin/material-review.php"
                                        class="contributor-open-review"
                                    >
                                        Open Review Queue
                                    </a>

                                <?php endif; ?>


                            </div>


                        </article>


                    <?php endforeach; ?>


                </div>


                <!-- PAGINATION -->

                <?php if ($totalPages > 1): ?>

                    <nav class="admin-material-pagination">

                        <?php if ($currentPage > 1): ?>

                            <a href="<?= e(contributor_detail_page_url(
                                $contributorId,
                                $currentPage - 1
                            )) ?>">
                                Previous
                            </a>

                        <?php endif; ?>


                        <span>

                            Page <?= $currentPage ?>
                            of <?= $totalPages ?>

                        </span>


                        <?php if ($currentPage < $totalPages): ?>

                            <a href="<?= e(contributor_detail_page_url(
                                $contributorId,
                                $currentPage + 1
                            )) ?>">
                                Next
                            </a>

                        <?php endif; ?>

                    </nav>

                <?php endif; ?>


            <?php else: ?>


                <div class="empty-state">

                    <h3>No Submissions Yet</h3>

                    <p>
                        This contributor has not uploaded any
                        academic materials.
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
