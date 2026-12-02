<?php
    namespace VidLii\Modules;

    /* The monthly video contest page (/contest). Returns [template, args]. */
    class Contest {
        /* Past winners, newest first: [heading, video url, title] */
        const WINNERS = [
            ["November 2017 Winner", "YBJrSxpIPOL", "GameMaker 1.1?"],
            ["October 2017 Winner", "Z2CpB4rZXrg", "Idaho Couch Potato Urban Exploration Parody"],
            ["August 2017 Winner", "vB1OzZbMEr3", "Food"],
            ["July 2017 Winner", "HmGDuRDwOew", "Making my Dogs Howl"],
            ["June 2017 Winner", "ZAVZesbypfo", "Jump"],
        ];

        private $api;

        function __construct() {
            $this->api = new \VidLii\API();
        }

        /* Admin-editable settings (Admin > Contest & Election) with the defaults the page always had */
        private function cfg(string $name, string $default): string {
            $row = $this->api->db("SELECT value FROM settings WHERE name = :n", false, ["n" => $name]);
            return ($row["count"] ?? 0) == 1 && $row["data"]["value"] !== "" ? (string)$row["data"]["value"] : $default;
        }

        /* $session is $api->session(); $ip is the visitor's address (one vote per address) */
        public function show(array $session, string $ip, bool $tor = false): array {
            $entries = $this->api->db("SELECT c.url, c.votes, v.title, v.description FROM contest_entries c INNER JOIN videos v ON v.url = c.url ORDER BY c.votes DESC", true);
            $entries = $entries["data"] ?? [];
            $voted = ($this->api->db("SELECT count(*) AS n FROM contest_votes WHERE ip = :ip", false, ["ip" => $ip])["data"]["n"] ?? 0) > 0;

            $featured = null;
            if ($entries) {
                $pick = $entries[array_rand($entries)]["url"];
                $row = $this->api->db("SELECT v.url, v.title, v.uploaded_on, u.displayname FROM videos v INNER JOIN users u ON u.username = v.uploaded_by WHERE v.url = :u", false, ["u" => $pick]);
                if (($row["count"] ?? 0) == 1) $featured = $row["data"];
            }

            $winners = json_decode($this->cfg("contest_winners", ""), true);
            $open = $this->cfg("contest_open", "1") === "1";
            return ["nouveau/contest.html", [
                "entries" => $entries, "featured" => $featured, "winners" => is_array($winners) ? $winners : self::WINNERS, "open" => $open,
                "contest" => ["title" => $this->cfg("contest_title", "June Video Contest"), "theme" => $this->cfg("contest_theme", "VidLii"),
                    "prize" => $this->cfg("contest_prize", "$5 and a permanent feature on the contest page"), "image" => $this->cfg("contest_image", "/img/Vidlii6.png")],
                "can_vote" => $open && ($session["user"]["id"] ?? -1) != -1 && !$voted && !$tor,
                "page_type" => "Videos",
            ]];
        }

        /* Records a vote for $url from $ip; returns [status, message] */
        public function vote(string $url, string $ip): array {
            if ($this->cfg("contest_open", "1") !== "1") return [-1, "The contest is closed"];
            $exists = $this->api->db("SELECT count(*) AS n FROM videos WHERE url = :u", false, ["u" => $url])["data"]["n"] ?? 0;
            if (!$exists) return [-1, "Video not found"];
            if (($this->api->db("SELECT count(*) AS n FROM contest_votes WHERE ip = :ip", false, ["ip" => $ip])["data"]["n"] ?? 0) > 0) return [-1, "You have already voted"];
            $this->api->db("INSERT INTO contest_votes (url, ip) VALUES (:u, :ip)", false, ["u" => $url, "ip" => $ip]);
            $row = $this->api->db("SELECT count(*) AS n FROM contest_entries WHERE url = :u", false, ["u" => $url])["data"]["n"] ?? 0;
            if ($row) $this->api->db("UPDATE contest_entries SET votes = votes + 1 WHERE url = :u", false, ["u" => $url]);
            else $this->api->db("INSERT INTO contest_entries (url, votes) VALUES (:u, 1)", false, ["u" => $url]);
            return [1, "Vote counted"];
        }
    }
?>
