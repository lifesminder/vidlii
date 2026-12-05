<?php
    /**
     * VidLii
     * (c) LifesMinder
     *
     * Database schema
     */

    namespace VidLii;

    use Doctrine\DBAL\Schema\Column;
    use Doctrine\DBAL\Schema\DefaultExpression\CurrentTimestamp;
    use Doctrine\DBAL\Schema\Index;
    use Doctrine\DBAL\Schema\Index\IndexType;
    use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
    use Doctrine\DBAL\Schema\Table;

    class Schema {
        /**
         * Column: [type, length?, "null" => bool, "default" => value, "auto" => bool, "comment" => text, "charset" => name, "collation" => name]
         * Index: name => [[columns], "unique"|"fulltext"?]
         * Notes: tinyint(1) is "boolean" and mediumint is "integer", because DBAL has no such types
         */
        private const TABLES = [
            "achievement_text" => [
                "columns" => [
                    "name" => ["string", 64],
                    "text" => ["string", 1000],
                    "amount" => ["integer"],
                ],
                "primary" => ["name"],
            ],
            "achievement_users" => [
                "columns" => [
                    "username" => ["string", 20],
                    "name" => ["string", 64],
                    "type" => ["string", 12, "comment" => "s,v"],
                    "ach_date" => ["date_immutable"],
                    "closed" => ["boolean", "default" => 0],
                ],
                "indexes" => [
                    "username" => [["username", "name"], "unique"],
                    "username_2" => [["username"]],
                    "type" => [["type"]],
                ],
            ],
            "activations" => [
                "columns" => [
                    "username" => ["string", 20],
                    "secret" => ["string", 100],
                ],
                "primary" => ["username"],
            ],
            "applications" => [
                "columns" => [
                    "username" => ["string", 32],
                    "name" => ["string", 256],
                    "birthday" => ["date_immutable"],
                    "country" => ["string", 5],
                    "what" => ["string", 500],
                    "why" => ["string", 500],
                    "date" => ["datetime_immutable"],
                    "accepted" => ["boolean", "default" => 0],
                    "review_time" => ["integer"],
                ],
                "primary" => ["username"],
            ],
            "badboys" => [
                "engine" => "MyISAM",
                "columns" => [
                    "ip" => ["string", 64],
                    "submit_date" => ["datetime_immutable", "default" => "CURRENT_TIMESTAMP"],
                    "username" => ["string", 33, "default" => ""],
                    "agent" => ["string", 315, "default" => ""],
                ],
                "indexes" => [
                    "ip" => [["ip", "submit_date"], "unique"],
                ],
            ],
            "ban_reasons" => [
                "columns" => [
                    "id" => ["integer", "auto" => true],
                    "reason" => ["string", 255],
                ],
                "primary" => ["id"],
            ],
            "blog" => [
                "columns" => [
                    "id" => ["integer", "auto" => true],
                    "title" => ["string", 256],
                    "content" => ["text", 16777215],
                    "date" => ["datetime_immutable"],
                ],
                "primary" => ["id"],
            ],
            "bulletins" => [
                "columns" => [
                    "id" => ["integer", "auto" => true],
                    "content" => ["string", 500],
                    "by_user" => ["string", 20],
                    "date" => ["datetime_immutable"],
                ],
                "primary" => ["id"],
                "indexes" => [
                    "by_user" => [["by_user"]],
                ],
            ],
            "channel_banners" => [
                "columns" => [
                    "username" => ["string", 20],
                    "links" => ["text", 65535, "charset" => "utf8mb3", "collation" => "utf8mb3_bin"],
                ],
                "primary" => ["username"],
            ],
            "channel_comments" => [
                "columns" => [
                    "id" => ["integer", "auto" => true],
                    "on_channel" => ["string", 20],
                    "by_user" => ["string", 20],
                    "comment" => ["string", 500],
                    "date" => ["datetime_immutable"],
                    "seen" => ["boolean", "default" => 0],
                ],
                "primary" => ["id"],
                "indexes" => [
                    "on_channel" => [["on_channel"]],
                ],
            ],
            "contest_entries" => [
                "columns" => [
                    "url" => ["string", 11],
                    "votes" => ["integer"],
                ],
                "primary" => ["url"],
            ],
            "contest_votes" => [
                "columns" => [
                    "url" => ["string", 11],
                    "ip" => ["string", 128],
                ],
                "primary" => ["ip"],
            ],
            "converting" => [
                "columns" => [
                    "url" => ["string", 11],
                    "uploaded_on" => ["datetime_immutable"],
                    "convert_status" => ["boolean", "default" => 0],
                    "queue" => ["integer"],
                ],
                "primary" => ["url"],
                "indexes" => [
                    "uploaded_on" => [["uploaded_on"]],
                ],
            ],
            "election_applications" => [
                "columns" => [
                    "username" => ["string", 20],
                    "why" => ["text", 65535],
                    "birthday" => ["datetime_immutable", "null" => true],
                    "banned" => ["boolean", "default" => 0],
                    "partnered" => ["boolean", "default" => 0],
                    "deleted" => ["boolean", "default" => 0],
                    "conceded" => ["boolean", "default" => 0],
                    "votes" => ["integer", "default" => 0],
                ],
                "primary" => ["username"],
            ],
            "election_votes" => [
                "columns" => [
                    "voter" => ["string", 20],
                    "candidate" => ["string", 20],
                ],
                "primary" => ["voter"],
            ],
            "feature_suggestions" => [
                "columns" => [
                    "id" => ["integer", "auto" => true],
                    "title" => ["string", 128],
                    "description" => ["string", 1000],
                    "from_user" => ["string", 20],
                    "votes" => ["integer", "default" => 0],
                ],
                "primary" => ["id"],
            ],
            "cron_jobs" => [
                "columns" => [
                    "id" => ["integer", "auto" => true],
                    "name" => ["string", 128],
                    "schedule" => ["string", 64],
                    "command" => ["text", 65535],
                    "enabled" => ["boolean", "default" => 1],
                    "last_run" => ["integer", "null" => true],
                    "last_status" => ["string", 255, "null" => true],
                ],
                "primary" => ["id"],
            ],
            "forgot_password" => [
                "columns" => [
                    "username" => ["string", 20],
                    "code" => ["string", 50],
                ],
                "primary" => ["username"],
            ],
            "friends" => [
                "columns" => [
                    "id" => ["integer", "auto" => true],
                    "friend_1" => ["string", 20],
                    "friend_2" => ["string", 20],
                    "by_user" => ["string", 20],
                    "status" => ["integer", "default" => 0],
                    "sent_on" => ["datetime_immutable"],
                    "seen" => ["boolean", "default" => 0],
                ],
                "primary" => ["id"],
                "indexes" => [
                    "friend_1" => [["friend_1", "friend_2"], "unique"],
                    "friend_1_2" => [["friend_1"]],
                    "friend_2" => [["friend_2"]],
                    "sent_on" => [["sent_on"]],
                    "friend_1_3" => [["friend_1", "friend_2", "status"]],
                ],
            ],
            "help" => [
                "columns" => [
                    "id" => ["integer", "auto" => true],
                    "guid" => ["string", 128, "null" => true],
                    "title" => ["text", 65535, "null" => true],
                    "content" => ["text", 16777215],
                    "published" => ["datetime_immutable", "default" => "CURRENT_TIMESTAMP"],
                    "modified" => ["datetime_immutable", "default" => "CURRENT_TIMESTAMP"],
                ],
                "primary" => ["id"],
            ],
            "iprange_bans" => [
                "columns" => [
                    "bid" => ["integer", "auto" => true],
                    "ip_range" => ["string", 255],
                ],
                "primary" => ["bid"],
            ],
            "mentions" => [
                "columns" => [
                    "video" => ["integer", "null" => true],
                    "channel" => ["string", 20, "null" => true],
                    "type" => ["integer"],
                    "date" => ["datetime_immutable"],
                    "username" => ["string", 20],
                    "seen" => ["boolean", "default" => 0],
                ],
                "indexes" => [
                    "comment" => [["video", "username"], "unique"],
                    "channel" => [["channel", "username"], "unique"],
                ],
            ],
            "most_subscribed_month" => [
                "columns" => [
                    "username" => ["string", 20],
                    "amount" => ["integer"],
                ],
                "primary" => ["username"],
            ],
            "most_subscribed_week" => [
                "columns" => [
                    "username" => ["string", 20],
                    "amount" => ["integer"],
                ],
                "primary" => ["username"],
            ],
            "most_viewed_month" => [
                "columns" => [
                    "username" => ["string", 20],
                    "amount" => ["integer"],
                ],
                "primary" => ["username"],
            ],
            "most_viewed_week" => [
                "columns" => [
                    "username" => ["string", 20],
                    "amount" => ["integer"],
                ],
                "primary" => ["username"],
            ],
            "options" => [
                "columns" => [
                    "option_name" => ["string", 50],
                    "value" => ["text", 65535],
                ],
                "primary" => ["option_name"],
            ],
            "playlists" => [
                "columns" => [
                    "purl" => ["string", 11],
                    "status" => ["boolean", "default" => 1],
                    "title" => ["string", 128],
                    "description" => ["text", 65535],
                    "created_by" => ["string", 32],
                    "thumbnail" => ["string", 11],
                    "created_on" => ["datetime_immutable"],
                ],
                "primary" => ["purl"],
                "indexes" => [
                    "title" => [["title", "created_by"], "unique"],
                ],
            ],
            "playlists_videos" => [
                "columns" => [
                    "url" => ["string", 11],
                    "purl" => ["string", 11],
                    "position" => ["integer"],
                ],
                "indexes" => [
                    "url" => [["url", "purl"], "unique"],
                ],
            ],
            "private_messages" => [
                "columns" => [
                    "id" => ["integer", "auto" => true],
                    "from_user" => ["string", 32],
                    "to_user" => ["string", 32],
                    "message" => ["string", 10000],
                    "subject" => ["string", 256, "default" => ""],
                    "date_sent" => ["datetime_immutable"],
                    "seen" => ["integer", "default" => 0],
                ],
                "primary" => ["id"],
                "indexes" => [
                    "from_user" => [["from_user"]],
                    "to_user" => [["to_user"]],
                    "seen" => [["seen"]],
                ],
            ],
            "recently_viewed" => [
                "columns" => [
                    "url" => ["string", 11],
                    "time_viewed" => ["datetime_immutable"],
                ],
                "primary" => ["url"],
            ],
            "replies" => [
                "columns" => [
                    "id" => ["integer"],
                    "for_user" => ["string", 20],
                    "seen" => ["boolean", "default" => 0],
                ],
            ],
            "reports" => [
                "columns" => [
                    "id" => ["integer", "auto" => true],
                    "report_from" => ["integer"],
                    "report_to" => ["integer"],
                    "report_type" => ["string", 255, "null" => true],
                    "report_description" => ["text", 65535, "null" => true],
                    "reported" => ["datetime_immutable", "default" => "CURRENT_TIMESTAMP"],
                ],
                "primary" => ["id"],
            ],
            "sessions" => [
                "columns" => [
                    "id" => ["integer", "auto" => true],
                    "session" => ["string", 255],
                    "user" => ["integer"],
                    "ip" => ["string", 255],
                    "remembered" => ["integer", "default" => 0],
                    "first_access" => ["datetime_immutable", "default" => "CURRENT_TIMESTAMP"],
                    "last_access" => ["datetime_immutable", "default" => "CURRENT_TIMESTAMP"],
                    "browser" => ["text", 65535, "null" => true],
                ],
                "primary" => ["id"],
            ],
            "captcha_challenges" => [
                "columns" => [
                    "token" => ["string", 32],
                    "answer" => ["string", 16],
                    "created" => ["integer"],
                ],
                "primary" => ["token"],
            ],
            "settings" => [
                "columns" => [
                    "name" => ["string", 64],
                    "value" => ["text", 16777215],
                ],
                "primary" => ["name"],
            ],
            "pages" => [
                "columns" => [
                    "id" => ["integer", "auto" => true],
                    "slug" => ["string", 128],
                    "title" => ["string", 255],
                    "content" => ["text", 16777215],
                    "visible" => ["boolean", "default" => 1],
                    "published" => ["datetime_immutable"],
                    "modified" => ["datetime_immutable"],
                ],
                "primary" => ["id"],
                "indexes" => [
                    "slug" => [["slug"], "unique"],
                ],
            ],
            "strikes" => [
                "columns" => [
                    "username" => ["string", 20],
                    "issued_by" => ["string", 20],
                    "issued_on" => ["integer"],
                    "video_links" => ["text", 65535],
                    "comment" => ["text", 65535],
                ],
                "indexes" => [
                    "issued_by" => [["issued_by"]],
                    "username" => [["username"]],
                ],
            ],
            "subscriptions" => [
                "columns" => [
                    "id" => ["integer", "auto" => true],
                    "subscriber" => ["string", 32],
                    "subscription" => ["string", 32],
                    "submit_date" => ["datetime_immutable", "default" => "CURRENT_TIMESTAMP"],
                    "source" => ["string", 11, "default" => ""],
                ],
                "primary" => ["id"],
            ],
            "terminations" => [
                "columns" => [
                    "username" => ["string", 20],
                    "secret" => ["string", 100],
                    "issued" => ["integer"],
                ],
                "primary" => ["username"],
            ],
            "themes" => [
                "columns" => [
                    "url" => ["string", 20],
                    "title" => ["string", 101],
                    "description" => ["string", 1100],
                    "category" => ["integer"],
                    "logged_in" => ["integer"],
                    "header" => ["integer"],
                    "chrome" => ["boolean"],
                    "firefox" => ["boolean"],
                    "edge" => ["boolean"],
                    "internet" => ["boolean"],
                    "opera" => ["boolean"],
                    "owner" => ["string", 20],
                    "upload_date" => ["datetime_immutable"],
                    "installs" => ["integer"],
                    "accepted" => ["boolean"],
                ],
                "primary" => ["url"],
                "indexes" => [
                    "title" => [["title", "description"], "fulltext"],
                ],
            ],
            "uploads" => [
                "columns" => [
                    "url" => ["string", 11],
                    "type" => ["boolean", "comment" => "0 = Upload, 1 = Change"],
                    "user" => ["string", 50],
                    "filesize" => ["integer"],
                    "filetype" => ["string", 50],
                    "modified" => ["string", 50],
                    "token" => ["string", 11],
                ],
                "primary" => ["url"],
                "indexes" => [
                    "size" => [["filesize"]],
                ],
            ],
            "users" => [
                "columns" => [
                    "id" => ["integer", "auto" => true],
                    "username" => ["string", 32],
                    "displayname" => ["string", 32],
                    "email" => ["string", 128],
                    "password" => ["string", 256],
                    "reg_date" => ["datetime_immutable"],
                    "last_login" => ["datetime_immutable"],
                    "strikes" => ["boolean", "default" => 0],
                    "videos_watched" => ["integer", "default" => 0],
                    "channel_views" => ["integer", "default" => 0],
                    "channel_comments" => ["integer", "default" => 0],
                    "video_views" => ["integer", "default" => 0],
                    "videos" => ["integer", "default" => 0],
                    "favorites" => ["integer", "default" => 0],
                    "subscribers" => ["integer", "default" => 0],
                    "subscriptions" => ["integer", "default" => 0],
                    "friends" => ["integer", "default" => 0],
                    "birthday" => ["date_immutable"],
                    "country" => ["string", 5, "default" => ""],
                    "website" => ["string", 128, "default" => ""],
                    "about" => ["string", 500, "null" => true],
                    "avatar" => ["blob", 16777215, "null" => true],
                    "cover" => ["blob", 16777215, "null" => true],
                    "bg_version" => ["integer", "default" => 1],
                    "banner_version" => ["integer", "default" => 1],
                    "channel_type" => ["integer", "default" => 0],
                    "banned" => ["boolean", "default" => 0],
                    "privacy" => ["boolean", "default" => 0, "comment" => "#0 = Public #1 = Unlisted #2 = Friends"],
                    "ban_reasons" => ["string", 50, "default" => ""],
                    "1st_latest_ip" => ["string", 128],
                    "2nd_latest_ip" => ["string", 128, "default" => ""],
                    "last_username_update" => ["integer", "default" => 0],
                    "bg" => ["string", 6, "default" => "ffffff"],
                    "chn_radius" => ["integer", "default" => 0],
                    "avt_radius" => ["integer", "null" => true, "default" => 0],
                    "nav" => ["string", 6, "default" => "89857F"],
                    "h_head" => ["string", 6, "default" => "666666"],
                    "h_head_fnt" => ["string", 6, "default" => "ffffff"],
                    "h_in" => ["string", 6, "default" => "eeeeee"],
                    "h_in_fnt" => ["string", 6, "default" => "6d6d6d"],
                    "n_head" => ["string", 6, "default" => "666666"],
                    "n_head_fnt" => ["string", 6, "default" => "ffffff"],
                    "n_in" => ["string", 6, "default" => "ffffff"],
                    "n_in_fnt" => ["string", 6, "default" => "000000"],
                    "links" => ["string", 6, "default" => "89857F"],
                    "font" => ["integer", "default" => 0],
                    "b_avatar" => ["string", 7, "default" => "999999"],
                    "connect" => ["string", 32, "default" => ""],
                    "c_subscriber" => ["boolean", "default" => 1],
                    "c_subscription" => ["boolean", "default" => 1],
                    "c_friend" => ["boolean", "default" => 1],
                    "c_featured" => ["boolean", "default" => 1],
                    "featured_n_url" => ["string", 32, "default" => ""],
                    "featured_s_url" => ["string", 32, "default" => ""],
                    "snow" => ["boolean", "default" => 0],
                    "mondo" => ["boolean", "default" => 0],
                    "c_videos" => ["boolean", "default" => 1],
                    "c_favorites" => ["boolean", "default" => 1],
                    "c_comments" => ["boolean", "default" => 1],
                    "c_featured_playlists" => ["boolean", "default" => 0],
                    "c_featured_channels" => ["boolean", "default" => 0],
                    "c_recent" => ["boolean", "default" => 1],
                    "c_playlists" => ["boolean", "default" => 0],
                    "playlists" => ["string", 256, "default" => ""],
                    "featured_channels" => ["string", 256, "default" => ""],
                    "bg_position" => ["integer", "default" => 0],
                    "bg_repeat" => ["integer", "null" => true, "default" => 0],
                    "bg_fixed" => ["integer", "default" => 0],
                    "bg_stretch" => ["integer", "default" => 0],
                    "h_trans" => ["integer", "default" => 0],
                    "n_trans" => ["integer", "null" => true, "default" => 0],
                    "channel_title" => ["string", 128, "null" => true],
                    "channel_description" => ["string", 2500, "null" => true],
                    "channel_tags" => ["string", 256, "null" => true],
                    "channel_homepage" => ["text", 65535, "null" => true],
                    "i_name" => ["string", 128, "null" => true, "default" => ""],
                    "i_occupation" => ["string", 128, "default" => ""],
                    "i_schools" => ["string", 128, "default" => ""],
                    "i_interests" => ["string", 128, "default" => ""],
                    "i_movies" => ["string", 128, "default" => ""],
                    "i_music" => ["string", 128, "default" => ""],
                    "i_books" => ["string", 128, "default" => ""],
                    "a_name" => ["boolean", "default" => 1],
                    "a_website" => ["boolean", "default" => 1],
                    "a_description" => ["boolean", "default" => 1],
                    "a_occupation" => ["boolean", "default" => 1],
                    "a_schools" => ["boolean", "default" => 1],
                    "a_interests" => ["boolean", "default" => 1],
                    "a_movies" => ["boolean", "default" => 1],
                    "a_music" => ["boolean", "default" => 1],
                    "a_books" => ["boolean", "null" => true, "default" => 1],
                    "a_last" => ["boolean", "default" => 1],
                    "a_reg" => ["boolean", "default" => 1],
                    "a_subs" => ["boolean", "default" => 1],
                    "a_subs2" => ["boolean", "default" => 0],
                    "a_country" => ["boolean", "default" => 1],
                    "a_age" => ["boolean", "default" => 1],
                    "ra_comments" => ["boolean", "default" => 1],
                    "ra_favorites" => ["boolean", "null" => true, "default" => 1],
                    "ra_friends" => ["boolean", "default" => 1],
                    "activated" => ["boolean", "default" => 1],
                    "channel_comment_privacy" => ["boolean", "default" => 0],
                    "can_friend" => ["boolean", "default" => 1],
                    "can_mention" => ["boolean", "default" => 1],
                    "can_message" => ["boolean", "default" => 1],
                    "featured_title" => ["string", 64, "default" => ""],
                    "theme" => ["integer", "default" => 0],
                    "default_view" => ["boolean", "default" => 0],
                    "c_all" => ["boolean", "default" => 1],
                    "channel_version" => ["integer", "default" => 1],
                    "subscriber_d" => ["boolean", "default" => 0],
                    "subscription_d" => ["boolean", "default" => 0],
                    "friends_d" => ["boolean", "default" => 0],
                    "featured_d" => ["boolean", "default" => 1],
                    "channel_d" => ["boolean", "default" => 1],
                    "recent_d" => ["boolean", "default" => 1],
                    "c_custom" => ["boolean", "default" => 0],
                    "custom_d" => ["boolean", "default" => 1],
                    "modules_vertical_r" => ["string", 24, "default" => "cu,re,ft,s2,s1,fr,co"],
                    "modules_vertical_l" => ["string", 24, "default" => "cu,re,ft,s2,s1,fr,co"],
                    "custom" => ["string", 1024, "default" => ""],
                    "partner" => ["boolean", "default" => 0],
                    "nouveau" => ["boolean", "default" => 0],
                    "is_admin" => ["boolean", "default" => 0],
                    "is_mod" => ["boolean", "default" => 0],
                    "shadowbanned" => ["boolean", "default" => 0],
                    "adsense" => ["string", 100, "default" => ""],
                ],
                "primary" => ["id"],
                "indexes" => [
                    "displayname" => [["displayname"]],
                    "shadowbanned" => [["shadowbanned"]],
                    "username" => [["username"]],
                ],
            ],
            "users_block" => [
                "columns" => [
                    "blocker" => ["string", 20],
                    "blocked" => ["string", 20],
                ],
                "indexes" => [
                    "blocker" => [["blocker"]],
                    "blocked" => [["blocked"]],
                ],
            ],
            "user_handles" => [
                "columns" => [
                    "alias" => ["string", 48],
                    "alias_type" => ["integer", "default" => 0],
                    "user_id" => ["integer"],
                    "featured" => ["boolean", "default" => 0]
                ],
                "indexes" => [
                    "alias" => [["alias", "alias_type"]],
                    "user_id" => [["user_id"]],
                ],
            ],
            "users_remembers" => [
                "columns" => [
                    "uid" => ["string", 20],
                    "code" => ["string", 32],
                    "browser" => ["string", 16],
                    "last_login" => ["date_immutable"],
                ],
            ],
            "videos" => [
                "columns" => [
                    "url" => ["string", 11],
                    "file" => ["string", 80],
                    "hd" => ["boolean"],
                    "title" => ["string", 100],
                    "description" => ["string", 1000, "default" => ""],
                    "tags" => ["string", 250, "default" => ""],
                    "category" => ["integer", "default" => 1],
                    "privacy" => ["boolean", "default" => 0, "comment" => "0 = Pub, 1 = Pri, 2 = Unli"],
                    "uploaded_by" => ["string", 32],
                    "uploaded_on" => ["datetime_immutable"],
                    "thumbnail" => ["blob", 16777215, "null" => true],
                    "views" => ["integer", "default" => 0],
                    "displayviews" => ["integer", "default" => 0],
                    "watched" => ["integer", "default" => 0],
                    "comments" => ["integer", "default" => 0],
                    "responses" => ["integer", "default" => 0],
                    "favorites" => ["integer", "default" => 0],
                    "1_star" => ["integer", "default" => 0],
                    "2_star" => ["integer", "default" => 0],
                    "3_star" => ["integer", "default" => 0],
                    "4_star" => ["integer", "default" => 0],
                    "5_star" => ["integer", "default" => 0],
                    "length" => ["integer", "default" => 0],
                    "s_comments" => ["boolean", "default" => 1],
                    "s_ratings" => ["boolean", "default" => 1],
                    "s_responses" => ["boolean", "default" => 1],
                    "s_related" => ["boolean", "default" => 1],
                    "featured" => ["boolean", "default" => 0],
                    "frontpage" => ["boolean", "default" => 0],
                    "most_popular" => ["boolean", "default" => 1],
                    "banned_uploader" => ["boolean", "default" => 0],
                    "shadowbanned_uploader" => ["boolean", "default" => 0],
                    "status" => ["boolean", "default" => 1],
                    "thumbs" => ["boolean", "default" => -1],
                    "show_ads" => ["boolean", "default" => 1],
                ],
                "primary" => ["url"],
                "indexes" => [
                    "uploaded_by" => [["uploaded_by"]],
                    "featured" => [["featured"]],
                    "uploaded_on" => [["uploaded_on"]],
                    "privacy" => [["privacy", "banned_uploader", "shadowbanned_uploader", "status"]],
                    "FullText" => [["title", "description", "tags"], "fulltext"],
                    "FullText2" => [["title", "description"], "fulltext"],
                    "title" => [["title"], "fulltext"],
                ],
            ],
            "videos_deleted" => [
                "columns" => [
                    "id" => ["string", 11],
                ],
                "primary" => ["id"],
            ],
            "videos_flags" => [
                "columns" => [
                    "url" => ["string", 11],
                    "by_user" => ["string", 20],
                    "reason" => ["integer"],
                    "submit_on" => ["datetime_immutable"],
                ],
                "indexes" => [
                    "url" => [["url", "by_user"], "unique"],
                ],
            ],
            "videos_schedule" => [
                "columns" => [
                    "id" => ["string", 11],
                    "date" => ["datetime_immutable"],
                ],
                "primary" => ["id"],
            ],
            "videos_views" => [
                "columns" => [
                    "vid" => ["string", 11],
                    "views" => ["smallint"],
                    "submit_date" => ["date_immutable", "default" => "0000-00-00"],
                    "source" => ["string", 64],
                ],
                "indexes" => [
                    "vid" => [["vid", "submit_date", "source"], "unique"],
                    "views" => [["views"]],
                ],
            ],
            "videos_watched" => [
                "columns" => [
                    "vid" => ["string", 11],
                    "watchtime" => ["integer"],
                    "submit_date" => ["date_immutable"],
                ],
                "indexes" => [
                    "vid" => [["vid", "submit_date"], "unique"],
                    "watchtime" => [["watchtime"]],
                ],
            ],
            "video_comments" => [
                "columns" => [
                    "id" => ["integer", "auto" => true],
                    "url" => ["string", 11],
                    "comment" => ["text", 16777215],
                    "by_user" => ["string", 20],
                    "date_sent" => ["datetime_immutable"],
                    "rating" => ["integer", "default" => 0],
                    "has_replies" => ["boolean", "default" => 0],
                    "reply_to" => ["integer", "default" => 0],
                    "seen" => ["boolean", "default" => 0],
                    "raters" => ["string", 10000, "default" => ""],
                ],
                "primary" => ["id"],
                "indexes" => [
                    "url" => [["url"]],
                    "reply_to" => [["reply_to"]],
                    "seen" => [["seen"]],
                    "date_sent" => [["date_sent"]],
                    "by_user" => [["by_user"]],
                    "rating" => [["rating"]],
                ],
            ],
            "video_favorites" => [
                "columns" => [
                    "url" => ["string", 11],
                    "favorite_by" => ["string", 20],
                    "date" => ["datetime_immutable"],
                ],
                "indexes" => [
                    "url" => [["url", "favorite_by"], "unique"],
                    "date" => [["date"]],
                    "favorite_by" => [["favorite_by"]],
                ],
            ],
            "video_ratings" => [
                "columns" => [
                    "url" => ["string", 11],
                    "user_rated" => ["string", 20],
                    "stars" => ["boolean"],
                    "submit_date" => ["datetime_immutable", "default" => "CURRENT_TIMESTAMP"],
                ],
                "indexes" => [
                    "url" => [["url", "user_rated"], "unique"],
                ],
            ],
            "video_responses" => [
                "columns" => [
                    "id" => ["integer", "auto" => true],
                    "url" => ["string", 11],
                    "url_response" => ["string", 11],
                    "date" => ["datetime_immutable"],
                    "seen" => ["boolean", "default" => 0],
                    "accepted" => ["boolean", "default" => 0],
                    "response_user" => ["string", 20],
                ],
                "primary" => ["id"],
                "indexes" => [
                    "url" => [["url", "accepted"]],
                ],
            ],
            "wrong_logins" => [
                "columns" => [
                    "ip" => ["string", 128],
                    "submit_date" => ["datetime_immutable"],
                    "channel" => ["string", 32],
                ],
            ],
            "quicklist_videos" => [
                "columns" => [
                    "id" => ["integer", "auto" => true],
                    "viewer" => ["integer", "default" => 0],
                    "session" => ["string", 255, "default" => ""],
                    "video" => ["string", 11],
                    "position" => ["integer", "default" => 0],
                ],
                "primary" => ["id"],
                "indexes" => [
                    "owner" => [["viewer", "session", "video"], "unique"],
                ],
            ],
            "history" => [
                "columns" => [
                    "id" => ["integer", "auto" => true],
                    "video" => ["string", 11],
                    "viewer" => ["integer", "default" => 0],
                    "session" => ["string", 255, "default" => ""],
                    "rating" => ["integer", "default" => 0],
                    "watched_on" => ["datetime_immutable", "default" => "CURRENT_TIMESTAMP"],
                ],
                "primary" => ["id"],
                "indexes" => [
                    "owner" => [["viewer", "session", "video"], "unique"],
                    "recent" => [["viewer", "watched_on"]],
                ],
            ],
        ];

        // Rows put into a table by "migrate" while it is still empty (the admin panel can restore the missing ones later)
        public const DEFAULTS = [
            "pages" => [
                ["slug" => "guidelines", "title" => "Community Guidelines", "content" => "# Community Guidelines\n\nVidLii is a community, so please treat it and the people in it with respect.\n\n* Only upload videos you made or have the right to share.\n* No sexually explicit content, harassment, hate speech or threats.\n* No spam, scams or misleading titles, descriptions and tags.\n* Don't impersonate other people or channels.\n\nAccounts that break these rules can receive strikes. Three strikes lead to a ban."],
                ["slug" => "terms", "title" => "Terms of Service", "content" => "# Terms of Service\n\nBy using this site you agree to follow the [Community Guidelines](/guidelines) and to only upload content you have the right to share.\n\nThe staff may remove content or accounts that break these terms. You are responsible for your account and everything uploaded with it."],
                ["slug" => "copyright", "title" => "Copyright", "content" => "# Copyright\n\nDon't upload content that belongs to somebody else unless you have their permission.\n\nIf you believe a video infringes your copyright, flag it and contact the staff with the link to the video and a way to reach you."],
                ["slug" => "privacy", "title" => "Privacy", "content" => "# Privacy\n\nWe store the information you give us when you register (username, e-mail address, birthday and country) and technical data such as your IP address, which is used to keep the site safe.\n\nYour e-mail address is never shown publicly."],
            ],
        ];

        // Columns which "INSERT ... ON DUPLICATE KEY" / "INSERT IGNORE" conflict on: the primary key, or else the first unique index
        public static function conflictTarget(string $table): array {
            $spec = self::TABLES[$table] ?? [];
            if(isset($spec["primary"])) return $spec["primary"];
            foreach($spec["indexes"] ?? [] as $definition) {
                if(($definition[1] ?? null) == "unique") return $definition[0];
            }
            return [];
        }

        // Builds the schema which the database should have. Engines, charsets, collations and fulltext are MySQL/MariaDB only,
        // other databases also need index names unique across the whole schema.
        public static function build(bool $mysql = true, bool $nocase = false): \Doctrine\DBAL\Schema\Schema {
            $tables = [];

            foreach(self::TABLES as $name => $spec) {
                $columns = [];
                foreach($spec["columns"] as $column => $definition) {
                    $editor = Column::editor()
                        ->setQuotedName($column)
                        // tinyint(1) is a number for this code ("= 1", "SET seen = 1"), PostgreSQL would make it a real boolean which refuses that
                        ->setTypeName($definition[0] == "boolean" && !$mysql && !$nocase ? "smallint" : $definition[0])
                        ->setNotNull(!($definition["null"] ?? false));
                    if(isset($definition[1])) $editor->setLength($definition[1]);
                    if(array_key_exists("default", $definition)) {
                        // (a zero date is only a thing in MySQL)
                        $default = (!$mysql && $definition["default"] === "0000-00-00") ? "1970-01-01" : $definition["default"];
                        $editor->setDefaultValue($default === "CURRENT_TIMESTAMP" ? new CurrentTimestamp() : $default);
                    }
                    if(isset($definition["auto"])) $editor->setAutoincrement(true);
                    if(isset($definition["comment"])) $editor->setComment($definition["comment"]);
                    if($mysql && isset($definition["charset"])) $editor->setCharset($definition["charset"]);
                    if($mysql && isset($definition["collation"])) $editor->setCollation($definition["collation"]);
                    // MySQL compares text without caring for the case, SQLite does only if told so
                    // (not for defaults with commas, as DBAL reads their collation back wrong and would keep rebuilding the table)
                    if($nocase && in_array($definition[0], ["string", "text"]) && !str_contains((string)($definition["default"] ?? ""), ",")) $editor->setCollation("NOCASE");
                    $columns[] = $editor->create();
                }

                $table = Table::editor()
                    ->setQuotedName($name)
                    ->setColumns(...$columns);
                if($mysql) {
                    $table->setOptions([
                        "engine" => $spec["engine"] ?? "InnoDB",
                        "charset" => "utf8mb4",
                        "collation" => "utf8mb4_general_ci"
                    ]);
                }

                if(isset($spec["primary"])) {
                    $table->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setQuotedColumnNames(...$spec["primary"])->create());
                }
                foreach($spec["indexes"] ?? [] as $index => $definition) {
                    $table->addIndex(Index::editor()
                        ->setQuotedName($mysql ? $index : $name."_".$index)
                        ->setQuotedColumnNames(...$definition[0])
                        ->setType(match($definition[1] ?? null) {
                            "unique" => IndexType::UNIQUE,
                            "fulltext" => $mysql ? IndexType::FULLTEXT : IndexType::REGULAR,
                            default => IndexType::REGULAR
                        })
                        ->create());
                }

                $tables[] = $table->create();
            }

            return new \Doctrine\DBAL\Schema\Schema($tables);
        }
    }
?>
