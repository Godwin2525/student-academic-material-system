
<?php

require_once __DIR__ . '/../includes/init.php';
require_role(['admin']);


// ==========================================
// LOAD FILTER OPTIONS
// ==========================================

$courses = $pdo->query(
    "SELECT id, course_code, course_title
     FROM courses
     ORDER BY course_code"
)->fetchAll(PDO::FETCH_ASSOC);


$materialTypes = $pdo->query(
    "SELECT id, type_name
     FROM material_types
     ORDER BY type_name"
)->fetchAll(PDO::FETCH_ASSOC);


// ==========================================
// MATERIAL STATISTICS
// ==========================================

$statsQuery = $pdo->query(
    "SELECT
        COUNT(*) AS total,
        COALESCE(SUM(status = 'pending'), 0) AS pending,
        COALESCE(SUM(status = 'approved'), 0) AS approved,
        COALESCE(SUM(status = 'rejected'), 0) AS rejected
     FROM materials"
);

$stats = $statsQuery->fetch(PDO::FETCH_ASSOC);


// ==========================================
// READ SEARCH AND FILTER VALUES
// ==========================================

$search = trim((string) ($_GET['q'] ?? ''));

if (function_exists('mb_substr')) {
    $search = mb_substr($search, 0, 100, 'UTF-8');
} else {
    $search = substr($search, 0, 100);
}


// Status filter
$status = (string) ($_GET['status'] ?? '');

if (!in_array($status, ['pending', 'approved', 'rejected'], true)) {
    $status = '';
}


// Course filter
$rawCourseId = (string) ($_GET['course_id'] ?? '');

$courseId = ctype_digit($rawCourseId)
    ? (int) $rawCourseId
    : 0;

$validCourseIds = array_map(
    'intval',
    array_column($courses, 'id')
);

if (
    $courseId > 0 &&
    !in_array($courseId, $validCourseIds, true)
) {
    $courseId = 0;
}


// Category filter
$rawTypeId = (string) ($_GET['type_id'] ?? '');

$typeId = ctype_digit($rawTypeId)
    ? (int) $rawTypeId
    : 0;

$validTypeIds = array_map(
    'intval',
    array_column($materialTypes, 'id')
);

if (
    $typeId > 0 &&
    !in_array($typeId, $validTypeIds, true)
) {
    $typeId = 0;
}


// ==========================================
// BUILD FILTER QUERY
// ==========================================

$where = ['1 = 1'];

$params = [];


if ($search !== '') {

    $where[] = "(
        m.title LIKE :title
        OR m.original_filename LIKE :filename
        OR c.course_code LIKE :course_code
        OR c.course_title LIKE :course_title
        OR uploader.full_name LIKE :uploader
        OR uploader.email LIKE :email
    )";

    $pattern = '%' . $search . '%';

    $params['title'] = $pattern;
    $params['filename'] = $pattern;
    $params['course_code'] = $pattern;
    $params['course_title'] = $pattern;
    $params['uploader'] = $pattern;
    $params['email'] = $pattern;
}


if ($status !== '') {

    $where[] = 'm.status = :status';

    $params['status'] = $status;
}


if ($courseId > 0) {

    $where[] = 'm.course_id = :course_id';

    $params['course_id'] = $courseId;
}


if ($typeId > 0) {

    $where[] = 'm.material_type_id = :type_id';

    $params['type_id'] = $typeId;
}


$whereSQL = implode(' AND ', $where);


// ==========================================
// COMMON TABLE JOINS
// ==========================================

$joins = "

    FROM materials m

    INNER JOIN courses c
        ON m.course_id = c.id

    INNER JOIN material_types mt
        ON m.material_type_id = mt.id

    INNER JOIN users uploader
        ON m.uploaded_by = uploader.id

    LEFT JOIN users reviewer
        ON m.reviewed_by = reviewer.id

";


// ==========================================
// COUNT FILTERED MATERIALS
// ==========================================

$countQuery = $pdo->prepare(
    "SELECT COUNT(*)
     $joins
     WHERE $whereSQL"
);

$countQuery->execute($params);

$totalFiltered = (int) $countQuery->fetchColumn();


// ==========================================
// PAGINATION
// ==========================================

$perPage = 15;

$rawPage = (string) ($_GET['page'] ?? '1');

$currentPage = ctype_digit($rawPage)
    ? max(1, (int) $rawPage)
    : 1;

$totalPages = max(
    1,
    (int) ceil($totalFiltered / $perPage)
);

$currentPage = min($currentPage, $totalPages);

$offset = ($currentPage - 1) * $perPage;


// ==========================================
// FETCH MATERIALS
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

        uploader.full_name AS uploader_name,
        uploader.email AS uploader_email,

        reviewer.full_name AS reviewer_name

     $joins

     WHERE $whereSQL

     ORDER BY m.created_at DESC, m.id DESC

     LIMIT $perPage
     OFFSET $offset"
);

$materialsQuery->execute($params);

$materials = $materialsQuery->fetchAll(PDO::FETCH_ASSOC);


// ==========================================
// FORMAT FILE SIZE
// ==========================================

function admin_material_size($bytes): string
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
// PRESERVE FILTERS IN PAGINATION
// ==========================================

$paginationParams = [
    'q' => $search,
    'status' => $status,
    'course_id' => $courseId ?: '',
    'type_id' => $typeId ?: ''
];

$paginationParams = array_filter(
    $paginationParams,
    fn($value) => $value !== ''
);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>All Academic Materials | SAMMS Administration</title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/app.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/admin.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/admin-materials.css">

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

            <a class="active"
               href="<?= BASE_URL ?>/admin/materials.php">
                All Materials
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

                <h1>Academic Materials Management</h1>

                <p>
                    Monitor all academic resources submitted to SAMMS.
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
             STATISTICS
        =================================== -->

        <section class="admin-stats">


            <div class="admin-stat-card">

                <span>Total Materials</span>

                <h2>
                    <?= number_format((int) $stats['total']) ?>
                </h2>

                <small>All submitted resources</small>

            </div>


            <div class="admin-stat-card">

                <span>Pending</span>

                <h2>
                    <?= number_format((int) $stats['pending']) ?>
                </h2>

                <small>Awaiting review</small>

            </div>


            <div class="admin-stat-card">

                <span>Approved</span>

                <h2>
                    <?= number_format((int) $stats['approved']) ?>
                </h2>

                <small>Available resources</small>

            </div>


            <div class="admin-stat-card">

                <span>Rejected</span>

                <h2>
                    <?= number_format((int) $stats['rejected']) ?>
                </h2>

                <small>Submissions not approved</small>

            </div>


        </section>


        <!-- ==================================
             PAGE INTRODUCTION
        =================================== -->

        <section class="admin-materials-heading">

            <div>

                <h2>All Academic Materials</h2>

                <p>
                    Search, filter and inspect academic resources
                    submitted by contributors.
                </p>

            </div>

            <a
                href="<?= BASE_URL ?>/admin/material-review.php"
                class="admin-review-link"
            >
                Open Review Queue
            </a>

        </section>


        <!-- ==================================
             SEARCH AND FILTERS
        =================================== -->

        <section class="admin-section admin-materials-filters">

            <form
                method="GET"
                action="<?= BASE_URL ?>/admin/materials.php"
            >

                <div class="admin-material-search">

                    <label for="q">
                        Search Materials
                    </label>

                    <input
                        type="search"
                        name="q"
                        id="q"
                        value="<?= e($search) ?>"
                        maxlength="100"
                        placeholder="Search title, filename, course or contributor..."
                    >

                </div>


                <div class="admin-material-filter-grid">


                    <div>

                        <label for="status">
                            Review Status
                        </label>

                        <select name="status" id="status">

                            <option value="">
                                All Statuses
                            </option>

                            <option value="pending"
                                <?= $status === 'pending' ? 'selected' : '' ?>>
                                Pending
                            </option>

                            <option value="approved"
                                <?= $status === 'approved' ? 'selected' : '' ?>>
                                Approved
                            </option>

                            <option value="rejected"
                                <?= $status === 'rejected' ? 'selected' : '' ?>>
                                Rejected
                            </option>

                        </select>

                    </div>


                    <div>

                        <label for="course_id">
                            Course
                        </label>

                        <select name="course_id" id="course_id">

                            <option value="">
                                All Courses
                            </option>

                            <?php foreach ($courses as $course): ?>

                                <option
                                    value="<?= (int) $course['id'] ?>"
                                    <?= $courseId === (int) $course['id'] ? 'selected' : '' ?>
                                >

                                    <?= e($course['course_code']) ?>
                                    -
                                    <?= e($course['course_title']) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <div>

                        <label for="type_id">
                            Material Category
                        </label>

                        <select name="type_id" id="type_id">

                            <option value="">
                                All Categories
                            </option>

                            <?php foreach ($materialTypes as $type): ?>

                                <option
                                    value="<?= (int) $type['id'] ?>"
                                    <?= $typeId === (int) $type['id'] ? 'selected' : '' ?>
                                >

                                    <?= e($type['type_name']) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                </div>


                <div class="admin-material-filter-actions">

                    <button type="submit">
                        Apply Filters
                    </button>

                    <a href="<?= BASE_URL ?>/admin/materials.php">
                        Clear Filters
                    </a>

                </div>

            </form>

        </section>


        <!-- ==================================
             MATERIAL RESULTS
        =================================== -->

        <section class="admin-section">


            <div class="admin-material-results-heading">

                <h2>Material Records</h2>

                <span>
                    <?= number_format($totalFiltered) ?> result(s)
                </span>

            </div>


            <?php if (!empty($materials)): ?>


                <div class="admin-materials-table-wrapper">

                    <table class="admin-materials-table">

                        <thead>

                            <tr>

                                <th>Material</th>

                                <th>Course</th>

                                <th>Category</th>

                                <th>Contributor</th>

                                <th>Status</th>

                                <th>Submitted</th>

                                <th>Actions</th>

                            </tr>

                        </thead>


                        <tbody>


                            <?php foreach ($materials as $material): ?>

                                <tr>


                                    <td>

                                        <strong>
                                            <?= e($material['title']) ?>
                                        </strong>

                                        <small>
                                            <?= e($material['original_filename']) ?>
                                        </small>

                                        <small>
                                            <?= e(admin_material_size($material['file_size_bytes'])) ?>
                                        </small>

                                    </td>


                                    <td>

                                        <strong>
                                            <?= e($material['course_code']) ?>
                                        </strong>

                                        <small>
                                            <?= e($material['course_title']) ?>
                                        </small>

                                        <small>
                                            <?= e($material['level']) ?>
                                            ·
                                            <?= e(ucfirst($material['semester'])) ?>
                                        </small>

                                    </td>


                                    <td>
                                        <?= e($material['type_name']) ?>
                                    </td>


                                    <td>

                                        <strong>
                                            <?= e($material['uploader_name']) ?>
                                        </strong>

                                        <small>
                                            <?= e($material['uploader_email']) ?>
                                        </small>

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

                                        <?php if ($material['reviewed_at']): ?>

                                            <small>
                                                Reviewed:
                                                <?= e(date(
                                                    'd M Y',
                                                    strtotime($material['reviewed_at'])
                                                )) ?>
                                            </small>

                                        <?php endif; ?>

                                    </td>


                                    <td>

                                        <div class="admin-material-actions">

                                            <a
                                                href="<?= BASE_URL ?>/admin/material-file.php?id=<?= (int) $material['id'] ?>"
                                                class="admin-material-view"
                                            >
                                                Inspect File
                                            </a>


                                            <?php if ($material['status'] === 'pending'): ?>

                                                <a
                                                    href="<?= BASE_URL ?>/admin/material-review.php"
                                                    class="admin-material-review"
                                                >
                                                    Review Queue
                                                </a>

                                            <?php endif; ?>

                                        </div>

                                    </td>


                                </tr>


                                <?php if (
                                    $material['status'] === 'rejected' &&
                                    !empty($material['rejection_reason'])
                                ): ?>

                                    <tr class="admin-material-rejection-row">

                                        <td colspan="7">

                                            <strong>
                                                Rejection reason:
                                            </strong>

                                            <?= nl2br(e($material['rejection_reason'])) ?>

                                        </td>

                                    </tr>

                                <?php endif; ?>


                            <?php endforeach; ?>


                        </tbody>

                    </table>

                </div>


                <!-- PAGINATION -->

                <?php if ($totalPages > 1): ?>

                    <nav class="admin-material-pagination">


                        <?php if ($currentPage > 1): ?>

                            <a href="<?= BASE_URL ?>/admin/materials.php?<?= e(http_build_query(array_merge($paginationParams, ['page' => $currentPage - 1]))) ?>">
                                Previous
                            </a>

                        <?php endif; ?>


                        <span>
                            Page <?= $currentPage ?>
                            of <?= $totalPages ?>
                        </span>


                        <?php if ($currentPage < $totalPages): ?>

                            <a href="<?= BASE_URL ?>/admin/materials.php?<?= e(http_build_query(array_merge($paginationParams, ['page' => $currentPage + 1]))) ?>">
                                Next
                            </a>

                        <?php endif; ?>


                    </nav>

                <?php endif; ?>


            <?php else: ?>


                <div class="empty-state">

                    <h3>No Materials Found</h3>

                    <p>
                        No academic materials match the selected
                        search or filters.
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
