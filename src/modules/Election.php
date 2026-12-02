<?php
    namespace VidLii\Modules;

    /* The admin election (/election): applicant list, applicant page and voting. Returns [template, args]. */
    class Election {
        const ANTHEMS = [
            "Germany", "Italy", "U.S.A", "Poland", "Greece", "United%20Kingdom", "Hungary", "Mexico", "Brazil%20-%20Long", "Denmark", "Uruguay",
            "Australia", "Russia", null, "Ghana", "Romania", "France", "Chile", "Czech", "Zimbabwe", null, "Japan",
        ];
        const LOCAL_ANTHEMS = [13 => "/usfi/v/oatmel.mp3", 20 => "/usfi/v/tunak.mp3"];

        private $api;

        function __construct() {
            $this->api = new \VidLii\API();
        }

        /* Admin > Contest & Election sets these: voting is open while election_open is 1, election_winner names the elected applicant (shows the confetti page) */
        private function open(): bool { return $this->cfg("election_open", "1") === "1" && $this->winner() === null; }
        private function winner(): ?string { $w = $this->cfg("election_winner", ""); return $w === "" ? null : $w; }
        private function cfg(string $name, string $default): string {
            $row = $this->api->db("SELECT value FROM settings WHERE name = :n", false, ["n" => $name]);
            return ($row["count"] ?? 0) == 1 ? (string)$row["data"]["value"] : $default;
        }

        /* $get/$post are the request arrays, $session is $api->session() */
        public function show(array $get, array $post, array $session): array {
            $message = null;
            if (isset($post["submit_vote"])) $message = $this->vote($post);

            $user = trim((string)($get["user"] ?? ""));
            $args = ["message" => $message[0] ?? null, "messageColor" => $message[1] ?? null, "order" => (int)($get["o"] ?? 0), "application" => null, "applications" => [], "page_type" => "Videos"];

            if ($user !== "") {
                $row = $this->api->db("SELECT * FROM election_applications WHERE username = :u", false, ["u" => $user]);
                if (($row["count"] ?? 0) == 1) {
                    $app = $row["data"];
                    $winner = $this->winner() !== null && strcasecmp($this->winner(), $app["username"]) == 0;
                    $pick = mt_rand(0, count(self::ANTHEMS) - 1);
                    $args = array_merge($args, ["application" => $app, "age" => $app["birthday"] ? get_age($app["birthday"]) : "?", "is_winner" => $winner,
                        "can_vote" => $this->open() && !$app["conceded"],
                        "anthem" => self::LOCAL_ANTHEMS[$pick] ?? "http://anthemworld.com/~anthemwo/themesongs/".(self::ANTHEMS[$pick] ?? "Japan").".mp3"]);
                    return ["nouveau/election.html", $args];
                }
            }

            $order = ["ORDER BY RAND()", "ORDER BY votes DESC, username ASC", "ORDER BY username ASC"][$args["order"]] ?? "";
            $list = $this->api->db("SELECT username, why, votes, conceded FROM election_applications $order", true);
            $args["applications"] = $list["data"] ?? [];
            return ["nouveau/election.html", $args];
        }

        /* Handles the vote form: the voter proves who they are with their account, one vote per account. Returns [text, color] */
        private function vote(array $post): array {
            if (!$this->open()) return ["The election is closed.", "red"];
            $username = trim((string)($post["username"] ?? "")); $password = (string)($post["password"] ?? ""); $for = trim((string)($post["vote_user"] ?? ""));
            if (function_exists("check_captcha") && !check_captcha()) return ["Please complete the captcha.", "red"];
            $voter = $this->api->db("SELECT username, password, banned FROM users WHERE username = :u", false, ["u" => $username]);
            if (($voter["count"] ?? 0) != 1 || !password_verify($password, $voter["data"]["password"])) return ["The username or password you entered is incorrect!", "red"];
            if ($voter["data"]["banned"]) return ["Banned accounts can't vote.", "red"];
            $cand = $this->api->db("SELECT username, conceded FROM election_applications WHERE username = :u", false, ["u" => $for]);
            if (($cand["count"] ?? 0) != 1 || $cand["data"]["conceded"]) return ["That applicant can't be voted for.", "red"];
            $name = $voter["data"]["username"];
            if (($this->api->db("SELECT count(*) AS n FROM election_votes WHERE voter = :v", false, ["v" => $name])["data"]["n"] ?? 0) > 0) return ["You have already voted!", "red"];
            $this->api->db("INSERT INTO election_votes (voter, candidate) VALUES (:v, :c)", false, ["v" => $name, "c" => $cand["data"]["username"]]);
            $this->api->db("UPDATE election_applications SET votes = votes + 1 WHERE username = :u", false, ["u" => $cand["data"]["username"]]);
            return ["Your vote has been counted. Thank you!", "green"];
        }
    }
?>
