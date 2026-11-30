<?php

require_once __DIR__ . '/includes/init.php';

// ==========================================
// PORTAL IDENTITY AND CURRENT VIEWER
// ==========================================

$portalName = samms_get_setting($pdo, 'portal_name', 'SAMMS');
$institutionName = samms_get_setting(
    $pdo,
    'institution_name',
    'Yaba College of Technology'
);
$currentAcademicSession = trim(
    samms_get_setting($pdo, 'current_academic_session', '')
);
$supportEmail = trim(samms_get_setting($pdo, 'support_email', ''));
$supportPhone = trim(samms_get_setting($pdo, 'support_phone', ''));

$viewerId = (int) ($_SESSION['user_id'] ?? 0);
$viewerRole = '';
$viewerName = '';
$viewerDepartmentId = 0;
$accountUnavailable = false;

if ($viewerId > 0) {
    $viewerQuery = $pdo->prepare(
        "SELECT id, full_name, role, department_id, account_status
         FROM users
         WHERE id = :user_id
         LIMIT 1"
    );
    $viewerQuery->execute(['user_id' => $viewerId]);
    $viewer = $viewerQuery->fetch(PDO::FETCH_ASSOC);

    if ($viewer && $viewer['account_status'] === 'active') {
        $viewerRole = (string) $viewer['role'];
        $viewerName = (string) $viewer['full_name'];
        $viewerDepartmentId = (int) ($viewer['department_id'] ?? 0);

        // Keep the current session aligned with the active account record.
        $_SESSION['role'] = $viewerRole;
        $_SESSION['full_name'] = $viewerName;
        $_SESSION['department_id'] = $viewerDepartmentId;
    } else {
        $accountUnavailable = true;
    }
}

$baseUrl = BASE_URL;
$homeUrl = $baseUrl . '/';
$loginUrl = $baseUrl . '/auth/login.php';
$registerUrl = $baseUrl . '/auth/register.php';
$dashboardUrl = $viewerRole !== ''
    ? $baseUrl . dashboard_path($viewerRole)
    : $loginUrl;

// Role-specific dashboard shortcuts. These routes already exist in SAMMS.
$workspaceLinks = [];
if ($viewerRole === 'student') {
    $workspaceLinks = [
        ['label' => 'Student Dashboard', 'url' => $baseUrl . '/student/dashboard.php'],
        ['label' => 'Browse Materials', 'url' => $baseUrl . '/student/materials.php'],
        ['label' => 'Download History', 'url' => $baseUrl . '/student/downloads.php']
    ];
} elseif ($viewerRole === 'contributor') {
    $workspaceLinks = [
        ['label' => 'Contributor Dashboard', 'url' => $baseUrl . '/contributor/dashboard.php'],
        ['label' => 'Upload Material', 'url' => $baseUrl . '/contributor/upload.php'],
        ['label' => 'My Materials', 'url' => $baseUrl . '/contributor/materials.php']
    ];
} elseif ($viewerRole === 'admin') {
    $workspaceLinks = [
        ['label' => 'Administrator Dashboard', 'url' => $baseUrl . '/admin/dashboard.php'],
        ['label' => 'Review Submissions', 'url' => $baseUrl . '/admin/material-review.php'],
        ['label' => 'System Settings', 'url' => $baseUrl . '/admin/settings.php']
    ];
}

// ==========================================
// LOAD REAL DEPARTMENTS AND MATERIAL TYPES
// ==========================================

$departments = $pdo->query(
    "SELECT id, department_name
     FROM departments
     ORDER BY department_name"
)->fetchAll(PDO::FETCH_ASSOC);

$materialTypes = $pdo->query(
    "SELECT id, type_name
     FROM material_types
     ORDER BY type_name"
)->fetchAll(PDO::FETCH_ASSOC);

// A student can only search and download resources from their own department.
if ($viewerRole === 'student' && $viewerDepartmentId > 0) {
    $departmentOptions = array_values(array_filter(
        $departments,
        static function ($department) use ($viewerDepartmentId): bool {
            return (int) $department['id'] === $viewerDepartmentId;
        }
    ));
} elseif ($viewerRole === 'student') {
    $departmentOptions = [];
} else {
    $departmentOptions = $departments;
}

// ==========================================
// READ AND VALIDATE HOMEPAGE SEARCH FILTERS
// ==========================================

$searchTerm = trim((string) ($_GET['q'] ?? ''));
$searchTerm = function_exists('mb_substr')
    ? mb_substr($searchTerm, 0, 100, 'UTF-8')
    : substr($searchTerm, 0, 100);

$rawDepartmentId = filter_var(
    $_GET['department_id'] ?? '',
    FILTER_VALIDATE_INT
);
$selectedDepartmentId = (
    $rawDepartmentId !== false &&
    $rawDepartmentId !== null &&
    $rawDepartmentId > 0
) ? (int) $rawDepartmentId : 0;

$validDepartmentIds = array_map(
    'intval',
    array_column($departmentOptions, 'id')
);

if ($viewerRole === 'student') {
    // Never allow a student to widen the search beyond their assigned department.
    $selectedDepartmentId = $viewerDepartmentId;
} elseif (
    $selectedDepartmentId > 0 &&
    !in_array($selectedDepartmentId, $validDepartmentIds, true)
) {
    $selectedDepartmentId = 0;
}

$rawTypeId = filter_var(
    $_GET['type_id'] ?? '',
    FILTER_VALIDATE_INT
);
$selectedTypeId = (
    $rawTypeId !== false &&
    $rawTypeId !== null &&
    $rawTypeId > 0
) ? (int) $rawTypeId : 0;

$validTypeIds = array_map(
    'intval',
    array_column($materialTypes, 'id')
);

if (
    $selectedTypeId > 0 &&
    !in_array($selectedTypeId, $validTypeIds, true)
) {
    $selectedTypeId = 0;
}

$levelOptions = [];
$levelSql = "SELECT DISTINCT level
             FROM courses
             WHERE level IS NOT NULL AND level <> ''";
$levelParams = [];

if ($viewerRole === 'student') {
    if ($viewerDepartmentId > 0) {
        $levelSql .= ' AND department_id = :level_department_id';
        $levelParams['level_department_id'] = $viewerDepartmentId;
    } else {
        $levelSql .= ' AND 1 = 0';
    }
}

$levelSql .= ' ORDER BY level';
$levelQuery = $pdo->prepare($levelSql);
$levelQuery->execute($levelParams);
$levelOptions = array_map('strval', $levelQuery->fetchAll(PDO::FETCH_COLUMN));

$selectedLevel = trim((string) ($_GET['level'] ?? ''));
if (!in_array($selectedLevel, $levelOptions, true)) {
    $selectedLevel = '';
}

// ==========================================
// LIVE PORTAL STATISTICS
// ==========================================

$statistics = $pdo->query(
    "SELECT
        (SELECT COUNT(*) FROM materials WHERE status = 'approved') AS approved_materials,
        (SELECT COUNT(*) FROM courses) AS courses_count,
        (SELECT COUNT(*) FROM departments) AS departments_count,
        (SELECT COUNT(*) FROM users
         WHERE role = 'student' AND account_status = 'active') AS active_students"
)->fetch(PDO::FETCH_ASSOC);

$statistics = $statistics ?: [
    'approved_materials' => 0,
    'courses_count' => 0,
    'departments_count' => 0,
    'active_students' => 0
];

// ==========================================
// SEARCH APPROVED MATERIALS ONLY
// ==========================================

$materialConditions = ["m.status = 'approved'"];
$materialParams = [];

if ($viewerRole === 'student') {
    if ($viewerDepartmentId > 0) {
        $materialConditions[] = 'c.department_id = :student_department_id';
        $materialParams['student_department_id'] = $viewerDepartmentId;
    } else {
        $materialConditions[] = '1 = 0';
    }
} elseif ($selectedDepartmentId > 0) {
    $materialConditions[] = 'c.department_id = :department_id';
    $materialParams['department_id'] = $selectedDepartmentId;
}

if ($selectedTypeId > 0) {
    $materialConditions[] = 'm.material_type_id = :material_type_id';
    $materialParams['material_type_id'] = $selectedTypeId;
}

if ($selectedLevel !== '') {
    $materialConditions[] = 'c.level = :level';
    $materialParams['level'] = $selectedLevel;
}

if ($searchTerm !== '') {
    $materialConditions[] = "(
        m.title LIKE :search_title
        OR m.description LIKE :search_description
        OR c.course_code LIKE :search_code
        OR c.course_title LIKE :search_course_title
        OR d.department_name LIKE :search_department
    )";

    $searchPattern = '%' . $searchTerm . '%';
    $materialParams['search_title'] = $searchPattern;
    $materialParams['search_description'] = $searchPattern;
    $materialParams['search_code'] = $searchPattern;
    $materialParams['search_course_title'] = $searchPattern;
    $materialParams['search_department'] = $searchPattern;
}

$materialsSql = "SELECT
        m.id,
        m.title,
        m.description,
        m.original_filename,
        m.file_size_bytes,
        m.academic_session,
        m.created_at,
        c.course_code,
        c.course_title,
        c.level,
        c.semester,
        d.department_name,
        mt.type_name,
        u.full_name AS contributor_name,
        (SELECT COUNT(*) FROM downloads dl WHERE dl.material_id = m.id) AS download_count
    FROM materials m
    INNER JOIN courses c ON c.id = m.course_id
    INNER JOIN departments d ON d.id = c.department_id
    INNER JOIN material_types mt ON mt.id = m.material_type_id
    INNER JOIN users u ON u.id = m.uploaded_by
    WHERE " . implode(' AND ', $materialConditions) . "
    ORDER BY m.created_at DESC, m.id DESC
    LIMIT 6";

$materialsQuery = $pdo->prepare($materialsSql);
$materialsQuery->execute($materialParams);
$featuredMaterials = $materialsQuery->fetchAll(PDO::FETCH_ASSOC);

// ==========================================
// LIVE DEPARTMENT SUMMARY
// ==========================================

$departmentSummarySql = "SELECT
        d.id,
        d.department_name,
        COUNT(DISTINCT c.id) AS course_count,
        COUNT(DISTINCT CASE WHEN m.status = 'approved' THEN m.id END) AS approved_material_count
    FROM departments d
    LEFT JOIN courses c ON c.department_id = d.id
    LEFT JOIN materials m ON m.course_id = c.id
    GROUP BY d.id, d.department_name
    ORDER BY d.department_name";

$departmentSummary = $pdo->query($departmentSummarySql)->fetchAll(PDO::FETCH_ASSOC);

if ($viewerRole === 'student') {
    $departmentSummary = array_values(array_filter(
        $departmentSummary,
        static function ($department) use ($viewerDepartmentId): bool {
            return (int) $department['id'] === $viewerDepartmentId;
        }
    ));
}

// ==========================================
// LIVE ACADEMIC LEVEL SUMMARY
// ==========================================

$levelSummarySql = "SELECT
        c.level,
        COUNT(DISTINCT c.id) AS course_count,
        COUNT(DISTINCT CASE WHEN m.status = 'approved' THEN m.id END) AS approved_material_count
    FROM courses c
    LEFT JOIN materials m ON m.course_id = c.id
    WHERE c.level IS NOT NULL AND c.level <> ''";
$levelSummaryParams = [];

if ($viewerRole === 'student') {
    if ($viewerDepartmentId > 0) {
        $levelSummarySql .= ' AND c.department_id = :summary_department_id';
        $levelSummaryParams['summary_department_id'] = $viewerDepartmentId;
    } else {
        $levelSummarySql .= ' AND 1 = 0';
    }
}

$levelSummarySql .= ' GROUP BY c.level ORDER BY c.level';
$levelSummaryQuery = $pdo->prepare($levelSummarySql);
$levelSummaryQuery->execute($levelSummaryParams);
$levelSummary = $levelSummaryQuery->fetchAll(PDO::FETCH_ASSOC);

// Find the real Past Questions material type for the navigation shortcut.
$pastQuestionsTypeId = 0;
foreach ($materialTypes as $materialType) {
    if (stripos((string) $materialType['type_name'], 'past question') !== false) {
        $pastQuestionsTypeId = (int) $materialType['id'];
        break;
    }
}

$pastQuestionsUrl = $pastQuestionsTypeId > 0
    ? $homeUrl . '?type_id=' . $pastQuestionsTypeId . '#materials'
    : $homeUrl . '#materials';

// Role-specific action available on material cards.
if ($viewerRole === 'student') {
    $materialActionLabel = 'Download Material';
    $materialActionBase = $baseUrl . '/student/download.php?id=';
} elseif ($viewerRole === 'admin') {
    $materialActionLabel = 'Manage Materials';
    $materialActionBase = $baseUrl . '/admin/materials.php';
} elseif ($viewerRole === 'contributor') {
    $materialActionLabel = 'Contributor Dashboard';
    $materialActionBase = $baseUrl . '/contributor/dashboard.php';
} else {
    $materialActionLabel = 'Student Login to Download';
    $materialActionBase = $loginUrl;
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="<?= e($portalName) ?> is the academic material portal for <?= e($institutionName) ?>. Find approved lecture notes, handouts, assignments and past questions.">
    <title><?= e($portalName) ?> | <?= e($institutionName) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --navy: #102a56;
            --navy-deep: #071b3a;
            --blue: #245bd7;
            --blue-soft: #eaf0ff;
            --ink: #17243b;
            --muted: #66738a;
            --line: #e4eaf3;
            --surface: #ffffff;
            --page: #f5f7fc;
            --green: #0f766e;
            --shadow: 0 12px 35px rgba(16, 42, 86, .08);
        }
        * { box-sizing: border-box; }
        html { scroll-behavior: smooth; }
        body { margin: 0; font-family: Inter, Arial, sans-serif; color: var(--ink); background: var(--page); }
        a { color: inherit; text-decoration: none; }
        button, input, select { font: inherit; }
        .top-strip { background: var(--navy-deep); color: #dbe6ff; font-size: 12px; }
        .top-strip-inner, .nav-inner, .container { width: min(1160px, calc(100% - 40px)); margin: 0 auto; }
        .top-strip-inner { min-height: 36px; display: flex; align-items: center; justify-content: space-between; gap: 12px; }
        .top-strip a { color: #fff; opacity: .9; }
        .site-header { position: sticky; top: 0; z-index: 20; background: rgba(255,255,255,.96); border-bottom: 1px solid var(--line); backdrop-filter: blur(12px); }
        .nav-inner { min-height: 76px; display: flex; align-items: center; justify-content: space-between; gap: 22px; }
        .brand { display: flex; align-items: center; gap: 11px; min-width: 190px; }
        .brand-mark-image { width: 46px; height: 46px; display: block; flex: 0 0 46px; object-fit: contain; }
        .brand-name { color: var(--navy); font-weight: 800; font-size: 19px; letter-spacing: -.04em; }
        .brand-subtitle { margin-top: 3px; color: var(--muted); font-size: 10px; }
        .main-nav { display: flex; align-items: center; gap: 19px; font-size: 13px; font-weight: 600; color: #4d5a70; }
        .main-nav a:hover, .footer-links a:hover { color: var(--blue); }
        .nav-actions { display: flex; align-items: center; justify-content: flex-end; gap: 9px; flex-wrap: wrap; }
        .button { display: inline-flex; align-items: center; justify-content: center; gap: 8px; min-height: 41px; padding: 10px 15px; border-radius: 9px; border: 1px solid transparent; font-size: 12px; font-weight: 700; cursor: pointer; transition: .18s ease; white-space: nowrap; }
        .button-primary { background: var(--blue); color: #fff; }
        .button-primary:hover { background: #1749ba; transform: translateY(-1px); }
        .button-dark { color: #fff; background: var(--navy); }
        .button-dark:hover { background: var(--navy-deep); }
        .button-light { color: var(--navy); background: #eef3ff; border-color: #e1e9ff; }
        .button-light:hover { background: #e0e9ff; }
        .button-outline { color: var(--navy); background: #fff; border-color: var(--line); }
        .button-outline:hover { border-color: #b9c9eb; background: #f9fbff; }
        .logout-form { display: inline; margin: 0; }
        .logout-button { min-height: 38px; padding: 8px 12px; border: 1px solid var(--line); border-radius: 8px; color: #526078; background: #fff; font-size: 12px; font-weight: 700; cursor: pointer; }
        .hero { position: relative; overflow: hidden; padding: 76px 0 65px; background: radial-gradient(circle at 83% 18%, rgba(93,139,255,.23), transparent 29%), linear-gradient(135deg, #edf3ff 0%, #f9fbff 52%, #eef3ff 100%); }
        .hero::before { content: ''; position: absolute; width: 430px; height: 430px; border-radius: 50%; right: -110px; bottom: -245px; background: rgba(80,126,237,.10); }
        .hero-content { position: relative; max-width: 890px; margin: 0 auto; text-align: center; }
        .eyebrow { display: inline-flex; align-items: center; gap: 8px; padding: 8px 13px; border: 1px solid #dce6ff; border-radius: 999px; color: var(--navy); background: rgba(255,255,255,.8); font-size: 11px; font-weight: 700; }
        .eyebrow-dot { width: 7px; height: 7px; border-radius: 50%; background: #16a085; }
        .hero h1 { margin: 22px 0 14px; color: var(--navy-deep); font-size: clamp(34px, 5vw, 58px); line-height: 1.08; letter-spacing: -.055em; }
        .hero h1 span { color: var(--blue); }
        .hero-copy { max-width: 760px; margin: 0 auto; color: #5c6a81; font-size: 15px; line-height: 1.8; }
        .search-panel { max-width: 950px; margin: 32px auto 0; padding: 12px; border: 1px solid #e5eaf4; border-radius: 15px; background: #fff; box-shadow: var(--shadow); text-align: left; }
        .search-grid { display: grid; grid-template-columns: 1.7fr 1fr 1fr auto; gap: 9px; }
        .search-field { min-width: 0; }
        .search-field input, .search-field select { width: 100%; height: 48px; padding: 0 13px; border: 1px solid #e5eaf2; border-radius: 8px; outline: none; color: var(--ink); background: #f8faff; font-size: 12px; }
        .search-field input:focus, .search-field select:focus { border-color: #83a2ef; box-shadow: 0 0 0 3px rgba(36,91,215,.09); }
        .search-button { min-width: 112px; height: 48px; border: 0; border-radius: 8px; background: var(--blue); color: #fff; font-size: 12px; font-weight: 700; cursor: pointer; }
        .search-button:hover { background: #1749ba; }
        .search-hint { margin: 11px 4px 0; color: #7a879b; font-size: 11px; }
        .section { padding: 60px 0; }
        .section-white { background: #fff; }
        .section-muted { background: var(--page); }
        .section-heading { display: flex; align-items: end; justify-content: space-between; gap: 20px; margin-bottom: 24px; }
        .section-kicker { margin-bottom: 8px; color: var(--blue); font-size: 10px; font-weight: 800; letter-spacing: .16em; text-transform: uppercase; }
        .section-heading h2 { margin: 0; color: var(--navy); font-size: clamp(24px, 3vw, 31px); letter-spacing: -.04em; }
        .section-heading p { max-width: 650px; margin: 8px 0 0; color: var(--muted); font-size: 13px; line-height: 1.7; }
        .stats-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 15px; }
        .stat-card { padding: 21px; border: 1px solid var(--line); border-radius: 13px; background: #fff; box-shadow: 0 5px 18px rgba(16,42,86,.035); }
        .stat-label { color: var(--muted); font-size: 11px; font-weight: 600; }
        .stat-value { margin-top: 10px; color: var(--navy); font-size: 30px; font-weight: 800; letter-spacing: -.05em; }
        .stat-note { margin-top: 3px; color: #8490a2; font-size: 10px; }
        .workspace { padding: 25px 0 0; background: #fff; }
        .workspace-panel { display: flex; align-items: center; justify-content: space-between; gap: 18px; padding: 19px 22px; border: 1px solid #dce6ff; border-radius: 13px; background: linear-gradient(110deg, #f1f5ff, #fff); }
        .workspace-title { color: var(--navy); font-weight: 800; font-size: 14px; }
        .workspace-copy { margin-top: 4px; color: var(--muted); font-size: 11px; }
        .workspace-links { display: flex; flex-wrap: wrap; gap: 8px; }
        .workspace-links a { padding: 9px 12px; border: 1px solid #dce5f8; border-radius: 8px; color: var(--navy); background: #fff; font-size: 11px; font-weight: 700; }
        .workspace-links a:hover { border-color: #9bb5ed; background: #f8faff; }
        .material-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; }
        .material-card { display: flex; flex-direction: column; min-width: 0; padding: 20px; border: 1px solid var(--line); border-radius: 13px; background: #fff; transition: .18s ease; }
        .material-card:hover { transform: translateY(-2px); box-shadow: var(--shadow); }
        .material-meta { display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 13px; }
        .course-code { display: inline-block; padding: 6px 8px; border-radius: 6px; color: #1749ba; background: var(--blue-soft); font-size: 10px; font-weight: 800; }
        .material-type { color: #68758a; font-size: 10px; font-weight: 700; }
        .department-name { margin-bottom: 7px; color: var(--blue); font-size: 10px; font-weight: 700; }
        .material-card h3 { margin: 0 0 8px; color: var(--navy); font-size: 15px; line-height: 1.45; }
        .material-description { flex: 1; margin: 0; color: var(--muted); font-size: 11px; line-height: 1.65; }
        .material-info { display: flex; flex-wrap: wrap; gap: 9px 14px; margin: 17px 0 13px; padding-top: 12px; border-top: 1px solid #edf0f5; color: #748197; font-size: 10px; }
        .material-info strong { color: #45536a; font-weight: 700; }
        .material-action { width: 100%; min-height: 39px; }
        .empty-state { padding: 36px 20px; border: 1px dashed #cbd5e5; border-radius: 13px; background: #fff; color: var(--muted); text-align: center; }
        .empty-state strong { display: block; margin-bottom: 6px; color: var(--navy); font-size: 14px; }
        .filter-row { display: flex; align-items: center; flex-wrap: wrap; gap: 8px; margin: -7px 0 20px; }
        .filter-chip { padding: 7px 10px; border: 1px solid var(--line); border-radius: 999px; color: #5b6980; background: #fff; font-size: 10px; font-weight: 700; }
        .filter-chip.active, .filter-chip:hover { color: var(--blue); border-color: #c9d7f8; background: #eef3ff; }
        .level-grid, .department-grid, .feature-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 15px; }
        .level-card, .department-card, .feature-card { padding: 20px; border: 1px solid var(--line); border-radius: 12px; background: #fff; }
        .level-card:hover, .department-card:hover { border-color: #b7c9f3; box-shadow: 0 8px 22px rgba(16,42,86,.06); }
        .level-name { color: var(--blue); font-size: 21px; font-weight: 800; letter-spacing: -.04em; }
        .level-count { margin-top: 7px; color: var(--muted); font-size: 11px; }
        .department-card h3, .feature-card h3 { margin: 0 0 7px; color: var(--navy); font-size: 14px; }
        .department-card p, .feature-card p { margin: 0; color: var(--muted); font-size: 11px; line-height: 1.65; }
        .department-counts { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 14px; color: #6e7b90; font-size: 10px; font-weight: 700; }
        .feature-icon { width: 38px; height: 38px; display: grid; place-items: center; margin-bottom: 14px; border-radius: 10px; color: var(--blue); background: var(--blue-soft); font-size: 16px; font-weight: 800; }
        .cta { padding: 33px; border-radius: 16px; color: #fff; background: linear-gradient(120deg, var(--navy-deep), #183f7d); box-shadow: 0 14px 32px rgba(16,42,86,.16); }
        .cta h2 { margin: 0 0 9px; font-size: 25px; letter-spacing: -.04em; }
        .cta p { max-width: 720px; margin: 0 0 20px; color: #d5e1fb; font-size: 12px; line-height: 1.8; }
        .cta .button-light { border-color: #fff; }
        .footer { padding: 42px 0 22px; color: #d7e2f7; background: #071b3a; }
        .footer-grid { display: grid; grid-template-columns: 1.5fr 1fr 1fr; gap: 35px; }
        .footer h3 { margin: 0 0 13px; color: #fff; font-size: 12px; }
        .footer p, .footer-links { color: #aebedc; font-size: 11px; line-height: 1.8; }
        .footer-links { display: grid; gap: 8px; }
        .footer-bottom { display: flex; justify-content: space-between; gap: 15px; margin-top: 30px; padding-top: 18px; border-top: 1px solid rgba(255,255,255,.12); color: #96a9cc; font-size: 10px; }
        .notice { margin: 18px auto 0; padding: 12px 14px; border: 1px solid #f1d8a8; border-radius: 9px; color: #795416; background: #fff9e9; font-size: 12px; line-height: 1.6; }
        @media (max-width: 980px) {
            .main-nav { display: none; }
            .search-grid { grid-template-columns: 1fr 1fr; }
            .search-field:first-child { grid-column: span 2; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .material-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .workspace-panel { align-items: flex-start; flex-direction: column; }
        }
        @media (max-width: 640px) {
            .top-strip-inner, .nav-inner, .container { width: min(100% - 28px, 1160px); }
            .top-strip-inner { justify-content: center; text-align: center; }
            .top-strip-inner span:last-child { display: none; }
            .nav-inner { min-height: 68px; gap: 8px; }
            .brand { min-width: auto; }
            .brand-subtitle { display: none; }
            .nav-actions { gap: 6px; }
            .nav-actions .button { min-height: 36px; padding: 8px 10px; font-size: 10px; }
            .logout-button { min-height: 36px; padding: 7px 9px; font-size: 10px; }
            .hero { padding: 52px 0 45px; }
            .hero-copy { font-size: 13px; }
            .search-grid { grid-template-columns: 1fr; }
            .search-field:first-child { grid-column: auto; }
            .search-button { width: 100%; }
            .section { padding: 43px 0; }
            .section-heading { align-items: flex-start; flex-direction: column; }
            .stats-grid, .material-grid, .level-grid, .department-grid, .feature-grid, .footer-grid { grid-template-columns: 1fr; }
            .stat-card { padding: 17px; }
            .stat-value { font-size: 26px; }
            .cta { padding: 24px 20px; }
            .cta h2 { font-size: 22px; }
            .footer-bottom { flex-direction: column; }
        }
    </style>
</head>
<body>

<div class="top-strip">
    <div class="top-strip-inner">
        <span><?= e($currentAcademicSession !== '' ? 'Academic Session: ' . $currentAcademicSession : $institutionName) ?></span>
        <span>
            <?php if ($supportEmail !== '' && filter_var($supportEmail, FILTER_VALIDATE_EMAIL)): ?>
                <a href="mailto:<?= e($supportEmail) ?>">Support: <?= e($supportEmail) ?></a>
            <?php elseif ($supportPhone !== ''): ?>
                <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $supportPhone)) ?>">Support: <?= e($supportPhone) ?></a>
            <?php else: ?>
                Academic Material Management Portal
            <?php endif; ?>
        </span>
    </div>
</div>

<header class="site-header">
    <div class="nav-inner">
        <a class="brand" href="<?= e($homeUrl) ?>" aria-label="<?= e($portalName) ?> homepage">
            <img class="brand-mark-image" src="<?= e($baseUrl) ?>/assets/images/samms-logo.png" alt="">
            <span>
                <span class="brand-name"><?= e($portalName) ?></span>
                <span class="brand-subtitle">Student Academic Material Management System</span>
            </span>
        </a>

        <nav class="main-nav" aria-label="Main navigation">
            <a href="<?= e($homeUrl) ?>">Home</a>
            <a href="<?= e($homeUrl) ?>#materials">Browse Materials</a>
            <a href="<?= e($homeUrl) ?>#departments">Departments</a>
            <a href="<?= e($pastQuestionsUrl) ?>">Past Questions</a>
            <a href="<?= e($homeUrl) ?>#about">About SAMMS</a>
        </nav>

        <div class="nav-actions">
            <?php if ($viewerRole !== ''): ?>
                <a class="button button-light" href="<?= e($dashboardUrl) ?>">My Dashboard</a>
                <form class="logout-form" action="<?= e($baseUrl) ?>/auth/logout.php" method="POST">
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                    <button class="logout-button" type="submit">Log Out</button>
                </form>
            <?php elseif ($accountUnavailable): ?>
                <span class="button button-outline">Account Unavailable</span>
                <form class="logout-form" action="<?= e($baseUrl) ?>/auth/logout.php" method="POST">
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                    <button class="logout-button" type="submit">Log Out</button>
                </form>
            <?php else: ?>
                <a class="button button-outline" href="<?= e($loginUrl) ?>">Portal Login</a>
                <a class="button button-primary" href="<?= e($registerUrl) ?>">Create Account</a>
            <?php endif; ?>
        </div>
    </div>
</header>

<main>
    <section class="hero" id="search">
        <div class="container hero-content">
            <div class="eyebrow"><span class="eyebrow-dot"></span><?= e($institutionName) ?> · Academic Resource Portal</div>
            <h1>Your Academic Resources,<br><span>All in One Place.</span></h1>
            <p class="hero-copy">
                Find approved lecture notes, handouts, assignments and past questions organised by department and course. Contributors submit materials for administrator review, while students access approved resources through their portal.
            </p>

            <div class="search-panel">
                <form class="search-grid" action="<?= e($baseUrl) ?>/index.php#materials" method="GET">
                    <div class="search-field">
                        <input type="search" name="q" value="<?= e($searchTerm) ?>" maxlength="100" placeholder="Search by title, course code, course name or keyword">
                    </div>
                    <div class="search-field">
                        <select name="department_id" aria-label="Filter by department" <?= $viewerRole === 'student' ? 'disabled' : '' ?>>
                            <option value="">All Departments</option>
                            <?php foreach ($departmentOptions as $department): ?>
                                <option value="<?= (int) $department['id'] ?>" <?= $selectedDepartmentId === (int) $department['id'] ? 'selected' : '' ?>><?= e($department['department_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($viewerRole === 'student' && $viewerDepartmentId > 0): ?>
                            <input type="hidden" name="department_id" value="<?= $viewerDepartmentId ?>">
                        <?php endif; ?>
                    </div>
                    <div class="search-field">
                        <select name="type_id" aria-label="Filter by material type">
                            <option value="">All Material Types</option>
                            <?php foreach ($materialTypes as $type): ?>
                                <option value="<?= (int) $type['id'] ?>" <?= $selectedTypeId === (int) $type['id'] ? 'selected' : '' ?>><?= e($type['type_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php if ($selectedLevel !== ''): ?>
                        <input type="hidden" name="level" value="<?= e($selectedLevel) ?>">
                    <?php endif; ?>
                    <button class="search-button" type="submit">Search Materials</button>
                </form>
                <p class="search-hint">Only administrator-approved materials are displayed here. Student downloads remain restricted to the student's registered department.</p>
            </div>

            <?php if ($accountUnavailable): ?>
                <div class="notice">This account is currently inactive or suspended. Please contact the SAMMS administrator. You can log out using the button above.</div>
            <?php endif; ?>
        </div>
    </section>

    <?php if ($viewerRole !== ''): ?>
        <section class="workspace">
            <div class="container">
                <div class="workspace-panel">
                    <div>
                        <div class="workspace-title">Welcome back, <?= e($viewerName) ?></div>
                        <div class="workspace-copy">Use these shortcuts to continue from your <?= e(ucfirst($viewerRole)) ?> workspace.</div>
                    </div>
                    <div class="workspace-links">
                        <?php foreach ($workspaceLinks as $workspaceLink): ?>
                            <a href="<?= e($workspaceLink['url']) ?>"><?= e($workspaceLink['label']) ?> →</a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </section>
    <?php endif; ?>

    <section class="section section-white">
        <div class="container">
            <div class="stats-grid">
                <article class="stat-card">
                    <div class="stat-label">Approved Academic Materials</div>
                    <div class="stat-value"><?= number_format((int) $statistics['approved_materials']) ?></div>
                    <div class="stat-note">Available in the repository</div>
                </article>
                <article class="stat-card">
                    <div class="stat-label">Courses Listed</div>
                    <div class="stat-value"><?= number_format((int) $statistics['courses_count']) ?></div>
                    <div class="stat-note">Courses entered by administrators</div>
                </article>
                <article class="stat-card">
                    <div class="stat-label">Departments</div>
                    <div class="stat-value"><?= number_format((int) $statistics['departments_count']) ?></div>
                    <div class="stat-note">Departments registered in SAMMS</div>
                </article>
                <article class="stat-card">
                    <div class="stat-label">Active Student Accounts</div>
                    <div class="stat-value"><?= number_format((int) $statistics['active_students']) ?></div>
                    <div class="stat-note">Active student accounts in the portal</div>
                </article>
            </div>
        </div>
    </section>

    <section class="section section-muted" id="materials">
        <div class="container">
            <div class="section-heading">
                <div>
                    <div class="section-kicker">Repository</div>
                    <h2><?= ($searchTerm !== '' || $selectedDepartmentId > 0 || $selectedTypeId > 0 || $selectedLevel !== '') ? 'Matching Approved Materials' : 'Recently Approved Materials' ?></h2>
                    <p>These records are loaded directly from the SAMMS database. Pending and rejected submissions are not published on the homepage.</p>
                </div>
                <?php if ($viewerRole === 'student'): ?>
                    <a class="button button-primary" href="<?= e($baseUrl) ?>/student/materials.php">Open Student Catalogue</a>
                <?php elseif ($viewerRole === 'admin'): ?>
                    <a class="button button-primary" href="<?= e($baseUrl) ?>/admin/materials.php">Manage All Materials</a>
                <?php elseif ($viewerRole === 'contributor'): ?>
                    <a class="button button-primary" href="<?= e($baseUrl) ?>/contributor/materials.php">View My Submissions</a>
                <?php else: ?>
                    <a class="button button-primary" href="<?= e($loginUrl) ?>">Student Login</a>
                <?php endif; ?>
            </div>

            <div class="filter-row">
                <a class="filter-chip <?= $selectedTypeId === 0 ? 'active' : '' ?>" href="<?= e($homeUrl) ?>#materials">All Materials</a>
                <?php foreach ($materialTypes as $type): ?>
                    <a class="filter-chip <?= $selectedTypeId === (int) $type['id'] ? 'active' : '' ?>" href="<?= e($homeUrl) ?>?type_id=<?= (int) $type['id'] ?>#materials"><?= e($type['type_name']) ?></a>
                <?php endforeach; ?>
            </div>

            <?php if (empty($featuredMaterials)): ?>
                <div class="empty-state">
                    <strong>No approved materials found.</strong>
                    <?php if ($searchTerm !== '' || $selectedDepartmentId > 0 || $selectedTypeId > 0 || $selectedLevel !== ''): ?>
                        Try another search term or clear one of the filters.
                        <p><a class="button button-light" href="<?= e($homeUrl) ?>#materials">Clear Filters</a></p>
                    <?php else: ?>
                        Approved academic materials will appear here after an administrator reviews and publishes a submission.
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="material-grid">
                    <?php foreach ($featuredMaterials as $material): ?>
                        <?php
                            $extension = strtoupper(pathinfo((string) $material['original_filename'], PATHINFO_EXTENSION));
                            $fileSizeMb = ((int) $material['file_size_bytes']) / (1024 * 1024);
                            $materialDate = !empty($material['created_at'])
                                ? date('d M Y', strtotime($material['created_at']))
                                : 'Date unavailable';
                            $description = trim((string) ($material['description'] ?? ''));
                            if ($description === '') {
                                $description = 'No description was provided for this academic material.';
                            }
                            if (function_exists('mb_strlen') && mb_strlen($description, 'UTF-8') > 155) {
                                $description = mb_substr($description, 0, 152, 'UTF-8') . '...';
                            } elseif (strlen($description) > 155) {
                                $description = substr($description, 0, 152) . '...';
                            }

                            if ($viewerRole === 'student') {
                                $cardActionUrl = $materialActionBase . (int) $material['id'];
                            } elseif ($viewerRole === 'admin') {
                                $cardActionUrl = $materialActionBase;
                            } elseif ($viewerRole === 'contributor') {
                                $cardActionUrl = $materialActionBase;
                            } else {
                                $cardActionUrl = $materialActionBase;
                            }
                        ?>
                        <article class="material-card">
                            <div class="material-meta">
                                <span class="course-code"><?= e($material['course_code']) ?> · <?= e($material['level']) ?></span>
                                <span class="material-type"><?= e($material['type_name']) ?></span>
                            </div>
                            <div class="department-name"><?= e($material['department_name']) ?></div>
                            <h3><?= e($material['title']) ?></h3>
                            <p class="material-description"><?= e($description) ?></p>
                            <div class="material-info">
                                <span><strong><?= e($extension !== '' ? $extension : 'FILE') ?></strong><?= $fileSizeMb > 0 ? ' · ' . e(number_format($fileSizeMb, 1)) . ' MB' : '' ?></span>
                                <span><?= e($materialDate) ?></span>
                                <span><?= number_format((int) $material['download_count']) ?> downloads</span>
                                <?php if (!empty($material['academic_session'])): ?>
                                    <span><?= e($material['academic_session']) ?></span>
                                <?php endif; ?>
                            </div>
                            <a class="button button-primary material-action" href="<?= e($cardActionUrl) ?>">
                                <?= e($materialActionLabel) ?>
                            </a>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <?php if (!empty($levelSummary)): ?>
        <section class="section section-white" id="levels">
            <div class="container">
                <div class="section-heading">
                    <div>
                        <div class="section-kicker">Course Structure</div>
                        <h2>Browse by Academic Level</h2>
                        <p>Levels and counts below are based on the courses and approved materials currently recorded in SAMMS.</p>
                    </div>
                </div>
                <div class="level-grid">
                    <?php foreach ($levelSummary as $levelItem): ?>
                        <a class="level-card" href="<?= e($homeUrl) ?>?level=<?= rawurlencode((string) $levelItem['level']) ?>#materials">
                            <div class="level-name"><?= e($levelItem['level']) ?></div>
                            <div class="level-count">
                                <?= number_format((int) $levelItem['course_count']) ?> courses ·
                                <?= number_format((int) $levelItem['approved_material_count']) ?> approved materials
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
    <?php endif; ?>

    <section class="section section-muted" id="departments">
        <div class="container">
            <div class="section-heading">
                <div>
                    <div class="section-kicker">Academic Organisation</div>
                    <h2>Departments in SAMMS</h2>
                    <p>Only departments actually created in the SAMMS administration area are listed here.</p>
                </div>
                <?php if ($viewerRole === 'admin'): ?>
                    <a class="button button-outline" href="<?= e($baseUrl) ?>/admin/departments.php">Manage Departments</a>
                <?php endif; ?>
            </div>

            <?php if (empty($departmentSummary)): ?>
                <div class="empty-state"><strong>No departments have been added yet.</strong>The administrator can add departments from the admin dashboard.</div>
            <?php else: ?>
                <div class="department-grid">
                    <?php foreach ($departmentSummary as $department): ?>
                        <?php
                            $departmentLink = $viewerRole === 'student'
                                ? $baseUrl . '/student/materials.php'
                                : $homeUrl . '?department_id=' . (int) $department['id'] . '#materials';
                        ?>
                        <a class="department-card" href="<?= e($departmentLink) ?>">
                            <h3><?= e($department['department_name']) ?></h3>
                            <p>Academic materials and courses registered for this department.</p>
                            <div class="department-counts">
                                <span><?= number_format((int) $department['course_count']) ?> courses</span>
                                <span><?= number_format((int) $department['approved_material_count']) ?> approved materials</span>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <section class="section section-white" id="about">
        <div class="container">
            <div class="section-heading">
                <div>
                    <div class="section-kicker">About the Portal</div>
                    <h2>How SAMMS Works</h2>
                    <p><?= e($portalName) ?> helps <?= e($institutionName) ?> organise access to academic materials through role-based accounts and administrator review.</p>
                </div>
            </div>
            <div class="feature-grid">
                <article class="feature-card">
                    <div class="feature-icon">01</div>
                    <h3>Students access approved materials</h3>
                    <p>Students browse the catalogue, search by course and material category, and download approved resources associated with their registered department.</p>
                </article>
                <article class="feature-card">
                    <div class="feature-icon">02</div>
                    <h3>Contributors submit resources</h3>
                    <p>Authorised contributors upload lecture notes, handouts, assignments, past questions and other supported academic documents for review.</p>
                </article>
                <article class="feature-card">
                    <div class="feature-icon">03</div>
                    <h3>Administrators manage the portal</h3>
                    <p>Administrators manage users, departments, courses and material categories, review submissions, and configure portal settings.</p>
                </article>
            </div>
        </div>
    </section>

    <section class="section section-muted">
        <div class="container">
            <div class="cta">
                <?php if ($viewerRole === 'contributor'): ?>
                    <h2>Have another academic resource to share?</h2>
                    <p>Submit a new document through your contributor workspace. It will remain pending until an administrator reviews it.</p>
                    <a class="button button-light" href="<?= e($baseUrl) ?>/contributor/upload.php">Upload Academic Material →</a>
                <?php elseif ($viewerRole === 'admin'): ?>
                    <h2>Keep the academic repository up to date.</h2>
                    <p>Review pending submissions, manage academic records and maintain the portal from the administrator workspace.</p>
                    <a class="button button-light" href="<?= e($baseUrl) ?>/admin/dashboard.php">Open Administrator Dashboard →</a>
                <?php elseif ($viewerRole === 'student'): ?>
                    <h2>Continue your academic work.</h2>
                    <p>Open your student workspace to browse materials for your department and check your download history.</p>
                    <a class="button button-light" href="<?= e($baseUrl) ?>/student/dashboard.php">Open Student Dashboard →</a>
                <?php else: ?>
                    <h2>Access your SAMMS student portal.</h2>
                    <p>Create an account or log in to use the student catalogue and access approved academic resources. Contributor accounts are created or authorised by the administrator.</p>
                    <a class="button button-light" href="<?= e($loginUrl) ?>">Portal Login →</a>
                    <a class="button button-outline" href="<?= e($registerUrl) ?>">Create Student Account →</a>
                <?php endif; ?>
            </div>
        </div>
    </section>
</main>

<footer class="footer">
    <div class="container">
        <div class="footer-grid">
            <div>
                <div class="brand">
                    <img class="brand-mark-image" src="<?= e($baseUrl) ?>/assets/images/samms-logo.png" alt="">
                    <span>
                        <span class="brand-name" style="color:#fff"><?= e($portalName) ?></span>
                        <span class="brand-subtitle" style="color:#aebedc">Student Academic Material Management System</span>
                    </span>
                </div>
                <p><?= e($portalName) ?> is the academic material management portal for <?= e($institutionName) ?>. It provides organised access to materials approved for publication by the portal administrator.</p>
            </div>
            <div>
                <h3>Explore SAMMS</h3>
                <div class="footer-links">
                    <a href="<?= e($homeUrl) ?>#materials">Approved Materials</a>
                    <a href="<?= e($homeUrl) ?>#departments">Departments</a>
                    <a href="<?= e($pastQuestionsUrl) ?>">Past Questions</a>
                    <a href="<?= e($homeUrl) ?>#about">How SAMMS Works</a>
                </div>
            </div>
            <div>
                <h3>Portal & Support</h3>
                <div class="footer-links">
                    <?php if ($viewerRole !== ''): ?>
                        <a href="<?= e($dashboardUrl) ?>">My Dashboard</a>
                    <?php else: ?>
                        <a href="<?= e($loginUrl) ?>">Portal Login</a>
                        <a href="<?= e($registerUrl) ?>">Create Account</a>
                    <?php endif; ?>
                    <?php if ($supportEmail !== '' && filter_var($supportEmail, FILTER_VALIDATE_EMAIL)): ?>
                        <a href="mailto:<?= e($supportEmail) ?>"><?= e($supportEmail) ?></a>
                    <?php endif; ?>
                    <?php if ($supportPhone !== ''): ?>
                        <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $supportPhone)) ?>"><?= e($supportPhone) ?></a>
                    <?php endif; ?>
                    <?php if ((!filter_var($supportEmail, FILTER_VALIDATE_EMAIL)) && $supportPhone === ''): ?>
                        <span>For support, contact your SAMMS administrator.</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="footer-bottom">
            <span>© <?= date('Y') ?> <?= e($portalName) ?> · <?= e($institutionName) ?></span>
            <span>Academic resources managed through SAMMS</span>
        </div>
    </div>
</footer>

</body>
</html>
