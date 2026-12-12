<?php
require_once __DIR__ . "/../config.php";
require_once PROJECT_ROOT . "/helpers/auth.php";
require_once PROJECT_ROOT . "/classes/Post.php";

$user = currentUser();
$viewerUsername = $user["username"] ?? null;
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

    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        $action = $_POST["action"] ?? "";

        if ($action === "rate") {
            if (!$user) {
                if (!headers_sent()) {
                    header("Location: " . BASE_URL . "/pages/login.php");
                    exit;
                }
                return;
            }

            $postId = filter_input(INPUT_POST, "post_id", FILTER_VALIDATE_INT);
            $ratingRaw = filter_input(INPUT_POST, "rating", FILTER_VALIDATE_INT);
            $ratingValue = ($ratingRaw === 1 || $ratingRaw === -1) ? $ratingRaw : null;

            if ($postId && $ratingValue !== null) {
                $targetPost = Post::findById($pdo, $postId, null, $user["username"]);
                if ($targetPost && $targetPost->toggleRating($pdo, $user["username"], $ratingValue)) {
                    if (!headers_sent()) {
                        header("Location: " . $redirectBase);
                        exit;
                    }
                } else {
                    $error = "Unable to record rating";
                }
            } else {
                $error = "Invalid post or rating value";
            }
        } elseif ($action === "delete") {
            if (!$user) {
                if (!headers_sent()) {
                    header("Location: " . BASE_URL . "/pages/login.php");
                    exit;
                }
                return;
            }

            $postId = filter_input(INPUT_POST, "post_id", FILTER_VALIDATE_INT);

            if ($postId) {
                $postToDelete = Post::findById($pdo, $postId, $user["username"], $user["username"]);
                if ($postToDelete && $postToDelete->delete($pdo)) {
                    if (!headers_sent()) {
                        header("Location: " . $redirectBase);
                        exit;
                    }
                } else {
                    $error = "Post not found or you do not have permission to delete it";
                }
            } else {
                $error = "Invalid post ID";
            }
        }
    }

    $whereClauses = [];
    $params = [
        ":viewer_username"       => $viewerUsername,
        ":viewer_username_match" => $viewerUsername,
    ];
    $sectionTitle = "Community Posts";
    $pageTitle = "All Posts";
    $pageSubtitle = "Explore the posts and creations shared by the community";

    if ($view === "mine") {
        $whereClauses[] = "Posts.Users_username = :current_user";
        $params[":current_user"] = $user["username"];
        $pageTitle = "My Posts";
        $sectionTitle = "Your Published Posts";
        $pageSubtitle = "Viewing posts created by " . $user["name"] . " (@" . $user["username"] . ")";
    } elseif ($author !== "") {
        $whereClauses[] = "Posts.Users_username = :author";
        $params[":author"] = $author;
        $pageTitle = "Posts by @" . $author;
        $sectionTitle = "Posts by @" . $author;
        $pageSubtitle = "Showing posts authored by @" . $author;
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
            Users.name AS author_name,
            SUM(CASE WHEN PostRatings.rating = 1 THEN 1 ELSE 0 END) AS upvotes,
            SUM(CASE WHEN PostRatings.rating = -1 THEN 1 ELSE 0 END) AS downvotes,
            MAX(CASE WHEN :viewer_username IS NOT NULL AND PostRatings.Users_username = :viewer_username_match THEN PostRatings.rating ELSE NULL END) AS user_rating
        FROM Posts
        INNER JOIN Users
            ON Posts.Users_username = Users.username
        LEFT JOIN PostRatings
            ON PostRatings.Posts_post_id = Posts.post_id
    ";

    if (!empty($whereClauses)) {
        $sql .= " WHERE " . implode(" AND ", $whereClauses);
    }

    $sql .= "
        GROUP BY
            Posts.post_id,
            Posts.title,
            Posts.body,
            Posts.creation_timestamp,
            Posts.Users_username,
            Users.name
        ORDER BY Posts.creation_timestamp {$sort}
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $posts = array_map(static fn(array $row): Post => new Post($row), $rows);
} catch (PDOException $e) {
    die("Database connection or query failed\n\n");
}
?>
<?php if (!$isEmbedded): ?>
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
                        $postId       = $post->postId;
                        $authorName   = htmlspecialchars($post->authorName ?? $post->authorUsername);
                        $authorHandle = htmlspecialchars($post->authorUsername);
                        $title        = htmlspecialchars($post->title);
                        $body         = $post->getFormattedBody();
                        $timestamp    = htmlspecialchars($post->creationTimestamp ?? "");
                        $initial      = htmlspecialchars($post->getInitial());
                        $isOwner      = $post->isOwnedBy($user);
                        $hasUpvoted   = $post->userRating === 1;
                        $hasDownvoted = $post->userRating === -1;
                    ?>
                    <article class="post-card" data-post-id="<?= $postId ?>">
                        <header class="post-card-header">
                            <div class="post-author-avatar" aria-hidden="true">
                                <?= $initial ?>
                            </div>
                            <div class="post-author-meta">
                                <span class="post-author-name"><?= $authorName ?></span>
                                <a class="post-author-handle" href="<?= BASE_URL ?>/pages/posts.php?author=<?= urlencode($post->authorUsername) ?>">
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
                            <div class="post-ratings">
                                <span class="post-meta-id">#<?= $postId ?></span>

                                <?php if ($user): ?>
                                    <form method="post" action="<?= htmlspecialchars($redirectBase) ?>" class="inline-form">
                                        <input type="hidden" name="action" value="rate">
                                        <input type="hidden" name="post_id" value="<?= $postId ?>">
                                        <input type="hidden" name="rating" value="1">
                                        <button
                                            type="submit"
                                            class="post-action-btn vote-up-btn <?= $hasUpvoted ? 'is-active' : '' ?>"
                                            aria-pressed="<?= $hasUpvoted ? 'true' : 'false' ?>"
                                            title="Upvote"
                                        >
                                            ⬆ <?= $post->upvotes ?>
                                        </button>
                                    </form>

                                    <form method="post" action="<?= htmlspecialchars($redirectBase) ?>" class="inline-form">
                                        <input type="hidden" name="action" value="rate">
                                        <input type="hidden" name="post_id" value="<?= $postId ?>">
                                        <input type="hidden" name="rating" value="-1">
                                        <button
                                            type="submit"
                                            class="post-action-btn vote-down-btn <?= $hasDownvoted ? 'is-active' : '' ?>"
                                            aria-pressed="<?= $hasDownvoted ? 'true' : 'false' ?>"
                                            title="Downvote"
                                        >
                                            ⬇ <?= $post->downvotes ?>
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <a href="<?= BASE_URL ?>/pages/login.php" class="post-action-btn" title="Log in to vote">
                                        ⬆ <?= $post->upvotes ?>
                                    </a>
                                    <a href="<?= BASE_URL ?>/pages/login.php" class="post-action-btn" title="Log in to vote">
                                        ⬇ <?= $post->downvotes ?>
                                    </a>
                                <?php endif; ?>
                            </div>

                            <div class="post-actions">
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