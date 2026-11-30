
<?php

if (!function_exists('require_active_contributor')) {

    function require_active_contributor(PDO $pdo): void
    {

        $contributorId = (int) ($_SESSION['user_id'] ?? 0);

        if ($contributorId <= 0) {
            http_response_code(403);
            exit('Your contributor session could not be verified.');
        }


        $accountQuery = $pdo->prepare(
            "SELECT role, account_status
             FROM users
             WHERE id = :user_id
             LIMIT 1"
        );

        $accountQuery->execute([
            'user_id' => $contributorId
        ]);

        $account = $accountQuery->fetch(PDO::FETCH_ASSOC);


        if (
            !$account ||
            $account['role'] !== 'contributor' ||
            $account['account_status'] !== 'active'
        ) {

            http_response_code(403);

            exit(
                'Your contributor account is currently inactive '
                . 'or suspended. Please contact the administrator.'
            );
        }
    }

}
