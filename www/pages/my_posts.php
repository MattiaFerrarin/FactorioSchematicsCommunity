<?php
require_once __DIR__ . "/../config.php";
require_once PROJECT_ROOT . "/helpers/auth.php";
$user = currentUser();

if (!$user) {
    header("Location: " . BASE_URL . "/pages/login.php");
    exit;
}

$error = "";
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Posts - Factorio Schematics Community</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/style/style.css">
</head>

<body>
    <?php require_once PROJECT_ROOT . "/pages/modules/layout_top.php"; ?>

    <main class="main-content">
        <h1>My Posts</h1>
        <p>
            Viewing posts created by <?= htmlspecialchars($user["name"]) ?> (@<?= htmlspecialchars($user["username"]) ?>).
        </p>

        <?php
        $embedFeed = true;
        $forcedView = "mine";
        $deleteRedirect = BASE_URL . "/pages/my_posts.php";
        require PROJECT_ROOT . "/pages/posts.php";
        ?>
    </main>

    <?php require_once PROJECT_ROOT . "/pages/modules/layout_bottom.php"; ?>
</body>
</html>