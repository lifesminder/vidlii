<?php
    namespace VidLii\Modules;

    /* The signed in user's library: uploaded videos, favorites, subscriptions' videos and playlists. Every method returns [template, args] ("redirect" as the template means: go to args["to"]). */
    class Library {
        protected $api, $user;

        private const VIDEO = "v.url, v.title, v.description, v.tags, v.uploaded_on, v.length, v.displayviews AS views, v.comments, v.status, v.privacy, (v.`1_star` + v.`2_star` + v.`3_star` + v.`4_star` + v.`5_star`) AS ratings";

        function __construct() {
            $this->api = new \VidLii\API();
            $this->user = $this->api->session()["user"];
        }

        public function signedIn(): bool {
            return ($this->user["id"] ?? -1) > 0;
        }

        private function username(): string {
            return (string)$this->api->db("SELECT username FROM users WHERE id = :id", false, ["id" => (int)$this->user["id"]])["data"]["username"];
        }

        /* Arguments for the frame (crumb, menu) plus the pager of the current list */
        private function frame(string $page, string $title, int $total = 0, int $perPage = 10, array $get = [], string $query = ""): array {
            $pages = max(1, (int)ceil($total / $perPage));
            return ["page" => $page, "library_title" => $title, "total" => $total, "pager" => ["current" => min($pages, max(1, (int)($get["p"] ?? 1))), "pages" => $pages, "query" => $query], "message" => "", "messageColor" => "red"];
        }

        private function limit(array $pager, int $perPage): string {
            return " LIMIT ".(($pager["current"] - 1) * $perPage).", $perPage";
        }

        private function amount(string $query, array $params): int {
            return (int)($this->api->db($query, false, $params)["data"]["amount"] ?? 0);
        }

        /** Uploaded videos */
        public function videos(array $get = []): array {
            $me = $this->username();
            $args = $this->frame("videos", "My Videos", $this->amount("SELECT count(*) AS amount FROM videos WHERE uploaded_by = :u", ["u" => $me]), 10, $get);
            $rows = $this->api->db("SELECT ".self::VIDEO.", (SELECT queue FROM converting WHERE converting.url = v.url) AS queue FROM videos v WHERE v.uploaded_by = :u ORDER BY v.uploaded_on DESC".$this->limit($args["pager"], 10), true, ["u" => $me]);
            return ["nouveau/account/my_videos.html", $args + ["videos" => $rows["data"] ?? []]];
        }

        /** Favorites */
        public function favorites(array $get = []): array {
            $me = $this->username();
            $args = $this->frame("favorites", "My Favorites", $this->amount("SELECT count(*) AS amount FROM video_favorites f INNER JOIN videos v ON v.url = f.url WHERE f.favorite_by = :u", ["u" => $me]), 10, $get);
            $rows = $this->api->db("SELECT ".self::VIDEO." FROM video_favorites f INNER JOIN videos v ON v.url = f.url WHERE f.favorite_by = :u ORDER BY f.date DESC".$this->limit($args["pager"], 10), true, ["u" => $me]);
            return ["nouveau/account/my_favorites.html", $args + ["videos" => $rows["data"] ?? []]];
        }

        /** New videos of the channels the user subscribed to (all of them, or the one in ?c=) */
        public function subscriptions(array $get = []): array {
            $me = $this->username();
            $channels = $this->api->db("SELECT s.subscription, u.displayname FROM subscriptions s INNER JOIN users u ON u.username = s.subscription WHERE s.subscriber = :u ORDER BY u.displayname ASC", true, ["u" => $me])["data"] ?? [];

            $selected = null; $params = ["u" => $me];
            foreach ($channels as $channel) if (isset($get["c"]) && $channel["displayname"] == $get["c"]) $selected = $channel;
            if (isset($get["c"]) && !$selected) return ["redirect", ["to" => "/my_videos"]];
            if ($selected) $params["c"] = $selected["subscription"];

            $from = "FROM videos v INNER JOIN subscriptions s ON s.subscription = v.uploaded_by INNER JOIN users u ON u.username = v.uploaded_by WHERE s.subscriber = :u AND v.status = 2 AND v.privacy = 0 AND v.banned_uploader = 0 AND v.shadowbanned_uploader = 0".($selected ? " AND s.subscription = :c" : "");
            $args = $this->frame("subscriptions", "My Subscriptions", min(160, $this->amount("SELECT count(*) AS amount $from", $params)), 16, $get, $selected ? "c=".rawurlencode($selected["displayname"]) : "");
            $rows = $this->api->db("SELECT ".self::VIDEO.", u.displayname $from ORDER BY v.uploaded_on DESC".$this->limit($args["pager"], 16), true, $params);
            return ["nouveau/account/my_subscriptions.html", $args + ["videos" => $rows["data"] ?? [], "channels" => $channels, "selected" => $selected]];
        }

        private function lists(): \VidLii\API\Library {
            return new \VidLii\API\Library($_SERVER["DOCUMENT_ROOT"]);
        }

        /** Quicklist, for members and guests alike. POST: remove (video), clear, move ("up:VIDEO", "down:VIDEO", "top:VIDEO") */
        public function quicklist(array $post = []): array {
            $lists = $this->lists(); $answer = null;
            if (isset($post["clear"])) $answer = $lists->clearQuicklist();
            elseif (!empty($post["remove"])) $answer = $lists->removeFromQuicklist((string)$post["remove"]);
            elseif (!empty($post["move"]) && strpos((string)$post["move"], ":") !== false) { [$to, $video] = explode(":", (string)$post["move"], 2); $answer = $lists->moveInQuicklist($video, $to); }

            $videos = $lists->queue(self::VIDEO);
            $args = $this->frame("quicklist", "Quicklist", count($videos)) + ["videos" => $videos];
            if ($answer && ($answer["status"] ?? 1) < 0) $args["message"] = $answer["message"];
            return ["nouveau/account/my_quicklist.html", $args];
        }

        /** Watch history, for members and guests alike. POST: remove (video) or clear */
        public function history(array $get = [], array $post = []): array {
            $lists = $this->lists();
            if (isset($post["clear"])) $lists->clearHistory();
            elseif (!empty($post["remove"])) $lists->removeFromHistory((string)$post["remove"]);
            $args = $this->frame("history", "Watch History", $lists->watchedCount(), 20, $get);
            return ["nouveau/account/my_history.html", $args + ["videos" => $lists->watched(self::VIDEO, 20, ($args["pager"]["current"] - 1) * 20)]];
        }

        /** Playlists: the list, or one playlist when ?pl= is set; POST creates, renames and fills them */
        public function playlists(array $get = [], array $post = []): array {
            $me = $this->username();
            $message = ""; $colour = "red";

            if (isset($post["create_playlist"])) {
                $title = mb_substr(trim(strip_tags((string)($post["playlist_name"] ?? ""))), 0, 128);
                if ($title !== "") {
                    $purl = substr(str_shuffle(str_repeat("0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ", 3)), 0, 11);
                    $this->api->db("INSERT INTO playlists (purl, title, description, created_by, thumbnail, created_on) VALUES (:p, :t, '', :u, '', :d)", false, ["p" => $purl, "t" => $title, "u" => $me, "d" => date("Y-m-d H:i:s")]);
                    return ["redirect", ["to" => "/my_playlists?pl=$purl"]];
                }
                $message = "The playlist needs a name!";
            }

            if (!isset($get["pl"])) {
                $rows = $this->api->db("SELECT purl, title, created_on, thumbnail FROM playlists WHERE created_by = :u ORDER BY created_on DESC", true, ["u" => $me]);
                return ["nouveau/account/my_playlists.html", array_merge($this->frame("playlists", "My Playlists"), ["playlists" => $rows["data"] ?? [], "message" => $message])];
            }

            $playlist = $this->api->db("SELECT purl, title, created_on, thumbnail FROM playlists WHERE purl = :p AND created_by = :u", false, ["p" => $get["pl"], "u" => $me]);
            if ($playlist["count"] != 1) return ["redirect", ["to" => "/my_playlists"]];
            $playlist = $playlist["data"];

            if (isset($post["update_playlist"])) {
                $title = mb_substr(trim(strip_tags((string)($post["playlist_name"] ?? ""))), 0, 128);
                if ($title !== "") {
                    $this->api->db("UPDATE playlists SET title = :t WHERE purl = :p AND created_by = :u", false, ["t" => $title, "p" => $playlist["purl"], "u" => $me]);
                    $playlist["title"] = $title;
                }
            } elseif (isset($post["add_video"])) {
                parse_str((string)parse_url(trim((string)($post["video"] ?? "")), PHP_URL_QUERY), $query);
                $video = $this->api->db("SELECT url FROM videos WHERE url = :v AND status >= 1", false, ["v" => $query["v"] ?? ""]);
                if ($video["count"] != 1) $message = "This video doesn't exist!";
                elseif ($this->amount("SELECT count(*) AS amount FROM playlists_videos WHERE purl = :p AND url = :v", ["p" => $playlist["purl"], "v" => $video["data"]["url"]]) > 0) $message = "This video is already inside this playlist!";
                else {
                    $position = $this->amount("SELECT max(position) AS amount FROM playlists_videos WHERE purl = :p", ["p" => $playlist["purl"]]) + 1;
                    $this->api->db("INSERT INTO playlists_videos (url, purl, position) VALUES (:v, :p, :n)", false, ["v" => $video["data"]["url"], "p" => $playlist["purl"], "n" => $position]);
                    $this->api->db("UPDATE playlists SET thumbnail = :v WHERE purl = :p AND created_by = :u", false, ["v" => $video["data"]["url"], "p" => $playlist["purl"], "u" => $me]);
                    [$message, $colour] = ["You successfully added the video to this playlist!", "green"];
                }
            }

            $args = $this->frame("playlists", "My Playlists", $this->amount("SELECT count(*) AS amount FROM playlists_videos WHERE purl = :p", ["p" => $playlist["purl"]]), 10, $get, "pl=".rawurlencode($playlist["purl"]));
            $rows = $this->api->db("SELECT ".self::VIDEO.", pv.purl, pv.position FROM playlists_videos pv INNER JOIN videos v ON v.url = pv.url WHERE pv.purl = :p ORDER BY pv.position".$this->limit($args["pager"], 10), true, ["p" => $playlist["purl"]]);
            return ["nouveau/account/playlist_detail.html", array_merge($args, ["playlist" => $playlist, "videos" => $rows["data"] ?? [], "message" => $message, "messageColor" => $colour, "displayname" => $this->user["displayname"]])];
        }
    }
?>
