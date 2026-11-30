
<?php

require_once __DIR__ . '/init.php';

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= e($pageTitle) ?> | SAMMS</title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>/assets/css/app.css">

</head>

<body>

    <main class="dashboard-shell">

        <header class="dashboard-topbar">

            <div>

                <h2>SAMMS</h2>

                <span class="role-label">
                    <?= e($roleLabel) ?> Dashboard
                </span>

            </div>

            <form
                action="<?= BASE_URL ?>/auth/logout.php"
                method="POST"
            >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION['csrf_token']) ?>"
                >

                <button type="submit" class="logout-button">
                    Log Out
                </button>

            </form>

        </header>

        <section class="dashboard-content">

            <h1><?= e($pageTitle) ?></h1>

            <p><?= e($welcomeText) ?></p>

            <p class="muted">
                Your dashboard has been created successfully.
                More SAMMS features will be added in the next milestones.
            </p>

        </section>

    </main>

</body>
</html>
