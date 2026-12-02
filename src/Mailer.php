<?php
    namespace VidLii;

    /* Sends e-mail through the SMTP server saved in Admin > Settings > Mail. $error holds the reason after a failed send(). */
    class Mailer {
        public $error = "";
        private $api, $cfg = [];

        function __construct(?API $api = null) {
            $this->api = $api ?? new API();
            foreach (["mail_enabled", "mail_host", "mail_port", "mail_security", "mail_username", "mail_password", "mail_from", "mail_from_name", "mail_verification", "mail_verify_cert"] as $k) {
                $r = $this->api->db("SELECT value FROM settings WHERE name = :n", false, ["n" => $k]);
                $this->cfg[$k] = ($r["count"] ?? 0) == 1 ? (string)$r["data"]["value"] : "";
            }
        }

        /* Sending is switched on in the settings and a server is named */
        public function ready(): bool { return $this->cfg["mail_enabled"] === "1" && $this->cfg["mail_host"] !== ""; }

        /* New accounts must confirm their e-mail address (needs a working mail setup) */
        public function verification(): bool { return $this->cfg["mail_verification"] === "1" && $this->ready(); }

        /* sends and remembers the outcome, so Admin > Settings > Mail can show why a mail didn't arrive */
        public function send(string $to, string $subject, string $html): bool {
            $ok = $this->deliver($to, $subject, $html);
            $this->remember($ok ? "" : date("Y-m-d H:i:s")." - ".$this->error);
            return $ok;
        }

        private function remember(string $text): void {
            $has = $this->api->db("SELECT COUNT(*) AS c FROM settings WHERE name = 'mail_last_error'", false)["data"]["c"] ?? 0;
            if ($has) $this->api->db("UPDATE settings SET value = :v WHERE name = 'mail_last_error'", false, ["v" => $text]);
            else $this->api->db("INSERT INTO settings (name, value) VALUES ('mail_last_error', :v)", false, ["v" => $text]);
        }

        private function deliver(string $to, string $subject, string $html): bool {
            $this->error = "";
            if (!$this->ready()) { $this->error = "Mail sending is switched off."; return false; }
            if (!filter_var($to, FILTER_VALIDATE_EMAIL)) { $this->error = "Invalid recipient."; return false; }
            $host = $this->cfg["mail_host"]; $port = (int)($this->cfg["mail_port"] ?: 587); $sec = $this->cfg["mail_security"] ?: "tls";
            $from = $this->cfg["mail_from"] ?: (filter_var($this->cfg["mail_username"], FILTER_VALIDATE_EMAIL) ? $this->cfg["mail_username"] : "noreply@".preg_replace("/^www\./", "", $_SERVER["HTTP_HOST"] ?? "localhost"));
            $name = $this->cfg["mail_from_name"] ?: "VidLii";
            $verify = $this->cfg["mail_verify_cert"] !== "0";
            $ctx = stream_context_create(["ssl" => ["verify_peer" => $verify, "verify_peer_name" => $verify, "allow_self_signed" => !$verify, "peer_name" => $host]]);
            $link = @stream_socket_client(($sec === "ssl" ? "ssl://" : "tcp://")."$host:$port", $no, $err, 10, STREAM_CLIENT_CONNECT, $ctx);
            if (!$link) { $this->error = "Couldn't connect to $host:$port ($err)".($verify && $sec === "ssl" ? ". If this is a certificate problem, untick \"Verify the server certificate\"" : "")."."; return false; }
            stream_set_timeout($link, 10);
            try {
                $this->expect($link, null, [220]);
                $ehlo = "EHLO ".preg_replace("/[^A-Za-z0-9.\-]/", "", $_SERVER["HTTP_HOST"] ?? "localhost");
                $this->expect($link, $ehlo, [250]);
                if ($sec === "tls") {
                    $this->expect($link, "STARTTLS", [220]);
                    if (!stream_socket_enable_crypto($link, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new \RuntimeException("The TLS handshake failed".($verify ? " (PHP may lack a CA bundle: untick \"Verify the server certificate\" in the mail settings, or set openssl.cafile in php.ini)" : "").".");
                    $this->expect($link, $ehlo, [250]);
                }
                if ($this->cfg["mail_username"] !== "") {
                    $this->expect($link, "AUTH LOGIN", [334]);
                    $this->expect($link, base64_encode($this->cfg["mail_username"]), [334]);
                    $this->expect($link, base64_encode($this->cfg["mail_password"]), [235]);
                }
                $this->expect($link, "MAIL FROM:<$from>", [250]);
                $this->expect($link, "RCPT TO:<$to>", [250, 251]);
                $this->expect($link, "DATA", [354]);
                $head = "Date: ".date("r")."\r\nFrom: =?UTF-8?B?".base64_encode($name)."?= <$from>\r\nTo: <$to>\r\nSubject: =?UTF-8?B?".base64_encode($subject)."?=\r\n".
                        "Message-ID: <".bin2hex(random_bytes(8))."@".(explode("@", $from)[1] ?? "localhost").">\r\nMIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n";
                $body = chunk_split(base64_encode($html), 76, "\r\n");
                fwrite($link, $head.$body."\r\n.\r\n");
                $this->expect($link, null, [250]);
                @fwrite($link, "QUIT\r\n");
            } catch (\RuntimeException $e) {
                $this->error = $e->getMessage(); fclose($link); return false;
            }
            fclose($link);
            return true;
        }

        /* Creates the activation code of a new account and mails the link. Returns false (with $error set) when the mail didn't go out. */
        public function activation(string $username, string $email, string $site): bool {
            $code = bin2hex(random_bytes(16));
            $this->api->db("DELETE FROM activations WHERE username = :u", false, ["u" => $username]);
            $this->api->db("INSERT INTO activations (username, secret) VALUES (:u, :c)", false, ["u" => $username, "c" => $code]);
            $url = "$site/activate?code=$code";
            $sent = $this->send($email, "Activate your VidLii account", "Welcome to VidLii, ".htmlspecialchars($username)."!<br><br>Click the link below to activate your account:<br><br><strong><a href=\"$url\">ACTIVATE</a></strong><br><br>If you didn't create this account, you can ignore this e-mail.");
            if (!$sent) error_log("VidLii activation for $username: $url (mail not sent: ".$this->error.")");
            if (!$sent) $this->api->db("DELETE FROM activations WHERE username = :u", false, ["u" => $username]);
            return $sent;
        }

        private function expect($link, ?string $line, array $ok): string {
            if ($line !== null) fwrite($link, $line."\r\n");
            $reply = "";
            while (($l = fgets($link, 1024)) !== false) { $reply .= $l; if (strlen($l) < 4 || $l[3] === " ") break; }
            if (!in_array((int)substr($reply, 0, 3), $ok, true)) throw new \RuntimeException("The mail server answered: ".trim($reply ?: "nothing"));
            return $reply;
        }
    }
?>
