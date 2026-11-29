<?php
    namespace VidLii\Modules;

    /* The signed in user's inbox: personal messages, comments, friend invites, video responses, sent messages and the form to send a message.
       Reading/deleting/accepting still goes through the existing /ajax endpoints. Returns [template, args] ("redirect" as the template means: go to args["to"]). */
    class Inbox {
        protected $api, $user, $profile;

        private const PER_PAGE = 25;
        private const TITLES = ["messages" => "Personal Messages", "comments" => "Comments", "invites" => "Friend Invitations", "responses" => "Video Responses", "sent" => "Sent Messages", "send" => "Send Message"];

        /* The comment inbox is a union of five kinds of rows; every select returns the same columns */
        private const COMMENT_SELECTS = [
            "comment" => "SELECT 'comment' AS type_name, video_comments.id AS id, videos.length AS length, video_comments.comment AS comment, video_comments.by_user AS by_user, video_comments.date_sent AS date_sent, video_comments.seen AS seen, videos.url AS url, videos.title AS title, videos.description AS description, users.displayname AS displayname, '2' AS under_type FROM video_comments INNER JOIN videos ON video_comments.url = videos.url INNER JOIN users ON users.username = video_comments.by_user WHERE videos.uploaded_by = :u AND video_comments.by_user <> :u AND video_comments.reply_to = 0 AND video_comments.seen <> 2",
            "mention_video" => "SELECT 'mention' AS type_name, mentions.video AS id, videos.length AS length, video_comments.comment AS comment, video_comments.by_user AS by_user, video_comments.date_sent AS date_sent, mentions.seen AS seen, videos.url AS url, videos.title AS title, videos.description AS description, users.displayname AS displayname, mentions.type AS under_type FROM mentions INNER JOIN video_comments ON video_comments.id = mentions.video INNER JOIN videos ON videos.url = video_comments.url INNER JOIN users ON users.username = video_comments.by_user WHERE mentions.username = :u AND mentions.seen <> 2",
            "mention_channel" => "SELECT 'mention' AS type_name, mentions.channel AS id, '' AS length, channel_comments.comment AS comment, channel_comments.by_user AS by_user, channel_comments.date AS date_sent, mentions.seen AS seen, '' AS url, channel_comments.on_channel AS title, '' AS description, users.displayname AS displayname, mentions.type AS under_type FROM mentions INNER JOIN channel_comments ON channel_comments.id = mentions.channel INNER JOIN users ON users.username = channel_comments.by_user WHERE mentions.username = :u AND mentions.seen <> 2",
            "reply" => "SELECT 'reply' AS type_name, replies.id AS id, videos.length AS length, video_comments.comment AS comment, video_comments.by_user AS by_user, video_comments.date_sent AS date_sent, replies.seen AS seen, videos.url AS url, videos.title AS title, videos.description AS description, users.displayname AS displayname, '' AS under_type FROM replies INNER JOIN video_comments ON video_comments.id = replies.id INNER JOIN videos ON videos.url = video_comments.url INNER JOIN users ON users.username = video_comments.by_user WHERE replies.for_user = :u AND replies.seen <> 2",
            "channel" => "SELECT 'channel' AS type_name, channel_comments.id AS id, '' AS length, channel_comments.comment AS comment, channel_comments.by_user AS by_user, channel_comments.date AS date_sent, channel_comments.seen AS seen, '' AS url, channel_comments.on_channel AS title, '' AS description, users.displayname AS displayname, '' AS under_type FROM channel_comments INNER JOIN users ON users.username = channel_comments.by_user WHERE channel_comments.on_channel = :u AND channel_comments.by_user <> :u AND channel_comments.seen <> 2"
        ];
        /* which selects each filter (?t=) uses: all, video comments, channel comments, mentions, replies */
        private const COMMENT_FILTERS = [0 => ["comment", "mention_video", "mention_channel", "reply", "channel"], 2 => ["comment"], 3 => ["channel"], 4 => ["mention_video", "mention_channel"], 5 => ["reply"]];

        function __construct() {
            $this->api = new \VidLii\API();
            $this->user = $this->api->session()["user"];
        }

        public function signedIn(): bool {
            return ($this->user["id"] ?? -1) > 0;
        }

        private function profile(): array {
            if ($this->profile === null) {
                $row = $this->api->db("SELECT username, displayname, activated FROM users WHERE id = :id", false, ["id" => (int)$this->user["id"]]);
                $this->profile = ($row["count"] ?? 0) == 1 ? $row["data"] : [];
            }
            return $this->profile;
        }

        private function token(): string {
            return hash_hmac("sha256", (string)($_COOKIE["session"] ?? ""), "account-form");
        }

        private function rows(string $query, array $params = []): array {
            $result = $this->api->db($query, true, $params);
            return ($result["count"] ?? 0) > 0 ? array_values($result["data"]) : [];
        }

        private function amount(string $query, array $params = []): int {
            return (int)($this->api->db($query, false, $params)["data"]["amount"] ?? 0);
        }

        private function date($value): string {
            return $value ? date("M d, Y", is_numeric($value) ? (int)$value : (int)strtotime((string)$value)) : "";
        }

        private function cut(string $text, int $length): string {
            return mb_strlen($text) > $length ? mb_substr($text, 0, $length)."..." : $text;
        }

        /* Pager of the current list (the same shape the library pages use) */
        private function pager(array $get, int $total, string $query): array {
            $pages = max(1, (int)ceil($total / self::PER_PAGE));
            return ["current" => min($pages, max(1, (int)($get["p"] ?? 1))), "pages" => $pages, "query" => $query];
        }

        private function limit(array $pager): string {
            return " LIMIT ".(($pager["current"] - 1) * self::PER_PAGE).", ".self::PER_PAGE;
        }

        /* Amounts shown next to the tabs */
        public function counts(string $me): array {
            $comments = implode(" UNION ALL ", array_map(fn($select) => $select, [
                "SELECT video_comments.id AS id FROM video_comments INNER JOIN videos ON video_comments.url = videos.url WHERE videos.uploaded_by = :u AND video_comments.by_user <> :u AND video_comments.reply_to = 0 AND video_comments.seen = 0",
                "SELECT mentions.type FROM mentions INNER JOIN video_comments ON video_comments.id = mentions.video INNER JOIN videos ON videos.url = video_comments.url WHERE mentions.username = :u AND mentions.seen = 0",
                "SELECT mentions.type FROM mentions INNER JOIN channel_comments ON channel_comments.id = mentions.channel WHERE mentions.username = :u AND mentions.seen = 0",
                "SELECT replies.id FROM replies INNER JOIN video_comments ON video_comments.id = replies.id INNER JOIN videos ON videos.url = video_comments.url WHERE replies.for_user = :u AND replies.seen = 0",
                "SELECT channel_comments.id FROM channel_comments WHERE channel_comments.on_channel = :u AND channel_comments.by_user <> :u AND channel_comments.seen = 0"
            ]));
            return [
                "messages" => $this->amount("SELECT count(id) AS amount FROM private_messages WHERE to_user = :u AND seen = 0", ["u" => $me]),
                "comments" => $this->amount("SELECT count(*) AS amount FROM ($comments) AS unseen", ["u" => $me]),
                "invites" => $this->amount("SELECT count(id) AS amount FROM friends WHERE (friend_1 = :u OR friend_2 = :u) AND status = 0 AND seen = 0 AND by_user <> :u", ["u" => $me]),
                "responses" => $this->amount("SELECT count(video_responses.id) AS amount FROM video_responses INNER JOIN videos ON video_responses.url_response = videos.url INNER JOIN users ON users.username = videos.uploaded_by WHERE video_responses.accepted = 0 AND video_responses.response_user = :u AND video_responses.seen = 0", ["u" => $me])
            ];
        }

        /* Escapes a text and wraps the searched words in <strong> (safe to print as it is) */
        private function highlight(string $text, string $word): string {
            $safe = htmlspecialchars($text, ENT_QUOTES);
            return $word === "" ? $safe : (string)preg_replace('/('.preg_quote(htmlspecialchars($word, ENT_QUOTES), "/").')/iu', '<strong>$1</strong>', $safe);
        }

        private function messages(string $me, array $get, array &$post, array &$args): void {
            $search = ""; $message = "";
            if (isset($post["search_inbox"])) {
                $term = trim((string)($post["search_input"] ?? ""));
                if (!hash_equals($this->token(), (string)($post["cst"] ?? ""))) $message = "Your session expired, please try again!";
                elseif (mb_strlen($term) < 4) $message = "Your search must be at least 4 characters long!";
                else $search = $term;
            }

            $where = "private_messages.to_user = :u"; $params = ["u" => $me];
            if ($search !== "") {
                $where .= " AND (private_messages.message LIKE :q ESCAPE '!' OR private_messages.subject LIKE :q ESCAPE '!')";
                $params["q"] = "%".strtr($search, ["!" => "!!", "%" => "!%", "_" => "!_"])."%";
            }
            $total = $this->amount("SELECT count(private_messages.id) AS amount FROM private_messages WHERE $where", $params);
            if ($search !== "" && $total == 0) {
                $message = "No messages could be found!"; $search = "";
                $where = "private_messages.to_user = :u"; $params = ["u" => $me];
                $total = $this->amount("SELECT count(private_messages.id) AS amount FROM private_messages WHERE $where", $params);
            }

            $pager = $this->pager($get, $total, "page=messages");
            $rows = $this->rows("SELECT private_messages.id, private_messages.from_user, private_messages.message, private_messages.subject, private_messages.date_sent, private_messages.seen, users.displayname FROM private_messages INNER JOIN users ON private_messages.from_user = users.username WHERE $where ORDER BY private_messages.date_sent DESC".$this->limit($pager), $params);
            $args["items"] = array_map(fn($row) => [
                "id" => $row["id"], "seen" => $row["seen"], "name" => $row["displayname"], "date" => $this->date($row["date_sent"]), "message" => $row["message"], "subject" => $row["subject"],
                "title_html" => $search !== "" ? $this->highlight($row["subject"] !== "" ? $row["subject"] : $this->cut($row["message"], 25), $search) : null,
                "message_html" => $search !== "" ? nl2br($this->highlight($row["message"], $search)) : null,
                "title" => $row["subject"] !== "" ? $row["subject"] : $this->cut($row["message"], 25)
            ], $rows);
            $args += ["pager" => $pager, "search" => $search];
            if ($message != "") [$args["message"], $args["messageColor"]] = [$message, "red"];
        }

        private function sent(string $me, array $get, array &$args): void {
            $pager = $this->pager($get, $this->amount("SELECT count(id) AS amount FROM private_messages WHERE from_user = :u", ["u" => $me]), "page=sent");
            $rows = $this->rows("SELECT private_messages.id, private_messages.message, private_messages.subject, private_messages.date_sent, private_messages.seen, users.displayname FROM private_messages INNER JOIN users ON private_messages.to_user = users.username WHERE private_messages.from_user = :u ORDER BY private_messages.date_sent DESC".$this->limit($pager), ["u" => $me]);
            $args["items"] = array_map(fn($row) => ["id" => $row["id"], "seen" => $row["seen"], "name" => $row["displayname"], "date" => $this->date($row["date_sent"]), "message" => $row["message"], "title" => $row["subject"] !== "" ? $row["subject"] : $this->cut($row["message"], 25)], $rows);
            $args["pager"] = $pager;
        }

        private function comments(string $me, array $get, array &$args): void {
            $filter = isset(self::COMMENT_FILTERS[(int)($get["t"] ?? 0)]) ? (int)($get["t"] ?? 0) : 0;
            $union = implode(" UNION ALL ", array_map(fn($key) => self::COMMENT_SELECTS[$key], self::COMMENT_FILTERS[$filter]));
            $pager = $this->pager($get, $this->amount("SELECT count(*) AS amount FROM ($union) AS comments", ["u" => $me]), "page=comments".($filter ? "&t=$filter" : ""));
            $rows = $this->rows("$union ORDER BY date_sent DESC".$this->limit($pager), ["u" => $me]);

            /* code is what the row is called by the scripts (c, mv, mcn, mrp, zz); the checkbox holds "<code>_<id>" */
            $args["items"] = array_map(function($row) use ($me) {
                $kind = $row["type_name"] == "mention" ? ((string)$row["under_type"] === "1" ? "mention_channel" : "mention_video") : $row["type_name"];
                $code = ["comment" => "c", "mention_video" => "mv", "mention_channel" => "mcn", "reply" => "mrp", "channel" => "zz"][$kind] ?? "c";
                return [
                    "kind" => $kind, "code" => $code, "id" => $row["id"], "seen" => $row["seen"], "name" => $row["displayname"], "date" => $this->date($row["date_sent"]), "comment" => $row["comment"],
                    "url" => $row["url"], "length" => $row["length"], "title" => $row["title"], "short_title" => $this->cut((string)$row["title"], 19), "description" => $this->cut((string)$row["description"], 200), "own" => $row["title"] === $me
                ];
            }, $rows);
            $args += ["pager" => $pager, "filter" => $filter];
        }

        private function invites(string $me, array $get, array &$args): void {
            $pager = $this->pager($get, $this->amount("SELECT count(by_user) AS amount FROM friends WHERE (friend_1 = :u OR friend_2 = :u) AND status = 0 AND by_user <> :u", ["u" => $me]), "page=invites");
            $rows = $this->rows("SELECT friends.seen, friends.id, users.username, users.displayname, friends.sent_on FROM users INNER JOIN friends ON friends.friend_1 = users.username OR friends.friend_2 = users.username WHERE (friends.friend_1 = :u OR friends.friend_2 = :u) AND friends.status = 0 AND users.username <> :u AND friends.by_user <> :u ORDER BY friends.sent_on DESC".$this->limit($pager), ["u" => $me]);
            $args["items"] = array_map(fn($row) => ["id" => $row["id"], "seen" => $row["seen"], "username" => $row["username"], "name" => $row["displayname"], "date" => $this->date($row["sent_on"])], $rows);
            $args["pager"] = $pager;
        }

        private function responses(string $me, array &$args): void {
            $rows = $this->rows("SELECT video_responses.id, video_responses.url AS response_to, videos.length, videos.url, video_responses.date AS sent_on, videos.title, videos.description, users.displayname, video_responses.seen, (SELECT title FROM videos AS target WHERE target.url = video_responses.url) AS target_title FROM video_responses INNER JOIN videos ON video_responses.url_response = videos.url INNER JOIN users ON users.username = videos.uploaded_by WHERE video_responses.accepted = 0 AND video_responses.response_user = :u ORDER BY video_responses.date DESC", ["u" => $me]);
            $args["items"] = array_map(fn($row) => [
                "id" => $row["id"], "seen" => $row["seen"], "name" => $row["displayname"], "date" => $this->date($row["sent_on"]), "url" => $row["url"], "length" => $row["length"], "title" => $row["title"], "description" => $this->cut((string)$row["description"], 200),
                "target_url" => $row["target_title"] !== null ? $row["response_to"] : "", "target_title" => $row["target_title"] !== null ? $this->cut((string)$row["target_title"], 40) : "Deleted Video"
            ], $rows);
        }

        /* Stores a private message; returns [message, colour] */
        private function deliver(string $me, array $post): array {
            if (!hash_equals($this->token(), (string)($post["cst"] ?? ""))) return ["Your session expired, please try again!", "red"];
            $to = trim((string)($post["to_user"] ?? "")); $subject = trim((string)($post["subject"] ?? "")); $text = trim((string)($post["message"] ?? ""));
            if (!preg_match('/^[A-Za-z0-9]{1,21}$/', $to) || $subject === "" || mb_strlen($subject) > 256 || $text === "" || mb_strlen($text) > 5000) return ["Please fill out every field correctly!", "red"];

            $target = $this->api->db("SELECT username, can_message FROM users WHERE displayname = :d", false, ["d" => $to]);
            if (($target["count"] ?? 0) != 1) return ["This user doesn't exist", "red"];
            if ($target["data"]["can_message"] != 1) return ["This user has disabled private messaging.", "red"];
            $recipient = $target["data"]["username"];
            if (($this->api->db("SELECT blocker FROM users_block WHERE (blocker = :a AND blocked = :b) OR (blocker = :b AND blocked = :a)", false, ["a" => $me, "b" => $recipient])["count"] ?? 0) > 0) return ["You cannot interact with this user!", "red"];
            if ($this->amount("SELECT count(*) AS amount FROM private_messages WHERE from_user = :u AND date_sent >= :since", ["u" => $me, "since" => date("Y-m-d H:i:s", time() - 600)]) >= 7) return ["You are sending messages too fast, please wait a few minutes!", "red"];

            $saved = $this->api->db("INSERT INTO private_messages (from_user, to_user, message, subject, date_sent) VALUES (:f, :t, :m, :s, :d)", false, ["f" => $me, "t" => $recipient, "m" => $text, "s" => $subject, "d" => date("Y-m-d H:i:s")]);
            return $saved["status"] >= 1 ? ["Message successfully sent!", "green"] : ["Something went wrong!", "red"];
        }

        /** $get holds page, p (page number), t (comment filter), to and s (recipient and subject of a new message); $cookie is read for messages left by the /ajax actions */
        public function show(array $get = [], array $post = [], array $cookie = []): array {
            $profile = $this->profile();
            if (empty($profile["activated"])) return ["redirect", ["to" => "/"]];
            $me = (string)$profile["username"];

            $page = ["messages" => "messages", "comments" => "comments", "invites" => "invites", "sent" => "sent", "responses" => "responses", "send_message" => "send"][(string)($get["page"] ?? "")] ?? "messages";
            $message = ""; $colour = "red";

            /* messages the /ajax actions leave in a cookie ("text;colour") */
            if (!empty($cookie["notification"])) {
                [$message, $colour] = array_pad(explode(";", strip_tags((string)$cookie["notification"])), 2, "red");
                setcookie("notification", "", time() - 3600, "/");
            }

            $form = ["to" => (string)($get["to"] ?? ""), "subject" => (string)($get["s"] ?? ""), "text" => ""];
            if ($page == "send" && isset($post["send_message"])) {
                [$message, $colour] = $this->deliver($me, $post);
                if ($colour == "green") $page = "messages";
                else $form = ["to" => (string)($post["to_user"] ?? ""), "subject" => (string)($post["subject"] ?? ""), "text" => (string)($post["message"] ?? "")];
            }

            $args = ["page" => $page, "title" => self::TITLES[$page], "profile" => $profile, "cst" => $this->token(), "message" => $message, "messageColor" => $colour, "counts" => $this->counts($me), "current" => max(1, (int)($get["p"] ?? 1)), "items" => [], "search" => "", "filter" => 0];
            switch ($page) {
                case "messages": $this->messages($me, $get, $post, $args); break;
                case "sent": $this->sent($me, $get, $args); break;
                case "comments": $this->comments($me, $get, $args); break;
                case "invites": $this->invites($me, $get, $args); break;
                case "responses": $this->responses($me, $args); break;
                default:
                    $args["friends"] = array_column($this->rows("SELECT users.displayname FROM users INNER JOIN friends ON friends.friend_1 = users.username OR friends.friend_2 = users.username WHERE (friends.friend_1 = :u OR friends.friend_2 = :u) AND friends.status = 1 AND users.username <> :u ORDER BY users.displayname", ["u" => $me]), "displayname");
                    $args["form"] = $form + ["locked" => isset($get["to"]) && $form["to"] === (string)$get["to"] && !isset($post["send_message"])];
            }
            return ["nouveau/inbox.html", $args];
        }
    }
