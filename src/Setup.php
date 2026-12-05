<?php
    /**
     * VidLii Instance Setup Routine
     */

    namespace VidLii;

    class Setup extends VidLii {
        public function process(array $data = []) {
            header("Content-Type: text/json");
            try {
                if(isset($data["step"]) && (int)$data["step"] > 0) {
                    $step = (int)$data["step"];
                    switch($step) {
                        case 1: {
                            $type = strtolower($data["type"] ?? "mysql");
                            $host = $data["host"] ?? ""; $username = $data["username"] ?? ""; $password = $data["password"] ?? ""; $db = $data["name"] ?? "";
                            if(!in_array($type, ["mysql", "postgres", "sqlite"])) {
                                throw new \Exception("Unsupported database type");
                            }
                            if($type == "sqlite") {
                                if($host == "") throw new \Exception("Specify the path to your database file");
                            } else if($host == "" || $username == "" || $db == "") {
                                throw new \Exception("Correctly fill your DB host, username and name");
                            }

                            if($type == "sqlite") {
                                // Relative paths are placed in the project's root
                                $file = (preg_match('~^([a-z]:)?[\\/]~i', $host)) ? $host : $_SERVER["DOCUMENT_ROOT"]."/".$host;
                                $node = "sqlite:///".$file;
                            } else {
                                $node = $type."://".$username.($password != "" ? ":".urlencode($password) : "")."@".$host;
                            }

                            // Test the connection
                            try {
                                $connectionParams = $this->dsn()->parse($node);
                                if($type == "sqlite") {
                                    // Start with a clean file, so it's like re-creating the database
                                    if(file_exists($file)) unlink($file);
                                    $conn = \Doctrine\DBAL\DriverManager::getConnection($connectionParams);
                                    $conn->executeQuery("SELECT 1");
                                } else {
                                    if($type == "postgres") {
                                        // PostgreSQL uses the database which already exists, nothing is dropped or created
                                        $node .= "/".$db."?charset=utf8";
                                        $conn = \Doctrine\DBAL\DriverManager::getConnection($this->dsn()->parse($node));
                                        $conn->executeQuery("SELECT 1");
                                    } else {
                                        $conn = \Doctrine\DBAL\DriverManager::getConnection($connectionParams);

                                        // Initialize schema manager and create DB, if exists, delete and make new one
                                        $schemaManager = $conn->createSchemaManager();
                                        $existingDatabases = array_map(function($e) { return strtolower($e); }, $schemaManager->listDatabases());
                                        if(in_array(strtolower($db), $existingDatabases)) {
                                            $schemaManager->dropDatabase($db);
                                        }
                                        $schemaManager->createDatabase($db);
                                        $node .= "/".$db."?charset=utf8mb4";
                                    }
                                }

                                // Make a cookie with Step 1 details
                                setcookie("s1-data", $this->encrypt($node), [
                                    "expires" => time() + (86400 * 30),
                                    "path" => "/setup",
                                    "samesite" => "Strict",
                                    "secure" => false,
                                    "httponly" => false
                                ]);
                                $conn->close();
                                $data = ["status" => 1, "step" => 2];
                            } catch (\Exception $e) {
                                $data = ["status" => -1, "message" => (str_contains($e->getMessage(), ":") ? end(explode(": ", $e->getMessage())) : $e->getMessage())];
                            }
                            break;
                        }
                        case 2: {
                            $node = $this->decrypt($_COOKIE["s1-data"] ?? "");
                            if($node != "") {
                                try {
                                    $conn = \Doctrine\DBAL\DriverManager::getConnection($this->dsn()->parse($node));

                                    $envFile = $_SERVER["DOCUMENT_ROOT"]."/.env";
                                    if(file_exists($envFile)) throw new \Exception("Cannot modify existing env-file");

                                    // User-specified settings
                                    $title = $data["title"] ?? ""; $slogan = $data["slogan"] ?? "";
                                    // Sign in and sign up escape these the same way, so they have to match here too
                                    $admin_username = htmlspecialchars($data["adminuser"] ?? ""); $admin_email = htmlspecialchars($data["adminemail"] ?? ""); $admin_password = htmlspecialchars($data["adminpass"] ?? "");
                                    if(($data["adminpass"] ?? "") === "" || ($data["adminpass"] ?? "") !== ($data["adminpass2"] ?? "")) {
                                        throw new \Exception("Passwords do not match");
                                    }

                                    // Building the entire schema using the Migrator
                                    ob_start();
                                    try {
                                        (new \VidLii\CLI\Migrate(dirname(__DIR__)))->install($conn);
                                    } finally {
                                        ob_end_clean();
                                    }

                                    // host, db, username and password for the legacy code come from the same DSN
                                    $params = $this->dsn()->parse($node);
                                    $file = fopen($envFile, "w");
                                    fwrite($file, "database = \"".$node."\"\n");
                                    fwrite($file, "host = \"".($params["host"] ?? "")."\"\n");
                                    fwrite($file, "db = \"".($params["dbname"] ?? "")."\"\n");
                                    fwrite($file, "username = \"".($params["user"] ?? "")."\"\n");
                                    if(($params["password"] ?? "") != "")
                                        fwrite($file, "password = \"".$params["password"]."\"\n");
                                    fclose($file);

                                    // And apply them
                                    // Same clock as the rest of the app will use for this database
                                    if(!($conn->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\AbstractMySQLPlatform)) date_default_timezone_set("UTC");

                                    // DBAL doesn't quote column names itself, and "1st_latest_ip" isn't valid unquoted outside of MySQL
                                    $insert = function(string $table, array $values) use ($conn) {
                                        $conn->insert($table, array_combine(array_map(fn($column) => $conn->quoteSingleIdentifier($column), array_keys($values)), $values));
                                    };
                                    $insert("options", ["option_name" => "title", "value" => $title]);
                                    $insert("options", ["option_name" => "slogan", "value" => $slogan]);
                                    $insert("users", [
                                        "username" => $admin_username, "displayname" => $admin_username, "email" => $admin_email,
                                        "password" => password_hash($admin_password, PASSWORD_BCRYPT),
                                        "reg_date" => date("Y-m-d H:i:s"), "last_login" => date("Y-m-d H:i:s"),
                                        "birthday" => "1910-01-01", "1st_latest_ip" => "127.0.0.1", "country" => "US",
                                        "partner" => 1, "is_admin" => 1, "is_mod" => 1
                                    ]);

                                    $conn->close();
                                    $data = ["status" => 1, "step" => 3];
                                } catch (\Exception $e) {
                                    $data = ["status" => -1, "message" => (str_contains($e->getMessage(), ":") ? end(explode(": ", $e->getMessage())) : $e->getMessage())];
                                }
                            } else $data = ["status" => -1, "message" => "Incorrect connection credentials"];
                            break;
                        }
                        default: $data = ["status" => -1, "message" => "Forbidden"];
                    }
                } else $data = ["status" => -1, "message" => "Forbidden"];
            } catch(\Exception $e) {
                $data = ["status" => -1, "message" => $e->getMessage()];
            }
            echo json_encode($data);
        }
        // Same DSN schemes as in API::connection()
        private function dsn(): \Doctrine\DBAL\Tools\DsnParser {
            return new \Doctrine\DBAL\Tools\DsnParser(["mysql" => "mysqli", "postgres" => "pdo_pgsql", "sqlite" => "pdo_sqlite"]);
        }
        public function show() {
            $this->template("setup.html");
        }
    }
?>