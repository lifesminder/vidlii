<?php
    namespace VidLii\Modules;

    /* Testlii: switches for experiments that are kept in cookies. Returns [template, args]. */
    class Testlii {
        private const EXPERIMENTS = ["h" => ["hd", "Compact Header", false], "s" => ["s", "Social Homepage", true]];

        private $api, $user;

        function __construct() {
            $this->api = new \VidLii\API();
            $this->user = $this->api->session()["user"];
        }

        /** $get["t"] picks an experiment to switch on or off; $cookie holds the current switches */
        public function show(array $get = [], array $cookie = []): array {
            $signedIn = ($this->user["id"] ?? -1) > 0;
            $message = "";
            $key = (string)($get["t"] ?? "");
            if (isset(self::EXPERIMENTS[$key]) && (!self::EXPERIMENTS[$key][2] || $signedIn)) {
                [$name, $title] = self::EXPERIMENTS[$key];
                $on = !isset($cookie[$name]);
                if ($on) { setcookie($name, "1", time() + 60 * 60 * 24 * 128, "/"); $cookie[$name] = "1"; }
                else { setcookie($name, "", time() - 3600, "/"); unset($cookie[$name]); }
                $message = $on ? "You're now part of the '$title' experiment!" : "You're no longer part of this TestLii experiment!";
            }
            return ["nouveau/testlii.html", ["signed_in" => $signedIn, "compact" => isset($cookie["hd"]), "social" => isset($cookie["s"]), "message" => $message, "messageColor" => "green"]];
        }
    }
