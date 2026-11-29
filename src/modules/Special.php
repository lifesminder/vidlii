<?php
    namespace VidLii\Modules;

    /* Featured videos and the videos which are being watched right now (/special_videos). Returns [template, args]. */
    class Special {
        private $api;
        private $user;

        private const PER_PAGE = 16;
        private const MAX_PAGES = 20;
        private const TITLES = ["f" => "Featured", "b" => "Being Watched Now"];

        function __construct() {
            $this->api = new \VidLii\API();
            $this->user = $this->api->session()["user"];
        }

        private function visible(): string {
            return "(videos.status = 2 OR videos.status IS NULL) AND videos.privacy = 0 AND (videos.banned_uploader = 0 OR videos.banned_uploader IS NULL) AND (videos.shadowbanned_uploader = 0 OR videos.shadowbanned_uploader IS NULL)";
        }

        /** $get holds t (f = featured, b = being watched), c (category) and p (page) */
        public function show(array $get, array $categories): array {
            $order = ($get["t"] ?? "f") === "b" ? "b" : "f";
            $category = (int)($get["c"] ?? 0);
            if ($category < 1 || $category > 15) $category = 0;

            $params = [];
            $where = $this->visible();
            if ($category > 0) $where .= " AND videos.category = $category";
            if (($this->user["id"] ?? -1) > 0) {
                $params["me"] = $this->user["username"];
                $where .= " AND NOT EXISTS (SELECT 1 FROM users_block WHERE (users_block.blocker = :me AND users_block.blocked = videos.uploaded_by) OR (users_block.blocked = :me AND users_block.blocker = videos.uploaded_by))";
            }

            $select = "videos.url, videos.title, videos.length, videos.displayviews AS views, videos.uploaded_by, users.displayname, videos.`1_star`, videos.`2_star`, videos.`3_star`, videos.`4_star`, videos.`5_star`";
            $from = "FROM videos LEFT JOIN users ON videos.uploaded_by = users.username";
            $page = 1; $pages = 1;
            if ($order === "f") {
                $where .= " AND videos.featured = 1";
                $total = (int)($this->api->db("SELECT COUNT(videos.url) AS amount $from WHERE $where", false, $params)["data"]["amount"] ?? 0);
                $pages = min(self::MAX_PAGES, max(1, (int)ceil($total / self::PER_PAGE)));
                $page = min(max(1, (int)($get["p"] ?? 1)), $pages);
                $sql = "SELECT $select $from WHERE $where ORDER BY videos.uploaded_on DESC LIMIT ".self::PER_PAGE." OFFSET ".(($page - 1) * self::PER_PAGE);
            } else {
                $where .= " AND videos.url IN (SELECT url FROM recently_viewed)";
                $sql = "SELECT $select $from WHERE $where ORDER BY (SELECT MAX(time_viewed) FROM recently_viewed WHERE recently_viewed.url = videos.url) DESC LIMIT ".self::PER_PAGE;
            }
            $result = $this->api->db($sql, true, $params);

            return ["nouveau/special_videos.html", [
                "page_type" => "Videos", "title" => $order === "f" ? "Featured Videos" : "Videos Being Watched",
                "categories" => $categories, "category" => $category, "order" => $order, "filters" => self::TITLES,
                "videos" => ($result["count"] ?? 0) > 0 ? array_map(fn($v) => ["title" => html_entity_decode((string)$v["title"], ENT_QUOTES), "displayname" => $v["displayname"] ?? $v["uploaded_by"]] + $v, array_values($result["data"])) : [],
                "pagination" => ["current" => $page, "total" => $pages],
            ]];
        }
    }
?>
