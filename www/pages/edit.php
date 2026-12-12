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
$postId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);
$title = "";
$body = "";

try {
    $pdo = getDB();

    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        $postId = filter_input(INPUT_POST, "post_id", FILTER_VALIDATE_INT);
        $title = trim($_POST["title"] ?? "");
        $body = trim($_POST["body"] ?? "");

        if (!$postId) {
            $errors[] = "Invalid post ID";
        }
        if ($title === "") {
            $errors[] = "Title is required";
        } elseif (mb_strlen($title) > 255) {
            $errors[] = "Title must be 255 characters or fewer";
        }
        if ($body === "") {
            $errors[] = "Post content is required";
        }

        if (empty($errors)) {
            $post = Post::findById($pdo, $postId, $user["username"]);
            if (!$post) {
                $errors[] = "Post not found or you do not have permission to edit it";
            } else {
                $post->title = $title;
                $post->body  = $body;
                $post->save($pdo);

                header("Location: " . BASE_URL . "/pages/my_posts.php");
                exit;
            }
        }
    } else {
        if (!$postId) {
            header("Location: " . BASE_URL . "/pages/my_posts.php");
            exit;
        }

        $post = Post::findById($pdo, $postId, $user["username"]);
        if (!$post) {
            header("Location: " . BASE_URL . "/pages/my_posts.php");
            exit;
        }

        $title = $post->title;
        $body  = $post->body;
    }
} catch (PDOException $e) {
    die("Database connection or query failed.\n\n");
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Post - Factorio Schematics Community</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/style/style.css">
</head>

<body>
    <?php require_once PROJECT_ROOT . "/pages/modules/layout_top.php"; ?>

    <!-- Main Content -->
    <main class="main-content">
        <h1>Edit Post #<?= htmlspecialchars((string)$postId) ?></h1>
        <p>
            Editing as <strong><?= htmlspecialchars($user["name"]) ?></strong> (@<?= htmlspecialchars($user["username"]) ?>).
        </p>

        <?php if (!empty($errors)): ?>
            <div class="auth-errors">
                <?php foreach ($errors as $error): ?>
                    <p><?= htmlspecialchars($error) ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form method="post" action="<?= BASE_URL ?>/pages/edit.php?id=<?= htmlspecialchars((string)$postId) ?>" class="auth-form post-form">
            <input type="hidden" name="post_id" value="<?= htmlspecialchars((string)$postId) ?>">

            <label for="title">Title</label>
            <input type="text" id="title" name="title" maxlength="255" value="<?= htmlspecialchars($title ?? "") ?>" required>

            <label for="body">Content</label>
            <textarea id="body" name="body" rows="8" required><?= htmlspecialchars($body ?? "") ?></textarea>

            <div class="page-actions">
                <button type="submit" class="action-btn add-btn">Save Changes</button>
                <a href="<?= BASE_URL ?>/pages/my_posts.php" class="action-btn">Cancel</a>
            </div>
        </form>
    </main>

    <?php require_once PROJECT_ROOT . "/pages/modules/layout_bottom.php"; ?>
</body>
</html>