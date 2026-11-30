<?php

require_once __DIR__ . '/../includes/init.php';
require_role(['student']);

$studentId = (int) ($_SESSION['user_id'] ?? 0);

if ($studentId <= 0) {
    http_response_code(403);
    exit('Your student session could not be verified. Please log in again.');
}


// ==========================================
// VERIFY STUDENT ACCOUNT AND DEPARTMENT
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
    exit('Your student account is not authorised to access this catalogue.');
}

$departmentId = (int) ($student['department_id'] ?? 0);


// ==========================================
// LOAD FILTER OPTIONS FOR THIS DEPARTMENT
// ==========================================

$courses = [];
$levelOptions = [];

if ($departmentId > 0) {

    $coursesQuery = $pdo->prepare(
        "SELECT
            id,
            course_code,
            course_title,
            level,
            semester
         FROM courses
         WHERE department_id = :department_id
         ORDER BY level, course_code"
    );

    $coursesQuery->execute([
        'department_id' => $departmentId
    ]);

    $courses = $coursesQuery->fetchAll(PDO::FETCH_ASSOC);


    $levelsQuery = $pdo->prepare(
        "SELECT DISTINCT level
         FROM courses
         WHERE department_id = :department_id
         AND level IS NOT NULL
         AND level <> ''
         ORDER BY level"
    );

    $levelsQuery->execute([
        'department_id' => $departmentId
    ]);

    $levelOptions = $levelsQuery->fetchAll(PDO::FETCH_COLUMN);
}


$materialTypes = $pdo->query(
    "SELECT id, type_name
     FROM material_types
     ORDER BY type_name"
)->fetchAll(PDO::FETCH_ASSOC);


// ==========================================
// READ SEARCH AND FILTER VALUES
// ==========================================

$search = trim((string) ($_GET['q'] ?? ''));

if (function_exists('mb_substr')) {
    $search = mb_substr($search, 0, 100, 'UTF-8');
} else {
    $search = substr($search, 0, 100);
}


// Course filter
$rawCourseId = filter_var(
    $_GET['course_id'] ?? '',
    FILTER_VALIDATE_INT
);

$courseId = (
    $rawCourseId !== false &&
    $rawCourseId !== null &&
    $rawCourseId > 0
) ? (int) $rawCourseId : 0;


// Only accept course IDs belonging to this department.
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


// Material category filter
$rawTypeId = filter_var(
    $_GET['type_id'] ?? '',
    FILTER_VALIDATE_INT
);

$typeId = (
    $rawTypeId !== false &&
    $rawTypeId !== null &&
    $rawTypeId > 0
) ? (int) $rawTypeId : 0;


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


// Level filter
$level = trim((string) ($_GET['level'] ?? ''));

$validLevels = array_map(
    'strval',
    $levelOptions
);

if (!in_array($level, $validLevels, true)) {
    $level = '';
}


// Semester filter
$semester = strtolower(
    trim((string) ($_GET['semester'] ?? ''))
);

if (!in_array($semester, ['first', 'second'], true)) {
    $semester = '';
}


// ==========================================
// BUILD SECURE CATALOGUE FILTERS
// ==========================================

$where = [
    "m.status = 'approved'",
    "c.department_id = :department_id"
];

$params = [
    'department_id' => $departmentId
];


// Search material title, description and course details.
if ($search !== '') {

    $where[] = "(
        m.title LIKE :search_title
        OR m.description LIKE :search_description
        OR c.course_code LIKE :search_code
        OR c.course_title LIKE :search_course
    )";

    $searchPattern = '%' . $search . '%';

    $params['search_title'] = $searchPattern;
    $params['search_description'] = $searchPattern;
    $params['search_code'] = $searchPattern;
    $params['search_course'] = $searchPattern;
}


// Course filter
if ($courseId > 0) {
    $where[] = 'm.course_id = :course_id';
    $params['course_id'] = $courseId;
}


// Material category filter
if ($typeId > 0) {
    $where[] = 'm.material_type_id = :type_id';
    $params['type_id'] = $typeId;
}


// Level filter
if ($level !== '') {
    $where[] = 'c.level = :level';
    $params['level'] = $level;
}


// Semester filter
if ($semester !== '') {
    $where[] = 'c.semester = :semester';
    $params['semester'] = $semester;
}


$whereSQL = implode(' AND ', $where);


// ==========================================
// COUNT MATCHING APPROVED MATERIALS
// ==========================================

$countSQL = "
    SELECT COUNT(*)
    FROM materials m

    INNER JOIN courses c
        ON m.course_id = c.id

    WHERE {$whereSQL}
";

$countQuery = $pdo->prepare($countSQL);
$countQuery->execute($params);

$totalMaterials = (int) $countQuery->fetchColumn();


// ==========================================
// PAGINATION
// ==========================================

$perPage = 12;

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
    (int) ceil($totalMaterials / $perPage)
);

$currentPage = min($currentPage, $totalPages);

$offset = ($currentPage - 1) * $perPage;


// ==========================================
// FETCH APPROVED MATERIALS
// ==========================================

$materialsSQL = "
    SELECT
        m.id,
        m.title,
        m.description,
        m.original_filename,
        m.file_size_bytes,
        m.academic_session,
        m.mime_type,
        m.created_at,

        c.course_code,
        c.course_title,
        c.level,
        c.semester,

        mt.type_name

    FROM materials m

    INNER JOIN courses c
        ON m.course_id = c.id

    INNER JOIN material_types mt
        ON m.material_type_id = mt.id

    WHERE {$whereSQL}

    ORDER BY m.created_at DESC, m.id DESC

    LIMIT {$perPage}
    OFFSET {$offset}
";

$materialsQuery = $pdo->prepare($materialsSQL);
$materialsQuery->execute($params);

$materials = $materialsQuery->fetchAll(PDO::FETCH_ASSOC);


// ==========================================
// FORMAT FILE SIZE
// ==========================================

function student_material_size($bytes): string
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
// PAGINATION URL PARAMETERS
// ==========================================

$paginationParams = [
    'q' => $search,
    'course_id' => $courseId ?: '',
    'type_id' => $typeId ?: '',
    'level' => $level,
    'semester' => $semester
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

    <title>Academic Materials | SAMMS Student Portal</title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/app.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/admin.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/student.css">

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
                <small>Student Portal</small>
            </div>

        </div>


        <p class="admin-menu-title">Main Menu</p>

        <nav class="admin-nav">

            <a href="<?= BASE_URL ?>/student/dashboard.php">
                 Dashboard
            </a>

            <a class="active"
            href="<?= BASE_URL ?>/student/materials.php">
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


    <!-- ==================================
         MAIN CONTENT
    =================================== -->

    <main class="admin-main">


        <!-- HEADER -->

        <header class="admin-header">

            <div>

                <h1>Academic Materials</h1>

                <p>
                    Discover approved academic resources
                    from your department.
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


        <!-- ==================================
             CATALOGUE HEADING
        =================================== -->

        <section class="student-page-heading">

            <div>

                <h2>Browse Academic Resources</h2>

                <p>
                    Search and filter approved lecture notes,
                    assignments, handouts and past questions.
                </p>

            </div>

            <div class="student-result-count">

                <strong>
                    <?= number_format($totalMaterials) ?>
                </strong>

                <span>
                    Approved resources found
                </span>

            </div>

        </section>


        <!-- ==================================
             FILTER FORM
        =================================== -->

        <section class="student-filter-section">

            <form
                method="GET"
                action="<?= BASE_URL ?>/student/materials.php"
                class="student-filter-form"
            >


                <div class="student-search-field">

                    <label for="q">
                        Search Materials
                    </label>

                    <input
                        type="search"
                        id="q"
                        name="q"
                        maxlength="100"
                        value="<?= e($search) ?>"
                        placeholder="Search by title, course code or course name..."
                    >

                </div>


                <div class="student-filter-grid">


                    <div class="student-filter-field">

                        <label for="course_id">
                            Course
                        </label>

                        <select
                            id="course_id"
                            name="course_id"
                        >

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


                    <div class="student-filter-field">

                        <label for="type_id">
                            Material Category
                        </label>

                        <select
                            id="type_id"
                            name="type_id"
                        >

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


                    <div class="student-filter-field">

                        <label for="level">
                            Level
                        </label>

                        <select
                            id="level"
                            name="level"
                        >

                            <option value="">
                                All Levels
                            </option>

                            <?php foreach ($levelOptions as $levelOption): ?>

                                <option
                                    value="<?= e($levelOption) ?>"
                                    <?= $level === (string) $levelOption ? 'selected' : '' ?>
                                >

                                    <?= e($levelOption) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <div class="student-filter-field">

                        <label for="semester">
                            Semester
                        </label>

                        <select
                            id="semester"
                            name="semester"
                        >

                            <option value="">
                                All Semesters
                            </option>

                            <option
                                value="first"
                                <?= $semester === 'first' ? 'selected' : '' ?>
                            >
                                First Semester
                            </option>

                            <option
                                value="second"
                                <?= $semester === 'second' ? 'selected' : '' ?>
                            >
                                Second Semester
                            </option>

                        </select>

                    </div>


                </div>


                <div class="student-filter-actions">

                    <button
                        type="submit"
                        class="student-search-button"
                    >
                        Search Materials
                    </button>

                    <a
                        href="<?= BASE_URL ?>/student/materials.php"
                        class="student-clear-button"
                    >
                        Clear Filters
                    </a>

                </div>

            </form>

        </section>


        <!-- ==================================
             MATERIAL CARDS
        =================================== -->

        <?php if ($departmentId <= 0): ?>

            <section class="student-empty-state">

                <h2>Department Not Assigned</h2>

                <p>
                    Your account does not currently have a department
                    assigned. Please contact the administrator.
                </p>

            </section>


        <?php elseif (!empty($materials)): ?>

            <section class="student-material-grid">

                <?php foreach ($materials as $material): ?>

                    <article class="student-material-card">


                        <div class="student-material-card-top">

                            <span class="student-category-label">

                                <?= e($material['type_name']) ?>

                            </span>

                            <span class="student-approved-label">

                                Approved

                            </span>

                        </div>


                        <h3>
                            <?= e($material['title']) ?>
                        </h3>


                        <div class="student-course-details">

                            <strong>
                                <?= e($material['course_code']) ?>
                            </strong>

                            <span>
                                <?= e($material['course_title']) ?>
                            </span>

                        </div>


                        <?php if (!empty($material['description'])): ?>

                            <p class="student-material-description">

                                <?= nl2br(e($material['description'])) ?>

                            </p>

                        <?php endif; ?>


                        <div class="student-material-meta">

                            <div>

                                <span>Level</span>

                                <strong>
                                    <?= e($material['level']) ?>
                                </strong>

                            </div>


                            <div>

                                <span>Semester</span>

                                <strong>
                                    <?= e(ucfirst($material['semester'])) ?>
                                </strong>

                            </div>


                            <div>

                                <span>Academic Session</span>

                                <strong>
                                    <?= e($material['academic_session'] ?: 'Not specified') ?>
                                </strong>

                            </div>


                            <div>

                                <span>File Size</span>

                                <strong>
                                    <?= e(student_material_size($material['file_size_bytes'])) ?>
                                </strong>

                            </div>

                        </div>


                        <div class="student-material-footer">

                            <span class="student-upload-date">

                                 Added:
                                 <?= e(date('d M Y', strtotime($material['created_at']))) ?>

                             </span>

                                 <a
                                     class="student-download-button"
                                     href="<?= BASE_URL ?>/student/download.php?id=<?= (int) $material['id'] ?>"
                                    >
                                     Download Material
                                </a>

                        </div>


                    </article>

                <?php endforeach; ?>

            </section>


            <!-- ==================================
                 PAGINATION
            =================================== -->

            <?php if ($totalPages > 1): ?>

                <nav class="student-pagination"
                     aria-label="Catalogue pages">


                    <?php if ($currentPage > 1): ?>

                        <a href="<?= BASE_URL ?>/student/materials.php?<?= e(http_build_query(array_merge($paginationParams, ['page' => $currentPage - 1]))) ?>">

                            Previous

                        </a>

                    <?php endif; ?>


                    <span>

                        Page <?= $currentPage ?>
                        of <?= $totalPages ?>

                    </span>


                    <?php if ($currentPage < $totalPages): ?>

                        <a href="<?= BASE_URL ?>/student/materials.php?<?= e(http_build_query(array_merge($paginationParams, ['page' => $currentPage + 1]))) ?>">

                            Next

                        </a>

                    <?php endif; ?>


                </nav>

            <?php endif; ?>


        <?php else: ?>


            <!-- ==================================
                 EMPTY SEARCH RESULT
            =================================== -->

            <section class="student-empty-state">

                <h2>No Materials Found</h2>

                <p>
                    There are currently no approved academic materials
                    matching your search or selected filters.
                </p>

                <a
                    href="<?= BASE_URL ?>/student/materials.php"
                    class="student-clear-button"
                >
                    View All Approved Materials
                </a>

            </section>


        <?php endif; ?>


        <p class="muted">
            SAMMS Student Portal · Yaba College of Technology
        </p>


    </main>

</div>

</body>
</html>