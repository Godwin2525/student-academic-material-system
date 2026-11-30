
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
// SUPPORTED FILE EXTENSIONS
// ==========================================

$supportedExtensions = [
    'pdf',
    'doc',
    'docx',
    'ppt',
    'pptx'
];


// ==========================================
// HANDLE SETTINGS FORM
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Verify CSRF token.
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {

        $_SESSION['flash_error'] =
            'Invalid form session. Please try again.';

        redirect('/admin/settings.php');
    }


    // Read submitted values safely.
    $portalName = trim(
        is_string($_POST['portal_name'] ?? null)
            ? $_POST['portal_name']
            : ''
    );

    $institutionName = trim(
        is_string($_POST['institution_name'] ?? null)
            ? $_POST['institution_name']
            : ''
    );

    $supportEmail = trim(
        is_string($_POST['support_email'] ?? null)
            ? $_POST['support_email']
            : ''
    );

    $supportPhone = trim(
        is_string($_POST['support_phone'] ?? null)
            ? $_POST['support_phone']
            : ''
    );

    $academicSession = trim(
        is_string($_POST['current_academic_session'] ?? null)
            ? $_POST['current_academic_session']
            : ''
    );

    $maintenanceMessage = trim(
        is_string($_POST['maintenance_message'] ?? null)
            ? $_POST['maintenance_message']
            : ''
    );


    // ======================================
    // VALIDATE GENERAL SETTINGS
    // ======================================

    $validationErrors = [];


    if (
        $portalName === '' ||
        strlen($portalName) > 150
    ) {
        $validationErrors[] =
            'Portal name is required and must not exceed 150 characters.';
    }


    if (
        $institutionName === '' ||
        strlen($institutionName) > 150
    ) {
        $validationErrors[] =
            'Institution name is required and must not exceed 150 characters.';
    }


    if (
        $supportEmail !== '' &&
        !filter_var($supportEmail, FILTER_VALIDATE_EMAIL)
    ) {
        $validationErrors[] =
            'Please enter a valid support email address.';
    }


    if (strlen($supportPhone) > 40) {

        $validationErrors[] =
            'Support phone number must not exceed 40 characters.';
    }


    // ======================================
    // VALIDATE ACADEMIC SETTINGS
    // ======================================

    if (strlen($academicSession) > 20) {

        $validationErrors[] =
            'Academic session must not exceed 20 characters.';
    }


    // ======================================
    // VALIDATE UPLOAD SIZE
    // ======================================

    $maxUploadSize = filter_var(
        $_POST['max_upload_size_mb'] ?? '',
        FILTER_VALIDATE_INT,
        [
            'options' => [
                'min_range' => 1,
                'max_range' => 100
            ]
        ]
    );


    if ($maxUploadSize === false) {

        $validationErrors[] =
            'Maximum upload size must be between 1 MB and 100 MB.';
    }


    // ======================================
    // VALIDATE FILE EXTENSIONS
    // ======================================

    $submittedExtensions =
        $_POST['allowed_file_extensions'] ?? [];

    $selectedExtensions = [];


    if (!is_array($submittedExtensions)) {

        $validationErrors[] =
            'Invalid file format selection.';

    } else {

        foreach ($submittedExtensions as $extension) {

            if (!is_string($extension)) {

                $validationErrors[] =
                    'Invalid file format selection.';

                break;
            }

            $extension = strtolower(trim($extension));

            if (!in_array(
                $extension,
                $supportedExtensions,
                true
            )) {

                $validationErrors[] =
                    'An unsupported file format was selected.';

                break;
            }

            $selectedExtensions[] = $extension;
        }

    }


    $selectedExtensions = array_values(
        array_unique($selectedExtensions)
    );


    if (empty($selectedExtensions)) {

        $validationErrors[] =
            'Select at least one permitted file format.';
    }


    // ======================================
    // VALIDATE MAINTENANCE SETTINGS
    // ======================================

    $maintenanceMode =
        $_POST['maintenance_mode'] ?? '';

    if (!in_array($maintenanceMode, ['0', '1'], true)) {

        $validationErrors[] =
            'Invalid maintenance mode selection.';
    }


    if (
        $maintenanceMessage === '' ||
        strlen($maintenanceMessage) > 2000
    ) {

        $validationErrors[] =
            'Maintenance message is required and must not exceed 2000 characters.';
    }


    // ======================================
    // STOP IF VALIDATION FAILS
    // ======================================

    if (!empty($validationErrors)) {

        $_SESSION['flash_error'] =
            implode(' ', $validationErrors);

        redirect('/admin/settings.php');
    }


    // ======================================
    // PREPARE SETTINGS FOR SAVING
    // ======================================

    $settingsToSave = [

        'portal_name' => $portalName,

        'institution_name' => $institutionName,

        'support_email' => $supportEmail,

        'support_phone' => $supportPhone,

        'current_academic_session' => $academicSession,

        'max_upload_size_mb' => (string) $maxUploadSize,

        'allowed_file_extensions' =>
            implode(',', $selectedExtensions),

        'maintenance_mode' => $maintenanceMode,

        'maintenance_message' => $maintenanceMessage

    ];


    // ======================================
    // SAVE SETTINGS USING A TRANSACTION
    // ======================================

    try {

        $pdo->beginTransaction();


        // Confirm that all nine settings exist.
        $checkSetting = $pdo->prepare(
            "SELECT setting_key
             FROM system_settings
             WHERE setting_key = :setting_key
             LIMIT 1"
        );


        // Update only the confirmed database columns.
        $updateSetting = $pdo->prepare(
            "UPDATE system_settings
            SET setting_value = :setting_value,
                updated_by = :updated_by
            WHERE setting_key = :setting_key"
        );

        foreach ($settingsToSave as $key => $value) {

            $checkSetting->execute([
                'setting_key' => $key
            ]);

            if (!$checkSetting->fetchColumn()) {

                throw new RuntimeException(
                    'A required system setting is missing: ' . $key
                );
            }


           $updateSetting->execute([
                'setting_value' => $value,
                'updated_by' => (int) $_SESSION['user_id'],
                'setting_key' => $key
            ]);

        }


        $pdo->commit();


        $_SESSION['flash_success'] =
            'System settings updated successfully.';


    } catch (Throwable $exception) {

        if ($pdo->inTransaction()) {

            $pdo->rollBack();

        }

        error_log(
            'SAMMS settings update failed: '
            . $exception->getMessage()
        );


        $_SESSION['flash_error'] =
            'The system settings could not be saved. Please try again.';
    }


    redirect('/admin/settings.php');
}


// ==========================================
// LOAD CURRENT SETTINGS
// ==========================================

$settings = samms_get_settings($pdo);

$currentExtensions =
    samms_allowed_file_extensions($pdo);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>System Settings | SAMMS</title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/app.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/admin.css">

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

            <a href="<?= BASE_URL ?>/admin/analytics.php">
                Analytics
            </a>

            <a href="<?= BASE_URL ?>/admin/users.php">
                User Management
            </a>

            <a href="<?= BASE_URL ?>/admin/contributors.php">
                Contributors
            </a>

            <a href="<?= BASE_URL ?>/admin/departments.php">
                Departments Management
            </a>

            <a href="<?= BASE_URL ?>/admin/courses.php">
                Courses Management
            </a>

            <a href="<?= BASE_URL ?>/admin/material-types.php">
                Material Categories
            </a>

            <a href="<?= BASE_URL ?>/admin/material-review.php">
                Material Review
            </a>

            <a href="<?= BASE_URL ?>/admin/materials.php">
                All Materials
            </a>

            <a href="<?= BASE_URL ?>/admin/system-overview.php">
                System Overview
            </a>

            <a class="active"
               href="<?= BASE_URL ?>/admin/settings.php">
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

                <h1>System Settings</h1>

                <p>
                    Configure general, academic, upload and maintenance settings.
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


        <!-- SETTINGS FORM -->

        <form
            method="POST"
            action="<?= BASE_URL ?>/admin/settings.php"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION['csrf_token']) ?>"
            >


            <!-- GENERAL SETTINGS -->

            <section class="admin-section">

                <h2>General Settings</h2>

                <p class="muted">
                    Manage the name and contact information displayed by SAMMS.
                </p>


                <div class="field">

                    <label for="portal_name">
                        Portal Name
                    </label>

                    <input
                        type="text"
                        id="portal_name"
                        name="portal_name"
                        maxlength="150"
                        value="<?= e($settings['portal_name']) ?>"
                        required
                    >

                </div>


                <div class="field">

                    <label for="institution_name">
                        Institution Name
                    </label>

                    <input
                        type="text"
                        id="institution_name"
                        name="institution_name"
                        maxlength="150"
                        value="<?= e($settings['institution_name']) ?>"
                        required
                    >

                </div>


                <div class="field">

                    <label for="support_email">
                        Support Email
                    </label>

                    <input
                        type="email"
                        id="support_email"
                        name="support_email"
                        value="<?= e($settings['support_email']) ?>"
                        placeholder="support@example.com"
                    >

                </div>


                <div class="field">

                    <label for="support_phone">
                        Support Phone
                    </label>

                    <input
                        type="tel"
                        id="support_phone"
                        name="support_phone"
                        maxlength="40"
                        value="<?= e($settings['support_phone']) ?>"
                        placeholder="Enter support phone number"
                    >

                </div>

            </section>


            <!-- ACADEMIC SETTINGS -->

            <section class="admin-section">

                <h2>Academic Settings</h2>

                <p class="muted">
                    Set the current academic session for the institution.
                </p>


                <div class="field">

                    <label for="current_academic_session">
                        Current Academic Session
                    </label>

                    <input
                        type="text"
                        id="current_academic_session"
                        name="current_academic_session"
                        maxlength="20"
                        value="<?= e($settings['current_academic_session']) ?>"
                        placeholder="Example: 2026/2027"
                    >

                </div>

            </section>


            <!-- UPLOAD SETTINGS -->

            <section class="admin-section">

                <h2>Upload Settings</h2>

                <p class="muted">
                    Control the maximum file size and document formats contributors may submit.
                </p>


                <div class="field">

                    <label for="max_upload_size_mb">
                        Maximum Upload Size (MB)
                    </label>

                    <input
                        type="number"
                        id="max_upload_size_mb"
                        name="max_upload_size_mb"
                        min="1"
                        max="100"
                        value="<?= e($settings['max_upload_size_mb']) ?>"
                        required
                    >

                    <small class="muted">
                        The application setting accepts values from 1 MB to 100 MB.
                    </small>

                </div>


                <div class="field">

                    <label>
                        Allowed File Formats
                    </label>


                    <div class="admin-inline-actions">

                        <?php foreach (
                            $supportedExtensions as $extension
                        ): ?>

                            <label>

                                <input
                                    type="checkbox"
                                    name="allowed_file_extensions[]"
                                    value="<?= e($extension) ?>"
                                    <?= in_array(
                                        $extension,
                                        $currentExtensions,
                                        true
                                    ) ? 'checked' : '' ?>
                                >

                                <?= e(strtoupper($extension)) ?>

                            </label>

                        <?php endforeach; ?>

                    </div>


                    <small class="muted">
                        Select at least one supported document format.
                    </small>

                </div>

            </section>


            <!-- MAINTENANCE SETTINGS -->

            <section class="admin-section">

                <h2>Maintenance Settings</h2>

                <p class="muted">
                    Configure the maintenance mode preference and the message users will see.
                </p>


                <div class="field">

                    <label for="maintenance_mode">
                        Maintenance Mode
                    </label>

                    <select
                        id="maintenance_mode"
                        name="maintenance_mode"
                        required
                    >

                        <option
                            value="0"
                            <?= $settings['maintenance_mode'] === '0'
                                ? 'selected'
                                : '' ?>
                        >
                            Disabled
                        </option>

                        <option
                            value="1"
                            <?= $settings['maintenance_mode'] === '1'
                                ? 'selected'
                                : '' ?>
                        >
                            Enabled
                        </option>

                    </select>

                    <small class="muted">
                        Leave this disabled until maintenance mode enforcement has been implemented and tested.
                    </small>

                </div>


                <div class="field">

                    <label for="maintenance_message">
                        Maintenance Message
                    </label>

                    <textarea
                        id="maintenance_message"
                        name="maintenance_message"
                        rows="5"
                        maxlength="2000"
                        required
                    ><?= e($settings['maintenance_message']) ?></textarea>

                </div>

            </section>


            <!-- SAVE BUTTON -->

            <section class="admin-section">

                <button
                    type="submit"
                    class="admin-button"
                >
                    Save System Settings
                </button>

                <a
                    href="<?= BASE_URL ?>/admin/dashboard.php"
                    class="admin-reset"
                >
                    Cancel
                </a>

            </section>

        </form>


        <p class="muted">
            SAMMS Administration Portal · Yaba College of Technology
        </p>


    </main>

</div>

</body>

</html>
