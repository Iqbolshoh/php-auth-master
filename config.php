<?php
// === [DATABASE CONFIGURATION] ===

// Values come from the environment; the defaults suit a local XAMPP/MAMP setup.
define("DB_SERVER", getenv('DB_SERVER') ?: "localhost");
define("DB_USERNAME", getenv('DB_USERNAME') ?: "root");
define("DB_PASSWORD", getenv('DB_PASSWORD') ?: "");
define("DB_NAME", getenv('DB_NAME') ?: "auth_master_db");

// Dynamically determine the base site URL (the Host header is reduced to safe characters)
define("IS_HTTPS", ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['REQUEST_SCHEME'] ?? '') === 'https');
define("SITE_HOST", preg_replace('/[^A-Za-z0-9.:\[\]-]/', '', $_SERVER['HTTP_HOST'] ?? 'localhost'));
define("SITE_PATH", (IS_HTTPS ? 'https' : 'http') . "://" . SITE_HOST);

// Remember-me cookie lifetime (30 days)
define('COOKIE_LIFETIME', 86400 * 30);

// Profile pictures: allowed MIME types => file extension, and the size limit
define('AVATAR_TYPES', [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/gif' => 'gif',
    'image/webp' => 'webp'
]);
define('AVATAR_MAX_BYTES', 2 * 1024 * 1024);
define('AVATAR_DIR', __DIR__ . '/src/images/profile_picture/');

// Set the system timezone to GMT-5
date_default_timezone_set('Etc/GMT-5');

// Define user roles and their corresponding dashboard paths
define('ROLES', [
    'admin' => '/admin/',
    'user' => '/'
]);

class Database
{
    private $conn;

    public function __construct()
    {
        try {
            $this->conn = new PDO(
                "mysql:host=" . DB_SERVER . ";dbname=" . DB_NAME,
                DB_USERNAME,
                DB_PASSWORD,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );
            // Keep MySQL's CURRENT_TIMESTAMP in the same zone as PHP's date()
            $this->conn->exec("SET time_zone = '" . date('P') . "'");
        } catch (PDOException $e) {
            error_log("Database connection error: " . $e->getMessage());
            http_response_code(500);
            die("Database connection error. Please try again later.");
        }
    }

    /**
     * Execute an SQL query.
     *
     * @param string $sql The SQL statement.
     * @param array $params Parameters for the prepared statement.
     * @return PDOStatement The executed statement.
     */
    public function execute($sql, $params = [])
    {
        try {
            $stmt = $this->conn->prepare($sql);
            $stmt->execute($params);
            return $stmt;
        } catch (PDOException $e) {
            error_log("Query error: " . $e->getMessage());
            http_response_code(500);
            die(json_encode(['status' => 'error', 'title' => 'Error!', 'message' => 'Something went wrong. Please try again later.']));
        }
    }

    /**
     * Retrieve records from a database table.
     *
     * @param string $table Table name.
     * @param string $columns Columns to select (default: "*").
     * @param string $condition WHERE clause condition (default: none).
     * @param array $params Parameters for the condition.
     * @return array The result set.
     */
    public function select($table, $columns = "*", $condition = "", $params = [])
    {
        return $this->execute(
            "SELECT $columns FROM $table" . ($condition ? " WHERE $condition" : ""),
            $params
        )->fetchAll();
    }

    /**
     * Insert a new record into a table.
     *
     * @param string $table Table name.
     * @param array $data Associative array of column => value.
     * @return int The last inserted ID.
     */
    public function insert($table, $data)
    {
        $keys = implode(', ', array_keys($data));
        $placeholders = implode(', ', array_fill(0, count($data), '?'));
        $this->execute("INSERT INTO $table ($keys) VALUES ($placeholders)", array_values($data));
        return $this->conn->lastInsertId();
    }

    /**
     * Update existing records in a table.
     *
     * @param string $table Table name.
     * @param array $data Associative array of columns and values to update.
     * @param string $condition Condition for selecting records to update.
     * @param array $params Additional parameters for the condition.
     * @return int Number of affected rows.
     */
    public function update($table, $data, $condition, $params = [])
    {
        $set = implode(", ", array_map(fn($k) => "$k = ?", array_keys($data))); // Prepare SET clause
        return $this->execute(
            "UPDATE $table SET $set WHERE $condition",
            array_merge(array_values($data), $params)
        )->rowCount();
    }

    /**
     * Delete records from a table.
     *
     * @param string $table Table name.
     * @param string $condition Condition to filter records to delete.
     * @param array $params Additional parameters for the condition.
     * @return int Number of deleted rows.
     */
    public function delete($table, $condition, $params = [])
    {
        return $this->execute("DELETE FROM $table WHERE $condition", $params)->rowCount();
    }

    /**
     * Count the number of records in a table.
     *
     * @param string $table Table name.
     * @param string $condition Optional condition to filter records.
     * @param array $params Additional parameters for the condition.
     * @return int The count of matching records.
     */
    public function count($table, $condition = "", $params = [])
    {
        return $this->execute(
            "SELECT COUNT(*) as total FROM $table" . ($condition ? " WHERE $condition" : ""),
            $params
        )->fetch()['total'];
    }

    /**
     * Check if user session is valid and has the required role.
     *
     * @param string $role Required user role.
     */
    public function check_session($role)
    {
        if (($_SESSION['loggedin'] ?? false) !== true || ($_SESSION['user']['role'] ?? '') !== $role) {
            header("Location: " . SITE_PATH . "/login/");
            exit;
        }

        if (!$this->select('active_sessions', '*', 'session_token = ?', [session_id()])) {
            header("Location: " . SITE_PATH . "/logout/");
            exit;
        }
    }

    /**
     * Generate CSRF token and store it in session.
     *
     * @return string The generated CSRF token.
     */

    public function generate_csrf_token()
    {
        return $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    /**
     * Start an authenticated session for a user: a fresh session id (no fixation),
     * the remember-me cookie and a row in active_sessions.
     *
     * @param array $user The user row (the password hash is removed here).
     */
    public function start_user_session($user)
    {
        session_regenerate_id(true);
        unset($user['password']);
        $_SESSION['loggedin'] = true;
        $_SESSION['user'] = $user;

        set_auth_cookie('session_token', session_id(), time() + COOKIE_LIFETIME);

        $this->insert('active_sessions', [
            'user_id' => $user['id'],
            'device_name' => get_device_name(),
            'ip_address' => get_ip(),
            'last_activity' => date('Y-m-d H:i:s'),
            'session_token' => session_id()
        ]);
    }
}

/**
 * Set (or clear, with a past expiry) one of the auth cookies.
 */
function set_auth_cookie($name, $value, $expires)
{
    setcookie($name, $value, [
        'expires' => $expires,
        'path' => '/',
        'secure' => IS_HTTPS,
        'httponly' => true,
        'samesite' => 'Strict'
    ]);
}

/**
 * The client IP. X-Forwarded-For is ignored: any client can send it,
 * so trusting it would let anyone reset the login lockout.
 */
function get_ip()
{
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

/**
 * Store an uploaded profile picture after checking that it really is an image.
 *
 * @param array $file An entry of $_FILES.
 * @param string $old_name The current picture, deleted once the new one is stored.
 * @return array ['ok' => bool, 'name' => string|null, 'message' => string|null]
 */
function store_profile_picture($file, $old_name)
{
    if ($file['size'] > AVATAR_MAX_BYTES) {
        return ['ok' => false, 'name' => null, 'message' => 'The image must be 2 MB or smaller!'];
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!isset(AVATAR_TYPES[$mime]) || @getimagesize($file['tmp_name']) === false) {
        return ['ok' => false, 'name' => null, 'message' => 'Only JPG, PNG, GIF or WebP images are allowed!'];
    }

    // The extension comes from the detected type, never from the client's file name
    $name = bin2hex(random_bytes(16)) . '.' . AVATAR_TYPES[$mime];
    if (!move_uploaded_file($file['tmp_name'], AVATAR_DIR . $name)) {
        return ['ok' => false, 'name' => null, 'message' => 'Failed to save the image!'];
    }

    $old_path = AVATAR_DIR . basename((string) $old_name);
    if ($old_name && $old_name !== 'default.png' && is_file($old_path)) {
        unlink($old_path);
    }

    return ['ok' => true, 'name' => $name, 'message' => null];
}

/**
 * A readable device name (OS and version) taken from the User-Agent header.
 */
function get_device_name()
{
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';

    $patterns = [
        // Windows versions (extracting the version dynamically)
        'Windows NT ([0-9.]+)' => 'Windows',

        // Apple devices (extracting the version for iPhone, iPad, and Mac)
        'iPhone OS ([0-9_]+)' => 'iPhone',
        'iPad; CPU OS ([0-9_]+)' => 'iPad',
        'Mac OS X ([0-9_]+)' => 'Mac',

        // Android version extraction
        'Android ([0-9.]+)' => 'Android',

        // Linux distributions (some common ones)
        'Ubuntu' => 'Ubuntu',
        'Fedora' => 'Fedora',
        'Debian' => 'Debian',
        'Arch' => 'Arch',
        'Mint' => 'Mint',
        'Red Hat' => 'Red Hat',
        'openSUSE' => 'openSUSE',
        'CentOS' => 'CentOS',
        'Gentoo' => 'Gentoo',
        'Slackware' => 'Slackware',
        'Linux' => 'Linux',

        // Popular smartphone brands (extracting model numbers where possible)
        'Samsung SM-([A-Za-z0-9]+)' => 'Samsung',
        'Huawei ([A-Za-z0-9]+)' => 'Huawei',
        'Redmi ([A-Za-z0-9]+)' => 'Redmi',
        'Mi ([A-Za-z0-9]+)' => 'Xiaomi Mi',
        'Poco ([A-Za-z0-9]+)' => 'Poco',
        'OnePlus ([A-Za-z0-9]+)' => 'OnePlus',
        'Oppo ([A-Za-z0-9]+)' => 'Oppo',
        'Vivo ([A-Za-z0-9]+)' => 'Vivo',
        'Realme ([A-Za-z0-9]+)' => 'Realme',
        'Sony ([A-Za-z0-9]+)' => 'Sony Xperia',
        'Nokia ([A-Za-z0-9]+)' => 'Nokia',
        'Motorola ([A-Za-z0-9]+)' => 'Motorola',
        'LG ([A-Za-z0-9]+)' => 'LG',
        'Asus ([A-Za-z0-9]+)' => 'Asus',

        // Tablet devices
        'Lenovo TB-([A-Za-z0-9]+)' => 'Lenovo Tablet',
        'Samsung SM-T([A-Za-z0-9]+)' => 'Samsung Tablet',
        'iPad' => 'iPad',
    ];

    foreach ($patterns as $pattern => $device) {
        if (preg_match('/' . $pattern . '/i', $user_agent, $matches)) {
            $version = isset($matches[1]) ? ' ' . str_replace('_', '.', $matches[1]) : '';
            return $device . $version;
        }
    }

    return 'Unknown';
}
