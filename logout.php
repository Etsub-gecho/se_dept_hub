<?php
/**
 * Logout Handler (logout.php)
 *
 * Flow:
 * 1. On POST: verify CSRF, destroy session, redirect to login.php.
 * 2. On GET: show confirmation button if logged in.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';

init_session();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf('dashboard.php');

    $_SESSION = [];
    session_destroy();

    set_flash('info', 'You have been signed out.');
    redirect('login.php');
}

if (!is_logged_in()) {
    redirect('login.php');
}

$page_title = 'Logout';
require __DIR__ . '/includes/header.php';
?>
<div class="card" style="max-width: 460px; margin: 20px auto;">
    <h1 class="card-title">Sign Out</h1>
    <p class="text-muted">Click below to end your current session.</p>
    <form method="post" action="logout.php">
        <?= csrf_field() ?>
        <div class="row-actions">
            <button type="submit" class="btn btn-primary">Confirm Sign Out</button>
            <a href="dashboard.php" class="btn btn-outline">Cancel</a>
        </div>
    </form>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
