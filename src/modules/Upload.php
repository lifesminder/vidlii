<?php
    namespace VidLii\Modules;

    /* The upload page of a signed in, activated user. The file transfer itself is done by js/vlUploader.js and the /ajax endpoints. Returns [template, args]. */
    class Upload {
        protected $api, $user;

        function __construct() {
            $this->api = new \VidLii\API();
            $this->user = $this->api->session()["user"];
        }

        public function signedIn(): bool {
            return ($this->user["id"] ?? -1) > 0;
        }

        /** $get["c"] marks an upload that came from a challenge (the tags start with vidliibit); $categories is the id => name list */
        public function show(array $get = [], array $categories = []): array {
            $row = $this->api->db("SELECT activated, partner FROM users WHERE id = :id", false, ["id" => (int)$this->user["id"]]);
            if (($row["count"] ?? 0) != 1 || empty($row["data"]["activated"])) return ["redirect", ["to" => "/"]];

            $setting = $this->api->db("SELECT value FROM settings WHERE name = 'uploader'", false);
            $disabled = ($setting["count"] ?? 0) == 1 && (int)$setting["data"]["value"] === 0;
            return ["nouveau/upload.html", [
                "page_type" => "Videos", "categories" => $categories, "disabled" => $disabled, "minutes" => (int)$row["data"]["partner"] > 0 ? 35 : 25, "tags" => isset($get["c"]) ? "vidliibit" : "",
                "message" => $disabled ? "The uploader has been temporarily disabled!" : "", "messageColor" => "red"
            ]];
        }
    }
