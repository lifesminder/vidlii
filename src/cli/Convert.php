<?php
    /**
     * VidLii CLI
     * (c) LifesMinder
     *
     * Converter command
     */

    namespace VidLii\CLI;

    class Convert extends \VidLii\CLI {
        public function __construct(string $path, array $args = [], $api = null) {
            $this->path = $path;
            $this->args = $args;
            $this->api = $api;
        }

        public function run() {
            error_reporting(E_ALL & ~E_DEPRECATED & ~E_WARNING & ~E_NOTICE);
            // Paths below are relative to the project root
            chdir($this->path);

            $bin_path = (PHP_OS == "WINNT") ? "bin\\win" : "bin/linux";
            if(PHP_OS == "WINNT") {
                $config = [
                    'ffmpeg.binaries' => "$bin_path\\ffmpeg.exe",
                    'ffprobe.binaries' => "$bin_path\\ffprobe.exe"
                ];
            } else {
                $config = [
                    'ffmpeg.binaries' => "$bin_path/ffmpeg",
                    'ffprobe.binaries' => "$bin_path/ffprobe"
                ];
            }
            $config += [
                'timeout' => 12000,
                'ffmpeg.threads' => 12
            ];
            $ffmpeg = \FFMpeg\FFMpeg::create($config);
            $ffprobe = \FFMpeg\FFProbe::create();

            $preConvs = scandir("usfi/conv");
            for($i = 0; $i < count($preConvs); $i++) {
                $id = $preConvs[$i];

                // These are directory listing-specific dots
                if($id == "." || $id == "..") {
                    continue;
                }

                if(end(explode(".", $id)) == "file") {
                    $id = explode(".", $id)[0];
                    $full_path = "usfi/conv/$id";
                    $video = $ffmpeg->open($full_path.".file");
                    $duration = floor($ffprobe->format($full_path.".file")->get('duration'));

                    if(!file_exists($full_path.".jpg")) {
                        // 1: Generating a good thumbnail
                        echo "[$id] Generating thumbnail...\n";
                        $frame = $video->frame(\FFMpeg\Coordinate\TimeCode::fromSeconds(rand(0, $duration)));
                        $frame->save("usfi/conv/$id.jpg");
                    }
                    if(!file_exists($full_path.".mp4")) {
                        // 2: Converting to MP4
                        $mark_as_converting = $this->api->db("UPDATE videos set length = $duration, status = 1 where url = '$id'");
                        $format = new \FFMpeg\Format\Video\X264();
                        $format->on("progress", function($video, $format, $percentage) use ($id) {
                            echo "\r[$id] Converting ($percentage%)";
                        });
                        $video->filters()->resize(new \FFMpeg\Coordinate\Dimension(854, 480))->synchronize();
                        $video->save($format, "usfi/conv/$id.mp4");
                        echo "\n";
                    }

                    // 2.1: Partners also get an HD (720p) version, if the source is HD itself
                    $partner = $this->api->db("SELECT users.partner from videos join users on users.username = videos.uploaded_by where videos.url = '$id'");
                    $height = $ffprobe->streams($full_path.".file")->videos()->first()->get('height');
                    if(($partner["data"]["partner"] ?? 0) == 1 && $height >= 720 && !file_exists($full_path.".hd.mp4")) {
                        $hd_video = $ffmpeg->open($full_path.".file");
                        $hd_format = new \FFMpeg\Format\Video\X264();
                        $hd_format->on("progress", function($video, $format, $percentage) use ($id) {
                            echo "\r[$id] Converting HD ($percentage%)";
                        });
                        $hd_video->filters()->resize(new \FFMpeg\Coordinate\Dimension(1280, 720))->synchronize();
                        $hd_video->save($hd_format, "usfi/conv/$id.hd.mp4");
                        echo "\n";
                    }
                }

                // 3: Finalizing (there should be an alternative way to hold videos)
                if(file_exists("usfi/conv/$id.mp4")) {
                    rename("usfi/conv/$id.mp4", "usfi/v/$id.mp4");
                    @unlink("usfi/conv/$id.file");
                }
                if(file_exists("usfi/conv/$id.hd.mp4")) {
                    rename("usfi/conv/$id.hd.mp4", "usfi/v/$id.hd.mp4");
                    $mark_as_hd = $this->api->db("UPDATE videos set hd = 1 where url = '$id'");
                }
                // 3.1: Uploading thumbnail to DB
                $id = explode(".", $id)[0];
                $thumbnail = base64_encode(file_get_contents("usfi/conv/$id.jpg"));
                $update_thumb = $this->api->db("UPDATE videos set thumbnail = '$thumbnail' where url = '$id'");
                if($update_thumb["status"] >= 0) unlink("usfi/conv/$id.jpg");
                // 3.2: Updating status
                $mark_as_complete = $this->api->db("UPDATE videos set status = 2 where url = '$id'");
                $delete_from_converting = $this->api->db("DELETE from converting where url = '$id'");
            }
        }
    }
?>
