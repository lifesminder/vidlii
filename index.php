<?php
    require "vendor/autoload.php";
    error_reporting(E_ALL & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED);

    $vidlii = new \VidLii\VidLii();
    $engine = $vidlii;

    use \VidLii\Setup;
    $router = new \Bramus\Router\Router();
    $api = $vidlii->api;

    /* every link to /user/<name> of a channel with a handle address leads to that address */
    ob_start(function($page) use($api) {
        foreach(headers_list() as $header) if(stripos($header, "content-type:") === 0 && !preg_match('~text/html|xml~i', $header)) return $page;
        try { return $api->handleLinks($page); } catch(\Throwable $e) { return $page; }
    });

    $router->before("GET|POST", "/(.*)", function() {
        global $engine;
        if($_ENV["setup"] && !str_starts_with(strtolower($_SERVER["REQUEST_URI"]), "/setup")) {
            header("Location: /setup");
        }
    });
    $router->all("/", function() use($api, $engine) {
        require_once "_includes/init.php";
        $module = new \VidLii\Modules\Home();
        if($module->banned((string)user_ip())) {
            http_response_code(403);
            echo "You are banned";
            exit();
        }
        $args = $module->show($_COOKIE, $_POST);
        if($args["message"] != "") setcookie("h", $args["cookie_h"], time() + 60 * 60 * 24 * 128, "/");
        $feed = (new \VidLii\API\Feed($_SERVER["DOCUMENT_ROOT"]))->index();
        $feed["inbox"] = $args["inbox"];
        $feed["popular_videos"] = ["count" => count($args["popular"]), "data" => $args["popular"]];
        unset($args["inbox"], $args["popular"], $args["cookie_h"]);
        $engine->template("nouveau/index.html", $args + ["feed" => $feed, "activated_now" => ($_GET["m"] ?? "") === "cr"]);
    });
    $router->all("/index", function() { header("Location: /".(($_SERVER["QUERY_STRING"] ?? "") !== "" ? "?".$_SERVER["QUERY_STRING"] : "")); exit(); });
    $router->all("/videos", function() {
        require_once "_includes/init.php";

        if(isset($_COOKIE["old"]) && (bool)$_COOKIE["old"]) {
            include_once "videos.php";
        } else {
            $_PAGINATION = new Pagination(16, 20);
            $categories = $engine->categories();
            if(isset($_GET["c"], $_GET["o"], $_GET["t"])) {
                $Current_Order = ($_GET["o"] == "re" || $_GET["o"] == "mv" || $_GET["o"] == "md" || $_GET["o"] == "tr") ? $_GET["o"] : "re";
                $Current_Cat = ($_GET["c"] > 0 && $_GET["c"] < 16) ? (int)$_GET["c"] : 0;
                $Current_time = ($_GET["t"] > 0 && $_GET["t"] < 4)?  (int)$_GET["t"] : 0;
            } else {
                $Current_Cat = 0;
                $Current_Order = "re";
                $Current_time = 2;
            }

            // order
            if($Current_Order == "re") $ORDER_BY = "videos.uploaded_on DESC";
            else if($Current_Order == "mv") $ORDER_BY = "videos.displayviews DESC";
            else if($Current_Order == "tr") $ORDER_BY = "(videos.1_star + videos.2_star * 2 + videos.3_star * 3 + videos.4_star * 4 + videos.5_star * 5) DESC, videos.views DESC";
            // category
            $WHERE = ($Current_Cat == 0) ? " videos.category <> 100 AND videos.url <> 'CndS9berMs3' " : " videos.category = $Current_Cat ";
            // time
            if($Current_time == 0) {
                $WHERE .= " ";
            } else if($Current_time == 1) {
                $WHERE .= " AND YEARWEEK(videos.uploaded_on)=YEARWEEK(NOW()) ";
            } else if($Current_time == 2) {
                $WHERE .= " AND MONTH(videos.uploaded_on) = MONTH(CURDATE()) AND YEAR(videos.uploaded_on) = YEAR(CURDATE()) ";
            } else if($Current_time == 3) {
                $WHERE .= " AND DATE(videos.uploaded_on) = CURDATE() ";
            }

            $Videos = new Videos($DB, $_USER);
            $Videos->Blocked = false;
            $Videos->WHERE_C = " AND $WHERE";
            $Videos->LIMIT = $_PAGINATION;

            if($Current_Order !== "md") {
                $Videos->ORDER_BY = $ORDER_BY;
            } else {
                $Videos->Distinct = true;
                $Videos->JOIN = "INNER JOIN video_comments ON videos.url = video_comments.url";
                $Videos->ORDER_BY = "(SELECT count(DISTINCT video_comments.by_user) as amount FROM video_comments WHERE video_comments.url = videos.url) DESC";
            }

            $Videos->get();
            $Videos = $Videos->fixed();
            $Video_Amount = new Videos($DB, $_USER);
            $Video_Amount->LIMIT = 320;
            $Video_Amount->WHERE_C = " AND $WHERE";
            $Video_Amount->Uploader = true;
            $Video_Amount->Blocked = false;
            $Video_Amount->Count = true;
            $_PAGINATION->Total = $Video_Amount->get();

            $engine->template("nouveau/videos.html", [
                "page_type" => "Videos",
                "filters" => [
                    "re" => "Newest",
                    "mv" => "Most Viewed",
                    "md" => "Most Discussed",
                    "tr" => "Top Rated"
                ],
                "categories" => $categories,
                "category" => $Current_Cat,
                "order" => $Current_Order,
                "time" => $Current_time,
                "videos" => $Videos,
                "pagination" => [
                    "current" => $_PAGINATION->Current_Page ?? 1,
                    "total" => $_PAGINATION->Total,
                ]
            ]);
        }
    });
    $router->all("/channels", function() {
        require_once "_includes/init.php";

        if(isset($_COOKIE["old"]) && (bool)$_COOKIE["old"]) {
            include_once "videos.php";
        } else {
            $categories = $engine->channels();
            $_PAGINATION = new Pagination(24,10);
            if(isset($_GET["c"], $_GET["o"], $_GET["t"])) {
                $Current_Order = ($_GET["o"] == "ms" || $_GET["o"] == "mv" || $_GET["o"] == "mc" || $_GET["o"] == "ml") ? $_GET["o"] : "mv";
                $Current_Cat = ($_GET["c"] >= 0 && $_GET["c"] <= 9) ? (int)$_GET["c"] : 8;
                $Current_time = ($_GET["t"] > 0 && $_GET["t"] < 3)?  (int)$_GET["t"] : 0;
            } else {
                $Current_Cat = 8;
                $Current_Order = "mv";
                $Current_time = 8;
            }
            // order
            $ORDER_BY = "ORDER BY ";
            if($Current_Order == "mv") {
                $ORDER_BY .= "users.video_views DESC, users.subscribers DESC";
            } else if($Current_Order == "ms") {
                $ORDER_BY .= "users.subscribers DESC, users.video_views DESC";
            } else if($Current_Order == "mc" || $Current_Order == "ml") {
                $ORDER_BY .= "sum_order DESC";
            }
            // category
            if ($Current_Cat == 8) {
                $WHERE = "WHERE users.banned = '0' AND users.privacy = '0'";
            } elseif ($Current_Cat == 9) {
                $WHERE = "WHERE users.partner = 1 AND users.banned = '0' AND users.privacy = '0'";
            } else {
                $WHERE = "WHERE users.channel_type = $Current_Cat AND users.banned = '0' AND users.privacy = '0'";
            }

            if ($Current_Order != "ml" && $Current_Order != "mc") {
                if ($Current_time == 2) {
                    $Channels = $DB->execute("SELECT users.username, users.displayname, users.avatar, users.subscribers, users.video_views, users.videos FROM users GROUP BY users.username $ORDER_BY LIMIT $_PAGINATION->From, $_PAGINATION->To");
                } else {
                    if ($Current_time == 1) {
                        $Time_Type = ($Current_Order == "mv") ? "most_viewed_week" : "most_subscribed_week";
                    } else if ($Current_time == 0) {
                        $Time_Type = ($Current_Order == "mv") ? "most_viewed_month" : "most_subscribed_month";
                    }

                    if ($Current_Order == "mv") {
                        $Channels = $DB->execute("SELECT users.username, users.displayname, users.avatar, $Time_Type.amount as video_views, users.videos FROM users INNER JOIN $Time_Type ON $Time_Type.username = users.username $WHERE ORDER BY $Time_Type.amount DESC LIMIT $_PAGINATION->From, $_PAGINATION->To");
                        $All_Channels = $DB->execute("SELECT count(users.username) as amount FROM users INNER JOIN $Time_Type ON $Time_Type.username = users.username $WHERE ORDER BY $Time_Type.amount LIMIT 240", true)["amount"];
                        $_PAGINATION->Total = $All_Channels;
                    } else {
                        $Channels = $DB->execute("SELECT users.username, users.displayname, users.avatar, $Time_Type.amount as subscribers, users.videos FROM users INNER JOIN $Time_Type ON $Time_Type.username = users.username $WHERE ORDER BY $Time_Type.amount DESC LIMIT $_PAGINATION->From, $_PAGINATION->To");
                        $All_Channels = $DB->execute("SELECT count(users.username) as amount FROM users INNER JOIN $Time_Type ON $Time_Type.username = users.username $WHERE LIMIT 240", true)["amount"];
                        $_PAGINATION->Total = $All_Channels;
                    }
                }
            } else if ($Current_time == 2) {
                if ($Current_Order == "ml") {
                    $Channels = $DB->execute("SELECT users.username, users.displayname, users.avatar, users.subscribers, users.video_views, users.videos, (SELECT count(*) FROM video_ratings INNER JOIN videos ON videos.url = video_ratings.url WHERE video_ratings.stars = 5 AND videos.uploaded_by = users.username) as sum_order, (SELECT count(*) FROM video_ratings INNER JOIN videos ON videos.url = video_ratings.url WHERE video_ratings.stars = 1 AND videos.uploaded_by = users.username) as sum_order2 FROM users $WHERE AND users.videos > 0 ORDER BY ((sum_order - sum_order2) / GREATEST((users.videos / 3), 1)) DESC LIMIT $_PAGINATION->From, $_PAGINATION->To");
                } else {
                    $Channels = $DB->execute("SELECT users.username, users.displayname, users.avatar, users.subscribers, users.video_views, users.videos, (SELECT count(DISTINCT CONCAT(video_comments.url, ' ', video_comments.by_user)) FROM video_comments INNER JOIN videos ON videos.url = video_comments.url WHERE videos.uploaded_by = users.username) as sum_order FROM users $WHERE AND users.videos > 0 ORDER BY sum_order DESC LIMIT $_PAGINATION->From, $_PAGINATION->To");
                }
            } else {
                if ($Current_time == 1) {
                    if ($Current_Order == "ml") {
                        $Channels = $DB->execute("SELECT users.username, users.displayname, users.avatar, users.subscribers, users.video_views, users.videos, (SELECT count(*) FROM video_ratings INNER JOIN videos ON videos.url = video_ratings.url WHERE video_ratings.stars = 5 AND videos.uploaded_by = users.username AND YEARWEEK(video_ratings.submit_date, 1) = YEARWEEK(CURRENT_DATE(), 1)) as sum_order, (SELECT count(*) FROM video_ratings INNER JOIN videos ON videos.url = video_ratings.url WHERE video_ratings.stars = 1 AND videos.uploaded_by = users.username AND YEARWEEK(video_ratings.submit_date, 1) = YEARWEEK(CURRENT_DATE(), 1)) as sum_order2 FROM users $WHERE AND users.videos > 0 ORDER BY ((sum_order - sum_order2) / GREATEST((users.videos / 3), 1)) DESC LIMIT $_PAGINATION->From, $_PAGINATION->To");
                    } else {
                        $Channels = $DB->execute("SELECT users.username, users.displayname, users.avatar, users.subscribers, users.video_views, users.videos, (SELECT count(DISTINCT CONCAT(video_comments.url, ' ', video_comments.by_user)) FROM video_comments INNER JOIN videos ON videos.url = video_comments.url WHERE videos.uploaded_by = users.username AND YEARWEEK(video_comments.date_sent, 1) = YEARWEEK(CURRENT_DATE(), 1)) as sum_order FROM users $WHERE AND users.videos > 0 ORDER BY sum_order DESC LIMIT $_PAGINATION->From, $_PAGINATION->To");
                    }
                } else if ($Current_time == 0) {
                    if ($Current_Order == "ml") {
                        $Channels = $DB->execute("SELECT users.username, users.displayname, users.avatar, users.subscribers, users.video_views, users.videos, (SELECT count(*) FROM video_ratings INNER JOIN videos ON videos.url = video_ratings.url WHERE video_ratings.stars = 5 AND videos.uploaded_by = users.username AND MONTH(video_ratings.submit_date) = MONTH(CURRENT_DATE()) AND YEAR(video_ratings.submit_date) = YEAR(CURRENT_DATE())) as sum_order, (SELECT count(*) FROM video_ratings INNER JOIN videos ON videos.url = video_ratings.url WHERE video_ratings.stars = 1 AND videos.uploaded_by = users.username AND MONTH(video_ratings.submit_date) = MONTH(CURRENT_DATE()) AND YEAR(video_ratings.submit_date) = YEAR(CURRENT_DATE())) as sum_order2 FROM users $WHERE AND users.videos > 0 ORDER BY ((sum_order - sum_order2) / GREATEST((users.videos / 3), 1)) DESC LIMIT $_PAGINATION->From, $_PAGINATION->To");
                    } else {
                        $Channels = $DB->execute("SELECT users.username, users.displayname, users.avatar, users.subscribers, users.video_views, users.videos, (SELECT count(DISTINCT CONCAT(video_comments.url, ' ', video_comments.by_user)) FROM video_comments INNER JOIN videos ON videos.url = video_comments.url WHERE videos.uploaded_by = users.username AND MONTH(video_comments.date_sent) = MONTH(CURRENT_DATE()) AND YEAR(video_comments.date_sent) = YEAR(CURRENT_DATE())) as sum_order FROM users $WHERE AND users.videos > 0 ORDER BY sum_order DESC LIMIT $_PAGINATION->From, $_PAGINATION->To");
                    }
                }
            }

            $engine->template("nouveau/channels.html", [
                "page_type" => "Channels",
                "filters" => [
                    "mv" => "Most Viewed",
                    "ms" => "Most Subscribed",
                    "mc" => "Most Discussed",
                    "ml" => "Top Rated"
                ],
                "categories" => $categories,
                "category" => $Current_Cat,
                "order" => $Current_Order,
                "time" => $Current_time,
                "channels" => $Channels,
                "pagination" => [
                    "current" => $_PAGINATION->Current_Page ?? 1,
                    "total" => $_PAGINATION->Total ?? 1,
                ]
            ]);
        }
    });
    $router->all("/community", function() {
        require_once "_includes/init.php";
        global $api;
        $session = $api->session();
        $message = "";

        if (isset($_POST["submit_suggestion"]) && $session["user"]["username"] != -1) {
            $_GUMP->validation_rules([
                "s_title" => "required|max_len,100",
                "s_description" => "required|max_len,1100"
            ]);
            $_GUMP->filter_rules([
                "s_title" => "trim|NoHTML",
                "s_description" => "trim|NoHTML"
            ]);

            $Validation = $_GUMP->run($_POST);
            if ($Validation) {
                $Title = $Validation["s_title"];
                $Description = $Validation["s_description"];
                $Feature_Exist = $api->db("SELECT id FROM feature_suggestions WHERE from_user = :USERNAME", false, ["USERNAME" => $session["user"]["username"]]);

                if($Feature_Exist["count"] == 0) {
                    $DB->modify("INSERT INTO feature_suggestions (title,description,from_user) VALUES (:TITLE,:DESCRIPTION,:USERNAME)", false, [
                        ":TITLE" => $Title,
                        ":DESCRIPTION" => $Description,
                        ":USERNAME" => $session["user"]["username"]
                    ]);
                    $message = "Your suggestion has been added! Thank you.";
                    // notification("","/community","green"); exit();
                } else {
                    $message = "You can only have one suggestion at once!";
                    // notification("You can only have one suggestion at once!","/community"); exit();
                }
            }
        }

        $Random_Video = new Videos($DB, $_USER);
        $Random_Video->Blocked = false;
        $Random_Video->LIMIT = 1;

        if (!isset($_GET["v"])) {
            $Random_Video->ORDER_BY = "rand()";
        } elseif ($_GET["v"] == "l") {
            $Random_Video->ORDER_BY = "videos.uploaded_on DESC";
        } elseif ($_GET["v"] == "b") {
            $Random_Video->JOIN = "INNER JOIN recently_viewed ON videos.url = recently_viewed.url";
            $Random_Video->ORDER_BY = "recently_viewed.time_viewed DESC";
        } else {
            redirect("/community");
        }

        $Random_Video->get();
        $Random_Video = $Random_Video->fixed();

        $Status = $Random_Video["status"];
        $URL = $Random_Video["url"];
        $FILENAME = $Random_Video["file"];
        $ISHD = $Random_Video["hd"] == 1 ? true : false;
        $Length = $Random_Video["seconds"];
        $Autoplay = false;

        if (isset($_COOKIE["player"])) {
            $Player = (int)$_COOKIE["player"];
            if ($Player < 0 || $Player > 3) $Player = 2;
        } else {
            $Player = 2;
        }

        // RECENTLY FAVORITED VIDEOS
        $Favorites = new Videos($DB, $_USER);
        $Favorites->ORDER_BY = "video_favorites.date DESC";
        $Favorites->SELECT .= ", video_favorites.date";
        $Favorites->JOIN = "INNER JOIN video_favorites ON videos.url = video_favorites.url";
        $Favorites->LIMIT = 4;
        $Favorites->Blocked = false;
        $Favorites->get();
        $Favorites = $Favorites->fixed();

        // RECENT COMMENTS
        $Comments = $api->db("SELECT video_comments.comment, videos.url, video_comments.by_user, videos.title, users.avatar, users.displayname FROM video_comments INNER JOIN users ON video_comments.by_user = users.username INNER JOIN videos ON video_comments.url = videos.url WHERE videos.privacy = 0 AND videos.status = 2 AND videos.banned_uploader = 0 AND videos.shadowbanned_uploader = 0 ORDER BY video_comments.date_sent DESC LIMIT 5", true);

        // FEATURE REQUESTS
        $Requests = $api->db("SELECT users.avatar, users.displayname, feature_suggestions.title, feature_suggestions.description, feature_suggestions.from_user FROM feature_suggestions INNER JOIN users ON feature_suggestions.from_user = users.username WHERE users.banned = 0 ORDER BY rand() LIMIT 5", true);

        if ($session["session"] != -1) {
            $Your_Request = $api->db("SELECT users.avatar, users.displayname, feature_suggestions.title, feature_suggestions.description, feature_suggestions.from_user FROM feature_suggestions INNER JOIN users ON feature_suggestions.from_user = users.username WHERE feature_suggestions.from_user = :USERNAME", true, ["USERNAME" => $session["user"]["username"]]);
            if ($Your_Request["count"] == 1) { $Has_Requested = true; } else { $Has_Requested = false; }
        } else {
            $Has_Requested = false;
        }

        // CURRENTLY WINNING CONTEST
        $Contest = $api->db("SELECT contest_entries.url, videos.title FROM contest_entries INNER JOIN videos ON contest_entries.url = videos.url ORDER BY votes DESC LIMIT 1", true);

        $engine->template("nouveau/community.html", [
            "page_type" => "Community",
            "get" => $_GET,
            "random" => $Random_Video,
            "favorites" => $Favorites,
            "has_requested" => $Has_Requested,
            "your_request" => $Your_Request,
            "comments" => $Comments["data"] ?? [],
            "requests" => $Requests["data"] ?? [],
            "contenst" => $Contest,
        ]);
    });
    $router->mount("/setup", function() use($router) {
        $router->post("/", function() {
            $setup = new Setup();
            $setup->process($_POST);
        });
        $router->get("/", function() {
            $setup = new Setup();
            $setup->show();
        });
    });
    $router->mount("/vi", function() use($router) {
        $router->get("/ava/(.*).jpg", function($id) {
            $cdn = new \VidLii\CDN($_SERVER["DOCUMENT_ROOT"]);
            $cdn->avatar($id, $_GET);
        });
        $router->get("/cover/(.*).jpg", function($id) {
            $cdn = new \VidLii\CDN($_SERVER["DOCUMENT_ROOT"]);
            $cdn->cover($id, $_GET);
        });
        $router->get("/(.*)/(.*).jpg", function($id, $type) {
            $cdn = new \VidLii\CDN($_SERVER["DOCUMENT_ROOT"]); $params = [];
            switch(strtolower($type)) {
                case "maxdefault": $params["percent"] = 1.0; break;
                case "hqdefault": default: $params["percent"] = 0.5; break;
                case "sqdefault": $params["percent"] = 0.25; break;
            }
            $cdn->thumbnail($id, $params);
        });
        $router->get("/(.*).jpg", function($id) {
            $cdn = new \VidLii\CDN($_SERVER["DOCUMENT_ROOT"]);
            $cdn->thumbnail($id, $_GET);
        });
    });
    $router->mount("/blog", function() use($router) {
        $router->get("/(\d+)", function($id) {
            global $api, $engine;
            require_once "_includes/init.php";
            $parsedown = new \Parsedown();

            // Get blog post, according by ID
            $post = $api->db("SELECT * from blog where id = $id");
            if($post["count"] == 1) {
                $post["data"]["content"] = $parsedown->parse($post["data"]["content"]);
                $post["data"]["date"] = get_date($post["data"]["date"]);
            }

            $engine->template("nouveau/blog.html", ["post" => $post]);
        });
        $router->get("/", function() {
            require_once "_includes/init.php";
            $parsedown = new \Parsedown();

            // Blog posts
            $sort = (isset($_GET["sort"]) && strtolower($_GET["sort"]) == "old") ? "asc" : "desc";
            $posts = $api->db("SELECT * FROM blog ORDER BY date $sort", true); // make it more secure ---
            $posts = ($posts["count"] > 0) ? $posts["data"] : [];
            foreach($posts as $Key => $Post) {
                $posts[$Key]["content"] = $parsedown->parse($Post["content"]);
                $posts[$Key]["date"] = get_date($Post["date"]);
            }

            $engine->template("nouveau/blog.html", ["posts" => $posts]);
        });
    });
    $router->all("/api/(.*)", function($query) {
        global $api;
        $me = $api->session()["user"];
        if(($me["id"] ?? -1) >= 0 && empty($me["activated"]) && !str_starts_with($query, "auth/")) {
            header("Content-Type: application/json"); http_response_code(403);
            echo json_encode(["status" => -1, "message" => "Click the activation link we sent to your email to use VidLii to its fullest! (Check the spam folder!)"]); exit();
        }
        $api->point($query, $_SERVER['REQUEST_METHOD'], ($_SERVER['REQUEST_METHOD'] == "POST") ? $_POST : $_GET, $_FILES);
    });
    /* Backend of the Playnav of channel 2 (videos lists, panels and the data of the played video) */
    $router->post("/profile", function() use($engine) {
        if(!isset($_GET["action_ajax"], $_GET["user"])) { http_response_code(404); exit(); }
        $module = new \VidLii\Modules\User(rawurldecode((string)$_GET["user"]));
        require_once "_includes/init.php";
        while(ob_get_level()) ob_end_clean();
        header("Content-Type: text/javascript; charset=utf-8");
        echo $module->ajax((string)file_get_contents("php://input"), $engine->api->session(), fn($template, $args) => $engine->template($template, $args, true));
        exit();
    });
    /* Inline channel editor of channel 2 (BitView's /a/profile_new/*): saves and fragments, for the owner of the channel */
    $router->all("/a/profile_new/(\w+)", function($action) use($engine) {
        $session = $engine->api->session();
        $module = new \VidLii\Modules\User((string)($session["user"]["username"] ?? ""));
        require_once "_includes/init.php";
        while(ob_get_level()) ob_end_clean();
        [$type, $body] = $module->editor($action, $_GET, $_POST, $_FILES, $session, fn($template, $args) => $engine->template($template, $args, true));
        header("Content-Type: ".$type."; charset=utf-8");
        echo $body;
        exit();
    });
    $router->mount("/user", function() use($router, $engine) {
        $channel = function($user, $page) use($engine) {
            if($renamed = $engine->api->renamedTo($user)) { header("Location: /user/".rawurlencode($renamed).($page != "index" ? "/".$page : "")); exit(); }
            if($_SERVER["REQUEST_METHOD"] == "GET" && ($address = $engine->api->channelAddress(rawurldecode($user)))) {
                $query = (string)($_SERVER["QUERY_STRING"] ?? "");
                header("Location: ".$address.($page != "index" ? "/".$page : "").($query != "" ? "?".$query : "")); exit();
            }
            $_GET["user"] = $user;
            $userModule = new \VidLii\Modules\User($user);
            require_once "_includes/init.php";
            if ($_SERVER["REQUEST_METHOD"] == "POST") {
                [$message, $colour] = $userModule->post($_POST, $_FILES, $engine->api->session());
                notification($message, $userModule->handle(), $colour);
            }
            [$template, $args] = $userModule->view($page, $_GET, $engine->api->session());
            $engine->template($template, $args);
        };
        $router->all("/(.*)/(.*)", function($user, $page) use($channel) {
            $_GET["page"] = $page;
            $channel($user, $page);
        });
        $router->all("/(.*)", function($user) use($channel) {
            $channel($user, (isset($_GET["page"]) && $_GET["page"] != "") ? $_GET["page"] : "index");
        });
        $router->get("/", function() use($engine) {
            $session = $engine->api->session();
            if (!empty($session["user"]["id"]) && $session["user"]["displayname"] != "") {
                header("Location: /user/".$session["user"]["displayname"]);
            } else header("Location: /login?next=user");
        });
    });
    $router->all("/login", function() use($api, $engine) {
        $args = []; $session = $api->session();
        $captcha = new \VidLii\Modules\Captcha($api);
        $ip = function_exists("user_ip") ? (string)user_ip() : (string)($_SERVER["REMOTE_ADDR"] ?? "");
        $needCaptcha = $captcha->loginNeeded($ip);
        if(isset($_GET["next"]) && $_GET["next"] != "") $args["next"] = $_GET["next"];
        if(isset($_GET["activate"]) && $_GET["activate"] != "") $args["activate"] = $_GET["activate"];
        if($_SERVER["REQUEST_METHOD"] == "POST") {
            if($session["user"]["id"] >= 0) {
                $args["message"] = "You already signed in";
            } else {
                $username = $_POST["username"] ?? "";
                $password = $_POST["password"] ?? "";
                $remember = (isset($_POST["remember"]) && $_POST["remember"] == "on") ? true : false;

                if($username == "" || $password == "") {
                    $args["message"] = "All fields are required";
                } else if($needCaptcha && !$captcha->verify((string)($_POST["captcha_token"] ?? ""), (string)($_POST["captcha_answer"] ?? ""))) {
                    $args["message"] = "The captcha is wrong, please try again";
                } else {
                    $auth = new \VidLii\API\Auth($_SERVER["DOCUMENT_ROOT"]);
                    $result = $auth->login([
                        "username" => $username,
                        "password" => $password,
                        "remember" => $remember
                    ]);
                    if($result["status"] == 0) {
                        $next = $_GET["next"] ?? "";
                        if(!empty($_GET["activate"])) {
                            header("Location: /activate?code=".urlencode((string)$_GET["activate"]));
                        } else if(trim($next) != "") {
                            header("Location: $next");
                        } else {
                            header("Location: /");
                        }
                    } else {
                        $args["message"] = $result["message"];
                        $captcha->failedLogin($ip, $username);
                        $needCaptcha = $captcha->loginNeeded($ip);
                    }
                }
            }
        } else if($session["user"]["id"] >= 0) {
            header("Location: /");
        }

        $args["captcha"] = $needCaptcha ? $captcha->challenge() : null;
        $engine->template("nouveau/login.html", $args);
    });
    // Captcha picture (/captcha?t=TOKEN) and new challenges (/captcha?new=1), module: src/modules/Captcha.php
    $router->get("/captcha", function() use($api) {
        $captcha = new \VidLii\Modules\Captcha($api);
        header("Cache-Control: no-store");
        if(isset($_GET["new"])) {
            header("Content-Type: application/json");
            echo json_encode($captcha->enabled() ? $captcha->challenge() : new \stdClass()); exit();
        }
        $picture = $captcha->enabled() ? $captcha->image((string)($_GET["t"] ?? "")) : null;
        if($picture === null) { http_response_code(404); exit(); }
        header("Content-Type: image/png");
        echo $picture; exit();
    });
    $router->all("/signup", function() use($api, $engine) {
        $captcha = new \VidLii\Modules\Captcha($api);
        $args = [
            "countries" => $engine->countries(),
            "months" => $engine->months()
        ]; $session = $api->session();

        if($_SERVER["REQUEST_METHOD"] == "POST") {
            if($session["user"]["id"] >= 0) {
                $args["message"] = "You already registered";
            } else {
                $email = $_POST["email"] ?? "";
                $username = $_POST["username"] ?? "";
                $password = $_POST["password"] ?? "";
                $password2 = $_POST["password2"] ?? "";
                $country = $_POST["country"] ?? "US";
                $birthday = ($_POST["year"] ?? "1999")."-".($_POST["month"] ?? "01")."-".($_POST["day"] ?? "01");
                $accept = (isset($_POST["accept"]) && $_POST["accept"] == "on") ? true : false;

                if($email == "" || $username == "" || $password == "" || $password2 == "") {
                    $args["message"] = "All fields are required";
                } else if(!$accept) {
                    $args["message"] = "You must agree with terms";
                } else if(strtolower($password) != strtolower($password2)) {
                    $args["message"] = "Passwords don't match";
                } else if($captcha->enabled() && !$captcha->verify((string)($_POST["captcha_token"] ?? ""), (string)($_POST["captcha_answer"] ?? ""))) {
                    $args["message"] = "The captcha is wrong, please try again";
                } else {
                    $birthDate = new DateTime(\VidLii\VidLii::datetime($birthday));
                    $currentDate = new DateTime("today");
                    $interval = $birthDate->diff($currentDate);
                    $age = $interval->y;
                    if($age < 18) {
                        $args["message"] = "You must be 18 years old to register";
                    } else {
                        $auth = new \VidLii\API\Auth($_SERVER["DOCUMENT_ROOT"]);
                        $result = $auth->register([
                            "username" => $username,
                            "password" => $password,
                            "email" => $email,
                            "country" => $country,
                            "birthday" => $birthday
                        ]);
                        if($result["status"] == 1) {
                            $mailer = new \VidLii\Mailer($api);
                            if($mailer->verification()) {
                                /* the account stays inactive until the link in the e-mail is opened */
                                $site = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] != "off" ? "https" : "http")."://".$_SERVER["HTTP_HOST"];
                                $name = htmlspecialchars($username);
                                $api->db("UPDATE users SET activated = 0 WHERE username = :u", false, ["u" => $name]);
                                if(!$mailer->activation($name, htmlspecialchars($email), $site)) {
                                    $api->db("DELETE FROM users WHERE username = :u", false, ["u" => $name]);
                                    $args["message"] = "We couldn't send the verification e-mail: ".htmlspecialchars($mailer->error);
                                    $args["captcha"] = $captcha->enabled() ? $captcha->challenge() : null;
                                    $engine->template("nouveau/signup.html", $args); exit();
                                }
                            }
                            $result = $auth->login([
                                "username" => $username,
                                "password" => $password,
                                "remember" => true
                            ]);
                            if($result["status"] == 0) {
                                header("Location: /");
                            } else {
                                $args["message"] = $result["message"];
                            }
                        } else {
                            $args["message"] = $result["message"] ?? "Cannot create your account";
                        }
                    }
                }
            }
        } else if($session["user"]["id"] >= 0) {
            header("Location: /");
        }

        $args["captcha"] = $captcha->enabled() ? $captcha->challenge() : null;
        $engine->template("nouveau/signup.html", $args);
    });
    $router->get("/logout", function() {
        require_once "_includes/init.php";
        global $api;
        if(!$_USER->logged_in) {
            redirect("/");
        } else {
            $_USER->logout();
            $api->session(null, "logout");
            redirect((isset($_GET["next"]) && $_GET["next"] != "") ? "/".$_GET["next"] : previous_page());
        }
    });
    $router->get("/playlist", function() {
        global $engine, $session;

        if(isset($_GET["p"]) && $_GET["p"] != "") {
            $id = $_GET["p"]; $playlist = [];
            switch($id) {
                case "WL": {
                    if($session["session"] != -1) {
                        echo "Watch later";
                    } else header("Location: /login?next=playlist?pl=WL");
                    break;
                }
                case "liked": {
                    if($session["session"] != -1) {
                        echo "Liked videos";
                    } else header("Location: /login?next=playlist?pl=WL");
                    break;
                }
                default: {
                    $playlist = new \VidLii\API\Playlist($_SERVER["DOCUMENT_ROOT"]);
                    $playlist_info = $playlist->index(["id" => $id], []);

                    if($playlist_info["status"] == 1) {
                        $playlist_info = $playlist_info["data"];
                        /* echo "<pre>"; print_r($playlist_info); echo "</pre>"; */
                        $engine->template("playlist.html", ["playlist" => $playlist_info]);
                    } else notification("Playlist not found", "/", "red");
                    break;
                }
            }
        } else {
            header("Location: /");
        }
    });
    $router->get("/help/(\d+)", function($helpID) use($api, $engine) {
        $article = $api->db("SELECT * from help where id = $helpID");
        if($article["count"] == 1) {
            $article = $article["data"];
            $parsedown = new \Parsedown();
            $article["content"] = $parsedown->parse($article["content"]);
            $engine->template("help.html", $article);
        } else {
            $feed = new \VidLii\API\Feed($_SERVER["DOCUMENT_ROOT"]);
            $engine->template("nouveau/error.html", ["featured" => $feed->index(["show" => "featured"])]);
        }
    });
    // Account pages (module: src/modules/Account.php)
    $account = function(string $page) use($engine) {
        $module = new \VidLii\Modules\Account();
        if(!$module->signedIn()) { header("Location: /login?next=/$page"); exit(); }
        [$template, $args] = match(strtolower(preg_replace('/^my_/', "", $page))) {
            "channel_setup" => $module->setup($_POST, $_FILES),
            "channel_theme" => $module->theme($_POST, $_FILES),
            "channel_version" => $module->version($_POST),
            "manage_account" => $module->manage($_POST),
            "delete_account" => $module->delete($_POST),
            "profile" => $module->details($_POST, $engine->countries()),
            "playback" => $module->playback($_POST, $_COOKIE),
            default => $module->overview()
        };
        if($template == "redirect") { header("Location: ".$args["to"]); exit(); }
        $engine->template($template, $args);
    };
    // Library pages (module: src/modules/Library.php)
    $library = function(string $page) use($engine) {
        $module = new \VidLii\Modules\Library();
        if(!$module->signedIn() && !in_array(strtolower($page), ["my_quicklist", "my_history"])) { header("Location: /login?next=/$page"); exit(); }
        [$template, $args] = match(strtolower(preg_replace('/^my_/', "", $page))) {
            "favorites" => $module->favorites($_GET),
            "subscriptions" => $module->subscriptions($_GET),
            "playlists" => $module->playlists($_GET, $_POST),
            "quicklist" => $module->quicklist($_POST),
            "history" => $module->history($_GET, $_POST),
            default => $module->videos($_GET)
        };
        if($template == "redirect") { header("Location: ".$args["to"]); exit(); }
        $engine->template($template, $args);
    };
    $router->all("/(channel_setup|channel_theme|channel_version|manage_account|delete_account)", $account);
    $router->all("/my_(\w+)", function($action) use($api, $engine, $account, $library) {
        if(in_array(strtolower($action), ["account", "profile", "playback"])) {
            $account("my_$action");
        } else if(in_array(strtolower($action), ["videos", "favorites", "subscriptions", "playlists", "quicklist", "history"])) {
            $library("my_$action");
        } else if(file_exists("my_$action.php")) {
            include_once "my_$action.php";
        } else {
            $feed = new \VidLii\API\Feed($_SERVER["DOCUMENT_ROOT"]);
            $engine->template("nouveau/error.html", ["featured" => $feed->index(["show" => "featured"])]);
        }
    });
    // Channel analytics (module: src/modules/Analytics.php)
    $router->get("/analytics", function() use($engine) {
        $module = new \VidLii\Modules\Analytics();
        if(!$module->signedIn()) { header("Location: /login?next=/analytics"); exit(); }
        [$template, $args] = $module->show($_GET, $engine->countries());
        if($template == "redirect") { header("Location: ".$args["to"]); exit(); }
        $engine->template($template, $args);
    });
    // Partner settings (module: src/modules/Partner.php)
    $router->all("/partner_settings", function() use($engine) {
        $module = new \VidLii\Modules\Partner();
        if(!$module->signedIn()) { header("Location: /login?next=/partner_settings"); exit(); }
        [$template, $args] = $module->show($_POST, $_FILES);
        if($template == "redirect") { header("Location: ".$args["to"]); exit(); }
        $engine->template($template, $args);
    });
    // Partnership information and application (module: src/modules/Partners.php)
    $router->all("/partners", function() use($engine) {
        $module = new \VidLii\Modules\Partners();
        [$template, $args] = $module->show($_GET, $_POST, $engine->countries());
        if($template == "redirect") { header("Location: ".$args["to"]); exit(); }
        $engine->template($template, $args);
    });
    // Developer API page
    $router->get("/developers", function() use($engine) {
        $engine->template("nouveau/developers.html", []);
    });
    // Inbox (module: src/modules/Inbox.php)
    $router->all("/inbox", function() use($engine) {
        $module = new \VidLii\Modules\Inbox();
        if(!$module->signedIn()) { header("Location: /login?next=/inbox"); exit(); }
        [$template, $args] = $module->show($_GET, $_POST, $_COOKIE);
        if($template == "redirect") { header("Location: ".$args["to"]); exit(); }
        $engine->template($template, $args);
    });
    // Edit a video (module: src/modules/EditVideo.php)
    $router->all("/edit_video", function() use($engine) {
        $module = new \VidLii\Modules\EditVideo();
        if(!$module->signedIn()) { header("Location: /login?next=/my_videos"); exit(); }
        [$template, $args] = $module->show($_GET, $_POST, $_FILES, $engine->categories());
        if($template == "redirect") { header("Location: ".$args["to"]); exit(); }
        if($template == "raw") { echo $args["body"]; exit(); }
        $engine->template($template, $args);
    });
    // Password recovery (module: src/modules/Recovery.php)
    $router->all("/forgot_password", function() use($engine) {
        $module = new \VidLii\Modules\Recovery();
        $site = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] != "off" ? "https" : "http")."://".$_SERVER["SERVER_NAME"];
        [$template, $args] = $module->show($_GET, $_POST, $site);
        if($template == "redirect") { header("Location: ".$args["to"]); exit(); }
        $engine->template($template, $args);
    });
    // Search results (module: src/modules/Search.php)
    $router->get("/results", function() use($engine) {
        $module = new \VidLii\Modules\Search();
        [$template, $args] = $module->show($_GET);
        $engine->template($template, $args);
    });
    // Testlii experiments (module: src/modules/Testlii.php)
    $router->get("/testlii", function() use($engine) {
        $module = new \VidLii\Modules\Testlii();
        [$template, $args] = $module->show($_GET, $_COOKIE);
        $engine->template($template, $args);
    });
    // Upload page (module: src/modules/Upload.php)
    $router->all("/upload", function() use($engine) {
        $module = new \VidLii\Modules\Upload();
        if(!$module->signedIn()) { header("Location: /login?next=".urlencode($_SERVER["REQUEST_URI"] ?? "/upload")); exit(); }
        [$template, $args] = $module->show($_GET, $engine->categories());
        if($template == "redirect") { header("Location: ".$args["to"]); exit(); }
        $engine->template($template, $args);
    });
    // Watch page (module: src/modules/Watch.php)
    $router->all("/watch", function() use($engine) {
        require_once "_includes/init.php";
        if(isset($_COOKIE["old"]) && (bool)$_COOKIE["old"]) { include_once "watchz.php"; return; }
        [$template, $args] = (new \VidLii\Modules\Watch())->show($_GET, $_COOKIE);
        if($template == "redirect") {
            if(!empty($args["notice"])) notification($args["notice"], $args["to"], "red");
            header("Location: ".$args["to"]); exit();
        }
        header("Permissions-Policy: unload=(self)"); // JW Player still listens for "unload"
        $engine->template($template, $args);
    });
    // Video response, themes, friends, termination and activation (modules: Response.php, Themes.php, Friends.php, Account.php)
    $redirect = function(array $args, string $default = "/") {
        require_once "_includes/init.php";
        if(!empty($args["notice"])) notification($args["notice"], $args["to"], $args["colour"] ?? "red");
        if(array_key_exists("cookie", $args)) setcookie("css", (string)$args["cookie"], $args["cookie"] === null ? time() - 3600 : time() + 86400 * 31, "/");
        if(!empty($args["logout"])) setcookie("session", "", time() - 3600, "/");
        header("Location: ".$args["to"]);
        exit();
    };
    // Staff panel (module: Admin.php); the old ajax endpoints and maintenance scripts stay as plain includes
    $router->all("/admin/(ajax|_scripts)/([a-z_]+)", function($dir, $script) {
        include_once "admin/$dir/$script.php";
    });
    $router->all("/admin/?([a-z_]*)", function($page) use($engine, $redirect) {
        require_once "_includes/init.php";
        $module = new \VidLii\Modules\Admin();
        [$template, $args] = $module->show($page, $_GET, $_POST, $_FILES);
        if($template == "redirect") $redirect($args);
        $engine->template($template, $args);
    });
    $router->all("/post_response", function() use($engine, $redirect) {
        require_once "_includes/init.php";
        $module = new \VidLii\Modules\Response();
        if(!$module->signedIn()) { header("Location: /login"); exit(); }
        [$template, $args] = $module->show($_GET, $_POST);
        if($template == "redirect") $redirect($args);
        $engine->template($template, $args);
    });
    $router->all("/themes", function() use($engine, $redirect) {
        require_once "_includes/init.php";
        $module = new \VidLii\Modules\Themes();
        [$template, $args] = $module->show($_GET, $_POST, $_FILES, $_COOKIE);
        if($template == "redirect") $redirect($args);
        $engine->template($template, $args);
    });
    $router->get("/friends", function() use($engine, $redirect) {
        require_once "_includes/init.php";
        $module = new \VidLii\Modules\Friends();
        if(!$module->signedIn()) { header("Location: /login"); exit(); }
        [$template, $args] = $module->show($_GET);
        if($template == "redirect") $redirect($args);
        $engine->template($template, $args);
    });
    $router->all("/terminate", function() use($engine, $redirect) {
        require_once "_includes/init.php";
        $module = new \VidLii\Modules\Account();
        if(!$module->signedIn()) { header("Location: /login"); exit(); }
        [$template, $args] = $module->terminate($_GET, $_POST);
        if($template == "redirect") $redirect($args);
        $engine->template($template, $args);
    });
    $router->all("/activate", function() use($redirect) {
        [$template, $args] = (new \VidLii\Modules\Account())->activate((string)($_GET["code"] ?? ""));
        $redirect($args);
    });
    // RSS feed
    $router->get("/feed/(.*).xml", function(string $user) {
        $rss = new \VidLii\RSS($_SERVER["DOCUMENT_ROOT"]);
        $rss->show($user);
    });
    // Monthly video contest (module: src/modules/Contest.php)
    $router->get("/contest", function() use($engine) {
        require_once "_includes/init.php";
        global $api;
        [$template, $args] = (new \VidLii\Modules\Contest())->show($api->session(), user_ip(), isTorRequest());
        $engine->template($template, $args);
    });
    // Admin election (module: src/modules/Election.php)
    $router->all("/election", function() use($engine) {
        require_once "_includes/init.php";
        global $api;
        [$template, $args] = (new \VidLii\Modules\Election())->show($_GET, $_POST, $api->session());
        $engine->template($template, $args);
    });
    // Embeddable player (module: src/modules/Embed.php); standalone page, no site layout
    $router->get("/embed", function() use($engine) {
        [$template, $args] = (new \VidLii\Modules\Embed())->show($_GET, $_COOKIE);
        $engine->template($template, $args);
    });
    // Featured and being watched videos (module: src/modules/Special.php)
    $router->get("/special_videos", function() use($engine) {
        [$template, $args] = (new \VidLii\Modules\Special())->show($_GET, $engine->categories());
        $engine->template($template, $args);
    });
    $router->all("/(.*)", function($url) {
        global $api, $engine;

        $url_chk = strtolower($url); $urls = str_contains($url, "/") ? explode("/", $url) : [$url];
        $static_page = "static/pages/$url.md";
        $system_page = "$url.php";
        $handle_type = 0;

        /* /c/alias and /@alias belong to partners, moderators and administrators; /@name also reaches any channel by its display name */
        if($urls[0] == "c" && count($urls) > 1) {
            $handle_type = 1;
            unset($urls[0]); $urls = array_values($urls);
            $owner = $api->aliasOwner($urls[0], 1);
            $urls[0] = ($owner && $api->ranked($owner)) ? $owner["username"] : "";
        } else if($urls[0] != "" && $urls[0][0] == "@") {
            $handle_type = 2;
            $urls[0] = substr($urls[0], 1);
            $owner = $api->aliasOwner($urls[0], 2);
            if($owner && $api->ranked($owner)) $urls[0] = $owner["username"];
        }

        $profile_page = $urls[0] != "" && (bool)$api->db("SELECT count(*) FROM users WHERE username = :u OR displayname = :u", false, ["u" => $urls[0]])["data"]["count(*)"];

        if($profile_page && $handle_type == 0 && $_SERVER["REQUEST_METHOD"] == "GET" && ($address = $api->channelAddress($urls[0]))) {
            $query = (string)($_SERVER["QUERY_STRING"] ?? "");
            header("Location: ".$address.(isset($urls[1]) ? "/".implode("/", array_slice($urls, 1)) : "").($query != "" ? "?".$query : "")); exit();
        }

        if($profile_page) {
            $_GET["user"] = $urls[0];
            $_GET["page"] = (count($urls) > 1) ? $urls[1] : "index";
            $userModule = new \VidLii\Modules\User($_GET["user"]);
            require_once "_includes/init.php";
            if ($_SERVER["REQUEST_METHOD"] == "POST") {
                [$message, $colour] = $userModule->post($_POST, $_FILES, $engine->api->session());
                notification($message, $userModule->handle(), $colour);
            }
            [$template, $args] = $userModule->view($_GET["page"], $_GET, $engine->api->session());
            $engine->template($template, $args);
        } else if(file_exists($static_page)) {
            $content = file_get_contents($static_page);
            $title = preg_split('#\r?\n#', ltrim($content), 2)[0];
            if($title[0] == ';' || $title[0] == '#') {
                if($title[0] == ';') $content = preg_replace('/^.+\n/', '', $content);
                $title = substr($title, 1, strlen($title));
            } else {
                $title = "Static";
            }

            $engine->template("page.html", ["title" => $title, "content" => $content, "page_type" => "Static"]);
        } else {
            if(file_exists($system_page)) include_once $system_page;
            else if($handle_type == 0 && ($renamed = $api->renamedTo($urls[0]))) {
                header("Location: /user/".rawurlencode($renamed).(isset($urls[1]) ? "/".$urls[1] : "")); exit();
            } else {
                $feed = new \VidLii\API\Feed($_SERVER["DOCUMENT_ROOT"]);
                $engine->template("nouveau/error.html", ["featured" => $feed->index(["show" => "featured"])]);
            }
        }
    });
    $router->run();
?>