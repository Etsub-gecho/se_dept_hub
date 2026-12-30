<?php
/**
 * Authentication, Session, Escaping & Helper Functions
 */

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/db.php';

// Start PHP session if it is not started yet
function init_session()
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}

// Escape text before printing in HTML to prevent XSS attacks
function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// Redirect browser to another page and stop script
function redirect($path)
{
    header('Location: ' . $path);
    exit;
}

// Save a one-time alert message in the session
function set_flash($type, $message)
{
    init_session();
    $_SESSION['flash'] = [
        'type'    => $type,
        'message' => $message,
    ];
}

// Get and clear the one-time alert message
function get_flash()
{
    init_session();
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

// Return the currently logged-in approved user row, or null if not logged in
function current_user()
{
    init_session();
    if (empty($_SESSION['user_id'])) {
        return null;
    }

    $pdo  = get_pdo();
    $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([(int) $_SESSION['user_id']]);
    $user = $stmt->fetch();

    // Only allow approved accounts to stay signed in
    if (!$user || $user['approval_status'] !== 'approved') {
        unset($_SESSION['user_id']);
        return null;
    }

    return $user;
}

function is_logged_in()
{
    return current_user() !== null;
}

// Block guests from protected pages
function require_login()
{
    $user = current_user();
    if (!$user) {
        set_flash('warning', 'Please log in with an approved account first.');
        redirect('login.php');
    }
    return $user;
}

// Allow only specific user roles (e.g. ['admin'])
function require_role($allowed_roles)
{
    $user = require_login();
    if (!in_array($user['role'], $allowed_roles, true)) {
        set_flash('error', 'Access denied for your account role.');
        redirect('dashboard.php');
    }
    return $user;
}

function role_label($role)
{
    return ROLE_LABELS[$role] ?? ucfirst($role);
}

function material_type_label($type)
{
    return MATERIAL_TYPE_LABELS[$type] ?? ucfirst($type);
}

function format_bytes($bytes)
{
    $bytes = (int) $bytes;
    if ($bytes < 1024) {
        return $bytes . ' B';
    }
    if ($bytes < 1024 * 1024) {
        return number_format($bytes / 1024, 1) . ' KB';
    }
    return number_format($bytes / (1024 * 1024), 2) . ' MB';
}

function format_date($datetime, $with_time = false)
{
    if (empty($datetime)) {
        return '';
    }
    $ts = strtotime($datetime);
    if (!$ts) {
        return $datetime;
    }
    return $with_time ? date('M j, Y - g:i A', $ts) : date('M j, Y', $ts);
}

// Make sure external links start with http:// or https:// (blocks javascript: links)
function safe_external_url($url)
{
    $url = trim((string) $url);
    if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
        return null;
    }
    $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
    if ($scheme !== 'http' && $scheme !== 'https') {
        return null;
    }
    return $url;
}
