<?php
    namespace VidLii\Modules;

    /* Partner settings of the signed in user: watch page banner, channel page banner (with clickable links) and the Adsense publisher ID. Returns [template, args] ("redirect" as the template means: go to args["to"]). */
    class Partner {
        protected $api, $user, $profile;

        private const MAX_SIZE = 300555;
        private const TYPES = ["image/jpeg", "image/pjpeg", "image/png", "image/gif", "image/bmp", "image/x-windows-bmp"];

        function __construct() {
            $this->api = new \VidLii\API();
            $this->user = $this->api->session()["user"];
        }

        public function signedIn(): bool {
            return ($this->user["id"] ?? -1) > 0;
        }

        private function profile(bool $fresh = false): array {
            if ($this->profile === null || $fresh) {
                $row = $this->api->db("SELECT * FROM users WHERE id = :id", false, ["id" => (int)$this->user["id"]]);
                $this->profile = ($row["count"] ?? 0) == 1 ? $row["data"] : [];
            }
            return $this->profile;
        }

        private function token(): string {
            return hash_hmac("sha256", (string)($_COOKIE["session"] ?? ""), "account-form");
        }

        private function valid(array $post): bool {
            return hash_equals($this->token(), (string)($post["cst"] ?? ""));
        }

        /* Saves an uploaded image as an exact $width x $height PNG (a black background shows through transparent parts when $background is set); returns whether it matched the stipulations */
        private function image(array $upload, int $width, int $height, string $path, bool $background): bool {
            $file = (string)($upload["tmp_name"] ?? "");
            if (empty($upload["name"]) || $file === "" || !is_uploaded_file($file) || filesize($file) > self::MAX_SIZE) return false;
            $info = @getimagesize($file);
            if (!$info || !in_array($info["mime"], self::TYPES) || $info[0] != $width || $info[1] != $height) return false;
            $source = @imagecreatefromstring((string)file_get_contents($file));
            if (!$source) return false;

            $canvas = imagecreatetruecolor($width, $height);
            if ($background) {
                imagefill($canvas, 0, 0, imagecolorallocate($canvas, 0, 0, 0));
                imagecopy($canvas, $source, 0, 0, 0, 0, $width, $height);
            } else {
                imagealphablending($canvas, false); imagesavealpha($canvas, true);
                imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
                imagecopy($canvas, $source, 0, 0, 0, 0, $width, $height);
            }
            if (!is_dir(dirname($path))) @mkdir(dirname($path), 0755, true);
            return imagepng($canvas, $path, 9);
        }

        /* Links of the channel banner as sent by the editor: only http(s) targets, percentages kept within the banner */
        private function links(string $json): array {
            $links = json_decode($json, true);
            if (!is_array($links)) return [];
            $clean = [];
            foreach (array_slice($links, 0, 50) as $link) {
                if (!is_array($link)) continue;
                $href = trim((string)($link["href"] ?? ""));
                if ($href !== "" && (strlen($href) > 500 || !preg_match('#^https?://#i', $href))) $href = "";
                $number = fn($key) => (string)round(max(0, min(100, (float)($link[$key] ?? 0))), 2);
                $clean[] = ["href" => $href, "width" => $number("width"), "height" => $number("height"), "left" => $number("left"), "top" => $number("top")];
            }
            return $clean;
        }

        /** The partner settings page */
        public function show(array $post = [], array $files = []): array {
            $profile = $this->profile();
            if (empty($profile["activated"]) || (int)$profile["partner"] < 1) return ["redirect", ["to" => "/"]];

            $username = (string)$profile["username"];
            $watch = "usfi/wbner/$username.png";
            $channel = "usfi/bner/$username.png";
            $message = ""; $colour = "red"; $open = "watch";
            $failed = "Something went wrong.";
            $changed = false;

            if (isset($post["update_adsense"]) || isset($post["channel_banner_action"]) || isset($post["submit"]) || isset($post["delete"])) {
                if (!$this->valid($post)) $message = "Your session expired, please try again!";
                elseif (isset($post["update_adsense"])) {
                    $open = "adsense";
                    $id = trim((string)($post["adsense"] ?? ""));
                    if (!empty($profile["adsense"])) $message = "Your Adsense publisher ID can't be changed anymore!";
                    elseif (!preg_match('/^[A-Za-z0-9-]{1,50}$/', $id)) $message = "That Adsense publisher ID is not valid!";
                    else {
                        $saved = $this->api->db("UPDATE users SET adsense = :a WHERE username = :u AND adsense = ''", false, ["a" => $id, "u" => $username]);
                        [$message, $colour, $changed] = $saved["status"] >= 1 ? ["Your adsense ads will now appear next to your videos!", "green", true] : [$failed, "red", false];
                    }
                } elseif (isset($post["channel_banner_action"])) {
                    $open = "channel";
                    switch ((string)$post["channel_banner_action"]) {
                        case "upload":
                            if ($this->image($files["channel_page_banner"] ?? [], 1000, 150, $channel, false)) {
                                $this->api->db("DELETE FROM channel_banners WHERE username = :u", false, ["u" => $username]);
                                $this->api->db("INSERT INTO channel_banners (username, links) VALUES (:u, '[]')", false, ["u" => $username]);
                                $this->api->db("UPDATE users SET banner_version = banner_version + 1 WHERE username = :u", false, ["u" => $username]);
                                [$message, $colour, $changed] = ["Channel Page Banner got successfully uploaded", "green", true];
                            } else $message = "The uploaded image doesn't match the stipulations!";
                            break;
                        case "save":
                            if (!file_exists($channel)) { $message = $failed; break; }
                            $this->api->db("DELETE FROM channel_banners WHERE username = :u", false, ["u" => $username]);
                            $saved = $this->api->db("INSERT INTO channel_banners (username, links) VALUES (:u, :l)", false, ["u" => $username, "l" => json_encode($this->links((string)($post["channel_banner_links"] ?? "")))]);
                            [$message, $colour, $changed] = $saved["status"] >= 1 ? ["Channel Page Banner links got successfully saved!", "green", true] : [$failed, "red", false];
                            break;
                        case "delete":
                            if (file_exists($channel) && @unlink($channel)) {
                                $this->api->db("DELETE FROM channel_banners WHERE username = :u", false, ["u" => $username]);
                                [$message, $colour, $changed] = ["Channel Page Banner got successfully deleted!", "green", true];
                            } else $message = $failed;
                            break;
                        default: $message = $failed;
                    }
                } elseif (isset($post["submit"])) {
                    if ($this->image($files["watch_page_banner"] ?? [], 340, 50, $watch, true)) [$message, $colour] = ["Watch Page Banner got successfully uploaded", "green"];
                    else $message = "The uploaded image doesn't match the stipulations!";
                } else {
                    if (file_exists($watch) && @unlink($watch)) [$message, $colour] = ["Watch Page Banner got successfully deleted", "green"];
                    else $message = $failed;
                }
                if ($changed) $profile = $this->profile(true);
            }

            $links = [];
            if (file_exists($channel)) {
                $row = $this->api->db("SELECT links FROM channel_banners WHERE username = :u LIMIT 1", false, ["u" => $username]);
                if (($row["count"] ?? 0) == 1) $links = $this->links((string)$row["data"]["links"]);
            }

            return ["nouveau/account/partner_settings.html", [
                "page" => "partner_settings", "account_title" => "Partner Settings", "profile" => $profile, "cst" => $this->token(), "message" => $message, "messageColor" => $colour,
                "open" => $open, "has_banner" => file_exists($watch), "has_channel_banner" => file_exists($channel), "banner_links" => $links, "banner_version" => (int)$profile["banner_version"]
            ]];
        }
    }
