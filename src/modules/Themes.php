<?php
    namespace VidLii\Modules;

    /* Site themes: gallery with search, theme page, your themes, pending themes (staff), upload, install/uninstall (the "css" cookie) and accept/remove.
       Returns [template, args]; "redirect" as the template means: go to args["to"], showing args["notice"] in args["colour"] and, when args has "cookie",
       setting the "css" cookie to that value (null removes it). */
    class Themes {
        protected $api, $user;

        private const PER_PAGE = 10;

        function __construct() {
            $this->api = new \VidLii\API();
            $this->user = $this->api->session()["user"];
        }

        public function signedIn(): bool {
            return ($this->user["id"] ?? -1) > 0;
        }

        private function staff(): bool {
            return $this->signedIn() && (!empty($this->user["is_admin"]) || !empty($this->user["is_mod"]));
        }

        private function token(): string {
            return hash_hmac("sha256", (string)($_COOKIE["session"] ?? ""), "themes-form");
        }

        private function valid(array $data): bool {
            return hash_equals($this->token(), (string)($data["cst"] ?? ""));
        }

        private function rows(string $query, array $params = []): array {
            $result = $this->api->db($query, true, $params);
            return ($result["count"] ?? 0) > 0 ? array_values($result["data"]) : [];
        }

        private function go(string $to, string $notice = "", string $colour = "green", array $extra = []): array {
            return ["redirect", ["to" => $to, "notice" => $notice, "colour" => $colour] + $extra];
        }

        /* A theme for lists: texts decoded (the template escapes), description cut short */
        private function card(array $row, array $installed = []): array {
            $text = fn($value) => html_entity_decode((string)$value, ENT_QUOTES);
            return ["url" => $row["url"], "title" => $text($row["title"]), "description" => mb_strimwidth($text($row["description"]), 0, 250, "..."), "date" => $row["upload_date"],
                "owner" => $row["creator"] ?? $row["owner"], "accepted" => (int)$row["accepted"] == 1, "installed" => in_array($row["url"], $installed)];
        }

        /* Themes of the css cookie that still exist and may be used by this user (accepted ones, or the user's own) */
        private function installed(array $cookie): array {
            $found = [];
            foreach (array_slice(array_unique(array_filter(explode(",", (string)($cookie["css"] ?? "")))), 0, 20) as $url) {
                $theme = $this->api->db("SELECT url FROM themes WHERE url = :u AND (accepted = 1 OR owner = :o)", false, ["u" => $url, "o" => $this->signedIn() ? $this->user["username"] : ""]);
                if (($theme["count"] ?? 0) == 1) $found[] = $theme["data"]["url"];
            }
            return $found;
        }

        public function show(array $get, array $post, array $files, array $cookie): array {
            $me = $this->signedIn() ? (string)$this->user["username"] : "";
            $installed = $this->installed($cookie);

            if (isset($post["upload_theme"]) && $this->signedIn()) return $this->upload($post, $files);

            if (isset($get["a"]) && strlen((string)$get["a"]) < 30) {
                if (!$this->valid($get)) return $this->go("/themes", "Your session has expired, please try again!", "red");
                $url = (string)$get["a"];
                if (in_array($url, $installed)) {
                    $left = array_values(array_diff($installed, [$url]));
                    $this->api->db("UPDATE themes SET installs = installs - 1 WHERE url = :u", false, ["u" => $url]);
                    return $this->go(count($left) ? "/themes?your=1" : "/themes", "Theme got successfully uninstalled!", "green", ["cookie" => count($left) ? implode(",", $left) : null]);
                }
                $theme = $this->api->db("SELECT url FROM themes WHERE url = :u AND (accepted = 1 OR owner = :o)", false, ["u" => $url, "o" => $me]);
                if (($theme["count"] ?? 0) != 1) return $this->go("/themes", "This theme can't be installed!", "red");
                $this->api->db("UPDATE themes SET installs = installs + 1 WHERE url = :u", false, ["u" => $url]);
                return $this->go("/themes?your=1", "Theme got successfully installed!", "green", ["cookie" => implode(",", array_merge($installed, [$url]))]);
            }

            if (isset($get["accept"]) && $this->staff()) {
                if (!$this->valid($get)) return $this->go("/themes", "Your session has expired, please try again!", "red");
                $this->api->db("UPDATE themes SET accepted = 1 WHERE url = :u", false, ["u" => (string)$get["accept"]]);
                return $this->go("/themes", "Theme successfully accepted!");
            }

            if (isset($get["delete"]) && $this->signedIn()) {
                $theme = $this->api->db("SELECT url, owner FROM themes WHERE url = :u", false, ["u" => (string)$get["delete"]]);
                if (($theme["count"] ?? 0) != 1) return $this->go("/themes");
                if ($theme["data"]["owner"] == $me || $this->staff()) {
                    if (!$this->valid($get)) return $this->go("/themes", "Your session has expired, please try again!", "red");
                    $url = $theme["data"]["url"];
                    $this->api->db("DELETE FROM themes WHERE url = :u", false, ["u" => $url]);
                    $root = $_SERVER["DOCUMENT_ROOT"]."/usfi";
                    foreach (["img/{$url}_1.jpg", "img/{$url}_2.jpg", "css/$url.css"] as $file) if (is_file("$root/$file")) unlink("$root/$file");
                    return $this->go($theme["data"]["owner"] == $me ? "/themes?your=1" : "/themes", "Theme successfully deleted!");
                }
            }

            $args = ["page_type" => "Home", "title" => "Themes", "cst" => $this->token(), "staff" => $this->staff(), "signed_in" => $this->signedIn(), "has_css" => !empty($cookie["css"]),
                "search" => "", "view" => "gallery", "themes" => []];

            if (isset($get["t"])) {
                $theme = $this->api->db("SELECT themes.*, users.displayname AS creator FROM themes INNER JOIN users ON users.username = themes.owner WHERE themes.url = :u", false, ["u" => (string)$get["t"]]);
                if (($theme["count"] ?? 0) != 1) return $this->go("/themes");
                $theme = $theme["data"];
                if ((int)$theme["accepted"] == 0 && $theme["owner"] != $me && !$this->staff()) return $this->go("/themes");
                $css = $this->staff() && is_file($_SERVER["DOCUMENT_ROOT"]."/usfi/css/{$theme["url"]}.css") ? (string)file_get_contents($_SERVER["DOCUMENT_ROOT"]."/usfi/css/{$theme["url"]}.css") : "";
                return ["nouveau/themes.html", ["view" => "theme", "theme" => $theme + ["text_title" => html_entity_decode((string)$theme["title"], ENT_QUOTES), "text_description" => html_entity_decode((string)$theme["description"], ENT_QUOTES),
                    "installed" => in_array($theme["url"], $installed), "mine" => $theme["owner"] == $me], "css" => $css] + $args];
            }

            if (isset($get["upload"]) && $this->signedIn()) return ["nouveau/themes.html", ["view" => "upload"] + $args];

            if (isset($get["your"])) {
                $installedRows = $installed ? $this->rows("SELECT themes.*, users.displayname AS creator FROM themes INNER JOIN users ON users.username = themes.owner WHERE themes.url IN (".implode(",", array_map(fn($i) => ":i$i", array_keys($installed))).")", array_combine(array_map(fn($i) => "i$i", array_keys($installed)), $installed)) : [];
                $own = $this->signedIn() ? $this->rows("SELECT themes.*, users.displayname AS creator FROM themes INNER JOIN users ON users.username = themes.owner WHERE themes.owner = :o ORDER BY themes.upload_date DESC", ["o" => $me]) : [];
                return ["nouveau/themes.html", ["view" => "your", "installed_themes" => array_map(fn($r) => $this->card($r, $installed), $installedRows), "own_themes" => array_map(fn($r) => $this->card($r, $installed), $own)] + $args];
            }

            if (isset($get["pending"]) && $this->staff()) {
                $rows = $this->rows("SELECT themes.*, users.displayname AS creator FROM themes INNER JOIN users ON users.username = themes.owner WHERE themes.accepted = 0 ORDER BY themes.upload_date DESC");
                return ["nouveau/themes.html", ["view" => "pending", "themes" => array_map(fn($r) => $this->card($r), $rows)] + $args];
            }

            $search = trim((string)($get["search"] ?? ""));
            if (mb_strlen($search) > 128) $search = "";
            $where = "themes.accepted = 1"; $params = [];
            if ($search !== "") { $where .= " AND (themes.title LIKE :s OR themes.description LIKE :s)"; $params["s"] = "%".htmlspecialchars($search, ENT_QUOTES)."%"; }
            $total = (int)($this->api->db("SELECT count(url) AS amount FROM themes WHERE $where", false, $params)["data"]["amount"] ?? 0);
            $pages = max(1, min(50, (int)ceil($total / self::PER_PAGE)));
            $current = min($pages, max(1, (int)($get["p"] ?? 1)));
            $rows = $this->rows("SELECT themes.*, users.displayname AS creator FROM themes INNER JOIN users ON users.username = themes.owner WHERE $where ORDER BY themes.upload_date DESC LIMIT ".(($current - 1) * self::PER_PAGE).", ".self::PER_PAGE, $params);
            return ["nouveau/themes.html", ["themes" => array_map(fn($r) => $this->card($r), $rows), "search" => $search, "pager" => ["current" => $current, "pages" => $pages, "query" => $search !== "" ? "search=".urlencode($search) : ""]] + $args];
        }

        /* Stores an uploaded picture as a 230x200 jpg */
        private function picture(array $file, string $to): bool {
            $info = @getimagesize($file["tmp_name"]);
            if (!$info || !in_array($info["mime"], ["image/jpeg", "image/pjpeg", "image/png", "image/bmp", "image/x-windows-bmp"])) return false;
            $source = @imagecreatefromstring((string)file_get_contents($file["tmp_name"]));
            if (!$source) return false;
            $target = imagecreatetruecolor(230, 200);
            imagecopyresampled($target, $source, 0, 0, 0, 0, 230, 200, imagesx($source), imagesy($source));
            $saved = imagejpeg($target, $to, 45);
            return $saved;
        }

        private function upload(array $post, array $files): array {
            $back = "/themes?upload";
            if (!$this->valid($post)) return $this->go($back, "Your session has expired, please try again!", "red");
            $title = trim(htmlspecialchars((string)($post["theme_title"] ?? ""), ENT_QUOTES));
            $description = trim(htmlspecialchars((string)($post["theme_description"] ?? ""), ENT_QUOTES));
            [$category, $logged, $header] = [(int)($post["theme_category"] ?? 0), (int)($post["theme_logged"] ?? 0), (int)($post["theme_header"] ?? 0)];
            if ($title === "" || mb_strlen($title) > 100 || $description === "" || mb_strlen($description) > 1100) return $this->go($back, "Please fill out the title and description!", "red");
            if ($category < 1 || $category > 4 || $logged < 1 || $logged > 3 || $header < 1 || $header > 3) return $this->go("/");

            $ok = fn($key) => !empty($files[$key]["name"]) && ($files[$key]["error"] ?? 1) === UPLOAD_ERR_OK && is_uploaded_file($files[$key]["tmp_name"]);
            if (!$ok("main_picture") || !$ok("secondary_picture") || !$ok("css_file")) return $this->go($back, "You must upload a main image, secondary image and a CSS File!", "red");
            if ($files["main_picture"]["size"] > 1000 * 1000 || $files["secondary_picture"]["size"] > 1000 * 1000) return $this->go($back, "Images must be under 1MB!", "red");
            if ($files["css_file"]["size"] > 50 * 1000) return $this->go($back, "The CSS File must be under 50KB!", "red");
            if (strtolower(pathinfo($files["css_file"]["name"], PATHINFO_EXTENSION)) != "css") return $this->go($back, "You must upload a .css file!", "red");

            $chars = "0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ_";
            $url = ""; for ($i = 0; $i < 11; $i++) $url .= $chars[random_int(0, strlen($chars) - 1)];
            $root = $_SERVER["DOCUMENT_ROOT"]."/usfi";
            foreach (["img", "css"] as $dir) if (!is_dir("$root/$dir")) mkdir("$root/$dir", 0775, true);
            if (!$this->picture($files["main_picture"], "$root/img/{$url}_1.jpg") || !$this->picture($files["secondary_picture"], "$root/img/{$url}_2.jpg"))
                return $this->go($back, "Something went wrong!", "red");
            file_put_contents("$root/css/$url.css", preg_replace('/<\?(php|=)?/i', "", (string)file_get_contents($files["css_file"]["tmp_name"])));

            $flag = fn($key) => isset($post[$key]) ? 1 : 0;
            $saved = $this->api->db("INSERT INTO themes (url, title, description, category, logged_in, header, chrome, firefox, edge, internet, opera, owner, upload_date, accepted, installs) VALUES (:url, :title, :description, :category, :logged, :header, :chrome, :firefox, :edge, :internet, :opera, :owner, :date, 0, 0)", false, [
                "url" => $url, "title" => $title, "description" => $description, "category" => $category, "logged" => $logged, "header" => $header,
                "chrome" => $flag("chrome"), "firefox" => $flag("firefox"), "edge" => $flag("edge"), "internet" => $flag("internet"), "opera" => $flag("opera"),
                "owner" => $this->user["username"], "date" => date("Y-m-d H:i:s")]);
            if (($saved["status"] ?? 0) < 1) return $this->go($back, "Something went wrong!", "red");
            return $this->go("/themes", "Theme successfully submitted. Now it just needs to be approved!");
        }
    }
