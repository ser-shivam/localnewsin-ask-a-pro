<?php
/**
 * Centralized logging for Ask A Pro (Stripe, webhooks, checkout flows).
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * File-based logs under wp-content/uploads/aap-ask-a-pro-logs when aap_enable_logging is on.
 */
class AAP_Logger {

    /**
     * @var self|null
     */
    private static $instance = null;

    /**
     * @var string
     */
    private $log_dir = '';

    /**
     * @var array<int, string>
     */
    private $errors = array();

    /**
     * Singleton.
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->log_dir = WP_CONTENT_DIR . '/uploads/aap-ask-a-pro-logs';
        $this->ensure_log_directory();
    }

    /**
     * Ensure log directory exists and is protected.
     */
    private function ensure_log_directory() {
        if (!file_exists($this->log_dir)) {
            $created = wp_mkdir_p($this->log_dir);
            if (!$created) {
                $this->errors[] = 'Failed to create log directory: ' . $this->log_dir;
                return false;
            }
        }

        if (!is_writable($this->log_dir)) {
            $this->errors[] = 'Log directory is not writable: ' . $this->log_dir;
            return false;
        }

        $htaccess_file = $this->log_dir . '/.htaccess';
        if (!file_exists($htaccess_file)) {
            @file_put_contents($htaccess_file, "deny from all\n");
        }

        $index_file = $this->log_dir . '/index.php';
        if (!file_exists($index_file)) {
            @file_put_contents($index_file, "<?php\n// Silence is golden.\n");
        }

        return true;
    }

    /**
     * Whether plugin logging is enabled (independent of WP_DEBUG).
     */
    public function is_logging_enabled() {
        return (bool) get_option('aap_enable_logging', 0);
    }

    /**
     * Append raw content to a daily log file.
     *
     * @param string $log_type Short slug (e.g. stripe, webhook).
     * @param string $content  Full entry text.
     * @return bool|int Bytes written or false.
     */
    public function write_log($log_type, $content) {
        if (!$this->ensure_log_directory()) {
            return false;
        }

        $log_file = $this->log_dir . '/' . sanitize_file_name($log_type) . '-' . current_time('Y-m-d') . '.log';

        $result = @file_put_contents($log_file, $content, FILE_APPEND | LOCK_EX);

        if ($result === false) {
            $this->errors[] = 'Failed to write log file: ' . $log_file;
            return false;
        }

        return $result;
    }

    /**
     * Structured event log (channel becomes filename prefix).
     *
     * @param string               $channel Short slug: stripe, webhook, signup, etc.
     * @param string               $title   One-line summary.
     * @param array<string, mixed> $context Optional serializable context (no secrets).
     */
    public function log_event($channel, $title, array $context = array()) {
        if (!$this->is_logging_enabled()) {
            return false;
        }

        $channel = sanitize_file_name((string) $channel);
        if ($channel === '') {
            $channel = 'general';
        }

        $timestamp = current_time('mysql');
        $entry = "\n" . str_repeat('-', 72) . "\n";
        $entry .= 'Timestamp: ' . $timestamp . "\n";
        $entry .= $title . "\n";

        if (!empty($context)) {
            $entry .= wp_json_encode($context, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
        }

        $entry .= str_repeat('-', 72) . "\n";

        return $this->write_log($channel, $entry);
    }

    /**
     * Log helper without fetching instance at call sites.
     *
     * @param string               $channel
     * @param string               $title
     * @param array<string, mixed> $context
     */
    public static function maybe_log($channel, $title, array $context = array()) {
        self::get_instance()->log_event($channel, $title, $context);
    }

    /**
     * @return array<int, string>
     */
    public function get_errors() {
        return $this->errors;
    }

    public function clear_errors() {
        $this->errors = array();
    }

    /**
     * @return string
     */
    public function get_log_dir() {
        return $this->log_dir;
    }

    /**
     * @return array<string, mixed>
     */
    public function get_status() {
        $status = array(
            'log_dir' => $this->log_dir,
            'directory_exists' => file_exists($this->log_dir),
            'directory_writable' => is_writable($this->log_dir),
            'errors' => $this->errors,
        );

        if (file_exists($this->log_dir)) {
            $status['directory_permissions'] = substr(sprintf('%o', fileperms($this->log_dir)), -4);
        }

        return $status;
    }

    /**
     * @return array<string, int> filename => bytes
     */
    public function get_log_files() {
        $files = array();
        if (file_exists($this->log_dir) && is_dir($this->log_dir)) {
            $items = scandir($this->log_dir);
            foreach ($items as $item) {
                if ($item === '.' || $item === '..' || $item === '.htaccess' || $item === 'index.php') {
                    continue;
                }
                if (!preg_match('/\.(log|lock)$/i', $item)) {
                    continue;
                }
                $file_path = $this->log_dir . '/' . $item;
                if (is_file($file_path)) {
                    $files[$item] = filesize($file_path);
                }
            }
        }
        krsort($files, SORT_STRING);
        return $files;
    }

    /**
     * @param string $filename Basename only.
     */
    private function is_allowed_logdir_basename($filename) {
        if (!is_string($filename) || $filename === '') {
            return false;
        }
        $filename = wp_basename($filename);
        return (bool) preg_match('/^[A-Za-z0-9._-]+(\.log|\.lock)$/i', $filename);
    }

    /**
     * @param string $filename Basename.
     * @return string|false
     */
    private function resolve_authorized_log_file_path($filename) {
        if (!$this->is_allowed_logdir_basename($filename)) {
            return false;
        }
        $filename = wp_basename($filename);
        $this->ensure_log_directory();
        $log_dir = realpath($this->log_dir);
        if ($log_dir === false || !is_dir($log_dir)) {
            return false;
        }
        $path = $log_dir . DIRECTORY_SEPARATOR . $filename;
        if (!is_file($path)) {
            return false;
        }
        $real_file = realpath($path);
        $log_dir_n = wp_normalize_path($log_dir);
        if ($real_file === false) {
            return false;
        }
        $real_n = wp_normalize_path($real_file);
        if (0 !== strpos($real_n, trailingslashit($log_dir_n))) {
            return false;
        }
        return $path;
    }

    /**
     * @param string $filename  Basename.
     * @param int    $max_bytes
     * @return array<string, mixed>
     */
    public function read_log_file_for_admin($filename, $max_bytes = 1048576) {
        if (!is_string($filename) || $filename === '') {
            return array('ok' => false, 'error' => 'invalid');
        }
        if ($max_bytes < 1) {
            $max_bytes = 1048576;
        }
        $path = $this->resolve_authorized_log_file_path($filename);
        if ($path === false) {
            if (!$this->is_allowed_logdir_basename($filename)) {
                return array('ok' => false, 'error' => 'invalid');
            }
            return array('ok' => false, 'error' => 'notfound');
        }
        if (!is_readable($path)) {
            return array('ok' => false, 'error' => 'read');
        }
        $filename = wp_basename($path);
        $size = (int) @filesize($path);
        if ($size < 0) {
            $size = 0;
        }
        $truncated = $size > $max_bytes;
        $read_len = 0;
        $content = '';
        if ($size === 0) {
            $read_len = 0;
        } else {
            $read_len = min($size, (int) $max_bytes);
            $fh = @fopen($path, 'rb');
            if (!$fh) {
                return array('ok' => false, 'error' => 'read');
            }
            if ($truncated) {
                fseek($fh, $size - $read_len, SEEK_SET);
            } else {
                fseek($fh, 0, SEEK_SET);
            }
            $content = (string) fread($fh, $read_len);
            fclose($fh);
        }
        return array(
            'ok' => true,
            'content' => $content,
            'file_name' => $filename,
            'file_size' => $size,
            'truncated' => $truncated,
            'bytes_shown' => (int) $read_len,
        );
    }

    /**
     * @param string $filename Basename.
     * @return array<string, mixed>
     */
    public function delete_log_file_for_admin($filename) {
        if (!is_string($filename) || $filename === '') {
            return array('ok' => false, 'error' => 'invalid');
        }
        $path = $this->resolve_authorized_log_file_path($filename);
        if ($path === false) {
            return array(
                'ok' => false,
                'error' => is_string($filename) && $this->is_allowed_logdir_basename($filename) ? 'notfound' : 'invalid',
            );
        }
        $dir = dirname($path);
        if (!is_writable($dir)) {
            return array('ok' => false, 'error' => 'perm');
        }
        if (!@unlink($path)) {
            return array('ok' => false, 'error' => 'delete');
        }
        return array('ok' => true, 'file_name' => wp_basename($path));
    }

    /**
     * @return array<string, mixed>
     */
    public function delete_all_log_files_for_admin() {
        $this->ensure_log_directory();
        $log_dir = realpath($this->log_dir);
        if ($log_dir === false || !is_dir($log_dir)) {
            return array('ok' => false, 'error' => 'nologdir');
        }
        if (!is_writable($log_dir)) {
            return array('ok' => false, 'error' => 'perm');
        }
        $log_dir_n = wp_normalize_path($log_dir);
        $items = @scandir($log_dir);
        if (!is_array($items)) {
            return array('ok' => false, 'error' => 'read');
        }
        $deleted = 0;
        $failed = 0;
        foreach ($items as $item) {
            if ($item === '.' || $item === '..' || $item === '.htaccess' || $item === 'index.php') {
                continue;
            }
            if (!$this->is_allowed_logdir_basename($item)) {
                continue;
            }
            $path = $log_dir . DIRECTORY_SEPARATOR . $item;
            if (!is_file($path)) {
                continue;
            }
            $real_file = realpath($path);
            if ($real_file === false) {
                continue;
            }
            $real_n = wp_normalize_path($real_file);
            if (0 !== strpos($real_n, trailingslashit($log_dir_n))) {
                continue;
            }
            if (@unlink($path)) {
                ++$deleted;
            } else {
                ++$failed;
            }
        }
        return array(
            'ok' => true,
            'deleted' => $deleted,
            'failed' => $failed,
        );
    }
}
