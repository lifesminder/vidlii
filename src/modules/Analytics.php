<?php
    namespace VidLii\Modules;

    /* Channel analytics of the signed in user: overview, subscribers and videos. Returns [template, args] ("redirect" as the template means: go to args["to"]). */
    class Analytics {
        protected $api, $user, $profile;

        private const TIMES = [0 => "All Time", 3 => "This Year", 1 => "This Month", 2 => "This Week", 4 => "Today"];

        function __construct() {
            $this->api = new \VidLii\API();
            $this->user = $this->api->session()["user"];
        }

        public function signedIn(): bool {
            return ($this->user["id"] ?? -1) > 0;
        }

        private function profile(): array {
            if ($this->profile === null) {
                $row = $this->api->db("SELECT * FROM users WHERE id = :id", false, ["id" => (int)$this->user["id"]]);
                $this->profile = ($row["count"] ?? 0) == 1 ? $row["data"] : [];
            }
            return $this->profile;
        }

        /* Rows of a query (always a list, empty when nothing matched) */
        private function rows(string $query, array $params = []): array {
            $result = $this->api->db($query, true, $params);
            return ($result["count"] ?? 0) > 0 ? array_values($result["data"]) : [];
        }

        /* SQL condition (and its parameters) limiting a date column to the selected time frame; weeks start on Sunday like MySQL's YEARWEEK */
        private function within(string $column, int $time): array {
            $ranges = [
                1 => [date("Y-m-01"), date("Y-m-t")],
                2 => [date("Y-m-d", strtotime("-".date("w")." days")), date("Y-m-d", strtotime("+".(6 - date("w"))." days"))],
                3 => [date("Y-01-01"), date("Y-12-31")],
                4 => [date("Y-m-d"), date("Y-m-d")]
            ];
            if (!isset($ranges[$time])) return ["", []];
            return [" AND DATE($column) BETWEEN :from_date AND :to_date", ["from_date" => $ranges[$time][0], "to_date" => $ranges[$time][1]]];
        }

        /* Titles of videos by url, for sources that point at a video */
        private function titles(array $urls): array {
            $urls = array_values(array_unique(array_filter($urls, fn($url) => $url !== "")));
            if (!$urls) return [];
            $params = []; $marks = [];
            foreach ($urls as $i => $url) { $marks[] = ":u$i"; $params["u$i"] = $url; }
            $titles = [];
            foreach ($this->rows("SELECT url, title FROM videos WHERE url IN (".implode(", ", $marks).")", $params) as $row) $titles[$row["url"]] = $row["title"];
            return $titles;
        }

        private function popular(string $me, int $time, int $limit): array {
            [$within, $params] = $this->within("vv.submit_date", $time);
            if ($time == 0) return $this->rows("SELECT url, title, displayviews AS amount FROM videos WHERE uploaded_by = :me AND status >= 2 ORDER BY displayviews DESC LIMIT $limit", ["me" => $me]);
            return $this->rows("SELECT v.url, v.title, SUM(vv.views) AS amount FROM videos v INNER JOIN videos_views vv ON vv.vid = v.url WHERE v.uploaded_by = :me AND v.status >= 2$within GROUP BY v.url, v.title ORDER BY amount DESC LIMIT $limit", ["me" => $me] + $params);
        }

        private function countries(string $me, int $time, string $country, int $limit): array {
            [$within, $params] = $this->within("s.submit_date", $time);
            if ($country != "") { $within .= " AND u.country = :country"; $params["country"] = $country; }
            return $this->rows("SELECT u.country, count(*) AS amount FROM subscriptions s INNER JOIN users u ON u.username = s.subscriber WHERE s.subscription = :me$within GROUP BY u.country ORDER BY amount DESC LIMIT $limit", ["me" => $me] + $params);
        }

        /** The analytics page: $get holds page (subscribers|videos), time (0-4), type, country and video */
        public function show(array $get = [], array $countries = []): array {
            $profile = $this->profile();
            $me = (string)$profile["username"];
            $view = (string)($get["page"] ?? "default");
            $time = (string)($get["time"] ?? "0");
            $redirect = ["redirect", ["to" => "/analytics"]];

            if (!in_array($view, ["default", "subscribers", "videos"]) || !isset(self::TIMES[(int)$time]) || !ctype_digit($time)) return $redirect;
            $time = (int)$time;
            $country = (string)($get["country"] ?? "");
            $selected = (string)($get["video"] ?? "");
            $type = (string)($get["type"] ?? "0") == "0" ? 0 : 1;
            if ($country != "" && !isset($countries[$country])) return $redirect;

            $args = [
                "page" => "analytics", "account_title" => "Channel Analytics", "profile" => $profile, "message" => "", "messageColor" => "red",
                "view" => $view, "time" => $time, "times" => self::TIMES, "type" => $type, "country" => $country, "selected" => $selected,
                "keep" => http_build_query(array_filter(["page" => $view == "default" ? "" : $view, "type" => $view == "subscribers" ? $type : "", "country" => $country, "video" => $selected], fn($value) => $value !== "")),
                "videos" => $this->rows("SELECT url, title FROM videos WHERE uploaded_by = :me ORDER BY title ASC", ["me" => $me])
            ];
            $name = fn($code) => $code == "" ? "Unknown" : ($countries[$code] ?? $code);

            if ($view == "default") {
                $ratings = []; $ages = [];
                foreach ($this->rows("SELECT `1_star` AS s1, `2_star` AS s2, `3_star` AS s3, `4_star` AS s4, `5_star` AS s5 FROM videos WHERE uploaded_by = :me", ["me" => $me]) as $video) {
                    $total = $video["s1"] + $video["s2"] + $video["s3"] + $video["s4"] + $video["s5"];
                    if ($total > 0) $ratings[] = ($video["s1"] + 2 * $video["s2"] + 3 * $video["s3"] + 4 * $video["s4"] + 5 * $video["s5"]) / $total;
                }
                foreach ($this->rows("SELECT u.birthday FROM subscriptions s INNER JOIN users u ON u.username = s.subscriber WHERE s.subscription = :me", ["me" => $me]) as $subscriber) {
                    if (empty($subscriber["birthday"]) || str_starts_with($subscriber["birthday"], "0000")) continue;
                    try { $age = (new \DateTime($subscriber["birthday"]))->diff(new \DateTime())->y; } catch (\Exception $e) { continue; }
                    if ($age > 13 && $age < 70) $ages[] = $age;
                }
                $daily = array_filter(array_column($this->rows("SELECT SUM(vv.views) AS amount FROM videos_views vv INNER JOIN videos v ON vv.vid = v.url WHERE v.uploaded_by = :me GROUP BY vv.submit_date", ["me" => $me]), "amount"));
                [$within, $params] = $this->within("w.submit_date", $time);
                $watchtime = $this->rows("SELECT w.submit_date AS day, SUM(w.watchtime) / 60.0 AS amount FROM videos_watched w INNER JOIN videos v ON w.vid = v.url WHERE v.uploaded_by = :me$within GROUP BY w.submit_date ORDER BY w.submit_date", ["me" => $me] + $params);

                $args += [
                    "popular" => $this->popular($me, $time, 5),
                    "subscribers" => array_map(fn($row) => $row + ["name" => $name($row["country"])], $this->countries($me, $time, "", 5)),
                    "watchtime" => array_map(fn($row) => ["date" => $row["day"], "value" => (int)round($row["amount"])], $watchtime),
                    "watchtime_total" => array_sum(array_map(fn($row) => (int)round($row["amount"]), $watchtime)),
                    "views_per_day" => $daily ? (int)round(array_sum($daily) / count($daily)) : 0,
                    "rating" => $ratings ? round(array_sum($ratings) / count($ratings), 2) : 0,
                    "age" => $ages ? (int)round(array_sum($ages) / count($ages)) : 0
                ];
            } elseif ($view == "subscribers") {
                if ($type == 0) {
                    [$within, $params] = $this->within("s.submit_date", $time);
                    if ($country != "") { $within .= " AND u.country = :country"; $params["country"] = $country; }
                    $growth = $this->rows("SELECT DATE(s.submit_date) AS day, count(*) AS amount FROM subscriptions s INNER JOIN users u ON u.username = s.subscriber WHERE s.subscription = :me$within GROUP BY DATE(s.submit_date) ORDER BY day", ["me" => $me] + $params);
                    $args += [
                        "growth" => array_map(fn($row) => ["date" => $row["day"], "value" => (int)$row["amount"]], $growth),
                        "subscribers" => array_map(fn($row) => $row + ["name" => $name($row["country"])], $this->countries($me, $time, $country, 100))
                    ];
                } else {
                    [$within, $params] = $this->within("s.submit_date", $time);
                    $sources = $this->rows("SELECT s.source, count(*) AS amount FROM subscriptions s WHERE s.subscription = :me$within GROUP BY s.source ORDER BY amount DESC LIMIT 30", ["me" => $me] + $params);
                    $titles = $this->titles(array_column($sources, "source"));
                    $args["subscribers"] = array_map(function($row) use ($titles) {
                        $source = (string)$row["source"];
                        if ($source == "") return ["label" => "Unknown Source", "chart" => "Unknown", "amount" => (int)$row["amount"]];
                        if ($source == "c") return ["label" => "Your Channel", "chart" => "Your Channel", "amount" => (int)$row["amount"]];
                        return isset($titles[$source]) ? ["label" => $titles[$source], "chart" => $titles[$source], "url" => $source, "amount" => (int)$row["amount"]] : ["label" => "Deleted Video", "chart" => "Deleted Video", "amount" => (int)$row["amount"]];
                    }, $sources);
                }
            } else {
                if ($selected == "") {
                    [$within, $params] = $this->within("vv.submit_date", $time);
                    $growth = $this->rows("SELECT vv.submit_date AS day, SUM(vv.views) AS amount FROM videos_views vv INNER JOIN videos v ON vv.vid = v.url WHERE v.uploaded_by = :me$within GROUP BY vv.submit_date ORDER BY vv.submit_date", ["me" => $me] + $params);
                    $args += ["popular" => $this->popular($me, $time, 25), "growth" => array_map(fn($row) => ["date" => $row["day"], "value" => (int)$row["amount"]], $growth)];
                } else {
                    $staff = !empty($this->user["is_admin"]) || !empty($this->user["is_mod"]);
                    $found = $this->api->db("SELECT url FROM videos WHERE url = :v AND (uploaded_by = :me OR :staff = 1)", false, ["v" => $selected, "me" => $me, "staff" => $staff ? 1 : 0]);
                    if (($found["count"] ?? 0) != 1) return $redirect;

                    [$within, $params] = $this->within("vv.submit_date", $time);
                    $growth = $this->rows("SELECT vv.submit_date AS day, SUM(vv.views) AS amount FROM videos_views vv WHERE vv.vid = :v$within GROUP BY vv.submit_date ORDER BY vv.submit_date", ["v" => $selected] + $params);
                    $sources = $this->rows("SELECT vv.source, SUM(vv.views) AS amount FROM videos_views vv WHERE vv.vid = :v$within GROUP BY vv.source ORDER BY amount DESC", ["v" => $selected] + $params);
                    $titles = $this->titles(array_map(fn($row) => substr((string)$row["source"], 0, 1) == "!" ? substr($row["source"], 1) : "", $sources));

                    $args += [
                        "growth" => array_map(fn($row) => ["date" => $row["day"], "value" => (int)$row["amount"]], $growth),
                        "sources" => count($sources) > 1 || (($sources[0]["source"] ?? "") != "") ? array_map(function($row) use ($titles) {
                            $source = (string)$row["source"]; $first = substr($source, 0, 1); $rest = substr($source, 1);
                            $entry = match(true) {
                                $first == "!" => ["kind" => "related", "url" => isset($titles[$rest]) ? $rest : "", "label" => $titles[$rest] ?? "Deleted Video"],
                                $first == ")" => ["kind" => "search", "label" => $rest],
                                $source == "v" => ["kind" => "videos"],
                                $source == "c" => ["kind" => "community"],
                                $source == "h" => ["kind" => "home"],
                                $first == "?" => ["kind" => "channel", "label" => $rest],
                                $source != "" => ["kind" => "external", "label" => $source, "link" => (bool)preg_match('#^https?://#i', $source)],
                                default => ["kind" => "unknown"]
                            };
                            return $entry + ["amount" => (int)$row["amount"]];
                        }, $sources) : []
                    ];
                }
            }

            return ["nouveau/account/analytics.html", $args];
        }
    }
