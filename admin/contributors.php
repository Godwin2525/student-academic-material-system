
<?php

require_once __DIR__ . '/../includes/init.php';
require_role(['admin']);


// ==========================================
// CONTRIBUTOR ACCOUNT STATISTICS
// ==========================================

$statsQuery = $pdo->query(
    "SELECT
        COUNT(*) AS total,
        COALESCE(SUM(account_status = 'active'), 0) AS active,
        COALESCE(SUM(account_status = 'inactive'), 0) AS inactive,
        COALESCE(SUM(account_status = 'suspended'), 0) AS suspended
     FROM users
     WHERE role = 'contributor'"
);

$stats = $statsQuery->fetch(PDO::FETCH_ASSOC);


// ==========================================
// SEARCH AND FILTER VALUES
// ==========================================

$search = trim((string) ($_GET['q'] ?? ''));

if (function_exists('mb_substr')) {
    $search = mb_substr($search, 0, 100, 'UTF-8');
} else {
    $search = substr($search, 0, 100);
}


$status = (string) ($_GET['status'] ?? '');

if (!in_array(
    $status,
    ['active', 'inactive', 'suspended'],
    true
)) {
    $status = '';
}


// ==========================================
// BUILD FILTER QUERY
// ==========================================

$where = [
    "u.role = 'contributor'"
];

$params = [];


if ($search !== '') {

    $where[] = "(
        u.full_name LIKE :full_name
        OR u.email LIKE :email
    )";

    $pattern = '%' . $search . '%';

    $params['full_name'] = $pattern;
    $params['email'] = $pattern;
}


if ($status !== '') {

    $where[] = 'u.account_status = :status';

    $params['status'] = $status;
}


$whereSQL = implode(' AND ', $where);


// ==========================================
// PAGINATION
// ==========================================

$countQuery = $pdo->prepare(
    "SELECT COUNT(*)
     FROM users u
     WHERE {$whereSQL}"
);

$countQuery->execute($params);

$totalContributors = (int) $countQuery->fetchColumn();

$perPage = 15;

$rawPage = (string) ($_GET['page'] ?? '1');

$currentPage = ctype_digit($rawPage)
    ? max(1, (int) $rawPage)
    : 1;

$totalPages = max(
    1,
    (int) ceil($totalContributors / $perPage)
);

$currentPage = min($currentPage, $totalPages);

$offset = ($currentPage - 1) * $perPage;


// ==========================================
// LOAD CONTRIBUTORS AND UPLOAD STATISTICS
// ==========================================

$contributorsQuery = $pdo->prepare(
    "SELECT
        u.id,
        u.full_name,
        u.email,
        u.account_status,
        u.created_at,

        COALESCE(m.total_uploads, 0) AS total_uploads,
        COALESCE(m.pending_uploads, 0) AS pending_uploads,
        COALESCE(m.approved_uploads, 0) AS approved_uploads,
        COALESCE(m.rejected_uploads, 0) AS rejected_uploads

     FROM users u

     LEFT JOIN (

        SELECT
            uploaded_by,
            COUNT(*) AS total_uploads,

            SUM(status = 'pending') AS pending_uploads,

            SUM(status = 'approved') AS approved_uploads,

            SUM(status = 'rejected') AS rejected_uploads

        FROM materials

        GROUP BY uploaded_by

     ) m ON m.uploaded_by = u.id

     WHERE {$whereSQL}

     ORDER BY u.created_at DESC, u.id DESC

     LIMIT {$perPage}
     OFFSET {$offset}"
);

$contributorsQuery->execute($params);

$contributors = $contributorsQuery->fetchAll(PDO::FETCH_ASSOC);


// ==========================================
// PAGINATION PARAMETERS
// ==========================================

$paginationParams = [
    'q' => $search,
    'status' => $status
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

    <title>Contributor Management | SAMMS</title>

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


    <!-- ==================================
         MAIN CONTENT
    =================================== -->

    <main class="admin-main">


        <!-- HEADER -->

        <header class="admin-header">

            <div>

                <h1>Contributor Management</h1>

                <p>
                    Monitor contributor accounts and academic
                    material submissions.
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
             ACCOUNT STATISTICS
        =================================== -->

        <section class="admin-stats">

            <div class="admin-stat-card">

                <span>Total Contributors</span>

                <h2>
                    <?= number_format((int) $stats['total']) ?>
                </h2>

                <small>Registered contributor accounts</small>

            </div>


            <div class="admin-stat-card">

                <span>Active Contributors</span>

                <h2>
                    <?= number_format((int) $stats['active']) ?>
                </h2>

                <small>Currently active accounts</small>

            </div>


            <div class="admin-stat-card">

                <span>Inactive Contributors</span>

                <h2>
                    <?= number_format((int) $stats['inactive']) ?>
                </h2>

                <small>Inactive accounts</small>

            </div>


            <div class="admin-stat-card">

                <span>Suspended Contributors</span>

                <h2>
                    <?= number_format((int) $stats['suspended']) ?>
                </h2>

                <small>Suspended accounts</small>

            </div>

        </section>


        <!-- ==================================
             SEARCH AND FILTERS
        =================================== -->

        <section class="admin-section contributor-filter-section">

            <h2>Find Contributors</h2>

            <form
                method="GET"
                action="<?= BASE_URL ?>/admin/contributors.php"
                class="contributor-filter-form"
            >

                <div class="contributor-search-field">

                    <label for="q">
                        Search by Name or Email
                    </label>

                    <input
                        type="search"
                        name="q"
                        id="q"
                        maxlength="100"
                        value="<?= e($search) ?>"
                        placeholder="Enter contributor name or email..."
                    >

                </div>


                <div class="contributor-status-field">

                    <label for="status">
                        Account Status
                    </label>

                    <select name="status" id="status">

                        <option value="">
                            All Statuses
                        </option>

                        <option value="active"
                            <?= $status === 'active' ? 'selected' : '' ?>>
                            Active
                        </option>

                        <option value="inactive"
                            <?= $status === 'inactive' ? 'selected' : '' ?>>
                            Inactive
                        </option>

                        <option value="suspended"
                            <?= $status === 'suspended' ? 'selected' : '' ?>>
                            Suspended
                        </option>

                    </select>

                </div>


                <div class="contributor-filter-actions">

                    <button type="submit">
                        Apply Filters
                    </button>

                    <a href="<?= BASE_URL ?>/admin/contributors.php">
                        Clear Filters
                    </a>

                </div>

            </form>

        </section>


        <!-- ==================================
             CONTRIBUTOR RECORDS
        =================================== -->

        <section class="admin-section">

            <div class="contributor-results-heading">

                <h2>Registered Contributors</h2>

                <span>
                    <?= number_format($totalContributors) ?> result(s)
                </span>

            </div>


            <?php if (!empty($contributors)): ?>

                <div class="contributor-table-wrapper">

                    <table class="contributor-table">

                        <thead>

                            <tr>

                                <th>Contributor</th>

                                <th>Account Status</th>

                                <th>Total Uploads</th>

                                <th>Pending</th>

                                <th>Approved</th>

                                <th>Rejected</th>

                                <th>Registered</th>

                                <th>Actions</th>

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

                                        <span class="contributor-account-status account-<?= e($contributor['account_status']) ?>">

                                            <?= e(ucfirst($contributor['account_status'])) ?>

                                        </span>

                                    </td>


                                    <td>

                                        <strong>
                                            <?= number_format((int) $contributor['total_uploads']) ?>
                                        </strong>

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

                                        <?= e(date(
                                            'd M Y',
                                            strtotime($contributor['created_at'])
                                        )) ?>

                                    </td>


                                    <td>

                                        <div class="contributor-row-actions">

                                            <a
                                                href="<?= BASE_URL ?>/admin/contributor-details.php?id=<?= (int) $contributor['id'] ?>"
                                                class="contributor-view-profile"
                                            >
                                                View Profile
                                            </a>

                                            <a
                                                href="<?= BASE_URL ?>/admin/materials.php?<?= e(http_build_query(['q' => $contributor['email']])) ?>"
                                                class="contributor-view-materials"
                                            >
                                                View Materials
                                            </a>

                                        </div>

                                    </td>


                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>


                <!-- PAGINATION -->

                <?php if ($totalPages > 1): ?>

                    <nav class="admin-material-pagination">

                        <?php if ($currentPage > 1): ?>

                            <a href="<?= BASE_URL ?>/admin/contributors.php?<?= e(http_build_query(array_merge($paginationParams, ['page' => $currentPage - 1]))) ?>">
                                Previous
                            </a>

                        <?php endif; ?>


                        <span>
                            Page <?= $currentPage ?>
                            of <?= $totalPages ?>
                        </span>


                        <?php if ($currentPage < $totalPages): ?>

                            <a href="<?= BASE_URL ?>/admin/contributors.php?<?= e(http_build_query(array_merge($paginationParams, ['page' => $currentPage + 1]))) ?>">
                                Next
                            </a>

                        <?php endif; ?>

                    </nav>

                <?php endif; ?>


            <?php else: ?>

                <div class="empty-state">

                    <h3>No Contributors Found</h3>

                    <p>
                        No contributor accounts match your search
                        or selected status.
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
