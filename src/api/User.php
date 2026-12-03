<?php
	namespace VidLii\API;
	
	class User extends \VidLii\API {
		function index(array $args, array $files = []) {
			$data = []; $session = $this->session($_COOKIE["session"]);
			if(isset($args["u"]) && $args["u"] != "") {
				$username = $args["u"];
				$user = $this->db("SELECT username, displayname, reg_date, last_login, strikes, channel_views, channel_comments, video_views, videos, favorites, (select count(*) from subscriptions where subscription = users.username) as subscribers, subscriptions, friends, birthday, country, website, about, channel_title, channel_description, channel_tags from users where username = '$username' or displayname = '$username'");
				if($user["count"] >= 1) {
					if(isset($args["p"]) && $args["p"] != "") {
						switch(strtolower($args["p"])) {
							case "videos": {
								if(!empty($args["sort"])) {
									switch(strtolower(trim($args["sort"]))) {
										case "date": $sort = "ORDER by uploaded_on desc"; break;
										case "popularity": $sort = "ORDER by displayviews desc"; break;
										case "rating": $sort = "ORDER by (1_star + 2_star + 3_star + 4_star + 5_star) desc"; break;
									}
								} else {
									$sort = "ORDER by uploaded_on desc";
								}
								$videos = $this->db("SELECT url from videos where uploaded_by = :user $sort", true, [
									"user" => $username
								]);
								$data = $videos;
								break;
							}
							case "subscribers": {
								$subscribers = $this->db("SELECT subscriber from subscriptions where subscription = '$username'");
								if($subscribers["count"] > 0) {
									$subscribers = $subscribers["data"];
									for($i = 0; $i < count($subscribers); $i++) {
										$subscriber = $subscribers[$i]["subscriber"];
										$subscribers[$i] = $this->db("SELECT username, displayname, (select count(*) from subscriptions where subscription = users.username) as subscribers from users where username = '$subscriber' or displayname = '$subscriber'");
										if($subscribers[$i]["count"] == 1)
											$subscribers[$i] = $subscribers[$i]["data"];
									}

									$data["status"] = 1;
									$data["data"] = $subscribers;
								} else $data = $this->api_message(-1, "This user have no any subscribers");
								break;
							}
							case "subscriptions": {
								$subscribers = $this->db("SELECT subscription from subscriptions where subscriber = '$username'");
								$data = $subscribers;
								if($subscribers["count"] > 0) {
									$subscribers = $subscribers["data"];
									for($i = 0; $i < count($subscribers); $i++) {
										$subscriber = $subscribers[$i]["subscription"];
										$subscribers[$i] = $this->db("SELECT username, displayname, (select count(*) from subscriptions where subscription = users.username) as subscribers from users where username = '$subscriber' or displayname = '$subscriber'");
										if($subscribers[$i]["count"] == 1)
											$subscribers[$i] = $subscribers[$i]["data"];
									}

									$data["status"] = 1;
									$data["data"] = $subscribers;
								} else $data = $this->api_message(-1, "This user have no any subscriptions");
								break;
							}
						}
					} else {
						$data["status"] = 1;
						$data["data"] = $user["data"];
						if($session["session"] != -1) {
							$data["data"]["subscribed"] = (bool)$this->db("SELECT count(*) from subscriptions where subscriber = '".$session["user"]["username"]."' and subscription = '".$data["data"]["username"]."'")["data"]["count(*)"];
						}
					}
				} else $data = $this->api_message(-1, "User Not Found");
			} else $data = $this->api_message(-1, "Enter Username");
			return $data;
		}

		/* POST /api/user/delete_background: removes the background image of the logged in user (it lives in users.cover) */
		function post_delete_background($args, $files = []) {
			$session = $this->session($_COOKIE["session"] ?? "");
			$id = (int)($session["user"]["id"] ?? -1);
			if($id < 1) return $this->api_message(-1, "You must log in first");
			$this->db("UPDATE users SET cover = NULL, bg_version = bg_version + 1 WHERE id = :id", false, ["id" => $id]);
			foreach((array)@glob($_SERVER["DOCUMENT_ROOT"]."/usfi/bg/".$session["user"]["username"].".*") as $old) @unlink($old);
			return $this->api_message(1, "Background deleted");
		}

		function subscribe($args, $files = []) {
			$data = []; $session = $this->session($_COOKIE["session"]);
			if(isset($_COOKIE["session"]) && $session["session"] != -1) {
				if(isset($_GET["to"]) && $_GET["to"] != "") {
					$to = $_GET["to"];
					$check_existance = $this->db("SELECT username, displayname from users where username = \"$to\" or displayname = \"$to\"");
					if($check_existance["count"] == 1) {
						$from = $session["user"]["displayname"]; $to = $check_existance["data"]["displayname"];
						if($from != $to) {
							$blocked = $this->db("SELECT count(*) AS c FROM users_block WHERE (blocker = :a AND blocked = :b) OR (blocker = :b AND blocked = :a)", false, ["a" => $session["user"]["username"], "b" => $check_existance["data"]["username"]]);
							if((int)($blocked["data"]["c"] ?? 0) > 0) return $this->api_message(-1, "You cannot interact with $to!");
							$is_subscribed = (bool)$this->db("SELECT count(*) from subscriptions where subscriber = '$from' and subscription = '$to'")["data"]["count(*)"];
							if($is_subscribed) {
								$unsubscribe = $this->db("DELETE from subscriptions where subscriber = '$from' and subscription = '$to'");
								$unsubscription_visual = $this->db("UPDATE users set subscriptions = subscriptions - 1 where username = '$from'");
								$unsubscribe_visual = $this->db("UPDATE users set subscribers = subscribers - 1 where username = '$to'");
								$data = $this->answer("Unsubscribed successfully", $session["user"], $check_existance["data"]);
							} else {
								$subscribe = $this->db("INSERT into subscriptions (subscriber, subscription, submit_date, source) values ('$from', '$to', '".date("Y-m-d")."', 'channels')");
								$subscription_visual = $this->db("UPDATE users set subscriptions = subscriptions + 1 where username = '$from'");
								$subscribe_visual = $this->db("UPDATE users set subscribers = subscribers + 1 where username = '$to'");
								$data = $this->answer("Subscribed successfully", $session["user"], $check_existance["data"]);
							}
						} else $data = $this->api_message(-1, "You can't subscribe to yourself");
					} else $data = $this->api_message(-1, "User not found");
				} else $data = $this->api_message(-1, "Select channel where you want to subscribe");
			} else $data = $this->api_message(-1, "You must log in to subscribe to others");
			return $data;
		}

		/* The signed in user and the channel they act on (a user name or a display name): [viewer, channel] or an error answer */
		private function target($args) {
			$session = $this->session($_COOKIE["session"] ?? "");
			$viewer = $session["user"] ?? [];
			if((int)($viewer["id"] ?? -1) < 1) return $this->api_message(-1, "You must log in first");
			if(($_SERVER["HTTP_X_REQUESTED_WITH"] ?? "") !== "vl") return $this->api_message(-1, "Something went wrong");
			$to = (string)($args["to"] ?? "");
			$found = $this->db("SELECT username, displayname, can_friend FROM users WHERE (username = :n OR displayname = :n) AND banned = 0", false, ["n" => $to]);
			if(($found["count"] ?? 0) != 1) return $this->api_message(-1, "User not found");
			if($found["data"]["username"] === $viewer["username"]) return $this->api_message(-1, "You can't do this to yourself");
			return [$viewer, $found["data"]];
		}

		/* What the buttons of a channel draw: whether the signed in user subscribes to it, has blocked it and where the friendship stands (friend_0 none, friend_1 friends, friend_2 invited by the user, friend_3 invited by the channel) */
		private function state($viewer, $channel) {
			$pair = ["a" => $viewer["username"], "b" => $channel["username"], "c" => $viewer["displayname"] ?? $viewer["username"], "d" => $channel["displayname"]];
			$blocked = (int)($this->db("SELECT count(*) AS c FROM users_block WHERE blocker = :a AND blocked = :b", false, ["a" => $pair["a"], "b" => $pair["b"]])["data"]["c"] ?? 0) > 0;
			$subscribed = (int)($this->db("SELECT count(*) AS c FROM subscriptions WHERE subscriber IN (:a, :c) AND subscription IN (:b, :d)", false, $pair)["data"]["c"] ?? 0) > 0;
			$row = $this->db("SELECT status, by_user FROM friends WHERE (friend_1 = :a AND friend_2 = :b) OR (friend_1 = :b AND friend_2 = :a)", false, ["a" => $pair["a"], "b" => $pair["b"]]);
			$friend = 0;
			if(($row["count"] ?? 0) > 0) $friend = (int)$row["data"]["status"] == 1 ? 1 : ($row["data"]["by_user"] === $pair["a"] ? 2 : 3);
			$state = ["subscribed" => $subscribed, "blocked" => $blocked];
			for($i = 0; $i < 4; $i++) $state["friend_$i"] = !$blocked && $friend == $i;
			return $state;
		}

		private function answer($message, $viewer, $channel) {
			$answer = $this->api_message(1, $message);
			$answer["data"] = $this->state($viewer, $channel);
			return $answer;
		}

		/* GET /api/user/friend?to=NAME: invites the channel, accepts its invitation, cancels the invitation sent to it or removes the friend, whichever applies */
		function friend($args, $files = []) {
			$target = $this->target($args);
			if(isset($target["status"])) return $target;
			[$viewer, $channel] = $target;
			if(empty($viewer["activated"])) return $this->api_message(-1, "Please click on the activation link we sent to your email first");
			$pair = ["a" => $viewer["username"], "b" => $channel["username"]];

			if((int)($this->db("SELECT count(*) AS c FROM users_block WHERE (blocker = :a AND blocked = :b) OR (blocker = :b AND blocked = :a)", false, $pair)["data"]["c"] ?? 0) > 0)
				return $this->api_message(-1, "You cannot interact with ".$channel["displayname"]."!");

			$row = $this->db("SELECT status, by_user FROM friends WHERE (friend_1 = :a AND friend_2 = :b) OR (friend_1 = :b AND friend_2 = :a)", false, $pair);
			if(($row["count"] ?? 0) < 1) {
				if((int)$channel["can_friend"] == 0) return $this->api_message(-1, $channel["displayname"]." has disabled friend requests");
				$this->db("INSERT INTO friends (friend_1, friend_2, by_user, status, sent_on, seen) VALUES (:a, :b, :a, 0, :d, 0)", false, $pair + ["d" => date("Y-m-d H:i:s")]);
				return $this->answer("Friend invitation sent", $viewer, $channel);
			}

			$status = (int)$row["data"]["status"];
			$mine = $row["data"]["by_user"] === $viewer["username"];
			if($status == 0 && !$mine) {
				$this->db("UPDATE friends SET status = 1, sent_on = :d WHERE (friend_1 = :a AND friend_2 = :b) OR (friend_1 = :b AND friend_2 = :a)", false, $pair + ["d" => date("Y-m-d H:i:s")]);
				$this->db("UPDATE users SET friends = friends + 1 WHERE username IN (:a, :b)", false, $pair);
				return $this->answer("You are now friends with ".$channel["displayname"], $viewer, $channel);
			}
			$this->db("DELETE FROM friends WHERE (friend_1 = :a AND friend_2 = :b) OR (friend_1 = :b AND friend_2 = :a)", false, $pair);
			if($status == 1) {
				$this->db("UPDATE users SET friends = GREATEST(friends - 1, 0) WHERE username IN (:a, :b)", false, $pair);
				return $this->answer("Friend removed", $viewer, $channel);
			}
			return $this->answer("Friend invitation canceled", $viewer, $channel);
		}

		/* GET /api/user/block?to=NAME: blocks the channel (ending the subscriptions and the friendship between both) or lifts the block the signed in user put on it */
		function block($args, $files = []) {
			$target = $this->target($args);
			if(isset($target["status"])) return $target;
			[$viewer, $channel] = $target;
			$pair = ["a" => $viewer["username"], "b" => $channel["username"]];

			if((int)($this->db("SELECT count(*) AS c FROM users_block WHERE blocker = :a AND blocked = :b", false, $pair)["data"]["c"] ?? 0) > 0) {
				$this->db("DELETE FROM users_block WHERE blocker = :a AND blocked = :b", false, $pair);
				return $this->answer("User unblocked", $viewer, $channel);
			}
			$this->db("INSERT INTO users_block (blocker, blocked) VALUES (:a, :b)", false, $pair);

			/* subscriptions are kept by user name or display name; the counters follow the rows that were removed */
			$names = ["a" => $viewer["username"], "b" => $channel["username"], "c" => $viewer["displayname"] ?? $viewer["username"], "d" => $channel["displayname"]];
			foreach([["a, :c", "b, :d", "a", "b"], ["b, :d", "a, :c", "b", "a"]] as [$from, $to, $subscriber, $subscription]) {
				$count = (int)($this->db("SELECT count(*) AS c FROM subscriptions WHERE subscriber IN (:$from) AND subscription IN (:$to)", false, $names)["data"]["c"] ?? 0);
				if($count < 1) continue;
				$this->db("DELETE FROM subscriptions WHERE subscriber IN (:$from) AND subscription IN (:$to)", false, $names);
				$this->db("UPDATE users SET subscriptions = GREATEST(subscriptions - :n, 0) WHERE username = :s", false, ["n" => $count, "s" => $names[$subscriber]]);
				$this->db("UPDATE users SET subscribers = GREATEST(subscribers - :n, 0) WHERE username = :s", false, ["n" => $count, "s" => $names[$subscription]]);
			}

			$friend = $this->db("SELECT status FROM friends WHERE (friend_1 = :a AND friend_2 = :b) OR (friend_1 = :b AND friend_2 = :a)", false, $pair);
			if(($friend["count"] ?? 0) > 0) {
				$this->db("DELETE FROM friends WHERE (friend_1 = :a AND friend_2 = :b) OR (friend_1 = :b AND friend_2 = :a)", false, $pair);
				if((int)$friend["data"]["status"] == 1) $this->db("UPDATE users SET friends = GREATEST(friends - 1, 0) WHERE username IN (:a, :b)", false, $pair);
			}
			return $this->answer("User blocked", $viewer, $channel);
		}

		function check($args, $files = null) {
			$data = [];
			if(isset($args["u"]) && $args["u"] != "") {
				$username = htmlspecialchars($args["u"]);
				$availability = (bool)$this->db("SELECT count(*) from users where username = \"$username\" or displayname = \"$username\"")["data"]["count(*)"];
				$data["available"] = !$availability;
			} else $data = $this->api_message(-1, "Enter username to check");
			return $data;
		}

		function inbox($args, $files = null) {
			$data = []; $session = $this->session($_COOKIE["session"]);
			if($session["session"] != -1) {
				$username = $session["user"]["username"];
				if(isset($args["type"]) && $args["type"] != "") {
					$type = strtolower($args["type"]);
					$data["i_type"] = $type;
				} else {
					$messages = $this->db("SELECT count(id) as count from private_messages where to_user = \"$username\" and seen = 0")["data"]["count"];
					$comments = $this->db("SELECT count(video_comments.id) as count from video_comments INNER JOIN videos ON video_comments.url = videos.url WHERE videos.uploaded_by = \"$username\" and seen = 0")["data"]["count"];
					$invites = $this->db("SELECT count(id) as count from friends WHERE (friend_1 = \"$username\" OR friend_2 = \"$username\") AND status = 0 AND seen = 0 AND by_user <> \"$username\"")["data"]["count"];
					$responses = $this->db("SELECT count(video_responses.id) as count from video_responses INNER JOIN videos ON video_responses.url_response = videos.url INNER JOIN users ON users.username = videos.uploaded_by WHERE video_responses.accepted = 0 AND video_responses.response_user = \"$username\" AND video_responses.seen = 0 AND video_responses.accepted = 0")["data"]["count"];

					$data["notifications"] = $messages + $comments + $invites + $responses;
				}
			} else $data = $this->api_message(-1, "Forbidden");
			return $data;
		}

		function featureds($args, $files = []) {
			$data = []; $session = $this->session($_COOKIE["session"]);
			if($session["session"] != -1) {
				$username = $session["user"]["username"];
				$featured_stuff = $this->db("SELECT featured_channels as channels, playlists from users where displayname = \"$username\"");
				$data = $featured_stuff;
			} else {
				$data = $this->api_message(-1, "Forbidden");
			}
			return $data;
		}

		function post_update(array $args = [], array $files = []) {
			$data = [];
			$session = $this->session($_COOKIE["session"]);
			try {
				if($session["session"] == -1) {
					throw new \Exception();
				}

				$id = $session["user"]["id"];
				if(isset($args["action"]) && trim($args["action"]) != "") {
					switch(strtolower($args["action"])) {
						case "edit": {
							// initial version. at this moment can update only featured playlists and channels
							$featuredPlaylists = !empty($args["f_playlists"]) ? $args["f_playlists"] : "";
							$featuredChannels = !empty($args["f_channels"]) ? $args["f_channels"] : "";

							$playlistsPart = ($featuredPlaylists != "") ? "playlists = \"$featuredPlaylists\"" : ""; 
							$channelsPart = ($featuredChannels != "") ? ($featuredPlaylists != "" ? ", " : "")."featured_channels = \"$featuredChannels\"" : ""; 
							if($playlistsPart != "" || $channelsPart != "") {
								$updateFeatureds = $this->db("UPDATE users set $playlistsPart$channelsPart where id = $id");
								if($updateFeatureds["status"] == -1)
									throw new \Exception($updateFeatureds["message"]);
							}
							$data = $this->api_message(1, "Updated Successfully");
							break;
						}
						default: throw new \Exception("Invalid Action");
					}
				} else throw new \Exception("Invalid Action");
			} catch(\Exception $e) {
				$data = $this->api_message(-1, $e->getMessage() ?? "Forbidden");
			}
			return $data;
		}
	}
?>