<?php
	namespace VidLii\API;
	
	class Playlist extends \VidLii\API {
		function index($args, $files = []) {
			$data = [];
			if(isset($args["id"]) && $args["id"] != "") {
				$id = $args["id"];
				$playlist_info = $this->db("SELECT * FROM playlists WHERE purl = '$id'");
				if($playlist_info["count"] == 1) {
                    $playlist_stats = $this->db("SELECT sum(videos.displayviews) as total_views, sum(videos.comments) as total_comments, sum(videos.responses) as total_responses, sum(videos.favorites) as total_favorites FROM playlists INNER JOIN playlists_videos ON playlists_videos.purl = playlists.purl INNER JOIN videos ON playlists_videos.url = videos.url WHERE playlists.purl = '$id'");
                    $playlist_videos = $this->db("SELECT url from playlists_videos WHERE purl = '$id' order by position asc", true);

                    if($playlist_videos["count"] > 0) {
                        $apivideo = new \VidLii\API\Video($_SERVER["DOCUMENT_ROOT"]);
                        for($i = 0; $i < $playlist_videos["count"]; $i++) {
                            $playlist_videos["data"][$i] = $apivideo->index(["id" => $playlist_videos["data"][$i]["url"]], []);
                            if($playlist_videos["data"][$i]["status"] == 1)
                                $playlist_videos["data"][$i] = $playlist_videos["data"][$i]["data"];
                        }
                    } else $playlist_videos = [];

					$data["status"] = 1;
					$data["data"] = $playlist_info["data"];
                    $data["data"]["stats"] = $playlist_stats["data"];
                    $data["data"]["videos"] = $playlist_videos["data"];
				} else $data = $playlist_info;
			} else $data = $this->api_message(-1, "Enter valid ID");
			return $data;
		}

		function add($args, $files = []) {
			$data = [];
			return $data;
		}

		function edit($args, $files = []) {
			$data = [];
			return $data;
		}

		function remove($args, $files = []) {
			$session = $this->session($_COOKIE["session"] ?? null);
			if (($session["user"]["id"] ?? -1) == -1) return $this->api_message(-1, "You must log in");
			$p = (string)($args["p"] ?? ""); $v = (string)($args["v"] ?? "");
			if ($p === "" || $v === "") return $this->api_message(-1, "Select a playlist and a video");
			$owned = $this->db("SELECT count(*) AS n FROM playlists WHERE purl = :p AND created_by = :u", false, ["p" => $p, "u" => $session["user"]["username"]]);
			if (($owned["data"]["n"] ?? 0) != 1) return $this->api_message(-1, "Playlist not found");
			$row = $this->db("SELECT position FROM playlists_videos WHERE purl = :p AND url = :v", false, ["p" => $p, "v" => $v]);
			if (($row["count"] ?? 0) != 1) return $this->api_message(-1, "Video is not in this playlist");
			$this->db("DELETE FROM playlists_videos WHERE purl = :p AND url = :v", false, ["p" => $p, "v" => $v]);
			$this->db("UPDATE playlists_videos SET position = position - 1 WHERE position > :pos AND purl = :p", false, ["pos" => (int)$row["data"]["position"], "p" => $p]);
			return $this->api_message(1, "Removed");
		}
	}
?>