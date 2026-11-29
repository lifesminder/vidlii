<?php
    namespace VidLii\Modules;

    /* The homepage: which widgets the visitor chose (cookie "h"), in which order (cookie "po"), and the videos each widget shows.
       show() returns the arguments of nouveau/index.html; banned() tells whether the visitor's address is currently blocked. */
    class Home {
        protected $api, $user;

        private const DEFAULT_ORDER = ["s", "r", "b", "f", "m"];
        private const KEYS = ["a" => "subscriptions", "b" => "inbox", "c" => "recommended", "d" => "stats", "e" => "being_watched", "f" => "featured", "g" => "most_popular"];
        private const CATEGORIES = [1 => "Film & Animation", 2 => "Autos & Vehicles", 3 => "Music", 4 => "Pets & Animals", 5 => "Sports", 6 => "Travel & Events", 7 => "Gaming", 8 => "People & Blogs", 9 => "Comedy", 10 => "Entertainment", 11 => "News & Politics", 12 => "Howto & Style", 13 => "Education", 14 => "Science & Technology", 15 => "Nonprofits & Activism"];
        /* Keeps pages short of videos an advertiser would object to (as before) */
        private const AVOID = ["cunt", "sex", "porn", "fag"];
        private const VISIBLE = "videos.status >= 2 AND videos.privacy = 0 AND videos.banned_uploader = 0 AND videos.shadowbanned_uploader = 0";
        private const COLUMNS = "videos.url, videos.title, videos.description, videos.category, videos.uploaded_by, videos.uploaded_on, videos.displayviews AS views, videos.length, videos.`1_star`, videos.`2_star`, videos.`3_star`, videos.`4_star`, videos.`5_star`, users.displayname";

        function __construct() {
            $this->api = new \VidLii\API();
            $this->user = $this->api->session()["user"];
        }

        public function signedIn(): bool {
            return ($this->user["id"] ?? -1) > 0;
        }

        /* An address stays blocked for a minute after it was put in badboys */
        public function banned(string $ip): bool {
            $since = date("Y-m-d H:i:s", time() - 60);
            return ($this->api->db("SELECT ip FROM badboys WHERE ip = :ip AND submit_date > :since", false, ["ip" => $ip, "since" => $since])["count"] ?? 0) > 0;
        }

        /* Widgets the visitor has switched on; a missing or damaged cookie means the defaults */
        public function modules(string $cookie = ""): array {
            $modules = ["subscriptions" => true, "recommended" => true, "being_watched" => false, "featured" => true, "most_popular" => true, "inbox" => true, "stats" => false];
            if (preg_match('/^a=[01],b=[01],c=[01],d=[01],e=[01],f=[01],g=[01]$/', $cookie)) {
                foreach (explode(",", $cookie) as $part) $modules[self::KEYS[$part[0]]] = $part[2] === "1";
            }
            return $modules;
        }

        /* Saves the widgets chosen in the "Add / Remove Modules" form; returns the cookie value */
        public function choose(array $post): string {
            $flag = fn($key) => isset($post[$key]) ? 1 : 0;
            return "a=".$flag("i_subs").",b=".$flag("i_in").",c=".$flag("i_rec").",d=".$flag("i_stat").",e=".$flag("i_bein").",f=".$flag("i_feat").",g=".$flag("i_pop");
        }

        /* Order of the widgets: only the five known letters, each once; guests have no subscriptions widget */
        public function order(string $cookie = ""): array {
            if (!$this->signedIn()) return ["r", "b", "f", "m"];
            $order = array_values(array_unique(array_filter(explode(",", preg_replace('/[0-4]=/', "", $cookie)), fn($l) => in_array($l, self::DEFAULT_ORDER, true))));
            return count($order) == 5 ? $order : self::DEFAULT_ORDER;
        }

        private function rows(string $query, array $params = []): array {
            $result = $this->api->db($query, true, $params);
            return ($result["count"] ?? 0) > 0 ? array_values($result["data"]) : [];
        }

        private function prepare(array $rows): array {
            return array_map(function($row) {
                $row["title"] = html_entity_decode((string)$row["title"], ENT_QUOTES);
                $row["length"] = $this->api->seconds_to_time((int)$row["length"]);
                return $row;
            }, $rows);
        }

        public function show(array $cookie, array $post = []): array {
            $signed = $this->signedIn();
            $me = $signed ? (string)$this->user["username"] : "";
            $message = ""; $colour = "red";
            $raw = (string)($cookie["h"] ?? "");
            if ($signed && isset($post["save_modules"])) {
                $raw = $this->choose($post);
                $message = "Homepage successfully updated!"; $colour = "green";
            }
            $modules = $this->modules($raw);

            $stats = $signed ? ($this->api->db("SELECT video_views, channel_views, subscriptions, subscribers, friends FROM users WHERE username = :u", false, ["u" => $me])["data"] ?? []) : [];

            $subscriptions = false;
            if ($signed && $modules["subscriptions"] && (int)($stats["subscriptions"] ?? 0) > 0) {
                $rows = $this->rows("SELECT ".self::COLUMNS." FROM videos INNER JOIN subscriptions ON subscriptions.subscription = videos.uploaded_by INNER JOIN users ON users.username = videos.uploaded_by WHERE subscriptions.subscriber = :u AND ".self::VISIBLE." ORDER BY videos.uploaded_on DESC LIMIT 8", ["u" => $me]);
                $subscriptions = $rows ? $this->prepare($rows) : false;
            }

            $watched = [];
            if ($modules["being_watched"] || !$signed) {
                $watched = $this->prepare($this->rows("SELECT ".self::COLUMNS." FROM videos INNER JOIN recently_viewed ON recently_viewed.url = videos.url INNER JOIN users ON users.username = videos.uploaded_by WHERE ".self::VISIBLE." ORDER BY recently_viewed.time_viewed DESC LIMIT 4"));
            }

            $recommended = ($modules["recommended"] || !$signed) ? $this->recommended() : [];
            $popular = ($modules["most_popular"] || !$signed) ? $this->popular() : [];

            return [
                "categories" => self::CATEGORIES, "modules" => $modules, "position" => $this->order((string)($cookie["po"] ?? "")),
                "stats" => ["channel" => $stats], "watched" => $watched,
                "recommended" => ["videos" => $recommended, "amount" => count($recommended)],
                "subscriptions" => $subscriptions, "popular" => $popular, "cookie_h" => $raw,
                "inbox" => ($signed && $modules["inbox"]) ? (new Inbox())->counts($me) : [],
                "message" => $message, "messageColor" => $colour, "page_type" => "Home",
            ];
        }

        /* Words of the titles of the last videos watched in this session decide what is suggested; without history the most viewed videos fill the gap */
        private function recommended(): array {
            $seen = array_slice(array_values(array_unique((array)($_SESSION["watched_videos"] ?? []))), -6);
            $words = [];
            if ($seen) {
                $titles = $this->rows("SELECT title FROM videos WHERE url IN (".implode(",", array_map(fn($i) => ":s$i", array_keys($seen))).")", array_combine(array_map(fn($i) => "s$i", array_keys($seen)), $seen));
                $skip = ["part", "episode", "lets", "video", "the"];
                foreach ($titles as $row) foreach (preg_split('/\s+/', strtolower(html_entity_decode((string)$row["title"], ENT_QUOTES))) as $word)
                    if (ctype_alnum($word) && !is_numeric($word) && strlen($word) >= 3 && !in_array($word, $skip)) $words[$word] = ($words[$word] ?? 0) + 1;
                arsort($words);
                $words = array_slice(array_keys($words), 0, 6);
            }
            $params = []; $score = "0"; $match = [];
            foreach ($words as $i => $word) {
                $params["w$i"] = "%".$word."%";
                $hit = "(CASE WHEN videos.title LIKE :w$i THEN 1 ELSE 0 END)";
                $score .= " + ".($i == 0 ? 5 : 4)." * $hit";
                $match[] = "videos.title LIKE :w$i OR videos.description LIKE :w$i OR videos.tags LIKE :w$i";
            }
            $week = date("Y-m-d H:i:s", strtotime("-7 days"));
            $params["week"] = $week;
            $where = self::VISIBLE.($match ? " AND ((".implode(") OR (", $match).") OR (videos.uploaded_on > :week AND videos.views > 100))" : "");
            if ($seen) { foreach ($seen as $i => $url) $params["n$i"] = $url; $where .= " AND videos.url NOT IN (".implode(",", array_map(fn($i) => ":n$i", array_keys($seen))).")"; }
            $rows = $this->rows("SELECT ".self::COLUMNS." FROM videos INNER JOIN users ON users.username = videos.uploaded_by WHERE $where ORDER BY (($score) + (ABS(RANDOM()) % 19) + videos.watched / 3600.0 * 10 + videos.views / 35.0 + (CASE WHEN videos.uploaded_on > :week AND videos.views > 100 THEN 28 ELSE 0 END)) DESC LIMIT 8", $params);
            return $this->prepare($rows);
        }

        /* One top video for each of eight random categories, never twice from the same uploader; the time window widens until something is found */
        private function popular(): array {
            $categories = array_keys(self::CATEGORIES);
            shuffle($categories);
            $avoid = implode(" AND ", array_map(fn($i) => "videos.title NOT LIKE :a$i AND videos.tags NOT LIKE :a$i AND videos.description NOT LIKE :a$i", array_keys(self::AVOID)));
            $params = []; foreach (self::AVOID as $i => $word) $params["a$i"] = "%$word %";
            $score = "(videos.views - videos.`1_star` * 14 + videos.`5_star` * 9 + (CASE WHEN COALESCE(w.total, 0) * 12 / 3600.0 > 300 THEN 300 ELSE COALESCE(w.total, 0) * 12 / 3600.0 END) + videos.favorites * 4)";
            $found = []; $uploaders = [];
            foreach (array_slice($categories, 0, 8) as $category) {
                foreach (["-1 day", "-7 days", "-30 days", null] as $window) {
                    $query = ["category" => $category] + $params;
                    $where = self::VISIBLE." AND videos.category = :category AND $avoid";
                    if ($window) { $query["since"] = date("Y-m-d H:i:s", strtotime($window)); $where .= " AND videos.uploaded_on > :since"; }
                    foreach ($uploaders as $i => $name) { $query["u$i"] = $name; }
                    if ($uploaders) $where .= " AND videos.uploaded_by NOT IN (".implode(",", array_map(fn($i) => ":u$i", array_keys($uploaders))).")";
                    $rows = $this->rows("SELECT ".self::COLUMNS." FROM videos INNER JOIN users ON users.username = videos.uploaded_by LEFT JOIN (SELECT vid, SUM(watchtime) AS total FROM videos_watched GROUP BY vid) w ON w.vid = videos.url WHERE $where ORDER BY $score DESC LIMIT 1", $query);
                    if ($rows) { $found[] = $this->prepare($rows)[0]; $uploaders[] = $rows[0]["uploaded_by"]; break; }
                }
            }
            return $found;
        }
    }
