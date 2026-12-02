<?php
    namespace VidLii\API;

    class Auth extends \VidLii\API {
        function login($args, $files = null) {
            require_once $this->dir."/_includes/init.php";

            $data = [];
            if(
                (isset($args["username"]) && $args["username"] != "") &&
                (isset($args["password"]) && $args["password"] != "")
            ) {
                $username = htmlspecialchars($args["username"]);
                $password = htmlspecialchars($args["password"]);

                $exists = (bool)$this->db("SELECT count(*) from users where username = :username or displayname = :username or email = :username", false, ["username" => $username]);
                if($exists) {
                    $userData = $this->db("SELECT username, password from users where username = :username or displayname = :username or email = :username", false, ["username" => $username])["data"];
                    $valid = password_verify($password, $userData["password"]);
                    if($valid) {
                        $user = new \User($userData["username"], new \VidLii\DB(false));
                        $data = ($user->login()) ? $this->api_message(0, "Access Granted") : $this->api_message(-1, "Invalid Username or Password");
                    } else $data = $this->api_message(-1, "Invalid Username or Password");
                } else $data = $this->api_message(-1, "Invalid Username or Password");
            } else $data = $this->api_message(-1, "Enter credentials");
            
            return $data;
        }

        function register($args, $files = null) {
            require_once $this->dir."/_includes/init.php";

            $data = [];
            if(
                (isset($args["username"]) && $args["username"] != "") &&
                (isset($args["email"]) && $args["email"] != "") &&
                (isset($args["password"]) && $args["password"] != "")
            ) {
                $username = htmlspecialchars($args["username"]);
                $email = htmlspecialchars($args["email"]);
                $password = htmlspecialchars($args["password"]);
                $country = (isset($args["country"]) && $args["country"] != "") ? strtoupper($args["country"]) : "US";
                $birthday = (isset($args["birthday"]) && $args["birthday"] != "") ? $args["birthday"] : "1999-01-01";
                $activated = (new \VidLii\Mailer($this))->verification() ? 0 : 1;

                $exists = (bool)($this->db("SELECT count(*) from users where username = :username or displayname = :username", false, ["username" => $username])["data"]["count(*)"] >= 1);
                if(!$exists) {
                    $ip = user_ip();
                    $password = password_hash($password, PASSWORD_ARGON2ID);
                    $register = $this->db("INSERT into users (username, displayname, email, password, reg_date, last_login, birthday, country, 1st_latest_ip, 2nd_latest_ip, activated) values (:username, :username, :email, :password, NOW(), NOW(), :birthday, :country, :ip, :ip, :activated)", false, ["username" => $username, "email" => $email, "password" => $password, "birthday" => $birthday, "country" => $country, "ip" => $ip, "activated" => $activated]);
                    $data = $register;
                } else $data = $this->api_message(-1, "User already exists");
            } else $data = $this->api_message(-1, "Enter credentials");
            return $data;
        }
    }
?>