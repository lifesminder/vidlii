<?php
    /**
     * VidLii CLI
     * (c) LifesMinder
     *
     * Migration manager
     */

    namespace VidLii\CLI;

    class Migrate extends \VidLii\CLI {
        private $dir, $conn;

        public function __construct(string $path, array $args = [], $api = null) {
            $this->path = $path;
            $this->args = $args;
            $this->api = $api;
            $this->dir = "$path/migrations";
        }

        public function run() {
            $action = strtolower($this->args[0] ?? "up");

            // This one doesn't need a database
            if($action == "create") {
                return $this->create($this->args[1] ?? "");
            }

            $this->conn = $this->api->connection();
            if(is_array($this->conn)) {
                echo "VL Migrator: ".$this->conn["message"]."\n";
                return;
            }

            try {
                $this->prepare();
                switch($action) {
                    case "up": $this->up((int)($this->args[1] ?? 0)); break;
                    case "schema": $this->sync(false); break;
                    case "status": $this->status(); break;
                    case "baseline": $this->baseline(); break;
                    default: echo "Usage: migrate [up [count] | schema | status | baseline | create <name>]\n";
                }
            } catch(\Throwable $e) {
                echo "\nError: ".$e->getMessage()."\n";
            }
        }

        // Fresh install (used by Setup): builds the schema, existing migration files are already covered by it
        public function install(\Doctrine\DBAL\Connection $conn) {
            $this->conn = $conn;
            $this->prepare();
            $this->sync();
            $this->seed();
            $this->baseline();
        }

        // Creates the table which remembers what has been applied
        private function prepare() {
            $manager = $this->conn->createSchemaManager();
            if(!$manager->tablesExist(["migrations"])) {
                $table = \Doctrine\DBAL\Schema\Table::editor()
                    ->setUnquotedName("migrations")
                    ->setColumns(
                        \Doctrine\DBAL\Schema\Column::editor()->setUnquotedName("name")->setTypeName(\Doctrine\DBAL\Types\Types::STRING)->setLength(190)->create(),
                        \Doctrine\DBAL\Schema\Column::editor()->setUnquotedName("applied_on")->setTypeName(\Doctrine\DBAL\Types\Types::DATETIME_IMMUTABLE)->create()
                    )
                    ->setPrimaryKeyConstraint(\Doctrine\DBAL\Schema\PrimaryKeyConstraint::editor()->setUnquotedColumnNames("name")->create())
                    ->create();
                $manager->createTable($table);
            }
        }

        private function files(): array {
            $files = is_dir($this->dir) ? glob("$this->dir/*.sql") : [];
            $files = array_map("basename", $files ?: []);
            sort($files);
            return $files;
        }

        private function applied(): array {
            return $this->conn->fetchFirstColumn("SELECT name FROM migrations ORDER BY name");
        }

        private function pending(): array {
            return array_values(array_diff($this->files(), $this->applied()));
        }

        private function record(string $name) {
            $this->conn->insert("migrations", ["name" => $name, "applied_on" => date("Y-m-d H:i:s")]);
        }

        // Brings the tables up to date with \VidLii\Schema. Nothing is ever dropped, extra tables, columns and indexes stay.
        private function plan(): array {
            $manager = $this->conn->createSchemaManager();
            $live = $manager->introspectSchema();
            $tables = [];
            $known = [];

            $mysql = $this->conn->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
            foreach(\VidLii\Schema::build($mysql, $this->conn->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\SQLitePlatform)->getTables() as $table) {
                $name = strtolower($table->getObjectName()->getUnqualifiedName()->getValue());
                $known[$name] = true;
                if($live->hasTable($name)) {
                    $existing = $live->getTable($name);
                    $editor = $table->edit();
                    foreach($existing->getColumns() as $column) {
                        if(!$table->hasColumn($column->getObjectName()->getIdentifier()->getValue())) $editor->addColumn($column);
                    }
                    foreach($existing->getIndexes() as $index) {
                        $indexName = $index->getObjectName()->getIdentifier()->getValue();
                        if(strtolower($indexName) != "primary" && !$table->hasIndex($indexName)) $editor->addIndex($index);
                    }
                    $table = $editor->create();
                }
                $tables[] = $table;
            }
            foreach($live->getTables() as $table) {
                if(!isset($known[strtolower($table->getObjectName()->getUnqualifiedName()->getValue())])) $tables[] = $table;
            }

            $diff = $manager->createComparator((new \Doctrine\DBAL\Schema\ComparatorConfig())->withReportModifiedIndexes(false))->compareSchemas($live, new \Doctrine\DBAL\Schema\Schema($tables));
            return $this->conn->getDatabasePlatform()->getAlterSchemaSQL($diff);
        }

        private function sync(bool $apply = true) {
            $statements = $this->plan();
            if(count($statements) == 0) {
                echo "Schema is up to date.\n";
                return;
            }

            // Outside of MySQL, columns starting with a digit (1st_latest_ip, 1_star...) have to be quoted. Also there schema changes are transactional,
            // so a failure doesn't leave half rebuilt tables behind.
            $mysql = $this->conn->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
            if(!$mysql) $statements = array_map([$this, "quoteDigits"], $statements);
            $transaction = $apply && !$mysql;

            if($transaction) $this->conn->beginTransaction();
            try {
                foreach($statements as $statement) {
                    if($apply) {
                        echo "[schema] ".substr($statement, 0, 90).(strlen($statement) > 90 ? "..." : "")."\n";
                        $this->conn->executeStatement($statement);
                    } else {
                        echo $statement.";\n";
                    }
                }
                if($transaction) $this->conn->commit();
            } catch(\Throwable $e) {
                if($transaction) $this->conn->rollBack();
                throw $e;
            }
        }

        // Quotes identifiers which start with a digit, leaving string literals alone
        private function quoteDigits(string $statement): string {
            $parts = preg_split("/('(?:[^']|'')*')/", $statement, -1, PREG_SPLIT_DELIM_CAPTURE);
            foreach($parts as $i => $part) {
                if($i % 2 == 0) $parts[$i] = preg_replace('/(?<![\w".])(\d+(?!x[0-9a-f]+\b)[a-z_]\w*)\b/i', '"$1"', $part);
            }
            return implode("", $parts);
        }

        // Puts the default rows (\VidLii\Schema::DEFAULTS) into tables which are still empty
        private function seed() {
            foreach(\VidLii\Schema::DEFAULTS as $table => $rows) {
                if((int)$this->conn->fetchOne("SELECT COUNT(*) FROM ".$this->conn->quoteSingleIdentifier($table)) > 0) continue;
                foreach($rows as $row) {
                    $row += ["visible" => 1, "published" => date("Y-m-d H:i:s"), "modified" => date("Y-m-d H:i:s")];
                    $this->conn->insert($table, array_combine(array_map(fn($column) => $this->conn->quoteSingleIdentifier($column), array_keys($row)), $row));
                }
                echo "[seed] $table: ".count($rows)." default row(s)\n";
            }
        }

        private function up(int $limit = 0) {
            $this->sync();
            $this->seed();
            $pending = $this->pending();
            if($limit > 0) $pending = array_slice($pending, 0, $limit);
            if(count($pending) == 0) {
                echo "Nothing to migrate.\n";
                return;
            }

            foreach($pending as $name) {
                echo "[$name] Migrating...";
                foreach($this->statements(file_get_contents("$this->dir/$name")) as $statement) {
                    $this->conn->executeStatement($statement);
                }
                $this->record($name);
                echo " done\n";
            }
        }

        private function status() {
            echo "Schema: ".count($this->plan())." statements to apply\n";
            $applied = $this->applied();
            $files = $this->files();
            if(count($files) == 0) {
                echo "No migrations found in $this->dir\n";
                return;
            }
            foreach($files as $name) {
                echo (in_array($name, $applied) ? "[x] " : "[ ] ").$name."\n";
            }
            echo count($this->pending())." pending\n";
        }

        // Marks everything as applied without running it (for databases made from schema.sql)
        private function baseline() {
            $pending = $this->pending();
            foreach($pending as $name) {
                $this->record($name);
                echo "[$name] Marked as applied\n";
            }
            if(count($pending) == 0) echo "Nothing to baseline.\n";
        }

        private function create(string $name) {
            $name = strtolower(trim(preg_replace('/[^a-z0-9]+/i', "_", $name), "_"));
            if($name == "") {
                echo "Usage: migrate create <name>\n";
                return;
            }
            if(!is_dir($this->dir)) mkdir($this->dir, 0775, true);
            $file = date("YmdHis")."_$name.sql";
            file_put_contents("$this->dir/$file", "-- $name\n\n");
            echo "Created migrations/$file\n";
        }

        // Splits SQL into statements, ignoring semicolons in quotes and "--" comments
        private function statements(string $sql): array {
            $statements = [];
            $current = "";
            $quote = null;
            $length = strlen($sql);

            for($i = 0; $i < $length; $i++) {
                $char = $sql[$i];
                $next = $sql[$i + 1] ?? "";

                if($quote !== null) {
                    $current .= $char;
                    if($char == "\\" && $quote != "`") {
                        $current .= $next;
                        $i++;
                    } else if($char == $quote) {
                        $quote = null;
                    }
                    continue;
                }

                if($char == "'" || $char == '"' || $char == "`") {
                    $quote = $char;
                } else if($char == "-" && $next == "-") {
                    while($i < $length && $sql[$i] != "\n") $i++;
                    continue;
                } else if($char == ";") {
                    if(trim($current) != "") $statements[] = trim($current);
                    $current = "";
                    continue;
                }
                $current .= $char;
            }
            if(trim($current) != "") $statements[] = trim($current);

            return $statements;
        }
    }
?>
