<?php
    namespace VidLii\Modules;

    /* The watch page: video, player, comments, responses, playlist and related videos. Returns [template, args]. */
    class Watch {
        protected $api, $user;

        private const PER_PAGE = 15;
        private const MAX_PAGES = 100;
        private const VISIBLE = "(videos.status = 2 OR videos.status IS NULL) AND (videos.privacy = 0 OR videos.privacy IS NULL) AND (videos.banned_uploader = 0 OR videos.banned_uploader IS NULL)";

        function __construct() {
            $this->api = new \VidLii\API();
            $this->user = $this->api->session()["user"];
        }

        private function signedIn(): bool { return ($this->user["id"] ?? -1) > 0; }

        private function rows(string $query, array $params = []): array {
            $result = $this->api->db($query, true, $params);
            return ($result["count"] ?? 0) > 0 ? array_values($result["data"]) : [];
        }

        private function row(string $query, array $params = []): ?array {
            $result = $this->api->db($query, false, $params);
            return ($result["count"] ?? 0) == 1 ? $result["data"] : null;
        }

        private function amount(string $query, array $params = []): int {
            return (int)($this->api->db($query, false, $params)["data"]["amount"] ?? 0);
        }

        /* Text as stored (it may already be escaped) as plain text */
        private function plain($text): string {
            return html_entity_decode((string)$text, ENT_QUOTES);
        }

        /* Description (links) or comment ($comment: [b] [i] [u], #tags, @mentions, 1:23 times) as HTML: always escaped first */
        private function rich(string $text, bool $comment = false): string {
            $text = nl2br(htmlspecialchars($this->plain($text), ENT_QUOTES));
            if (!$comment) return preg_replace('!(((f|ht)tp(s)?://)[-a-zA-Z()0-9@:%_+.~#?&;//=]+)!i', '<a href="$1" rel="nofollow">$1</a>', $text);
            $text = preg_replace_callback('/\b((\d+:){1,2}+\d+)\b/', function($time) {
                $seconds = 0;
                foreach (array_reverse(explode(":", $time[1])) as $i => $part) $seconds += (int)$part * pow(60, $i);
                return "<a href=\"#t=$seconds\" onclick=\"$(window).trigger('hashchange')\">$time[1]</a>";
            }, $text);
            $text = preg_replace('/(?<!\S)@([\p{L}\p{N}_]+(?:[.\-][\p{L}\p{N}_]+)*)/u', '<a href="/@$1">@$1</a>', $text);
            $text = preg_replace('/(?<!\S)#([0-9a-zA-Z]+)/', '<a href="/results?q=$1">#$1</a>', $text);
            return preg_replace(['~\[b\](.*?)\[/b\]~s', '~\[i\](.*?)\[/i\]~s', '~\[u\](.*?)\[/u\]~s'], ['<b>$1</b>', '<i>$1</i>', '<span style="text-decoration:underline;">$1</span>'], $text);
        }

        /* The listing shape of a video for the side columns */
        private function listed(array $video): array {
            $video["title"] = $this->plain($video["title"]);
            $video["length"] = $this->time((int)$video["length"]);
            $video["views"] = (int)$video["displayviews"];
            return $video;
        }

        private function time(int $seconds): string {
            $hours = intdiv($seconds, 3600); $minutes = intdiv($seconds % 3600, 60); $seconds %= 60;
            return $hours > 0 ? sprintf("%d:%02d:%02d", $hours, $minutes, $seconds) : sprintf("%d:%02d", $minutes, $seconds);
        }

        /* Hides what the signed in user blocked or is blocked by; $column is the username of the other side */
        private function notBlocked(string $column, array &$params): string {
            if (!$this->signedIn()) return "";
            $params["me"] = $this->user["username"];
            return " AND NOT EXISTS (SELECT 1 FROM users_block WHERE (users_block.blocker = :me AND users_block.blocked = $column) OR (users_block.blocked = :me AND users_block.blocker = $column))";
        }

        /* Votes of the viewer on a comment: 1, -1 or 0 */
        private function vote(array $comment): int {
            if (!$this->signedIn() || empty($comment["raters"])) return 0;
            if (strpos($comment["raters"], $this->user["username"]."+") !== false) return 1;
            return strpos($comment["raters"], $this->user["username"]."-") !== false ? -1 : 0;
        }

        private function comment(array $row, string $uploader): array {
            return [
                "id" => $row["id"], "by" => $row["by_user"], "name" => $row["displayname"], "date" => $row["date_sent"],
                "rating" => (int)$row["rating"], "vote" => $this->vote($row), "html" => $this->rich($row["comment"], true),
                "op" => $row["by_user"] === $uploader, "official" => $row["by_user"] === "VidLii",
                "replies" => [], "more" => 0,
            ];
        }

        private function replies(array $parent, string $uploader, array &$comment): void {
            $replies = $this->rows("SELECT video_comments.*, users.displayname FROM video_comments INNER JOIN users ON video_comments.by_user = users.username WHERE video_comments.reply_to = :id ORDER BY video_comments.date_sent DESC LIMIT 2", ["id" => $parent["id"]]);
            if (count($replies) == 2) $comment["more"] = $this->amount("SELECT COUNT(*) AS amount FROM video_comments WHERE reply_to = :id", ["id" => $parent["id"]]);
            $comment["replies"] = array_map(fn($reply) => $this->comment($reply, $uploader), array_reverse($replies));
        }

        /**
         * $get is the query string and $cookie the cookies. Returns [template, args]:
         * "redirect" (args: to, notice, colour) when the video cannot be watched, otherwise "nouveau/watch.html".
         */
        public function show(array $get, array $cookie): array {
            if (($this->row("SELECT value FROM settings WHERE name = 'videos'")["value"] ?? 1) == 0) return ["redirect", ["to" => "/", "notice" => "The video page has been temporarily disabled!"]];

            $url = (string)($get["v"] ?? "");
            $video = $this->row("SELECT videos.* FROM videos INNER JOIN users ON users.username = videos.uploaded_by WHERE videos.url = :u AND users.banned = 0", ["u" => $url]);
            if (!$video) return ["redirect", ["to" => "/", "notice" => "This video doesn't exist!"]];

            $uploader = $this->row("SELECT username, avatar, subscribers, partner, adsense, displayname, shadowbanned, channel_title FROM users WHERE username = :u", ["u" => $video["uploaded_by"]]);
            $owner = $this->signedIn() && $this->user["username"] === $video["uploaded_by"];
            $staff = !empty($this->user["is_admin"]) || !empty($this->user["is_mod"]);
            if ((int)$video["privacy"] == 2 && !$owner) return ["redirect", ["to" => "/videos", "notice" => "You cannot watch this private video!"]];

            // Watch history (guests have one too) and the quicklist button
            $lists = new \VidLii\API\Library($_SERVER["DOCUMENT_ROOT"]);
            if ((int)$video["status"] == 2 && ($_SERVER["REQUEST_METHOD"] ?? "GET") == "GET") $lists->record($url);

            $page = isset($get["p"]) && (int)$get["p"] >= 1 && (int)$get["p"] <= self::MAX_PAGES ? (int)$get["p"] : 1;
            $stars = [(int)$video["1_star"], (int)$video["2_star"], (int)$video["3_star"], (int)$video["4_star"], (int)$video["5_star"]];
            $ratings = array_sum($stars);
            $average = $ratings > 0 ? ($stars[0] + $stars[1] * 2 + $stars[2] * 3 + $stars[3] * 4 + $stars[4] * 5) / $ratings : 0;
            $title = $this->plain($video["title"]); $description = $this->plain($video["description"]);

            // Ads are off for videos with banned words
            $ads = $video["show_ads"];
            foreach (["pussy", "porno", "dick", "penis", "porn", "nigger", "sexy", "striptease", "fuck", "sex", "vagina", "tits", "naked", "bitch"] as $word) {
                if (stripos($title, $word) !== false || stripos($description, $word) !== false || stripos((string)$video["tags"], $word) !== false) $ads = false;
            }

            // Who the viewer is to the video and its uploader
            $blocked = ["has" => false, "is" => false]; $friends = false; $favorited = false; $rated = false; $subscribed = false; $playlists = [];
            if ($this->signedIn()) {
                $me = ["me" => $this->user["username"], "up" => $video["uploaded_by"]];
                $block = $this->row("SELECT blocker FROM users_block WHERE (blocker = :me AND blocked = :up) OR (blocker = :up AND blocked = :me)", $me);
                if ($block) { $blocked["has"] = $block["blocker"] === $this->user["username"]; $blocked["is"] = !$blocked["has"]; }
                $friends = (int)$video["s_comments"] == 2 && $this->amount("SELECT COUNT(*) AS amount FROM friends WHERE ((friend_1 = :me AND friend_2 = :up) OR (friend_1 = :up AND friend_2 = :me)) AND status = 1", $me) > 0;
                $favorited = $this->amount("SELECT COUNT(*) AS amount FROM video_favorites WHERE url = :u AND favorite_by = :me", ["u" => $url, "me" => $this->user["username"]]) > 0;
                $stars_given = $this->row("SELECT stars FROM video_ratings WHERE url = :u AND user_rated = :me", ["u" => $url, "me" => $this->user["username"]]);
                $rated = $stars_given ? (float)$stars_given["stars"] : false;
                $subscribed = $this->amount("SELECT COUNT(*) AS amount FROM subscriptions WHERE subscriber = :me AND subscription = :up", $me) > 0;
                $playlists = $this->rows("SELECT purl, title FROM playlists WHERE created_by = :me ORDER BY created_on DESC LIMIT 25", ["me" => $this->user["username"]]);
                $activated = (int)($this->row("SELECT activated FROM users WHERE id = :id", ["id" => $this->user["id"]])["activated"] ?? 0) == 1;
            }

            // Comments
            $total = (int)$video["comments"];
            $comments = []; $top = [];
            if ($total > 0) {
                foreach ($this->rows("SELECT video_comments.*, users.displayname FROM video_comments INNER JOIN users ON video_comments.by_user = users.username WHERE video_comments.url = :u AND video_comments.reply_to = 0 ORDER BY video_comments.date_sent DESC LIMIT ".self::PER_PAGE." OFFSET ".(($page - 1) * self::PER_PAGE), ["u" => $url]) as $row) {
                    $comment = $this->comment($row, $video["uploaded_by"]);
                    if ($row["has_replies"]) $this->replies($row, $video["uploaded_by"], $comment);
                    $comments[] = $comment;
                }
                if ($total > 3 && $page == 1) {
                    $top = array_map(fn($row) => $this->comment($row, $video["uploaded_by"]), $this->rows("SELECT video_comments.*, users.displayname FROM video_comments INNER JOIN users ON video_comments.by_user = users.username WHERE video_comments.url = :u AND video_comments.rating > 2 ORDER BY video_comments.rating DESC LIMIT 2", ["u" => $url]));
                }
            }
            $canComment = $this->signedIn() && ($activated ?? false) && !$blocked["has"] && !$blocked["is"] && ((int)$video["s_comments"] == 1 || ((int)$video["s_comments"] == 2 && $friends) || $owner);

            // Responses
            $responses = (int)$video["responses"] > 0 ? array_map(function($row) { $row["title"] = $this->plain($row["title"]); $row["length"] = $this->time((int)$row["length"]); return $row; }, $this->rows("SELECT video_responses.url_response, videos.length, videos.title FROM video_responses INNER JOIN videos ON video_responses.url_response = videos.url WHERE video_responses.url = :u AND video_responses.accepted = 1 ORDER BY video_responses.date DESC LIMIT 4", ["u" => $url])) : [];
            $response_to = $this->row("SELECT videos.url, videos.title FROM videos INNER JOIN video_responses ON video_responses.url = videos.url WHERE video_responses.url_response = :u AND DATE(videos.uploaded_on) <= DATE(:d) LIMIT 1", ["u" => $url, "d" => $video["uploaded_on"]]);
            if ($response_to) $response_to["title"] = $this->plain($response_to["title"]);

            // Related videos: those that share words with the title and description
            $related = [];
            if ((int)$video["s_related"] == 1) {
                $words = array_slice(array_values(array_unique(array_filter(preg_split('/[^\pL\pN]+/u', mb_strtolower($title." ".$description)), fn($word) => mb_strlen($word) >= 3))), 0, 8);
                if ($words) {
                    $params = ["u" => $url]; $score = [];
                    foreach ($words as $i => $word) {
                        $params["w$i"] = "%".strtr($word, ["!" => "!!", "%" => "!%", "_" => "!_"])."%";
                        $score[] = "(CASE WHEN LOWER(videos.title) LIKE :w$i ESCAPE '!' THEN 3 ELSE 0 END + CASE WHEN LOWER(videos.description) LIKE :w$i ESCAPE '!' THEN 1 ELSE 0 END)";
                    }
                    $sum = implode(" + ", $score);
                    $related = array_map([$this, "listed"], $this->rows("SELECT videos.url, videos.title, videos.length, videos.displayviews, videos.`1_star`, videos.`2_star`, videos.`3_star`, videos.`4_star`, videos.`5_star` FROM videos WHERE ".self::VISIBLE." AND (videos.shadowbanned_uploader = 0 OR videos.shadowbanned_uploader IS NULL) AND videos.url <> :u AND videos.s_related = 1 AND ($sum) > 0".$this->notBlocked("videos.uploaded_by", $params)." ORDER BY ($sum) * (CASE WHEN videos.views >= 40 THEN 2.0 WHEN videos.views >= 20 THEN videos.views / 20.0 ELSE 1.0 END) DESC LIMIT 13", $params));
                }
            }
            $params = ["u" => $url, "up" => $video["uploaded_by"]];
            $others = array_map([$this, "listed"], $this->rows("SELECT videos.url, videos.title, videos.length, videos.displayviews, videos.`1_star`, videos.`2_star`, videos.`3_star`, videos.`4_star`, videos.`5_star` FROM videos WHERE ".self::VISIBLE." AND videos.uploaded_by = :up AND videos.url <> :u ORDER BY videos.uploaded_on DESC LIMIT 20", $params));

            // Playlist the viewer is going through
            $playlist = null;
            if (isset($get["pl"]) && strlen((string)$get["pl"]) == 11) {
                $items = $this->rows("SELECT playlists.purl, playlists.title AS ptitle, playlists.created_by, videos.url, videos.title, videos.uploaded_by, videos.uploaded_on FROM playlists INNER JOIN playlists_videos ON playlists.purl = playlists_videos.purl LEFT JOIN videos ON playlists_videos.url = videos.url WHERE playlists.purl = :p ORDER BY playlists_videos.position ASC", ["p" => $get["pl"]]);
                if (count($items) > 1) {
                    $at = array_search($url, array_column($items, "url"));
                    if ($at === false) return ["redirect", ["to" => "/watch?v=$url"]];
                    foreach ($items as &$item) $item["title"] = $this->plain($item["title"]);
                    unset($item);
                    $playlist = ["id" => $get["pl"], "purl" => $items[0]["purl"], "title" => $this->plain($items[0]["ptitle"]), "by" => $items[0]["created_by"], "videos" => $items, "next" => $items[$at + 1]["url"] ?? null, "first" => $at == 0];
                }
            }

            // Player
            $player = isset($cookie["player"]) ? (int)$cookie["player"] : 2;
            if ($player < 0 || $player > 3) $player = 2;
            $settings = isset($cookie["cp2"]) ? explode(",", $cookie["cp2"]) : [1, 0];
            $autoplay = $page > 1 ? 0 : (int)($settings[0] ?? 1);
            $size = (int)($settings[1] ?? 0);
            $categories = (new \VidLii\VidLii())->categories();
            $banner = (int)$uploader["partner"] == 1 && is_file(dirname(__DIR__, 2)."/usfi/wbner/".basename($video["uploaded_by"]).".png");
            $tags = array_values(array_filter(array_map("trim", explode(",", $this->plain($video["tags"])))));

            return ["nouveau/watch.html", [
                "page_type" => "Videos", "title" => $title,
                "video" => $video + ["title_plain" => $title, "description_html" => $description != "" ? $this->rich($description) : "", "tags_list" => $tags,
                    "uploaded_date" => date("M d, Y", strtotime(\VidLii\VidLii::datetime($video["uploaded_on"]))), "stars" => $ratings, "average" => $average],
                "player_video" => ["url" => $video["url"], "length" => $video["length"], "status" => $video["status"]] + ($autoplay == 1 ? ["autoplay" => 1] : []),
                "status" => (int)$video["status"], "player_type" => $player == 1 ? "jw" : null,
                "player_size" => $size, "category" => $categories[(int)$video["category"]] ?? "",
                "uploader" => $uploader, "banner" => $banner, "owner" => $owner, "staff" => $staff, "admin" => !empty($this->user["is_admin"]),
                "mod_only" => !empty($this->user["is_mod"]) && !$owner, "unlisted" => (int)$video["privacy"] == 1,
                "ads" => $ads, "signed_in" => $this->signedIn(), "can_comment" => $canComment, "activated" => $activated ?? false,
                "blocked" => $blocked, "friends" => $friends, "favorited" => $favorited, "rated" => $rated, "subscribed" => $subscribed, "playlists" => $playlists,
                "comments" => $comments, "top_comments" => $top, "responses" => $responses, "response_to" => $response_to,
                "related" => $related, "others" => $others, "playlist" => $playlist,
                "pager" => ["current" => $page, "pages" => min(self::MAX_PAGES, max(1, (int)ceil($total / self::PER_PAGE))), "query" => "v=$url".($playlist ? "&pl=".$playlist["id"] : "")],
                "hd" => ($get["hd"] ?? "") == "1", "advert_down" => ($cookie["advPlace"] ?? "") == "down",
                "message" => (int)$video["privacy"] == 1 ? "This is an unlisted video!" : null, "messageColor" => "red",
                "embed" => '<iframe allowfullscreen src="/embed?v='.$url.'&a=0" frameborder="0" width="640" height="360"></iframe>',
                "noscript_src" => "/usfi/v/".str_replace("..", ".", $url).((($get["hd"] ?? "") == "1" && $video["hd"] == 1) ? ".720.mp4" : ".mp4"),
            ]];
        }
    }
