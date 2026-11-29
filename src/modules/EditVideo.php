<?php
    namespace VidLii\Modules;

    /* Edit page of one of the signed in user's videos (info, privacy, switches and thumbnail). Returns [template, args];
       "redirect" means: go to args["to"], "raw" means: print args["body"] (the thumbnail upload of the upload page posts with ajax=1). */
    class EditVideo {
        protected $api, $user, $profile;

        private const MIMES = ["image/jpeg", "image/pjpeg", "image/png", "image/gif", "image/bmp", "image/x-windows-bmp"];
        private const SIZES = ["thmp" => [256, 144], "prvw" => [856, 480]];

        function __construct() {
            $this->api = new \VidLii\API();
            $this->user = $this->api->session()["user"];
        }

        public function signedIn(): bool {
            return ($this->user["id"] ?? -1) > 0;
        }

        private function profile(): array {
            if ($this->profile === null) {
                $row = $this->api->db("SELECT username, activated, partner FROM users WHERE id = :id", false, ["id" => (int)$this->user["id"]]);
                $this->profile = ($row["count"] ?? 0) == 1 ? $row["data"] : [];
            }
            return $this->profile;
        }

        private function token(): string {
            return hash_hmac("sha256", (string)($_COOKIE["session"] ?? ""), "account-form");
        }

        private function root(): string {
            return dirname(__DIR__, 2)."/usfi";
        }

        /* Cropped to exactly $w x $h (like the old uploader's ratio crop), as jpeg data; null when it isn't a usable image */
        private function jpeg(array $file, int $w, int $h): ?string {
            if (($file["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || ($file["size"] ?? 0) > 1000000 || !is_file($file["tmp_name"])) return null;
            $info = @getimagesize($file["tmp_name"]);
            if (!$info || !in_array($info["mime"], self::MIMES, true)) return null;
            $source = @imagecreatefromstring((string)file_get_contents($file["tmp_name"]));
            if (!$source) return null;
            [$sw, $sh] = [imagesx($source), imagesy($source)];
            $scale = max($w / $sw, $h / $sh);
            [$cw, $ch] = [min($sw, (int)round($w / $scale)), min($sh, (int)round($h / $scale))];
            $image = imagecreatetruecolor($w, $h);
            imagefill($image, 0, 0, imagecolorallocate($image, 0, 0, 0));
            imagecopyresampled($image, $source, 0, 0, (int)(($sw - $cw) / 2), (int)(($sh - $ch) / 2), $w, $h, $cw, $ch);
            ob_start(); imagejpeg($image, null, 75); $data = ob_get_clean();
            return $data ?: null;
        }

        /* Puts the uploaded picture in as the custom thumbnail; the original is kept as <url>_.jpg so it can be brought back */
        private function setThumbnail(string $url, array $file, bool $hasCustom): bool {
            $images = [];
            foreach (self::SIZES as $dir => [$w, $h]) {
                if (($images[$dir] = $this->jpeg($file, $w, $h)) === null) return false;
            }
            foreach ($images as $dir => $data) {
                $path = $this->root()."/$dir/$url";
                if (!$hasCustom && is_file("$path.jpg")) { @unlink($path."_.jpg"); rename("$path.jpg", $path."_.jpg"); }
                if (!is_dir(dirname($path))) mkdir(dirname($path), 0777, true);
                file_put_contents("$path.jpg", $data);
            }
            return true;
        }

        private function revertThumbnail(string $url): void {
            foreach (self::SIZES as $dir => $size) {
                $path = $this->root()."/$dir/$url";
                if (!is_file($path."_.jpg")) continue;
                @unlink("$path.jpg");
                rename($path."_.jpg", "$path.jpg");
            }
        }

        private function text(array $post, string $key, int $max): ?string {
            $value = htmlspecialchars(trim(strip_tags((string)($post[$key] ?? ""))), ENT_QUOTES);
            return mb_strlen(html_entity_decode($value, ENT_QUOTES)) > $max ? null : $value;
        }

        private function choice($value, int $max): int {
            return (is_numeric($value) && $value >= 0 && $value <= $max) ? (int)$value : 0;
        }

        /* $categories is the id => name list of VidLii::categories() */
        public function show(array $get, array $post, array $files, array $categories): array {
            $profile = $this->profile();
            if (empty($profile["activated"])) return ["redirect", ["to" => "/"]];
            $me = (string)$profile["username"];
            $ajax = ($post["ajax"] ?? "") === "1";
            $url = (string)($get["v"] ?? "");
            if ($url === "") return ["redirect", ["to" => "/my_videos"]];

            $found = $this->api->db("SELECT * FROM videos WHERE url = :url", false, ["url" => $url]);
            $video = ($found["count"] ?? 0) == 1 ? $found["data"] : null;
            if ($ajax && ($video === null || $video["uploaded_by"] !== $me)) return ["raw", ["body" => $video === null ? "0|Video doesn't exist!" : "0|You don't have the permissions to edit this video!"]];
            if ($video === null || $video["uploaded_by"] !== $me) return ["redirect", ["to" => "/my_videos"]];
            $url = $video["url"];

            $custom = is_file($this->root()."/thmp/".$url."_.jpg");
            $message = ""; $colour = "red";

            if ($ajax) {
                return ["raw", ["body" => $this->setThumbnail($url, $files["c_thmp_uploader"] ?? [], $custom) ? "1|/usfi/thmp/$url.jpg" : "0|Something went wrong while uploading the custom thumbnail!"]];
            }

            if (isset($post["update_info"])) {
                $title = $this->text($post, "title", 100); $description = $this->text($post, "description", 1000); $tags = $this->text($post, "tags", 250);
                $category = $this->choice($post["category"] ?? 1, 15) ?: 1;
                $thumb = (int)($post["c_thmp"] ?? 1);
                $file = $files["c_thmp_uploader"] ?? [];
                $picked = ($file["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

                if (!hash_equals($this->token(), (string)($post["cst"] ?? ""))) $message = "Your session expired, please try again!";
                elseif ($title === null || $title === "" || $description === null || $tags === null) $message = "Please fill out the title, and keep every field within its limits!";
                elseif ($thumb != 0 && !($thumb == 1 && $custom) && $picked && !$this->setThumbnail($url, $file, $custom)) $message = "Something went wrong while uploading the custom thumbnail!";
                else {
                    if ($thumb == 0 && $custom) $this->revertThumbnail($url);
                    $privacy = $this->choice($post["privacy"] ?? 0, 2);
                    if ($video["privacy"] == 0 && $privacy != 0) $this->api->db("UPDATE users SET videos = videos - 1 WHERE username = :u", false, ["u" => $me]);
                    elseif ($video["privacy"] != 0 && $privacy == 0) $this->api->db("UPDATE users SET videos = videos + 1 WHERE username = :u", false, ["u" => $me]);
                    $saved = $this->api->db("UPDATE videos SET s_related = :related, s_comments = :comments, s_responses = :responses, s_ratings = :ratings, privacy = :privacy, most_popular = :popular, title = :title, description = :description, tags = :tags, category = :category WHERE url = :url AND uploaded_by = :u", false, [
                        "related" => $this->choice($post["related"] ?? 0, 1), "comments" => $this->choice($post["comments"] ?? 0, 2), "responses" => $this->choice($post["responses"] ?? 0, 2), "ratings" => $this->choice($post["ratings"] ?? 0, 1), "privacy" => $privacy,
                        "popular" => $video["category"] != $category ? 0 : (int)$video["most_popular"], "title" => $title, "description" => $description, "tags" => $tags, "category" => $category, "url" => $url, "u" => $me
                    ]);
                    [$message, $colour] = ($saved["status"] ?? 0) >= 1 ? ["Video successfully updated", "green"] : ["Something went wrong!", "red"];
                    $custom = is_file($this->root()."/thmp/".$url."_.jpg");
                }
                $video = $this->api->db("SELECT * FROM videos WHERE url = :url", false, ["url" => $url])["data"];
            }

            foreach (["title", "description", "tags"] as $field) $video[$field] = html_entity_decode((string)$video[$field], ENT_QUOTES);
            $replace = false;
            if ((int)$profile["partner"] > 0 && in_array((int)$video["status"], [2, -2], true)) {
                $replace = ($this->api->db("SELECT COUNT(*) AS amount FROM converting WHERE url = :url", false, ["url" => $url])["data"]["amount"] ?? 1) == 0;
            }
            return ["nouveau/account/edit_video.html", [
                "page" => "videos", "library_title" => "Edit Video", "video" => $video, "categories" => $categories, "partner" => (int)$profile["partner"] > 0, "can_replace" => $replace,
                "has_thumbnail" => is_file($this->root()."/thmp/$url.jpg"), "has_custom" => $custom, "cache" => random_int(0, 99),
                "cst" => $this->token(), "message" => $message, "messageColor" => $colour
            ]];
        }
    }
