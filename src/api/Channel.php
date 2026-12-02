<?php
    namespace VidLii\API;

    /* Channel comments and statuses for every channel version. Both answer {status,message,data}; "data" is what the page needs to draw the new entry without reloading (see js/vl.js, data-vl-form). */
    class Channel extends \VidLii\API {
        private function viewer(): array {
            $user = $this->session($_COOKIE["session"] ?? null)["user"] ?? [];
            return ((int)($user["id"] ?? -1) > 0) ? $user : [];
        }

        private function clean(string $text): string {
            return mb_substr(htmlspecialchars(trim(strip_tags($text))), 0, 500);
        }

        private function entry(array $viewer, int $id, string $html, array $extra = []): array {
            $name = $viewer["displayname"] ?: $viewer["username"];
            return $extra + ["id" => $id, "author" => $name, "author_url" => $this->channelAddress($name) ?? "/user/".$name, "avatar" => "/vi/ava/".$name.".jpg", "html" => nl2br($html, false), "date" => "1 second ago"];
        }

        /* POST /api/channel/comment  channel=NAME&comment=TEXT */
        function post_comment($args, $files = []) {
            $viewer = $this->viewer();
            if (!$viewer) return $this->api_message(-1, "You must log in to comment");
            if (empty($viewer["activated"])) return $this->api_message(-1, "Please click on the activation link we sent to your email to post a comment!");

            $text = $this->clean((string)($args["comment"] ?? ""));
            if (mb_strlen(strip_tags(html_entity_decode($text))) < 2) return $this->api_message(-1, "Your comment must have at least 2 characters");

            $found = $this->db("SELECT username, displayname, channel_comment_privacy FROM users WHERE displayname = :n AND banned = 0", false, ["n" => (string)($args["channel"] ?? "")]);
            if (($found["count"] ?? 0) != 1) return $this->api_message(-1, "This channel doesn't exist");
            $channel = $found["data"];
            $owner = $channel["username"] === $viewer["username"];

            $privacy = (int)$channel["channel_comment_privacy"];
            if ($privacy == 2) return $this->api_message(-1, $channel["displayname"]." has disabled the channel comments!");
            if ($privacy == 1 && !$owner) {
                $friends = $this->db("SELECT id FROM friends WHERE status = 1 AND ((friend_1 = :a AND friend_2 = :b) OR (friend_1 = :b AND friend_2 = :a))", false, ["a" => $viewer["username"], "b" => $channel["username"]]);
                if (($friends["count"] ?? 0) < 1) return $this->api_message(-1, "You must be friends with ".$channel["displayname"]." to post a comment!");
            }
            $blocked = $this->db("SELECT blocker FROM users_block WHERE (blocker = :a AND blocked = :b) OR (blocker = :b AND blocked = :a)", false, ["a" => $viewer["username"], "b" => $channel["username"]]);
            if (($blocked["count"] ?? 0) > 0) return $this->api_message(-1, "You cannot interact with ".$channel["displayname"]."!");

            $same = $this->db("SELECT id FROM channel_comments WHERE comment = :c AND by_user = :u AND on_channel = :n AND date >= :d", false, ["c" => $text, "u" => $viewer["username"], "n" => $channel["displayname"], "d" => date("Y-m-d 00:00:00")]);
            if (($same["count"] ?? 0) > 0) return $this->api_message(-1, "You already wrote this comment");
            $recent = $this->db("SELECT count(*) AS c FROM channel_comments WHERE by_user = :u AND date > :d", false, ["u" => $viewer["username"], "d" => date("Y-m-d H:i:s", time() - 960)]);
            if ((int)($recent["data"]["c"] ?? 0) >= 9) return $this->api_message(-1, "You are commenting too fast, please wait a few minutes");

            $saved = $this->db("INSERT INTO channel_comments (on_channel, by_user, comment, date) VALUES (:n, :u, :c, :d)", false, ["n" => $channel["displayname"], "u" => $viewer["username"], "c" => $text, "d" => date("Y-m-d H:i:s")]);
            if (($saved["status"] ?? -1) < 0) return $this->api_message(-1, "Your comment couldn't be saved");
            $id = (int)$saved["last"];
            $this->db("UPDATE users SET channel_comments = channel_comments + 1 WHERE username = :n", false, ["n" => $channel["username"]]);
            $total = (int)($this->db("SELECT channel_comments AS c FROM users WHERE username = :n", false, ["n" => $channel["username"]])["data"]["c"] ?? 0);

            if (strpos($text, "@") !== false && preg_match_all("/(?<!\S)@([\p{L}\p{N}_]+(?:[.\-][\p{L}\p{N}_]+)*)/u", $text, $mentions)) {
                foreach (array_unique($mentions[1]) as $mention) {
                    $target = $this->mentionTarget($mention);
                    if ($target === null || $target === $viewer["username"]) continue;
                    $block = $this->db("SELECT blocker FROM users_block WHERE (blocker = :a AND blocked = :b) OR (blocker = :b AND blocked = :a)", false, ["a" => $viewer["username"], "b" => $target]);
                    if (($block["count"] ?? 0) == 0) $this->db("INSERT INTO mentions (channel, type, date, username) VALUES (:i, 1, :d, :u)", false, ["i" => $id, "d" => date("Y-m-d H:i:s"), "u" => $target]);
                }
            }

            $data = $this->entry($viewer, $id, $text, ["count" => $total, "can_delete" => 1, "by_owner" => $owner ? 1 : 0, "channel" => $channel["displayname"]]);
            return ["status" => 1, "message" => "Your comment was published", "data" => $data];
        }

        /* POST /api/channel/handle_add  handle_type=1|2&handle=NAME, handle_remove  value=TYPE:ALIAS, handle_address  address=TYPE:ALIAS ("" = display name) - the signed in user's own handles */
        private function owner(): array {
            $viewer = $this->viewer();
            if (!$viewer) return [];
            return $this->db("SELECT id, username, displayname, partner, is_mod, is_admin FROM users WHERE id = :id", false, ["id" => (int)$viewer["id"]])["data"] ?? [];
        }

        private function handleAnswer(array $r): array {
            return $r["ok"] ? ["status" => 1, "message" => $r["message"], "data" => $r["data"] ?? []] : $this->api_message(-1, $r["message"]);
        }

        private function split(string $value): array {
            $part = explode(":", $value, 2);
            return [(int)$part[0], (string)($part[1] ?? "")];
        }

        function post_handle_add($args, $files = []) {
            if (!($user = $this->owner())) return $this->api_message(-1, "You must log in");
            return $this->handleAnswer($this->handleAdd($user, (int)($args["handle_type"] ?? 0), (string)($args["handle"] ?? "")));
        }

        function post_handle_remove($args, $files = []) {
            if (!($user = $this->owner())) return $this->api_message(-1, "You must log in");
            [$type, $alias] = $this->split((string)($args["value"] ?? ""));
            return $this->handleAnswer($this->handleRemove($user, $type, $alias));
        }

        function post_handle_address($args, $files = []) {
            if (!($user = $this->owner())) return $this->api_message(-1, "You must log in");
            [$type, $alias] = $this->split((string)($args["address"] ?? ""));
            return $this->handleAnswer($this->handleAddress($user, $type, $alias));
        }

        /* POST /api/channel/status  text=TEXT - the signed in user's own channel */
        function post_status($args, $files = []) {
            $viewer = $this->viewer();
            if (!$viewer) return $this->api_message(-1, "You must log in to post");
            if (empty($viewer["activated"])) return $this->api_message(-1, "Please click on the activation link we sent to your email first!");

            $text = $this->clean((string)($args["text"] ?? ($args["activity"] ?? "")));
            if ($text === "") return $this->api_message(-1, "Your post must have a content");
            $name = $viewer["displayname"] ?: $viewer["username"];
            $same = $this->db("SELECT id FROM bulletins WHERE by_user IN (:n, :u) AND content = :c", false, ["n" => $name, "u" => $viewer["username"], "c" => $text]);
            if (($same["count"] ?? 0) > 0) return $this->api_message(-1, "You already posted this");

            $saved = $this->db("INSERT INTO bulletins (content, by_user, date) VALUES (:c, :u, :d)", false, ["c" => $text, "u" => $name, "d" => date("Y-m-d H:i:s")]);
            if (($saved["status"] ?? -1) < 0) return $this->api_message(-1, "Your post couldn't be saved");
            return ["status" => 1, "message" => "Your post was published", "data" => $this->entry($viewer, (int)$saved["last"], $text, ["can_delete" => 1])];
        }
    }
?>
