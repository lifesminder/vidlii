<?php
    /**
     * VidLii
     * (c) LifesMinder
     * 
     * Command Prompt
     */

    namespace VidLii;

    class CLI {
        protected $path, $args, $api;

        function __construct(string $path, array $args = []) {
            $this->path = $path;
            $this->args = $args;
            $this->api = new \VidLii\API($path);

            if (count($this->args) <= 1) {
                $this->shell();
            } else {
                $this->execute(array_slice($this->args, 1));
            }
        }

        public function shell() {
            while (true) {
                echo "VL > ";
                $line = fgets(STDIN);
                if($line === false) break;
                $line = trim($line);
                if($line === "exit" || $line === "quit") break;
                if($line === "") continue;
                $this->execute(array_filter(str_getcsv($line, " ", '"', ""), "strlen"));
            }
        }

        public function execute(array $parts) {
            $parts = array_values($parts);
            $command = strtolower(array_shift($parts) ?? "");

            switch($command) {
                case "help":
                    echo "Commands: help, version, echo <text>, exit\n";
                    break;
                case "version":
                    echo "VidLii Console v1.0\n";
                    break;
                case "echo":
                    echo implode(" ", $parts) . "\n";
                    break;
                default: {
                    $class = __NAMESPACE__ . "\\CLI\\" . ucfirst($command);

                    if(preg_match('/^[a-z][a-z0-9_]*$/', $command) && class_exists($class) && method_exists($class, "run")) {
                        (new $class($this->path, $parts, $this->api))->run();
                    } else {
                        echo "Unknown command: $command (type 'help')\n";
                    }

                    break;
                }
            }
        }
    }
?>