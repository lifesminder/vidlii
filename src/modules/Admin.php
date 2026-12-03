<?php
    namespace VidLii\Modules;

    /* Staff panel: every page returns [template, args]; every change goes through post() with an HMAC token. */
    class Admin {
        private $api;
        private $user;
        private $countries = [];
        private const PER = 25;
        private const PAGES = [
            "dashboard" => "Dashboard", "charts" => "Charts", "users" => "Users", "videos" => "Videos", "comments" => "Comments",
            "content" => "Content", "blog" => "Blog", "pages" => "Pages", "contests" => "Contest & Election", "bans" => "Bans & Strikes", "logins" => "Logins", "settings" => "Settings",
        ];
        private const ADMIN_ONLY = ["charts", "settings", "pages", "contests"];
        private const DENY = [
            1 => "You have uploaded copyrighted content which does not count as fair use!",
            2 => "Not being active enough or not having been a member for long!",
            3 => "Being under the age of 14!",
        ];

        function __construct() {
            $this->api = new \VidLii\API();
            $this->user = $this->api->session()["user"];
        }

        public function staff(): bool { return ($this->user["id"] ?? -1) > 0 && ($this->user["is_admin"] || $this->user["is_mod"]); }
        public function admin(): bool { return ($this->user["id"] ?? -1) > 0 && (bool)$this->user["is_admin"]; }
        private function token(): string { return hash_hmac("sha256", (string)($_COOKIE["session"] ?? ""), "admin-panel"); }
        private function valid(array $post): bool { return hash_equals($this->token(), (string)($post["cst"] ?? "")); }

        /* ---------- helpers ---------- */
        /* Stored text is sometimes url-encoded (channel title/description) or entity-encoded; show it as plain text, Twig escapes it again */
        private const TEXT = ["title", "description", "comment", "content", "about", "channel_title", "channel_description", "channel_tags", "report_description",
                              "what", "why", "name", "reason", "i_name", "i_occupation", "i_schools", "i_interests", "i_movies", "i_music", "i_books", "tags", "comment_text"];
        private function plain(array $row): array {
            foreach (self::TEXT as $k) {
                if (!isset($row[$k]) || !is_string($row[$k])) continue;
                $v = $row[$k];
                if (in_array($k, ["channel_title", "channel_description"], true)) for ($i = 0; $i < 2 && preg_match("/%[0-9A-Fa-f]{2}/", $v); $i++) $v = urldecode($v);
                $row[$k] = html_entity_decode($v, ENT_QUOTES | ENT_HTML5, "UTF-8");
            }
            return $row;
        }
        private function rows(string $sql, array $params = []): array {
            $r = $this->api->db($sql, true, $params);
            return ($r["count"] ?? 0) > 0 ? array_map(fn($x) => $this->plain($x), $r["data"]) : [];
        }
        private function row(string $sql, array $params = []): ?array {
            $r = $this->api->db($sql, false, $params);
            return ($r["count"] ?? 0) == 1 ? $this->plain($r["data"]) : null;
        }
        private function num(string $sql, array $params = []): int {
            $r = $this->row($sql, $params);
            if (!$r) return 0;
            $vals = array_values(array_filter($r, fn($x) => !is_array($x)));
            return (int)($vals[0] ?? 0);
        }
        private function run(string $sql, array $params = []): void { $this->api->db($sql, false, $params); }
        private function now(): string { return date("Y-m-d H:i:s"); }
        private function go(string $to, string $notice = "", string $colour = "green"): array { return ["redirect", ["to" => $to, "notice" => $notice, "colour" => $colour]]; }
        private function root(): string { return dirname(__DIR__, 2); }
        private function name(string $v): string { return preg_replace("/[^A-Za-z0-9_\-]/", "", $v); }
        private function like(string $v): string { return "%".str_replace(["%", "_"], ["", ""], $v)."%"; }

        private function paged(string $from, string $select, string $order, array $params, int $page): array {
            $total = $this->num("SELECT COUNT(*) AS c $from", $params);
            $pages = max(1, (int)ceil($total / self::PER));
            $page = min(max(1, $page), $pages);
            $items = $this->rows("SELECT $select $from ORDER BY $order LIMIT ".self::PER." OFFSET ".(($page - 1) * self::PER), $params);
            return ["items" => $items, "total" => $total, "pages" => $pages, "page" => $page];
        }

        private function setting(string $name, $value): void {
            $has = $this->num("SELECT COUNT(*) AS c FROM settings WHERE name = :n", ["n" => $name]);
            if ($has) $this->run("UPDATE settings SET value = :v WHERE name = :n", ["v" => (string)$value, "n" => $name]);
            else $this->run("INSERT INTO settings (name, value) VALUES (:n, :v)", ["n" => $name, "v" => (string)$value]);
        }
        private function option(string $name, $value): void {
            $has = $this->num("SELECT COUNT(*) AS c FROM options WHERE option_name = :n", ["n" => $name]);
            if ($has) $this->run("UPDATE options SET value = :v WHERE option_name = :n", ["v" => (string)$value, "n" => $name]);
            else $this->run("INSERT INTO options (option_name, value) VALUES (:n, :v)", ["n" => $name, "v" => (string)$value]);
        }

        private function message(string $to, string $subject, string $body, string $from = "VidLii"): void {
            $this->run("INSERT INTO private_messages (from_user, to_user, message, subject, date_sent, seen) VALUES (:f, :t, :m, :s, :d, 0)",
                       ["f" => $from, "t" => $to, "m" => $body, "s" => $subject, "d" => $this->now()]);
        }

        /* ---------- entry ---------- */
        public function show(string $page, array $get, array $post = [], array $files = [], array $countries = []): array {
            $this->countries = $countries ?: $this->api->countries();
            if (!$this->staff()) return ["redirect", ["to" => ($this->user["id"] ?? -1) > 0 ? "/" : "/login"]];
            if ($page === "" || $page === "login") return $this->go("/admin/dashboard", "", "green");
            if ($page === "tools") return $this->go("/admin/settings?tab=tools", "", "green");
            if (!isset(self::PAGES[$page])) return $this->go("/admin/dashboard", "Unknown admin page.", "red");
            if (in_array($page, self::ADMIN_ONLY) && !$this->admin()) return $this->go("/admin/dashboard", "This section is for administrators only.", "red");

            $out = null;
            if ($post) {
                if (!$this->valid($post)) return $this->go($_SERVER["REQUEST_URI"] ?? "/admin/dashboard", "Your session expired, please try again!", "red");
                $out = $this->post($page, $get, $post, $files);
                if ($out) return $out;
            }
            $args = $this->{"page_".$page}($get);
            if ($args[0] === "redirect") return $args;
            return ["nouveau/admin/".$args[0].".html", $args[1] + [
                "admin_page" => $page, "pages" => $this->navigation(), "cst" => $this->token(), "is_admin" => $this->admin(), "get" => $get,
                "title" => self::PAGES[$page], "me" => $this->user, "countries" => $this->countries,
                "categories" => $this->api->categories(), "channel_types" => $this->api->channels(),
            ]];
        }

        private function navigation(): array {
            $out = [];
            foreach (self::PAGES as $key => $label) if (!in_array($key, self::ADMIN_ONLY) || $this->admin()) $out[$key] = $label;
            return $out;
        }

        private function post(string $page, array $get, array $post, array $files): ?array {
            return method_exists($this, "do_".$page) ? $this->{"do_".$page}($get, $post, $files) : null;
        }

        /* ---------- dashboard ---------- */
        private function page_dashboard(array $get): array {
            $q = trim((string)($get["q"] ?? ""));
            $stats = [
                "Users" => $this->num("SELECT COUNT(*) FROM users"), "Videos" => $this->num("SELECT COUNT(*) FROM videos"),
                "Partners" => $this->num("SELECT COUNT(*) FROM users WHERE partner = 1"), "Banned users" => $this->num("SELECT COUNT(*) FROM users WHERE banned = 1"),
                "Channel 1" => $this->num("SELECT COUNT(*) FROM users WHERE channel_version = 1"), "Channel 2" => $this->num("SELECT COUNT(*) FROM users WHERE channel_version = 2"),
                "Channel 3" => $this->num("SELECT COUNT(*) FROM users WHERE channel_version = 3"), "Playlists" => $this->num("SELECT COUNT(*) FROM playlists"),
                "Video comments" => $this->num("SELECT COUNT(*) FROM video_comments"), "Channel comments" => $this->num("SELECT COUNT(*) FROM channel_comments"),
                "Video views" => $this->num("SELECT SUM(displayviews) FROM videos"), "Channel views" => $this->num("SELECT SUM(channel_views) FROM users"),
                "Subscriptions" => $this->num("SELECT SUM(subscriptions) FROM users"), "Favorites" => $this->num("SELECT SUM(favorites) FROM users"),
                "Videos watched" => $this->num("SELECT SUM(videos_watched) FROM users"), "Minutes watched" => (int)($this->num("SELECT SUM(watched) FROM videos") / 60),
            ];
            return ["dashboard", [
                "stats" => $stats, "q" => $q,
                "flags" => $this->rows("SELECT videos.title, videos.uploaded_by, videos_flags.url, videos_flags.by_user, videos_flags.reason, videos_flags.submit_on, users.displayname FROM videos_flags INNER JOIN videos ON videos.url = videos_flags.url INNER JOIN users ON users.username = videos.uploaded_by ORDER BY videos_flags.submit_on DESC LIMIT 100"),
                "suggestions" => $this->rows("SELECT feature_suggestions.id, feature_suggestions.title, feature_suggestions.description, feature_suggestions.votes, users.displayname FROM feature_suggestions INNER JOIN users ON feature_suggestions.from_user = users.username ORDER BY feature_suggestions.id DESC LIMIT 50"),
                "bulletins" => $this->rows("SELECT bulletins.id, bulletins.content, bulletins.date, users.displayname, users.username FROM bulletins INNER JOIN users ON users.username = bulletins.by_user ORDER BY bulletins.date DESC LIMIT 20"),
                "converting" => $this->rows("SELECT url, uploaded_on, convert_status FROM converting ORDER BY uploaded_on"),
                "comments" => $this->rows("SELECT channel_comments.id, channel_comments.comment, channel_comments.date, channel_comments.on_channel, users.displayname, users.username FROM channel_comments INNER JOIN users ON channel_comments.by_user = users.username".($q !== "" ? " WHERE channel_comments.comment LIKE :q" : "")." ORDER BY channel_comments.date DESC LIMIT 25", $q !== "" ? ["q" => $this->like($q)] : []),
                "reports" => $this->num("SELECT COUNT(*) FROM reports"),
                "applications" => $this->num("SELECT COUNT(*) FROM applications INNER JOIN users ON applications.username = users.username WHERE users.partner = 0"),
            ]];
        }

        private function do_dashboard(array $get, array $post, array $files): ?array {
            $back = "/admin/dashboard";
            if (isset($post["dismiss_flag"])) { $this->run("DELETE FROM videos_flags WHERE url = :u AND by_user = :b", ["u" => $this->name((string)$post["url"]), "b" => (string)$post["by"]]); return $this->go($back, "Report dismissed."); }
            if (isset($post["remove_suggestion"])) { $this->run("DELETE FROM feature_suggestions WHERE id = :i", ["i" => (int)$post["id"]]); return $this->go($back, "Suggestion removed."); }
            if (isset($post["delete_bulletin"])) { $this->run("DELETE FROM bulletins WHERE id = :i", ["i" => (int)$post["id"]]); return $this->go($back, "Bulletin deleted."); }
            if (isset($post["delete_channel_comment"])) { $this->deleteChannelComment((int)$post["id"]); return $this->go($back, "Comment deleted."); }
            if (isset($post["remove_converting"])) { $this->run("DELETE FROM converting WHERE url = :u", ["u" => $this->name((string)$post["url"])]); return $this->go($back, "Removed from the converting queue."); }
            return null;
        }

        /* ---------- charts (administrators) ---------- */
        private function page_charts(array $get): array {
            $series = [
                "Users" => ["users", "reg_date"], "Videos" => ["videos", "uploaded_on"], "Video comments" => ["video_comments", "date_sent"],
                "Channel comments" => ["channel_comments", "date"], "Favorites" => ["video_favorites", "date"], "Video responses" => ["video_responses", "date"],
            ];
            $data = [];
            foreach ($series as $label => [$table, $col]) {
                $rows = $this->rows("SELECT COUNT(*) AS amount, DATE($col) AS day FROM $table GROUP BY DATE($col) ORDER BY DATE($col) ASC");
                $data[$label] = array_map(fn($r) => [(string)$r["day"], (int)$r["amount"]], $rows);
            }
            return ["charts", ["series" => $data]];
        }

        /* ---------- users ---------- */
        private function page_users(array $get): array {
            if (!empty($get["u"])) return $this->userDetail((string)$get["u"]);
            $q = trim((string)($get["q"] ?? "")); $f = (string)($get["f"] ?? "");
            $where = []; $params = [];
            if ($q !== "") { $where[] = "(username LIKE :q OR displayname LIKE :q OR email LIKE :q".($this->admin() ? " OR `1st_latest_ip` LIKE :q" : "").")"; $params["q"] = $this->like($q); }
            $filters = ["banned" => "banned = 1", "partner" => "partner = 1", "staff" => "(is_admin = 1 OR is_mod = 1)", "inactive" => "activated = 0", "shadow" => "shadowbanned = 1"];
            if (isset($filters[$f])) $where[] = $filters[$f];
            $sort = ["new" => "reg_date DESC", "old" => "reg_date ASC", "name" => "username ASC", "subs" => "subscribers DESC", "videos" => "videos DESC", "strikes" => "strikes DESC"][$get["s"] ?? "new"] ?? "reg_date DESC";
            $list = $this->paged("FROM users".($where ? " WHERE ".implode(" AND ", $where) : ""), "username, displayname, email, reg_date, videos, subscribers, strikes, banned, partner, activated, is_admin, is_mod, 1st_latest_ip", $sort, $params, (int)($get["p"] ?? 1));
            if (!$this->admin()) foreach ($list["items"] as &$u) $u["1st_latest_ip"] = "";
            unset($u);
            $apps = $this->rows("SELECT applications.username, applications.name, applications.birthday, applications.country, applications.what, applications.why, applications.date, users.displayname FROM applications INNER JOIN users ON applications.username = users.username WHERE users.partner = 0 ORDER BY applications.date DESC");
            return ["users", ["list" => $list, "q" => $q, "f" => $f, "s" => (string)($get["s"] ?? "new"), "applications" => $apps, "denials" => self::DENY]];
        }

        private function userDetail(string $who): array {
            $u = $this->row("SELECT * FROM users WHERE username = :u OR displayname = :u LIMIT 1", ["u" => $who]);
            if (!$u) return $this->go("/admin/users", "This user doesn't exist!", "red");
            $name = $u["username"];
            $alts = [];
            if ($this->admin() && ($u["1st_latest_ip"] || $u["2nd_latest_ip"])) {
                $alts = $this->rows("SELECT username, displayname, email, `1st_latest_ip`, `2nd_latest_ip`, banned, is_admin, is_mod FROM users WHERE username <> :u AND ((`1st_latest_ip` <> '' AND (`1st_latest_ip` IN (:a, :b) OR `2nd_latest_ip` IN (:a, :b))) OR (`2nd_latest_ip` <> '' AND (`1st_latest_ip` = :b OR `2nd_latest_ip` = :b)))", ["u" => $name, "a" => (string)$u["1st_latest_ip"], "b" => (string)$u["2nd_latest_ip"]]);
            }
            $u["has_avatar"] = strlen((string)$u["avatar"]) > 0; $u["has_cover"] = strlen((string)$u["cover"]) > 0;
            unset($u["avatar"], $u["cover"]);
            if (!$this->admin()) { unset($u["password"]); $u["1st_latest_ip"] = $u["2nd_latest_ip"] = ""; }
            else unset($u["password"]);
            return ["user", [
                "u" => $u, "alts" => $alts, "reasons" => $this->rows("SELECT id, reason FROM ban_reasons ORDER BY id ASC"),
                "strikes" => $this->rows("SELECT rowid AS rid, issued_by, issued_on, video_links, comment FROM strikes WHERE username = :u ORDER BY issued_on DESC", ["u" => $name]),
                "handles" => $this->rows("SELECT alias, alias_type, featured FROM user_handles WHERE user_id = :i ORDER BY alias_type DESC, alias ASC", ["i" => $u["id"]]),
                "videos" => $this->rows("SELECT url, title, status, privacy, views FROM videos WHERE uploaded_by = :u ORDER BY uploaded_on DESC LIMIT 15", ["u" => $name]),
                "ncomments" => $this->num("SELECT COUNT(*) FROM video_comments WHERE by_user = :u", ["u" => $name]) + $this->num("SELECT COUNT(*) FROM channel_comments WHERE by_user = :u", ["u" => $name]),
            ]];
        }

        private function do_users(array $get, array $post, array $files): ?array {
            if (isset($post["accept_partner"])) return $this->acceptPartner($this->name((string)$post["username"]));
            if (isset($post["deny_partner"])) return $this->denyPartner($this->name((string)$post["username"]), (int)($post["reason"] ?? 4));
            if (isset($post["add_user"])) return $this->addUser($post);
            $name = $this->name((string)($post["username"] ?? $get["u"] ?? ""));
            $u = $name === "" ? null : $this->row("SELECT * FROM users WHERE username = :u", ["u" => $name]);
            if (!$u) return null;
            $back = "/admin/users?u=$name";
            if (isset($post["quick_delete"])) { /* the Delete button in the users table: same rules as the delete on the edit page, no typed confirmation (the button asks first) */
                if ($u["is_admin"] || ($u["is_mod"] && !$this->admin()) || (int)$u["id"] === (int)$this->user["id"]) return $this->go("/admin/users", "Staff accounts can't be deleted from here.", "red");
                $this->deleteUser($u);
                return $this->go("/admin/users", "$name has been deleted.");
            }
            $root = $this->root();
            $protected = $u["is_admin"] || ($u["is_mod"] && !$this->admin()) || (int)$u["id"] === (int)$this->user["id"];
            foreach (["delete_avatar", "delete_background", "delete_videos", "delete_comments", "strike_user", "ban_user", "toggle_ban", "toggle_shadow", "kill_sessions", "ban_all_alts", "reset_password", "delete_user"] as $guard)
                if ($protected && isset($post[$guard]) && !(isset($post["reset_password"]) && (int)$u["id"] === (int)$this->user["id"]))
                    return $this->go($back, "Staff accounts can't be moderated from here.", "red");

            if (isset($post["delete_avatar"])) {
                if (!$this->num("SELECT LENGTH(avatar) FROM users WHERE username = :u", ["u" => $name])) return $this->go($back, "This user doesn't have an avatar!", "red");
                $this->run("UPDATE users SET avatar = NULL WHERE username = :u", ["u" => $name]);
                return $this->go($back, "Avatar successfully deleted!");
            }
            if (isset($post["delete_background"])) {
                /* the background image is stored in users.cover; old installs kept files in usfi/bg */
                $old = (array)glob("$root/usfi/bg/$name.*");
                if (!$this->num("SELECT LENGTH(cover) FROM users WHERE username = :u", ["u" => $name]) && !$old) return $this->go($back, "This user doesn't have a background!", "red");
                foreach ($old as $f) @unlink($f);
                $this->run("UPDATE users SET cover = NULL, bg_version = bg_version + 1 WHERE username = :u", ["u" => $name]);
                return $this->go($back, "Background successfully deleted!");
            }
            if (isset($post["delete_videos"])) {
                $vids = $this->rows("SELECT url FROM videos WHERE uploaded_by = :u", ["u" => $name]);
                if (!$vids) return $this->go($back, "This user doesn't have any videos!", "red");
                foreach ($vids as $v) $this->deleteVideo($v["url"]);
                return $this->go($back, "User videos successfully deleted!");
            }
            if (isset($post["delete_comments"])) {
                $this->run("DELETE FROM video_comments WHERE by_user = :u", ["u" => $name]);
                $this->run("DELETE FROM channel_comments WHERE by_user = :u", ["u" => $name]);
                return $this->go($back, "All comments by this user have been deleted.");
            }
            if (isset($post["strike_user"]) || isset($post["ban_user"])) return $this->strike($u, $post);
            if (isset($post["toggle_ban"])) {
                $ban = $u["banned"] ? 0 : 1;
                $this->setBanned($name, $ban);
                return $this->go($back, $name.($ban ? " has been banned!" : " has been unbanned!"));
            }
            if (isset($post["toggle_shadow"])) {
                $this->run("UPDATE users SET shadowbanned = :s WHERE username = :u", ["s" => $u["shadowbanned"] ? 0 : 1, "u" => $name]);
                return $this->go($back, $u["shadowbanned"] ? "Shadowban lifted." : "User has been shadowbanned.");
            }
            if (isset($post["remove_strike"])) {
                $n = max(0, (int)$u["strikes"] - 1);
                $this->run("DELETE FROM strikes WHERE rowid = :r AND username = :u", ["r" => (int)$post["rid"], "u" => $name]);
                $this->run("UPDATE users SET strikes = :n WHERE username = :u", ["n" => $n, "u" => $name]);
                return $this->go($back, "Strike removed.");
            }
            if (isset($post["add_handle"]) || isset($post["remove_handle"]) || isset($post["feature_handle"])) return $this->handles($u, $post);
            if (isset($post["activate"])) { $this->run("UPDATE users SET activated = 1 WHERE username = :u", ["u" => $name]); return $this->go($back, "Account activated."); }
            if (isset($post["send_message"])) {
                $body = trim((string)($post["message"] ?? "")); $subject = trim((string)($post["subject"] ?? ""));
                if ($body === "" || $subject === "") return $this->go($back, "Both a subject and a message are needed.", "red");
                $this->message($name, mb_substr($subject, 0, 100), $body, $this->user["username"]);
                return $this->go($back, "Message sent.");
            }
            if (!$this->admin()) { return isset($post["save_user"]) ? $this->saveUser($u, $post) : null; }
            if (isset($post["ban_all_alts"])) {
                $n = 0;
                foreach ($this->userDetail($name)[1]["alts"] as $alt) { if (!$alt["is_admin"] && !$alt["is_mod"]) { $this->setBanned($alt["username"], 1); $n++; } }
                $this->setBanned($name, 1);
                return $this->go($back, "$name and $n alt(s) have been banned!");
            }
            if (isset($post["reset_password"])) {
                $pass = (string)($post["new_password"] ?? "");
                if (mb_strlen($pass) < 6 || mb_strlen($pass) > 128) return $this->go($back, "The password must be between 6 and 128 characters.", "red");
                $this->run("UPDATE users SET password = :p WHERE username = :u", ["p" => password_hash($pass, PASSWORD_BCRYPT), "u" => $name]);
                $this->run("DELETE FROM sessions WHERE user = :id", ["id" => (int)$u["id"]]);
                return $this->go($back, "Password changed and all sessions of this user were closed.");
            }
            if (isset($post["kill_sessions"])) { $this->run("DELETE FROM sessions WHERE user = :id", ["id" => (int)$u["id"]]); return $this->go($back, "All sessions of this user were closed."); }
            if (isset($post["delete_user"])) {
                if (($post["confirm"] ?? "") !== $name) return $this->go($back, "Type the username to confirm the deletion.", "red");
                if ($u["is_admin"]) return $this->go($back, "Administrators can't be deleted from here.", "red");
                $this->deleteUser($u);
                return $this->go("/admin/users", "$name has been deleted.");
            }
            if (isset($post["save_user"])) return $this->saveUser($u, $post);
            return null;
        }

        /* /c/alias and @alias handles (user_handles, alias_type 1 and 2): only partners, moderators and administrators can have them */
        private function handles(array $u, array $post): array {
            $back = "/admin/users?u=".$u["username"];
            $type = (int)($post["handle_type"] ?? 0); $alias = trim((string)($post["handle"] ?? ""));
            if (isset($post["add_handle"])) {
                if (!$this->api->ranked($u)) return $this->go($back, "Handles can only be added to partners, moderators and administrators.", "red");
                if (!in_array($type, [1, 2], true) || !preg_match("/^[\p{L}\p{N}_\-.]{3,30}$/u", $alias)) return $this->go($back, "A handle has 3 to 30 letters (any language), digits, dots, dashes or underscores.", "red");
                if ($this->num("SELECT COUNT(*) FROM user_handles WHERE alias = :a AND alias_type = :t", ["a" => $alias, "t" => $type])) return $this->go($back, "This handle is already taken!", "red");
                if ($type == 2 && $this->num("SELECT COUNT(*) FROM users WHERE (displayname = :a OR username = :a) AND id <> :i", ["a" => $alias, "i" => $u["id"]])) return $this->go($back, "This handle is the name of another user!", "red");
                $first = !$this->num("SELECT COUNT(*) FROM user_handles WHERE user_id = :i AND featured = 1", ["i" => $u["id"]]);
                $this->run("INSERT INTO user_handles (alias, alias_type, user_id, featured) VALUES (:a, :t, :i, :f)", ["a" => $alias, "t" => $type, "i" => $u["id"], "f" => $first ? 1 : 0]);
                return $this->go($back, ($type == 1 ? "/c/" : "@").$alias." has been added.");
            }
            if (isset($post["remove_handle"])) {
                if ($type < 1) return $this->go($back, "Former display names can't be removed.", "red");
                $this->run("DELETE FROM user_handles WHERE user_id = :i AND alias = :a AND alias_type = :t", ["i" => $u["id"], "a" => $alias, "t" => $type]);
                return $this->go($back, "Handle removed.");
            }
            $this->run("UPDATE user_handles SET featured = 0 WHERE user_id = :i", ["i" => $u["id"]]);
            if ($alias !== "") $this->run("UPDATE user_handles SET featured = 1 WHERE user_id = :i AND alias = :a AND alias_type = :t AND alias_type > 0", ["i" => $u["id"], "a" => $alias, "t" => $type]);
            return $this->go($back, $alias === "" ? "The channel is addressed by its display name." : "The channel is now addressed by this handle.");
        }

        private function saveUser(array $u, array $p): array {
            $name = $u["username"]; $back = "/admin/users?u=$name";
            $text = fn(string $k, int $max) => mb_substr(trim(strip_tags((string)($p[$k] ?? ""))), 0, $max);
            $display = $text("displayname", 20);
            if ($display === "" || !preg_match("/^[A-Za-z0-9_\-. ]+$/", $display)) return $this->go($back, "The display name is invalid.", "red");
            if ($display !== $u["displayname"]) {
                $taken = $this->num("SELECT COUNT(*) FROM users WHERE displayname = :d AND username <> :u", ["d" => $display, "u" => $name]) + $this->num("SELECT COUNT(*) FROM user_handles WHERE alias = :d AND alias_type = -1 AND user_id <> :i", ["d" => $display, "i" => $u["id"]]);
                if ($taken) return $this->go($back, "This display name is already taken!", "red");
                if (!$this->num("SELECT COUNT(*) FROM user_handles WHERE alias = :d AND alias_type = -1 AND user_id = :i", ["d" => $u["displayname"], "i" => $u["id"]]))
                    $this->run("INSERT INTO user_handles (alias, alias_type, user_id, featured) VALUES (:d, -1, :i, 0)", ["d" => $u["displayname"], "i" => $u["id"]]);
                $this->run("DELETE FROM user_handles WHERE alias = :d AND alias_type = -1 AND user_id = :i", ["d" => $display, "i" => $u["id"]]);
            }
            $website = $text("website", 128);
            if ($website !== "" && !filter_var($website, FILTER_VALIDATE_URL)) return $this->go($back, "The website isn't a valid URL.", "red");
            $set = [
                "displayname" => $display, "country" => ($this->countries && !isset($this->countries[$text("country", 64)])) ? $u["country"] : $text("country", 64), "website" => $website, "about" => $text("about", 2600),
                "channel_title" => urlencode($text("channel_title", 80)), "channel_description" => urlencode($text("channel_description", 2600)), "channel_tags" => $text("channel_tags", 256),
                "i_name" => $text("i_name", 64), "i_occupation" => $text("i_occupation", 256), "i_schools" => $text("i_schools", 256), "i_interests" => $text("i_interests", 256),
                "i_movies" => $text("i_movies", 256), "i_music" => $text("i_music", 256), "i_books" => $text("i_books", 256),
                "channel_version" => min(!empty($p["nouveau"]) ? 4 : 3, max(1, (int)($p["channel_version"] ?? 3))), "channel_type" => isset($this->api->channels()[(int)($p["channel_type"] ?? -1)]) ? (int)$p["channel_type"] : (int)$u["channel_type"],
                "partner" => !empty($p["partner"]) ? 1 : 0, "activated" => !empty($p["activated"]) ? 1 : 0, "nouveau" => !empty($p["nouveau"]) ? 1 : 0,
            ];
            if ($this->admin()) {
                $email = trim((string)($p["email"] ?? $u["email"]));
                if ($email !== $u["email"]) { if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return $this->go($back, "The e-mail address is invalid.", "red"); $set["email"] = $email; }
                $set["is_mod"] = !empty($p["is_mod"]) ? 1 : 0;
                if ((int)$u["id"] !== (int)$this->user["id"]) $set["is_admin"] = !empty($p["is_admin"]) ? 1 : 0;
                foreach (["videos", "subscribers", "subscriptions", "friends", "favorites", "channel_views", "video_views", "strikes"] as $c) if (isset($p[$c])) $set[$c] = max(0, (int)$p[$c]);
            }
            $sql = []; foreach ($set as $col => $v) $sql[] = "$col = :$col";
            $this->run("UPDATE users SET ".implode(", ", $sql)." WHERE username = :username_key", $set + ["username_key" => $name]);
            return $this->go($back, "User successfully updated!");
        }

        private function acceptPartner(string $name): array {
            $has = $this->num("SELECT COUNT(*) FROM users WHERE username = :u AND partner = 0", ["u" => $name]);
            if (!$has) return $this->go("/admin/users", "This user doesn't exist or is already a partner.", "red");
            $this->run("UPDATE users SET partner = 1 WHERE username = :u", ["u" => $name]);
            $this->run("DELETE FROM applications WHERE username = :u", ["u" => $name]);
            $this->message($name, "Partnership", "You just got accepted to the VidLii Partner Program.\n\nThis means you're now able to do a lot of new things and do a lot of things you've done before even better!\n\nFor example you're now able to upload a custom video thumbnail, have a little banner next to your videos and have higher quality videos in general. You're also able to connect your adsense account with VidLii.\n\nI hope you'll enjoy these new features.\n\n~ VidLii");
            return $this->go("/admin/users", "<strong>$name</strong> is now a VidLii Partner!");
        }

        private function denyPartner(string $name, int $reason): array {
            $this->run("DELETE FROM applications WHERE username = :u", ["u" => $name]);
            $why = self::DENY[$reason] ?? "Making low quality content! (Ask ".$this->user["displayname"]." for more info)";
            $this->message($name, "Partnership denied", "Unfortunately you did not get accepted for the VidLii Partner Program.\n\nThe reason for that is: '$why'.\n\nThat does not mean that you can't apply for partner ever again. But we recommend you to not do it now but instead to improve your content and apply again later.\n\nWe wish you luck and a lot of fun with VidLii.\n\n~ VidLii (".$this->user["displayname"].")");
            return $this->go("/admin/users", "<strong>$name</strong>'s application has been denied!");
        }

        private function setBanned(string $name, int $banned): void {
            $this->run("UPDATE users SET banned = :b WHERE username = :u", ["b" => $banned, "u" => $name]);
            $this->run("UPDATE videos SET banned_uploader = :b WHERE uploaded_by = :u", ["b" => $banned, "u" => $name]);
        }

        private function strike(array $u, array $post): array {
            $name = $u["username"]; $back = "/admin/users?u=$name";
            $reason = $this->row("SELECT id, reason FROM ban_reasons WHERE id = :i", ["i" => (int)($post["strike_reason"] ?? 0)]);
            if (!$reason) return $this->go($back, "Pick a ban reason first.", "red");
            $links = []; $lines = "";
            foreach (preg_split("/[\s,]+/", trim((string)($post["strike_videos"] ?? ""))) as $raw) {
                if ($raw === "") continue;
                $url = $this->name((string)(preg_match("/[?&]v=([A-Za-z0-9_\-]+)/", $raw, $m) ? $m[1] : basename($raw)));
                $v = $this->row("SELECT title FROM videos WHERE url = :u AND uploaded_by = :o", ["u" => $url, "o" => $name]);
                if (!$v) return $this->go($back, "The videos you've entered are invalid.", "red");
                $this->run("UPDATE videos SET status = -3 WHERE url = :u", ["u" => $url]);
                $this->run("UPDATE users SET videos = CASE WHEN videos > 0 THEN videos - 1 ELSE 0 END WHERE username = :u", ["u" => $name]);
                $this->run("DELETE FROM videos_flags WHERE url = :u", ["u" => $url]);
                $links[] = $url; $lines .= "- \"".$v["title"]."\" (/watch?v=$url)\n";
            }
            $note = $reason["reason"].". ".trim((string)($post["strike_note"] ?? ""));
            $this->run("INSERT INTO strikes (username, issued_by, issued_on, video_links, comment) VALUES (:u, :i, :t, :l, :c)",
                       ["u" => $name, "i" => $this->user["username"], "t" => time(), "l" => implode(",", $links), "c" => $note]);
            $this->message($name, "Warning: You've received a strike!",
                "This message has been auto-generated to inform you that your account has received a strike for violating our Community Guidelines. All strikes will be removed within 6 (six) months starting from the last strike received, so please use this as a chance to reflect on your actions on VidLii towards the site and the community as a whole. Below is a note from VidLii's administrators:\n\n\"$note\"\n\n".($lines !== "" ? "The following videos were removed:\n$lines\n" : "")."You can check your account's current standing by following the link below:\n/manage_account\n\n-Att, the VidLii staff.",
                $this->user["username"]);
            $tag = "[".$reason["id"]."]";
            $reasons = (string)$u["ban_reasons"];
            $this->run("UPDATE users SET strikes = strikes + 1, ban_reasons = :r WHERE username = :u", ["r" => strpos($reasons, $tag) === false ? $reasons.$tag : $reasons, "u" => $name]);
            $strikes = $this->num("SELECT strikes FROM users WHERE username = :u", ["u" => $name]);
            if ($strikes >= 3 || isset($post["ban_user"])) { $this->setBanned($name, 1); return $this->go($back, "Strike sent and $name has been banned."); }
            return $this->go($back, "Strike successfully sent.");
        }

        private function addUser(array $post): array {
            $back = "/admin/users#add";
            if (!$this->admin()) return $this->go($back, "Only administrators can create users.", "red");
            $name = trim((string)($post["new_username"] ?? "")); $email = trim((string)($post["email"] ?? "")); $pass = (string)($post["password"] ?? "");
            $country = strtoupper(preg_replace("/[^A-Za-z]/", "", (string)($post["country"] ?? ""))) ?: "US";
            $birthday = (string)($post["birthday"] ?? "") ?: "1999-01-01";
            if (!preg_match("/^[A-Za-z0-9_\-]{3,20}$/", $name)) return $this->go($back, "The username must be 3-20 letters, digits, _ or -.", "red");
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return $this->go($back, "Enter a valid e-mail address.", "red");
            if (strlen($pass) < 6) return $this->go($back, "The password needs at least 6 characters.", "red");
            if (!preg_match("/^\d{4}-\d{2}-\d{2}$/", $birthday)) return $this->go($back, "The birthday must look like 1999-01-31.", "red");
            if ($this->num("SELECT COUNT(*) AS c FROM users WHERE username = :u OR displayname = :u", ["u" => $name])) return $this->go($back, "That username is taken.", "red");
            $now = date("Y-m-d H:i:s"); $mod = isset($post["is_mod"]) ? 1 : 0;
            $this->run("INSERT INTO users (username, displayname, email, password, reg_date, last_login, birthday, country, 1st_latest_ip, 2nd_latest_ip, activated, is_mod) VALUES (:u, :u, :e, :p, :n, :n, :b, :c, '', '', 1, :m)",
                ["u" => $name, "e" => $email, "p" => password_hash($pass, PASSWORD_BCRYPT), "n" => $now, "b" => $birthday, "c" => substr($country, 0, 5), "m" => $mod]);
            return $this->go("/admin/users?u=$name", "$name has been created.");
        }

        private function deleteUser(array $u): void {
            $name = $u["username"]; $root = $this->root();
            foreach ($this->rows("SELECT url FROM videos WHERE uploaded_by = :u", ["u" => $name]) as $v) $this->deleteVideo($v["url"]);
            foreach ($this->rows("SELECT purl FROM playlists WHERE created_by = :u", ["u" => $name]) as $p) $this->deletePlaylist($p["purl"]);
            foreach ([["subscriptions", "subscriber = :u OR subscription = :u"], ["friends", "friend_1 = :u OR friend_2 = :u"], ["video_comments", "by_user = :u"],
                      ["channel_comments", "by_user = :u OR on_channel = :u"], ["private_messages", "from_user = :u OR to_user = :u"], ["bulletins", "by_user = :u"],
                      ["video_favorites", "favorite_by = :u"], ["video_ratings", "user_rated = :u"], ["users_block", "blocker = :u OR blocked = :u"],
                      ["applications", "username = :u"], ["strikes", "username = :u"], ["videos_flags", "by_user = :u"], ["feature_suggestions", "from_user = :u"],
                      ["themes", "owner = :u"], ["terminations", "username = :u"]] as [$table, $cond]) $this->run("DELETE FROM $table WHERE $cond", ["u" => $name]);
            $this->run("DELETE FROM sessions WHERE user = :id", ["id" => (int)$u["id"]]);
            $this->run("DELETE FROM users WHERE username = :u", ["u" => $name]);
            foreach ((array)glob("$root/usfi/bg/$name.*") as $f) @unlink($f);
            @unlink("$root/usfi/bner/$name.png");
        }

        /* ---------- shared deletions ---------- */
        private function deleteVideo(string $url): bool {
            $v = $this->row("SELECT uploaded_by, displayviews, privacy FROM videos WHERE url = :u", ["u" => $url]);
            if (!$v) return false;
            $views = (int)$v["displayviews"]; $owner = $v["uploaded_by"];
            foreach (["videos", "uploads", "converting", "video_comments", "recently_viewed", "videos_flags", "video_ratings", "video_favorites", "video_responses", "playlists_videos", "contest_entries"] as $t)
                $this->run("DELETE FROM $t WHERE url = :u", ["u" => $url]);
            $this->run("UPDATE converting SET queue = CASE WHEN queue > 0 THEN queue - 1 ELSE 0 END");
            if ((int)$v["privacy"] === 0) $this->run("UPDATE users SET videos = CASE WHEN videos > 0 THEN videos - 1 ELSE 0 END WHERE username = :u", ["u" => $owner]);
            $this->run("UPDATE users SET video_views = video_views - $views WHERE username = :u", ["u" => $owner]);
            $this->run("UPDATE most_viewed_month SET amount = amount - $views WHERE username = :u", ["u" => $owner]);
            $this->run("UPDATE most_viewed_week SET amount = amount - $views WHERE username = :u", ["u" => $owner]);
            $this->run("INSERT INTO videos_deleted (id) VALUES (:u)", ["u" => $url]);
            $root = $this->root();
            @unlink("$root/usfi/thmp/$url.jpg"); @unlink("$root/usfi/prvw/$url.jpg");
            foreach (["conv", "conv_2", "v"] as $dir) foreach ((array)glob("$root/usfi/$dir/$url.*") as $f) @unlink($f);
            return true;
        }

        private function deletePlaylist(string $purl): void {
            $this->run("DELETE FROM playlists_videos WHERE purl = :p", ["p" => $purl]);
            $this->run("DELETE FROM playlists WHERE purl = :p", ["p" => $purl]);
        }

        private function deleteChannelComment(int $id): void {
            $c = $this->row("SELECT on_channel FROM channel_comments WHERE id = :i", ["i" => $id]);
            if (!$c) return;
            $this->run("DELETE FROM channel_comments WHERE id = :i", ["i" => $id]);
            $this->run("UPDATE users SET channel_comments = CASE WHEN channel_comments > 0 THEN channel_comments - 1 ELSE 0 END WHERE username = :u", ["u" => $c["on_channel"]]);
        }

        private function deleteVideoComment(int $id): void {
            $c = $this->row("SELECT url FROM video_comments WHERE id = :i", ["i" => $id]);
            if (!$c) return;
            $gone = 1 + $this->num("SELECT COUNT(*) FROM video_comments WHERE reply_to = :i", ["i" => $id]);
            $this->run("DELETE FROM video_comments WHERE id = :i OR reply_to = :i", ["i" => $id]);
            $this->run("UPDATE videos SET comments = CASE WHEN comments >= $gone THEN comments - $gone ELSE 0 END WHERE url = :u", ["u" => $c["url"]]);
        }

        /* ---------- videos ---------- */
        private function page_videos(array $get): array {
            if (!empty($get["v"])) {
                $v = $this->row("SELECT videos.*, users.displayname FROM videos INNER JOIN users ON videos.uploaded_by = users.username WHERE videos.url = :u", ["u" => $this->name((string)$get["v"])]);
                if (!$v) return $this->go("/admin/videos", "This video doesn't exist!", "red");
                return ["video", [
                    "v" => $v, "date" => substr((string)$v["uploaded_on"], 0, 10),
                    "flags" => $this->rows("SELECT by_user, reason, submit_on FROM videos_flags WHERE url = :u", ["u" => $v["url"]]),
                    "ncomments" => $this->num("SELECT COUNT(*) FROM video_comments WHERE url = :u", ["u" => $v["url"]]),
                ]];
            }
            $q = trim((string)($get["q"] ?? "")); $f = (string)($get["f"] ?? "");
            $where = []; $params = [];
            if ($q !== "") { $where[] = "(title LIKE :q OR description LIKE :q OR tags LIKE :q OR uploaded_by LIKE :q OR url = :url)"; $params["q"] = $this->like($q); $params["url"] = $q; }
            $filters = ["private" => "privacy <> 0", "struck" => "status = -3", "featured" => "featured = 1", "front" => "frontpage = 1", "shadow" => "shadowbanned_uploader = 1 OR status = -4", "banned" => "banned_uploader = 1", "flagged" => "url IN (SELECT url FROM videos_flags)"];
            if (isset($filters[$f])) $where[] = "(".$filters[$f].")";
            $sort = ["new" => "uploaded_on DESC", "old" => "uploaded_on ASC", "title" => "title ASC", "views" => "views DESC", "comments" => "comments DESC"][$get["s"] ?? "new"] ?? "uploaded_on DESC";
            return ["videos", ["list" => $this->paged("FROM videos".($where ? " WHERE ".implode(" AND ", $where) : ""), "url, title, uploaded_by, uploaded_on, views, comments, status, privacy, featured, frontpage", $sort, $params, (int)($get["p"] ?? 1)), "q" => $q, "f" => $f, "s" => (string)($get["s"] ?? "new")]];
        }

        private function do_videos(array $get, array $post, array $files): ?array {
            if (isset($post["lookup"])) {
                $raw = trim((string)$post["v"]);
                $url = $this->name((string)(preg_match("/[?&]v=([A-Za-z0-9_\-]+)/", $raw, $m) ? $m[1] : basename($raw)));
                return $this->row("SELECT url FROM videos WHERE url = :u", ["u" => $url]) ? $this->go("/admin/videos?v=$url", "") : $this->go("/admin/videos", "This video doesn't exist!", "red");
            }
            $url = $this->name((string)($post["url"] ?? $get["v"] ?? ""));
            $v = $url === "" ? null : $this->row("SELECT * FROM videos WHERE url = :u", ["u" => $url]);
            if (!$v) return null;
            $back = "/admin/videos?v=$url";
            if (isset($post["delete_video"])) { $this->deleteVideo($url); return $this->go("/admin/videos", "This video has been successfully deleted!"); }
            if (isset($post["clear_flags"])) { $this->run("DELETE FROM videos_flags WHERE url = :u", ["u" => $url]); return $this->go($back, "Flags cleared."); }
            if (isset($post["clear_comments"])) { $this->run("DELETE FROM video_comments WHERE url = :u", ["u" => $url]); $this->run("UPDATE videos SET comments = 0 WHERE url = :u", ["u" => $url]); return $this->go($back, "All comments on this video were deleted."); }
            if (isset($post["set_status"])) {
                $allowed = [0, 1, 2, -3, -4]; $s = (int)$post["status"];
                if (!in_array($s, $allowed, true)) return $this->go($back, "Invalid status.", "red");
                $this->run("UPDATE videos SET status = :s WHERE url = :u", ["s" => $s, "u" => $url]);
                return $this->go($back, "Status changed.");
            }
            if (isset($post["save_video"])) {
                $title = mb_substr(trim(strip_tags((string)($post["video_title"] ?? ""))), 0, 101);
                if ($title === "") return $this->go($back, "A title is required.", "red");
                $date = (string)($post["upload_date"] ?? "");
                $d = \DateTime::createFromFormat("Y-m-d", $date);
                $set = [
                    "title" => $title, "description" => mb_substr(trim(strip_tags((string)($post["video_description"] ?? ""))), 0, 1100),
                    "tags" => mb_substr(trim(strip_tags((string)($post["video_tags"] ?? ""))), 0, 260),
                    "category" => min(15, max(1, (int)($post["video_category"] ?? 1))), "privacy" => min(2, max(0, (int)($post["privacy"] ?? 0))),
                    "featured" => !empty($post["featured"]) ? 1 : 0, "frontpage" => !empty($post["frontpage"]) ? 1 : 0,
                ];
                if ($d && $d->format("Y-m-d") === $date && $date !== substr((string)$v["uploaded_on"], 0, 10)) $set["uploaded_on"] = $date." ".(substr((string)$v["uploaded_on"], 11) ?: "00:00:00");
                if ($this->admin()) {
                    foreach (["views", "displayviews", "watched", "1_star", "2_star", "3_star", "4_star", "5_star"] as $c) if (isset($post[$c])) $set[$c] = max(0, (int)$post[$c]);
                    if (isset($set["views"]) && $set["views"] != $v["views"]) $this->run("UPDATE users SET video_views = video_views + :d WHERE username = :u", ["d" => $set["views"] - (int)$v["views"], "u" => $v["uploaded_by"]]);
                }
                $sql = []; $params = [];
                foreach ($set as $col => $val) { $sql[] = (ctype_digit($col[0]) ? "`$col`" : $col)." = :c".count($params); $params["c".count($params)] = $val; }
                $params["k"] = $url;
                $this->run("UPDATE videos SET ".implode(", ", $sql)." WHERE url = :k", $params);
                return $this->go($back, "Video successfully saved!");
            }
            return null;
        }

        /* ---------- comments ---------- */
        private function page_comments(array $get): array {
            $type = ($get["t"] ?? "video") === "channel" ? "channel" : "video";
            $q = trim((string)($get["q"] ?? "")); $by = $this->name((string)($get["by"] ?? ""));
            $where = []; $params = [];
            if ($q !== "") { $where[] = "comment LIKE :q"; $params["q"] = $this->like($q); }
            if ($by !== "") { $where[] = "by_user = :b"; $params["b"] = $by; }
            $w = $where ? " WHERE ".implode(" AND ", $where) : "";
            $list = $type === "video"
                ? $this->paged("FROM video_comments$w", "id, url AS target, comment, by_user, date_sent AS date, reply_to", "id DESC", $params, (int)($get["p"] ?? 1))
                : $this->paged("FROM channel_comments$w", "id, on_channel AS target, comment, by_user, date, 0 AS reply_to", "id DESC", $params, (int)($get["p"] ?? 1));
            return ["comments", ["list" => $list, "kind" => $type, "q" => $q, "by" => $by]];
        }

        private function do_comments(array $get, array $post, array $files): ?array {
            $type = ($post["t"] ?? "video") === "channel" ? "channel" : "video";
            $back = "/admin/comments?t=$type&q=".urlencode((string)($post["q"] ?? ""))."&by=".urlencode((string)($post["by"] ?? ""));
            $ids = array_map("intval", (array)($post["ids"] ?? []));
            if (!$ids) return $this->go($back, "Select at least one comment.", "red");
            foreach ($ids as $id) { $type === "video" ? $this->deleteVideoComment($id) : $this->deleteChannelComment($id); }
            return $this->go($back, count($ids)." comment(s) deleted.");
        }

        /* ---------- content: playlists, themes, bulletins, reports, messages ---------- */
        private function page_content(array $get): array {
            $t = in_array($get["t"] ?? "", ["playlists", "themes", "bulletins", "reports", "responses"], true) ? $get["t"] : "playlists";
            $q = trim((string)($get["q"] ?? "")); $p = (int)($get["p"] ?? 1); $params = []; $like = "";
            if ($q !== "") { $params["q"] = $this->like($q); }
            $cond = fn(string $cols) => $q !== "" ? " WHERE ".implode(" OR ", array_map(fn($c) => "$c LIKE :q", explode(",", $cols))) : "";
            $list = match ($t) {
                "playlists" => $this->paged("FROM playlists".$cond("title,description,created_by"), "purl, title, created_by, created_on, status", "created_on DESC", $params, $p),
                "themes" => $this->paged("FROM themes".$cond("title,description,owner"), "url, title, owner, upload_date, installs, accepted", "upload_date DESC", $params, $p),
                "bulletins" => $this->paged("FROM bulletins".$cond("content,by_user"), "id, content, by_user, date", "date DESC", $params, $p),
                "reports" => $this->paged("FROM reports".$cond("report_from,report_to,report_description"), "id, report_from, report_to, report_type, report_description, reported", "id DESC", $params, $p),
                "responses" => $this->paged("FROM video_responses".$cond("url,url_response,response_user"), "id, url, url_response, response_user, date, accepted", "id DESC", $params, $p),
            };
            return ["content", ["list" => $list, "tab" => $t, "q" => $q]];
        }

        private function do_content(array $get, array $post, array $files): ?array {
            $t = (string)($post["t"] ?? "playlists"); $back = "/admin/content?t=$t";
            $id = (string)($post["id"] ?? "");
            switch ($t) {
                case "playlists": if (isset($post["delete"])) { $this->deletePlaylist($this->name($id)); return $this->go($back, "Playlist deleted."); } break;
                case "themes":
                    if (isset($post["delete"])) { $this->run("DELETE FROM themes WHERE url = :u", ["u" => $this->name($id)]); return $this->go($back, "Theme deleted."); }
                    if (isset($post["toggle"])) { $this->run("UPDATE themes SET accepted = CASE WHEN accepted = 1 THEN 0 ELSE 1 END WHERE url = :u", ["u" => $this->name($id)]); return $this->go($back, "Theme status changed."); }
                    break;
                case "bulletins": if (isset($post["delete"])) { $this->run("DELETE FROM bulletins WHERE id = :i", ["i" => (int)$id]); return $this->go($back, "Bulletin deleted."); } break;
                case "reports": if (isset($post["delete"])) { $this->run("DELETE FROM reports WHERE id = :i", ["i" => (int)$id]); return $this->go($back, "Report removed."); } break;
                case "responses": if (isset($post["delete"])) { $this->run("DELETE FROM video_responses WHERE id = :i", ["i" => (int)$id]); return $this->go($back, "Response removed."); } break;
            }
            return null;
        }

        /* ---------- blog ---------- */
        private function page_blog(array $get): array {
            if (isset($get["id"])) {
                $post = $this->row("SELECT * FROM blog WHERE id = :i", ["i" => (int)$get["id"]]);
                return $post ? ["blog", ["post" => $post, "mode" => "edit"]] : $this->go("/admin/blog", "There is no such post", "red");
            }
            if (($get["a"] ?? "") === "new") return ["blog", ["mode" => "new", "post" => ["title" => "", "content" => ""]]];
            return ["blog", ["mode" => "list", "posts" => $this->rows("SELECT id, title, date FROM blog ORDER BY id DESC")]];
        }

        private function do_blog(array $get, array $post, array $files): ?array {
            $title = trim((string)($post["blog_title"] ?? "")); $content = trim((string)($post["blog_content"] ?? ""));
            if (isset($post["delete_post"])) { $this->run("DELETE FROM blog WHERE id = :i", ["i" => (int)$post["id"]]); return $this->go("/admin/blog", "Post deleted successfully"); }
            if ($title === "" || $content === "") return $this->go("/admin/blog".(isset($post["id"]) ? "?id=".(int)$post["id"] : "?a=new"), "Fields must be filled", "red");
            if (isset($post["blog_edit"])) { $this->run("UPDATE blog SET title = :t, content = :c WHERE id = :i", ["t" => $title, "c" => $content, "i" => (int)$post["id"]]); return $this->go("/admin/blog", "Post edited successfully"); }
            if (isset($post["blog_new"])) { $this->run("INSERT INTO blog (title, content, date) VALUES (:t, :c, :d)", ["t" => $title, "c" => $content, "d" => $this->now()]); return $this->go("/admin/blog", "Blog Post successfully submitted!"); }
            return null;
        }

        /* ---------- contest & election ---------- */
        private function cfg(string $name, string $default = ""): string {
            $r = $this->row("SELECT value FROM settings WHERE name = :n", ["n" => $name]);
            return $r && $r["value"] !== "" ? (string)$r["value"] : $default;
        }

        private function page_contests(array $get): array {
            $winners = json_decode($this->cfg("contest_winners"), true);
            if (!is_array($winners)) $winners = \VidLii\Modules\Contest::WINNERS;
            return ["contests", [
                "tab" => ($get["tab"] ?? "") === "election" ? "election" : "contest",
                "contest" => ["title" => $this->cfg("contest_title", "June Video Contest"), "theme" => $this->cfg("contest_theme", "VidLii"),
                    "prize" => $this->cfg("contest_prize", "$5 and a permanent feature on the contest page"), "image" => $this->cfg("contest_image", "/img/Vidlii6.png"),
                    "open" => $this->cfg("contest_open", "1") === "1"],
                "winners" => $winners,
                "entries" => $this->rows("SELECT c.url, c.votes, v.title FROM contest_entries c LEFT JOIN videos v ON v.url = c.url ORDER BY c.votes DESC"),
                "election" => ["open" => $this->cfg("election_open", "1") === "1", "winner" => $this->cfg("election_winner")],
                "applicants" => $this->rows("SELECT * FROM election_applications ORDER BY votes DESC, username ASC"),
            ]];
        }

        private function do_contests(array $get, array $post, array $files): ?array {
            $c = "/admin/contests"; $e = "/admin/contests?tab=election";
            $text = fn(string $k, int $max = 200) => mb_substr(trim((string)($post[$k] ?? "")), 0, $max);
            if (isset($post["save_contest"])) {
                $img = $text("image", 200);
                if ($img !== "" && !preg_match("~^(/[\w./-]+|https?://[^\s\"'<>]+)$~", $img)) return $this->go($c, "The image must be a site path or an http(s) address", "red");
                foreach (["title", "theme", "prize"] as $k) $this->setting("contest_$k", $text($k));
                $this->setting("contest_image", $img); $this->setting("contest_open", isset($post["open"]) ? "1" : "0");
                return $this->go($c, "Contest saved");
            }
            if (isset($post["new_contest"])) {
                if ($text("title") === "") return $this->go($c, "Give the new contest a title", "red");
                foreach (["title", "theme", "prize"] as $k) $this->setting("contest_$k", $text($k));
                $this->run("DELETE FROM contest_entries"); $this->run("DELETE FROM contest_votes"); $this->setting("contest_open", "1");
                return $this->go($c, "New contest started, entries and votes were cleared");
            }
            if (isset($post["close_contest"])) {
                $top = $this->row("SELECT c.url, v.title FROM contest_entries c INNER JOIN videos v ON v.url = c.url ORDER BY c.votes DESC LIMIT 1");
                $heading = $text("heading", 60);
                if ($top && $heading !== "") {
                    $list = json_decode($this->cfg("contest_winners"), true);
                    if (!is_array($list)) $list = \VidLii\Modules\Contest::WINNERS;
                    array_unshift($list, [$heading, $top["url"], $top["title"]]);
                    $this->setting("contest_winners", json_encode($list));
                }
                $this->setting("contest_open", "0");
                return $this->go($c, $top && $heading !== "" ? "Contest closed, the winner was added to the list" : "Contest closed (no winner recorded: it needs entries and a heading)");
            }
            if (isset($post["add_entry"])) {
                $url = $this->name($text("url", 11));
                if (!$this->num("SELECT COUNT(*) AS c FROM videos WHERE url = :u", ["u" => $url])) return $this->go($c, "There is no such video", "red");
                if (!$this->num("SELECT COUNT(*) AS c FROM contest_entries WHERE url = :u", ["u" => $url])) $this->run("INSERT INTO contest_entries (url, votes) VALUES (:u, 0)", ["u" => $url]);
                return $this->go($c, "Entry added");
            }
            if (isset($post["remove_entry"])) {
                $url = $this->name((string)($post["url"] ?? ""));
                $this->run("DELETE FROM contest_entries WHERE url = :u", ["u" => $url]); $this->run("DELETE FROM contest_votes WHERE url = :u", ["u" => $url]);
                return $this->go($c, "Entry removed");
            }
            if (isset($post["remove_winner"])) {
                $list = json_decode($this->cfg("contest_winners"), true);
                if (!is_array($list)) $list = \VidLii\Modules\Contest::WINNERS;
                unset($list[(int)$post["index"]]);
                $this->setting("contest_winners", json_encode(array_values($list)));
                return $this->go($c, "Winner removed");
            }

            if (isset($post["save_election"])) {
                $winner = $text("winner", 20);
                if ($winner !== "" && !$this->num("SELECT COUNT(*) AS c FROM election_applications WHERE username = :u", ["u" => $winner])) return $this->go($e, "The winner must be an applicant", "red");
                $this->setting("election_open", isset($post["open"]) ? "1" : "0"); $this->setting("election_winner", $winner);
                return $this->go($e, "Election saved");
            }
            if (isset($post["add_applicant"])) {
                $u = $this->row("SELECT username, birthday FROM users WHERE username = :u", ["u" => $text("username", 20)]);
                if (!$u) return $this->go($e, "There is no such user", "red");
                if ($this->num("SELECT COUNT(*) AS c FROM election_applications WHERE username = :u", ["u" => $u["username"]])) return $this->go($e, "That user has already applied", "red");
                $why = $text("why", 2000);
                if ($why === "") return $this->go($e, "An applicant needs a statement", "red");
                $this->run("INSERT INTO election_applications (username, why, birthday, banned, partnered, deleted, conceded, votes) VALUES (:u, :w, :b, 0, 0, 0, 0, 0)", ["u" => $u["username"], "w" => $why, "b" => $u["birthday"]]);
                return $this->go($e, "Applicant added");
            }
            if (isset($post["edit_applicant"])) {
                $this->run("UPDATE election_applications SET why = :w, banned = :b, partnered = :p, deleted = :d, conceded = :c WHERE username = :u",
                    ["w" => $text("why", 2000), "b" => isset($post["banned"]) ? 1 : 0, "p" => isset($post["partnered"]) ? 1 : 0, "d" => isset($post["deleted"]) ? 1 : 0, "c" => isset($post["conceded"]) ? 1 : 0, "u" => $text("username", 20)]);
                return $this->go($e, "Applicant saved");
            }
            if (isset($post["delete_applicant"])) {
                $u = $text("username", 20);
                $this->run("DELETE FROM election_votes WHERE candidate = :u", ["u" => $u]); $this->run("DELETE FROM election_applications WHERE username = :u", ["u" => $u]);
                if ($this->cfg("election_winner") === $u) $this->setting("election_winner", "");
                return $this->go($e, "Applicant deleted, their voters can vote again");
            }
            if (isset($post["recount"])) {
                $this->run("UPDATE election_applications SET votes = (SELECT COUNT(*) FROM election_votes WHERE election_votes.candidate = election_applications.username)");
                return $this->go($e, "Votes recounted");
            }
            if (isset($post["reset_votes"])) {
                $this->run("DELETE FROM election_votes"); $this->run("UPDATE election_applications SET votes = 0"); $this->setting("election_winner", "");
                return $this->go($e, "All votes were cleared");
            }
            return null;
        }

        /* ---------- bans & strikes ---------- */
        private function page_bans(array $get): array {
            return ["bans", [
                "reasons" => $this->rows("SELECT id, reason FROM ban_reasons ORDER BY id ASC"),
                "ranges" => $this->admin() ? $this->rows("SELECT bid, ip_range FROM iprange_bans ORDER BY bid DESC") : [],
                "strikes" => $this->rows("SELECT rowid AS rid, username, issued_by, issued_on, comment FROM strikes ORDER BY issued_on DESC LIMIT 50"),
                "banned" => $this->rows("SELECT username, displayname, strikes FROM users WHERE banned = 1 ORDER BY username ASC LIMIT 200"),
                "badboys" => $this->admin() ? $this->rows("SELECT ip, submit_date, username, agent FROM badboys ORDER BY submit_date DESC LIMIT 50") : [],
            ]];
        }

        private function do_bans(array $get, array $post, array $files): ?array {
            $back = "/admin/bans";
            if (isset($post["add_reason"])) { $r = trim((string)$post["reason"]); if ($r === "") return $this->go($back, "Enter a reason.", "red"); $this->run("INSERT INTO ban_reasons (reason) VALUES (:r)", ["r" => mb_substr($r, 0, 255)]); return $this->go($back, "Ban reason added."); }
            if (isset($post["edit_reason"])) { $this->run("UPDATE ban_reasons SET reason = :r WHERE id = :i", ["r" => mb_substr(trim((string)$post["reason"]), 0, 255), "i" => (int)$post["id"]]); return $this->go($back, "Ban reason updated."); }
            if (isset($post["delete_reason"])) { $this->run("DELETE FROM ban_reasons WHERE id = :i", ["i" => (int)$post["id"]]); return $this->go($back, "Ban reason deleted."); }
            if (isset($post["remove_strike"])) {
                $s = $this->row("SELECT username FROM strikes WHERE rowid = :r", ["r" => (int)$post["rid"]]);
                if ($s) {
                    $this->run("DELETE FROM strikes WHERE rowid = :r", ["r" => (int)$post["rid"]]);
                    $this->run("UPDATE users SET strikes = CASE WHEN strikes > 0 THEN strikes - 1 ELSE 0 END WHERE username = :u", ["u" => $s["username"]]);
                }
                return $this->go($back, "Strike removed.");
            }
            if (!$this->admin()) return null;
            if (isset($post["add_range"])) {
                $r = trim((string)$post["ip_range"]);
                if (!preg_match("/^[0-9a-fA-F:.\/*%-]+$/", $r)) return $this->go($back, "That isn't a valid IP or range.", "red");
                $this->run("INSERT INTO iprange_bans (ip_range) VALUES (:r)", ["r" => $r]);
                return $this->go($back, "IP range banned.");
            }
            if (isset($post["delete_range"])) { $this->run("DELETE FROM iprange_bans WHERE bid = :i", ["i" => (int)$post["id"]]); return $this->go($back, "IP range unbanned."); }
            if (isset($post["clear_badboys"])) { $this->run("DELETE FROM badboys"); return $this->go($back, "Rate-limit list cleared."); }
            return null;
        }

        /* ---------- settings (administrators): general, mail, cron, tools ---------- */
        private const TABS = ["general" => "General", "mail" => "Mail", "captcha" => "Captcha", "cron" => "Cron", "tools" => "Tools"];
        private const MAIL = ["mail_enabled", "mail_host", "mail_port", "mail_security", "mail_username", "mail_from", "mail_from_name", "mail_verification", "mail_verify_cert"];

        private function tableExists(string $table): bool {
            $r = $this->api->db("SELECT COUNT(*) AS c FROM $table");
            return isset($r["count"]) && ($r["status"] ?? 1) >= 0;
        }

        private function tools(): array {
            return [
                "friends" => ["UPDATE users SET friends = (SELECT COUNT(*) FROM friends WHERE (friend_1 = users.username OR friend_2 = users.username) AND status = 1)", "Friend counts"],
                "subscribers" => ["UPDATE users SET subscribers = (SELECT COUNT(*) FROM subscriptions WHERE subscription = users.username)", "Subscriber counts"],
                "subscriptions" => ["UPDATE users SET subscriptions = (SELECT COUNT(*) FROM subscriptions WHERE subscriber = users.username)", "Subscription counts"],
                "favorites" => ["UPDATE users SET favorites = (SELECT COUNT(*) FROM video_favorites WHERE favorite_by = users.username)", "Favorite counts"],
                "video_comments" => ["UPDATE videos SET comments = (SELECT COUNT(*) FROM video_comments WHERE video_comments.url = videos.url)", "Video comment counts"],
                "channel_comments" => ["UPDATE users SET channel_comments = (SELECT COUNT(*) FROM channel_comments WHERE on_channel = users.username)", "Channel comment counts"],
                "expired_sessions" => ["DELETE FROM sessions WHERE remembered = 0 AND last_access < '".date("Y-m-d H:i:s", time() - 86400 * 30)."'", "Remove old sessions"],
                "expired_terminations" => ["DELETE FROM terminations WHERE issued < ".(time() - 86400), "Remove expired termination codes"],
            ];
        }

        private function page_settings(array $get): array {
            $tab = isset(self::TABS[$get["tab"] ?? ""]) ? $get["tab"] : "general";
            $s = [];
            foreach ($this->rows("SELECT name, value FROM settings") as $r) $s[$r["name"]] = $r["value"];
            $o = [];
            foreach ($this->rows("SELECT option_name, value FROM options") as $r) $o[$r["option_name"]] = $r["value"];
            $mail = [];
            foreach (self::MAIL as $k) $mail[substr($k, 5)] = $s[$k] ?? "";
            $mail["password_set"] = ($s["mail_password"] ?? "") !== "";
            $captcha = ["enabled" => ($s["captcha_enabled"] ?? "0") === "1", "length" => max(3, min(8, (int)($s["captcha_length"] ?? 5))), "mode" => ($s["captcha_mode"] ?? "image") === "math" ? "math" : "image", "gd" => function_exists("imagecreatetruecolor"), "table" => $this->tableExists("captcha_challenges")];
            $args = ["tab" => $tab, "tabs" => self::TABS, "s" => $s, "o" => $o, "mail" => $mail, "captcha" => $captcha, "tools" => array_map(fn($t) => $t[1], $this->tools())];
            if ($tab === "cron") $args += $this->cronData((int)($get["job"] ?? 0));
            return ["settings", $args];
        }

        private function do_settings(array $get, array $post, array $files): ?array {
            $tab = isset(self::TABS[$post["tab"] ?? ""]) ? $post["tab"] : "general";
            $back = "/admin/settings?tab=$tab";
            if (isset($post["save_pages"])) {
                foreach (["signup", "login", "uploader", "videos", "channels"] as $k) $this->setting($k, !empty($post[$k]) ? 1 : 0);
                return $this->go($back, "Settings changed!");
            }
            if (isset($post["save_text"])) {
                $top = html_entity_decode((string)($post["top_message"] ?? ""));
                if (stripos($top, "<script") !== false) return $this->go($back, "You cannot use scripts!", "red");
                $this->setting("top_text", $top);
                return $this->go($back, "Changed!");
            }
            if (isset($post["save_site"])) {
                foreach (["title", "slogan"] as $k) if (isset($post[$k]) && trim($post[$k]) !== "") $this->option($k, trim((string)$post[$k]));
                return $this->go($back, "Site details saved.");
            }
            if (isset($post["save_logo"])) return $this->saveLogo($post, $files, $back);
            if (isset($post["save_mail"])) return $this->saveMail($post, $back);
            if (isset($post["save_captcha"])) {
                if (!empty($post["captcha_enabled"]) && !$this->tableExists("captcha_challenges")) return $this->go($back, "The captcha_challenges table doesn't exist yet. Run php bin/vidlii migrate first.", "red");
                $this->setting("captcha_enabled", !empty($post["captcha_enabled"]) ? 1 : 0);
                $this->setting("captcha_length", max(3, min(8, (int)($post["captcha_length"] ?? 5))));
                $this->setting("captcha_mode", ($post["captcha_mode"] ?? "") === "math" ? "math" : "image");
                return $this->go($back, "Captcha settings saved.");
            }
            if (isset($post["test_mail"])) return $this->testMail($back);
            foreach ($this->tools() as $key => [$sql, $label]) if (isset($post["job_$key"])) { $this->run($sql); return $this->go($back, "$label recalculated or cleaned."); }
            if ($tab === "cron") return $this->doCron($post, $back);
            return null;
        }

        private function saveLogo(array $post, array $files, string $back): array {
            $cur = $this->row("SELECT value FROM settings WHERE name = 'logo'")["value"] ?? "0";
            if (($post["logo"] ?? "0") == "0") {
                $this->setting("logo", 0);
                if ($cur !== "0" && $cur !== "") @unlink($this->root()."/img/".$this->name((string)$cur).".png");
                return $this->go($back, "Logo changed to default!");
            }
            $f = $files["logo_file"] ?? null;
            if (!$f || ($f["error"] ?? 4) !== UPLOAD_ERR_OK || $f["size"] > 5000000) return $this->go($back, "Nothing changed!", "red");
            $img = @imagecreatefromstring((string)file_get_contents($f["tmp_name"]));
            if (!$img) return $this->go($back, "That isn't a valid image.", "red");
            $out = imagecreatetruecolor(500, 196); imagealphablending($out, false); imagesavealpha($out, true);
            imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
            imagecopyresampled($out, $img, 0, 0, 0, 0, 500, 196, imagesx($img), imagesy($img));
            $id = substr(bin2hex(random_bytes(4)), 0, 4);
            if (!imagepng($out, $this->root()."/img/$id.png")) return $this->go($back, "The logo couldn't be saved.", "red");
            if ($cur !== "0" && $cur !== "") @unlink($this->root()."/img/".$this->name((string)$cur).".png");
            $this->setting("logo", $id);
            return $this->go($back, "Logo changed!");
        }

        /* ---- mail credentials (used by the upcoming mailing facility) ---- */
        private function saveMail(array $post, string $back): array {
            $host = trim((string)($post["mail_host"] ?? ""));
            if ($host !== "" && !preg_match("/^[A-Za-z0-9.\-]{1,255}$/", $host)) return $this->go($back, "The mail server host is invalid.", "red");
            $port = (int)($post["mail_port"] ?? 587);
            if ($port < 1 || $port > 65535) return $this->go($back, "The port must be between 1 and 65535.", "red");
            $security = in_array($post["mail_security"] ?? "", ["none", "tls", "ssl"], true) ? $post["mail_security"] : "tls";
            $from = trim((string)($post["mail_from"] ?? ""));
            if ($from !== "" && !filter_var($from, FILTER_VALIDATE_EMAIL)) return $this->go($back, "The sender address isn't a valid e-mail address.", "red");
            if (!empty($post["mail_verification"]) && (empty($post["mail_enabled"]) || $host === "")) return $this->go($back, "Switch on mail sending and enter a host before requiring verification.", "red");
            $this->setting("mail_enabled", !empty($post["mail_enabled"]) ? 1 : 0);
            $this->setting("mail_verification", !empty($post["mail_verification"]) ? 1 : 0);
            $this->setting("mail_verify_cert", !empty($post["mail_verify_cert"]) ? 1 : 0);
            $this->setting("mail_host", $host);
            $this->setting("mail_port", $port);
            $this->setting("mail_security", $security);
            $this->setting("mail_username", mb_substr(trim((string)($post["mail_username"] ?? "")), 0, 255));
            $this->setting("mail_from", $from);
            $this->setting("mail_from_name", mb_substr(trim(strip_tags((string)($post["mail_from_name"] ?? ""))), 0, 100));
            if (!empty($post["clear_password"])) $this->setting("mail_password", "");
            elseif (($post["mail_password"] ?? "") !== "") $this->setting("mail_password", (string)$post["mail_password"]);
            return $this->go($back, "Mail settings saved.");
        }

        private function testMail(string $back): array {
            $host = (string)($this->row("SELECT value FROM settings WHERE name = 'mail_host'")["value"] ?? "");
            $port = (int)($this->row("SELECT value FROM settings WHERE name = 'mail_port'")["value"] ?? 587);
            $sec = (string)($this->row("SELECT value FROM settings WHERE name = 'mail_security'")["value"] ?? "tls");
            if ($host === "") return $this->go($back, "Save a mail server host first.", "red");
            $link = @stream_socket_client(($sec === "ssl" ? "ssl://" : "tcp://")."$host:$port", $no, $err, 6);
            if (!$link) return $this->go($back, "Couldn't connect to $host:$port ($err).", "red");
            stream_set_timeout($link, 5);
            $banner = trim((string)fgets($link, 512));
            fclose($link);
            $to = (string)($this->row("SELECT email FROM users WHERE id = :i", ["i" => (int)$this->user["id"]])["email"] ?? "");
            $mailer = new \VidLii\Mailer($this->api);
            if (!$mailer->ready()) return $this->go($back, "Connected to $host:$port".($banner !== "" ? " - ".htmlspecialchars($banner) : "").". Switch on \"Send e-mails\" and save to send a test message.");
            if (!$mailer->send($to, "VidLii test e-mail", "This is a test e-mail from the VidLii admin panel. Mail sending works.")) return $this->go($back, "Connected, but the test e-mail failed: ".htmlspecialchars($mailer->error), "red");
            return $this->go($back, "Connected to $host:$port and sent a test e-mail to $to.");
        }

        /* ---- cron manager ---- */
        private function cronEnv(): array {
            $win = PHP_OS_FAMILY === "Windows";
            $disabled = array_map("trim", explode(",", (string)ini_get("disable_functions")));
            $exec = function_exists("exec") && !in_array("exec", $disabled, true);
            $saved = (string)($this->row("SELECT value FROM settings WHERE name = 'cron_php'")["value"] ?? "");
            $guess = $win ? PHP_BINDIR."\\php.exe" : (is_file(PHP_BINDIR."/php") ? PHP_BINDIR."/php" : "/usr/bin/php");
            $php = $saved !== "" ? $saved : $guess;
            $root = $this->root();
            $ffmpeg = $win ? "bin/win/ffmpeg.exe" : "bin/linux/ffmpeg";
            $ffprobe = $win ? "bin/win/ffprobe.exe" : "bin/linux/ffprobe";
            return [
                "os" => PHP_OS_FAMILY, "windows" => $win, "exec" => $exec, "php" => $php, "php_saved" => $saved, "php_ok" => is_file($php),
                "root" => $win ? str_replace("/", "\\", $root) : $root,
                "ffmpeg" => $ffmpeg, "ffmpeg_ok" => is_file("$root/$ffmpeg"), "ffprobe" => $ffprobe, "ffprobe_ok" => is_file("$root/$ffprobe"),
                "scheduler" => $win ? "Windows Task Scheduler (schtasks)" : "crontab",
                "scheduler_ok" => $exec && ($win || $this->sh("command -v crontab")[0] === 0),
                "convert_ok" => is_file("$root/src/cli/Convert.php") && is_file("$root/bin/vidlii"),
                "logs" => "$root/usfi/logs",
            ];
        }

        private function cronData(int $edit): array {
            $env = $this->cronEnv();
            if (!$this->tableExists("cron_jobs")) return ["cron_missing" => true, "env" => $env, "jobs" => []];
            $jobs = $this->rows("SELECT id, name, schedule, command, enabled, last_run, last_status FROM cron_jobs ORDER BY id ASC");
            foreach ($jobs as &$j) {
                $log = $this->cronLog((int)$j["id"]);
                $j["resolved"] = $this->cronCommand($j["command"], $env);
                $j["log_time"] = is_file($log) ? date("Y-m-d H:i:s", filemtime($log)) : "";
                $j["log"] = is_file($log) ? $this->tail($log, 1500) : "";
                if (!$env["windows"]) $j["win"] = null; else $j["win"] = $this->winSchedule($j["schedule"]) !== null;
            }
            unset($j);
            $installed = false;
            if (!$env["windows"] && $env["scheduler_ok"]) $installed = strpos($this->sh("crontab -l")[1], "# BEGIN VIDLII") !== false;
            $current = null;
            foreach ($jobs as $j) if ((int)$j["id"] === $edit) $current = $j;
            return ["env" => $env, "jobs" => $jobs, "job" => $current, "installed" => $installed, "cron_missing" => false,
                    "presets" => ["converter" => ["Video converter", "* * * * *", "{php} {root}/bin/vidlii convert"]]];
        }

        private function cronLog(int $id): string { return $this->root()."/usfi/logs/cron_$id.log"; }

        private function tail(string $file, int $bytes): string {
            $size = filesize($file);
            $fh = @fopen($file, "rb");
            if (!$fh) return "";
            if ($size > $bytes) fseek($fh, -$bytes, SEEK_END);
            $txt = (string)stream_get_contents($fh);
            fclose($fh);
            return mb_convert_encoding($txt, "UTF-8", "UTF-8");
        }

        private function sh(string $cmd): array {
            if (!function_exists("exec")) return [1, ""];
            $out = []; $code = 1;
            @exec($cmd." 2>&1", $out, $code);
            return [$code, implode("\n", $out)];
        }

        private function cronCommand(string $template, array $env): string {
            $php = $env["windows"] ? '"'.$env["php"].'"' : escapeshellarg($env["php"]);
            $root = $env["windows"] ? str_replace("/", "\\", $env["root"]) : $env["root"];
            return str_replace(["{php}", "{root}"], [$php, $root], $template);
        }

        private function validSchedule(string $s): bool {
            $f = preg_split("/\s+/", trim($s));
            if (count($f) !== 5) return false;
            foreach ($f as $x) if (!preg_match("/^[0-9*\/,\-]+$/", $x)) return false;
            return true;
        }

        /* cron expression -> schtasks arguments for the few shapes Task Scheduler can express */
        private function winSchedule(string $s): ?string {
            $f = preg_split("/\s+/", trim($s));
            if (count($f) !== 5 || $f[2] !== "*" || $f[3] !== "*" || $f[4] !== "*") return null;
            [$m, $h] = $f;
            if ($h === "*" && preg_match("/^(\*|\*\/(\d{1,4}))$/", $m, $x)) return "/SC MINUTE /MO ".($x[2] ?? 1);
            if (preg_match("/^\d{1,2}$/", $m) && (int)$m < 60) {
                if (preg_match("/^\*\/(\d{1,2})$/", $h, $x) && (int)$x[1] >= 1) return sprintf("/SC HOURLY /MO %d /ST 00:%02d", $x[1], $m);
                if (preg_match("/^\d{1,2}$/", $h) && (int)$h < 24) return sprintf("/SC DAILY /ST %02d:%02d", $h, $m);
            }
            return null;
        }

        private function doCron(array $post, string $back): ?array {
            if (!$this->tableExists("cron_jobs") && !isset($post["save_cron_php"])) return $this->go($back, "Run the database migration first: php bin/vidlii migrate", "red");
            if (isset($post["save_cron_php"])) { $this->setting("cron_php", trim((string)($post["cron_php"] ?? ""))); return $this->go($back, "PHP binary saved."); }
            if (isset($post["cron_preset"])) {
                $this->run("INSERT INTO cron_jobs (name, schedule, command, enabled) VALUES (:n, :s, :c, 1)", ["n" => "Video converter", "s" => "* * * * *", "c" => "{php} {root}/bin/vidlii convert"]);
                return $this->go($back, "Converter job added. Press 'Install to system' to activate it.");
            }
            if (isset($post["cron_save"])) {
                $name = mb_substr(trim(strip_tags((string)($post["name"] ?? ""))), 0, 128);
                $sched = trim((string)($post["schedule"] ?? "")); $cmd = trim((string)($post["command"] ?? ""));
                if ($name === "" || $cmd === "" || preg_match("/[\r\n]/", $cmd)) return $this->go($back, "A name and a single-line command are required.", "red");
                if (!$this->validSchedule($sched)) return $this->go($back, "The schedule needs 5 cron fields, for example */5 * * * *", "red");
                $params = ["n" => $name, "s" => preg_replace("/\s+/", " ", $sched), "c" => $cmd, "e" => !empty($post["enabled"]) ? 1 : 0];
                if (!empty($post["id"])) $this->run("UPDATE cron_jobs SET name = :n, schedule = :s, command = :c, enabled = :e WHERE id = :i", $params + ["i" => (int)$post["id"]]);
                else $this->run("INSERT INTO cron_jobs (name, schedule, command, enabled) VALUES (:n, :s, :c, :e)", $params);
                return $this->go("/admin/settings?tab=cron", "Job saved. Press 'Install to system' to apply the changes.");
            }
            $id = (int)($post["id"] ?? 0);
            if (isset($post["cron_toggle"])) { $this->run("UPDATE cron_jobs SET enabled = CASE WHEN enabled = 1 THEN 0 ELSE 1 END WHERE id = :i", ["i" => $id]); return $this->go($back, "Job updated. Press 'Install to system' to apply the changes."); }
            if (isset($post["cron_delete"])) { $this->run("DELETE FROM cron_jobs WHERE id = :i", ["i" => $id]); @unlink($this->cronLog($id)); return $this->go($back, "Job deleted. Press 'Install to system' to apply the changes."); }
            if (isset($post["cron_run"])) return $this->cronRun($id, $back);
            if (isset($post["cron_install"])) return $this->cronInstall($back);
            if (isset($post["cron_uninstall"])) return $this->cronUninstall($back);
            return null;
        }

        private function cronRun(int $id, string $back): array {
            $env = $this->cronEnv();
            $job = $this->row("SELECT command FROM cron_jobs WHERE id = :i", ["i" => $id]);
            if (!$job) return $this->go($back, "This job doesn't exist.", "red");
            if (!$env["exec"]) return $this->go($back, "PHP's exec() is disabled on this server.", "red");
            @mkdir($env["logs"], 0775, true);
            $cmd = $this->cronCommand($job["command"], $env); $log = $this->cronLog($id);
            if ($env["windows"]) { $p = @popen('start /B "" cmd /s /c "'.$cmd.' >> "'.str_replace("/", "\\", $log).'" 2>&1"', "r"); if ($p) pclose($p); }
            else $this->sh("nohup sh -c ".escapeshellarg($cmd." >> ".escapeshellarg($log)." 2>&1")." > /dev/null 2>&1 &");
            $this->run("UPDATE cron_jobs SET last_run = :t, last_status = :s WHERE id = :i", ["t" => time(), "s" => "started manually", "i" => $id]);
            return $this->go($back."&job=$id", "Job started in the background. Output is appended to its log below.");
        }

        private function cronInstall(string $back): array {
            $env = $this->cronEnv();
            if (!$env["scheduler_ok"]) return $this->go($back, "The scheduler isn't available: ".($env["exec"] ? "crontab was not found." : "exec() is disabled."), "red");
            @mkdir($env["logs"], 0775, true);
            $jobs = $this->rows("SELECT id, schedule, command, enabled FROM cron_jobs ORDER BY id ASC");
            if ($env["windows"]) {
                $errors = [];
                foreach ($jobs as $j) {
                    $name = "VidLii_".$j["id"];
                    if (!$j["enabled"]) { $this->sh('schtasks /Delete /F /TN "'.$name.'"'); continue; }
                    $when = $this->winSchedule($j["schedule"]);
                    if ($when === null) { $errors[] = $j["schedule"]; continue; }
                    $cmd = str_replace('"', '\"', $this->cronCommand($j["command"], $env));
                    [$code, $out] = $this->sh('schtasks /Create /F /TN "'.$name.'" '.$when.' /TR "'.$cmd.'"');
                    if ($code !== 0) $errors[] = trim($out);
                }
                return $errors ? $this->go($back, "Some jobs were not installed: ".htmlspecialchars(implode("; ", $errors)), "red") : $this->go($back, "Scheduled tasks installed.");
            }
            $flock = $this->sh("command -v flock")[0] === 0;
            $lines = ["# BEGIN VIDLII", "# Managed by the admin panel, edit the jobs there"];
            foreach ($jobs as $j) {
                if (!$j["enabled"]) continue;
                $cmd = $this->cronCommand($j["command"], $env); $log = $this->cronLog((int)$j["id"]);
                $lock = $flock ? "flock -n ".escapeshellarg($env["logs"]."/cron_".$j["id"].".lock")." " : "";
                $lines[] = str_replace("%", "\\%", $j["schedule"]." ".$lock.$cmd." >> ".escapeshellarg($log)." 2>&1");
            }
            $lines[] = "# END VIDLII";
            return $this->writeCrontab($this->stripBlock($this->sh("crontab -l")[1]), implode("\n", $lines), $back, "Crontab installed.");
        }

        private function cronUninstall(string $back): array {
            $env = $this->cronEnv();
            if ($env["windows"]) {
                foreach ($this->rows("SELECT id FROM cron_jobs") as $j) $this->sh('schtasks /Delete /F /TN "VidLii_'.$j["id"].'"');
                return $this->go($back, "Scheduled tasks removed.");
            }
            if (!$env["scheduler_ok"]) return $this->go($back, "The scheduler isn't available.", "red");
            return $this->writeCrontab($this->stripBlock($this->sh("crontab -l")[1]), "", $back, "Managed crontab entries removed.");
        }

        private function stripBlock(string $tab): string {
            if (preg_match("/no crontab for/i", $tab)) return "";
            return trim((string)preg_replace("/# BEGIN VIDLII.*?# END VIDLII\s*/s", "", $tab));
        }

        private function writeCrontab(string $rest, string $block, string $back, string $ok): array {
            $new = trim($rest."\n\n".$block)."\n";
            $p = @proc_open("crontab -", [0 => ["pipe", "r"], 1 => ["pipe", "w"], 2 => ["pipe", "w"]], $pipes);
            if (!is_resource($p)) return $this->go($back, "Couldn't run crontab.", "red");
            fwrite($pipes[0], $new); fclose($pipes[0]);
            $err = trim((string)stream_get_contents($pipes[2]));
            fclose($pipes[1]); fclose($pipes[2]);
            return proc_close($p) === 0 ? $this->go($back, $ok) : $this->go($back, "crontab failed: ".htmlspecialchars($err), "red");
        }

        /* ---------- logins ---------- */
        private function page_logins(array $get): array {
            $list = $this->paged("FROM wrong_logins", "ip, channel, submit_date, (SELECT displayname FROM users WHERE users.`1st_latest_ip` = wrong_logins.ip ORDER BY subscribers DESC LIMIT 1) AS displayname", "submit_date DESC", [], (int)($get["p"] ?? 1));
            foreach ($list["items"] as &$l) if (!$this->admin()) $l["ip"] = "Hidden";
            unset($l);
            return ["logins", ["list" => $list]];
        }

        private function do_logins(array $get, array $post, array $files): ?array {
            if (isset($post["clear_logins"]) && $this->admin()) { $this->run("DELETE FROM wrong_logins"); return $this->go("/admin/logins", "Failed logins cleared."); }
            return null;
        }

        /* ---------- pages (administrators): site pages and help articles ---------- */
        private function page_pages(array $get): array {
            $tab = ($get["tab"] ?? "") === "help" ? "help" : "pages";
            $base = ["tab" => $tab, "mode" => "list", "items" => [], "missing" => false, "item" => null];
            if (!$this->tableExists($tab)) return ["pages", ["missing" => true] + $base];
            $cols = $tab === "help" ? "id, guid, title, content AS body, published, modified" : "id, slug, title, content AS body, visible, published, modified";
            if (isset($get["id"])) {
                $item = $this->row("SELECT $cols FROM $tab WHERE id = :i", ["i" => (int)$get["id"]]);
                return $item ? ["pages", ["mode" => "edit", "item" => $item] + $base] : $this->go("/admin/pages?tab=$tab", "That entry doesn't exist.", "red");
            }
            if (($get["a"] ?? "") === "new") return ["pages", ["mode" => "new", "item" => ["slug" => "", "guid" => "", "title" => "", "body" => "", "visible" => 1]] + $base];
            $items = $this->rows($tab === "help" ? "SELECT id, guid, title, modified FROM help ORDER BY id ASC" : "SELECT id, slug, title, visible, modified FROM pages ORDER BY slug ASC");
            return ["pages", ["items" => $items] + $base];
        }

        private function do_pages(array $get, array $post, array $files): ?array {
            $tab = ($post["tab"] ?? "") === "help" ? "help" : "pages";
            $back = "/admin/pages?tab=$tab";
            if (!$this->tableExists($tab)) return $this->go($back, "Run the database migration first: php bin/vidlii migrate", "red");
            $id = (int)($post["id"] ?? 0);
            if (isset($post["delete_entry"])) { $this->run("DELETE FROM $tab WHERE id = :i", ["i" => $id]); return $this->go($back, "Deleted."); }
            if (isset($post["restore_defaults"]) && $tab === "pages") {
                $added = 0;
                foreach (\VidLii\Schema::DEFAULTS["pages"] ?? [] as $d) {
                    if ($this->num("SELECT COUNT(*) FROM pages WHERE slug = :s", ["s" => $d["slug"]])) continue;
                    $this->run("INSERT INTO pages (slug, title, content, visible, published, modified) VALUES (:s, :t, :c, 1, :d, :d)", ["s" => $d["slug"], "t" => $d["title"], "c" => $d["content"], "d" => $this->now()]);
                    $added++;
                }
                return $this->go($back, $added ? "$added default page(s) restored." : "All default pages already exist.");
            }
            if (!isset($post["save_entry"])) return null;
            $title = mb_substr(trim(strip_tags((string)($post["title"] ?? ""))), 0, 255);
            $body = (string)($post["body"] ?? "");
            $edit = $back.($id ? "&id=$id" : "&a=new");
            if ($title === "" || trim($body) === "") return $this->go($edit, "A title and content are required.", "red");
            if ($tab === "pages") {
                $slug = trim(strtolower((string)($post["slug"] ?? "")), "/ ");
                if (!preg_match("/^[a-z0-9][a-z0-9_\-\/]{0,126}$/", $slug)) return $this->go($edit, "The address may only contain letters, numbers, - _ and /.", "red");
                if ($this->num("SELECT COUNT(*) FROM pages WHERE slug = :s AND id <> :i", ["s" => $slug, "i" => $id])) return $this->go($edit, "Another page already uses this address.", "red");
                $p = ["s" => $slug, "t" => $title, "c" => $body, "v" => !empty($post["visible"]) ? 1 : 0, "d" => $this->now()];
                if ($id) $this->run("UPDATE pages SET slug = :s, title = :t, content = :c, visible = :v, modified = :d WHERE id = :i", $p + ["i" => $id]);
                else $this->run("INSERT INTO pages (slug, title, content, visible, published, modified) VALUES (:s, :t, :c, :v, :d, :d)", $p);
            } else {
                $guid = trim((string)($post["guid"] ?? ""));
                if ($guid !== "" && !preg_match("/^[A-Za-z0-9_\-]{1,128}$/", $guid)) return $this->go($edit, "The identifier may only contain letters, numbers, - and _.", "red");
                $p = ["g" => $guid, "t" => $title, "c" => $body, "d" => $this->now()];
                if ($id) $this->run("UPDATE help SET guid = :g, title = :t, content = :c, modified = :d WHERE id = :i", $p + ["i" => $id]);
                else $this->run("INSERT INTO help (guid, title, content, published, modified) VALUES (:g, :t, :c, :d, :d)", $p);
            }
            return $this->go($back, "Saved.");
        }
    }
?>
