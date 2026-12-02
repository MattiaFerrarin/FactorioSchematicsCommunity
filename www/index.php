<?php
require_once 'auth.php';
$user = currentUser();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Factorio Schematics Community</title>
    <link rel="stylesheet" href="style.css">
</head>

<body>
    <?php require_once 'layout_top.php'; ?>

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
        $deleteRedirect = 'index.php';
        require 'posts.php';
        ?>
    </main>

    <?php require_once 'layout_bottom.php'; ?>
</body>
</html>
