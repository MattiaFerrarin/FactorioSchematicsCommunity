<?php
require_once __DIR__ . "/../config.php";
require_once PROJECT_ROOT . "/helpers/auth.php";

$user = currentUser();
$isEmbedded = !empty($embedFeed);
$view = isset($forcedView) ? $forcedView : ($_GET["view"] ?? "all");
$author = trim($_GET["author"] ?? "");
$query = trim($_GET["q"] ?? "");
$sort = (($_GET["sort"] ?? "newest") === "oldest") ? "ASC" : "DESC";
$redirectBase = $deleteRedirect ?? ($view === "mine" ? "posts.php?view=mine" : BASE_URL . "/pages/posts.php");

if ($view === "mine" && !$user) {
    if (!headers_sent()) {
        header("Location: " . BASE_URL . "/pages/login.php");
        exit;
    }
    return;
}

$error = "";

try {
    $pdo = getDB();

    if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "delete") {
        if (!$user) {
            if (!headers_sent()) {
                header("Location: " . BASE_URL . "/pages/login.php");
                exit;
            }
            return;
        }

        $postId = filter_input(INPUT_POST, "post_id", FILTER_VALIDATE_INT);

        if ($postId) {
            $deleteStmt = $pdo->prepare("
                DELETE FROM Posts
                WHERE post_id = :post_id
                  AND Users_username = :username
            ");
            $deleteStmt->execute([
                ":post_id"  => $postId,
                ":username" => $user["username"],
            ]);

            if (!headers_sent()) {
                header("Location: " . $redirectBase);
                exit;
            }
        } else {
            $error = "Invalid post ID.";
        }
    }

    $whereClauses = [];
    $params = [];
    $sectionTitle = "Community Posts";
    $pageTitle = "All Posts";
    $pageSubtitle = "Explore the posts and creations shared by the community.";

    if ($view === "mine") {
        $whereClauses[] = "Posts.Users_username = :current_user";
        $params[":current_user"] = $user["username"];
        $pageTitle = "My Posts";
        $sectionTitle = "Your Published Posts";
        $pageSubtitle = "Viewing posts created by " . $user["name"] . " (@" . $user["username"] . ").";
    } elseif ($author !== "") {
        $whereClauses[] = "Posts.Users_username = :author";
        $params[":author"] = $author;
        $pageTitle = "Posts by @" . $author;
        $sectionTitle = "Posts by @" . $author;
        $pageSubtitle = "Showing posts authored by @" . $author . ".";
    }

    if ($query !== "") {
        $whereClauses[] = "(Posts.title LIKE :q_title OR Posts.body LIKE :q_body)";
        $escapedLike = "%" . str_replace(["\\", "%", "_"], ["\\\\", "\\%", "\\_"], $query) . "%";
        $params[":q_title"] = $escapedLike;
        $params[":q_body"]  = $escapedLike;
    }

    $sql = "
        SELECT
            Posts.post_id,
            Posts.title,
            Posts.body,
            Posts.creation_timestamp,
            Posts.Users_username,
            Users.name AS author_name
        FROM Posts
        INNER JOIN Users
            ON Posts.Users_username = Users.username
    ";

    if (!empty($whereClauses)) {
        $sql .= " WHERE " . implode(" AND ", $whereClauses);
    }

    $sql .= " ORDER BY Posts.creation_timestamp {$sort}";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $posts = $stmt->fetchAll();
} catch (PDOException $e) {
    die("Database connection or query failed\n\n");
}
?>
<?php if (!$isEmbedded): ?> <!-- If embedded doesn't create the page and other details which the main page has -->
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?> - Factorio Schematics Community</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/style/style.css">
</head>

<body>
    <?php require_once PROJECT_ROOT . "/pages/modules/layout_top.php"; ?>

    <main class="main-content">
        <h1><?= htmlspecialchars($pageTitle) ?></h1>
        <p><?= htmlspecialchars($pageSubtitle) ?></p>
<?php endif; ?>

        <?php if ($error !== ""): ?>
            <div class="auth-errors">
                <p><?= htmlspecialchars($error) ?></p>
            </div>
        <?php endif; ?>

        <div class="page-actions">
            <a href="<?= BASE_URL ?>/pages/add.php" class="action-btn add-btn">+ Create new Post</a>
            <?php if (!$isEmbedded): ?>
                <a href="<?= BASE_URL ?>/pages/posts.php" class="action-btn">All Posts</a>
                <?php if ($user): ?>
                    <a href="<?= BASE_URL ?>/pages/posts.php?view=mine" class="action-btn">My Posts</a>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <?php if (!$isEmbedded): ?>
            <form method="get" action="<?= BASE_URL ?>/pages/posts.php" class="filter-bar">
                <?php if ($view === "mine"): ?>
                    <input type="hidden" name="view" value="mine">
                <?php elseif ($author !== ""): ?>
                    <input type="hidden" name="author" value="<?= htmlspecialchars($author) ?>">
                <?php endif; ?>

                <input
                    type="search"
                    name="q"
                    value="<?= htmlspecialchars($query) ?>"
                    placeholder="Search title or content..."
                    aria-label="Search posts"
                >

                <select name="sort" aria-label="Sort order">
                    <option value="newest" <?= $sort === "DESC" ? "selected" : "" ?>>Newest first</option>
                    <option value="oldest" <?= $sort === "ASC" ? "selected" : "" ?>>Oldest first</option>
                </select>

                <button type="submit" class="action-btn">Apply</button>
                <a href="<?= $view === "mine" ? BASE_URL . "/pages/posts.php?view=mine" : BASE_URL . "/pages/posts.php" ?>" class="action-btn">Reset</a>
            </form>
        <?php endif; ?>

        <h2><?= htmlspecialchars($sectionTitle) ?></h2>

        <?php if (count($posts) > 0): ?>
            <div class="feed-list">
                <?php foreach ($posts as $post): ?>
                    <?php
                        $postId       = (int)$post["post_id"];
                        $authorName   = htmlspecialchars($post["author_name"]);
                        $authorHandle = htmlspecialchars($post["Users_username"]);
                        $title        = htmlspecialchars($post["title"]);
                        $body         = nl2br(htmlspecialchars($post["body"]));
                        $timestamp    = htmlspecialchars($post["creation_timestamp"]);
                        $initial      = strtoupper(mb_substr($post["author_name"], 0, 1));
                        $isOwner      = $user && ($post["Users_username"] === $user["username"]);
                    ?>
                    <article class="post-card" data-post-id="<?= $postId ?>">
                        <header class="post-card-header">
                            <div class="post-author-avatar" aria-hidden="true">
                                <?= htmlspecialchars($initial) ?>
                            </div>
                            <div class="post-author-meta">
                                <span class="post-author-name"><?= $authorName ?></span>
                                <a class="post-author-handle" href="<?= BASE_URL ?>/pages/posts.php?author=<?= urlencode($post["Users_username"]) ?>">
                                    @<?= $authorHandle ?>
                                </a>
                            </div>
                            <time class="post-timestamp" datetime="<?= $timestamp ?>">
                                <?= $timestamp ?>
                            </time>
                        </header>

                        <div class="post-card-body">
                            <h3 class="post-title"><?= $title ?></h3>
                            <div class="post-text"><?= $body ?></div>
                        </div>

                        <footer class="post-card-footer">
                            <span class="post-meta-id">#<?= $postId ?></span>

                            <div class="post-actions">
                                <!-- For future implementation
                                <a href="post.php?id= < ?= $postId ?> " class="post-action-btn">
                                    Comments
                                </a>
                                -->

                                <?php if ($isOwner): ?>
                                    <a href="<?= BASE_URL ?>/pages/edit.php?id=<?= $postId ?>" class="post-action-btn">
                                        Modify
                                    </a>
                                    <form method="post" action="<?= htmlspecialchars($redirectBase) ?>" class="inline-form" onsubmit="return confirm('Delete this post?');">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="post_id" value="<?= $postId ?>">
                                        <button type="submit" class="post-action-btn delete-btn">
                                            Delete
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </footer>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="empty-message">
                <?= $view === "mine" ? "You haven't published any posts yet." : "No posts have been published yet" ?>
            </p>
        <?php endif; ?>

<?php if (!$isEmbedded): ?>
    </main>

    <?php require_once PROJECT_ROOT . "/pages/modules/layout_bottom.php"; ?>
</body>
</html>
<?php endif; ?>