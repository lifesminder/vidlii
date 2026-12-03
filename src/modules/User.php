<?php
    namespace VidLii\Modules;

    class User {
        protected $api, $username, $profile;

        private const SUBSCRIBERS = "SELECT users.displayname AS subscriber FROM subscriptions INNER JOIN users ON subscriptions.subscriber = users.username WHERE subscriptions.subscription = :u AND users.banned = 0 ORDER BY subscriptions.id DESC";
        private const SUBSCRIPTIONS = "SELECT users.displayname AS subscription FROM subscriptions INNER JOIN users ON subscriptions.subscription = users.username WHERE subscriptions.subscriber = :u AND users.banned = 0 ORDER BY subscriptions.id DESC";
        private const FRIENDS = "SELECT users.displayname AS friend FROM friends INNER JOIN users ON users.username = (CASE WHEN friends.friend_1 = :u THEN friends.friend_2 ELSE friends.friend_1 END) WHERE (friends.friend_1 = :u OR friends.friend_2 = :u) AND friends.status = 1 AND users.banned = 0 ORDER BY friends.id DESC";
        private const THEMES = ["Grey" => ["CCCCCC", "999999", "000000", "0000cc", "eeeeff", "000000", "0000cc", "333333", "Arial"],
            "Blue" => ["003366", "0066CC", "ffffff", "0000CC", "3D8BD8", "ffffff", "99C2EB", "ffffff", "Arial"],
            "Red" => ["660000", "990000", "FFFFFF", "FF0000", "660000", "FFFFFF", "FF0000", "FFFFFF", "Arial"],
            "Sunlight" => ["FFE599", "E69138", "FFFFFF", "FFD966", "FFD966", "E69138", "E69138", "E69138", "Arial"],
            "Forest" => ["274E13", "38761D", "FFFFFF", "FFFFFF", "6AA84F", "274E13", "38761D", "274E13", "Arial"],
            "8-bit" => ["666666", "444444", "FFFFFF", "FF0000", "000000", "AAAAAA", "FF0000", "666666", "Courier New"],
            "Princess" => ["FF99CC", "aa66cc", "FFFFFF", "351C75", "FFFFFF", "8a2c87", "351C75", "333366", "Arial"],
            "Fire" => ["660000", "FF0000", "ffffff", "FFFF00", "FF9900", "FFFF00", "FFDBA6", "FFFFFF", "Arial"],
            "Stealth" => ["000000", "444444", "000000", "CCCCCC", "666666", "000000", "444444", "444444", "Arial"],
            "Clean" => ["FFFFFF", "D6D6D6", "666666", "0033CC", "FFFFFF", "666666", "0033CC", "000000", "Arial"]];
        private const THEME_IDS = ["Grey" => 0, "Blue" => 1, "Red" => 2, "Sunlight" => 3, "Forest" => 4, "8-bit" => 5, "Princess" => 6, "Fire" => 7, "Stealth" => 8, "Custom" => 9, "Clean" => 10];
        private const FONTS = [0 => "Arial", 1 => "Georgia", 2 => "Times New Roman", 3 => "Comic Sans MS", 4 => "Impact", 5 => "Tahoma", 6 => "Courier New", 7 => "Verdana"];
        private const MODULE_CODES = ["friends" => "fr", "comments" => "co", "hubber_links" => "ft", "otherchannels" => "ft", "branding" => "cu", "custombox" => "cu", "recent_activity" => "re", "recentactivity" => "re", "subscribers" => "s2", "subscriptions" => "s1"];
        private const MODULE_PLACE = ["cu" => "custom_d", "re" => "recent_d", "ft" => "featured_d", "s2" => "subscriber_d", "s1" => "subscription_d", "fr" => "friends_d", "co" => "channel_d"];
        private const VIDEO_COLUMNS = "url, title, description, uploaded_on, length, displayviews, displayviews AS views";
        private const RATED_COLUMNS = "url, title, description, uploaded_on, length, displayviews, displayviews AS views, comments, `1_star`, `2_star`, `3_star`, `4_star`, `5_star`";
        private const CHANNEL_TYPES = [-1 => "Administrator", 1 => "Director", 2 => "Musician", 3 => "Comedian", 4 => "Gamer", 5 => "Reporter", 6 => "Guru", 7 => "Animator"];

        function __construct(string $username) {
            $this->api = new \VidLii\API();
            $this->username = $username;
        }

        public function profile() {
            if ($this->profile === null) {
                $profile = $this->api->db("SELECT * from users where username = :u or displayname = :u", false, ["u" => $this->username]);
                $this->profile = ($profile["count"] ?? 0) == 1 ? $profile["data"] : [];
            }
            return $this->profile;
        }

        /* Whether the module shows the channel: any channel version (1 to 4) when the "normal" cookie is set, otherwise profile.php does */
        public function modern(array $cookie = []): bool {
            return !empty($cookie["normal"]) && in_array((int)($this->profile()["channel_version"] ?? 0), [0, 1, 2, 3, 4]);
        }

        /**
         * Data for a channel page (channel versions 1 to 4).
         * $args is what profile.php prepared (it holds "profile", "owner", "user"...), $get is the query string.
         * Returns [template, args] to be rendered.
         */
        public function channel(array $args, string $page, array $get = []): array {
            $args["profile"] = $args["profile"] ?? $this->profile();
            $page = strtolower($page);

            switch ((int)$args["profile"]["channel_version"]) {
                case 0: return $this->ancient($args, $page, $get);
                case 1: return $this->v1($args, $page, $get);
                case 2: return $this->playnav($args, $page, $get);
                case 3: return $this->cosmicPanda($args, $page, $get);
                case 4: return $this->one($args, $page, $get);
                default: return ["nouveau/notification.html", $args];
            }
        }

        /* Address of the channel: its featured handle (/c/name or /@name) or else /user/<display name> */
        public function handle(): string {
            $profile = $this->profile();
            if ($address = $this->api->channelAddress((string)($profile["username"] ?? ""))) return $address;
            return "/user/".($profile["displayname"] ?? $this->username);
        }

        /**
         * Everything profile.html needs to show a channel (versions 3 and 4), for the person described by $session.
         * Returns [template, args]; the page to show is validated against the channel version's templates.
         */
        public function view(string $page, array $get = [], array $session = []): array {
            $profile = $this->profile();
            if (!$profile) return ["nouveau/error.html", []];

            $viewer = $session["user"] ?? [];
            if ((int)($profile["banned"] ?? 0) != 0 && empty($viewer["is_admin"]) && empty($viewer["is_mod"])) return ["nouveau/error.html", []];
            $profile = $this->prepare($profile);
            $signed = (int)($viewer["id"] ?? -1) > 0;
            $args = [
                "profile" => $profile,
                "page" => $page,
                "handle" => $this->handle(),
                "authorized" => $signed,
                "activated" => $signed && !empty($viewer["activated"]),
                "owner" => $signed && $viewer["username"] === $profile["username"],
                "user" => $signed ? $viewer["username"] : null,
                "viewer_name" => $signed ? ($viewer["displayname"] ?? $viewer["username"]) : null,
                "subscribed" => $signed && $this->count("SELECT count(*) AS c FROM subscriptions WHERE subscriber IN (:v, :w) AND subscription IN (:u, :t)", ["v" => $viewer["username"], "w" => $viewer["displayname"] ?? $viewer["username"], "u" => $profile["username"], "t" => $profile["displayname"]]) > 0,
                "featured_title" => $profile["featured_title"] ?? null,
                "featured_channels" => array_values(array_filter(array_map([$this, "card"], array_filter(explode(",", (string)($profile["featured_channels"] ?? "")))))),
                "background" => strlen((string)($profile["cover"] ?? "")) > 0,
                "cst" => $this->token(),
                "request_url" => $_SERVER["REQUEST_URI"] ?? "",
                "_server" => $_SERVER,
            ];

            $args["friend_status"] = $this->friendStatus($args);
            $args["is_blocked"] = $args["has_blocked"] = false;
            if ($signed && !$args["owner"]) {
                $blocks = $this->rows("SELECT blocker FROM users_block WHERE (blocker = :v AND blocked = :u) OR (blocker = :u AND blocked = :v)", ["v" => $viewer["username"], "u" => $profile["username"]]);
                foreach ($blocks["data"] as $block) $args[$block["blocker"] === $viewer["username"] ? "has_blocked" : "is_blocked"] = true;
            }
            $args["ban"] = (int)($profile["banned"] ?? 0) != 0 ? $this->banReasons($profile) : null;
            $staff = !empty($viewer["is_admin"]) || !empty($viewer["is_mod"]);
            $privacy = (int)($profile["privacy"] ?? 0);
            if (!$args["owner"] && !$staff && ($privacy == 1 || ($privacy == 2 && $args["friend_status"] != 1))) return ["nouveau/private.html", ["profile" => $profile]];

            $version = (int)$profile["channel_version"];
            if ($version == 2 || $version == 3) {
                $args["videos"] = $this->rows("SELECT ".self::VIDEO_COLUMNS." FROM videos WHERE status > 1 AND uploaded_by = :u ORDER BY uploaded_on DESC LIMIT 0, ".($version == 2 ? 100 : 30), ["u" => $profile["displayname"]]);
                if ($args["videos"]["count"] > 0) {
                    $args["featured_video"] = $args["videos"]["data"][0] + ["autoplay" => 1];
                }
            }

            $args["real_owner"] = $args["owner"];
            $args["viewing_as"] = "yourself";
            if ($args["owner"] && $version == 4) {
                $mode = (string)($get["view_as"] ?? $_COOKIE["c4_viewas"] ?? "yourself");
                if (!in_array($mode, ["yourself", "public", "subscriber"])) $mode = "yourself";
                if (isset($get["view_as"]) && !headers_sent()) setcookie("c4_viewas", $mode, 0, "/");
                $args["viewing_as"] = $mode;
                if ($mode != "yourself") { $args["owner"] = false; $args["subscribed"] = $mode == "subscriber"; }
            }

            [$template, $args] = $this->channel($args, $page, $get);
            if (!preg_match('~^nouveau/[0-4]/(\w+)\.html$~', $template, $shown)) return [$template, $args];

            $args["page"] = $shown[1];
            return ["nouveau/profile.html", $args];
        }

        /* Profile as the templates show it: age, country name, decoded title and description (links clickable, line breaks kept) */
        private function prepare(array $profile): array {
            try { $profile["age"] = (new \DateTime(\VidLii\VidLii::datetime($profile["birthday"] ?: "now")))->diff(new \DateTime())->y; }
            catch (\Exception $e) { $profile["age"] = null; }

            foreach (["bg", "nav", "links", "b_avatar", "h_head", "h_head_fnt", "h_in", "h_in_fnt", "n_head", "n_head_fnt", "n_in", "n_in_fnt"] as $colour) {
                $profile[$colour] = preg_match('/^[0-9a-f]{3}([0-9a-f]{3})?$/i', (string)($profile[$colour] ?? "")) ? $profile[$colour] : null;
            }
            $profile["country_code"] = $profile["country"];
            $profile["country"] = $this->api->countries()[$profile["country"]] ?? $profile["country"];
            $profile["channel_title"] = urldecode(urldecode((string)$profile["channel_title"]));
            $profile["channel_description"] = urldecode(urldecode((string)$profile["channel_description"]));
            if ($profile["channel_description"] != "") {
                $text = htmlspecialchars($profile["channel_description"], ENT_QUOTES);
                $profile["channel_description_visible"] = nl2br(preg_replace('~(https?://[^\s<]+)~i', '<a href="$1" rel="nofollow">$1</a>', $text));
            }
            return $profile;
        }

        /* Channel version 0: the early 2005 page */
        private function ancient(array $args, string $page, array $get): array {
            $profile = $args["profile"];
            $args["page"] = "index";
            return ["nouveau/0/index.html", $args];
        }

        /* The channel's own colours, fonts and background as CSS for the legacy channel classes (every value is validated: hex colours, whitelisted fonts, numbers) */
        private function style(array $profile): string {
            $hex = fn($key, $default) => "#".($profile[$key] ?: $default);
            $number = fn($key) => max(0, min(100, (int)($profile[$key] ?? 0)));
            $alpha = fn($key) => max(0, min(100, 100 - (int)($profile[$key] ?? 0))) / 100;
            $rgba = function($key, $opacity) use ($profile) {
                $colour = $profile[$key] ?: "ffffff";
                if (strlen($colour) == 3) $colour = $colour[0].$colour[0].$colour[1].$colour[1].$colour[2].$colour[2];
                return "rgba(".hexdec(substr($colour, 0, 2)).",".hexdec(substr($colour, 2, 2)).",".hexdec(substr($colour, 4, 2)).",$opacity)";
            };
            $lighter = function($key) use ($profile) {
                $colour = $profile[$key] ?: "0033cc";
                if (strlen($colour) == 3) $colour = $colour[0].$colour[0].$colour[1].$colour[1].$colour[2].$colour[2];
                $mix = fn($part) => (int)round(hexdec($part) + (255 - hexdec($part)) * 0.5);
                return sprintf("#%02x%02x%02x", $mix(substr($colour, 0, 2)), $mix(substr($colour, 2, 2)), $mix(substr($colour, 4, 2)));
            };

            $highlight = $alpha("h_trans"); $normal = $alpha("n_trans");
            $headRadius = $number("chn_radius")."px";
            $position = [1 => "top", 2 => "center", 3 => "bottom"][(int)$profile["bg_position"]] ?? "top";
            $repeat = [1 => "no-repeat", 2 => "repeat", 3 => "repeat-x", 4 => "repeat-y"][(int)$profile["bg_repeat"]] ?? "repeat";
            $fonts = [1 => 'Georgia, Arial', 2 => '"Times New Roman", Arial', 3 => '"Comic Sans MS", Arial', 4 => 'Impact, Arial', 5 => 'Tahoma, Arial', 6 => '"Courier New", Arial'];
            $cover = $this->cover($profile);
            $image = $cover ? 'url("'.strtr($cover, ["'" => "%27", "(" => "%28", ")" => "%29", '"' => "%22", " " => "%20"]).'") ' : "";

            $css = "body { background: $image".$hex("bg", "ffffff").(!empty($profile["bg_fixed"]) ? " fixed" : "")."; background-position: $position; background-repeat: $repeat; background-size: ".(!empty($profile["bg_stretch"]) ? "100% auto" : "auto")." }\n"
                .".pr_lks a { color: ".$hex("nav", "0033cc")." !important; }\n"
                .".bottom_wrapper a { color: ".$hex("links", "0033cc")." }\n"
                .".vid_th, .pr_avt { border: 2px solid ".$hex("links", "0033cc")."; border-radius: 0 !important; }\n"
                .".vid_th:hover, .pr_avt:hover { border: 2px solid ".$lighter("links")." }\n"
                .".pr_lks > a { border-right-color: ".$hex("h_in_fnt", "000000")."; }\n"
                .".avt2 { border-radius: ".$number("avt_radius")."px !important }\n"
                .".hl_in_top > div:first-of-type > div:first-of-type { border-radius: ".$number("avt_radius")."px; }\n"
                .".hl_hd { border-top-left-radius: $headRadius; border-top-right-radius: $headRadius; background: ".$rgba("h_head", $highlight)."; color: ".$hex("h_head_fnt", "000000")."; }\n"
                .".nm_hd { border-top-left-radius: $headRadius; border-top-right-radius: $headRadius; background: ".$rgba("n_head", $normal)."; color: ".$hex("n_head_fnt", "000000")."; }\n"
                .".hl_in { border-bottom-left-radius: $headRadius; border-bottom-right-radius: $headRadius; background: ".$rgba("h_in", $highlight)."; border: 1px solid ".$rgba("h_head", $highlight)."; border-top: 0; color: ".$hex("h_in_fnt", "000000")."; }\n"
                .".nm_in { border-bottom-left-radius: $headRadius; border-bottom-right-radius: $headRadius; background: ".$rgba("n_in", $normal)."; border: 1px solid ".$rgba("n_head", $normal)."; border-top: 0; color: ".$hex("n_in_fnt", "000000")."; }\n"
                .".ft_video_info { border-radius: $headRadius; color: ".$hex("n_in_fnt", "000000")."; border: 1px solid ".$rgba("n_head", $normal)."; background: ".$rgba("n_in", $normal)." }\n"
                .".ch_cmt { border-bottom: 1px solid ".$rgba("n_head", $normal)." }\n"
                .".avt { border: 3px solid ".$hex("b_avatar", "000000")." }\n"
                .".nm_hd a { color: ".$hex("n_head_fnt", "000000")." !important; text-decoration: none }\n"
                .".ra tr td { border-bottom: 1px dotted ".$rgba("n_head", $normal)." }\n";
            if (isset($fonts[(int)$profile["font"]])) $css .= ".bottom_wrapper, .pr_lks { font-family: ".$fonts[(int)$profile["font"]]." }\n";
            return $css;
        }

        /* Channel version 1: the main page (every box of the channel, arranged by its owner) and the full pages of videos, favorites, subscribers, subscriptions, friends and playlists */
        private function v1(array $args, string $page, array $get): array {
            $profile = $args["profile"];
            $owner = $args["owner"];
            $me = ["u" => $profile["displayname"]];
            $mine = ["u" => $profile["username"]];
            $none = ["count" => 0, "data" => []];
            $parsedown = new \Parsedown();

            // /user/<name>/<number> is a page of the channel comments
            $commentPage = ctype_digit($page) ? max((int)$page, 1) : 1;
            $available = [
                "index" => true,
                "videos" => $profile["c_videos"] && $profile["videos"] > 0,
                "favorites" => $profile["c_favorites"] && $profile["favorites"] > 0,
                "subscribers" => $profile["c_subscriber"] && $profile["subscribers"] > 0,
                "subscriptions" => $profile["c_subscription"] && $profile["subscriptions"] > 0,
                "friends" => $profile["c_friend"] && $profile["friends"] > 0,
                "playlists" => (bool)$profile["c_playlists"],
            ];
            $page = !empty($available[$page]) ? $page : "index";
            $args["page"] = $page;
            $args["comment_page"] = $commentPage;
            $args["available"] = $available;

            $site = explode("|", explode(",", (string)$profile["website"])[0])[0];
            $args["website"] = preg_match('~^https?://~i', $site) ? $site : null;
            $args["channel_type"] = self::CHANNEL_TYPES[(int)$profile["channel_type"]] ?? "";
            $args["style"] = $this->style($profile);
            $args["border"] = $this->rgbaOf($profile["n_head"], max(0, min(100, 100 - (int)$profile["n_trans"])) / 100);
            $args["banner"] = $this->banner($profile);
            $args["snow"] = !empty($profile["snow"]);
            $args["mondo"] = !empty($profile["mondo"]);
            $args["channel_url"] = (($_SERVER["HTTPS"] ?? "") === "on" ? "https" : "http")."://".($_SERVER["HTTP_HOST"] ?? "").preg_replace('~^/user/~', "/", $args["handle"]);

            // a channel view is counted once per visitor and session
            if (!$owner && session_status() === PHP_SESSION_ACTIVE && empty($_SESSION["viewed_channels"][$profile["username"]])) {
                $_SESSION["viewed_channels"][$profile["username"]] = 1;
                $this->api->db("UPDATE users SET channel_views = channel_views + 1 WHERE id = :id", false, ["id" => $profile["id"]]);
                $args["profile"]["channel_views"] = (int)$profile["channel_views"] + 1;
            }

            $uploads = "status > 1 AND privacy = 0 AND uploaded_by = :u";
            $favorites = "status > 1 AND url IN (SELECT url FROM video_favorites WHERE favorite_by = :u)";
            $favoritesOrder = "(SELECT f.date FROM video_favorites f WHERE f.url = videos.url AND f.favorite_by = :u) DESC";
            $search = trim((string)($get["q"] ?? ""));
            $search = mb_strlen($search) >= 3 && mb_strlen($search) <= 64 ? $search : "";
            $sort = strtolower((string)($get["sort"] ?? ""));
            $args["search"] = $search;
            $args["sort"] = in_array($sort, ["v", "d"]) ? $sort : "";

            switch ($page) {
                case "videos":
                case "favorites": {
                    $isVideos = $page == "videos";
                    $where = $isVideos ? $uploads : $favorites;
                    $params = $me;
                    if ($search != "") { $where .= " AND title LIKE :q"; $params["q"] = "%".$search."%"; }
                    $total = $this->count("SELECT count(*) AS c FROM videos WHERE $where", $params);
                    $offset = $this->paging($args, $total, 20, $get, http_build_query(array_filter(["sort" => $args["sort"], "q" => $search])));
                    $order = ["v" => "displayviews DESC", "d" => "comments DESC"][$args["sort"]] ?? ($isVideos ? "uploaded_on DESC" : $favoritesOrder);
                    $args["videos"] = $this->videos($where, $params, $order, 20, $offset, self::RATED_COLUMNS);
                    $args["total"] = $total;
                    break;
                }
                case "subscribers":
                case "subscriptions":
                case "friends": {
                    $sql = ["subscribers" => self::SUBSCRIBERS, "subscriptions" => self::SUBSCRIPTIONS, "friends" => self::FRIENDS][$page];
                    $total = $this->count("SELECT count(*) AS c FROM ($sql) AS t", $mine);
                    $offset = $this->paging($args, $total, 40, $get);
                    $args[$page] = $this->rows("$sql LIMIT $offset, 40", $mine);
                    break;
                }
                case "playlists": {
                    $total = $this->count("SELECT count(*) AS c FROM playlists WHERE created_by = :u", $me);
                    $offset = $this->paging($args, $total, 8, $get);
                    $args["playlists"] = $this->playlistThumbnails($this->rows("SELECT * FROM playlists WHERE created_by = :u ORDER BY created_on DESC LIMIT $offset, 8", $me));
                    $args["total"] = $total;
                    break;
                }
                default: {
                    $args["videos"] = $profile["c_videos"] ? $this->videos($uploads, $me, "uploaded_on DESC", 8, 0, self::RATED_COLUMNS) : $none;
                    $args["favorites"] = $profile["c_favorites"] ? $this->videos($favorites, $me, $favoritesOrder, 8, 0, self::RATED_COLUMNS) : $none;
                    $args["subscribers"] = $profile["c_subscriber"] ? $this->rows(self::SUBSCRIBERS." LIMIT 0, 6", $mine) : $none;
                    $args["subscriptions"] = $profile["c_subscription"] ? $this->rows(self::SUBSCRIPTIONS." LIMIT 0, 6", $mine) : $none;
                    $args["friends"] = $profile["c_friend"] ? $this->rows(self::FRIENDS." LIMIT 0, 6", $mine) : $none;

                    $args["comments"] = $none;
                    if ($profile["c_comments"]) {
                        $args["comments"] = $this->rows("SELECT c.id, c.by_user, u.displayname, c.comment, c.date FROM channel_comments c LEFT JOIN users u ON u.username = c.by_user WHERE c.on_channel = :u ORDER BY c.id DESC LIMIT ".(10 * ($commentPage - 1)).", 10", $me);
                        $args["comment_pages"] = max((int)ceil((int)$profile["channel_comments"] / 10), 1);
                    }
                    $args["featured_video"] = $profile["c_featured"] ? $this->featuredVideo($profile, $args["subscribed"], $args["favorites"]) : null;
                    $args["recent"] = $profile["c_recent"] ? $this->activity($profile) : $none;
                    $args["custom_html"] = $parsedown->text($this->custombb((string)$profile["custom"]));
                    $args["playlists"] = $none;
                    $args["all_playlists"] = $none;
                    if ($profile["c_playlists"]) {
                        $args["playlists"] = $this->playlistThumbnails($this->selected("playlists", "purl", $profile["playlists"]));
                        if ($owner) $args["all_playlists"] = $this->rows("SELECT purl, title FROM playlists WHERE created_by = :u ORDER BY created_on DESC", $me);
                    }
                    break;
                }
            }

            $privacy = (int)$profile["channel_comment_privacy"];
            $args["can_comment"] = $args["authorized"] && $args["activated"] && !$args["is_blocked"] && !$args["has_blocked"] && ($privacy == 0 || ($privacy == 1 && ($owner || $args["friend_status"] == 1)));
            $args["honors"] = $this->honors($profile);

            // Boxes: the modules of each column in the owner's order, and the column (0 left, 1 right) each of them is in
            $args["place"] = ["cu" => (int)$profile["custom_d"], "re" => (int)$profile["recent_d"], "ft" => (int)$profile["featured_d"] ? 0 : 1, "s2" => (int)$profile["subscriber_d"], "s1" => (int)$profile["subscription_d"], "fr" => (int)$profile["friends_d"], "co" => (int)$profile["channel_d"]];
            $args["shown"] = [
                "cu" => (int)$profile["partner"] == 1 && $profile["c_custom"] && ($profile["custom"] != "" || $owner),
                "re" => (bool)$profile["c_recent"],
                "ft" => $profile["c_featured_channels"] && ($profile["featured_channels"] != "" || $owner),
                "s2" => $profile["c_subscriber"] && $profile["subscribers"] > 0,
                "s1" => $profile["c_subscription"] && $profile["subscriptions"] > 0,
                "fr" => $profile["c_friend"] && $profile["friends"] > 0,
                "co" => (bool)$profile["c_comments"],
            ];
            $args["modules"] = [];
            foreach (["left" => "modules_vertical_l", "right" => "modules_vertical_r"] as $side => $column) {
                $args["modules"][$side] = array_values(array_unique(array_filter(explode(",", (string)$profile[$column]), fn($code) => isset($args["place"][$code]))));
            }
            return ["nouveau/1/$page.html", $args];
        }

        /* Sets the page numbers of a paged list and returns the offset of its first row */
        private function paging(array &$args, int $total, int $perPage, array $get, string $query = ""): int {
            $args["pager"] = ["pages" => max((int)ceil($total / $perPage), 1), "query" => $query];
            $number = (int)($get["p"] ?? 1);
            $args["pager"]["current"] = $number >= 1 && $number <= $args["pager"]["pages"] ? $number : 1;
            return $perPage * ($args["pager"]["current"] - 1);
        }

        /* Rows of a table whose key column is in the comma separated list, in the order of the list */
        private function selected(string $table, string $key, string $list): array {
            $keys = array_slice(array_values(array_unique(array_filter(explode(",", $list)))), 0, 50);
            if (!$keys) return ["count" => 0, "data" => []];
            $params = [];
            foreach ($keys as $i => $value) $params["k$i"] = $value;
            $rows = $this->rows("SELECT * FROM $table WHERE $key IN (:".implode(", :", array_keys($params)).")", $params);
            usort($rows["data"], fn($a, $b) => array_search($a[$key], $keys) <=> array_search($b[$key], $keys));
            return $rows;
        }

        private function playlistThumbnails(array $playlists): array {
            foreach ($playlists["data"] as $i => $playlist) {
                $thumbnail = preg_match('/^\w+$/', (string)$playlist["thumbnail"]) && is_file(dirname(__DIR__, 2)."/usfi/thmp/".$playlist["thumbnail"].".jpg");
                $playlists["data"][$i]["thumbnail_url"] = $thumbnail ? "/usfi/thmp/".$playlist["thumbnail"].".jpg" : "/img/no_th.jpg";
            }
            return $playlists;
        }

        /* The video shown in the player at the top of the channel: the one chosen for the visitor (subscribers can get another), else the newest upload, else the newest favorite */
        private function featuredVideo(array $profile, bool $subscribed, array $favorites): ?array {
            $columns = "v.url, v.hd, v.title, v.displayviews AS views, v.length, v.comments, v.status";
            $chosen = (string)($subscribed ? $profile["featured_s_url"] : $profile["featured_n_url"]);
            $video = null;
            if ($chosen != "") {
                $found = $this->api->db("SELECT $columns, u.displayname FROM videos v INNER JOIN users u ON u.username = v.uploaded_by OR u.displayname = v.uploaded_by WHERE v.url = :url AND v.privacy = 0 AND v.status = 2", false, ["url" => $chosen]);
                if (($found["count"] ?? 0) == 1) $video = $found["data"];
            }
            if (!$video) {
                $found = $this->api->db("SELECT $columns, :n AS displayname FROM videos v WHERE v.uploaded_by = :n AND v.status = 2 AND v.privacy = 0 AND v.banned_uploader = 0 ORDER BY v.uploaded_on DESC LIMIT 1", false, ["n" => $profile["displayname"]]);
                if (($found["count"] ?? 0) == 1) $video = $found["data"];
            }
            if (!$video) {
                foreach ($favorites["data"] as $favorite) {
                    $found = $this->api->db("SELECT $columns, v.uploaded_by AS displayname FROM videos v WHERE v.url = :url AND v.status = 2", false, ["url" => $favorite["url"]]);
                    if (($found["count"] ?? 0) == 1) { $video = $found["data"]; break; }
                }
            }
            return $video ? $video + ["autoplay" => 0] : null;
        }

        /* The latest five things the channel did: bulletins, and (when the owner allows it) comments, favorites and new friends */
        private function activity(array $profile): array {
            $params = ["u" => $profile["displayname"], "n" => $profile["username"]];
            $sql = "SELECT 'bulletin' AS type_name, id, content, date AS date, '' AS title FROM bulletins WHERE by_user IN (:u, :n)";
            if ($profile["ra_comments"] == 1) $sql .= " UNION ALL SELECT 'comment', videos.url, video_comments.comment, video_comments.date_sent, videos.title FROM video_comments INNER JOIN videos ON video_comments.url = videos.url WHERE video_comments.by_user IN (:u, :n) AND videos.status = 2 AND videos.privacy = 0 AND videos.banned_uploader = 0";
            if ($profile["ra_favorites"] == 1) $sql .= " UNION ALL SELECT 'favorite', videos.url, videos.description, video_favorites.date, videos.title FROM video_favorites INNER JOIN videos ON video_favorites.url = videos.url WHERE video_favorites.favorite_by IN (:u, :n) AND videos.status = 2 AND videos.privacy = 0 AND videos.banned_uploader = 0";
            if ($profile["ra_friends"] == 1) $sql .= " UNION ALL SELECT 'friend', friend_1, friend_2, sent_on, '' FROM friends WHERE (friend_1 = :n OR friend_2 = :n) AND status = 1";

            $activity = $this->rows("$sql ORDER BY date DESC LIMIT 5", $params);
            foreach ($activity["data"] as $i => $item) {
                if ($item["type_name"] != "friend") continue;
                foreach (["id", "content"] as $key) {
                    $user = $this->api->db("SELECT displayname FROM users WHERE username = :n", false, ["n" => $item[$key]]);
                    $activity["data"][$i][$key] = ($user["count"] ?? 0) == 1 ? $user["data"]["displayname"] : $item[$key];
                }
            }
            return $activity;
        }

        /* The banner picture of a channel and its clickable areas, null when it has none */
        private function banner(array $profile): ?array {
            if ((int)$profile["partner"] === 2 || !is_file(dirname(__DIR__, 2)."/usfi/bner/".$profile["username"].".png")) return null;
            $row = $this->api->db("SELECT links FROM channel_banners WHERE username = :u", false, ["u" => $profile["username"]]);
            $links = ($row["count"] ?? 0) > 0 ? json_decode((string)$row["data"]["links"], true) : null;
            if (!is_array($links)) return null;

            $areas = [];
            foreach ($links as $link) {
                $areas[] = ["href" => preg_match('~^https?://~i', (string)($link["href"] ?? "")) ? $link["href"] : "", "width" => (float)($link["width"] ?? 0), "height" => (float)($link["height"] ?? 0), "left" => (float)($link["left"] ?? 0), "top" => (float)($link["top"] ?? 0)];
            }
            return ["image" => $profile["username"], "version" => (int)$profile["banner_version"], "links" => $areas];
        }

        /* Why a channel is banned: the display name and the reasons the moderators gave */
        private function banReasons(array $profile): array {
            $reasons = [];
            preg_match_all('/\[(\d+?)\]/', (string)$profile["ban_reasons"], $found);
            foreach ($found[1] as $id) {
                $reason = $this->api->db("SELECT reason FROM ban_reasons WHERE id = :id", false, ["id" => $id]);
                if (($reason["count"] ?? 0) == 1) $reasons[] = $reason["data"]["reason"].".";
            }
            return ["reasons" => $reasons];
        }

        /* BBCode of the custom box (the text is escaped first; links and pictures only over http/https) */
        private function custombb(string $text): string {
            $find = [
                '~\[b\](.*?)\[/b\]~s', '~\[i\](.*?)\[/i\]~s', '~\[u\](.*?)\[/u\]~s', '~\[marquee\](.*?)\[/marquee\]~s',
                '~\[left\](.*?)\[/left\]~s', '~\[center\](.*?)\[/center\]~s', '~\[right\](.*?)\[/right\]~s', '~\[quote\](.*?)\[/quote\]~s',
                '~\[size=(\d{1,3})\](.*?)\[/size\]~s', '~\[color=(\#?\w{1,20})\](.*?)\[/color\]~s',
                '~\[url=(https?://[^\]\s]*?)\](.*?)\[/url\]~s', '~\[img\](https?://[^\s\[]*?\.(?:jpg|jpeg|gif|png|bmp))\[/img\]~s',
                '~\[blink=(\d+(?:\.\d+)?)\](.*?)\[/blink\]~s', '~\[twitter=(\w{1,15})\](.*?)\[/twitter\]~s',
            ];
            $replace = [
                '<b>$1</b>', '<i>$1</i>', '<span style="text-decoration:underline;">$1</span>', '<marquee>$1</marquee>',
                '<div style="text-align:left">$1</div>', '<div style="text-align:center">$1</div>', '<div style="text-align:right">$1</div>', '<pre>$1</pre>',
                '<span style="font-size:$1px;">$2</span>', '<span style="color:$1;">$2</span>',
                '<a href="$1" rel="nofollow" target="_blank">$2</a>', '<img src="/displayimage?url=$1" style="width:200px" alt="">',
                '<span style="animation: blinker $1s linear infinite;">$2</span>',
                '<a class="twitter-timeline" data-height="600" data-dnt="true" href="https://twitter.com/$1">Tweets by $1</a> <script async src="//platform.twitter.com/widgets.js" charset="utf-8"></script>',
            ];
            return preg_replace($find, $replace, nl2br(htmlspecialchars($text)));
        }

        private function rgbaOf(?string $colour, float $opacity): string {
            $colour = $colour ?: "ffffff";
            if (strlen($colour) == 3) $colour = $colour[0].$colour[0].$colour[1].$colour[1].$colour[2].$colour[2];
            return "rgba(".hexdec(substr($colour, 0, 2)).",".hexdec(substr($colour, 2, 2)).",".hexdec(substr($colour, 4, 2)).",$opacity)";
        }

        /* Channel version 2: the main page, and the full lists of subscribers and subscriptions */
        private function playnav(array $args, string $page, array $get): array {
            $profile = $args["profile"];
            $owner = $args["owner"];
            $me = ["u" => $profile["displayname"]];
            $none = ["count" => 0, "data" => []];
            // /user/<name>/<number> is a page of the channel comments
            $commentPage = ctype_digit($page) ? max((int)$page, 1) : 1;
            $page = in_array($page, ["subscribers", "subscriptions", "friends"]) ? $page : "index";
            $args["page"] = $page;
            $args["page_type"] = "Channels";
            $args["comment_page"] = $commentPage;
            $args["has_background"] = strlen((string)($profile["cover"] ?? "")) > 0;
            $website = explode("|", explode(",", (string)$profile["website"])[0])[0];
            $args["website"] = preg_match('~^https?://~i', $website) ? $website : null;
            $args["honors"] = $this->honors($profile);
            $args["style"] = $this->style2($profile);
            if ($owner) $args += $this->editorVars($profile);
            $args["snow"] = !empty($profile["snow"]);
            $args["mondo"] = !empty($profile["mondo"]);

            $args["favorites"] = $this->videos("status > 1 AND url IN (SELECT url FROM video_favorites WHERE favorite_by = :u)", $me, "uploaded_on DESC");

            // Banned channels are left out; the boxes of the main page show a few, the full pages are paged
            $rows = $this->rowsOf($profile);
            $args["rows"] = $rows;
            $lists = ["subscribers" => [self::SUBSCRIBERS, 7 * $rows["subscribers"]], "subscriptions" => [self::SUBSCRIPTIONS, 7 * $rows["subscriptions"]], "friends" => [self::FRIENDS, 3 * $rows["friends"]]];
            $perPage = 48;
            foreach ($lists as $name => [$sql, $box]) {
                $params = ["u" => $profile["username"]];
                if ($page == "index") {
                    $args[$name] = $this->rows("$sql LIMIT 0, $box", $params);
                } else if ($page == $name) {
                    $total = $this->count("SELECT count(*) AS c FROM ($sql) AS t", $params);
                    $args["pagesNum"] = max((int)ceil($total / $perPage), 1);
                    $number = (int)($get["p"] ?? 1);
                    $args["pageNum"] = $number >= 1 && $number <= $args["pagesNum"] ? $number : 1;
                    $args[$name] = $this->rows("$sql LIMIT ".($perPage * ($args["pageNum"] - 1)).", $perPage", $params);
                } else {
                    $args[$name] = $none;
                }
            }

            if ($page == "index") {
                $this->removeFeedItem($args, $get);
                $args["comments"] = $none;
                if ($profile["c_comments"]) {
                    $args["comments"] = $this->rows("SELECT c.id, c.by_user, u.displayname, c.comment, c.date FROM channel_comments c LEFT JOIN users u ON u.username = c.by_user WHERE c.on_channel = :u ORDER BY c.id DESC LIMIT ".(10 * ($commentPage - 1)).", 10", $me);
                    $args["comment_pages"] = max((int)ceil((int)$profile["channel_comments"] / 10), 1);
                }
                $args["recent"] = $profile["c_recent"] ? $this->activity($profile) : $none;
                $args["custom_html"] = (new \Parsedown())->text($this->custombb((string)$profile["custom"]));
                $privacy = (int)$profile["channel_comment_privacy"];
                $args["can_comment"] = $args["authorized"] && $args["activated"] && !$args["is_blocked"] && !$args["has_blocked"] && ($privacy == 0 || ($privacy == 1 && ($owner || $args["friend_status"] == 1)));
                $args += $this->arrangement($profile, $owner);
                $args["featured_channels_title"] = $profile["featured_title"] ?: "Featured Channels";
            }
            return ["nouveau/2/$page.html", $args];
        }

        /* Boxes of the main page: the modules of each column in the owner's order, the column (0 left, 1 right) each of them is in and which of them are shown */
        private function arrangement(array $profile, bool $owner): array {
            $place = ["cu" => (int)$profile["custom_d"], "re" => (int)$profile["recent_d"], "ft" => (int)$profile["featured_d"] ? 0 : 1, "s2" => (int)$profile["subscriber_d"], "s1" => (int)$profile["subscription_d"], "fr" => (int)$profile["friends_d"], "co" => (int)$profile["channel_d"]];
            $shown = [
                "cu" => (int)$profile["partner"] == 1 && $profile["c_custom"] && ($profile["custom"] != "" || $owner),
                "re" => (bool)$profile["c_recent"],
                "ft" => $profile["c_featured_channels"] && ($profile["featured_channels"] != "" || $owner),
                "s2" => $profile["c_subscriber"] && $profile["subscribers"] > 0,
                "s1" => $profile["c_subscription"] && $profile["subscriptions"] > 0,
                "fr" => $profile["c_friend"] && $profile["friends"] > 0,
                "co" => (bool)$profile["c_comments"],
            ];
            $modules = [];
            foreach (["left" => "modules_vertical_l", "right" => "modules_vertical_r"] as $side => $column) {
                $modules[$side] = array_values(array_unique(array_filter(explode(",", (string)$profile[$column]), fn($code) => isset($place[$code]))));
            }
            $visible = [];
            foreach (["left" => 0, "right" => 1] as $side => $column) {
                $visible[$side] = array_values(array_filter($modules[$side], fn($code) => !empty($shown[$code]) && $place[$code] == $column));
            }
            return ["place" => $place, "shown" => $shown, "modules" => $modules, "visible" => $visible];
        }

        private function rowsOf(array $profile): array {
            return ["subscribers" => min(max((int)($profile["subscribers_rows"] ?? 2), 1), 3), "subscriptions" => min(max((int)($profile["subscriptions_rows"] ?? 2), 1), 3), "friends" => min(max((int)($profile["friends_rows"] ?? 2), 1), 3)];
        }

        /* The colours of the theme of a channel as BitView's editor knows them: a preset by name or the custom colours of the channel */
        private function themeColors(array $profile): array {
            $name = array_flip(self::THEME_IDS)[(int)($profile["theme"] ?? 0)] ?? "Custom";
            $hex = fn($key, $default) => preg_match('/^[0-9a-f]{3}([0-9a-f]{3})?$/i', (string)($profile[$key] ?? "")) ? (string)$profile[$key] : $default;
            if (isset(self::THEMES[$name])) {
                [$bg, $wrapper, $wrapperText, $wrapperLink, $box, $title, $link, $body, $font] = self::THEMES[$name];
            } else {
                [$bg, $wrapper, $wrapperText, $wrapperLink, $box, $title, $link, $body] = [$hex("bg", "CCCCCC"), $hex("h_head", "999999"), $hex("h_in_fnt", "000000"), $hex("h_head_fnt", "0000cc"), $hex("n_in", "eeeeff"), $hex("n_head_fnt", "000000"), $hex("links", "0000cc"), $hex("n_in_fnt", "333333")];
                $font = self::FONTS[(int)($profile["font"] ?? 0)] ?? "Arial";
            }
            $custom = !isset(self::THEMES[$name]);
            return ["name" => $name, "bg" => $bg, "wrapper" => $wrapper, "wrapperText" => $wrapperText, "wrapperLink" => $wrapperLink, "box" => $box, "title" => $title, "link" => $link, "body" => $body, "font" => $font,
                "wrapperOpacity" => $custom ? max(0, min(100, 100 - (int)($profile["n_trans"] ?? 0))) : 100, "boxOpacity" => $custom ? max(0, min(100, 100 - (int)($profile["h_trans"] ?? 0))) : 100];
        }

        /* #RRGGBB (or #RGB) as rgba() with the given opacity (0 to 100); a solid colour when it is fully opaque */
        private function withOpacity(string $hex, int $opacity): string {
            $hex = ltrim($hex, "#");
            if (strlen($hex) == 3) $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
            if ($opacity >= 100) return "#".$hex;
            return "rgba(".hexdec(substr($hex, 0, 2)).", ".hexdec(substr($hex, 2, 2)).", ".hexdec(substr($hex, 4, 2)).", ".($opacity / 100).")";
        }

        /* The theme of a channel 2 page: the same rules BitView's editor previews while a colour is being picked (js/channel2.js) */
        private function style2(array $profile): string {
            $t = $this->themeColors($profile);
            $wrapper = $this->withOpacity($t["wrapper"], $t["wrapperOpacity"]);
            $box = $this->withOpacity($t["box"], $t["boxOpacity"]);
            $positions = [1 => "top", 2 => "center", 3 => "bottom"];
            $cover = $this->cover($profile);
            $image = $cover ? "background-image: url(\"".strtr($cover, ["'" => "%27", "(" => "%28", ")" => "%29", '"' => "%22", " " => "%20"])."\");" : "";
            $radius = max(0, min(9, (int)($profile["chn_radius"] ?? 0)));
            $avatar = max(0, min(9, (int)($profile["avt_radius"] ?? 0)));
            $font = '"'.$t["font"].'", Arial, sans-serif';
            [$bg, $wr, $wt, $wl, $bx, $ti, $li, $bo] = ["#".$t["bg"], $wrapper, "#".$t["wrapperText"], "#".$t["wrapperLink"], $box, "#".$t["title"], "#".$t["link"], "#".$t["body"]];
            $wsolid = "#".$t["wrapper"]; $bsolid = "#".$t["box"];

            return "#channel-body { background-color: $bg !important; $image background-repeat: ".((int)($profile["bg_repeat"] ?? 0) >= 2 ? "repeat" : "no-repeat")."; background-position: ".($positions[(int)($profile["bg_position"] ?? 1)] ?? "top")."; background-size: ".(!empty($profile["bg_stretch"]) ? "100% auto" : "auto")."; background-attachment: ".(!empty($profile["bg_fixed"]) ? "fixed" : "scroll")." }\n"
                .".outer-box {background-color: $wr !important;} .outer-box-bg-color {background-color: $wr !important;} .outer-box-bg-as-border {border-color: $wr !important;} .playnav-item .selector, .outer-box-bg-color, .outer-box {background-color: $wr !important;} #playnav-chevron {border-left-color: $wr !important;} #masthead-container { border-bottom: 3px solid $wsolid !important }\n"
                .".outer-box {color: $wt !important;} .outer-box-bg-color {color: $wt !important;} .outer-box-color {color: $wt !important;} .outer-box-color-as-border-color {border-color: $wt !important;} .panel-tab-selected .playnav-bottom-link > a {color: $wt !important;}\n"
                .".playnav-bottom-link > a {color: $wl !important;}\n"
                .".inner-box {background-color: $bx !important;} .inner-box-colors {background-color: $bx !important;} .inner-box-bg-color {background-color: $bx !important;} .panel-tab-selected .panel-tab-indicator-arrow {border-bottom-color: $bsolid !important;} #playnav-video-panel-loading {background-color: $bsolid !important;} a.view-button-selected .a, .view-button:hover .a { background-color: $bsolid !important; } .view-button .tri { border-left-color: $bsolid !important; } a.view-button-selected .tri { border-top-color: $bsolid !important; border-bottom-color: $bsolid !important; } a.view-button-selected .tri, .view-button:hover .tri {border-top-color: $bsolid !important;border-bottom-color: $bsolid !important;background-color: $bsolid !important;} #playnav-navbar a.navbar-tab-selected, #playnav-navbar a.navbar-tab:hover {color: $bsolid !important;}\n"
                .".title-text-color {color: $ti !important;} a.title-text-color, .title-text-color a {color: $ti !important;} a.view-button-selected, a.view-button:hover, #playnav-navbar a.navbar-tab-selected, #playnav-navbar a.navbar-tab:hover { background-color: $ti !important; } a.view-button-selected .tri, a.view-button:hover .tri {border-left-color: $ti !important;}\n"
                .".outer-box .inner-box-bg-color a {color: $li;}.outer-box .inner-box-link-color {color: $li !important;}.outer-box a {color: $li;}.view-button .a {background-color: $li;}.view-button .tri {background-color: $li;}.view-button .tri {border-top-color: $li;border-bottom-color: $li;}.link-as-border-color {border-color: $li !important;}.channel-cmd {border-bottom-color: $li !important;}.outer-box .inner-box a, .outer-box .inner-box-colors a {color: $li;}\n"
                .".outer-box .playnav-bottom-link a, #user_playlist_navigator .outer-box a {color: $wl;}\n"
                ."a.inner-box-color-as-link, .inner-box-colors .playnav-show .show-facets .show-mini-description, .inner-box-color, .inner-box {color: $bo !important;} .inner-box-colors {color: $bo !important;}\n"
                ."body, #channel-body {font-family: $font !important;} .outer-box .inner-box a, .outer-box .inner-box-colors a {font-family: $font !important;}\n"
                .".outer-box, .inner-box, .inner-box-bg-color, .inner-box-colors {border-radius: {$radius}px !important;} .user-thumb-xlarge, .user-thumb-large, .user-thumb-xlarge img, .user-thumb-large img {border-radius: {$avatar}px !important;}\n"
                ."#page #masthead-container { border-bottom: 3px solid $wsolid; }\n"
                ."#promos, #footer, #copyright { display: none; }\n";
        }

        /* Values the editor bar of a channel (BitView's custom.php) works with, named as BitView names them */
        private function editorVars(array $profile): array {
            $t = $this->themeColors($profile);
            $fonts = array_flip(self::FONTS);
            $custom = $t["name"] == "Custom";
            $repeat = (int)($profile["bg_repeat"] ?? 0) >= 2 ? 1 : 0;
            $info = [
                "c_theme" => $t["name"], "c_font" => $t["font"], "c_background" => $t["bg"], "c_highlight_inner" => $t["wrapper"], "c_link_color" => $t["link"], "c_normal_inner" => $t["box"], "c_normal_font" => $t["body"], "c_title_font" => $t["title"],
                "c_background_image" => strlen((string)($profile["cover"] ?? "")) > 0, "c_background_image_repeat" => $repeat,
                "c_videos_box" => (int)$profile["c_videos"], "c_favorites_box" => (int)$profile["c_favorites"], "c_playlists_box" => (int)$profile["c_playlists"], "c_all" => (int)$profile["c_all"],
                "c_featured_video" => (string)($profile["featured_n_url"] ?? ""), "c_autoplay" => 1,
                "c_comments_box" => (int)$profile["c_comments"], "c_friends_box" => (int)$profile["c_friend"], "c_bulletins_box" => (int)$profile["c_featured_channels"], "c_ratings_box" => (int)$profile["c_recent"],
                "c_subscribers_box" => (int)$profile["c_subscriber"], "c_subscriptions_box" => (int)$profile["c_subscription"], "c_custom_box" => (int)$profile["c_custom"],
                "c_chn_radius" => max(0, min(9, (int)($profile["chn_radius"] ?? 0))), "c_avt_radius" => max(0, min(9, (int)($profile["avt_radius"] ?? 0))),
                "i_title" => (string)$profile["channel_title"], "i_tags" => (string)($profile["channel_tags"] ?? ""), "type" => (int)$profile["channel_type"],
            ];
            $types = [0 => "Default"] + (!empty($profile["is_admin"]) ? self::CHANNEL_TYPES : array_filter(self::CHANNEL_TYPES, fn($key) => $key > 0, ARRAY_FILTER_USE_KEY));
            $videos = $this->rows("SELECT url, title FROM videos WHERE uploaded_by = :u AND status > 1 AND privacy = 0 ORDER BY uploaded_on DESC", ["u" => $profile["displayname"]]);
            return [
                "bv" => $info, "countries" => $this->api->countries(), "channel_types" => $types, "videos_list" => $videos["data"],
                "c" => ["backgroundColor" => $t["bg"], "wrapperColor" => $t["wrapper"], "wrapperTextColor" => $t["wrapperText"], "wrapperLinkColor" => $t["wrapperLink"], "boxBackgroundColor" => $t["box"], "titleTextColor" => $t["title"], "linkColor" => $t["link"], "bodyTextColor" => $t["body"], "font" => $t["font"], "repeat" => $repeat],
                "custom_theme" => $custom ? [["background_color" => $t["bg"], "wrapper_color" => $t["wrapper"], "wrapper_text_color" => $t["wrapperText"], "wrapper_link_color" => $t["wrapperLink"], "box_background_color" => $t["box"], "title_text_color" => $t["title"], "link_color" => $t["link"], "body_text_color" => $t["body"], "wrapper_opacity" => $t["wrapperOpacity"] / 100, "box_opacity" => $t["boxOpacity"] / 100, "font" => $t["font"], "background_repeat_check" => $repeat]] : [],
            ];
        }

        /* Channel 2 (Playnav) backend: POST /profile?action_ajax=1&user=NAME with messages=[{type, request: {method, params}}], answered as "while(1);" + a JSON list of {type, success, data} */
        public function ajax(string $raw, array $session, callable $render): string {
            parse_str($raw, $form);
            $messages = json_decode((string)($form["messages"] ?? "[]"), true);
            $profile = $this->profile();
            $answers = [];
            foreach (is_array($messages) ? $messages : [] as $message) {
                $type = (string)($message["request"]["method"] ?? $message["type"] ?? "");
                $params = (array)($message["request"]["params"] ?? []);
                try {
                    if (!$profile) throw new \Exception("This channel does not exist");
                    $answers[] = ["type" => $type, "success" => true, "data" => $this->box($type, $params, $this->prepare($profile), $session, $render)];
                } catch (\Throwable $e) {
                    $html = '<div class="error" style="padding:8px">'.htmlspecialchars($e->getMessage()).'</div>';
                    $data = str_starts_with($type, "load_popup") ? ["html" => $html] : (str_starts_with($type, "load_playlist") ? $html : ["error" => $e->getMessage()]);
                    $answers[] = ["type" => $type, "success" => false, "code" => "ERROR", "error" => $e->getMessage(), "data" => $data];
                }
            }
            return "while(1);".json_encode($answers, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        }

        /* One call of the Playnav: the lists of videos, the panels under the player and the data of the video being played */
        private function box(string $method, array $params, array $profile, array $session, callable $render) {
            $viewer = $session["user"] ?? [];
            $signed = (int)($viewer["id"] ?? -1) > 0;
            $owner = $signed && ($viewer["username"] ?? null) === $profile["username"];
            $me = ["u" => $profile["displayname"]];
            $shared = ["handle" => $this->handle(), "profile" => $profile, "session" => $session, "owner" => $owner];
            $sorts = [
                "date" => "uploaded_on DESC",
                "popularity" => "displayviews DESC",
                "rating" => "(`1_star` + 2 * `2_star` + 3 * `3_star` + 4 * `4_star` + 5 * `5_star`) / GREATEST(1, `1_star` + `2_star` + `3_star` + `4_star` + `5_star`) DESC",
            ];
            $uploads = "status > 1 AND uploaded_by = :u".($owner ? "" : " AND privacy = 0");
            $favorites = "status > 1 AND privacy = 0 AND url IN (SELECT url FROM video_favorites WHERE favorite_by = :u)";
            $columns = self::RATED_COLUMNS.", uploaded_by";

            switch ($method) {
                case "load_playlist":
                case "load_playlist_videos_multi": {
                    $name = (string)($params["playlist_name"] ?? "uploads");
                    $sort = isset($sorts[(string)($params["playlist_sort"] ?? "")]) ? (string)$params["playlist_sort"] : "date";
                    $query = mb_substr(trim((string)($params["query"] ?? "")), 0, 64);
                    if ($name == "playlists") {
                        $lists = $this->rows("SELECT purl, title, description FROM playlists WHERE created_by = :u AND status = 1 ORDER BY created_on DESC", $me);
                        return $render("nouveau/2/pages/playlists.html", $shared + ["playlists" => $lists["data"]]);
                    }
                    $where = $name == "favorites" ? $favorites : $uploads;
                    $order = $name == "favorites" ? "(SELECT f.date FROM video_favorites f WHERE f.url = videos.url AND f.favorite_by = :u) DESC" : $sorts[$sort];
                    $values = $me;
                    if ($query != "" && $name != "favorites") { $where .= " AND title LIKE :q"; $values["q"] = "%".$query."%"; }
                    $videos = $this->videos($where, $values, $order, $name == "all" ? 50 : 200, 0, $columns);
                    $page = in_array($name, ["uploads", "favorites", "all"]) ? $name : "uploads";
                    return $render("nouveau/2/pages/$page.html", $shared + ["videos" => $videos["data"], "sort" => $sort, "query" => $query]);
                }
                case "get_video_metadata_ajax":
                case "load_popup_info":
                case "load_popup_comments":
                case "load_popup_share":
                case "load_popup_favorite":
                case "load_popup_flag":
                case "load_popup_playlists": {
                    $url = (string)($params["video_id"] ?? "");
                    $found = $this->videos("status > 1 AND url = :v AND (uploaded_by = :u OR url IN (SELECT url FROM video_favorites WHERE favorite_by = :u)) AND (privacy = 0 OR uploaded_by = :owner)", ["v" => $url, "u" => $profile["displayname"], "owner" => $owner ? $profile["displayname"] : ""], "uploaded_on DESC", 1, 0, $columns);
                    if ($found["count"] == 0) throw new \Exception("This video is not available");
                    $video = $found["data"][0];
                    $args = $shared + ["video" => $video];
                    if ($method == "get_video_metadata_ajax") {
                        return [
                            "swf_args" => ["video_id" => $video["url"]],
                            "info_panel_html" => $render("nouveau/2/popup/info.html", $args),
                            "js_exec" => "if (window.vlChannelPlay) vlChannelPlay(".json_encode($video["url"]).", ".(int)$video["length"].");",
                        ];
                    }
                    $panel = substr($method, strlen("load_popup_"));
                    if ($panel == "comments") {
                        $args["comments"] = $this->rows("SELECT * FROM video_comments WHERE url = :v AND reply_to = 0 ORDER BY date_sent DESC LIMIT 0, 20", ["v" => $url]);
                    } else if ($panel == "favorite") {
                        $args["favorited"] = $signed && $this->count("SELECT count(*) AS c FROM video_favorites WHERE url = :v AND favorite_by IN (:a, :b)", ["v" => $url, "a" => $viewer["username"], "b" => $viewer["displayname"] ?? $viewer["username"]]) > 0;
                    }
                    return ["html" => $render("nouveau/2/popup/$panel.html", $args)];
                }
                default: throw new \Exception("Unknown request: $method");
            }
        }

        /* Where the channel stands among all channels (top 50 only): most subscribed and most viewed, overall, in its country and among partners */
        private function honors(array $profile): array {
            $scopes = [
                "" => [],
                " - ".$profile["country"] => $profile["country_code"] != "" ? ["a.country = :country", ["country" => $profile["country_code"]]] : null,
                " - Partners" => (int)$profile["partner"] > 0 ? ["a.partner > 0", []] : null,
            ];
            $metrics = ["subscribers" => "Most Subscribed", "video_views" => "Most Viewed"];

            $honors = [];
            foreach ($metrics as $column => $title) {
                if ((int)$profile[$column] <= 0) continue;
                foreach ($scopes as $suffix => $scope) {
                    if ($scope === null) continue;
                    $rank = 1 + $this->count("SELECT count(*) AS c FROM users a WHERE a.banned = 0 AND a.$column > :value".($scope ? " AND ".$scope[0] : ""),
                        ["value" => $profile[$column]] + ($scope[1] ?? []));
                    if ($rank <= 50) $honors[] = ["rank" => $rank, "text" => "$title (All Time)$suffix", "href" => "/channels?c=".($suffix == " - Partners" ? 9 : 8)."&o=".($column == "subscribers" ? "ms" : "mv")."&t=2"];
                }
            }
            return $honors;
        }

        /* Friendship of the viewer with the channel: 0 none, 1 friends, 2 invited by the viewer, 3 invited by the channel */
        private function friendStatus(array $args): int {
            if (!$args["authorized"] || $args["owner"]) return 0;
            $found = $this->api->db("SELECT status, by_user FROM friends WHERE (friend_1 = :v AND friend_2 = :u) OR (friend_1 = :u AND friend_2 = :v)", false, ["v" => $args["user"], "u" => $args["profile"]["username"]]);
            if (($found["count"] ?? 0) < 1) return 0;
            $row = isset($found["data"]["status"]) ? $found["data"] : $found["data"][0];
            return $row["status"] != 0 ? 1 : ($row["by_user"] === $args["user"] ? 2 : 3);
        }

        /* Channel version 3 */
        private function cosmicPanda(array $args, string $page, array $get): array {
            $profile = $args["profile"];
            $me = ["u" => $profile["displayname"]];

            $args["two_columns"] = true;
            $args["video_count"] = $this->count("SELECT count(*) AS c FROM videos WHERE uploaded_by = :u AND status >= 1", $me);
            $args["playlist_count"] = $this->count("SELECT count(*) AS c FROM playlists WHERE created_by = :u", $me);
            $args["bg_color"] = ($profile["bg"] == "f9f9f9") ? "transparent" : "#".$profile["bg"];
            $args["bg_cover"] = $this->cover($profile);
            $args = $this->flash($args);

            $page = $this->template(3, $page) ?? "index";
            if (in_array($page, ["featured", "index"])) $page = "index";

            switch ($page) {
                case "index": {
                    $args["videos"] = $args["videos"] ?? ["count" => 0, "data" => []];
                    break;
                }
                case "videos": {
                    if ($args["video_count"] == 0 && $args["playlist_count"] == 0) { $page = "index"; break; }

                    $args["two_columns"] = false;
                    $args["view"] = $view = max((int)($get["view"] ?? 0), 0);
                    $args["sort"] = $sort = strtolower($get["sort"] ?? "") ?: "dd";

                    if ($view == 0) {
                        $search = trim($get["query"] ?? "");
                        $args["search"] = $search != "";
                        $args["search_query"] = $search;

                        $perPage = 30;
                        $args["pagesNum"] = max((int)ceil($args["video_count"] / $perPage), 1);
                        $number = (int)($get["p"] ?? 1);
                        $args["pageNum"] = $number >= 1 && $number <= $args["pagesNum"] ? $number : 1;

                        $where = "status > 1 AND uploaded_by = :u";
                        $params = $me;
                        if ($search != "") {
                            $where .= " AND (title LIKE :q OR description LIKE :q)";
                            $params["q"] = "%".$search."%";
                        }
                        $args["videos"] = $this->videos($where, $params, $this->order($sort, true), $perPage, $perPage * ($args["pageNum"] - 1));

                        if ($args["videos"]["count"] == 0 && $args["playlist_count"] > 0) {
                            header("Location: /user/".$profile["displayname"]."/videos?view=1");
                            exit;
                        }
                    } else if ($view == 1) {
                        $playlists = $this->rows("SELECT * FROM playlists WHERE created_by = :u ORDER BY created_on ".($sort == "da" ? "ASC" : "DESC"), $me);
                        foreach ($playlists["data"] as $i => $playlist) {
                            $playlists["data"][$i]["videos"] = $this->rows("SELECT url, position FROM playlists_videos WHERE purl = :p ORDER BY position ASC", ["p" => $playlist["purl"]]);
                        }
                        $args["playlists"] = $playlists["data"];
                    }
                    break;
                }
                case "feed": {
                    $args["filter"] = (int)($get["filter"] ?? 0) >= 1 ? (int)$get["filter"] : 2;
                    $this->removeFeedItem($args, $get);

                    if ($args["filter"] == 1) {
                        $args["comments"] = $this->rows("SELECT * FROM channel_comments WHERE on_channel = :u ORDER BY id DESC", $me);
                    } else {
                        $args["bulletins"] = $this->rows("SELECT * FROM bulletins WHERE by_user = :u ORDER BY id DESC", $me);
                    }
                    break;
                }
            }

            $args["page"] = $page;
            return ["nouveau/3/$page.html", $args];
        }

        /* Channel version 4 */
        private function one(array $args, string $page, array $get): array {
            $profile = $args["profile"];
            $me = ["u" => $profile["displayname"]];

            $page = $this->template(4, $page) ?? "index";
            $args["bg_cover"] = $this->cover($profile);
            $args["flow"] = ($get["flow"] ?? "") == "list" ? "list" : "grid";
            $args["sort"] = $sort = strtolower($get["sort"] ?? "") ?: "dd";
            $args["featuredblock"] = "true";
            $order = $this->order($sort, true);

            switch ($page) {
                case "index": {
                    $args["videos"] = $this->videos("status > 1 AND title LIKE :q AND uploaded_by = :u", $me + ["q" => "%".($get["query"] ?? "")."%"], "uploaded_on DESC", 5);
                    if ($args["videos"]["count"] > 0) {
                        $args["featured_video"] = $args["videos"]["data"][0] + ["autoplay" => 1, "uploaded" => $args["videos"]["data"][0]["uploaded_on"]];
                    }
                    $args["sections"] = $this->sections($profile, $args["handle"], $args["owner"]);
                    if ($args["owner"]) {
                        $args["all_playlists"] = $this->rows("SELECT purl, title FROM playlists WHERE created_by = :u ORDER BY created_on DESC", $me);
                        $args["owner_videos"] = $this->videos("status > 1 AND uploaded_by = :u", $me, "uploaded_on DESC", 50, 0, "url, title");
                    }
                    break;
                }
                case "videos": {
                    $args["featuredblock"] = "false";
                    $args["favorites_count"] = $this->count("SELECT count(*) AS c FROM video_favorites WHERE favorite_by = :u", $me);

                    $view = (int)($get["view"] ?? 0);
                    $favorites = fn() => $this->videos("status > 1 AND url IN (SELECT url FROM video_favorites WHERE favorite_by = :u)", $me, $order);

                    if ($view == 2) {
                        $args["view"] = "favorite";
                        $args["viewn"] = $view;
                        $args["videos"] = $favorites();
                        if ($args["videos"]["count"] == 0) { header("Location: /user/".$profile["displayname"]."/videos"); exit; }
                    } else {
                        $args["view"] = $view == 57 ? "all" : "uploads";
                        if ($view == 57) $args["favorites"] = $favorites();
                        $args["videos"] = $this->videos("status > 1 AND uploaded_by = :u", $me, $order);
                    }
                    break;
                }
                case "playlists": {
                    $args["featuredblock"] = "false";
                    $args["playlists"] = $this->rows("SELECT p.*, (SELECT count(*) FROM playlists_videos v WHERE v.purl = p.purl) AS count FROM playlists p WHERE p.created_by = :u", $me);
                    foreach ($args["playlists"]["data"] as $i => $playlist) {
                        $first = $this->api->db("SELECT * FROM playlists_videos WHERE purl = :p ORDER BY position ASC LIMIT 1", false, ["p" => $playlist["purl"]]);
                        $args["playlists"]["data"][$i]["videos"] = ($first["count"] ?? 0) > 0 ? $first["data"] : $first;
                    }
                    break;
                }
                case "community": {
                    $args["featuredblock"] = "false";
                    /* Community: the posts (bulletins) of the channel, as in 2018 */
                    $this->removeFeedItem($args, $get, $args["handle"]."/community");
                    $args["shown"] = $args["owner"] || $profile["c_recent"];
                    $args["posts"] = $args["shown"] ? $this->rows("SELECT * FROM bulletins WHERE by_user = :u ORDER BY id DESC LIMIT 50", $me) : ["count" => 0, "data" => []];
                    break;
                }
                case "discussion": {
                    /* Discussion: the comments left on the channel, separate from the posts */
                    $args["featuredblock"] = "false";
                    $this->removeFeedItem($args, $get, $args["handle"]."/discussion");
                    $args["shown"] = $args["owner"] || $profile["c_comments"];
                    $args["comments"] = $args["shown"] ? $this->rows("SELECT channel_comments.*, COALESCE(users.displayname, channel_comments.by_user) AS author FROM channel_comments LEFT JOIN users ON users.username = channel_comments.by_user WHERE channel_comments.on_channel = :u ORDER BY channel_comments.id DESC LIMIT 100", $me) : ["count" => 0, "data" => []];
                    $args["can_comment"] = $args["shown"] && $args["authorized"] && $args["activated"] && !$args["is_blocked"] && !$args["has_blocked"];
                    break;
                }
                case "channels": {
                    $args["featuredblock"] = "false";
                    $featured = array_filter(explode(",", (string)$profile["featured_channels"]));

                    if ($featured) {
                        $args["multiple"] = true;
                        $args["view"] = (int)($get["view"] ?? 60) ?: 60;
                    } else {
                        $args["multiple"] = false;
                        $args["view"] = 23;
                        $subscriptions = $this->rows("SELECT subscription FROM subscriptions WHERE subscriber = :u", ["u" => $profile["username"]]);
                        $featured = array_column($subscriptions["data"], "subscription");
                    }
                    $args["channels"] = array_values(array_filter(array_map([$this, "card"], $featured)));
                    break;
                }
            }

            return ["nouveau/4/$page.html", $args];
        }

        /* Channel card (name, subscribers, videos...) by username or display name, null if there is no such channel */
        /* A channel as the lists of channels show it, with what the signed in viewer has to do with it (subscribed, own) */
        private function card(string $name): ?array {
            $me = $this->api->session()["user"] ?? [];
            $signed = (int)($me["id"] ?? -1) > 0;
            $card = $this->api->db("SELECT username, displayname, channel_title, video_views, channel_description, partner, is_admin, is_mod,
                users.channel_views, (SELECT count(*) FROM subscriptions s WHERE s.subscription IN (users.username, users.displayname)) AS subscribers,
                (SELECT count(*) FROM videos v WHERE v.uploaded_by = users.displayname AND v.status > 0) AS videos,
                (SELECT count(*) FROM subscriptions m WHERE m.subscriber IN (:a, :b) AND m.subscription IN (users.username, users.displayname)) AS subscribed,
                (CASE WHEN users.username = :a THEN 1 ELSE 0 END) AS own
                FROM users WHERE username = :n OR displayname = :n", false, ["n" => $name, "a" => $signed ? $me["username"] : "", "b" => $signed ? ($me["displayname"] ?? $me["username"]) : ""]);
            if (($card["count"] ?? 0) != 1) return null;
            $card = $card["data"];
            $card["subscribed"] = (int)$card["subscribed"] > 0;
            $card["own"] = (int)$card["own"] == 1;
            $card["signed"] = $signed;
            return $card;
        }

        /* Removes a bulletin (channel owner only) or a comment (owner or its author) and goes back to the channel */
        /* Form token of the channel page */
        private function token(): string {
            return hash_hmac("sha256", (string)($_COOKIE["session"] ?? ""), "channel-form");
        }

        /**
         * Handles a form posted to the channel page (branding, bulletin, comment, featured playlists/channels).
         * Returns [message, colour] to show once the page is loaded again.
         */
        /**
         * Endpoints of the inline channel editor (BitView's /a/profile_new/*), for the owner of the channel only.
         * Returns [content type, body]; the saves answer {"response": "success"|"error"} like BitView does.
         */
        public function editor(string $action, array $get, array $post, array $files, array $session, callable $render): array {
            $json = fn(bool $ok) => ["application/json", json_encode(["response" => $ok ? "success" : "error"])];
            $viewer = $session["user"] ?? [];
            $profile = $this->profile();
            if (!$profile || (int)($viewer["id"] ?? -1) <= 0 || $viewer["username"] !== $profile["username"]) return $json(false);
            if (!hash_equals($this->token(), (string)($_SERVER["HTTP_X_CST"] ?? $post["cst"] ?? $get["cst"] ?? ""))) return $json(false);
            $update = function(array $set) use ($profile): bool {
                $sql = implode(", ", array_map(fn($column) => "$column = :$column", array_keys($set)));
                $result = $this->api->db("UPDATE users SET $sql WHERE id = :id", false, $set + ["id" => $profile["id"]]);
                $this->profile = null;
                return ($result["status"] ?? -1) >= 0;
            };
            $hex = fn($value) => preg_match('/^#?([0-9a-f]{3}|[0-9a-f]{6})$/i', trim((string)$value), $found) ? strtolower($found[1]) : null;
            $module = (string)($post["module"] ?? $get["module"] ?? "");
            $code = self::MODULE_CODES[$module] ?? null;
            $html = function(string $what, int $side = 0, string $show = "") use ($session, $render): string {
                $this->profile = null;
                [, $args] = $this->view("index", [], $session);
                return $render($what, $args + ["code" => $show, "side" => $side]);
            };

            switch ($action) {
                case "move_module_updown":
                    $other = self::MODULE_CODES[substr((string)($get["info"] ?? ""), 5)] ?? null;
                    if (!$code || !$other) return $json(false);
                    $column = ($get["side"] ?? "") == "main-channel-right" ? "modules_vertical_r" : "modules_vertical_l";
                    $list = explode(",", (string)$profile[$column]);
                    $one = array_search($code, $list); $two = array_search($other, $list);
                    if ($one === false || $two === false) return $json(false);
                    [$list[$one], $list[$two]] = [$list[$two], $list[$one]];
                    return $json($update([$column => implode(",", array_filter($list))]));

                case "move_module_leftright":
                    if (!$code) return $json(false);
                    $to = ($get["direction"] ?? "") == "left" ? 0 : 1;
                    $left = array_values(array_diff(explode(",", (string)$profile["modules_vertical_l"]), [$code, ""]));
                    $right = array_values(array_diff(explode(",", (string)$profile["modules_vertical_r"]), [$code, ""]));
                    if ($to == 0) array_unshift($left, $code); else array_unshift($right, $code);
                    $place = self::MODULE_PLACE[$code];
                    $moved = $update(["modules_vertical_l" => implode(",", $left), "modules_vertical_r" => implode(",", $right), $place => $code == "ft" ? ($to == 0 ? 1 : 0) : $to]);
                    if (!$moved) return ["text/html", ""];
                    return ["text/html", $html("nouveau/2/module.html", $to, $code)];

                case "changes_saved":
                    if ($module == "profile") return ["text/html", $html("nouveau/2/module.html", 0, "profile")];
                    if (!$code) return ["text/html", ""];
                    $this->profile = null;
                    $fresh = $this->profile();
                    $side = (int)$fresh[self::MODULE_PLACE[$code]];
                    if ($code == "ft") $side = $side ? 0 : 1;
                    return ["text/html", $html("nouveau/2/module.html", $side, $code)];

                case "reload_themes":
                    return ["text/html", $html("nouveau/2/_colors.html")];

                case "save_rows":
                    $columns = ["subscribers" => "subscribers_rows", "subscriptions" => "subscriptions_rows", "friends" => "friends_rows"];
                    if (!isset($columns[$module])) return $json(false);
                    return $json($update([$columns[$module] => min(max((int)($post["rows"] ?? 2), 1), 3)]));

                case "save_featured_channels":
                    $channels = [];
                    foreach (array_slice(array_filter(array_map("trim", explode(",", (string)($post["fc"] ?? "")))), 0, 8) as $channel) {
                        $found = $this->api->db("SELECT displayname FROM users WHERE displayname = :n OR username = :n", false, ["n" => $channel]);
                        if (($found["count"] ?? 0) != 1) return $json(false);
                        if (!in_array($found["data"]["displayname"], $channels)) $channels[] = $found["data"]["displayname"];
                    }
                    return $json($update(["featured_title" => mb_substr(trim((string)($post["fc_title"] ?? "")), 0, 64), "featured_channels" => implode(",", $channels)] + ($channels ? ["c_featured_channels" => 1] : [])));

                case "save_profile_info":
                    $flag = fn($key) => ($post[$key] ?? "") === "true" ? 1 : 0;
                    $text = fn($key, $length) => mb_substr(trim(strip_tags((string)($post[$key] ?? ""))), 0, $length);
                    $country = strtoupper(trim((string)($post["i_country"] ?? "")));
                    $set = ["a_name" => $flag("i_name_chk"), "a_age" => $flag("i_age_chk"), "a_reg" => $flag("i_joined_chk"), "a_last" => $flag("i_last_login_chk"), "a_subs" => $flag("i_subscribers_chk"), "a_subs2" => $flag("i_subscriptions_chk"),
                        "a_website" => $flag("i_website_chk"), "a_description" => $flag("i_description_chk"), "a_country" => $flag("i_country_chk"), "a_occupation" => $flag("i_occupation_chk"), "a_schools" => $flag("i_schools_chk"),
                        "a_interests" => $flag("i_interests_chk"), "a_movies" => $flag("i_movies_chk"), "a_music" => $flag("i_music_chk"), "a_books" => $flag("i_books_chk"),
                        "i_name" => $text("i_name", 30), "website" => $text("i_website", 128), "about" => $text("i_about", 500), "channel_description" => urlencode(mb_substr((string)($post["i_desc"] ?? ""), 0, 1000)),
                        "i_occupation" => $text("i_occupation", 128), "i_schools" => $text("i_schools", 128), "i_interests" => $text("i_interests", 128), "i_movies" => $text("i_movies", 128), "i_music" => $text("i_music", 128), "i_books" => $text("i_books", 128)];
                    if (isset($this->api->countries()[$country])) $set["country"] = $country;
                    return $json($update($set));

                case "save_theme":
                    $name = (string)($post["theme"] ?? "");
                    if (!isset(self::THEME_IDS[$name])) return $json(false);
                    $set = ["theme" => self::THEME_IDS[$name]];
                    $radius = fn($key, $default) => isset($post[$key]) && is_numeric($post[$key]) ? min(max((int)$post[$key], 0), 9) : $default;
                    $set["chn_radius"] = $radius("chn_radius", (int)$profile["chn_radius"]);
                    $set["avt_radius"] = $radius("avt_radius", (int)$profile["avt_radius"]);
                    if (isset(self::THEMES[$name])) {
                        [$bg, $wrapper, $wrapperText, $wrapperLink, $box, $title, $link, $body, $font] = self::THEMES[$name];
                        $opacity = [0, 0];
                    } else {
                        $colours = [];
                        foreach (["background_color", "wrapper_color", "wrapper_text_color", "wrapper_link_color", "box_background_color", "title_text_color", "link_color", "body_text_color"] as $key) {
                            if (($colours[] = $hex($post[$key] ?? "")) === null) return $json(false);
                        }
                        [$bg, $wrapper, $wrapperText, $wrapperLink, $box, $title, $link, $body] = $colours;
                        $font = (string)($post["font"] ?? "Arial");
                        $opacity = [(int)round((1 - min(max((float)($post["wrapper_opacity"] ?? 1), 0), 1)) * 100), (int)round((1 - min(max((float)($post["box_opacity"] ?? 1), 0), 1)) * 100)];
                    }
                    $set += ["bg" => $bg, "h_head" => $wrapper, "h_in_fnt" => $wrapperText, "h_head_fnt" => $wrapperLink, "n_in" => $box, "n_head_fnt" => $title, "links" => $link, "n_in_fnt" => $body,
                        "font" => array_flip(self::FONTS)[$font] ?? 0, "n_trans" => $opacity[0], "h_trans" => $opacity[1], "bg_repeat" => (int)($post["repeat_background"] ?? 0) == 1 ? 2 : 1];
                    return $json($update($set));

                case "upload_background_image":
                    $image = $files["file"] ?? null;
                    if (!$image || ($image["error"] ?? 1) !== 0 || !is_uploaded_file($image["tmp_name"]) || !@getimagesize($image["tmp_name"]) || $image["size"] > 512000) return $json(false);
                    return $json($update(["cover" => base64_encode(file_get_contents($image["tmp_name"]))]));

                case "delete_background_image":
                    return $json($update(["cover" => null]));
            }
            return $json(false);
        }

        public function post(array $post, array $files, array $session): array {
            $viewer = $session["user"] ?? [];
            $profile = $this->profile();
            if (!$profile) return ["This channel doesn't exist", "error"];
            if ((int)($viewer["id"] ?? -1) <= 0) return ["You must be logged in", "error"];
            if (empty($viewer["activated"])) return ["Please click on the activation link we sent to your email first", "error"];
            if (!hash_equals($this->token(), (string)($post["cst"] ?? ""))) return ["Your session has expired, please try again", "error"];

            $owner = $viewer["username"] === $profile["username"];
            $name = $profile["displayname"];
            $update = function(array $set) use ($profile): array {
                $sql = implode(", ", array_map(fn($column) => "$column = :$column", array_keys($set)));
                $result = $this->api->db("UPDATE users SET $sql WHERE id = :id", false, $set + ["id" => $profile["id"]]);
                return ($result["status"] ?? -1) < 0 ? [$result["message"] ?? "Something went wrong", "error"] : ["Your changes were saved", "success"];
            };
            $on = fn($key) => ($post[$key] ?? "") === "on" ? 1 : 0;

            // Channel 2 editor: Settings, Themes and Colors, Modules (with their arrangement) and Videos and Playlists
            $colourOf = function(string $key, string $current) use ($post): string {
                $value = ltrim(trim((string)($post[$key] ?? "")), "#");
                return preg_match('/^[0-9a-f]{3}([0-9a-f]{3})?$/i', $value) ? strtolower($value) : $current;
            };
            $range = fn($key, $low, $high, $default) => isset($post[$key]) && is_numeric($post[$key]) ? min(max((int)$post[$key], $low), $high) : $default;

            if (isset($post["save_settings"]) && $owner) {
                $type = (int)($post["channel_type"] ?? 0);
                return $update([
                    "channel_title" => urlencode(mb_substr(trim((string)($post["channel_title"] ?? "")), 0, 80)),
                    "channel_type" => $type >= (!empty($profile["is_admin"]) ? -1 : 0) && $type <= 7 ? $type : 0,
                    "channel_tags" => mb_substr(trim((string)($post["channel_tags"] ?? "")), 0, 256),
                ]);
            }

            if (isset($post["save_customization"]) && $owner) {
                $set = [
                    "theme" => $range("theme", 0, 9, (int)$profile["theme"]),
                    "bg" => $colourOf("bgcolor", (string)$profile["bg"]),
                    "h_head" => $colourOf("wrappercolor", (string)$profile["h_head"]),
                    "h_in_fnt" => $colourOf("wrappertxtcolor", (string)$profile["h_in_fnt"]),
                    "h_head_fnt" => $colourOf("wrapperlinkcolor", (string)$profile["h_head_fnt"]),
                    "n_in" => $colourOf("inbgcolor", (string)$profile["n_in"]),
                    "n_head_fnt" => $colourOf("titletxtcolor", (string)$profile["n_head_fnt"]),
                    "links" => $colourOf("inlinkcolor", (string)$profile["links"]),
                    "n_in_fnt" => $colourOf("intxtcolor", (string)$profile["n_in_fnt"]),
                    "n_trans" => $range("n_trans", 0, 100, (int)$profile["n_trans"]),
                    "h_trans" => $range("h_trans", 0, 100, (int)$profile["h_trans"]),
                    "font" => $range("ch_fnt", 0, 6, (int)$profile["font"]),
                    "chn_radius" => $range("chn_radius", 0, 9, (int)$profile["chn_radius"]),
                    "avt_radius" => $range("avt_radius", 0, 9, (int)$profile["avt_radius"]),
                    "bg_repeat" => $range("bg_repeat", 1, 4, (int)$profile["bg_repeat"]),
                    "bg_position" => $range("bg_position", 1, 3, (int)$profile["bg_position"]),
                    "bg_stretch" => $on("bg_stretch"),
                    "bg_fixed" => $on("bg_fixed"),
                ];
                $image = $files["bg_upload"] ?? null;
                if ($image && ($image["error"] ?? 1) === 0) {
                    if (!is_uploaded_file($image["tmp_name"]) || !@getimagesize($image["tmp_name"]) || $image["size"] > 512000) return ["The background must be an image up to 500 KB", "error"];
                    $set["cover"] = base64_encode(file_get_contents($image["tmp_name"]));
                } else if ((int)($post["bg_remove"] ?? 0) == 1) {
                    $set["cover"] = null;
                }
                return $update($set);
            }

            // Channel modules tab (BitView names: user_comments, user_friends, ...)
            if (isset($post["save_modules"]) && $owner) {
                $has = fn($key) => isset($post[$key]) ? 1 : 0;
                return $update([
                    "c_comments" => $has("user_comments"), "c_friend" => $has("user_friends"), "c_featured_channels" => $has("user_hubber_links"), "c_recent" => $has("user_recent_activity"),
                    "c_subscriber" => $has("user_subscribers"), "c_subscription" => $has("user_subscriptions"),
                    "c_custom" => (int)$profile["partner"] == 1 ? $has("user_branding") : (int)$profile["c_custom"],
                ]);
            }

            // Settings tab
            if (isset($post["channel_settings_save"]) && $owner) {
                $type = (int)($post["channel_type"] ?? 0);
                return $update([
                    "channel_title" => urlencode(mb_substr(trim((string)($post["title"] ?? "")), 0, 50)),
                    "channel_type" => $type >= (!empty($profile["is_admin"]) ? -1 : 0) && $type <= 7 ? $type : 0,
                    "channel_tags" => mb_substr(trim((string)($post["keywords"] ?? "")), 0, 256),
                ]);
            }

            // Videos and Playlists tab
            if (isset($post["save_settings_user_play"]) && $owner) {
                $video = (string)($post["featured_video_id"] ?? "00000000000");
                $url = trim((string)($post["featured_video_url"] ?? ""));
                if (preg_match('~(?:[?&]v=|/watch/|^)([A-Za-z0-9_-]{11})(?:[&#]|$)~', $url, $found)) $video = $found[1];
                $custom = preg_match('/^[A-Za-z0-9_-]{11}$/', $video) && $video !== "00000000000";
                return $update([
                    "c_videos" => isset($post["uploads"]) ? 1 : 0, "c_favorites" => isset($post["favorites"]) ? 1 : 0, "c_playlists" => isset($post["playlists"]) ? 1 : 0, "c_all" => isset($post["all"]) ? 1 : 0,
                    "c_featured" => $custom ? 0 : 1, "featured_n_url" => $custom ? $video : "", "featured_s_url" => $custom ? $video : "",
                ]);
            }

            if (isset($post["save_arrange"]) && $owner) {
                $codes = ["cu", "re", "ft", "s2", "s1", "fr", "co"];
                $side = fn($key) => array_values(array_unique(array_filter(explode(",", (string)($post[$key] ?? "")), fn($code) => in_array($code, $codes, true))));
                $left = $side("left"); $right = array_values(array_diff($side("right"), $left));
                foreach ($codes as $code) if (!in_array($code, $left, true) && !in_array($code, $right, true)) $right[] = $code;
                $column = fn($first, $second) => implode(",", array_merge($first, array_diff($second, $first)));
                $in = fn($code) => in_array($code, $left, true) ? 0 : 1;
                return $update([
                    "modules_vertical_l" => $column($left, $right), "modules_vertical_r" => $column($right, $left),
                    "custom_d" => $in("cu"), "recent_d" => $in("re"), "featured_d" => $in("ft") == 0 ? 1 : 0,
                    "subscriber_d" => $in("s2"), "subscription_d" => $in("s1"), "friends_d" => $in("fr"), "channel_d" => $in("co"),
                ]);
            }

            if (isset($post["save_players"]) && $owner) {
                $video = function(string $key) use ($post): string {
                    $value = trim((string)($post[$key] ?? ""));
                    return preg_match('~(?:[?&]v=|^)([A-Za-z0-9_-]{11})(?:[&#]|$)~', $value, $found) ? $found[1] : "";
                };
                return $update([
                    "c_all" => $on("show_all"), "c_videos" => $on("show_videos"), "c_favorites" => $on("show_favorites"), "c_playlists" => $on("show_playlists"),
                    "default_view" => $range("pl_layout", 0, 1, 0),
                    "c_featured" => (string)($post["ft_video"] ?? "1") === "1" ? 1 : 0,
                    "featured_n_url" => $video("n_url"), "featured_s_url" => $video("s_url"),
                ]);
            }

            if (isset($post["save_channel_branding"]) && $owner) {
                $colour = ltrim(trim((string)($post["bg_color"] ?? "")), "#");
                $set = [
                    "channel_title" => urlencode(mb_substr((string)($post["channel_title"] ?? ""), 0, 60)),
                    "channel_description" => urlencode(mb_substr((string)($post["channel_description"] ?? ""), 0, 1000)),
                    "channel_tags" => mb_substr((string)($post["channel_tags"] ?? ""), 0, 256),
                    "website" => mb_substr((string)($post["website"] ?? ""), 0, 128),
                    "c_recent" => $on("c_recent"), "c_comments" => $on("c_comments"), "c_videos" => $on("c_videos"),
                    "c_favorites" => $on("c_favorites"), "c_playlists" => $on("c_playlists"),
                    "a_last" => $on("last_login"), "a_age" => $on("age"), "a_country" => $on("country"),
                    "c_featured_playlists" => $on("c_featured_playlists"), "c_featured_channels" => $on("c_featured_channels"),
                    "bg" => preg_match('/^[0-9a-f]{3}([0-9a-f]{3})?$/i', $colour) ? $colour : "f9f9f9",
                    "bg_fixed" => min(max((int)($post["bg_fixed"] ?? 0), 0), 1),
                    "bg_repeat" => min(max((int)($post["bg_repeat"] ?? 0), 0), 4),
                    "bg_position" => min(max((int)($post["bg_position"] ?? 0), 0), 3),
                ];
                $image = $files["bg_cover"] ?? null;
                if ($image && ($image["error"] ?? 1) === 0) {
                    if (!is_uploaded_file($image["tmp_name"]) || !@getimagesize($image["tmp_name"]) || $image["size"] > 512000) return ["The background must be an image up to 500 KB", "error"];
                    $set["cover"] = base64_encode(file_get_contents($image["tmp_name"]));
                } else if ((int)($post["bg_remove"] ?? 0) == 1) {
                    $set["cover"] = null;
                }
                return $update($set);
            }

            if (isset($post["activity_post"]) && $owner) {
                $content = trim(strip_tags((string)($post["activity"] ?? "")));
                if ($content == "") return ["Your post must have a content", "error"];
                $this->api->db("INSERT INTO bulletins (content, by_user, date) VALUES (:c, :u, :d)", false, ["c" => mb_substr(htmlspecialchars($content), 0, 500), "u" => $name, "d" => date("Y-m-d H:i:s")]);
                return ["Your post was published", "success"];
            }

            if (isset($post["channel_comment"])) {
                $comment = trim(strip_tags((string)($post["comment"] ?? "")));
                if ($comment == "") return ["Your comment must have a content", "error"];
                $this->api->db("INSERT INTO channel_comments (on_channel, by_user, comment, date) VALUES (:c, :u, :m, :d)", false, ["c" => $name, "u" => $viewer["username"], "m" => mb_substr(htmlspecialchars($comment), 0, 500), "d" => date("Y-m-d H:i:s")]);
                return ["Your comment was published", "success"];
            }

            if (isset($post["save_featured_channels"]) && $owner) {
                $channels = $missing = [];
                foreach (array_slice(array_filter(explode(",", (string)($post["featured_channels"] ?? ""))), 0, 8) as $channel) {
                    $channel = trim($channel);
                    $found = $this->api->db("SELECT displayname FROM users WHERE displayname = :n", false, ["n" => $channel]);
                    if (($found["count"] ?? 0) != 1) $found = $this->api->db("SELECT users.displayname FROM user_handles INNER JOIN users ON users.id = user_handles.user_id WHERE user_handles.alias = :n AND user_handles.alias_type > 0 AND (users.partner = 1 OR users.is_mod = 1 OR users.is_admin = 1)", false, ["n" => $channel]);
                    if (($found["count"] ?? 0) != 1) $missing[] = $channel;
                    else if (!in_array($found["data"]["displayname"], $channels)) $channels[] = $found["data"]["displayname"];
                }
                if ($missing) return ["The channel ".implode(", ", $missing)." doesn't exist", "error"];
                return $update(["featured_title" => mb_substr(trim((string)($post["featured_title"] ?? "")), 0, 64), "featured_channels" => implode(",", $channels)] + ($channels ? ["c_featured_channels" => 1] : []));
            }

            if (isset($post["home_section"]) && $owner) {
                $sections = $this->homepage($profile);
                $action = (string)$post["home_section"];
                $at = (int)($post["at"] ?? -1);
                if ($action == "add") {
                    $type = (string)($post["type"] ?? "");
                    if (!in_array($type, ["uploads", "popular", "playlist", "videos"])) return ["Choose the type of the section", "error"];
                    if (count($sections) >= 10) return ["Your home page can have up to 10 sections", "error"];
                    $section = ["type" => $type, "title" => mb_substr(trim((string)($post["title"] ?? "")), 0, 60)];
                    if ($type == "playlist") {
                        $found = $this->api->db("SELECT purl FROM playlists WHERE purl = :p AND created_by = :u", false, ["p" => (string)($post["playlist"] ?? ""), "u" => $name]);
                        if (($found["count"] ?? 0) != 1) return ["Choose one of your playlists", "error"];
                        $section["playlist"] = $found["data"]["purl"];
                    } else if ($type == "videos") {
                        $section["videos"] = [];
                        foreach (array_slice(array_unique(array_filter((array)($post["videos"] ?? []), "is_string")), 0, 12) as $url) {
                            $found = $this->api->db("SELECT url FROM videos WHERE url = :v AND uploaded_by = :u", false, ["v" => $url, "u" => $name]);
                            if (($found["count"] ?? 0) == 1) $section["videos"][] = $found["data"]["url"];
                        }
                        if (!$section["videos"]) return ["Choose at least one of your videos", "error"];
                    }
                    $sections[] = $section;
                } else if (isset($sections[$at])) {
                    if ($action == "remove") array_splice($sections, $at, 1);
                    else if ($action == "up" && $at > 0) [$sections[$at - 1], $sections[$at]] = [$sections[$at], $sections[$at - 1]];
                    else if ($action == "down" && $at < count($sections) - 1) [$sections[$at + 1], $sections[$at]] = [$sections[$at], $sections[$at + 1]];
                }
                return $update(["channel_homepage" => json_encode(["sections" => array_values($sections)])]);
            }

            if (isset($post["save_home"]) && $owner) {
                return $update([
                    "c_featured" => $on("c_featured"), "c_favorites" => $on("c_favorites"), "c_subscription" => $on("c_subscription"),
                    "c_recent" => $on("c_recent"), "c_comments" => $on("c_comments"), "c_featured_channels" => $on("c_featured_channels"),
                    "a_last" => $on("a_last"), "a_age" => $on("a_age"), "a_country" => $on("a_country"),
                ]);
            }

            if (isset($post["change_ra"]) && $owner) {
                return $update(["ra_comments" => $on("ra_comments"), "ra_favorites" => $on("ra_favorites"), "ra_friends" => $on("ra_friends")]);
            }

            if (isset($post["save_custom"]) && $owner) {
                $text = str_ireplace("vanillo", "", (string)($post["bbcode"] ?? ""));
                if (mb_strlen($text) > 1024) return ["The custom box can have up to 1024 characters", "error"];
                return $update(["custom" => $text]);
            }

            if (isset($post["save_playlists"]) && $owner) {
                $playlists = [];
                foreach (array_slice(array_filter(explode(",", (string)($post["playlists"] ?? ""))), 0, 8) as $purl) {
                    $found = $this->api->db("SELECT purl FROM playlists WHERE purl = :p AND created_by = :u", false, ["p" => trim($purl), "u" => $name]);
                    if (($found["count"] ?? 0) == 1 && !in_array($found["data"]["purl"], $playlists)) $playlists[] = $found["data"]["purl"];
                }
                return $update(["playlists" => implode(",", $playlists)]);
            }

            return ["Nothing was changed", "error"];
        }

        private function removeFeedItem(array $args, array $get, string $to = ""): void {
            $name = $args["profile"]["displayname"];
            $post = (int)($get["remove_post"] ?? 0); $comment = (int)($get["remove_comment"] ?? 0);

            if ($post > 0 && $args["owner"]) {
                [$table, $id, $scope, $what] = ["bulletins", $post, "by_user = :name", "Post"];
            } else if ($comment > 0) {
                [$table, $id, $scope, $what] = ["channel_comments", $comment, "on_channel = :name".($args["owner"] ? "" : " AND by_user = :user"), "Comment"];
            } else return;

            $params = ["id" => $id, "name" => $name] + ($args["owner"] ? [] : ["user" => $args["user"]]);
            if ($this->count("SELECT count(*) AS c FROM $table WHERE id = :id AND $scope", $params) == 0) return;

            $removed = $this->api->db("DELETE FROM $table WHERE id = :id", false, ["id" => $id]);
            $to = $to ?: ($this->api->channelAddress($name) ?? "/user/$name");
            if ($removed["status"] == 1) notification("$what removed successfully", $to, "success");
            else notification($removed["message"], $to, "error");
        }

        /* A notification left in a cookie by an earlier request */
        private function flash(array $args): array {
            if (isset($_COOKIE["notification"])) {
                [$args["notification"], $args["notification_type"]] = explode(";", $_COOKIE["notification"]) + [1 => ""];
                setcookie("notification", "", time() - 3600);
                unset($_COOKIE["notification"]);
            }
            return $args;
        }

        private function cover(array $profile): ?string {
            return strlen($profile["cover"] ?? "") > 0 ? "/vi/cover/".$profile["displayname"].".jpg" : null;
        }

        /* The page name if there is a template for it in the channel version, otherwise null */
        private function template(int $version, string $page): ?string {
            return preg_match('/^[a-z0-9_]+$/', $page) && is_file(dirname(__DIR__, 2)."/_templates/nouveau/$version/$page.html") ? $page : null;
        }

        /* ORDER BY of the sort keys used in channels: da - oldest, p - most viewed, anything else - newest */
        private function order(string $sort, bool $popular = false): string {
            return $sort == "da" ? "uploaded_on ASC" : ($sort == "p" && $popular ? "displayviews DESC" : "uploaded_on DESC");
        }

        /* Sections of the home page of a One layout channel: users.channel_homepage is {"sections":[{type, title, playlist, videos}]}, and a channel without it opens with its Uploads */
        private function homepage(array $profile): array {
            $data = json_decode((string)($profile["channel_homepage"] ?? ""), true);
            $list = is_array($data["sections"] ?? null) ? $data["sections"] : [["type" => "uploads"]];
            return array_values(array_filter($list, fn($section) => is_array($section) && in_array($section["type"] ?? "", ["uploads", "popular", "playlist", "videos"])));
        }

        /* The sections with their videos; visitors only get the ones that have something to show */
        private function sections(array $profile, string $handle, bool $owner): array {
            $me = ["u" => $profile["displayname"]];
            $shown = [];
            foreach ($this->homepage($profile) as $at => $section) {
                $type = $section["type"];
                $title = trim((string)($section["title"] ?? ""));
                $link = $handle."/videos?view=0&sort=dd&shelf_id=".($at + 1);
                if ($type == "uploads") {
                    $videos = $this->videos("status > 1 AND uploaded_by = :u", $me, "uploaded_on DESC", 6);
                    $title = $title ?: "Uploads";
                } else if ($type == "popular") {
                    $videos = $this->videos("status > 1 AND uploaded_by = :u", $me, "displayviews DESC", 6);
                    $title = $title ?: "Popular uploads";
                    $link = $handle."/videos?view=0&sort=p&shelf_id=".($at + 1);
                } else if ($type == "playlist") {
                    $playlist = $this->rows("SELECT purl, title FROM playlists WHERE purl = :p AND created_by = :u", ["p" => (string)($section["playlist"] ?? ""), "u" => $profile["displayname"]]);
                    if ($playlist["count"] == 0) continue;
                    $purl = $playlist["data"][0]["purl"];
                    $videos = $this->videos("status > 1 AND url IN (SELECT url FROM playlists_videos WHERE purl = :p)", ["p" => $purl], "(SELECT position FROM playlists_videos WHERE purl = :p AND playlists_videos.url = videos.url)", 6);
                    $title = $title ?: $playlist["data"][0]["title"];
                    $link = "/playlist?p=".$purl;
                } else {
                    $urls = array_slice(array_values(array_filter((array)($section["videos"] ?? []), "is_string")), 0, 12);
                    $marks = [];
                    $params = [];
                    foreach ($urls as $i => $url) { $marks[] = ":v$i"; $params["v$i"] = $url; }
                    $videos = $urls ? $this->videos("status > 1 AND url IN (".implode(", ", $marks).")", $params, "uploaded_on DESC", 12) : ["count" => 0, "data" => []];
                    $title = $title ?: "Videos";
                    $link = "";
                }
                if (!$owner && $videos["count"] == 0) continue;
                $shown[] = ["at" => $at, "type" => $type, "title" => $title, "link" => $link, "videos" => $videos["data"]];
            }
            return $shown;
        }

        /* Videos of the channel; the templates format length and age themselves (secondsToTime, ago) */
        private function videos(string $where, array $params, string $order, int $limit = 0, int $offset = 0, string $columns = self::VIDEO_COLUMNS): array {
            $sql = "SELECT $columns FROM videos WHERE $where ORDER BY $order".($limit ? " LIMIT $offset, $limit" : "");
            return $this->rows($sql, $params);
        }

        /* Always {count, data} with data being a list, also when the query fails */
        private function rows(string $sql, array $params = []): array {
            $rows = $this->api->db($sql, true, $params);
            return ["count" => $rows["count"] ?? 0, "data" => $rows["data"] ?? []];
        }

        private function count(string $sql, array $params = []): int {
            return (int)($this->api->db($sql, false, $params)["data"]["c"] ?? 0);
        }
    }
?>