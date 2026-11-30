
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
// HANDLE CATEGORY ACTIONS
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Verify form security token
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {

        $_SESSION['flash_error'] =
            'Invalid form session. Please try again.';

        redirect('/admin/material-types.php');
    }

    $action = $_POST['action'] ?? '';

    $typeId = filter_var(
        $_POST['type_id'] ?? '',
        FILTER_VALIDATE_INT
    );

    $typeName = trim(
        $_POST['type_name'] ?? ''
    );

    $description = trim(
        $_POST['description'] ?? ''
    );


    try {

        // ==================================
        // CREATE CATEGORY
        // ==================================

        if ($action === 'create') {

            if ($typeName === '') {

                $_SESSION['flash_error'] =
                    'Material category name is required.';

            } elseif (strlen($typeName) > 100) {

                $_SESSION['flash_error'] =
                    'Category name must not exceed 100 characters.';

            } else {

                $stmt = $pdo->prepare(
                    "INSERT INTO material_types (
                        type_name,
                        description
                    ) VALUES (
                        :type_name,
                        :description
                    )"
                );

                $stmt->execute([
                    'type_name' => $typeName,
                    'description' => $description ?: null
                ]);

                $_SESSION['flash_success'] =
                    'Material category created successfully.';
            }
        }


        // ==================================
        // UPDATE CATEGORY
        // ==================================

        elseif ($action === 'update') {

            if (!$typeId || $typeName === '') {

                $_SESSION['flash_error'] =
                    'Please provide valid category information.';

            } elseif (strlen($typeName) > 100) {

                $_SESSION['flash_error'] =
                    'Category name must not exceed 100 characters.';

            } else {

                $check = $pdo->prepare(
                    "SELECT id
                     FROM material_types
                     WHERE id = :id"
                );

                $check->execute([
                    'id' => $typeId
                ]);

                if (!$check->fetch()) {

                    $_SESSION['flash_error'] =
                        'The selected category does not exist.';

                } else {

                    $stmt = $pdo->prepare(
                        "UPDATE material_types
                         SET
                            type_name = :type_name,
                            description = :description
                         WHERE id = :id"
                    );

                    $stmt->execute([
                        'type_name' => $typeName,
                        'description' => $description ?: null,
                        'id' => $typeId
                    ]);

                    $_SESSION['flash_success'] =
                        'Material category updated successfully.';
                }
            }
        }


        // ==================================
        // DELETE CATEGORY
        // ==================================

        elseif ($action === 'delete') {

            if (!$typeId) {

                $_SESSION['flash_error'] =
                    'Invalid category selected.';

            } else {

                // Check whether academic materials use this category.
                $materialCheck = $pdo->prepare(
                    "SELECT COUNT(*)
                     FROM materials
                     WHERE material_type_id = :id"
                );

                $materialCheck->execute([
                    'id' => $typeId
                ]);

                $materialCount = (int) $materialCheck->fetchColumn();


                if ($materialCount > 0) {

                    $_SESSION['flash_error'] =
                        'This category cannot be deleted because academic materials are linked to it.';

                } else {

                    $delete = $pdo->prepare(
                        "DELETE FROM material_types
                         WHERE id = :id"
                    );

                    $delete->execute([
                        'id' => $typeId
                    ]);

                    if ($delete->rowCount() > 0) {

                        $_SESSION['flash_success'] =
                            'Material category deleted successfully.';

                    } else {

                        $_SESSION['flash_error'] =
                            'The selected category could not be found.';
                    }
                }
            }
        }

        else {

            $_SESSION['flash_error'] =
                'Invalid category action.';

        }

    } catch (PDOException $e) {

        error_log($e->getMessage());

        if ($e->getCode() === '23000') {

            $_SESSION['flash_error'] =
                'A material category with this name already exists.';

        } else {

            $_SESSION['flash_error'] =
                'The category operation could not be completed.';
        }
    }

    redirect('/admin/material-types.php');
}


// ==========================================
// LOAD CATEGORY FOR EDITING
// ==========================================

$editingType = null;

if (isset($_GET['edit'])) {

    $editId = filter_var(
        $_GET['edit'],
        FILTER_VALIDATE_INT
    );

    if (!$editId) {
        redirect('/admin/material-types.php');
    }

    $stmt = $pdo->prepare(
        "SELECT *
         FROM material_types
         WHERE id = :id"
    );

    $stmt->execute([
        'id' => $editId
    ]);

    $editingType = $stmt->fetch();

    if (!$editingType) {
        redirect('/admin/material-types.php');
    }
}


// ==========================================
// SEARCH MATERIAL CATEGORIES
// ==========================================

$search = trim($_GET['search'] ?? '');

$sql = "
    SELECT

        mt.id,
        mt.type_name,
        mt.description,
        mt.created_at,

        (
            SELECT COUNT(*)
            FROM materials m
            WHERE m.material_type_id = mt.id
        ) AS material_count

    FROM material_types mt
";

$params = [];

if ($search !== '') {

    $sql .= "
        WHERE
            mt.type_name LIKE :name
            OR mt.description LIKE :description
    ";

    $searchValue = '%' . $search . '%';

    $params['name'] = $searchValue;
    $params['description'] = $searchValue;
}

$sql .= "
    ORDER BY mt.type_name ASC
    LIMIT 100
";

$stmt = $pdo->prepare($sql);

$stmt->execute($params);

$materialTypes = $stmt->fetchAll();

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Material Categories | SAMMS</title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/app.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/admin.css">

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
               href="<?= BASE_URL ?>/admin/material-types.php">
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


        <!-- HEADER -->

        <header class="admin-header">

            <div>

                <h1>Material Categories</h1>

                <p>
                    Manage the types of academic resources available on SAMMS.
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


        <!-- NOTIFICATIONS -->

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


        <!-- CATEGORY FORM -->

        <section class="admin-section">

            <h2>
                <?= $editingType
                    ? 'Edit Material Category'
                    : 'Add New Material Category' ?>
            </h2>


            <form method="POST" action="">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION['csrf_token']) ?>"
                >

                <input
                    type="hidden"
                    name="action"
                    value="<?= $editingType ? 'update' : 'create' ?>"
                >


                <?php if ($editingType): ?>

                    <input
                        type="hidden"
                        name="type_id"
                        value="<?= e($editingType['id']) ?>"
                    >

                <?php endif; ?>


                <div class="field">

                    <label for="type_name">
                        Category Name
                    </label>

                    <input
                        type="text"
                        id="type_name"
                        name="type_name"
                        maxlength="100"
                        placeholder="Enter material category name"
                        value="<?= e($editingType['type_name'] ?? '') ?>"
                        required
                    >

                </div>


                <div class="field">

                    <label for="description">
                        Description
                    </label>

                    <textarea
                        id="description"
                        name="description"
                        rows="4"
                        placeholder="Describe this academic material category"
                    ><?= e($editingType['description'] ?? '') ?></textarea>

                </div>


                <button
                    type="submit"
                    class="admin-button"
                >

                    <?= $editingType
                        ? 'Update Category'
                        : 'Add Category' ?>

                </button>


                <?php if ($editingType): ?>

                    <a
                        href="<?= BASE_URL ?>/admin/material-types.php"
                        class="admin-reset"
                    >
                        Cancel Editing
                    </a>

                <?php endif; ?>

            </form>

        </section>


        <!-- SEARCH -->

        <section class="admin-section">

            <h2>Search Categories</h2>

            <form
                method="GET"
                action=""
                class="admin-filter-form"
            >

                <input
                    type="search"
                    name="search"
                    placeholder="Search category name or description"
                    value="<?= e($search) ?>"
                >

                <button
                    type="submit"
                    class="admin-button"
                >
                    Search
                </button>

                <a
                    href="<?= BASE_URL ?>/admin/material-types.php"
                    class="admin-reset"
                >
                    Reset
                </a>

            </form>

        </section>


        <!-- CATEGORY TABLE -->

        <section class="admin-section">

            <h2>Registered Material Categories</h2>


            <?php if (count($materialTypes) > 0): ?>

                <table class="admin-table">

                    <thead>

                        <tr>

                            <th>Category Name</th>

                            <th>Description</th>

                            <th>Materials</th>

                            <th>Date Created</th>

                            <th>Actions</th>

                        </tr>

                    </thead>


                    <tbody>

                        <?php foreach ($materialTypes as $type): ?>

                            <tr>

                                <td>
                                    <?= e($type['type_name']) ?>
                                </td>

                                <td>
                                    <?= e($type['description'] ?: '—') ?>
                                </td>

                                <td>
                                    <?= number_format(
                                        (int)$type['material_count']
                                    ) ?>
                                </td>

                                <td>
                                    <?= e(date(
                                        'd M Y',
                                        strtotime($type['created_at'])
                                    )) ?>
                                </td>

                                <td>

                                    <div class="admin-inline-actions">


                                        <a
                                            class="admin-small-link"
                                            href="<?= BASE_URL ?>/admin/material-types.php?edit=<?= e($type['id']) ?>"
                                        >
                                            Edit
                                        </a>


                                        <form
                                            method="POST"
                                            action=""
                                            onsubmit="return confirm('Delete this material category?');"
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
                                                name="type_id"
                                                value="<?= e($type['id']) ?>"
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
                    No material categories found.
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
