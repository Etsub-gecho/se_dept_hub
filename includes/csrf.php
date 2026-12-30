<?php
/**
 * CSRF Protection Helpers
 */

require_once __DIR__ . '/auth.php';

// Create or return the session CSRF token
function csrf_token()
{
    init_session();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

// Print hidden input field inside HTML <form>
function csrf_field()
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

// Verify submitted POST token matches the session token
function verify_csrf()
{
    init_session();
    $submitted = $_POST['csrf_token'] ?? '';
    $expected  = $_SESSION['csrf_token'] ?? '';
    if ($submitted === '' || $expected === '') {
        return false;
    }
    return hash_equals($expected, $submitted);
}

// Stop the POST action and redirect if token is invalid
function require_csrf($redirect_to = 'index.php')
{
    if (!verify_csrf()) {
        set_flash('error', 'Form security token expired. Please try again.');
        redirect($redirect_to);
    }
}
