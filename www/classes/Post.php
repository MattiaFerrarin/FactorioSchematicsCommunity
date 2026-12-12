<?php
class Post
{
    public ?int $postId = null;
    public string $title = "";
    public string $body = "";
    public ?string $creationTimestamp = null;
    public string $authorUsername = "";
    public ?string $authorName = null;
    
    public int $upvotes = 0;
    public int $downvotes = 0;
    public ?int $userRating = null;

    public function __construct(array $row = [])
    {
        if (isset($row["post_id"]) && $row["post_id"] !== "") {
            $this->postId = (int) $row["post_id"];
        }
        if (isset($row["title"])) {
            $this->title = (string) $row["title"];
        }
        if (isset($row["body"])) {
            $this->body = (string) $row["body"];
        }
        if (isset($row["creation_timestamp"])) {
            $this->creationTimestamp = (string) $row["creation_timestamp"];
        }
        if (isset($row["Users_username"])) {
            $this->authorUsername = (string) $row["Users_username"];
        }
        if (isset($row["author_name"])) {
            $this->authorName = (string) $row["author_name"];
        }
        if (isset($row["upvotes"])) {
            $this->upvotes = (int) $row["upvotes"];
        }
        if (isset($row["downvotes"])) {
            $this->downvotes = (int) $row["downvotes"];
        }
        if (array_key_exists("user_rating", $row) && $row["user_rating"] !== null) {
            $this->userRating = (int) $row["user_rating"];
        }
    }

    public static function findById(PDO $pdo, int $postId, ?string $onlyForUsername = null, ?string $viewerUsername = null): ?self
    {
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
                MAX(CASE WHEN :viewer_username IS NOT NULL AND PostRatings.Users_username = :viewer_username THEN PostRatings.rating ELSE NULL END) AS user_rating
            FROM Posts
            INNER JOIN Users ON Posts.Users_username = Users.username
            LEFT JOIN PostRatings ON PostRatings.Posts_post_id = Posts.post_id
            WHERE Posts.post_id = :post_id
        ";
        $params = [
            ":post_id"         => $postId,
            ":viewer_username" => $viewerUsername,
        ];

        if ($onlyForUsername !== null) {
            $sql .= " AND Posts.Users_username = :username";
            $params[":username"] = $onlyForUsername;
        }

        $sql .= " GROUP BY Posts.post_id, Posts.title, Posts.body, Posts.creation_timestamp, Posts.Users_username, Users.name";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();

        return $row ? new self($row) : null;
    }

    public function isOwnedBy(?array $user): bool
    {
        if (!$user || empty($user["username"]) || $this->authorUsername === "") {
            return false;
        }
        return $this->authorUsername === $user["username"];
    }

    public function getInitial(): string
    {
        $source = $this->authorName ?: $this->authorUsername;
        if ($source === "") {
            return "?";
        }
        return strtoupper(mb_substr($source, 0, 1));
    }

    public function getFormattedBody(): string
    {
        return nl2br(htmlspecialchars($this->body, ENT_QUOTES, "UTF-8"));
    }

    public function getExcerpt(int $maxLength = 140): string
    {
        $clean = trim(preg_replace("/\s+/", " ", $this->body) ?? "");
        if (mb_strlen($clean) <= $maxLength) {
            return $clean;
        }
        return mb_substr($clean, 0, $maxLength) . "…";
    }

    public function toggleRating(PDO $pdo, string $username, int $value): bool
    {
        if ($this->postId === null || $username === "" || ($value !== 1 && $value !== -1)) {
            return false;
        }

        $pdo->beginTransaction();
        try {
            $selectStmt = $pdo->prepare("
                SELECT rating
                FROM PostRatings
                WHERE Posts_post_id = :post_id
                  AND Users_username = :username
                FOR UPDATE
            ");
            $selectStmt->execute([
                ":post_id"  => $this->postId,
                ":username" => $username,
            ]);
            $existing = $selectStmt->fetch();

            if ($existing !== false) {
                $currentRating = (int) $existing["rating"];
                if ($currentRating === $value) {
                    // Se il voto c'è già e viene ricliccato viene tolto
                    $deleteStmt = $pdo->prepare("
                        DELETE FROM PostRatings
                        WHERE Posts_post_id = :post_id
                          AND Users_username = :username
                    ");
                    $deleteStmt->execute([
                        ":post_id"  => $this->postId,
                        ":username" => $username,
                    ]);
                } else {
                    // Se il voto è opposto lo cambia
                    $updateStmt = $pdo->prepare("
                        UPDATE PostRatings
                        SET rating = :rating, updated_at = NOW()
                        WHERE Posts_post_id = :post_id
                          AND Users_username = :username
                    ");
                    $updateStmt->execute([
                        ":rating"   => $value,
                        ":post_id"  => $this->postId,
                        ":username" => $username,
                    ]);
                }
            } else {
                // Se non c'era nessun voto lo mette
                $insertStmt = $pdo->prepare("
                    INSERT INTO PostRatings (Posts_post_id, Users_username, rating, updated_at)
                    VALUES (:post_id, :username, :rating, NOW())
                    ON DUPLICATE KEY UPDATE rating = VALUES(rating), updated_at = NOW()
                ");
                $insertStmt->execute([
                    ":post_id"  => $this->postId,
                    ":username" => $username,
                    ":rating"   => $value,
                ]);
            }

            $pdo->commit();
            $this->refreshRatings($pdo, $username);
            return true;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public function refreshRatings(PDO $pdo, ?string $currentUsername = null): void
    {
        if ($this->postId === null) {
            return;
        }

        $countsStmt = $pdo->prepare("
            SELECT
                SUM(CASE WHEN rating = 1 THEN 1 ELSE 0 END) AS upvotes,
                SUM(CASE WHEN rating = -1 THEN 1 ELSE 0 END) AS downvotes
            FROM PostRatings
            WHERE Posts_post_id = :post_id
        ");
        $countsStmt->execute([":post_id" => $this->postId]);
        $counts = $countsStmt->fetch();

        $this->upvotes = $counts ? (int) $counts["upvotes"] : 0;
        $this->downvotes = $counts ? (int) $counts["downvotes"] : 0;

        if ($currentUsername !== null && $currentUsername !== "") {
            $userStmt = $pdo->prepare("
                SELECT rating
                FROM PostRatings
                WHERE Posts_post_id = :post_id
                  AND Users_username = :username
            ");
            $userStmt->execute([
                ":post_id"  => $this->postId,
                ":username" => $currentUsername,
            ]);
            $userRow = $userStmt->fetch();
            $this->userRating = $userRow ? (int) $userRow["rating"] : null;
        } else {
            $this->userRating = null;
        }
    }

    public function save(PDO $pdo): bool
    {
        if ($this->postId === null) {
            $stmt = $pdo->prepare("
                INSERT INTO Posts (creation_timestamp, title, body, Users_username)
                VALUES (NOW(), :title, :body, :username)
            ");
            $ok = $stmt->execute([
                ":title"    => $this->title,
                ":body"     => $this->body,
                ":username" => $this->authorUsername,
            ]);

            if ($ok) {
                $this->postId = (int) $pdo->lastInsertId();
            }
            return $ok;
        }

        $stmt = $pdo->prepare("
            UPDATE Posts
            SET title = :title, body = :body
            WHERE post_id = :post_id
              AND Users_username = :username
        ");
        $stmt->execute([
            ":title"    => $this->title,
            ":body"     => $this->body,
            ":post_id"  => $this->postId,
            ":username" => $this->authorUsername,
        ]);

        return $stmt->rowCount() > 0;
    }

    public function delete(PDO $pdo): bool
    {
        if ($this->postId === null || $this->authorUsername === "") {
            return false;
        }

        $stmt = $pdo->prepare("
            DELETE FROM Posts
            WHERE post_id = :post_id
              AND Users_username = :username
        ");
        $stmt->execute([
            ":post_id"  => $this->postId,
            ":username" => $this->authorUsername,
        ]);

        return $stmt->rowCount() > 0;
    }
}