<?php
require_once __DIR__ . '/config.php';
require_once PROJECT_ROOT . '/helpers/auth.php';

$user = currentUser();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Factorio Schematics Community</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/style/style.css">
</head>

<body>
    <?php require_once PROJECT_ROOT . '/pages/modules/layout_top.php'; ?>

    <!-- Main Content -->
    <main class="main-content">
        <h1>Factorio Schematics Community</h1>
        <p>
            Welcome! Explore the posts and creations
            shared by the community.
        </p>

        <?php
        $embedFeed = true;
        $forcedView = 'all';
        $deleteRedirect = BASE_URL . '/index.php';
        require PROJECT_ROOT . '/pages/posts.php';
        ?>
    </main>

    <?php require_once PROJECT_ROOT . '/pages/modules/layout_bottom.php'; ?>
</body>
</html>
