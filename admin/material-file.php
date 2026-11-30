
<?php

require_once __DIR__ . '/../includes/init.php';
require_role(['admin']);

require_once __DIR__ . '/../config/storage.php';

$materialId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$materialId || $materialId <= 0) {
    http_response_code(400);
    exit('Invalid material ID.');
}


// ==========================================
// FIND MATERIAL
// ==========================================

$query = $pdo->prepare(
    "SELECT
        stored_filename,
        original_filename
     FROM materials
     WHERE id = :id
     LIMIT 1"
);

$query->execute([
    'id' => $materialId
]);

$material = $query->fetch(PDO::FETCH_ASSOC);

if (!$material) {
    http_response_code(404);
    exit('Material not found.');
}


// ==========================================
// VALIDATE STORED FILENAME
// ==========================================

$storedFilename = (string) $material['stored_filename'];

if (!preg_match(
    '/\A[a-f0-9]{32}\.(pdf|doc|docx|ppt|pptx)\z/i',
    $storedFilename
)) {
    http_response_code(404);
    exit('Invalid stored file.');
}


// ==========================================
// VERIFY FILE LOCATION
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

$storagePrefix = rtrim(
    $storageRoot,
    DIRECTORY_SEPARATOR
) . DIRECTORY_SEPARATOR;


if (
    $filePath === false ||
    !str_starts_with($filePath, $storagePrefix) ||
    !is_file($filePath) ||
    !is_readable($filePath)
) {
    http_response_code(404);
    exit('The requested document could not be found.');
}


// ==========================================
// DOWNLOAD DOCUMENT
// ==========================================

$originalFilename = basename(
    str_replace('\\', '/', (string) $material['original_filename'])
);

$originalFilename = preg_replace(
    '/[\x00-\x1F\x7F]/',
    '',
    $originalFilename
);

if (!$originalFilename) {
    $originalFilename = 'academic-material';
}

$asciiFilename = preg_replace(
    '/[^A-Za-z0-9._-]/',
    '_',
    $originalFilename
);

if (!$asciiFilename) {
    $asciiFilename = 'academic-material';
}

$fileSize = filesize($filePath);

if ($fileSize === false) {
    http_response_code(500);
    exit('Could not determine the document size.');
}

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

readfile($filePath);

exit;
