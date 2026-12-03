<?php
	namespace VidLii\API;

	/* Quicklist and watch history of a visitor, signed in or not.
	   The rows of a member carry the id of the user (viewer) and an empty session; the rows of a guest carry viewer 0 and the token of the "vl_guest" cookie (made on the first use).
	   When a guest signs in, their rows move to the account.

	   GET /api/library/quicklist           the queue                 GET /api/library/history            the videos watched, newest first
	   GET /api/library/quicklist_add?video=ID                        GET /api/library/quicklist_remove?video=ID
	   GET /api/library/quicklist_move?video=ID&to=up|down|top|bottom|N (position)                         GET /api/library/quicklist_clear
	   GET /api/library/history_remove?video=ID                       GET /api/library/history_clear
	   (the ones that change something need the header X-Requested-With: vl, as vl.js sends it) */
	class Library extends \VidLii\API {
		const QUICKLIST_MAX = 200;
		const HISTORY_MAX = 300;
		const GUEST_DAYS = 90;

		private function rows(string $query, array $params = []): array {
			return $this->db($query, true, $params)["data"] ?? [];
		}

		private function number(string $query, array $params = []): int {
			return (int)($this->db($query, false, $params)["data"]["c"] ?? 0);
		}

		private function reply($status, string $message, array $data = []): array {
			$answer = $this->api_message($status, $message);
			if(isset($data["count"])) $data["quicklist_count"] = $data["count"]; // vl.js shows it in the header (quicklist_notifications)
			if($data) $answer["data"] = $data;
			return $answer;
		}

		private function vl(): bool {
			return ($_SERVER["HTTP_X_REQUESTED_WITH"] ?? "") === "vl";
		}

		/* [viewer, session] of whoever asks: a member, or the guest of the cookie (made when $create). [0, ""] is nobody */
		public function owner(bool $create = false): array {
			$id = (int)($this->session((string)($_COOKIE["session"] ?? ""))["user"]["id"] ?? -1);
			if($id > 0) {
				$this->claim($id);
				return [$id, ""];
			}
			$token = (string)($_COOKIE["vl_guest"] ?? "");
			if(!preg_match('/^[0-9a-f]{32}$/', $token)) {
				if(!$create) return [0, ""];
				$token = bin2hex(random_bytes(16));
				$_COOKIE["vl_guest"] = $token;
				if(!headers_sent()) setcookie("vl_guest", $token, ["expires" => time() + 86400 * 365, "path" => "/", "samesite" => "Lax", "httponly" => true]);
			}
			return [0, $token];
		}

		/* A guest who signed in brings the quicklist and the history of the browser into the account */
		private function claim(int $id): void {
			$token = (string)($_COOKIE["vl_guest"] ?? "");
			if(!preg_match('/^[0-9a-f]{32}$/', $token)) return;
			$guest = ["s" => $token];

			$have = array_column($this->rows("SELECT video FROM quicklist_videos WHERE viewer = :v AND session = ''", ["v" => $id]), "video");
			$position = count($have);
			foreach($this->rows("SELECT video FROM quicklist_videos WHERE viewer = 0 AND session = :s ORDER BY position ASC, id ASC", $guest) as $row) {
				if(in_array($row["video"], $have, true) || $position >= self::QUICKLIST_MAX) continue;
				$this->db("INSERT INTO quicklist_videos (viewer, session, video, position) VALUES (:v, '', :video, :p)", false, ["v" => $id, "video" => $row["video"], "p" => ++$position]);
			}
			$this->db("DELETE FROM quicklist_videos WHERE viewer = 0 AND session = :s", false, $guest);

			foreach($this->rows("SELECT video, rating, watched_on FROM history WHERE viewer = 0 AND session = :s", $guest) as $row) {
				$mine = $this->db("SELECT id FROM history WHERE viewer = :v AND session = '' AND video = :video", false, ["v" => $id, "video" => $row["video"]]);
				if(($mine["count"] ?? 0) == 1) $this->db("UPDATE history SET watched_on = :w WHERE id = :id AND watched_on < :w", false, ["w" => $row["watched_on"], "id" => $mine["data"]["id"]]);
				else $this->db("INSERT INTO history (video, viewer, session, rating, watched_on) VALUES (:video, :v, '', :r, :w)", false, ["video" => $row["video"], "v" => $id, "r" => $row["rating"], "w" => $row["watched_on"]]);
			}
			$this->db("DELETE FROM history WHERE viewer = 0 AND session = :s", false, $guest);

			unset($_COOKIE["vl_guest"]);
			if(!headers_sent()) setcookie("vl_guest", "", ["expires" => time() - 3600, "path" => "/"]);
		}

		/* ---- Quicklist ---- */

		/* The videos of the quicklist that can be watched, in order; $columns are columns of videos (alias v), position is added */
		public function queue(string $columns = "v.url, v.title, v.length"): array {
			[$viewer, $session] = $this->owner();
			if($viewer == 0 && $session == "") return [];
			return $this->rows("SELECT $columns, q.position FROM quicklist_videos q INNER JOIN videos v ON v.url = q.video WHERE q.viewer = :v AND q.session = :s AND v.status = 2 AND v.privacy < 2 ORDER BY q.position ASC, q.id ASC", ["v" => $viewer, "s" => $session]);
		}

		public function inQuicklist(string $video): bool {
			[$viewer, $session] = $this->owner();
			if($viewer == 0 && $session == "") return false;
			return $this->number("SELECT COUNT(*) AS c FROM quicklist_videos WHERE viewer = :v AND session = :s AND video = :u", ["v" => $viewer, "s" => $session, "u" => $video]) > 0;
		}

		/* The addresses of the videos of the quicklist that can be watched (the header counts them, the thumbnails show which ones are queued) */
		public function quicklistVideos(): array {
			return array_column($this->queue("v.url"), "url");
		}

		private function size(array $mine): int {
			return $this->number("SELECT COUNT(*) AS c FROM quicklist_videos WHERE viewer = :v AND session = :s", $mine);
		}

		public function addToQuicklist(string $video): array {
			if(!preg_match('/^[A-Za-z0-9_-]{1,11}$/', $video) || $this->number("SELECT COUNT(*) AS c FROM videos WHERE url = :u AND status = 2 AND privacy < 2 AND (banned_uploader = 0 OR banned_uploader IS NULL)", ["u" => $video]) < 1) return $this->reply(-1, "Invalid Video");
			[$viewer, $session] = $this->owner(true);
			$mine = ["v" => $viewer, "s" => $session];
			$count = $this->size($mine);
			if($this->number("SELECT COUNT(*) AS c FROM quicklist_videos WHERE viewer = :v AND session = :s AND video = :u", $mine + ["u" => $video]) > 0) return $this->reply(1, "This video is already in your QuickList", ["in_quicklist" => true, "ql_$video" => true, "count" => $count]);
			if($count >= self::QUICKLIST_MAX) return $this->reply(-1, "Your QuickList is full (".self::QUICKLIST_MAX." videos)");
			$last = $this->number("SELECT COALESCE(MAX(position), 0) AS c FROM quicklist_videos WHERE viewer = :v AND session = :s", $mine);
			$this->db("INSERT INTO quicklist_videos (viewer, session, video, position) VALUES (:v, :s, :u, :p)", false, $mine + ["u" => $video, "p" => $last + 1]);
			return $this->reply(1, "Added to QuickList", ["in_quicklist" => true, "ql_$video" => true, "count" => $count + 1]);
		}

		public function removeFromQuicklist(string $video): array {
			[$viewer, $session] = $this->owner();
			$mine = ["v" => $viewer, "s" => $session];
			if($viewer == 0 && $session == "") return $this->reply(1, "Removed from QuickList", ["in_quicklist" => false, "ql_$video" => false, "count" => 0]);
			$row = $this->db("SELECT position FROM quicklist_videos WHERE viewer = :v AND session = :s AND video = :u", false, $mine + ["u" => $video]);
			if(($row["count"] ?? 0) == 1) {
				$this->db("DELETE FROM quicklist_videos WHERE viewer = :v AND session = :s AND video = :u", false, $mine + ["u" => $video]);
				$this->db("UPDATE quicklist_videos SET position = position - 1 WHERE viewer = :v AND session = :s AND position > :p", false, $mine + ["p" => (int)$row["data"]["position"]]);
			}
			return $this->reply(1, "Removed from QuickList", ["in_quicklist" => false, "ql_$video" => false, "count" => $this->size($mine)]);
		}

		/* $to: up, down, top, bottom or the position (1 is the first) the video goes to */
		public function moveInQuicklist(string $video, string $to): array {
			[$viewer, $session] = $this->owner();
			$mine = ["v" => $viewer, "s" => $session];
			$all = ($viewer == 0 && $session == "") ? [] : $this->rows("SELECT id, video FROM quicklist_videos WHERE viewer = :v AND session = :s ORDER BY position ASC, id ASC", $mine);
			$at = null;
			foreach($all as $i => $row) if($row["video"] === $video) $at = $i;
			if($at === null) return $this->reply(-1, "This video isn't in your QuickList");

			$visible = array_column($this->queue("v.url"), "url");
			$item = array_splice($all, $at, 1)[0];
			$new = null;
			switch(strtolower($to)) {
				case "up": for($j = $at - 1; $j >= 0; $j--) if(in_array($all[$j]["video"], $visible, true)) { $new = $j; break; } break;
				case "down": for($j = $at; $j < count($all); $j++) if(in_array($all[$j]["video"], $visible, true)) { $new = $j + 1; break; } break;
				case "top": $new = 0; break;
				case "bottom": $new = count($all); break;
				default:
					if(!ctype_digit($to) || (int)$to < 1) return $this->reply(-1, "Invalid position");
					$new = min(count($all), (int)$to - 1);
			}
			if($new === null) $new = $at; // it is already first or last
			array_splice($all, $new, 0, [$item]);
			foreach($all as $i => $row) $this->db("UPDATE quicklist_videos SET position = :p WHERE id = :id AND position <> :p", false, ["p" => $i + 1, "id" => $row["id"]]);
			return $this->reply(1, "QuickList updated", ["position" => $new + 1, "count" => count($all)]);
		}

		public function clearQuicklist(): array {
			[$viewer, $session] = $this->owner();
			if(!($viewer == 0 && $session == "")) $this->db("DELETE FROM quicklist_videos WHERE viewer = :v AND session = :s", false, ["v" => $viewer, "s" => $session]);
			return $this->reply(1, "QuickList cleared", ["in_quicklist" => false, "count" => 0]);
		}

		/* ---- Watch history ---- */

		/* Remembers that the visitor watched the video (watching it again moves it to the top); search engines and the like are not remembered */
		public function record(string $video): void {
			$agent = (string)($_SERVER["HTTP_USER_AGENT"] ?? "");
			if($agent == "" || preg_match('/bot|crawl|spider|slurp|preview|monitor|curl|wget|python|headless|facebookexternalhit/i', $agent)) return;
			if(!preg_match('/^[A-Za-z0-9_-]{1,11}$/', $video)) return;
			[$viewer, $session] = $this->owner(true);
			$mine = ["v" => $viewer, "s" => $session];
			$now = date("Y-m-d H:i:s");
			$row = $this->db("SELECT id FROM history WHERE viewer = :v AND session = :s AND video = :u", false, $mine + ["u" => $video]);
			if(($row["count"] ?? 0) == 1) {
				$this->db("UPDATE history SET watched_on = :w WHERE id = :id", false, ["w" => $now, "id" => $row["data"]["id"]]);
				return;
			}
			$this->db("INSERT INTO history (video, viewer, session, rating, watched_on) VALUES (:u, :v, :s, 0, :w)", false, $mine + ["u" => $video, "w" => $now]);
			$excess = $this->number("SELECT COUNT(*) AS c FROM history WHERE viewer = :v AND session = :s", $mine) - self::HISTORY_MAX;
			if($excess > 0) foreach($this->rows("SELECT id FROM history WHERE viewer = :v AND session = :s ORDER BY watched_on ASC, id ASC LIMIT ".$excess, $mine) as $old) $this->db("DELETE FROM history WHERE id = :id", false, ["id" => $old["id"]]);
			if(random_int(1, 200) == 1) $this->db("DELETE FROM history WHERE viewer = 0 AND watched_on < :d", false, ["d" => date("Y-m-d H:i:s", time() - 86400 * self::GUEST_DAYS)]);
		}

		/* The watched videos that can still be watched, newest first; $columns are columns of videos (alias v), watched_on is added */
		public function watched(string $columns = "v.url, v.title, v.length", int $limit = 20, int $offset = 0): array {
			[$viewer, $session] = $this->owner();
			if($viewer == 0 && $session == "") return [];
			return $this->rows("SELECT $columns, h.watched_on FROM history h INNER JOIN videos v ON v.url = h.video WHERE h.viewer = :v AND h.session = :s AND v.status = 2 AND v.privacy < 2 ORDER BY h.watched_on DESC, h.id DESC LIMIT ".max(1, $limit)." OFFSET ".max(0, $offset), ["v" => $viewer, "s" => $session]);
		}

		public function watchedCount(): int {
			[$viewer, $session] = $this->owner();
			if($viewer == 0 && $session == "") return 0;
			return $this->number("SELECT COUNT(*) AS c FROM history h INNER JOIN videos v ON v.url = h.video WHERE h.viewer = :v AND h.session = :s AND v.status = 2 AND v.privacy < 2", ["v" => $viewer, "s" => $session]);
		}

		public function removeFromHistory(string $video): array {
			[$viewer, $session] = $this->owner();
			if(!($viewer == 0 && $session == "")) $this->db("DELETE FROM history WHERE viewer = :v AND session = :s AND video = :u", false, ["v" => $viewer, "s" => $session, "u" => $video]);
			return $this->reply(1, "Removed from your watch history");
		}

		public function clearHistory(): array {
			[$viewer, $session] = $this->owner();
			if(!($viewer == 0 && $session == "")) $this->db("DELETE FROM history WHERE viewer = :v AND session = :s", false, ["v" => $viewer, "s" => $session]);
			return $this->reply(1, "Your watch history is cleared");
		}

		/* ---- The endpoints ---- */

		function quicklist($args = [], $files = []) {
			return ["status" => 1, "data" => $this->queue()];
		}

		function history($args = [], $files = []) {
			return ["status" => 1, "data" => $this->watched("v.url, v.title, v.length", 100)];
		}

		function quicklist_add($args = [], $files = []) {
			return $this->vl() ? $this->addToQuicklist((string)($args["video"] ?? "")) : $this->reply(-1, "Something went wrong");
		}

		function quicklist_remove($args = [], $files = []) {
			return $this->vl() ? $this->removeFromQuicklist((string)($args["video"] ?? "")) : $this->reply(-1, "Something went wrong");
		}

		function quicklist_move($args = [], $files = []) {
			return $this->vl() ? $this->moveInQuicklist((string)($args["video"] ?? ""), (string)($args["to"] ?? "")) : $this->reply(-1, "Something went wrong");
		}

		function quicklist_clear($args = [], $files = []) {
			return $this->vl() ? $this->clearQuicklist() : $this->reply(-1, "Something went wrong");
		}

		function history_remove($args = [], $files = []) {
			return $this->vl() ? $this->removeFromHistory((string)($args["video"] ?? "")) : $this->reply(-1, "Something went wrong");
		}

		function history_clear($args = [], $files = []) {
			return $this->vl() ? $this->clearHistory() : $this->reply(-1, "Something went wrong");
		}
	}
?>
