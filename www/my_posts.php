<?php
require_once 'auth.php';
$user = currentUser();

if (!$user) {
    header('Location: login.php');
    exit;
}

$error = '';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Posts - Factorio Schematics Community</title>
    <link rel="stylesheet" href="style.css">
</head>

<body>
    <?php require_once 'layout_top.php'; ?>

    <main class="main-content">
        <h1>My Posts</h1>
        <p>
            Viewing posts created by <?= htmlspecialchars($user['name']) ?> (@<?= htmlspecialchars($user['username']) ?>).
        </p>

        <?php
        $embedFeed = true;
        $forcedView = 'mine';
        $deleteRedirect = 'my_posts.php';
        require 'posts.php';
        ?>
    </main>

    <?php require_once 'layout_bottom.php'; ?>
</body>
</html>