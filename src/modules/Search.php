<?php
    namespace VidLii\Modules;

    /* Search results: videos (with the channel that matches the search exactly on top) and channels. Returns [template, args]. */
    class Search {
        protected $api, $user;

        private const PER_PAGE = 15;
        private const USER = "users.username, users.displayname, users.subscribers, users.video_views, users.channel_views, users.channel_description";

        function __construct() {
            $this->api = new \VidLii\API();
            $this->user = $this->api->session()["user"];
        }

        private function rows(string $query, array $params = []): array {
            $result = $this->api->db($query, true, $params);
            return ($result["count"] ?? 0) > 0 ? array_values($result["data"]) : [];
        }

        private function amount(string $query, array $params = []): int {
            return (int)($this->api->db($query, false, $params)["data"]["amount"] ?? 0);
        }

        private function cut(string $text, int $length): string {
            $text = html_entity_decode($text, ENT_QUOTES);
            return mb_strlen($text) > $length ? mb_substr($text, 0, $length)."..." : $text;
        }

        private function like(string $word): string {
            return "%".strtr($word, ["!" => "!!", "%" => "!%", "_" => "!_"])."%";
        }

        /* Hides what the signed in user blocked or is blocked by; $column is the username of the other side */
        private function notBlocked(string $column, array &$params): string {
            if (($this->user["id"] ?? -1) < 1) return "";
            $params["me"] = $this->user["username"];
            return " AND NOT EXISTS (SELECT 1 FROM users_block WHERE (users_block.blocker = :me AND users_block.blocked = $column) OR (users_block.blocked = :me AND users_block.blocker = $column))";
        }

        private function channels(string $term, int $page, array &$args): void {
            $params = ["q" => $this->like($term)];
            $where = "users.shadowbanned = 0 AND users.banned = 0 AND users.displayname LIKE :q ESCAPE '!'".$this->notBlocked("users.username", $params);
            $total = $this->amount("SELECT COUNT(users.username) AS amount FROM users WHERE $where", $params);
            $pages = max(1, (int)ceil($total / self::PER_PAGE)); $page = min($page, $pages);
            $args["total"] = $total; $args["pager"] = ["current" => $page, "pages" => $pages, "query" => "q=".urlencode($term)."&f=2"];
            $args["channels"] = array_map(fn($row) => $this->channel($row), $this->rows("SELECT ".self::USER." FROM users WHERE $where ORDER BY users.subscribers DESC LIMIT ".(($page - 1) * self::PER_PAGE).", ".self::PER_PAGE, $params));
        }

        private function channel(array $row): array {
            return ["name" => $row["displayname"], "description" => (string)$row["channel_description"] !== "" ? $this->cut((string)$row["channel_description"], 100) : "", "subscribers" => $row["subscribers"], "video_views" => $row["video_views"], "channel_views" => $row["channel_views"]];
        }

        /* The words of the search (operators dropped), each matched against title, description and tags */
        private function videos(string $term, int $page, bool $first, array &$args): void {
            $words = array_slice(array_values(array_filter(array_map(fn($w) => trim($w, "+-<>()~*\"@"), preg_split('/\s+/', $term)), fn($w) => mb_strlen($w) >= 2)), 0, 8) ?: [$term];
            $params = ["exact" => $term, "full" => $this->like($term), "week" => date("Y-m-d H:i:s", strtotime("monday this week"))];
            $matches = [];
            foreach ($words as $i => $word) {
                $params["w$i"] = $this->like($word);
                $matches[] = "videos.title LIKE :w$i ESCAPE '!' OR videos.description LIKE :w$i ESCAPE '!' OR videos.tags LIKE :w$i ESCAPE '!'";
            }
            $from = "FROM videos LEFT JOIN users ON videos.uploaded_by = users.username WHERE (videos.status = 2 OR videos.status IS NULL) AND videos.privacy = 0 AND (videos.banned_uploader = 0 OR videos.banned_uploader IS NULL) AND (videos.shadowbanned_uploader = 0 OR videos.shadowbanned_uploader IS NULL) AND (".implode(" OR ", $matches)." OR videos.uploaded_by = :exact OR users.displayname = :exact)".$this->notBlocked("videos.uploaded_by", $params);
            $total = $this->amount("SELECT COUNT(videos.url) AS amount $from", $params);
            $args["total"] = $total; $args["videos"] = [];
            if ($total == 0) return;

            $pages = max(1, (int)ceil($total / self::PER_PAGE)); $page = min($page, $pages);
            $args["pager"] = ["current" => $page, "pages" => $pages, "query" => "q=".urlencode($term).($args["filter"] == 1 ? "&f=1" : "")];
            $rows = $this->rows("SELECT videos.url, videos.title, videos.description, videos.uploaded_on, videos.displayviews, videos.length, videos.`1_star`, videos.`2_star`, videos.`3_star`, videos.`4_star`, videos.`5_star`, users.displayname $from ORDER BY (CASE WHEN videos.title LIKE :full ESCAPE '!' THEN 1 ELSE 0 END) + videos.views / 150.0 + videos.`5_star` / 50.0 + videos.watched / 7200.0 - videos.`1_star` + (CASE WHEN videos.uploaded_on >= :week THEN 1 ELSE 0 END) DESC, videos.uploaded_on DESC LIMIT ".(($page - 1) * self::PER_PAGE).", ".self::PER_PAGE, $params);
            $args["videos"] = array_map(fn($row) => ["description" => $this->cut((string)$row["description"], 135), "title" => html_entity_decode((string)$row["title"], ENT_QUOTES)] + $row, $rows);

            if ($first && $page == 1) {
                $uparams = ["name" => $term]; $guard = $this->notBlocked("users.username", $uparams);
                $found = $this->rows("SELECT ".self::USER." FROM users WHERE users.displayname = :name AND users.shadowbanned = 0 AND users.banned = 0$guard", $uparams);
                if ($found) $args["user"] = $this->channel($found[0]);
            }
        }

        /** $get holds q (the search; search_query, the name of the masthead box, works too), f (1 = videos, 2 = channels, none = both) and p (page) */
        public function show(array $get = []): array {
            $term = trim((string)($get["q"] ?? $get["search_query"] ?? ""));
            $filter = in_array((string)($get["f"] ?? ""), ["1", "2"], true) ? (int)$get["f"] : 0;
            $args = ["term" => $term, "filter" => $filter, "page_type" => $filter == 2 ? "Channels" : "Videos", "videos" => [], "channels" => [], "user" => null, "total" => 0, "pager" => ["current" => 1, "pages" => 1, "query" => ""], "message" => "", "messageColor" => "red"];
            if (mb_strlen($term) < 2) {
                $args["message"] = "You must enter a valid search term!";
                return ["nouveau/results.html", $args];
            }

            $page = max(1, (int)($get["p"] ?? 1));
            if ($filter != 2) {
                $this->videos($term, $page, $filter == 0, $args);
                if ($args["total"] == 0) {
                    /* nothing to watch for this search: the channels are shown instead (like before) */
                    $args["filter"] = $filter = 2; $args["page_type"] = "Channels";
                    $args["user"] = null;
                }
            }
            if ($filter == 2) $this->channels($term, $page, $args);
            return ["nouveau/results.html", $args];
        }
    }
