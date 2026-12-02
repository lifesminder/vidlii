<?php
    namespace VidLii\Modules;

    /* Account pages of the signed in user: overview, channel setup, channel version and account management. Every method returns [template, args]. */
    class Account {
        protected $api, $user, $profile;

        private const TYPES = [-1 => "Administrator", 0 => "Default", 1 => "Director", 2 => "Musician", 3 => "Comedian", 4 => "Gamer", 5 => "Reporter", 6 => "Guru", 7 => "Animator"];

        /* What every channel version starts with when it is switched to (the rest of the fields are listed per version) */
        private const RESET = ["font" => 0, "c_subscriber" => 1, "c_subscription" => 1, "c_friend" => 1, "c_featured" => 1, "c_videos" => 1, "c_favorites" => 1, "c_comments" => 1, "c_recent" => 1, "connect" => "", "bg_position" => 0, "bg_repeat" => 0, "bg_fixed" => 0, "bg_stretch" => 0, "h_trans" => 0, "n_trans" => 0, "friends_d" => 0, "subscriber_d" => 0, "subscription_d" => 0, "featured_d" => 1, "recent_d" => 1, "channel_d" => 1, "featured_n_url" => "", "featured_s_url" => ""];
        private const VERSIONS = [
            1 => ["c_featured_channels" => 0, "c_custom" => 0, "c_playlists" => 0, "bg" => "ffffff", "nav" => "89857F", "h_head" => "666666", "h_head_fnt" => "ffffff", "h_in" => "eeeeee", "h_in_fnt" => "6d6d6d", "n_head" => "666666", "n_head_fnt" => "ffffff", "n_in" => "ffffff", "n_in_fnt" => "000000", "links" => "89857F", "b_avatar" => "999999", "avt_radius" => 0, "chn_radius" => 0],
            2 => ["c_featured_channels" => 0, "c_custom" => 0, "c_playlists" => 0, "bg" => "CCCCCC", "nav" => "89857F", "h_head" => "999999", "h_head_fnt" => "0000CC", "h_in" => "eeeeee", "h_in_fnt" => "000000", "n_head" => "666666", "n_head_fnt" => "000000", "n_in" => "EEEEFF", "n_in_fnt" => "333333", "links" => "0000CC", "b_avatar" => "999999", "avt_radius" => 4, "chn_radius" => 5],
            3 => ["c_featured_channels" => 1, "c_playlists" => 0, "bg" => "f9f9f9", "nav" => "", "h_head" => "", "h_head_fnt" => "", "h_in" => "", "h_in_fnt" => "", "n_head" => "", "n_head_fnt" => "", "n_in" => "", "n_in_fnt" => "", "links" => "", "b_avatar" => "", "avt_radius" => 4, "chn_radius" => 5]
        ];

        function __construct() {
            $this->api = new \VidLii\API();
            $this->user = $this->api->session()["user"];
        }

        public function signedIn(): bool {
            return ($this->user["id"] ?? -1) > 0;
        }

        public function profile(bool $fresh = false): array {
            if ($this->profile === null || $fresh) {
                $row = $this->api->db("SELECT * from users where id = :id", false, ["id" => (int)$this->user["id"]]);
                $this->profile = ($row["count"] ?? 0) == 1 ? $row["data"] : [];
            }
            return $this->profile;
        }

        /* Token proving a POST comes from a page we rendered (derived from the session, so no extra storage is needed) */
        private function token(): string {
            return hash_hmac("sha256", (string)($_COOKIE["session"] ?? ""), "account-form");
        }

        private function valid(array $post): bool {
            return hash_equals($this->token(), (string)($post["cst"] ?? ""));
        }

        /* Arguments every account page shares with its frame (crumb, settings menu, notification) */
        private function frame(string $page, string $title, string $message = "", string $colour = "red"): array {
            return ["page" => $page, "account_title" => $title, "profile" => $this->profile(), "types" => self::TYPES, "cst" => $this->token(), "message" => $message, "messageColor" => $colour];
        }

        /** Overview */
        public function overview(): array {
            $profile = $this->profile();
            $count = fn($query) => (int)($this->api->db($query, false, ["u" => $profile["username"]])["data"]["amount"] ?? 0);
            return ["nouveau/account/my_account.html", $this->frame("account", "Overview") + [
                "rated" => $count("SELECT count(*) AS amount FROM video_ratings WHERE user_rated = :u"),
                "written" => $count("SELECT count(*) AS amount FROM video_comments WHERE by_user = :u")
            ]];
        }

        /** Channel setup: avatar, holidays, privacy and channel information */
        public function setup(array $post = [], array $files = []): array {
            $profile = $this->profile();
            $username = $profile["username"];
            $message = ""; $colour = "red";

            if (isset($post["update_holiday"])) {
                $this->api->db("UPDATE users SET snow = :s, mondo = :m WHERE username = :u", false, ["s" => (int)($post["snow"] ?? 0) == 1 ? 1 : 0, "m" => (int)($post["ch_mondo"] ?? 0) == 1 ? 1 : 0, "u" => $username]);
                [$message, $colour] = ["Holiday settings updated!", "green"];
            } elseif (isset($post["update_privacy"])) {
                $privacy = (int)($post["ch_privacy"] ?? 0);
                $this->api->db("UPDATE users SET privacy = :p, can_friend = :f WHERE username = :u", false, ["p" => in_array($privacy, [1, 2]) ? $privacy : 0, "f" => (int)($post["can_friend"] ?? 0) == 1 ? 1 : 0, "u" => $username]);
                [$message, $colour] = ["Account successfully updated!", "green"];
            } elseif (isset($post["update_channel"])) {
                $type = (int)($post["channel_type"] ?? 0);
                $clean = fn($key, $max) => mb_substr(trim(strip_tags((string)($post[$key] ?? ""))), 0, $max);
                if ($type >= (empty($profile["is_admin"]) ? 0 : -1) && $type <= 7) {
                    $this->api->db("UPDATE users SET channel_type = :t, channel_title = :title, channel_description = :d, channel_tags = :tags WHERE username = :u", false, ["t" => $type, "title" => $clean("ch_title", 80), "d" => $clean("ch_description", 2600), "tags" => $clean("ch_tags", 270), "u" => $username]);
                    [$message, $colour] = ["Account successfully updated!", "green"];
                    if (isset($post["cst"]) && $this->api->ranked($profile)) [$message, $colour] = $this->handles($post, $profile);
                } else $message = "Invalid channel type!";
            } elseif (isset($post["update_handles"])) {
                [$message, $colour] = $this->handles($post, $profile);
            } elseif (isset($post["update_avatar"]) || isset($post["delete_avatar"])) {
                [$message, $colour] = $this->avatar($post, $files, $username);
            } elseif (isset($post["Apply_Filter"])) {
                [$message, $colour] = $this->filter((int)($post["filter_type"] ?? 0), $profile, $username);
            }

            if ($message != "") $this->profile(true);
            $profile = $this->profile();
            $ranked = $this->api->ranked($profile);
            return ["nouveau/account/channel_setup.html", $this->frame("channel_setup", "Channel Setup", $message, $colour) + [
                "can_handle" => $ranked,
                "handles" => $ranked ? ($this->api->db("SELECT alias, alias_type, featured FROM user_handles WHERE user_id = :id AND alias_type > 0 ORDER BY alias_type DESC, alias ASC", true, ["id" => $profile["id"]])["data"] ?? []) : [],
                "has_avatar" => !empty($profile["avatar"]),
                "can_edit_channel" => !in_array((int)$profile["channel_version"], [2, 3])
            ]];
        }

        /* Own /c/ and @ handles of partners, moderators and administrators (user_handles, alias_type 1 and 2), saved together with the channel settings when scripts are off
           (the page normally manages them live through /api/channel/handle_*): remove_handles[] = "type:alias", handle_type + handle = a new one, address = "type:alias" ("" = display name) */
        private function handles(array $post, array $profile): array {
            if (!$this->valid($post)) return ["The form has expired, please try again.", "red"];
            if (!$this->api->ranked($profile)) return ["Only partners, moderators and administrators can have handles.", "red"];
            $split = function($value) { $part = explode(":", (string)$value, 2); return [(int)$part[0], (string)($part[1] ?? "")]; };
            foreach ((array)($post["remove_handles"] ?? []) as $value) $this->api->handleRemove($profile, ...$split($value));
            if (trim((string)($post["handle"] ?? "")) !== "") {
                $added = $this->api->handleAdd($profile, (int)($post["handle_type"] ?? 0), (string)$post["handle"]);
                if (!$added["ok"]) return [$added["message"], "red"];
            }
            if (array_key_exists("address", $post)) $this->api->handleAddress($profile, ...$split($post["address"]));
            return ["Account successfully updated!", "green"];
        }

        private function avatar(array $post, array $files, string $username): array {
            $update = fn($value) => $this->api->db("UPDATE users SET avatar = :a WHERE username = :u", false, ["a" => $value, "u" => $username])["status"] >= 1;
            $upload = $files["avatar_upload"] ?? [];

            if (!empty($upload["name"])) {
                if (!is_uploaded_file($upload["tmp_name"]) || !@getimagesize($upload["tmp_name"])) return ["You must use a valid image", "red"];
                return $update(base64_encode(file_get_contents($upload["tmp_name"]))) ? ["Avatar have been updated!", "green"] : ["Could not update the avatar", "red"];
            }
            if (isset($post["delete_avatar"])) return $update(null) ? ["Avatar have been removed!", "green"] : ["Could not remove the avatar", "red"];

            $url = trim((string)($post["v_url"] ?? ""));
            if ($url === "") return $update("") ? ["", "red"] : ["Could not update the avatar", "red"];
            parse_str((string)parse_url($url, PHP_URL_QUERY), $query);
            if (strpos($url, "watch") === false || empty($query["v"])) return ["You must use a vidlii video!", "red"];

            $video = $this->api->db("SELECT thumbnail FROM videos WHERE url = :v", false, ["v" => $query["v"]]);
            if ($video["count"] != 1) return ["Video doesn't exist", "red"];
            if (empty($video["data"]["thumbnail"])) return ["Thumbnail of video doesn't exist", "red"];
            return $update($video["data"]["thumbnail"]) ? ["Avatar have been updated!", "green"] : ["Could not update the avatar", "red"];
        }

        /* Filters the stored avatar (base64 image) with GD: 1 black and white, 2 negative, 3 high contrast, 4 flip horizontal, 5 flip vertical */
        private function filter(int $type, array $profile, string $username): array {
            if ($type < 1 || $type > 5 || empty($profile["avatar"]) || !function_exists("imagecreatefromstring")) return ["Could not apply the filter", "red"];
            $image = @imagecreatefromstring(base64_decode($profile["avatar"]));
            if (!$image) return ["Could not apply the filter", "red"];

            switch ($type) {
                case 1: imagefilter($image, IMG_FILTER_GRAYSCALE); break;
                case 2: imagefilter($image, IMG_FILTER_NEGATE); break;
                case 3: imagefilter($image, IMG_FILTER_CONTRAST, -85); break;
                case 4: imageflip($image, IMG_FLIP_HORIZONTAL); break;
                case 5: imageflip($image, IMG_FLIP_VERTICAL); break;
            }
            ob_start(); imagejpeg($image, null, 90); $data = ob_get_clean();
            $saved = $this->api->db("UPDATE users SET avatar = :a WHERE username = :u", false, ["a" => base64_encode($data), "u" => $username]);
            return $saved["status"] >= 1 ? ["Filter applied!", "green"] : ["Could not apply the filter", "red"];
        }

        /** Profile setup (channel versions other than 2): personal details shown on the channel */
        public function details(array $post = [], array $countries = []): array {
            if ((int)$this->profile()["channel_version"] == 2) return ["redirect", ["to" => "/my_account"]];
            $message = ""; $colour = "red";

            if (isset($post["update_info"])) {
                $text = fn($key, $max = 128) => mb_substr(trim(strip_tags((string)($post[$key] ?? ""))), 0, $max);
                [$day, $month, $year] = [(int)($post["day"] ?? 0), (int)($post["month"] ?? 0), (int)($post["year"] ?? 0)];
                $website = $text("website");
                if ($website !== "" && !preg_match('~^https?://~i', $website)) $website = "http://".$website;
                $country = strtoupper($text("country", 2));

                if (!$this->valid($post)) $message = "Your session expired, please try again!";
                elseif (!checkdate($month, $day, $year) || $year < 1910 || $year > (int)date("Y")) $message = "The birthday you've provided is invalid!";
                elseif ($website !== "" && !filter_var($website, FILTER_VALIDATE_URL)) $message = "The website you've provided is invalid!";
                else {
                    $this->api->db("UPDATE users SET about = :about, website = :website, birthday = :birthday, country = :country, i_name = :name, i_occupation = :occupation, i_schools = :schools, i_interests = :interests, i_movies = :movies, i_music = :music, i_books = :books, a_age = :age, a_country = :acountry, a_last = :signin WHERE id = :id", false, [
                        "about" => $text("about", 500), "website" => $website, "birthday" => sprintf("%04d-%02d-%02d", $year, $month, $day), "country" => isset($countries[$country]) ? $country : "",
                        "name" => $text("name"), "occupation" => $text("occupation"), "schools" => $text("schools"), "interests" => $text("interests"), "movies" => $text("movies"), "music" => $text("music"), "books" => $text("books"),
                        "age" => empty($post["show_age"]) ? 0 : 1, "acountry" => empty($post["show_country"]) ? 0 : 1, "signin" => empty($post["show_signin"]) ? 0 : 1, "id" => $this->profile()["id"]
                    ]);
                    $this->profile(true);
                    [$message, $colour] = ["Profile successfully updated!", "green"];
                }
            }

            $birthday = explode("-", substr((string)$this->profile()["birthday"], 0, 10)) + [0, 0, 0];
            return ["nouveau/account/my_profile.html", $this->frame("my_profile", "Profile Setup", $message, $colour) + [
                "countries" => $countries,
                "months" => ["January", "February", "March", "April", "May", "June", "July", "August", "September", "October", "November", "December"],
                "birth" => ["year" => (int)$birthday[0], "month" => (int)$birthday[1], "day" => (int)$birthday[2]],
                "this_year" => (int)date("Y")
            ]];
        }

        /** Channel theme (channel version 1): colours, fonts, background and the sections shown */
        public function theme(array $post = [], array $files = []): array {
            if ((int)$this->profile()["channel_version"] > 1) return ["redirect", ["to" => "/my_account"]];
            $profile = $this->profile();
            $message = ""; $colour = "red";

            if (isset($post["update_customization"])) {
                if (!$this->valid($post)) $message = "Your session expired, please try again!";
                else [$message, $colour] = $this->saveTheme($post, $files, $profile);
                if ($colour == "green") $profile = $this->profile(true);
            }

            $alpha = fn($key) => max(0, min(100, 100 - (int)$profile[$key])) / 100;
            $rgba = function($key, $opacity) use ($profile) {
                $hex = preg_replace('/[^0-9a-fA-F]/', "", (string)$profile[$key]) ?: "ffffff";
                if (strlen($hex) == 3) $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
                return "rgba(".hexdec(substr($hex, 0, 2)).",".hexdec(substr($hex, 2, 2)).",".hexdec(substr($hex, 4, 2)).",$opacity)";
            };
            $latest = $profile["videos"] > 0 ? ($this->api->db("SELECT url FROM videos WHERE uploaded_by = :u ORDER BY uploaded_on DESC LIMIT 1", false, ["u" => $profile["username"]])["data"]["url"] ?? "") : "";

            return ["nouveau/account/channel_theme.html", $this->frame("channel_theme", "Channel Theme", $message, $colour) + [
                "design" => $profile,
                "rgba" => ["h_head" => $rgba("h_head", $alpha("h_trans")), "h_in" => $rgba("h_in", $alpha("h_trans")), "n_head" => $rgba("n_head", $alpha("n_trans")), "n_in" => $rgba("n_in", $alpha("n_trans"))],
                "has_background" => !empty($profile["cover"]),
                "background" => "/vi/cover/".rawurlencode($profile["displayname"]).".jpg",
                "latest_video" => $latest
            ]];
        }

        private function saveTheme(array $post, array $files, array $profile): array {
            $fields = ["bgcolor" => "bg", "navcolor" => "nav", "hghdcolor" => "h_head", "hghdcolorfont" => "h_head_fnt", "hgincolor" => "h_in", "hgincolorfont" => "h_in_fnt", "nmhdcolor" => "n_head", "nmhdcolorfont" => "n_head_fnt", "nmincolor" => "n_in", "nmincolorfont" => "n_in_fnt", "lnkcolor" => "links", "avcolor" => "b_avatar"];
            $set = [];
            foreach ($fields as $input => $column) {
                $value = ltrim(trim((string)($post[$input] ?? "")), "#");
                if (!preg_match('/^([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $value)) return ["Invalid colour in \"$input\"!", "red"];
                $set[$column] = $value;
            }

            $number = fn($key, $max, $default) => isset($post[$key]) && is_numeric($post[$key]) && $post[$key] >= 0 && $post[$key] <= $max ? (int)$post[$key] : $default;
            $flag = fn($key) => isset($post[$key]) ? 1 : 0;
            $video = function($key) use ($post) {
                $url = trim((string)($post[$key] ?? ""));
                if ($url === "") return "";
                parse_str((string)parse_url($url, PHP_URL_QUERY), $query);
                $found = $this->api->db("SELECT url FROM videos WHERE privacy <> 2 AND banned_uploader = 0 AND url = :v AND status = 2", false, ["v" => $query["v"] ?? ""]);
                return $found["count"] == 1 ? $found["data"]["url"] : "";
            };

            $set += [
                "connect" => mb_substr(trim(strip_tags((string)($post["conn_text"] ?? ""))), 0, 32), "font" => $number("ch_fnt", 6, 0),
                "n_trans" => $number("n_trans", 100, 0), "h_trans" => $number("h_trans", 100, 0), "chn_radius" => $number("chn_radius", 9, 0), "avt_radius" => $number("avt_radius", 9, 0),
                "bg_repeat" => $number("bg_repeat", 4, (int)$profile["bg_repeat"]) ?: (int)$profile["bg_repeat"], "bg_position" => $number("bg_position", 4, (int)$profile["bg_position"]) ?: (int)$profile["bg_position"],
                "bg_fixed" => $flag("bg_fixed"), "bg_stretch" => $flag("bg_stretch"), "featured_n_url" => $video("n_url"), "featured_s_url" => $video("s_url"),
                "c_recent" => $flag("recent"), "c_featured_channels" => $flag("featured_channels"), "c_subscriber" => $flag("subscribers"), "c_subscription" => $flag("subscriptions"), "c_friend" => $flag("friends"),
                "c_featured" => $flag("featured"), "c_videos" => $flag("videos"), "c_favorites" => $flag("favorites"), "c_playlists" => $flag("playlists"), "c_comments" => $flag("comments"),
                "c_custom" => empty($profile["partner"]) ? (int)$profile["c_custom"] : $flag("custom")
            ];

            $upload = $files["bg_upload"] ?? [];
            if (!empty($upload["name"])) {
                $info = is_uploaded_file($upload["tmp_name"]) ? @getimagesize($upload["tmp_name"]) : false;
                if (!$info || !in_array($info["mime"], ["image/jpeg", "image/png", "image/webp", "image/gif"])) return ["Invalid format! Consider uploading PNG/JPEG/WEBP/GIF", "red"];
                if (filesize($upload["tmp_name"]) > 5 * 1024 * 1024) return ["Maximum background size is 5 MB", "red"];
                $set["cover"] = base64_encode(file_get_contents($upload["tmp_name"]));
            }

            $assign = []; $params = ["u" => $profile["username"]];
            foreach ($set as $column => $value) { $assign[] = "$column = :$column"; $params[$column] = $value; }
            $saved = $this->api->db("UPDATE users SET ".implode(", ", $assign)." WHERE username = :u", false, $params);
            return $saved["status"] >= 1 ? ["Your channel theme has successfully been updated!", "green"] : ["Could not save your channel theme", "red"];
        }

        /** Playback setup: everything is kept in cookies (player, colours, autoplay, size, HD) */
        public function playback(array $post = [], array $cookie = []): array {
            $message = ""; $colour = "red";

            if (isset($post["update_player"])) {
                if ($this->valid($post)) {
                    $cookie = $this->savePlayback($post, $cookie);
                    [$message, $colour] = ["Video player has been successfully changed!", "green"];
                } else $message = "Your session expired, please try again!";
            }

            $colours = ["red", "orange", "gold", "olive", "green", "teal", "blue", "violet", "pink", "magenta", "white", "black"];
            $player = isset($cookie["player"]) && in_array((int)$cookie["player"], [0, 1, 2, 3]) ? (int)$cookie["player"] : 2;
            [$button, $background] = array_pad(explode(",", (string)($cookie["vlpColors"] ?? "")), 2, "");
            [$autoplay, $size] = array_pad(explode(",", (string)($cookie["cp2"] ?? "1,0")), 2, "0");
            [$bcolor, $pcolor] = array_pad(explode(",", (string)($cookie["cp"] ?? "")), 2, "");
            $hex = fn($value, $default) => preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? $value : $default;

            return ["nouveau/account/my_playback.html", $this->frame("playback", "Playback Setup", $message, $colour) + [
                "player" => $player,
                "autoplay" => (int)$autoplay == 1 ? 1 : 0,
                "size" => (int)$size == 1 ? 1 : 0,
                "hd" => ($cookie["vlphd"] ?? "0") == "1",
                "button_colour" => in_array($button, $colours) ? $button : "teal",
                "background_colour" => in_array($background, $colours) ? $background : "white",
                "bcolor" => $hex($bcolor, "#ffffff"),
                "pcolor" => $hex($pcolor, "#6e84ff")
            ]];
        }

        private function savePlayback(array $post, array $cookie): array {
            $colours = ["red", "orange", "gold", "olive", "green", "teal", "blue", "violet", "pink", "magenta", "white", "black"];
            $set = function(string $name, ?string $value, int $days) use (&$cookie) {
                if ($value === null) { setcookie($name, "", time() - 3600, "/"); unset($cookie[$name]); }
                else { setcookie($name, $value, time() + 86400 * $days, "/"); $cookie[$name] = $value; }
            };
            $player = (string)($post["player"] ?? "classic");
            $button = in_array($post["vlpButton"] ?? "", $colours) ? $post["vlpButton"] : "teal";
            $background = in_array($post["vlpBackground"] ?? "", $colours) ? $post["vlpBackground"] : "white";

            switch ($player) {
                case "html5": $set("player", "1", 31); break;
                case "penguin": $set("player", "3", 31); break;
                case "flash": $set("player", "0", 31); $set("cp", null, 0); $set("vlpColors", "$button,$background", 31); break;
                default: $set("player", "2", 31); $set("vlpColors", "$button,$background", 31);
            }

            $autoplay = ($post["autoplay"] ?? "1") == "0" ? "0" : "1";
            $size = ($post["size"] ?? "0") == "0" ? "0" : "1";
            if ($autoplay != "1" || $size != "0") $set("cp2", "$autoplay,$size", 31); else $set("cp2", null, 0);

            $hex = fn($value, $default) => preg_match('/^#[0-9a-fA-F]{6}$/', (string)$value) ? strtoupper($value) : $default;
            $bcolor = $hex($post["bcolor"] ?? "", "#FFFFFF"); $pcolor = $hex($post["pcolor"] ?? "", "#6E84FF");
            if (($bcolor !== "#FFFFFF" || $pcolor !== "#6E84FF") && $player !== "flash") $set("cp", "$bcolor,$pcolor", 31); else $set("cp", null, 0);

            $set("vlphd", ($post["hdplayback"] ?? "0") == "1" ? "1" : "0", 355);
            return $cookie;
        }

        /** Channel version switcher */
        public function version(array $post = []): array {
            $message = ""; $colour = "red";
            $profile = $this->profile();
            $nouveau = !empty($profile["nouveau"]);

            foreach ([1, 2, 3, 4] as $version) {
                if (!isset($post["switch_$version"]) || !$this->valid($post)) continue;

                if ($version == 4) {
                    if (!$nouveau) { $message = "You are not eligible for this layout"; break; }
                    $this->api->db("UPDATE users SET channel_version = 4 WHERE id = :id", false, ["id" => $profile["id"]]);
                } else {
                    $fields = ["channel_version" => $version] + self::VERSIONS[$version] + self::RESET;
                    $set = []; $params = ["u" => $profile["username"]];
                    foreach ($fields as $column => $value) { $set[] = "$column = :$column"; $params[$column] = $value; }
                    $this->api->db("UPDATE users SET ".implode(", ", $set)." WHERE username = :u", false, $params);
                    foreach ((array)@glob("usfi/bg/".$profile["username"].".*") as $background) @unlink($background);
                    @unlink("usfi/bner/".$profile["username"].".png");
                    $this->api->db("DELETE FROM channel_banners WHERE username = :u", false, ["u" => $profile["username"]]);
                }
                [$message, $colour] = ["Layout changed successfully", "green"];
                break;
            }

            if ($message != "") $this->profile(true);
            return ["nouveau/account/channel_version.html", $this->frame("channel_version", "Channel Version", $message, $colour) + ["nouveau_user" => $nouveau]];
        }

        /** Email, password and username */
        public function manage(array $post = []): array {
            $profile = $this->profile();
            $message = ""; $colour = "red";
            $cooldown = 15552000; // 6 months
            $wait = $cooldown - (time() - (int)$profile["last_username_update"]);

            if ($this->valid($post)) {
                if (isset($post["save_email"])) {
                    [$message, $colour] = $this->email($post, $profile);
                } elseif (isset($post["save_password"])) {
                    [$message, $colour] = $this->password($post, $profile);
                } elseif (isset($post["save_username"])) {
                    [$message, $colour] = $this->username((string)($post["new_username"] ?? ""), $profile, $wait);
                    if ($colour == "green") $wait = $cooldown;
                }
            } elseif ($post) $message = "Your session expired, please try again!";

            if ($colour == "green") $this->profile(true);
            return ["nouveau/account/manage_account.html", $this->frame("manage_account", "Manage Account", $message, $colour) + ["username_wait" => $wait <= 0 ? "" : $this->duration($wait)]];
        }

        private function duration(int $seconds): string {
            if ($seconds < 120) return "1 minute";
            if ($seconds < 3600) return (int)($seconds / 60) + 1 . " minutes";
            if ($seconds < 86400) return (int)($seconds / 3600) + 1 . " hours";
            if ($seconds < 2592000) return (int)($seconds / 86400) + 1 . " days";
            return (int)($seconds / 2592000) + 1 . " months";
        }

        private function email(array $post, array $profile): array {
            $email = filter_var(trim((string)($post["email"] ?? "")), FILTER_VALIDATE_EMAIL);
            $password = trim((string)($post["password"] ?? ""));
            if (!$email || strlen($email) > 128) return ["The email you've provided is invalid!", "red"];
            if (mb_strlen($password) < 4) return ["The password must be over 4 letters long!", "red"];
            if (strtolower($profile["email"]) == strtolower($email)) return ["You're using this email at the moment!", "red"];
            if (!password_verify($password, $profile["password"])) return ["The password you entered is incorrect!", "red"];
            if ($this->api->db("SELECT id FROM users WHERE email = :e", false, ["e" => $email])["count"] > 0) return ["This email is already in use!", "red"];
            $this->api->db("UPDATE users SET email = :e WHERE id = :id", false, ["e" => $email, "id" => $profile["id"]]);
            return ["Email was successfully updated!", "green"];
        }

        private function password(array $post, array $profile): array {
            [$current, $new, $again] = array_map(fn($key) => trim((string)($post[$key] ?? "")), ["current_password", "new_password", "new_password2"]);
            if ($new !== $again) return ["The two passwords you entered don't match!", "red"];
            if (mb_strlen($current) < 4 || mb_strlen($new) < 4 || mb_strlen($new) > 128) return ["Passwords must be over 4 letters long!", "red"];
            if (!password_verify($current, $profile["password"])) return ["The password you entered is incorrect!", "red"];
            $this->api->db("UPDATE users SET password = :p WHERE id = :id", false, ["p" => password_hash($new, PASSWORD_BCRYPT), "id" => $profile["id"]]);
            return ["Password was successfully changed!", "green"];
        }

        private function username(string $name, array $profile, int $wait): array {
            $name = trim($name);
            if ($wait > 0) return ["You must wait ".$this->duration($wait)." before your next username change!", "red"];
            if (!ctype_alnum($name) || strlen($name) > 20 || $name === "0") return ["The username you've provided is invalid!", "red"];
            if ($name == $profile["displayname"]) return ["You're using this username at the moment!", "red"];

            $taken = ($this->api->db("SELECT username FROM users WHERE displayname = :n", false, ["n" => $name])["data"]["username"] ?? $profile["username"]) != $profile["username"]
                || ($this->api->db("SELECT user_id FROM user_handles WHERE alias = :n AND alias_type = -1 AND user_id <> :id", false, ["n" => $name, "id" => $profile["id"]])["count"] ?? 0) > 0;
            if ($taken) return ["The user $name already exists!", "red"];

            if ($this->api->db("SELECT user_id FROM user_handles WHERE alias = :d AND alias_type = -1 AND user_id = :id", false, ["d" => $profile["displayname"], "id" => $profile["id"]])["count"] == 0) {
                $this->api->db("INSERT INTO user_handles (alias, alias_type, user_id, featured) VALUES (:d, -1, :id, 0)", false, ["d" => $profile["displayname"], "id" => $profile["id"]]);
            }
            $this->api->db("DELETE FROM user_handles WHERE alias = :n AND alias_type = -1 AND user_id = :id", false, ["n" => $name, "id" => $profile["id"]]);
            $this->api->db("UPDATE users SET displayname = :d, last_username_update = :t WHERE id = :id", false, ["d" => $name, "t" => time(), "id" => $profile["id"]]);
            return ["Your username has been successfully changed to $name!", "green"];
        }

        /** Account deletion, phase 0: read the warning, 1: enter the password twice. Success hands over to /terminate with a code that is valid for 24 hours. */
        public function delete(array $post = []): array {
            $profile = $this->profile();
            $message = ""; $colour = "red"; $phase = 0;
            $me = (string)$profile["username"];

            if (isset($post["delete_agree"]) || isset($post["delete_submit"])) {
                $pending = $this->api->db("SELECT issued FROM terminations WHERE username = :u", false, ["u" => $me]);
                $left = 0;
                if (($pending["count"] ?? 0) > 0) {
                    $left = 86400 - (time() - (int)$pending["data"]["issued"]);
                    if ($left <= 0) { $this->api->db("DELETE FROM terminations WHERE username = :u", false, ["u" => $me]); $left = 0; }
                }

                if (!$this->valid($post)) $message = "Your session expired, please try again!";
                elseif ($left > 0) $message = "A termination code has already been sent to your e-mail address, please wait for ".($left < 3600 ? ($left < 60 ? "a minute" : (int)($left / 60)." minute(s)") : (int)($left / 3600)." hour(s)")." before trying again.";
                elseif (isset($post["delete_agree"])) $phase = 1;
                else {
                    $phase = 1;
                    [$first, $second] = array_map(fn($key) => trim((string)($post[$key] ?? "")), ["vl_password1", "vl_password2"]);
                    if ($first === "" || mb_strlen($first) > 128 || mb_strlen($second) > 128) $message = "An error has occurred while processing your request.";
                    elseif ($first !== $second || !password_verify($first, $profile["password"])) $message = "Passwords either don't match or are incorrect.";
                    else {
                        $code = substr(bin2hex(random_bytes(16)), 0, 25);
                        $saved = $this->api->db("INSERT INTO terminations (username, secret, issued) VALUES (:u, :s, :t)", false, ["u" => $me, "s" => $code, "t" => time()]);
                        if (($saved["status"] ?? 0) >= 1) return ["redirect", ["to" => "/terminate?code=$code"]];
                        $message = "An error has occurred while processing your request.";
                    }
                }
            }
            return ["nouveau/account/delete_account.html", $this->frame("manage_account", "Delete Account", $message, $colour) + ["phase" => $phase]];
        }

        /** Final step of deleting the account: the code from the e-mail plus the password twice */
        public function terminate(array $get, array $post): array {
            $profile = $this->profile();
            $me = (string)$profile["username"];
            $code = trim((string)($post["vl_code"] ?? $get["code"] ?? ""));
            if ($code === "") return ["redirect", ["to" => "/delete_account", "notice" => "No termination code entered.", "colour" => "red"]];

            $row = $this->api->db("SELECT issued FROM terminations WHERE username = :u AND secret = :c", false, ["u" => $me, "c" => $code]);
            if (($row["count"] ?? 0) != 1) return ["redirect", ["to" => "/delete_account", "notice" => "Invalid termination code.", "colour" => "red"]];
            if (time() - (int)$row["data"]["issued"] > 86400) {
                $this->api->db("DELETE FROM terminations WHERE username = :u", false, ["u" => $me]);
                return ["redirect", ["to" => "/delete_account", "notice" => "Your termination code has expired, please issue a new one.", "colour" => "red"]];
            }

            $message = "";
            if (isset($post["terminate_submit"])) {
                [$first, $second] = array_map(fn($key) => trim((string)($post[$key] ?? "")), ["vl_password1", "vl_password2"]);
                if (!$this->valid($post) || $first === "" || mb_strlen($first) > 128 || mb_strlen($second) > 128) $message = "An error has occurred while processing your request.";
                elseif ($first !== $second || !password_verify($first, $profile["password"])) $message = "Passwords either don't match or are incorrect.";
                else {
                    $this->api->db("DELETE FROM terminations WHERE username = :u", false, ["u" => $me]);
                    $this->api->db("UPDATE users SET banned = 2 WHERE username = :u", false, ["u" => $me]);
                    $this->api->db("UPDATE videos SET banned_uploader = 1 WHERE uploaded_by = :u", false, ["u" => $me]);
                    $this->api->session(null, "logout");
                    return ["redirect", ["to" => "/", "notice" => "Your account has been terminated!", "colour" => "green", "logout" => true]];
                }
            }
            return ["nouveau/account/terminate.html", $this->frame("manage_account", "Account Termination", $message) + ["code" => $code]];
        }

        /** Account activation with the code from the e-mail (works for guests too: they're sent to log in first) */
        public function activate(string $code): array {
            if (!$this->signedIn()) {
                return $code === "" ? ["redirect", ["to" => "/login"]] : ["redirect", ["to" => "/login?activate=".urlencode($code), "notice" => "Please log in to activate your account!", "colour" => "red"]];
            }
            if ((int)($this->profile()["activated"] ?? 0) == 1) return ["redirect", ["to" => "/", "notice" => "You've already activated your account!", "colour" => "red"]];
            if ($code === "") return ["redirect", ["to" => "/"]];

            $me = (string)$this->profile()["username"];
            $row = $this->api->db("SELECT username FROM activations WHERE username = :u AND secret = :c", false, ["u" => $me, "c" => $code]);
            if (($row["count"] ?? 0) == 1) {
                $this->api->db("DELETE FROM activations WHERE username = :u", false, ["u" => $me]);
                $this->api->db("UPDATE users SET activated = 1 WHERE username = :u", false, ["u" => $me]);
                return ["redirect", ["to" => "/?m=cr"]];
            }
            return ["redirect", ["to" => "/", "notice" => "This activation code isn't valid!", "colour" => "red"]];
        }
    }
?>
