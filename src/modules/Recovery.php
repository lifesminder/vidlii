<?php
    namespace VidLii\Modules;

    /* Password recovery for signed out users: ask for a recovery e-mail, choose a new password with the code from it, or reject the e-mail.
       Returns [template, args] ("redirect" as the template means: go to args["to"]). */
    class Recovery {
        protected $api, $user;

        function __construct() {
            $this->api = new \VidLii\API();
            $this->user = $this->api->session()["user"];
        }

        private function done(string $message, string $colour): array {
            return ["nouveau/forgot_password.html", ["mode" => "done", "message" => $message, "messageColor" => $colour]];
        }

        /* The e-mail with the links; on a development host (where nothing can deliver mail) the link is written to the PHP error log instead */
        private function mail(string $to, string $username, string $code, string $site): bool {
            $host = (string)parse_url($site, PHP_URL_HOST);
            $body = "You requested that your password should be reset, click on the link below if that is true:<br><br><strong><a href=\"$site/forgot_password?code=$code\">RECOVER</a></strong><br><br><br>If that is not true, please click the link below:<br><br><strong><a href=\"$site/forgot_password?reject=$code\">REJECT</a></strong>";
            $sent = @mail($to, "VidLii Password", $body, "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\nFrom: VidLii <noreply@$host>");
            if (!$sent && preg_match('/(^localhost$|^127\.|\.local$|\.test$)/', $host)) {
                error_log("VidLii password recovery for $username: $site/forgot_password?code=$code");
                return true;
            }
            return $sent;
        }

        /** $site is the address the e-mail links point to, like "https://vidlii.com" */
        public function show(array $get = [], array $post = [], string $site = ""): array {
            $signedIn = ($this->user["id"] ?? -1) > 0;
            if ($signedIn && !isset($get["reject"])) return ["redirect", ["to" => "/"]];

            if (isset($get["reject"])) {
                $code = (string)$get["reject"];
                $row = $this->api->db("SELECT username FROM forgot_password WHERE code = :c", false, ["c" => $code]);
                if (($row["count"] ?? 0) != 1) return $this->done("The password has already been recovered!", "red");
                $this->api->db("DELETE FROM forgot_password WHERE code = :c", false, ["c" => $code]);
                return $this->done("Thank you!", "green");
            }

            if (isset($get["code"])) {
                $code = (string)$get["code"];
                $row = $this->api->db("SELECT username, code FROM forgot_password WHERE code = :c", false, ["c" => $code]);
                if (($row["count"] ?? 0) != 1) return $this->done("This is an invalid code!", "red");

                $message = "";
                if (isset($post["submit_password"])) {
                    $new = (string)($post["vl_password"] ?? "");
                    if (strlen($new) <= 4 || strlen($new) > 128 || $new !== (string)($post["vl_password2"] ?? "")) $message = "The Passwords must match, and be over 4 letters long!";
                    else {
                        $this->api->db("UPDATE users SET password = :p WHERE username = :u", false, ["p" => password_hash($new, PASSWORD_BCRYPT), "u" => $row["data"]["username"]]);
                        $this->api->db("DELETE FROM forgot_password WHERE username = :u", false, ["u" => $row["data"]["username"]]);
                        return $this->done("You can now log in with your new password!", "green");
                    }
                }
                return ["nouveau/forgot_password.html", ["mode" => "reset", "code" => $code, "message" => $message, "messageColor" => "red"]];
            }

            $message = ""; $colour = "red";
            $captcha = new Captcha($this->api);
            if (isset($post["submit_forgot"]) && $captcha->enabled() && !$captcha->verify((string)($post["captcha_token"] ?? ""), (string)($post["captcha_answer"] ?? ""))) {
                $message = "The captcha is wrong, please try again";
            } elseif (isset($post["submit_forgot"])) {
                $name = (string)($post["vl_username"] ?? "");
                $user = ctype_alnum($name) && strlen($name) <= 20 ? $this->api->db("SELECT username, email FROM users WHERE username = :u", false, ["u" => $name]) : null;
                if (!$user || ($user["count"] ?? 0) != 1) $message = "This user doesn't exist!";
                elseif ($this->api->db("SELECT username FROM forgot_password WHERE username = :u", false, ["u" => $user["data"]["username"]])["count"] > 0) $message = "We already sent you a recovery mail!";
                else {
                    $code = substr(bin2hex(random_bytes(20)), 0, 30);
                    $this->api->db("INSERT INTO forgot_password (username, code) VALUES (:u, :c)", false, ["u" => $user["data"]["username"], "c" => $code]);
                    if ($this->mail((string)$user["data"]["email"], $user["data"]["username"], $code, $site)) return $this->done("Now check your email for instructions on how to recover your password!", "green");
                    $this->api->db("DELETE FROM forgot_password WHERE code = :c", false, ["c" => $code]);
                    $message = "Something went wrong while sending the e-mail, please try again later!";
                }
            }
            return ["nouveau/forgot_password.html", ["mode" => "request", "message" => $message, "messageColor" => $colour, "captcha" => $captcha->enabled() ? $captcha->challenge() : null]];
        }
    }
