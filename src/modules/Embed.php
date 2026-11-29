<?php
    namespace VidLii\Modules;

    /* The embeddable player (/embed?v=ID&a=1). Returns [template, args]. */
    class Embed {
        private $api;

        function __construct() {
            $this->api = new \VidLii\API();
        }

        /* $get holds v (video) and a (1 = autoplay); $cookie is read for the player type and its colors */
        public function show(array $get, array $cookie): array {
            $player = isset($cookie["player"]) ? (int)$cookie["player"] : 2;
            if ($player < 0 || $player > 3) $player = 2;
            $url = preg_replace("/[^A-Za-z0-9_\-]/", "", (string)($get["v"] ?? ""));

            $video = null;
            if ($url !== "") {
                $row = $this->api->db("SELECT videos.url, videos.hd, videos.length, videos.status, videos.privacy FROM videos INNER JOIN users ON videos.uploaded_by = users.username WHERE videos.url = :u AND users.banned = 0", false, ["u" => $url]);
                if (($row["count"] ?? 0) == 1) $video = $row["data"];
            }

            /* colors come from cookies and end up in JavaScript and CSS, so only plain color values pass */
            $colors = array_slice(array_map("trim", explode(",", (string)($cookie["vlpColors"] ?? "teal,white"))), 0, 2);
            $colors = array_map(fn($c) => preg_match("/^#?[A-Za-z0-9]{3,20}$/", $c) ? $c : "", $colors) + ["teal", "white"];
            $custom = array_map(fn($c) => preg_match("/^#?[0-9A-Fa-f]{3,6}$/", trim($c)) ? trim($c) : null, explode(",", (string)($cookie["cp"] ?? "")));

            $root = dirname(__DIR__, 2);
            return ["nouveau/embed.html", [
                "video" => $video, "private" => $video && (int)$video["privacy"] == 2, "status" => $video ? (int)$video["status"] : null,
                "player" => $player, "skin" => [3 => "2012", 2 => "2007HD"][$player] ?? "2009HD",
                "autoplay" => ($get["a"] ?? 0) == 1, "colors" => [$colors[0] ?: "teal", $colors[1] ?: "white"],
                "custom" => count($custom) >= 2 && $custom[0] && $custom[1] ? $custom : null, "start_hd" => ($cookie["vlphd"] ?? "") === "1",
                "version" => max((int)@filemtime("$root/vlPlayer/main15.js"), (int)@filemtime("$root/js/modern_player.js")),
            ]];
        }
    }
?>
