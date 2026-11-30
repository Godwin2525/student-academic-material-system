
<?php

require_once __DIR__ . '/../includes/init.php';
require_role(['admin']);


// ==========================================
// ACCEPT POST REQUESTS ONLY
// ==========================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method not allowed.');
}


// ==========================================
// VERIFY CSRF TOKEN
// ==========================================

$submittedToken = (string) ($_POST['csrf_token'] ?? '');
$sessionToken = (string) ($_SESSION['csrf_token'] ?? '');

if (
    $sessionToken === '' ||
    !hash_equals($sessionToken, $submittedToken)
) {
    http_response_code(403);
    exit('Security verification failed. Please return and try again.');
}


// ==========================================
// VALIDATE CONTRIBUTOR ID
// ==========================================

$rawId = (string) ($_POST['contributor_id'] ?? '');

$contributorId = (
    ctype_digit($rawId) && (int) $rawId > 0
) ? (int) $rawId : 0;

if ($contributorId <= 0) {
    http_response_code(400);
    exit('Invalid contributor ID.');
}


// ==========================================
// VALIDATE NEW ACCOUNT STATUS
// ==========================================

$newStatus = (string) ($_POST['account_status'] ?? '');

$allowedStatuses = [
    'active',
    'inactive',
    'suspended'
];

if (!in_array($newStatus, $allowedStatuses, true)) {
    http_response_code(400);
    exit('Invalid account status selected.');
}


// ==========================================
// CONFIRM TARGET IS A CONTRIBUTOR
// ==========================================

$findContributor = $pdo->prepare(
    "SELECT id, account_status
     FROM users
     WHERE id = :id
       AND role = 'contributor'
     LIMIT 1"
);

$findContributor->execute([
    'id' => $contributorId
]);

$contributor = $findContributor->fetch(PDO::FETCH_ASSOC);

if (!$contributor) {
    http_response_code(404);
    exit('Contributor account not found.');
}


// ==========================================
// UPDATE ACCOUNT STATUS
// ==========================================

try {

    if ($contributor['account_status'] !== $newStatus) {

        $updateQuery = $pdo->prepare(
            "UPDATE users
             SET account_status = :status
             WHERE id = :id
               AND role = 'contributor'"
        );

        $updateQuery->execute([
            'status' => $newStatus,
            'id' => $contributorId
        ]);
    }


    header(
        'Location: '
        . BASE_URL
        . '/admin/contributor-details.php?id='
        . $contributorId
        . '&result=status_updated'
    );

    exit;

} catch (Throwable $error) {

    error_log(
        'SAMMS contributor status update error: '
        . $error->getMessage()
    );

    http_response_code(500);
    exit('The contributor account status could not be updated.');
}
