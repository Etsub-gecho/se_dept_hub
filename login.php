<?php
/**
 * Login Page (login.php)
 *
 * Flow:
 * 1. Redirect already logged-in users to dashboard.php.
 * 2. On POST: verify CSRF, check email/ID and password with password_verify().
 * 3. Block pending/rejected accounts with a clear message; log in approved accounts.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

$identifier    = '';
$status_notice = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf('login.php');

    $identifier = trim($_POST['identifier'] ?? '');
    $password   = $_POST['password'] ?? '';

    if ($identifier === '' || $password === '') {
        $status_notice = ['type' => 'error', 'text' => 'Please enter both Email/ID and password.'];
    } else {
        $pdo  = get_pdo();
        $stmt = $pdo->prepare(
            'SELECT id, full_name, password_hash, approval_status
             FROM users
             WHERE email = ? OR dept_id_number = ?
             LIMIT 1'
        );
        $stmt->execute([strtolower($identifier), strtoupper($identifier)]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            $status_notice = ['type' => 'error', 'text' => 'Invalid email/Department ID or password.'];
        } elseif ($user['approval_status'] === 'pending') {
            $status_notice = ['type' => 'warning', 'text' => 'Your account is pending approval by a Department Admin.'];
        } elseif ($user['approval_status'] === 'rejected') {
            $status_notice = ['type' => 'error', 'text' => 'Your registration was rejected by a Department Admin.'];
        } else {
            // Create a fresh session ID after login for security
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $user['id'];
            set_flash('success', 'Welcome back, ' . $user['full_name'] . '!');
            redirect('dashboard.php');
        }
    }
}

$page_title = 'Login';
require __DIR__ . '/includes/header.php';
?>

<section class="auth-split fade-in">
    <div class="auth-visual-panel">
        <img src="assets/img/wcu-campus-gate.jpg" alt="Wachemo University Main Campus Gate" class="auth-bg-img">
        <div class="auth-visual-content" style="display: flex; align-items: center; gap: 10px;">
            <img src="assets/img/wcu-crest.png" alt="Wachemo University Crest" class="brand-crest" style="background: #fff;">
            <div>
                <strong style="display: block; font-size: 1.1rem;"><?= e(APP_SHORT_NAME) ?></strong>
                <span class="small">WCU Software Engineering</span>
            </div>
        </div>
        <div class="auth-visual-content">
            <h2 style="margin: 0 0 8px;">Welcome Back</h2>
            <p class="small" style="margin: 0;">
                Sign in with your approved department account to access course materials, mentorship, Q&amp;A, and project boards.
            </p>
        </div>
    </div>

    <div class="auth-form-panel">
        <h1 style="margin: 0 0 4px;">Department Login</h1>
        <p class="small text-muted" style="margin: 0 0 16px;">Enter your approved Email or Department ID.</p>

        <?php if ($status_notice): ?>
            <div class="alert alert-<?= e($status_notice['type']) ?>">
                <span><?= e($status_notice['text']) ?></span>
            </div>
        <?php endif; ?>

        <form method="post" action="login.php">
            <?= csrf_field() ?>

            <div class="form-group">
                <label for="login_identifier">Department Email or ID</label>
                <input type="text" id="login_identifier" name="identifier" class="form-control mono"
                       value="<?= e($identifier) ?>" required placeholder="dawit.student@se.dept.edu or SE-2024-0101">
            </div>

            <div class="form-group">
                <label for="login_password">Password</label>
                <div class="password-row">
                    <input type="password" id="login_password" name="password" class="form-control"
                           required placeholder="Enter your password">
                    <button type="button" class="btn btn-outline btn-sm" data-toggle-password="login_password">Show</button>
                </div>
            </div>

            <button type="submit" class="btn btn-primary btn-block">Sign In</button>
        </form>

        <div class="card-footer">
            <span class="small text-muted">New SE student or faculty?</span>
            <a href="register.php" class="btn btn-outline btn-sm">Create Account</a>
        </div>
    </div>
</section>

<div class="demo-box fade-in">
    <h3 style="margin: 0 0 10px;">Demo Accounts (For Grading)</h3>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Role</th>
                    <th>Email</th>
                    <th>Password</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td><span class="badge badge-role-admin">Admin</span></td>
                    <td class="mono small">admin@se.dept.edu</td>
                    <td class="mono small">Admin@2026</td>
                    <td><button type="button" class="btn btn-outline btn-sm" data-demo-email="admin@se.dept.edu" data-demo-pass="Admin@2026">Fill</button></td>
                </tr>
                <tr>
                    <td><span class="badge badge-role-teacher">Teacher</span></td>
                    <td class="mono small">abebe.teacher@se.dept.edu</td>
                    <td class="mono small">Teacher@2026</td>
                    <td><button type="button" class="btn btn-outline btn-sm" data-demo-email="abebe.teacher@se.dept.edu" data-demo-pass="Teacher@2026">Fill</button></td>
                </tr>
                <tr>
                    <td><span class="badge badge-role-senior_mentor">Senior Mentor</span></td>
                    <td class="mono small">lidya.mentor@se.dept.edu</td>
                    <td class="mono small">Mentor@2026</td>
                    <td><button type="button" class="btn btn-outline btn-sm" data-demo-email="lidya.mentor@se.dept.edu" data-demo-pass="Mentor@2026">Fill</button></td>
                </tr>
                <tr>
                    <td><span class="badge badge-role-student">Student (Y2)</span></td>
                    <td class="mono small">dawit.student@se.dept.edu</td>
                    <td class="mono small">Student@2026</td>
                    <td><button type="button" class="btn btn-outline btn-sm" data-demo-email="dawit.student@se.dept.edu" data-demo-pass="Student@2026">Fill</button></td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
