<?php
    namespace VidLii\API;

    class Contest extends \VidLii\API {
        /* GET /api/contest/vote?v=URL - one vote per address, login required, Tor blocked */
        function vote($args, $files = []) {
            $session = $this->session($_COOKIE["session"] ?? null);
            if (($session["user"]["id"] ?? -1) == -1) return $this->api_message(-1, "You must log in to vote");
            if (($_SERVER["HTTP_CF_IPCOUNTRY"] ?? "") == "T1") return $this->api_message(-1, "Voting is not available over Tor");
            $url = preg_replace("/[^A-Za-z0-9_\-]/", "", (string)($args["v"] ?? ""));
            if ($url === "") return $this->api_message(-1, "Select a video to vote for");
            $ip = function_exists("user_ip") ? user_ip() : ($_SERVER["REMOTE_ADDR"] ?? "");
            [$status, $message] = (new \VidLii\Modules\Contest())->vote($url, $ip);
            return $this->api_message($status, $message);
        }
    }
?>
