<?php
require_once __DIR__ . "/../config.php";
require_once PROJECT_ROOT . "/helpers/auth.php";
require_once PROJECT_ROOT . "/classes/Post.php";

$user = currentUser();

if (!$user) {
    header("Location: " . BASE_URL . "/pages/login.php");
    exit;
}

$errors = [];
$post = new Post(["Users_username" => $user["username"]]);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $post->title = trim($_POST["title"] ?? "");
    $post->body  = trim($_POST["body"] ?? "");

    if ($post->title === "") {
        $errors[] = "Title is required";
    } elseif (mb_strlen($post->title) > 255) {
        $errors[] = "Title must be 255 characters or fewer";
    }

    if ($post->body === "") {
        $errors[] = "Post content is required";
    }

    if (empty($errors)) {
        try {
            $pdo = getDB();
            if ($post->save($pdo)) {
                header("Location: " . BASE_URL . "/index.php");
                exit;
            }
            $errors[] = "Failed to publish post. Please try again";
        } catch (PDOException $e) {
            $errors[] = "Failed to publish post. Please try again";
        }
    }
}

$title = $post->title;
$body  = $post->body;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Post - Factorio Schematics Community</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/style/style.css">
</head>

<body>
    <?php require_once PROJECT_ROOT . "/pages/modules/layout_top.php"; ?>

    <!-- Main Content -->
    <main class="main-content">
        <h1>Create Post</h1>
        <p>
            Posting as <strong><?= htmlspecialchars($user["name"]) ?></strong> (@<?= htmlspecialchars($user["username"]) ?>).
        </p>

        <?php if (!empty($errors)): ?>
            <div class="auth-errors">
                <?php foreach ($errors as $error): ?>
                    <p><?= htmlspecialchars($error) ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form method="post" action="<?= BASE_URL ?>/pages/add.php" class="auth-form post-form">
            <label for="title">Title</label>
            <input type="text" id="title" name="title" maxlength="255" value="<?= htmlspecialchars($title) ?>" required>

            <label for="body">Content</label>
            <textarea id="body" name="body" rows="8" required><?= htmlspecialchars($body) ?></textarea>

            <div class="page-actions">
                <button type="submit" class="action-btn add-btn">Publish Post</button>
                <a href="<?= BASE_URL ?>/index.php" class="action-btn">Cancel</a>
            </div>
        </form>
    </main>

    <?php require_once PROJECT_ROOT . "/pages/modules/layout_bottom.php"; ?>
</body>
</html>