<?php
    namespace VidLii\Modules;

    /* The partnership page (information) and its application form. Returns [template, args] ("redirect" as the template means: go to args["to"]). */
    class Partners {
        protected $api, $user, $profile;

        private const MONTHS = ["January", "February", "March", "April", "May", "June", "July", "August", "September", "October", "November", "December"];

        function __construct() {
            $this->api = new \VidLii\API();
            $this->user = $this->api->session()["user"];
        }

        public function signedIn(): bool {
            return ($this->user["id"] ?? -1) > 0;
        }

        private function profile(): array {
            if ($this->profile === null) {
                $row = $this->api->db("SELECT username, displayname, email, partner FROM users WHERE id = :id", false, ["id" => (int)$this->user["id"]]);
                $this->profile = ($row["count"] ?? 0) == 1 ? $row["data"] : [];
            }
            return $this->profile;
        }

        private function token(): string {
            return hash_hmac("sha256", (string)($_COOKIE["session"] ?? ""), "account-form");
        }

        private function sent(): bool {
            return $this->signedIn() && ($this->api->db("SELECT username FROM applications WHERE username = :u", false, ["u" => $this->profile()["username"]])["count"] ?? 0) == 1;
        }

        /* Checks the application and stores it; returns [message, colour] */
        private function apply(array $post, array $countries): array {
            if (!hash_equals($this->token(), (string)($post["cst"] ?? ""))) return ["Your session expired, please try again!", "red"];

            $text = fn($key, $max) => mb_substr(trim((string)($post[$key] ?? "")), 0, $max);
            [$first, $last, $what, $why, $country] = [$text("f_name", 100), $text("l_name", 100), $text("what", 500), $text("why", 500), $text("country", 5)];
            [$day, $month, $year] = [(int)($post["day"] ?? 0), (int)($post["month"] ?? 0), (int)($post["year"] ?? 0)];

            if ($first === "" || $last === "" || $what === "" || $why === "") return ["Every Text Field needs to be filled out!", "red"];
            if (!checkdate($month, $day, $year) || $year < 1910 || $year > (int)date("Y")) return ["Please enter a valid date of birth!", "red"];
            if (!isset($countries[$country])) return ["Please select your country!", "red"];

            $saved = $this->api->db("INSERT INTO applications (username, name, birthday, country, what, why, date, accepted, review_time) VALUES (:u, :n, :b, :c, :w, :y, :d, 0, 0)", false, [
                "u" => $this->profile()["username"], "n" => "$first $last", "b" => sprintf("%04d-%02d-%02d", $year, $month, $day), "c" => $country, "w" => $what, "y" => $why, "d" => date("Y-m-d H:i:s")
            ]);
            return $saved["status"] >= 1 ? ["You successfully applied for partner. You will be notified once your application has been reviewed!", "green"] : ["Something went wrong.", "red"];
        }

        /** $get holds "signup" for the form; $post the submitted application */
        public function show(array $get = [], array $post = [], array $countries = []): array {
            $message = ""; $colour = "red";
            $signed = $this->signedIn();
            $partner = $signed && (int)$this->profile()["partner"] > 0;
            $sent = $this->sent();

            if (isset($post["submit"]) && $signed && !$sent && !$partner) {
                [$message, $colour] = $this->apply($post, $countries);
                if ($colour == "green") $sent = true; else $get["signup"] = "";
            }

            $args = ["message" => $message, "messageColor" => $colour];
            if (isset($get["signup"])) {
                if (!$signed || $sent || $partner) return ["redirect", ["to" => $signed ? "/partners" : "/"]];
                return ["nouveau/partners_signup.html", $args + [
                    "profile" => $this->profile(), "cst" => $this->token(), "months" => self::MONTHS, "countries" => $countries, "this_year" => (int)date("Y"),
                    "form" => array_map(fn($value) => is_string($value) ? $value : "", $post)
                ]];
            }

            return ["nouveau/partners.html", $args + ["apply" => !$signed ? "login" : ($partner ? "accepted" : ($sent ? "sent" : "open"))]];
        }
    }
