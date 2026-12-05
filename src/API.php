<?php
    namespace VidLii;

    class API extends VidLii {
        protected $env, $dir;
        private \Doctrine\DBAL\Connection|null $conn;

        function __construct($path = __dir__, $config = ".env") {
            $this->dir = $path;
            $this->path = "$path/$config";
            $this->conn = null;

            if(file_exists($this->path)) {
                try {
                    $this->env = \Dotenv\Dotenv::createImmutable($path);
                    $this->env->load();
                } catch(\Exception $e) {
                    echo "Configuration not found (must be <code>.env</code>)";
                    exit(1);
                }
            } else {
                echo "";
            }
        }

        // Last generated id; SQLite/PostgreSQL throw when the statement generated none (DELETE, UPDATE)
        private function lastId() {
            try { return $this->conn->lastInsertId(); } catch(\Exception $e) { return 0; }
        }

        // Returns the active DBAL connection (or an error message if DSN is missing)
        public function connection(): \Doctrine\DBAL\Connection|array {
            if($this->conn == null || !$this->conn->isConnected()) {
                $database = (isset($_ENV["database"]) && trim($_ENV["database"]) != "") ? trim($_ENV["database"]) : null;
                if($database == null) {
                    return ["status" => -1, "message" => "Connection node DSN is missing"];
                }
                $dsnParser = new \Doctrine\DBAL\Tools\DsnParser(["mysql" => "mysqli", "postgres" => "pdo_pgsql", "sqlite" => "pdo_sqlite"]);
                $params = $dsnParser->parse($database);
                // Connection persistency
                $params["persistent"] = true;
                if($params["driver"] != "pdo_sqlite") $params["memory"] = true;
                $this->conn = \Doctrine\DBAL\DriverManager::getConnection($params);
                // Elsewhere than MySQL, NOW() and column defaults are UTC. PHP has to use the same clock, or times written by it
                // (and read back as "x minutes ago") would be shifted by the timezone.
                if($params["driver"] == "pdo_sqlite" || $params["driver"] == "pdo_pgsql") date_default_timezone_set("UTC");
            }
            return $this->conn;
        }

        // Rewrites MySQL flavoured SQL, which this codebase is written in, for SQLite and PostgreSQL ($platform).
        // MySQL queries pass through untouched.
        public static function dialect(string $sql, string $platform): string {
            if($platform != "sqlite" && $platform != "postgres") return $sql;
            $sqlite = $platform == "sqlite";

            // Protect string literals first ("text" is a string in MySQL, `name` is an identifier)
            $strings = [];
            $code = "";
            $length = strlen($sql);
            for($i = 0; $i < $length; $i++) {
                $char = $sql[$i];
                if($char == "'" || $char == '"') {
                    $text = "";
                    for($i++; $i < $length; $i++) {
                        if($sql[$i] == "\\" && $i + 1 < $length) {
                            $text .= $sql[$i + 1];
                            $i++;
                        } else if($sql[$i] == $char) {
                            if(($sql[$i + 1] ?? "") == $char) {
                                $text .= $char;
                                $i++;
                            } else break;
                        } else $text .= $sql[$i];
                    }
                    $strings[] = "'".str_replace("'", "''", $text)."'";
                    $code .= "\x01".(count($strings) - 1)."\x02";
                } else if($char == "`") {
                    $end = strpos($sql, "`", $i + 1);
                    if($end === false) $end = $length;
                    $code .= '"'.substr($sql, $i + 1, $end - $i - 1).'"';
                    $i = $end;
                } else $code .= $char;
            }

            // Identifiers starting with a digit
            $code = preg_replace('/(?<![\w"])([12](?:st|nd)_latest_ip)\b/i', '"$1"', $code);

            // Simple functions
            $code = preg_replace('/\bNOW\s*\(\s*\)/i', $sqlite ? "CURRENT_TIMESTAMP" : "NOW()", $code);
            $code = preg_replace('/\b(?:CURDATE|CURRENT_DATE)\s*\(\s*\)/i', $sqlite ? "date('now')" : "CURRENT_DATE", $code);
            $code = preg_replace('/\bRAND\s*\(\s*\)/i', "random()", $code);
            $code = preg_replace('/\bIFNULL\s*\(/i', "COALESCE(", $code);

            // Functions with arguments
            $code = self::rewrite($code, "CONCAT", fn($a) => $sqlite ? "(".implode(" || ", array_map(fn($x) => "($x)", $a)).")" : "CONCAT(".implode(", ", $a).")");
            $code = self::rewrite($code, "IF", fn($a) => count($a) == 3 ? "(CASE WHEN $a[0] THEN $a[1] ELSE $a[2] END)" : null);
            foreach(["DATE_SUB" => "-", "DATE_ADD" => "+", "SUBDATE" => "-", "ADDDATE" => "+"] as $function => $sign) {
                $code = self::rewrite($code, $function, function($a) use ($sign, $sqlite) {
                    if(count($a) != 2) return null;
                    if(preg_match('/^INTERVAL\s+(.+?)\s+(SECOND|MINUTE|HOUR|DAY|WEEK|MONTH|YEAR)S?$/is', $a[1], $m)) {
                        [$amount, $unit] = [$m[1], strtoupper($m[2])];
                    } else {
                        [$amount, $unit] = [$a[1], "DAY"]; // SUBDATE(date, days)
                    }
                    if($sqlite) {
                        if($unit == "WEEK") { $amount = "($amount) * 7"; $unit = "DAY"; }
                        return "datetime($a[0], '$sign' || ($amount) || ' ".strtolower($unit)."s')";
                    }
                    return "($a[0] ".($sign == "-" ? "-" : "+")." ($amount) * INTERVAL '1 ".strtolower($unit)."')";
                });
            }
            if($sqlite) {
                $code = self::rewrite($code, "YEARWEEK", fn($a) => "CAST(strftime('%Y%W', $a[0]) AS INTEGER)");
                $code = self::rewrite($code, "YEAR", fn($a) => "CAST(strftime('%Y', $a[0]) AS INTEGER)");
                $code = self::rewrite($code, "MONTH", fn($a) => "CAST(strftime('%m', $a[0]) AS INTEGER)");
                $code = self::rewrite($code, "DAY", fn($a) => "CAST(strftime('%d', $a[0]) AS INTEGER)");
            } else {
                $code = self::rewrite($code, "YEARWEEK", fn($a) => "(EXTRACT(ISOYEAR FROM $a[0]) * 100 + EXTRACT(WEEK FROM $a[0]))");
                $code = self::rewrite($code, "YEAR", fn($a) => "EXTRACT(YEAR FROM $a[0])");
                $code = self::rewrite($code, "MONTH", fn($a) => "EXTRACT(MONTH FROM $a[0])");
                $code = self::rewrite($code, "DAY", fn($a) => "EXTRACT(DAY FROM $a[0])");
            }

            // FULLTEXT: MATCH(a, b) AGAINST (text) becomes a plain search by the first word group
            $code = preg_replace_callback('/\bMATCH\s*\(([^)]*)\)\s*AGAINST\s*\(\s*([^\s)]+)[^)]*\)/i', function($m) use ($sqlite) {
                $parts = [];
                foreach(explode(",", $m[1]) as $column) {
                    $parts[] = trim($column)." ".($sqlite ? "LIKE" : "ILIKE")." ('%' || ".$m[2]." || '%')";
                }
                return "(".implode(" OR ", $parts).")";
            }, $code);

            // LIMIT offset, count
            $code = preg_replace('/\bLIMIT\s+([\w:]+)\s*,\s*([\w:]+)/i', "LIMIT $2 OFFSET $1", $code);
            // DELETE/UPDATE ... LIMIT n isn't there
            if(preg_match('/^\s*(DELETE|UPDATE)\b/i', $code)) {
                $code = preg_replace('/\s+LIMIT\s+\d+\s*$/i', "", $code);
            }

            // INSERT variations
            if(preg_match('/^\s*INSERT\b/i', $code)) {
                $code = self::insert($code, $sqlite);
            }

            return preg_replace_callback('/\x01(\d+)\x02/', fn($m) => $strings[(int)$m[1]], $code);
        }

        // Replaces FUNCTION(a, b, ...) calls, including nested ones, with whatever $callback returns (null leaves it as it is)
        private static function rewrite(string $code, string $function, callable $callback): string {
            $offset = 0;
            while(preg_match('/(?<![\w.])'.$function.'\s*\(/i', $code, $m, PREG_OFFSET_CAPTURE, $offset)) {
                $start = $m[0][1];
                $open = $start + strlen($m[0][0]) - 1;
                $arguments = []; $current = ""; $depth = 0; $end = null;
                for($i = $open + 1, $length = strlen($code); $i < $length; $i++) {
                    $char = $code[$i];
                    if($char == "(") $depth++;
                    else if($char == ")") {
                        if($depth == 0) { $end = $i; break; }
                        $depth--;
                    } else if($char == "," && $depth == 0) {
                        $arguments[] = trim($current);
                        $current = "";
                        continue;
                    }
                    $current .= $char;
                }
                if($end === null) break;
                $arguments[] = trim($current);
                // Arguments may have their own calls
                $arguments = array_map(fn($a) => self::rewrite($a, $function, $callback), $arguments);
                $replacement = $callback($arguments);
                if($replacement === null) {
                    $offset = $open + 1;
                    continue;
                }
                $code = substr($code, 0, $start).$replacement.substr($code, $end + 1);
                $offset = $start + strlen($replacement);
            }
            return $code;
        }

        // INSERT IGNORE, INSERT ... SET and ON DUPLICATE KEY UPDATE
        private static function insert(string $code, bool $sqlite): string {
            $ignore = (bool)preg_match('/^\s*INSERT\s+IGNORE\b/i', $code);
            $code = preg_replace('/^(\s*INSERT)\s+IGNORE\b/i', '$1', $code);

            // INSERT INTO table SET a = 1, b = 2
            if(preg_match('/^(\s*INSERT\s+INTO\s+\S+)\s+SET\s+(.+?)(\s+ON\s+DUPLICATE\s+KEY\s+UPDATE\s+.+)?$/is', $code, $m)) {
                $columns = []; $values = [];
                foreach(self::split($m[2]) as $assignment) {
                    [$column, $value] = array_pad(explode("=", $assignment, 2), 2, "");
                    $columns[] = trim($column);
                    $values[] = trim($value);
                }
                $code = $m[1]." (".implode(", ", $columns).") VALUES (".implode(", ", $values).")".($m[3] ?? "");
            }

            $table = preg_match('/^\s*INSERT\s+INTO\s+"?(\w+)"?/i', $code, $t) ? strtolower($t[1]) : "";
            $target = $table != "" ? \VidLii\Schema::conflictTarget($table) : [];
            $conflict = count($target) > 0 ? "(".implode(", ", array_map(fn($c) => '"'.$c.'"', $target)).")" : "";

            if(preg_match('/\s+ON\s+DUPLICATE\s+KEY\s+UPDATE\s+(.+)$/is', $code, $m)) {
                $assignments = preg_replace('/\bVALUES\s*\(\s*"?(\w+)"?\s*\)/i', 'excluded."$1"', $m[1]);
                $code = substr($code, 0, strlen($code) - strlen($m[0]));
                $code .= $conflict != "" ? " ON CONFLICT $conflict DO UPDATE SET $assignments" : "";
            } else if($ignore) {
                $code .= " ON CONFLICT DO NOTHING";
            }
            return $code;
        }

        // Splits by commas which aren't inside of brackets
        private static function split(string $text): array {
            $parts = []; $current = ""; $depth = 0;
            for($i = 0, $length = strlen($text); $i < $length; $i++) {
                $char = $text[$i];
                if($char == "(") $depth++;
                if($char == ")") $depth--;
                if($char == "," && $depth == 0) {
                    $parts[] = $current;
                    $current = "";
                    continue;
                }
                $current .= $char;
            }
            $parts[] = $current;
            return $parts;
        }

        /* One value of the settings table (the same rows the templates see as config.NAME); $default when the row doesn't exist */
        public function config(string $name, string $default = ""): string {
            $row = $this->db("SELECT value FROM settings WHERE name = :n", false, ["n" => $name]);
            return ($row["count"] ?? 0) == 1 ? (string)$row["data"]["value"] : $default;
        }

        /* ---- user_handles: alias_type -1 = former display name, 1 = /c/alias, 2 = @alias ---- */
        const ALIAS_OLD = -1, ALIAS_CHANNEL = 1, ALIAS_HANDLE = 2;

        /* partners, moderators and administrators */
        public function ranked(array $user): bool {
            return !empty($user["partner"]) || !empty($user["is_mod"]) || !empty($user["is_admin"]);
        }

        /* the user an alias of that type belongs to (id, username, displayname, rank and mention columns), or null */
        public function aliasOwner(string $alias, int $type): ?array {
            $found = $this->db("SELECT users.id, users.username, users.displayname, users.partner, users.is_mod, users.is_admin, users.can_mention FROM user_handles INNER JOIN users ON users.id = user_handles.user_id WHERE user_handles.alias = :a AND user_handles.alias_type = :t LIMIT 1", false, ["a" => $alias, "t" => $type]);
            return (($found["count"] ?? 0) == 1) ? $found["data"] : null;
        }

        /* Handle management of one user (partners, moderators, administrators). Each returns ["ok" => bool, "message" => text, ...]. $type 1 = /c/alias, 2 = @alias */
        public function handleAdd(array $user, int $type, string $alias): array {
            $id = (int)$user["id"]; $alias = trim($alias);
            if (!$this->ranked($user)) return ["ok" => false, "message" => "Only partners, moderators and administrators can have handles."];
            if (!in_array($type, [1, 2], true) || !preg_match("/^[\\p{L}\\p{N}_\\-.]{3,30}$/u", $alias)) return ["ok" => false, "message" => "A handle has 3 to 30 letters (any language), digits, dots, dashes or underscores."];
            if ((int)($this->db("SELECT count(*) AS c FROM user_handles WHERE user_id = :id AND alias_type > 0", false, ["id" => $id])["data"]["c"] ?? 0) >= 5) return ["ok" => false, "message" => "You can have up to 5 handles."];
            if (($this->db("SELECT user_id FROM user_handles WHERE alias = :a AND alias_type = :t", false, ["a" => $alias, "t" => $type])["count"] ?? 0) > 0) return ["ok" => false, "message" => "This handle is already taken!"];
            if ($type == 2 && ($this->db("SELECT id FROM users WHERE (displayname = :a OR username = :a) AND id <> :id", false, ["a" => $alias, "id" => $id])["count"] ?? 0) > 0) return ["ok" => false, "message" => "This handle is the name of another user!"];
            $this->db("INSERT INTO user_handles (alias, alias_type, user_id, featured) VALUES (:a, :t, :id, 0)", false, ["a" => $alias, "t" => $type, "id" => $id]);
            $label = ($type == 1 ? "/c/" : "@").$alias;
            return ["ok" => true, "message" => "$label has been added!", "data" => ["value" => "$type:$alias", "alias" => $alias, "alias_type" => $type, "label" => $type == 1 ? "/c/$alias" : "/@$alias", "name" => $label]];
        }

        public function handleRemove(array $user, int $type, string $alias): array {
            if ($type < 1) return ["ok" => false, "message" => "Invalid handle!"];
            $this->db("DELETE FROM user_handles WHERE user_id = :id AND alias = :a AND alias_type = :t", false, ["id" => (int)$user["id"], "a" => $alias, "t" => $type]);
            return ["ok" => true, "message" => "Handle removed!", "data" => ["value" => "$type:$alias"]];
        }

        /* the handle the channel is addressed by; type 0 = the display name */
        public function handleAddress(array $user, int $type, string $alias): array {
            $id = (int)$user["id"];
            if ($type > 0 && !$this->ranked($user)) return ["ok" => false, "message" => "Only partners, moderators and administrators can have handles."];
            $this->db("UPDATE user_handles SET featured = 0 WHERE user_id = :id", false, ["id" => $id]);
            if ($type > 0) $this->db("UPDATE user_handles SET featured = 1 WHERE user_id = :id AND alias = :a AND alias_type = :t", false, ["id" => $id, "a" => $alias, "t" => $type]);
            return ["ok" => true, "message" => $type > 0 ? "Your channel is now addressed by this handle." : "Your channel is addressed by your display name.", "data" => ["value" => "$type:$alias"]];
        }

        /* The address a channel is known by when its owner (partner, moderator or administrator) picked a handle: "/c/alias" or "/@alias", else null.
           $name is a username or display name; the table is read once per request. */
        private ?array $addresses = null;
        public function channelAddress(string $name): ?string {
            if ($this->addresses === null) {
                $this->addresses = [];
                $rows = $this->db("SELECT users.username, users.displayname, user_handles.alias, user_handles.alias_type FROM user_handles INNER JOIN users ON users.id = user_handles.user_id WHERE user_handles.featured = 1 AND user_handles.alias_type > 0 AND (users.partner = 1 OR users.is_mod = 1 OR users.is_admin = 1)", true);
                foreach (($rows["data"] ?? []) as $row) {
                    $address = ($row["alias_type"] == 1 ? "/c/" : "/@").rawurlencode($row["alias"]);
                    $this->addresses[mb_strtolower($row["username"])] = $address;
                    $this->addresses[mb_strtolower($row["displayname"])] = $address;
                }
            }
            return $this->addresses[mb_strtolower($name)] ?? null;
        }

        /* Rewrites links to /user/<name> in a rendered page so they lead to the channel's handle address instead */
        public function handleLinks(string $page): string {
            if (!str_contains($page, "/user/")) return $page;
            $this->channelAddress("");
            if (!$this->addresses) return $page;
            return preg_replace_callback('~(href=["\']|<uri>)((?:https?://[^/"\'<>\s]+)?)/user/([^/"\'<>?#\s]+)~i', function($m) {
                $address = $this->channelAddress(rawurldecode(html_entity_decode($m[3])));
                return $address === null ? $m[0] : $m[1].$m[2].$address;
            }, $page);
        }

        /* the current display name of a user who used $name before (null while $name is somebody's current name) */
        public function renamedTo(string $name): ?string {
            $now = $this->db("SELECT id FROM users WHERE username = :n OR displayname = :n LIMIT 1", false, ["n" => $name]);
            if (($now["count"] ?? 0) > 0) return null;
            $owner = $this->aliasOwner($name, self::ALIAS_OLD);
            return $owner ? $owner["displayname"] : null;
        }

        /* the username an @mention reaches: anybody by display name, partners/moderators/administrators also by their @handle */
        public function mentionTarget(string $name): ?string {
            $user = $this->db("SELECT username FROM users WHERE displayname = :n AND can_mention = 1 AND banned = 0 LIMIT 1", false, ["n" => $name]);
            if (($user["count"] ?? 0) == 1) return $user["data"]["username"];
            $owner = $this->aliasOwner($name, self::ALIAS_HANDLE);
            return ($owner && $this->ranked($owner) && !empty($owner["can_mention"])) ? $owner["username"] : null;
        }

        public function db(string $query, bool $alwaysKeyed = false, array $arguments = []): array {
			$data = [];
            $connection = $this->connection();
            if(is_array($connection)) return $connection;

            // The queries are in MySQL dialect, other databases need them translated
            $platform = $connection->getDatabasePlatform();
            $query = self::dialect($query, $platform instanceof \Doctrine\DBAL\Platforms\SQLitePlatform ? "sqlite" : ($platform instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform ? "postgres" : "mysql"));

			try {
                $isReadQuery = preg_match('/^\s*(SELECT|SHOW|DESCRIBE|PRAGMA)\b/i', $query);
				if($isReadQuery) {
                    $result = $this->conn->executeQuery($query, $arguments);
                    $rows = $result->fetchAllAssociative();
                    return [
                        "status" => 1,
                        "count" => count($rows),
                        "data" => $alwaysKeyed ? $rows : (count($rows) === 1 ? $rows[0] : $rows)
                    ];
                }

                // Write queries (INSERT / UPDATE / DELETE)
                $affected = $this->conn->executeStatement($query, $arguments);
                return [
                    "status" => 1,
                    "affected" => $affected,
                    "last" => $this->lastId()
                ];
			} catch(\Exception $e) {
                // Without this a failing query is only an empty result for the caller
                error_log("VidLii SQL error: ".$e->getMessage()." | ".preg_replace('/\s+/', ' ', substr($query, 0, 300)));
                $data = ["status" => -1, "message" => $e->getMessage()];
            }
			return $data;
        }

        function api_message($status, $message = null) {
            $data = [];
            $data["status"] = $status;
            if($message != null && $message != "") $data["message"] = $message;
            return $data;
        }

        function point($query, $method, $args = [], $files = []) {
            $points = explode("/", $query);
            $query = $points[0]; $class = __namespace__."\\API\\".ucfirst($query);
            $fx = ($method != "GET") ? strtolower($method)."_" : "";
            $fx .= (count($points) > 1) ? end($points) : "index";
            $headers = getallheaders();

            if(class_exists($class)) {
                if(method_exists($class, $fx)) {
                    $entry = new $class($_SERVER["DOCUMENT_ROOT"]);
                    $data = $entry->$fx($args, $files);
                } else $data = $this->api_message(-1, "Forbidden");
            } else $data = $this->api_message(-1, "Forbidden");

            header("Content-Type: application/json");
            header("Cache-Control: no-cache no-store");
            header("X-Content-Type-Options: nosniff");
            header("X-XSS-Protection: 1; mode=block");
            header("X-Frame-Options: Deny");
            echo json_encode($data);
        }

        public function seconds_to_time($Seconds) {
            $hours = floor($Seconds / 3600);
            $minutes = floor(($Seconds % 3600) / 60);
            $seconds = floor($Seconds % 60);
            if($seconds < 10) $seconds = "0$seconds";
            return ($hours > 0) ? "$hours:$minutes:$seconds" : "$minutes:$seconds";
        }

        function session($token = null, $action = null) {
            $cookie = ($token != null) ? $token : (isset($_COOKIE["session"]) && $_COOKIE["session"] != "" ? $_COOKIE["session"] : null);
            $session = $this->db("SELECT session, user, ip, remembered from sessions where session = '$cookie'");
            if($session["count"] == 1) {
                $session = $session["data"];
                $session["user"] = $this->db("SELECT id, username, displayname, is_admin, is_mod, partner, activated from users where id = ".$session["user"]);
                if($session["user"]["count"] == 1) $session["user"] = $session["user"]["data"];
            } else {
                $session = ["session" => -1, "user" => ["id" => -1, "username" => "Guest", "displayname" => "Guest"]];
            }

            if($action != null) {
                switch(strtolower($action)) {
                    case "logout": {
                        $id = $session["user"]["id"];
                        $logout = $this->db("DELETE from sessions where user = $id");
                        return $logout;
                    }
                    default: return $session;
                }
            } else {
                return $session;
            }
        }
    }
?>