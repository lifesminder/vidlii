<?php
    namespace VidLii\Modules;

    /* Submitting one of your videos as a video response to another video. Returns [template, args]
       ("redirect" as the template means: go to args["to"], showing args["notice"] in args["colour"] if there is one). */
    class Response {
        protected $api, $user;

        function __construct() {
            $this->api = new \VidLii\API();
            $this->user = $this->api->session()["user"];
        }

        public function signedIn(): bool {
            return ($this->user["id"] ?? -1) > 0;
        }

        private function token(): string {
            return hash_hmac("sha256", (string)($_COOKIE["session"] ?? ""), "response-form");
        }

        public function show(array $get, array $post): array {
            $activated = (int)($this->api->db("SELECT activated FROM users WHERE id = :id", false, ["id" => $this->user["id"]])["data"]["activated"] ?? 0) == 1;
            if (!$activated || !isset($get["v"])) return ["redirect", ["to" => "/"]];

            $url = (string)$get["v"];
            $video = $this->api->db("SELECT url, title, responses, length, uploaded_by, s_responses FROM videos WHERE url = :u", false, ["u" => $url]);
            if (($video["count"] ?? 0) != 1) return ["redirect", ["to" => "/"]];
            $video = $video["data"];
            if ((int)$video["s_responses"] == 0) return ["redirect", ["to" => "/videos"]];

            if (isset($post["submit_response"])) {
                $response = (string)($post["response"] ?? "");
                if (!hash_equals($this->token(), (string)($post["cst"] ?? ""))) return ["redirect", ["to" => "/post_response?v=$url", "notice" => "Your session has expired, please try again!", "colour" => "red"]];

                $own = $this->api->db("SELECT url FROM videos WHERE url = :r AND uploaded_by = :u", false, ["r" => $response, "u" => $this->user["username"]]);
                if (($own["count"] ?? 0) == 1 && $response !== $url) {
                    $known = $this->api->db("SELECT url FROM video_responses WHERE url_response = :r AND url = :u", false, ["r" => $response, "u" => $url]);
                    if (($known["count"] ?? 0) > 0) return ["redirect", ["to" => "/post_response?v=$url", "notice" => "You already submitted this video as a video response!", "colour" => "red"]];

                    $pending = (int)$video["s_responses"] == 1;
                    $this->api->db("INSERT INTO video_responses (url, url_response, date, response_user, seen, accepted) VALUES (:u, :r, :d, :by, 0, :a)", false, ["u" => $url, "r" => $response, "d" => date("Y-m-d H:i:s"), "by" => $video["uploaded_by"], "a" => $pending ? 0 : 1]);
                    if (!$pending) $this->api->db("UPDATE videos SET responses = responses + 1 WHERE url = :u", false, ["u" => $url]);
                    return ["redirect", ["to" => "/watch?v=$url", "notice" => $pending ? "Response was successfully submitted! Now it needs to get approved by the video owner!" : "Response was successfully submitted!", "colour" => "green"]];
                }
            }

            $videos = $this->api->db("SELECT title, url FROM videos WHERE uploaded_by = :u ORDER BY uploaded_on DESC", true, ["u" => $this->user["username"]]);
            return ["nouveau/post_response.html", [
                "page_type" => "Videos", "title" => "Submit Response", "cst" => $this->token(),
                "video" => ["url" => $video["url"], "title" => html_entity_decode((string)$video["title"], ENT_QUOTES), "responses" => (int)$video["responses"]],
                "uploads" => array_map(fn($row) => ["url" => $row["url"], "title" => html_entity_decode((string)$row["title"], ENT_QUOTES)], ($videos["count"] ?? 0) > 0 ? array_values($videos["data"]) : []),
            ]];
        }
    }
