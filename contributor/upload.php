
<?php

require_once __DIR__ . '/../includes/init.php';
require_role(['contributor']);
require_once __DIR__ . '/../includes/contributor-access.php';
require_active_contributor($pdo);
require_once __DIR__ . '/../config/storage.php';

$contributorId = (int) ($_SESSION['user_id'] ?? 0);

if ($contributorId <= 0) {
    http_response_code(403);
    exit('Your contributor session could not be verified. Please log in again.');
}


// ==========================================
// LOAD COURSES AND MATERIAL CATEGORIES
// ==========================================

$courses = $pdo->query(
    "SELECT id, course_code, course_title, level, semester
     FROM courses
     ORDER BY level, course_code"
)->fetchAll(PDO::FETCH_ASSOC);

$materialTypes = $pdo->query(
    "SELECT id, type_name
     FROM material_types
     ORDER BY type_name"
)->fetchAll(PDO::FETCH_ASSOC);


// ==========================================
// FORM PROCESSING
// ==========================================

$errors = [];

$title = '';
$description = '';
$courseId = '';
$materialTypeId = '';
$academicSession = samms_get_setting(
    $pdo,
    'current_academic_session',
    ''
);

        // Load upload limits from administrator system settings.
        $maxFileSize = samms_max_upload_size_bytes($pdo);

        $maxFileSizeMB = (int) (
            $maxFileSize / (1024 * 1024)
        );

        // Load permitted file extensions.
        $allowedExtensions = samms_allowed_file_extensions($pdo);

        $allowedExtensionsDisplay = strtoupper(
            implode(', ', $allowedExtensions)
        );

        $allowedMimeTypes = [
    'pdf' => [
        'application/pdf'
    ],
    'doc' => [
        'application/msword',
        'application/x-ole-storage'
    ],
    'docx' => [
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/zip'
    ],
    'ppt' => [
        'application/vnd.ms-powerpoint',
        'application/x-ole-storage'
    ],
    'pptx' => [
        'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'application/zip'
    ]
];


if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // --------------------------------------
    // VERIFY CSRF TOKEN
    // --------------------------------------

    $submittedToken = (string) ($_POST['csrf_token'] ?? '');
    $sessionToken = (string) ($_SESSION['csrf_token'] ?? '');

    if (
        $sessionToken === '' ||
        !hash_equals($sessionToken, $submittedToken)
    ) {
        $errors[] = 'Your session verification failed. Refresh the page and try again.';
    }


    // --------------------------------------
    // COLLECT FORM DATA
    // --------------------------------------

    $title = trim((string) ($_POST['title'] ?? ''));

    $description = trim((string) ($_POST['description'] ?? ''));

    $courseId = (int) ($_POST['course_id'] ?? 0);

    $materialTypeId = (int) ($_POST['material_type_id'] ?? 0);

    $academicSession = trim(
        (string) ($_POST['academic_session'] ?? '')
    );


    // --------------------------------------
    // VALIDATE TITLE
    // --------------------------------------

    $titleLength = function_exists('mb_strlen')
        ? mb_strlen($title, 'UTF-8')
        : strlen($title);

    if ($title === '') {
        $errors[] = 'Please enter the material title.';
    } elseif ($titleLength > 200) {
        $errors[] = 'The material title cannot exceed 200 characters.';
    }


    // --------------------------------------
    // VALIDATE COURSE
    // --------------------------------------

    if ($courseId <= 0) {

        $errors[] = 'Please select a course.';

    } else {

        $courseCheck = $pdo->prepare(
            "SELECT id FROM courses WHERE id = :id LIMIT 1"
        );

        $courseCheck->execute(['id' => $courseId]);

        if (!$courseCheck->fetchColumn()) {
            $errors[] = 'The selected course does not exist.';
        }
    }


    // --------------------------------------
    // VALIDATE MATERIAL CATEGORY
    // --------------------------------------

    if ($materialTypeId <= 0) {

        $errors[] = 'Please select a material category.';

    } else {

        $typeCheck = $pdo->prepare(
            "SELECT id FROM material_types WHERE id = :id LIMIT 1"
        );

        $typeCheck->execute(['id' => $materialTypeId]);

        if (!$typeCheck->fetchColumn()) {
            $errors[] = 'The selected material category does not exist.';
        }
    }


    // --------------------------------------
    // VALIDATE ACADEMIC SESSION
    // --------------------------------------

    $sessionLength = function_exists('mb_strlen')
        ? mb_strlen($academicSession, 'UTF-8')
        : strlen($academicSession);

    if ($sessionLength > 20) {
        $errors[] = 'Academic session cannot exceed 20 characters.';
    }


    // --------------------------------------
    // VALIDATE UPLOADED FILE
    // --------------------------------------

    $uploadedFile = $_FILES['material_file'] ?? null;

    $originalFilename = '';
    $extension = '';
    $mimeType = '';
    $fileSize = 0;
    $temporaryPath = '';

    if (!is_array($uploadedFile)) {

        $errors[] = 'Please select a file to upload.';

    } else {

        $uploadError = $uploadedFile['error'] ?? UPLOAD_ERR_NO_FILE;

        if ($uploadError !== UPLOAD_ERR_OK) {

            switch ($uploadError) {

                case UPLOAD_ERR_INI_SIZE:
                case UPLOAD_ERR_FORM_SIZE:
                    $errors[] = 'The uploaded file exceeds the server upload limit.';
                    break;

                case UPLOAD_ERR_PARTIAL:
                    $errors[] = 'The file was only partially uploaded. Try again.';
                    break;

                case UPLOAD_ERR_NO_FILE:
                    $errors[] = 'Please select a file to upload.';
                    break;

                case UPLOAD_ERR_NO_TMP_DIR:
                    $errors[] = 'The server temporary upload folder is missing.';
                    break;

                case UPLOAD_ERR_CANT_WRITE:
                    $errors[] = 'The server could not write the uploaded file.';
                    break;

                default:
                    $errors[] = 'A file upload error occurred.';
                    break;
            }

        } else {

            $temporaryPath = $uploadedFile['tmp_name'] ?? '';

            $rawFilename = (string) ($uploadedFile['name'] ?? '');

            $originalFilename = basename(
                str_replace('\\', '/', $rawFilename)
            );

            $fileSize = (int) ($uploadedFile['size'] ?? 0);

            $extension = strtolower(
                pathinfo($originalFilename, PATHINFO_EXTENSION)
            );


            if (
                $temporaryPath === '' ||
                !is_uploaded_file($temporaryPath)
            ) {
                $errors[] = 'The uploaded file could not be verified.';
            }


            if ($fileSize <= 0) {

                $errors[] = 'The selected file is empty or invalid.';

            } elseif ($fileSize > $maxFileSize) {

                $errors[] = 'The maximum allowed file size is '
                    . $maxFileSizeMB
                    . ' MB.';

            }


            // The extension must be both administrator-approved
            // and supported by SAMMS MIME verification.
            $isExtensionAllowed =
                in_array($extension, $allowedExtensions, true)
                && array_key_exists($extension, $allowedMimeTypes);


            if (!$isExtensionAllowed) {

                $errors[] = 'Unsupported file type. Allowed formats: '
                    . (
                        $allowedExtensionsDisplay !== ''
                            ? $allowedExtensionsDisplay
                            : 'No formats currently configured'
                    )
                    . '.';

            }


            if (
                    $temporaryPath !== '' &&
                    is_uploaded_file($temporaryPath) &&
                    $isExtensionAllowed
                ) {

                $fileInfo = finfo_open(FILEINFO_MIME_TYPE);

                if ($fileInfo === false) {

                    $errors[] = 'The server could not verify the file type.';

                } else {

                    $mimeType = finfo_file($fileInfo, $temporaryPath);

                    finfo_close($fileInfo);

                    if (
                        !in_array(
                            $mimeType,
                            $allowedMimeTypes[$extension],
                            true
                        )
                    ) {
                        $errors[] = 'The file content does not match its extension.';
                    }
                }
            }


            if ($originalFilename === '') {
                $errors[] = 'The uploaded file name is invalid.';
            }

            $filenameLength = function_exists('mb_strlen')
                ? mb_strlen($originalFilename, 'UTF-8')
                : strlen($originalFilename);

            if ($filenameLength > 255) {
                $errors[] = 'The original filename is too long.';
            }
        }
    }


    // ======================================
    // SAVE MATERIAL
    // ======================================

    if (empty($errors)) {

        if (
            !is_dir(SAMMS_STORAGE_PATH) ||
            !is_writable(SAMMS_STORAGE_PATH)
        ) {

            $errors[] = 'The protected storage folder is not available.';

        } else {

            try {

                // Generate a random storage filename.
                $storedFilename = bin2hex(random_bytes(16))
                    . '.'
                    . $extension;

                $storagePath = SAMMS_STORAGE_PATH
                    . DIRECTORY_SEPARATOR
                    . $storedFilename;


                // Move file outside the public website directory.
                if (!move_uploaded_file($temporaryPath, $storagePath)) {

                    $errors[] = 'The file could not be saved to protected storage.';

                } else {

                    try {

                        // Insert material information.
                        $insertMaterial = $pdo->prepare(
                            "INSERT INTO materials (
                                course_id,
                                material_type_id,
                                uploaded_by,
                                title,
                                description,
                                original_filename,
                                stored_filename,
                                storage_path,
                                mime_type,
                                file_size_bytes,
                                academic_session,
                                status
                            ) VALUES (
                                :course_id,
                                :material_type_id,
                                :uploaded_by,
                                :title,
                                :description,
                                :original_filename,
                                :stored_filename,
                                :storage_path,
                                :mime_type,
                                :file_size_bytes,
                                :academic_session,
                                'pending'
                            )"
                        );

                        $insertMaterial->execute([

                            'course_id' => $courseId,

                            'material_type_id' => $materialTypeId,

                            'uploaded_by' => $contributorId,

                            'title' => $title,

                            'description' => $description !== ''
                                ? $description
                                : null,

                            'original_filename' => $originalFilename,

                            'stored_filename' => $storedFilename,

                            'storage_path' => $storagePath,

                            'mime_type' => $mimeType,

                            'file_size_bytes' => $fileSize,

                            'academic_session' => $academicSession !== ''
                                ? $academicSession
                                : null

                        ]);


                        // Redirect after successful submission.
                        header(
                            'Location: '
                            . BASE_URL
                            . '/contributor/dashboard.php?uploaded=1'
                        );

                        exit;

                    } catch (Throwable $error) {

                        // Remove the physical file if database insertion fails.
                        if (is_file($storagePath)) {
                            @unlink($storagePath);
                        }

                        error_log(
                            'SAMMS material upload database error: '
                            . $error->getMessage()
                        );

                        $errors[] = 'The material could not be saved. Please try again.';
                    }
                }

            } catch (Throwable $error) {

                error_log(
                    'SAMMS material upload error: '
                    . $error->getMessage()
                );

                $errors[] = 'An unexpected upload error occurred.';
            }
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Upload Academic Material | SAMMS</title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/app.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/admin.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/contributor.css">

</head>

<body>

<div class="admin-layout">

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

            <a class="active"
               href="<?= BASE_URL ?>/contributor/upload.php">
                Upload Material
            </a>

            <a href="<?= BASE_URL ?>/contributor/materials.php">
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


    <main class="admin-main">

        <header class="admin-header">

            <div>

                <h1>Upload Academic Material</h1>

                <p>
                    Submit academic resources for administrator review.
                </p>

            </div>

            <div>

                <span class="admin-user">
                    <?= e($_SESSION['full_name']) ?>
                </span>

            </div>

        </header>


        <section class="admin-section upload-section">

            <div class="upload-heading">

                <h2>Material Information</h2>

                <p>
                    Complete the form below and select the academic
                    document you want to submit.
                </p>

            </div>


            <?php if (!empty($errors)): ?>

                <div class="upload-message upload-error">

                    <strong>Please correct the following:</strong>

                    <ul>

                        <?php foreach ($errors as $error): ?>

                            <li><?= e($error) ?></li>

                        <?php endforeach; ?>

                    </ul>

                </div>

            <?php endif; ?>


            <form
                method="POST"
                enctype="multipart/form-data"
                action="<?= BASE_URL ?>/contributor/upload.php"
                class="contributor-form"
            >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION['csrf_token']) ?>"
                >


                <div class="form-field">

                    <label for="title">
                        Material Title *
                    </label>

                    <input
                        type="text"
                        id="title"
                        name="title"
                        maxlength="200"
                        value="<?= e($title) ?>"
                        placeholder="e.g. Introduction to Computer Programming"
                        required
                    >

                </div>


                <div class="form-grid">

                    <div class="form-field">

                        <label for="course_id">
                            Select Course *
                        </label>

                        <select
                            name="course_id"
                            id="course_id"
                            required
                        >

                            <option value="">
                                Choose a course
                            </option>

                            <?php foreach ($courses as $course): ?>

                                <option
                                    value="<?= (int) $course['id'] ?>"
                                    <?= $courseId === (int) $course['id'] ? 'selected' : '' ?>
                                >

                                    <?= e($course['course_code']) ?>
                                    -
                                    <?= e($course['course_title']) ?>
                                    (<?= e($course['level']) ?>)

                                </option>

                            <?php endforeach; ?>

                        </select>

                        <?php if (empty($courses)): ?>

                            <small>No courses have been registered yet.</small>

                        <?php endif; ?>

                    </div>


                    <div class="form-field">

                        <label for="material_type_id">
                            Material Category *
                        </label>

                        <select
                            name="material_type_id"
                            id="material_type_id"
                            required
                        >

                            <option value="">
                                Choose a category
                            </option>

                            <?php foreach ($materialTypes as $type): ?>

                                <option
                                    value="<?= (int) $type['id'] ?>"
                                    <?= $materialTypeId === (int) $type['id'] ? 'selected' : '' ?>
                                >

                                    <?= e($type['type_name']) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                </div>


                <div class="form-field">

                    <label for="academic_session">
                        Academic Session
                    </label>

                    <input
                        type="text"
                        id="academic_session"
                        name="academic_session"
                        maxlength="20"
                        value="<?= e($academicSession) ?>"
                        placeholder="e.g. 2025/2026"
                    >

                </div>


                <div class="form-field">

                    <label for="description">
                        Material Description
                    </label>

                    <textarea
                        name="description"
                        id="description"
                        rows="5"
                        placeholder="Provide a short description of this academic material..."
                    ><?= e($description) ?></textarea>

                </div>


                <div class="form-field">

                    <label for="material_file">
                        Select Academic Document *
                    </label>

                    <input
                        type="file"
                        id="material_file"
                        name="material_file"
                        accept="<?= e(
                            implode(
                                ',',
                                array_map(
                                    static fn($extension) => '.' . $extension,
                                    $allowedExtensions
                                )
                            )
                        ) ?>"
                        required
                    >

                    <small>
                        Accepted formats:
                        <?= e($allowedExtensionsDisplay ?: 'None configured') ?>.

                        Maximum file size:
                        <?= e($maxFileSizeMB) ?> MB.
                    </small>

                </div>


                <div class="upload-notice">

                    <strong>Administrator Review</strong>

                    <p>
                        Your material will be saved as Pending after submission.
                        It will only become available to students after
                        administrator approval.
                    </p>

                </div>


                <div class="upload-actions">

                    <a
                        href="<?= BASE_URL ?>/contributor/dashboard.php"
                        class="upload-cancel"
                    >
                        Cancel
                    </a>

                    <button type="submit" class="upload-submit">
                        Submit Material
                    </button>

                </div>

            </form>

        </section>


        <p class="muted">
            SAMMS Contributor Portal · Yaba College of Technology
        </p>

    </main>

</div>

</body>
</html>
