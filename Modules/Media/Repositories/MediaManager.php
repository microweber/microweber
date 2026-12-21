<?php

namespace Modules\Media\Repositories;

use Conner\Tagging\Model\Tagged;
use MicroweberPackages\MediaPixum\PixumGenerator;
use MicroweberPackages\MediaThumbnail\Repositories\MediaThumbnailRepository;
use MicroweberPackages\Thumbnailer\Libs\PHPImageMagician\ImageLib;
use Modules\Media\Models\Media;
use MicroweberPackages\Thumbnailer\Support\ImageRotator;
use MicroweberPackages\Thumbnailer\Support\Thumbnailer;
use MicroweberPackages\Url\Facades\UrlManager;
use MicroweberPackages\Security\Facades\HtmlClean;
use MicroweberPackages\Http\Facades\Http as MicroweberHttp;
use MicroweberPackages\Database\Facades\DatabaseManager;
use MicroweberPackages\Format\Facades\Format;


class MediaManager
{
    public $app;
    public $tables = array();
    public $table_prefix = false;
    public $download_remote_images = false;
    public $no_cache;

    public $thumbnails_path_in_userfiles = 'cache/thumbnails';

    public function __construct($app = null)
    {
        if (!is_object($this->app)) {
            if (is_object($app)) {
                $this->app = $app;
            } else {
                $this->app = mw();
            }
        }


    }

    public function get_picture($rel_id, $rel_type = false, $full = false)
    {

        if (!$rel_type) {
            $rel_type = morph_name(\Modules\Content\Models\Content::class);
        }

        if ($rel_type == 'post' or $rel_type == 'posts' or $rel_type == 'page' or $rel_type == 'pages' or $rel_type == 'content') {
            $rel_type = morph_name(\Modules\Content\Models\Content::class);
        } elseif ($rel_type == 'category' or $rel_type == 'categories') {
            $rel_type = morph_name(\Modules\Category\Models\Category::class);
        }

        $media = app()->media_repository->getPictureByRelIdAndRelType($rel_id, $rel_type);
        if (!empty($media)) {
            if ($full) {
                return $media;
            }
            return $media['filename'];
        }

        return false;
    }

    public function get_first_image_from_html($html)
    {
        if (preg_match('/<img.+?src="(.+?)"/', $html, $matches)) {
            return $matches[1];
        } elseif (preg_match('/<img.+?src=\'(.+?)\'/', $html, $matches)) {
            return $matches[1];
        } else {
            return false;
        }
    }

    public function get_by_id($id)
    {

        $table = 'media';
        $id = intval($id);
        if ($id == 0) {
            return false;
        }
        $params = array();
        $params['id'] = $id;
        $params['limit'] = 1;

        $params['table'] = $table;
        $params['cache_group'] = 'media/' . $id;

        $q = $this->get($params);
        if (is_array($q) and isset($q[0])) {
            $content = $q[0];

            if (isset($content['image_options']) and $content['image_options'] and is_string($content['image_options'])) {
                $content['image_options'] = @json_decode($content['image_options'], true);
            }


        } else {
            return false;
        }

        return $content;
    }


    public function upload($data)
    {

        $files_utils = mw_filesystem();


        if (php_can_use_func('set_time_limit')) {
            set_time_limit(0);
        }

        if (isset($_SERVER['HTTP_REFERER'])) {
            $ref_str = md5($_SERVER['HTTP_REFERER']);
        } else {
            $ref_str = 'no_HTTP_REFERER';
        }
        $ref_str = 'no_HTTP_REFERER';
        $cache_id = 'upload_progress_' . $ref_str;
        $cache_group = 'media/global';

        $target_path = media_base_path() . 'uploaded' . DS;
        $target_path = normalize_path($target_path, 1);

        // Writes go through Laravel's filesystem (local "public" disk by
        // default, or "s3" when MEDIA_UPLOAD_DISK=s3) — never move_uploaded_file,
        // so uploads keep working with hardened PHP upload settings and can land
        // directly on S3. The relative dir is already per-site (userfiles/<site>)
        // via MW_USERFILES_FOLDER_NAME, giving per-site S3 subfolders for free.
        $disk = media_upload_disk();
        $isLocalDisk = in_array($disk, ['public', 'local'], true);
        $relDir = media_base_path_relative() . 'uploaded/';
        $storage = \Illuminate\Support\Facades\Storage::disk($disk);

        if ($isLocalDisk && !is_dir($target_path)) {
            mkdir_recursive($target_path);
        }
        $rerturn = array();

        if ((!isset($_FILES) or empty($_FILES)) and isset($data['file'])) {
            if (isset($data['name'])) {
                // Only a plain image file name is accepted: no folders, no "..", no hidden files
                // like ".user.ini", and only image extensions. The editor sends "<random>.<type>".
                $data['name'] = $this->_safe_upload_file_name($data['name']);
                if ($data['name'] === null) {
                    return;
                }

                $is_dangerous_file = $files_utils->isDangerousFile($data['name']);
                if ($is_dangerous_file) {
                    return;
                }

                $name = $data['name'];
                if ($isLocalDisk && is_file($target_path . $name)) {
                    $name = date('YmdHis') . $data['name'];
                }
                $relPath = $relDir . $name;

                // Defence in depth: the resolved target must stay inside the upload folder.
                if ($isLocalDisk) {
                    $real_target_dir = realpath(dirname($target_path . $name));
                    $real_upload_dir = realpath($target_path);
                    if ($real_target_dir === false or $real_upload_dir === false or $real_target_dir !== $real_upload_dir) {
                        return;
                    }
                }

                $payload = $data['file'];
                $df = strpos($payload, 'base64,');
                if ($df != false) {
                    $payload = substr($payload, $df + 7);
                    $payload = str_replace(' ', '+', $payload);
                }

                $storage->put($relPath, base64_decode($payload), ['visibility' => 'public']);

                $rerturn['src'] = $isLocalDisk
                    ? UrlManager::link_to_file($target_path . $name)
                    : $storage->url($relPath);
                $rerturn['name'] = $data['name'];

                return json_encode($rerturn);
            }
        } else {
            $allowedExts = array('jpg', 'jpeg', 'gif', 'png', 'bmp');

            //$upl = $this->app->cache_manager->save($_FILES, $cache_id, $cache_group);
            foreach ($_FILES as $item) {
                if (!is_array($item) or !isset($item['name'])) {
                    continue;
                }
                $item['name'] = $this->_safe_upload_file_name($item['name']);
                if ($item['name'] === null) {
                    mw_error('Invalid file name');
                    continue;
                }
                $extension = strtolower(get_file_extension($item['name']));

                $is_dangerous_file = $files_utils->isDangerousFile($item['name']);
                if ($is_dangerous_file) {
                    return;
                }

                if (in_array($extension, $allowedExts)) {
                    if ($item['error'] > 0) {
                        mw_error('Error: ' . $item['error']);
                    } else {
                        $upl = $this->app->cache_manager->save($item, $cache_id, $cache_group);

                        $name = $item['name'];
                        if ($isLocalDisk && is_file($target_path . $name)) {
                            $name = date('YmdHis') . $item['name'];
                        }
                        $relPath = $relDir . $name;
                        $f = $target_path . $name;

                        $progress = (array)$item;
                        $progress['f'] = $f;
                        $upl = $this->app->cache_manager->save($progress, $cache_id, $cache_group);

                        // Stream the temp file to the target disk via Laravel —
                        // no move_uploaded_file / is_uploaded_file, so it works
                        // with locked-down PHP upload handling and targets S3.
                        $uploaded = new \Illuminate\Http\UploadedFile(
                            $item['tmp_name'], $item['name'], $item['type'] ?? null, $item['error'] ?? 0, true
                        );
                        $stored = $storage->putFileAs($relDir, $uploaded, $name, ['visibility' => 'public']);

                        if ($stored) {
                            $rerturn['src'] = $isLocalDisk
                                ? UrlManager::link_to_file($f)
                                : $storage->url($relPath);
                            $rerturn['name'] = $item['name'];
                        }
                    }
                } else {
                    mw_error('Invalid file ext');
                }

                //
                //            $input = fopen("php://input", "r");
                //            $temp = tmpfile();
                //
                //            $realSize = stream_copy_to_stream($input, $temp);
                //            fclose($input);
                //
                //
                //
                //
                //            $target = fopen($f, "w");
                //            fseek($temp, 0, SEEK_SET);
                //            stream_copy_to_stream($temp, $target);
                //            $rerturn['src'] = UrlManager::link_to_file($f);
                //            $rerturn['name'] = $item['name'];
                //            fclose($target);
            }
        }

        return json_encode($rerturn);
    }

    /**
     * Returns a safe file name for media/upload, or null if the name is not acceptable.
     * Any folder part is dropped; the name must not start with a dot (so ".user.ini",
     * ".htaccess" are refused) and must end with a raster image extension.
     */
    private function _safe_upload_file_name($name)
    {
        if (!is_string($name)) {
            return null;
        }

        $name = UrlManager::clean_url_wrappers($name);
        $name = str_replace('\\', '/', $name);
        $name = basename($name);
        $name = trim($name);

        if ($name === '' or $name[0] === '.' or str_contains($name, "\0") or str_contains($name, ':')) {
            return null;
        }

        if (!preg_match('/^[\pL\pN _().+-]+\.([A-Za-z0-9]+)$/u', $name, $m)) {
            return null;
        }

        $allowed = ['jpg', 'jpeg', 'gif', 'png', 'bmp', 'webp'];
        if (!in_array(strtolower($m[1]), $allowed, true)) {
            return null;
        }

        return $name;
    }

    private function base64_to_file($data, $target)
    {
        touch($target);
        if (is_writable($target) == false) {
            throw new \RuntimeException("Target file is not writable: {$target}");
        }
        $whandle = fopen($target, 'wb');
        stream_filter_append($whandle, 'convert.base64-decode', STREAM_FILTER_WRITE);
        fwrite($whandle, $data);
        fclose($whandle);
    }

    public function reorder($data)
    {
        $adm = $this->app->user_manager->is_admin();
        if ($adm == false) {
            mw_error('Error: not logged in as admin.' . __FILE__ . __LINE__);
        }

        $table = 'media';
        foreach ($data as $value) {
            if (is_array($value)) {
                $indx = array();
                $i = 0;
                foreach ($value as $value2) {
                    $indx[$i] = $value2;
                    ++$i;
                }

                DatabaseManager::update_position_field($table, $indx);

                return true;
                // d($indx);
            }
        }
    }

    public function delete($data)
    {
        $adm = $this->app->user_manager->is_admin();
        $ids_to_delete = array();
        if (!isset($data['id']) and (!is_array($data) and intval($data) > 0)) {
            $ids_to_delete[] = intval($data);
        } elseif (isset($data['id']) and is_array($data['id'])) {
            $ids_to_delete = $data['id'];
        } elseif (isset($data['id']) and !is_array($data['id'])) {
            $ids_to_delete[] = intval($data['id']);
        } elseif (isset($data['ids']) and is_array($data['ids'])) {
            $ids_to_delete = $data['ids'];
        } elseif (isset($data['ids']) and !is_array($data['ids'])) {
            $ids_to_delete = explode(',', $data['ids']);
        }
        if ($ids_to_delete) {
            foreach ($ids_to_delete as $delete) {
                $c_id = intval($delete);
                $pic_data = $this->get_by_id($c_id);


                if ($adm == false) {
                    if ($pic_data['created_by'] != $this->app->user_manager->id()) {
                        mw_error('Error: not logged in as admin to delete media.');
                    }
                }
//                if (isset($pic_data['filename'])) {
//                    $fn_remove = UrlManager::to_path($pic_data['filename']);
//                    if (is_file($fn_remove)) {
//                        @unlink($fn_remove);
//                    }
//                }

                DatabaseManager::delete_by_id('media', $c_id);
            }

            return true;
        }
    }

    public function get_all($params)
    {
        if (!is_array($params)) {
            $params = parse_params($params);
        }
        $table = 'media';
        $params['table'] = $table;

        return DatabaseManager::get($params);
    }

    public function get($params)
    {
        $table = 'media';

        if ($params != false and !is_array($params) and intval($params) > 0) {
            $params2 = array();

            $params2['rel_type'] = morph_name(\Modules\Content\Models\Content::class);
            $params2['rel_id'] = intval($params);
            $params = $params2;
        } else {
            $params = parse_params($params);
        }

        if (!isset($params['rel_type']) and isset($params['for'])) {
            $params['rel_type'] = DatabaseManager::assoc_table_name($params['for']);

            if ($params['rel_type'] == morph_name(\Modules\Content\Models\Content::class)) {
                $params['rel_type'] = morph_name(\Modules\Content\Models\Content::class);
            }
        }
        if (!isset($params['rel_type'])) {
            $params['rel_type'] = morph_name(\Modules\Content\Models\Content::class);
        }

        if (!isset($params['limit'])) {
            $params['limit'] = 'nolimit';
        }

        $params['table'] = $table;
        $params['order_by'] = 'position ASC';

        $data = DatabaseManager::get($params);
        if (isset($params['single'])) {
            if (isset($data['image_options']) and !is_array($data['image_options'])) {
                $data['image_options'] = @json_decode($data['image_options'], true);
            }
            return $data;
        }
        // if (media_base_url()) {
        if (!empty($data)) {
            $return = array();
            foreach ($data as $item) {
                if (isset($item['filename']) and $item['filename'] != false) {
                    if (!stristr($item['filename'], '{SITE_URL}')
                        and !stristr($item['filename'], '{MEDIA_URL}')
                        and !stristr($item['filename'], '://')
                        and !stristr($item['filename'], media_base_url())
                    ) {
                        $item['filename'] = media_base_url() . $item['filename'];
                    }
                }

                if (isset($item['title']) and $item['title'] != '') {
                    $item['title'] = html_entity_decode($item['title']);
                    $item['title'] = strip_tags($item['title']);
                    $item['title'] = Format::clean_html($item['title']);
                }

                if (isset($item['image_options']) and !is_array($item['image_options'])) {
                    $item['image_options'] = @json_decode($item['image_options'], true);
                }


                $return[] = $item;
            }

            $data = $return;
        }
        // }

        return $data;
    }

    public function save($data)
    {
        $data = HtmlClean::cleanArray($data);
        $data = xss_clean($data);
        $s = array();

        if (isset($data['content-id'])) {
            $t = trim($data['content-id']);
            $s['rel_id'] = $t;
            $data['rel_type'] = morph_name(\Modules\Content\Models\Content::class);
        } elseif (isset($data['content_id'])) {
            $t = trim($data['content_id']);
            $s['rel_id'] = $t;
            $data['rel_type'] = morph_name(\Modules\Content\Models\Content::class);
        }

        if (isset($data['for'])) {
            $t = trim($data['for']);
            //  throw new \Exception('the "for" parameter is deprecated');


            //  $t = DatabaseManager::assoc_table_name($t);
            $t = DatabaseManager::morphClassFromTable($t);
            $s['rel_type'] = $t;
        }
        if (isset($data['rel_id'])) {
            $t = $data['rel_id'];
            $s['rel_id'] = $t;
        }
        if (isset($data['rel_type'])) {
            $t = $data['rel_type'];
            $t = DatabaseManager::morphClassFromTable($t);

            $s['rel_type'] = $t;
        }

        if (isset($data['for-id'])) {
            $t = trim($data['for-id']);
            $s['rel_id'] = $t;
        }

        if (isset($data['for_id'])) {
            $t = trim($data['for_id']);
            $s['rel_id'] = $t;
        }

        if (isset($data['id'])) {
            $t = intval($data['id']);
            $s['id'] = $t;
        }

        if (isset($data['title'])) {
            $t = ($data['title']);
            $s['title'] = $t;
        }
        if (!isset($data['src']) and isset($data['filename'])) {
            $data['src'] = $data['filename'];
        }

        if (isset($data['src'])) {
            $host = (parse_url(site_url()));

            $host_dir = false;
            if (isset($host['host'])) {
                $host_dir = $host['host'];
                $host_dir = str_ireplace('www.', '', $host_dir);
                $host_dir = str_ireplace('.', '-', $host_dir);
            }

            $url2dir = UrlManager::to_path($data['src']);
            $uploaded_files_dir = media_base_path() . DS . 'uploaded';

            if (isset($s['rel_type']) and isset($s['rel_id'])) {
                $s['rel_type'] = sanitize_path($s['rel_type']);

                $move_uploaded_files_dir = media_base_path() . 'downloaded' . DS . $s['rel_type'] . DS;
                $move_uploaded_files_dir_index = media_base_path() . 'downloaded' . DS . $s['rel_type'] . DS . 'index.php';

                $uploaded_files_dir = normalize_path($uploaded_files_dir);
                if (!is_dir($move_uploaded_files_dir)) {
                    mkdir_recursive($move_uploaded_files_dir);
                    @touch($move_uploaded_files_dir_index);
                }

                $url2dir = normalize_path($url2dir, false);

                $dl_remote = $this->download_remote_images;

                if (isset($data['allow_remote_download']) and $data['allow_remote_download']) {
                    $dl_remote = $data['allow_remote_download'];
                }

                if ($dl_remote and isset($data['src'])) {
                    $ext = get_file_extension($data['src']);
                    $data['media_type'] = self::_guess_media_type_from_file_ext($ext);
                    if ($data['media_type'] != false) {
                        // starting download

                        $is_remote = strtolower($data['src']);

                        if (strstr($is_remote, 'http:') || strstr($is_remote, 'https:')) {
                            $dl_host = (parse_url($is_remote));

                            $dl_host_host_dir = false;
                            if (isset($dl_host['host'])) {
                                $dl_host_host_dir = $dl_host['host'];
                                $dl_host_host_dir = str_ireplace('www.', '', $dl_host_host_dir);
                                $dl_host_host_dir = str_ireplace('.', '-', $dl_host_host_dir);
                            }

                            $move_uploaded_files_dir = $move_uploaded_files_dir . 'external' . DS;
                            if ($dl_host_host_dir) {
                                $move_uploaded_files_dir = $move_uploaded_files_dir . $dl_host_host_dir . DS;
                            }

                            if (!is_dir($move_uploaded_files_dir)) {
                                mkdir_recursive($move_uploaded_files_dir);
                            }

                            $newfile = basename($data['src']);

                            $newfile = preg_replace('/[^\w\._]+/', '_', $newfile);
                            $newfile = $move_uploaded_files_dir . $newfile;

                            if (function_exists('userfiles_disk_is_remote') && userfiles_disk_is_remote()) {
                                // Remote userfiles (S3): fetch to a temp file and
                                // push the external image to the media disk under
                                // the per-site downloaded/ path, then use the bucket
                                // URL. Best-effort — never break the add-media flow.
                                $tmp = tempnam(sys_get_temp_dir(), 'mwdl');
                                try {
                                    MicroweberHttp::url($data['src'])->download($tmp);
                                    if (is_file($tmp) && filesize($tmp) > 0) {
                                        $rel = str_replace('\\', '/', rtrim(media_base_path_relative(), '/')
                                            . '/downloaded/' . $s['rel_type'] . '/external/'
                                            . ($dl_host_host_dir ?: 'ext') . '/' . basename($newfile));
                                        $st = \Illuminate\Support\Facades\Storage::disk(userfiles_disk());
                                        $st->put($rel, file_get_contents($tmp), ['visibility' => 'public']);
                                        $data['src'] = $st->url($rel);
                                    }
                                } catch (\Throwable $e) {
                                    // keep the original external src on failure
                                }
                                @unlink($tmp);
                            } else {
                                if (!is_file($newfile)) {
                                    MicroweberHttp::url($data['src'])->download($newfile);
                                }
                                if (is_file($newfile)) {
                                    $url2dir = UrlManager::to_path($newfile);
                                }
                            }
                        }
                    }
                }

                if (is_file($url2dir)) {
                    $data['src'] = UrlManager::link_to_file($url2dir);
                }
            }

            $s['filename'] = $data['src'];
        }
        if (isset($s['filename']) && !is_string($s['filename'])) {
            return false;
        }

        if (!isset($data['position']) and !isset($s['id'])) {
            $s['position'] = 9999999;
        }

        if (isset($data['for_id'])) {
            $t = trim($data['for_id']);
            $s['rel_id'] = $t;
        }

        if ((!isset($s['id']) or (isset($s['id']) and $s['id'] == 0))
            and isset($s['filename'])
            and is_string($s['filename'])
            and isset($s['rel_id'])
            and isset($s['rel_type'])
        ) {
            $s['filename'] = str_replace(site_url(), '{SITE_URL}', $s['filename']);
            $check = array();
            $check['rel_type'] = $s['rel_type'];
            $check['rel_id'] = $s['rel_id'];
            $check['filename'] = $s['filename'];
            $check['single'] = true;
            $check = $this->get_all($check);
            if (isset($check['id'])) {
                $s['id'] = $check['id'];
            }
        }

        if (!isset($s['id']) and isset($s['filename']) and is_string($s['filename']) and !isset($data['media_type'])) {
            $ext = get_file_extension($s['filename']);
            $data['media_type'] = self::_guess_media_type_from_file_ext($ext);
        }

        if (isset($data['media_type'])) {
            $t = DatabaseManager::escape_string($data['media_type']);
            $s['media_type'] = $t;
        }

        if (isset($data['tags'])) {
            $s['tags'] = $data['tags'];
        }


        if (isset($data['image_options'])) {
            $s['image_options'] = @json_encode($data['image_options']);
        }


        if (isset($s['rel_type']) and isset($s['rel_id'])) {
            $s['rel_id'] = trim($s['rel_id']);
            $table = 'media';
            $s = DatabaseManager::extended_save($table, $s);
            $this->app->cache_manager->delete('media');

            return $s;
        } elseif (isset($s['id'])) {
            $table = 'media';
            $s = DatabaseManager::extended_save($table, $s);
            $this->app->cache_manager->delete('media');

            return $s;
        } else {
            mw_error('Invalid data');
        }
    }

    public function tags($media_id = false, $return_full = false)
    {
        /* $data = array();
         $data['table'] = 'media';
         if ($media_id) {
             $data['id'] = intval($media_id);
         }
         return $this->app->tags_manager->get_values($data, $return_full);*/

        $query = Tagged::query();
        $query->where('taggable_type', 'media');

        if ($media_id) {
            $query->where('taggable_id', $media_id);
        }
        $tags = $query->get();
        $pluck = $tags->pluck('tag_name');
        if ($return_full) {
            return $tags;
        } else {
            return $pluck->toArray();
        }
    }


    /**
     * Generate a pixum placeholder URL.
     *
     * Delegates to the standalone microweber-media-pixum package.
     */
    public function pixum($width = 150, $height = false)
    {
        $h = $height ? intval($height) : intval($width);
        $w = intval($width);
        if ($h <= 0) {
            $h = 1;
        }
        if ($w <= 0) {
            $w = 1;
        }

        return app(PixumGenerator::class)->url($w, $h);
    }

    /**
     * Serve a pixum placeholder image.
     *
     * Delegates image generation to the standalone microweber-media-pixum
     * package and returns the PNG bytes as an HTTP response (no exit() calls).
     * Callers use `return $this->pixum_img()` from route handlers, so this
     * must resolve to a real image response — not a URL string.
     */
    public function pixum_img()
    {
        $w = isset($_REQUEST['width']) ? intval($_REQUEST['width']) : 200;
        $h = isset($_REQUEST['height']) ? intval($_REQUEST['height']) : 200;
        if ($w <= 0) {
            $w = 1;
        }
        if ($h <= 0) {
            $h = 1;
        }

        $path = app(PixumGenerator::class)->generate($w, $h);

        return response(
            (string) @file_get_contents($path),
            200,
            ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=31536000']
        );
    }

    public static function guessMediaTypeFromUrl($url)
    {
        $ext = get_file_extension($url);

        return self::_guess_media_type_from_file_ext($ext);
    }

    private static function _guess_media_type_from_file_ext($ext)
    {
        $type = false;
        switch ($ext) {
            case 'jpeg':
            case 'jpg':
            case 'png':
            case 'gif':
            case 'bpm':
            case 'svg':
                $type = 'picture';
                break;
            case 'avi':
            case 'ogg':
            case 'flv':
            case 'mp4':
            case 'qt':
            case 'mpeg':
                $type = 'video';
                break;
            case 'mp3':
            case 'wav':
            case 'flac':
                $type = 'audio';
                break;
        }

        return $type;
    }

    private function svgScaleHack($svg, $minWidth, $minHeight)
    {
        $reW = '/(.*<svg[^>]* width=")([\d.]+px)(.*)/si';
        $reH = '/(.*<svg[^>]* height=")([\d.]+px)(.*)/si';
        preg_match($reW, $svg, $mw);
        preg_match($reH, $svg, $mh);

        if (!isset($mw[2]) and isset($mh[2])) {
            $mw[2] = $mh[2];
        }

        if (empty($mw)) {
            $width = floatval($minWidth);
            $height = floatval($minHeight);
        } else {
            $width = floatval($mw[2]);
            $height = floatval($mh[2]);
        }

        if (!$width || !$height) {
            return false;
        }

        // scale to make width and height big enough
        $scale = 1;
        if ($width < $minWidth) {
            $scale = $minWidth / $width;
        }
        if ($height < $minHeight) {
            $scale = max($scale, ($minHeight / $height));
        }
        $scale = 1;

        $svg = preg_replace($reW, "\${1}{$width}px\${3}", $svg);
        $svg = preg_replace($reH, "\${1}{$height}px\${3}", $svg);

        return $svg;
    }

    public function thumbnail($src, $width = 200, $height = null, $crop = null)
    {
        if ($src == false) {
            return $this->pixum($width, $height);
        }

        if (is_array($src)) {
            extract($src);
        }

        if (!is_string($src)) {
            return $this->pixum($width, $height);
        }


        $src = html_entity_decode($src);
        $src = htmlspecialchars_decode($src);

        $surl = UrlManager::site();
        //  $surl = UrlManager::site();
        $src = str_replace('{SITE_URL}', $surl, $src);
        $src = str_replace('%7BSITE_URL%7D', $surl, $src);
        $base_src = str_replace($surl, '', $src);

        if (!isset($width)) {
            $width = 200;
        } else {
            $width = intval($width);
        }

        $src = strtok($src, '?');
        if (!isset($height)) {
            $height = 0;
        } else {
            $height = intval($height);
        }

        // S3-hosted userfiles: generate the thumbnail straight from the bucket
        // (stream source -> resize -> upload thumb -> serve S3 URL). Returns null
        // for non-remote / non-bucket sources, so the local flow below runs.
        if (function_exists('userfiles_disk_is_remote') && userfiles_disk_is_remote()) {
            $remoteThumb = $this->_remote_thumbnail($src, $width, $height, $crop);
            if ($remoteThumb !== null) {
                return $remoteThumb;
            }
        }

        $cd = $this->_thumbnails_path() . $width . DS;
        $cd_relative = $this->thumbnails_path_in_userfiles . DS . $width . DS;


        $ext = strtolower(get_file_extension($base_src));
        if ($ext == 'svg') {
            return $src;
        }


        $cache = ($base_src . $width . $height) . '.' . $ext;

        $cache = str_replace(' ', '_', $cache);

        $ext = strtolower(get_file_extension($src));


        if ($this->_is_webp_supported()) {
            $ext = 'webp';
        }
        $is_remote = false;
        if (!stristr($src, $surl)) {
            if (strstr($src, 'http://')) {
                $is_remote = true;
            } elseif (strstr($src, 'https://')) {
                $is_remote = true;
            }
        }

        $cache_id_data = array();
        $cache_id_data['mtime'] = '';
        if (!$is_remote and @is_file($base_src)) {
            $cache_id_data['mtime'] = filemtime($base_src);
        }
        $cache_id_data['base_src'] = $base_src;
        $cache_id_data['ext'] = $ext;


        $src_for_db = $src;
        if (!$is_remote) {
            $src_for_db = str_replace(site_url(), '{SITE_URL}', $src);
        }

        $cache_id_data['src'] = $src_for_db;

        $cache_id_data['width'] = $width;
        $cache_id_data['height'] = $height;
        if ($crop) {
            $cache_id_data['crop'] = $crop;
        }
        $cache_id_without_ext = 'tn-' . $this->tn_cache_id($cache_id_data);
        $cache_id = $cache_id_without_ext . '.' . $ext;
        $cache_path = $cd . $cache_id;
        $cache_path_relative = $cd_relative . $cache_id;
        $cache_path = normalize_path($cache_path, false);
        $cache_path_relative = normalize_path($cache_path_relative, false);

        if ($is_remote) {
            return $src;
        } elseif (@is_file($cache_path)) {

            $cache_path = UrlManager::link_to_file($cache_path);

            return $cache_path;
        } else {

            if (stristr($base_src, 'pixum_img')) {
                app(MediaThumbnailRepository::class)->removeByFilename($cache_id_without_ext);
                return $this->pixum($width, $height);
            }
            $file_exists_local = url2dir($src);

            if (!@is_file($file_exists_local)) {
                app(MediaThumbnailRepository::class)->removeByFilename($cache_id_without_ext);
                return $this->pixum($width, $height);
            }


            $cache_id_data['cache_path_relative'] = $cache_path_relative;


            $tnRepo = app(MediaThumbnailRepository::class);
            $check = $tnRepo->findByFilename($cache_id_without_ext);


            if (!$check) {
                $media_tn_temp = $tnRepo->store($cache_id_without_ext, $cache_id_data);

                return UrlManager::site('api/image-generate-tn-request/') . $media_tn_temp->uuid . '?saved';
            } elseif (isset($check['image_options']) and isset($check['image_options']['cache_path_relative'])) {
                $file_check = normalize_path(userfiles_path() . '' . $check['image_options']['cache_path_relative'], false);

                if (is_file($file_check)) {
                    return userfiles_url() . $check['image_options']['cache_path_relative'];
                }

            }

            return UrlManager::site('api/image-generate-tn-request/') . $check['uuid'] . '?finded';
        }

    }

    public function thumbnail_img($params)
    {

        extract($params);

        if (!isset($width)) {
            $width = 200;
        } else {
            $width = intval($width);
        }

        if (!isset($height)) {
            $height = null;
        } else {
            $height = intval($height);
        }

        if (!isset($crop)) {
            $crop = null;
        } else {
            $crop = trim($crop);
        }


        if (!isset($src) or $src == false) {
            return $this->pixum($width, $height);
        }

        $src = strtok($src, '?');
        $src_orig = $src;


        $surl = UrlManager::site();
        $local = false;

        $media_url = media_base_url();
        $media_url = trim($media_url);
        $src = str_replace('{SITE_URL}', $surl, $src);
        $src = str_replace('%7BSITE_URL%7D', $surl, $src);
        $src = sanitize_path($src);

        if (strstr($src, $surl) or strpos($src, $surl)) {
            $src = str_replace($surl . '/', $surl, $src);
            //$src = str_replace($media_url, '', $src);
            $src = str_replace($surl, '', $src);
            $src = ltrim($src, DS);
            $src = ltrim($src, '/');
            $src = rtrim($src, DS);
            $src = rtrim($src, '/');
            $src = public_path('/') . $src;
            //  $src = media_uploads_path('/') . $src;
            // $src = base_path('/') . $src;
            //  dd($src);
            //$src = MW_ROOTPATH . $src;
            //$src = MW_ROOTPATH . $src;
            $src = normalize_path($src, false);
        } else {
            $src = UrlManager::clean_url_wrappers($src);

            $src1 = media_base_path() . $src;
            $src1 = normalize_path($src1, false);

            // $src2 = MW_ROOTPATH . $src;


            $src2 = public_path('/') . $src;
            $src2 = normalize_path($src2, false);
            $src3 = strtolower($src2);

            if (is_file($src1)) {
                $src = $src1;
            } elseif (is_file($src2)) {
                $src = $src2;
            } elseif (is_file($src3)) {
                $src = $src3;
            } elseif (is_file($src)) {

            } else {
                $no_img = true;

                if ($no_img) {
                    return $this->pixum_img();
                }
            }
        }
        $media_root = media_base_path();


        $cd = $this->_thumbnails_path() . $width . DS;

        if (!is_dir($cd)) {
            mkdir_recursive($cd);
        }

        $index_file = $cd . 'index.html';
        if (!is_file($index_file)) {
            file_put_contents($index_file, 'Thumbnail directory is not allowed');
        }
        if (!isset($ext)) {
            $ext = strtolower(get_file_extension($src));
        }
        if ($ext == 'webp') {
            if (!$this->_is_webp_supported()) {
                $ext = strtolower(get_file_extension($src));

            }
        }
        $cache = $this->tn_cache_id($params) . '.' . $ext;
        $cache = sanitize_path($cache);

        if (isset($cache_id)) {
            $cache = sanitize_path($cache_id);
        }
        $cache_path = $cd . $cache;
        if (isset($cache_path_relative)) {
            $cache_path = normalize_path(media_base_path() . $cache_path_relative, false);
        }


        if (file_exists($cache_path)) {

            if (!isset($return_cache_path)) {
                if (!headers_sent()) {
                    if (isset($_SERVER['HTTP_IF_MODIFIED_SINCE'])) {
                        $if_modified_since = preg_replace('/;.*$/', '', $_SERVER['HTTP_IF_MODIFIED_SINCE']);
                    } else {
                        $if_modified_since = '';
                    }
                    $mtime = filemtime($src);
                    $gmdate_mod = gmdate('D, d M Y H:i:s', $mtime) . ' GMT';
                    if ($if_modified_since == $gmdate_mod) {
                        // header('HTTP/1.0 304 Not Modified');
                    }
                }
            }

        } else {
            $src = UrlManager::clean_url_wrappers($src);
            $ext = strtolower(get_file_extension($src));

            if (is_file($src)) {
                if (($ext) == 'svg') {
                    $res1 = file_get_contents($src);
                    $res1 = $this->svgScaleHack($res1, $width, $height);
                    file_put_contents($cache_path, $res1);
                } else {

                    if ($ext == 'jpg' || $ext == 'jpeg' || $ext == 'gif' || $ext == 'png' || $ext == 'bmp' || $ext == 'webp') {

                        if (!$height) {
                            $height = $width;
                        }
                        $tn = new Thumbnailer($src);
                        $thumbOptions = array('height' => $height, 'width' => $width);
                        if ($crop) {
                            $thumbOptions['crop'] = $crop;
                        }

                        $cache_path_dir = dirname($cache_path);
                        if (!is_dir($cache_path_dir)) {
                            mkdir_recursive($cache_path_dir);
                        }
                        $tn->createThumb($thumbOptions, $cache_path);

                        if (!defined('MW_NO_OUTPUT_CACHE')) {
                            define('MW_NO_OUTPUT_CACHE', true);
                        }


                        unset($tn);

                    } else {
                        return $this->pixum_img();
                    }
                }
            }
        }

        if (isset($return_cache_path) and $return_cache_path) {

            //  $cache_path = dir2url($cache_path);

            return $cache_path;
        }

        if (is_file($cache_path)) {
            $mg = $this->outputImageFile($cache_path);

            return $mg;
        } else {

            return $this->pixum_img();
        }
    }


    public function outputImageFile($cache_path)
    {
        $ext = get_file_extension($cache_path);
        if ($ext == 'jpg') {
            $ext = 'jpeg';
        }

        $mimeType = ($ext == 'svg') ? 'image/svg+xml' : 'image/' . $ext;
        $fileSize = filesize($cache_path);

        $imageLib = new ImageLib($cache_path);
        if (!$imageLib->testIsImage()) {


            return $this->pixum_img();
        }


        return $imageLib->displayImage($ext);


    }

    public function rotate_media_file_by_id($mediaId)
    {
        $media = Media::where('id', $mediaId)->first();
        if (!$media) {
            return;
        }

        $filename = $media->filename;
        $filename = url2dir($filename);
        if ($filename and is_file($filename)) {


            $rotator = new ImageRotator($filename);
            $rotator->rotateAndSave(90);

            $this->app->cache_manager->delete('media');
        }
    }

    public function tn_cache_id($params)
    {
        $tnhash = crc32(json_encode($params));
        if (isset($params['src'])) {
            $src = basename($params['src']);
            $src = no_ext($src);
            if ($src) {
                $src = str_slug($src);
                $tnhash = $src . '-' . $tnhash;
            }
        }

        return $tnhash;
    }

    public function relative_media_start_path()
    {


        static $path;
        if ($path == false) {
            $environment = app()->environment();

            $path = MW_MEDIA_FOLDER_NAME . '/' . $environment . '';
        }

        return $path;
    }


    private function _is_webp_supported()
    {
        if (function_exists('imagewebp') and $_SERVER and isset($_SERVER['HTTP_ACCEPT']) and is_string($_SERVER['HTTP_ACCEPT']) and strpos($_SERVER['HTTP_ACCEPT'], 'image/webp') !== false) {
            return true;
        }
    }

    /**
     * Generate a thumbnail for an image that lives on the remote (S3) userfiles
     * disk. Streams the source from the bucket to a temp file, resizes it with
     * the thumbnailer, uploads the thumbnail back to the bucket (per-site path),
     * caches the mapping in the DB and returns the public S3 URL.
     *
     * Returns null when $src is not one of our bucket URLs (so the caller falls
     * back to the normal local flow) or on any failure (best-effort). Uses only
     * GetObject/PutObject — never list/head — matching restricted bucket creds.
     * Local disk use is limited to short-lived temp files.
     */
    private function _remote_thumbnail($src, $width, $height, $crop)
    {
        if (!function_exists('userfiles_disk') || !function_exists('media_base_path_relative')) {
            return null;
        }
        $disk = userfiles_disk();

        try {
            $storage = \Illuminate\Support\Facades\Storage::disk($disk);

            // Derive the bucket base URL from the disk itself, then the object's
            // disk-relative path. Bail if $src isn't served by this bucket.
            $probe = $storage->url('__MW_TN_PROBE__');
            $pos = strpos($probe, '__MW_TN_PROBE__');
            if ($pos === false) {
                return null;
            }
            $base = substr($probe, 0, $pos);
            if ($base === '' || strpos($src, $base) !== 0) {
                return null;
            }
            $srcRel = ltrim(strtok(substr($src, strlen($base)), '?'), '/');
            if ($srcRel === '') {
                return null;
            }

            $ext = strtolower(pathinfo($srcRel, PATHINFO_EXTENSION));
            if ($ext === 'svg') {
                return $src; // vector — no raster thumbnail needed
            }
            if (!in_array($ext, ['jpg', 'jpeg', 'gif', 'png', 'bmp', 'webp'], true)) {
                return null;
            }
            if (!$height) {
                $height = $width;
            }

            $cacheKey = 'tn-' . crc32($srcRel . '|' . $width . '|' . $height . '|' . json_encode($crop));
            $thumbRel = rtrim(media_base_path_relative(), '/') . '/cache/thumbnails/' . $width . '/' . $cacheKey . '.' . $ext;

            // Already generated? Return the cached bucket URL (DB cache — never
            // probes S3, since head/list are denied on restricted creds).
            $tnRepo = app(\MicroweberPackages\MediaThumbnail\Repositories\MediaThumbnailRepository::class);
            $existing = $tnRepo->findByFilename($cacheKey);
            if ($existing && isset($existing['image_options']['remote_url'])) {
                return $existing['image_options']['remote_url'];
            }

            // Stream the original down to a temp file (GetObject).
            $stream = $storage->readStream($srcRel);
            if (!$stream) {
                return null;
            }
            $tmpSrc = tempnam(sys_get_temp_dir(), 'mwtn') . '.' . $ext;
            file_put_contents($tmpSrc, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }

            // Resize locally (temp in / temp out), then upload + clean up.
            $tmpThumb = app(\MicroweberPackages\Thumbnailer\ThumbnailGenerator::class)
                ->generate($tmpSrc, (int) $width, (int) $height, $crop);
            @unlink($tmpSrc);

            if (!$tmpThumb || !is_file($tmpThumb)) {
                return null;
            }

            $storage->put($thumbRel, file_get_contents($tmpThumb), ['visibility' => 'public']);
            @unlink($tmpThumb);

            $url = $storage->url($thumbRel);
            $tnRepo->store($cacheKey, ['remote_url' => $url, 'cache_path_relative' => $thumbRel]);

            return $url;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function _thumbnails_path()
    {

        $userfiles_dir = media_base_path();
        $userfiles_cache_dir = normalize_path($userfiles_dir . $this->thumbnails_path_in_userfiles);

        // media_base_path() . 'thumbnail' . DS;

        return $userfiles_cache_dir;
    }
}
