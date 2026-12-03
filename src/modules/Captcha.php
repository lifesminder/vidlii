<?php
    namespace VidLii\Modules;

    /* Captcha for the forms of signed out visitors (registration, password recovery). An administrator turns it on in Admin > Settings > Captcha.
       A challenge is a row of captcha_challenges: it can be answered once and only for ten minutes. */
    class Captcha {
        private const TTL = 600;
        private const LETTERS = "ABCDEFGHJKLMNPQRSTUVWXYZ23456789";
        protected $api;
        private $on = null;

        function __construct($api = null) {
            $this->api = $api ?? new \VidLii\API();
        }

        /* On in the settings, and the table of challenges exists (without it nobody could pass) */
        public function enabled(): bool {
            if ($this->on === null) {
                $table = $this->api->db("SELECT COUNT(*) AS c FROM captcha_challenges");
                $this->on = $this->api->config("captcha_enabled", "0") === "1" && isset($table["count"]) && ($table["status"] ?? 1) >= 0;
            }
            return $this->on;
        }

        public function length(): int {
            return max(3, min(8, (int)$this->api->config("captcha_length", "5")));
        }

        /* "image" (distorted letters) needs the GD extension; without it the visitor gets a sum to solve */
        public function mode(): string {
            return $this->api->config("captcha_mode", "image") === "math" || !function_exists("imagecreatetruecolor") ? "math" : "image";
        }

        /* Sign in, like on BitView: three wrong passwords from one address within ten minutes and the form asks for a captcha (wrong_logins is the list the admin panel shows) */
        private const LOGIN_FAILS = 3;
        private const LOGIN_WINDOW = 600;

        public function failedLogin(string $ip, string $who): void {
            $this->api->db("INSERT INTO wrong_logins (ip, submit_date, channel) VALUES (:i, :d, :c)", false, ["i" => mb_substr($ip, 0, 128), "d" => date("Y-m-d H:i:s"), "c" => mb_substr($who, 0, 32)]);
        }

        public function loginNeeded(string $ip): bool {
            if (!$this->enabled()) return false;
            $row = $this->api->db("SELECT COUNT(*) AS c FROM wrong_logins WHERE ip = :i AND submit_date >= :d", false, ["i" => $ip, "d" => date("Y-m-d H:i:s", time() - self::LOGIN_WINDOW)]);
            return (int)($row["data"]["c"] ?? 0) >= self::LOGIN_FAILS;
        }

        /* A new challenge: ["token" => ..., "mode" => "image"|"math", "question" => the sum, or ""] */
        public function challenge(): array {
            $this->api->db("DELETE FROM captcha_challenges WHERE created < :t", false, ["t" => time() - self::TTL]);
            $mode = $this->mode();
            if ($mode == "math") {
                $a = random_int(2, 12); $b = random_int(2, 9);
                [$question, $answer] = random_int(0, 1) ? ["$a + $b", (string)($a + $b)] : [($a + $b)." - $b", (string)$a];
                $question = "What is $question?";
            } else {
                $question = "";
                $answer = "";
                for ($i = 0; $i < $this->length(); $i++) $answer .= self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)];
            }
            $token = bin2hex(random_bytes(16));
            $this->api->db("INSERT INTO captcha_challenges (token, answer, created) VALUES (:t, :a, :c)", false, ["t" => $token, "a" => $answer, "c" => time()]);
            return ["token" => $token, "mode" => $mode, "question" => $question];
        }

        /* Checks an answer and burns the challenge, right or wrong */
        public function verify(string $token, string $answer): bool {
            if (!preg_match('/^[0-9a-f]{32}$/', $token)) return false;
            $row = $this->api->db("SELECT answer, created FROM captcha_challenges WHERE token = :t", false, ["t" => $token]);
            $this->api->db("DELETE FROM captcha_challenges WHERE token = :t", false, ["t" => $token]);
            if (($row["count"] ?? 0) != 1 || (int)$row["data"]["created"] < time() - self::TTL) return false;
            return hash_equals(strtoupper((string)$row["data"]["answer"]), strtoupper(trim($answer)));
        }

        /* The picture of a letters challenge as PNG data, null for an unknown challenge */
        public function image(string $token): ?string {
            if (!preg_match('/^[0-9a-f]{32}$/', $token) || !function_exists("imagecreatetruecolor")) return null;
            $row = $this->api->db("SELECT answer FROM captcha_challenges WHERE token = :t AND created >= :c", false, ["t" => $token, "c" => time() - self::TTL]);
            if (($row["count"] ?? 0) != 1 || !preg_match('/^[A-Z2-9]+$/', (string)$row["data"]["answer"])) return null;
            $text = (string)$row["data"]["answer"];

            $cell = 30; $width = $cell * strlen($text) + 20; $height = 56;
            $image = imagecreatetruecolor($width, $height);
            imagefilledrectangle($image, 0, 0, $width, $height, imagecolorallocate($image, random_int(225, 250), random_int(225, 250), random_int(225, 250)));
            for ($i = 0; $i < 7; $i++) imageline($image, random_int(0, $width), random_int(0, $height), random_int(0, $width), random_int(0, $height), imagecolorallocate($image, random_int(150, 210), random_int(150, 210), random_int(150, 210)));

            foreach (str_split($text) as $i => $letter) {
                /* a letter is drawn small, stretched, turned and put on the picture a little out of line */
                $small = imagecreatetruecolor(9, 15);
                $back = imagecolorallocate($small, 255, 0, 255);
                imagefill($small, 0, 0, $back);
                imagecolortransparent($small, $back);
                imagechar($small, 5, 0, 0, $letter, imagecolorallocate($small, random_int(10, 110), random_int(10, 110), random_int(10, 110)));
                $big = imagecreatetruecolor(random_int(24, 30), random_int(36, 44));
                $clear = imagecolorallocatealpha($big, 255, 0, 255, 127);
                imagefill($big, 0, 0, $clear);
                imagealphablending($big, false); imagesavealpha($big, true);
                imagecopyresized($big, $small, 0, 0, 0, 0, imagesx($big), imagesy($big), 9, 15);
                $turned = imagerotate($big, random_int(-25, 25), $clear);
                imagealphablending($image, true);
                imagecopy($image, $turned, 10 + $i * $cell + random_int(-2, 2), random_int(2, 12), 0, 0, imagesx($turned), imagesy($turned));
                imagedestroy($small); imagedestroy($big); imagedestroy($turned);
            }
            for ($i = 0; $i < 4; $i++) imageline($image, random_int(0, 15), random_int(0, $height), random_int($width - 15, $width), random_int(0, $height), imagecolorallocate($image, random_int(60, 140), random_int(60, 140), random_int(60, 140)));
            for ($i = 0; $i < 120; $i++) imagesetpixel($image, random_int(0, $width - 1), random_int(0, $height - 1), imagecolorallocate($image, random_int(0, 200), random_int(0, 200), random_int(0, 200)));

            ob_start();
            imagepng($image);
            imagedestroy($image);
            return (string)ob_get_clean();
        }
    }
