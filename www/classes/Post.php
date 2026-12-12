<?php
class Post
{
    public ?int $postId = null;
    public string $title = "";
    public string $body = "";
    public ?string $creationTimestamp = null;
    public string $authorUsername = "";
    public ?string $authorName = null;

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
    }

    public static function findById(PDO $pdo, int $postId, ?string $onlyForUsername = null): ?self
    {
        $sql = "
            SELECT
                Posts.post_id,
                Posts.title,
                Posts.body,
                Posts.creation_timestamp,
                Posts.Users_username,
                Users.name AS author_name
            FROM Posts
            INNER JOIN Users ON Posts.Users_username = Users.username
            WHERE Posts.post_id = :post_id
        ";
        $params = [":post_id" => $postId];

        if ($onlyForUsername !== null) {
            $sql .= " AND Posts.Users_username = :username";
            $params[":username"] = $onlyForUsername;
        }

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
        return mb_substr($clean, 0, $maxLength) . "...";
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