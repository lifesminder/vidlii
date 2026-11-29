<?php
    namespace VidLii\Modules;

    /* The signed in user's friends page: a timeline of what friends did (default) or the list of friends (?list=friends).
       Returns [template, args] ("redirect" as the template means: go to args["to"]). */
    class Friends {
        protected $api, $user;

        private const PER_PAGE = 15;

        function __construct() {
            $this->api = new \VidLii\API();
            $this->user = $this->api->session()["user"];
        }

        public function signedIn(): bool {
            return ($this->user["id"] ?? -1) > 0;
        }

        private function rows(string $query, array $params = []): array {
            $result = $this->api->db($query, true, $params);
            return ($result["count"] ?? 0) > 0 ? array_values($result["data"]) : [];
        }

        public function show(array $get): array {
            $me = (string)$this->user["username"];
            $info = $this->api->db("SELECT friends, channel_comments, channel_views, displayname FROM users WHERE username = :u", false, ["u" => $me])["data"] ?? [];
            $total = (int)($info["friends"] ?? 0);
            $list = ($get["list"] ?? "") === "friends";
            $args = [
                "page_type" => "Community", "title" => "Friends", "list" => $list, "total" => $total,
                "me" => ["name" => $this->user["displayname"], "friends" => $total, "comments" => (int)($info["channel_comments"] ?? 0), "views" => (int)($info["channel_views"] ?? 0)],
                "inbox" => (new Inbox())->counts($me), "items" => [], "friends" => [],
            ];
            if ($total == 0) return ["nouveau/friends.html", $args];

            $join = "FROM users INNER JOIN friends ON friends.friend_1 = users.username OR friends.friend_2 = users.username WHERE (friends.friend_1 = :u OR friends.friend_2 = :u) AND friends.status = 1 AND users.username <> :u";
            if ($list) {
                $pages = max(1, (int)ceil($total / self::PER_PAGE));
                $current = min($pages, max(1, (int)($get["p"] ?? 1)));
                $rows = $this->rows("SELECT users.username, users.displayname, users.subscriptions, users.subscribers, users.video_views, users.friends, users.last_login $join ORDER BY users.displayname LIMIT ".(($current - 1) * self::PER_PAGE).", ".self::PER_PAGE, ["u" => $me]);
                $subscribed = array_column($this->rows("SELECT subscription FROM subscriptions WHERE subscriber = :u", ["u" => $me]), "subscription");
                $args["friends"] = array_map(fn($row) => $row + ["subscribed" => in_array($row["username"], $subscribed)], $rows);
                $args["pager"] = ["current" => $current, "pages" => $pages, "query" => "list=friends"];
                return ["nouveau/friends.html", $args];
            }

            $names = $this->rows("SELECT users.username, users.displayname $join", ["u" => $me]);
            $display = array_column($names, "displayname", "username");
            $params = []; $in = [];
            foreach (array_keys($display) as $i => $username) { $params["f$i"] = $username; $in[] = ":f$i"; }
            $in = implode(",", $in);
            $activity = $this->rows(
                "SELECT 'bulletin' AS type_name, by_user AS id, content AS content, date AS date, '' AS title, 'a' AS video_by, 'a' AS video_desc FROM bulletins WHERE by_user IN ($in)
                 UNION ALL SELECT 'comment', videos.url, video_comments.comment, video_comments.date_sent, videos.title, video_comments.by_user, videos.description FROM video_comments INNER JOIN videos ON videos.url = video_comments.url WHERE video_comments.by_user IN ($in)
                 UNION ALL SELECT 'favorite', videos.url, videos.description, video_favorites.date, videos.title, video_favorites.favorite_by, 'a' FROM video_favorites INNER JOIN videos ON videos.url = video_favorites.url WHERE video_favorites.favorite_by IN ($in)
                 UNION ALL SELECT 'friend', friend_1, friend_2, sent_on, '', 'a', 'a' FROM friends WHERE (friend_1 IN ($in) OR friend_2 IN ($in)) AND status = 1
                 ORDER BY date DESC LIMIT 25", $params);

            $others = [];
            foreach ($activity as $row) if ($row["type_name"] == "friend") { $others[] = $row["id"]; $others[] = $row["content"]; }
            foreach (array_unique(array_diff($others, array_keys($display))) as $i => $username) {
                $found = $this->api->db("SELECT displayname FROM users WHERE username = :u", false, ["u" => $username]);
                if (($found["count"] ?? 0) == 1) $display[$username] = $found["data"]["displayname"];
            }
            $clean = fn($text) => html_entity_decode((string)$text, ENT_QUOTES);
            $args["items"] = array_map(function($row) use($display, $clean) {
                $item = ["type" => $row["type_name"], "date" => $row["date"]];
                if ($row["type_name"] == "friend") return $item + ["name" => $display[$row["id"]] ?? $row["id"], "other" => $display[$row["content"]] ?? $row["content"]];
                if ($row["type_name"] == "bulletin") return $item + ["name" => $display[$row["id"]] ?? $row["id"], "content" => $clean($row["content"])];
                return $item + ["name" => $display[$row["video_by"]] ?? $row["video_by"], "url" => $row["id"], "title" => $clean($row["title"]),
                    "content" => $row["type_name"] == "comment" ? $clean($row["content"]) : "", "description" => mb_substr($clean($row["type_name"] == "comment" ? $row["video_desc"] : $row["content"]), 0, 100)];
            }, $activity);
            return ["nouveau/friends.html", $args];
        }
    }
