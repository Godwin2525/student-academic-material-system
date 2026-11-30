
<?php

require_once __DIR__ . '/../includes/init.php';

require_role(['admin']);


// ==========================================
// FLASH MESSAGES
// ==========================================

$success = $_SESSION['flash_success'] ?? '';
$error = $_SESSION['flash_error'] ?? '';

unset($_SESSION['flash_success']);
unset($_SESSION['flash_error']);


// ==========================================
// GET DEPARTMENTS
// ==========================================

$departments = $pdo->query(
    "SELECT id, department_name
     FROM departments
     ORDER BY department_name ASC"
)->fetchAll();


// ==========================================
// HANDLE COURSE ACTIONS
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {

        $_SESSION['flash_error'] =
            'Invalid form session. Please try again.';

        redirect('/admin/courses.php');
    }

    $action = $_POST['action'] ?? '';

    $courseId = filter_var(
        $_POST['course_id'] ?? '',
        FILTER_VALIDATE_INT
    );

    $departmentId = filter_var(
        $_POST['department_id'] ?? '',
        FILTER_VALIDATE_INT
    );

    $courseCode = strtoupper(trim(
        $_POST['course_code'] ?? ''
    ));

    $courseTitle = trim(
        $_POST['course_title'] ?? ''
    );

    $level = trim(
        $_POST['level'] ?? ''
    );

    $semester = $_POST['semester'] ?? '';

    $description = trim(
        $_POST['description'] ?? ''
    );


    try {

        // CREATE OR UPDATE COURSE
        if (
            $action === 'create' ||
            $action === 'update'
        ) {

            if (
                !$departmentId ||
                $courseCode === '' ||
                $courseTitle === '' ||
                $level === '' ||
                !in_array($semester, ['first', 'second'], true)
            ) {

                $_SESSION['flash_error'] =
                    'Please complete all required course information.';

            } elseif (
                strlen($courseCode) > 30 ||
                strlen($courseTitle) > 180 ||
                strlen($level) > 30
            ) {

                $_SESSION['flash_error'] =
                    'One or more course fields exceed their allowed length.';

            } else {

                // Check whether the department exists.
                $departmentCheck = $pdo->prepare(
                    "SELECT id
                     FROM departments
                     WHERE id = :id"
                );

                $departmentCheck->execute([
                    'id' => $departmentId
                ]);

                if (!$departmentCheck->fetch()) {

                    $_SESSION['flash_error'] =
                        'Please select a valid department.';

                } else {

                    if ($action === 'create') {

                        $stmt = $pdo->prepare(
                            "INSERT INTO courses (
                                department_id,
                                course_code,
                                course_title,
                                level,
                                semester,
                                description
                            ) VALUES (
                                :department_id,
                                :course_code,
                                :course_title,
                                :level,
                                :semester,
                                :description
                            )"
                        );

                        $stmt->execute([
                            'department_id' => $departmentId,
                            'course_code' => $courseCode,
                            'course_title' => $courseTitle,
                            'level' => $level,
                            'semester' => $semester,
                            'description' => $description ?: null
                        ]);

                        $_SESSION['flash_success'] =
                            'Course created successfully.';

                    } else {

                        if (!$courseId) {

                            $_SESSION['flash_error'] =
                                'Invalid course selected.';

                        } else {

                            $stmt = $pdo->prepare(
                                "UPDATE courses
                                 SET
                                    department_id = :department_id,
                                    course_code = :course_code,
                                    course_title = :course_title,
                                    level = :level,
                                    semester = :semester,
                                    description = :description
                                 WHERE id = :id"
                            );

                            $stmt->execute([
                                'department_id' => $departmentId,
                                'course_code' => $courseCode,
                                'course_title' => $courseTitle,
                                'level' => $level,
                                'semester' => $semester,
                                'description' => $description ?: null,
                                'id' => $courseId
                            ]);

                            $_SESSION['flash_success'] =
                                'Course updated successfully.';
                        }
                    }
                }
            }
        }


        // DELETE COURSE
        elseif ($action === 'delete') {

            if (!$courseId) {

                $_SESSION['flash_error'] =
                    'Invalid course selected.';

            } else {

                // Check whether materials use this course.
                $materialCheck = $pdo->prepare(
                    "SELECT COUNT(*)
                     FROM materials
                     WHERE course_id = :id"
                );

                $materialCheck->execute([
                    'id' => $courseId
                ]);

                $materialCount = (int) $materialCheck->fetchColumn();

                if ($materialCount > 0) {

                    $_SESSION['flash_error'] =
                        'This course cannot be deleted because academic materials are linked to it.';

                } else {

                    $delete = $pdo->prepare(
                        "DELETE FROM courses
                         WHERE id = :id"
                    );

                    $delete->execute([
                        'id' => $courseId
                    ]);

                    $_SESSION['flash_success'] =
                        'Course deleted successfully.';
                }
            }
        }

        else {

            $_SESSION['flash_error'] = 'Invalid course action.';

        }

    } catch (PDOException $e) {

        error_log($e->getMessage());

        if ($e->getCode() === '23000') {

            $_SESSION['flash_error'] =
                'This course offering already exists. Check its department, code, level and semester.';

        } else {

            $_SESSION['flash_error'] =
                'The course operation could not be completed.';

        }
    }

    redirect('/admin/courses.php');
}


// ==========================================
// LOAD COURSE FOR EDITING
// ==========================================

$editingCourse = null;

if (isset($_GET['edit'])) {

    $editId = filter_var(
        $_GET['edit'],
        FILTER_VALIDATE_INT
    );

    if (!$editId) {
        redirect('/admin/courses.php');
    }

    $stmt = $pdo->prepare(
        "SELECT *
         FROM courses
         WHERE id = :id"
    );

    $stmt->execute([
        'id' => $editId
    ]);

    $editingCourse = $stmt->fetch();

    if (!$editingCourse) {
        redirect('/admin/courses.php');
    }
}


// ==========================================
// SEARCH AND FILTER COURSES
// ==========================================

$search = trim($_GET['search'] ?? '');

$departmentFilter = filter_var(
    $_GET['department_id'] ?? '',
    FILTER_VALIDATE_INT
);

$levelFilter = trim($_GET['level'] ?? '');

$semesterFilter = $_GET['semester'] ?? '';

if (!in_array($semesterFilter, ['first', 'second'], true)) {
    $semesterFilter = '';
}

$conditions = [];
$params = [];

if ($search !== '') {

    $conditions[] = "(
        c.course_code LIKE :course_code
        OR c.course_title LIKE :course_title
    )";

    $searchValue = '%' . $search . '%';

    $params['course_code'] = $searchValue;
    $params['course_title'] = $searchValue;
}

if ($departmentFilter) {

    $conditions[] = "c.department_id = :department_id";

    $params['department_id'] = $departmentFilter;
}

if ($levelFilter !== '') {

    $conditions[] = "c.level = :level";

    $params['level'] = $levelFilter;
}

if ($semesterFilter !== '') {

    $conditions[] = "c.semester = :semester";

    $params['semester'] = $semesterFilter;
}


$sql = "
    SELECT
        c.*,
        d.department_name

    FROM courses c

    INNER JOIN departments d
        ON c.department_id = d.id
";

if (count($conditions) > 0) {
    $sql .= " WHERE " . implode(' AND ', $conditions);
}

$sql .= "
    ORDER BY
        d.department_name ASC,
        c.level ASC,
        c.course_code ASC

    LIMIT 200
";

$stmt = $pdo->prepare($sql);

$stmt->execute($params);

$courses = $stmt->fetchAll();

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Course Management | SAMMS</title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/app.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/admin.css">

</head>

<body>

<div class="admin-layout">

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

            <a class="active"
               href="<?= BASE_URL ?>/admin/courses.php">
                Courses Management
            </a>

            <a href="<?= BASE_URL ?>/admin/material-types.php">
                Material Categories
            </a>
             <a href="<?= BASE_URL ?>/admin/settings.php">
                System Settings
            </a>


        </nav>

        <p class="admin-menu-title">Website</p>

        <nav class="admin-nav">

            <a href="<?= BASE_URL ?>/">
                Visit Homepage
            </a>

        </nav>

    </aside>


    <main class="admin-main">


        <header class="admin-header">

            <div>

                <h1>Course Management</h1>

                <p>
                    Organise academic courses by department, level and semester.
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
                        type="submit"
                        class="admin-logout"
                    >
                        Log Out
                    </button>

                </form>

            </div>

        </header>


        <?php if ($success): ?>

            <div class="alert success">
                <?= e($success) ?>
            </div>

        <?php endif; ?>


        <?php if ($error): ?>

            <div class="alert error">
                <?= e($error) ?>
            </div>

        <?php endif; ?>


        <!-- COURSE FORM -->

        <section class="admin-section">

            <h2>
                <?= $editingCourse
                    ? 'Edit Course'
                    : 'Add New Course' ?>
            </h2>


            <?php if (count($departments) > 0): ?>

                <form method="POST" action="">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($_SESSION['csrf_token']) ?>"
                    >

                    <input
                        type="hidden"
                        name="action"
                        value="<?= $editingCourse ? 'update' : 'create' ?>"
                    >

                    <?php if ($editingCourse): ?>

                        <input
                            type="hidden"
                            name="course_id"
                            value="<?= e($editingCourse['id']) ?>"
                        >

                    <?php endif; ?>


                    <div class="admin-form-grid">

                        <div class="field">

                            <label for="department_id">
                                Department
                            </label>

                            <select
                                id="department_id"
                                name="department_id"
                                required
                            >

                                <option value="">
                                    Select Department
                                </option>

                                <?php foreach ($departments as $department): ?>

                                    <option
                                        value="<?= e($department['id']) ?>"
                                        <?= (string)($editingCourse['department_id'] ?? '') ===
                                            (string)$department['id']
                                            ? 'selected' : '' ?>
                                    >
                                        <?= e($department['department_name']) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>


                        <div class="field">

                            <label for="course_code">
                                Course Code
                            </label>

                            <input
                                type="text"
                                id="course_code"
                                name="course_code"
                                maxlength="30"
                                value="<?= e($editingCourse['course_code'] ?? '') ?>"
                                placeholder="Enter official course code"
                                required
                            >

                        </div>


                        <div class="field">

                            <label for="course_title">
                                Course Title
                            </label>

                            <input
                                type="text"
                                id="course_title"
                                name="course_title"
                                maxlength="180"
                                value="<?= e($editingCourse['course_title'] ?? '') ?>"
                                placeholder="Enter official course title"
                                required
                            >

                        </div>


                        <div class="field">

                            <label for="level">
                                Academic Level
                            </label>

                            <input
                                type="text"
                                id="level"
                                name="level"
                                maxlength="30"
                                value="<?= e($editingCourse['level'] ?? '') ?>"
                                placeholder="Use official level naming"
                                required
                            >

                        </div>


                        <div class="field">

                            <label for="semester">
                                Semester
                            </label>

                            <select
                                id="semester"
                                name="semester"
                                required
                            >

                                <option value="">
                                    Select Semester
                                </option>

                                <option
                                    value="first"
                                    <?= ($editingCourse['semester'] ?? '') === 'first'
                                        ? 'selected' : '' ?>
                                >
                                    First Semester
                                </option>

                                <option
                                    value="second"
                                    <?= ($editingCourse['semester'] ?? '') === 'second'
                                        ? 'selected' : '' ?>
                                >
                                    Second Semester
                                </option>

                            </select>

                        </div>

                    </div>


                    <div class="field">

                        <label for="description">
                            Course Description
                        </label>

                        <textarea
                            id="description"
                            name="description"
                            rows="4"
                            placeholder="Enter course description"
                        ><?= e($editingCourse['description'] ?? '') ?></textarea>

                    </div>


                    <button
                        type="submit"
                        class="admin-button"
                    >
                        <?= $editingCourse
                            ? 'Update Course'
                            : 'Add Course' ?>
                    </button>


                    <?php if ($editingCourse): ?>

                        <a
                            href="<?= BASE_URL ?>/admin/courses.php"
                            class="admin-reset"
                        >
                            Cancel Editing
                        </a>

                    <?php endif; ?>

                </form>

            <?php else: ?>

                <div class="alert error">
                    No departments exist yet. Create a department before adding courses.
                </div>

                <a
                    class="admin-button admin-button-link"
                    href="<?= BASE_URL ?>/admin/departments.php"
                >
                    Manage Departments
                </a>

            <?php endif; ?>

        </section>


        <!-- COURSE SEARCH -->

        <section class="admin-section">

            <h2>Search and Filter Courses</h2>

            <form
                method="GET"
                action=""
                class="admin-filter-form"
            >

                <input
                    type="search"
                    name="search"
                    placeholder="Search course code or title"
                    value="<?= e($search) ?>"
                >


                <select name="department_id">

                    <option value="">
                        All Departments
                    </option>

                    <?php foreach ($departments as $department): ?>

                        <option
                            value="<?= e($department['id']) ?>"
                            <?= (string)$departmentFilter ===
                                (string)$department['id']
                                ? 'selected' : '' ?>
                        >
                            <?= e($department['department_name']) ?>
                        </option>

                    <?php endforeach; ?>

                </select>


                <input
                    type="search"
                    name="level"
                    placeholder="Academic level"
                    value="<?= e($levelFilter) ?>"
                >


                <select name="semester">

                    <option value="">
                        All Semesters
                    </option>

                    <option value="first"
                        <?= $semesterFilter === 'first' ? 'selected' : '' ?>>
                        First Semester
                    </option>

                    <option value="second"
                        <?= $semesterFilter === 'second' ? 'selected' : '' ?>>
                        Second Semester
                    </option>

                </select>


                <button
                    type="submit"
                    class="admin-button"
                >
                    Search
                </button>


                <a
                    href="<?= BASE_URL ?>/admin/courses.php"
                    class="admin-reset"
                >
                    Reset
                </a>

            </form>

        </section>


        <!-- COURSE TABLE -->

        <section class="admin-section">

            <h2>Registered Courses</h2>

            <p class="muted">
                Showing up to 200 matching course offerings.
            </p>


            <?php if (count($courses) > 0): ?>

                <table class="admin-table">

                    <thead>

                        <tr>
                            <th>Course Code</th>
                            <th>Course Title</th>
                            <th>Department</th>
                            <th>Level</th>
                            <th>Semester</th>
                            <th>Actions</th>
                        </tr>

                    </thead>


                    <tbody>

                        <?php foreach ($courses as $course): ?>

                            <tr>

                                <td>
                                    <?= e($course['course_code']) ?>
                                </td>

                                <td>
                                    <?= e($course['course_title']) ?>
                                </td>

                                <td>
                                    <?= e($course['department_name']) ?>
                                </td>

                                <td>
                                    <?= e($course['level']) ?>
                                </td>

                                <td>
                                    <?= e(ucfirst($course['semester'])) ?>
                                </td>

                                <td>

                                    <div class="admin-inline-actions">

                                        <a
                                            class="admin-small-link"
                                            href="<?= BASE_URL ?>/admin/courses.php?edit=<?= e($course['id']) ?>"
                                        >
                                            Edit
                                        </a>


                                        <form
                                            method="POST"
                                            action=""
                                            onsubmit="return confirm('Delete this course?');"
                                        >

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= e($_SESSION['csrf_token']) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="delete"
                                            >

                                            <input
                                                type="hidden"
                                                name="course_id"
                                                value="<?= e($course['id']) ?>"
                                            >

                                            <button
                                                type="submit"
                                                class="admin-danger-button"
                                            >
                                                Delete
                                            </button>

                                        </form>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            <?php else: ?>

                <div class="empty-state">
                    No matching courses found.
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
