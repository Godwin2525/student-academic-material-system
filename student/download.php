
<?php

require_once __DIR__ . '/../includes/init.php';
require_role(['student']);
require_once __DIR__ . '/../config/storage.php';


// ==========================================
// VERIFY STUDENT SESSION
// ==========================================

$studentId = (int) ($_SESSION['user_id'] ?? 0);

if ($studentId <= 0) {
    http_response_code(403);
    exit('Your student session could not be verified.');
}


// ==========================================
// VERIFY ACTIVE STUDENT ACCOUNT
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
    exit('Your account is not authorised to download materials.');
}

$departmentId = (int) ($student['department_id'] ?? 0);

if ($departmentId <= 0) {
    http_response_code(403);
    exit('Your account does not have an assigned department.');
}


// ==========================================
// VALIDATE MATERIAL ID
// ==========================================

$materialId = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

if (!$materialId || $materialId <= 0) {
    http_response_code(400);
    exit('Invalid material ID.');
}


// ==========================================
// FETCH APPROVED MATERIAL
// RESTRICTED TO STUDENT'S DEPARTMENT
// ==========================================

$materialQuery = $pdo->prepare(
    "SELECT
        m.id,
        m.title,
        m.original_filename,
        m.stored_filename,
        m.mime_type,
        m.file_size_bytes,
        c.department_id

     FROM materials m

     INNER JOIN courses c
        ON m.course_id = c.id

     WHERE m.id = :material_id
       AND m.status = 'approved'
       AND c.department_id = :department_id

     LIMIT 1"
);

$materialQuery->execute([
    'material_id' => $materialId,
    'department_id' => $departmentId
]);

$material = $materialQuery->fetch(PDO::FETCH_ASSOC);


// Return the same response for nonexistent or unauthorised materials.
if (!$material) {
    http_response_code(404);
    exit('The requested academic material is not available.');
}


// ==========================================
// VERIFY STORED FILENAME
// ==========================================

$storedFilename = (string) $material['stored_filename'];

if (!preg_match(
    '/\A[a-f0-9]{32}\.(pdf|doc|docx|ppt|pptx)\z/i',
    $storedFilename
)) {
    error_log('SAMMS download: Invalid stored filename.');
    http_response_code(404);
    exit('The requested document could not be accessed.');
}


// ==========================================
// VERIFY PROTECTED STORAGE LOCATION
// ==========================================

$storageRoot = realpath(SAMMS_STORAGE_PATH);

if ($storageRoot === false) {
    http_response_code(500);
    exit('Protected storage is unavailable.');
}

$candidatePath = $storageRoot
    . DIRECTORY_SEPARATOR
    . $storedFilename;

$filePath = realpath($candidatePath);

if ($filePath === false) {
    http_response_code(404);
    exit('The requested document could not be found.');
}


// Make sure the resolved file belongs to protected storage.
$storagePrefix = rtrim(
    $storageRoot,
    DIRECTORY_SEPARATOR
) . DIRECTORY_SEPARATOR;

if (DIRECTORY_SEPARATOR === '\\') {

    $insideStorage = strncasecmp(
        $filePath,
        $storagePrefix,
        strlen($storagePrefix)
    ) === 0;

} else {

    $insideStorage = strncmp(
        $filePath,
        $storagePrefix,
        strlen($storagePrefix)
    ) === 0;
}


if (
    !$insideStorage ||
    !is_file($filePath) ||
    !is_readable($filePath)
) {
    http_response_code(404);
    exit('The requested document could not be found.');
}


// ==========================================
// VERIFY FILE EXTENSION AND MIME TYPE
// ==========================================

$extension = strtolower(
    pathinfo($storedFilename, PATHINFO_EXTENSION)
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


if (!isset($allowedMimeTypes[$extension])) {
    http_response_code(415);
    exit('Unsupported document format.');
}


$fileInfo = finfo_open(FILEINFO_MIME_TYPE);

if ($fileInfo === false) {
    http_response_code(500);
    exit('The document could not be verified.');
}

$actualMimeType = finfo_file($fileInfo, $filePath);

finfo_close($fileInfo);

$recordedMimeType = (string) $material['mime_type'];

if (
    !in_array(
        $actualMimeType,
        $allowedMimeTypes[$extension],
        true
    ) ||
    $actualMimeType !== $recordedMimeType
) {
    error_log(
        'SAMMS download: Document MIME verification failed for material '
        . $materialId
    );

    http_response_code(415);
    exit('The document failed file verification.');
}


// ==========================================
// OPEN FILE
// ==========================================

$fileHandle = fopen($filePath, 'rb');

if ($fileHandle === false) {
    http_response_code(404);
    exit('The document could not be opened.');
}

$fileSize = filesize($filePath);

if ($fileSize === false) {
    fclose($fileHandle);
    http_response_code(500);
    exit('Could not determine the document size.');
}


// ==========================================
// RECORD SUCCESSFUL DOWNLOAD REQUEST
// ==========================================

try {

    $downloadQuery = $pdo->prepare(
        "INSERT INTO downloads (
            material_id,
            user_id
        ) VALUES (
            :material_id,
            :user_id
        )"
    );

    $downloadQuery->execute([
        'material_id' => $materialId,
        'user_id' => $studentId
    ]);

} catch (Throwable $error) {

    fclose($fileHandle);

    error_log(
        'SAMMS download history error: '
        . $error->getMessage()
    );

    http_response_code(500);
    exit('Your download could not be recorded. Please try again.');
}


// ==========================================
// PREPARE SAFE DOWNLOAD FILENAME
// ==========================================

$originalFilename = basename(
    str_replace(
        '\\',
        '/',
        (string) $material['original_filename']
    )
);

$originalFilename = preg_replace(
    '/[\x00-\x1F\x7F]/',
    '',
    $originalFilename
);

if (!$originalFilename) {
    $originalFilename = 'academic-material.' . $extension;
}

$asciiFilename = preg_replace(
    '/[^A-Za-z0-9._-]/',
    '_',
    $originalFilename
);

if (!$asciiFilename) {
    $asciiFilename = 'academic-material.' . $extension;
}


// ==========================================
// SEND PRIVATE FILE AS DOWNLOAD
// ==========================================

header('Content-Type: application/octet-stream');

header(
    'Content-Disposition: attachment; filename="'
    . $asciiFilename
    . '"; filename*=UTF-8\'\''
    . rawurlencode($originalFilename)
);

header('Content-Length: ' . $fileSize);

header('X-Content-Type-Options: nosniff');

header('Cache-Control: private, no-store, no-cache, must-revalidate');

header('Pragma: no-cache');

header('Expires: 0');


// Stream the file without exposing its physical storage path.
fpassthru($fileHandle);

fclose($fileHandle);

exit;
