<?php
/**
 * Account Registration Page (register.php)
 *
 * Flow:
 * 1. Redirect logged-in users to dashboard.php.
 * 2. On POST: check CSRF, validate fields, check duplicate email/ID, save user as pending.
 * 3. If role is teacher or senior_mentor, also create a default mentor_profiles row.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

$errors = [];
$form = [
    'full_name'      => '',
    'dept_id_number' => '',
    'email'          => '',
    'role'           => 'student',
    'year_level'     => '1',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf('register.php');

    $form['full_name']      = trim($_POST['full_name'] ?? '');
    $form['dept_id_number'] = strtoupper(trim($_POST['dept_id_number'] ?? ''));
    $form['email']          = strtolower(trim($_POST['email'] ?? ''));
    $form['role']           = trim($_POST['role'] ?? 'student');
    $form['year_level']     = trim($_POST['year_level'] ?? '');
    $password               = $_POST['password'] ?? '';
    $password_confirm       = $_POST['password_confirm'] ?? '';

    $allowed_roles = ['student', 'senior_mentor', 'teacher'];

    if ($form['full_name'] === '' || strlen($form['full_name']) > 120) {
        $errors[] = 'Please enter your full name (max 120 characters).';
    }
    if ($form['dept_id_number'] === '' || strlen($form['dept_id_number']) > 40) {
        $errors[] = 'Please enter a valid Department / Staff ID.';
    }
    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }
    if (!in_array($form['role'], $allowed_roles, true)) {
        $errors[] = 'Please select a valid department role.';
    }
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters long.';
    }
    if ($password !== $password_confirm) {
        $errors[] = 'Passwords do not match.';
    }

    // Validate Year Level (required for students, optional for senior mentors, null for teachers)
    $year_level = null;
    if ($form['role'] === 'student') {
        $yr = (int) $form['year_level'];
        if ($yr < 1 || $yr > 5) {
            $errors[] = 'Students must select a Year Level between 1 and 5.';
        } else {
            $year_level = $yr;
        }
    } elseif ($form['role'] === 'senior_mentor' && $form['year_level'] !== '') {
        $yr = (int) $form['year_level'];
        if ($yr < 1 || $yr > 5) {
            $errors[] = 'Year Level must be between 1 and 5.';
        } else {
            $year_level = $yr;
        }
    }

    if (empty($errors)) {
        $pdo = get_pdo();

        // Make sure email and dept_id_number are not already used
        $check = $pdo->prepare('SELECT id FROM users WHERE email = ? OR dept_id_number = ? LIMIT 1');
        $check->execute([$form['email'], $form['dept_id_number']]);

        if ($check->fetch()) {
            $errors[] = 'An account with this email or Department ID already exists.';
        } else {
            $password_hash = password_hash($password, PASSWORD_DEFAULT);

            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare(
                    "INSERT INTO users (full_name, dept_id_number, email, password_hash, role, year_level, approval_status)
                     VALUES (?, ?, ?, ?, ?, ?, 'pending')"
                );
                $stmt->execute([
                    $form['full_name'],
                    $form['dept_id_number'],
                    $form['email'],
                    $password_hash,
                    $form['role'],
                    $year_level,
                ]);

                $new_user_id = (int) $pdo->lastInsertId();

                // Create default mentor profile for teachers and senior mentors
                if ($form['role'] === 'teacher' || $form['role'] === 'senior_mentor') {
                    $mp = $pdo->prepare(
                        'INSERT INTO mentor_profiles (user_id, specialty_tracks, office_hours, max_mentees, is_accepting)
                         VALUES (?, ?, ?, ?, ?)'
                    );
                    $mp->execute([$new_user_id, 'General Software Engineering', 'By Appointment', 5, 1]);
                }

                $pdo->commit();
                set_flash('success', 'Registration submitted! Please wait for Admin approval before logging in.');
                redirect('login.php');
            } catch (Exception $e) {
                $pdo->rollBack();
                $errors[] = 'Could not complete registration. Please try again.';
            }
        }
    }
}

$page_title = 'Register';
require __DIR__ . '/includes/header.php';
?>

<section class="auth-split fade-in">
    <div class="auth-visual-panel">
        <img src="assets/img/wcu-campus-gate.jpg" alt="Wachemo University Main Campus Gate" class="auth-bg-img">
        <div class="auth-visual-content" style="display: flex; align-items: center; gap: 10px;">
            <img src="assets/img/wcu-crest.png" alt="Wachemo University Crest" class="brand-crest" style="background: #fff;">
            <div>
                <strong style="display: block; font-size: 1.1rem;"><?= e(APP_SHORT_NAME) ?></strong>
                <span class="small">Department Onboarding</span>
            </div>
        </div>
        <div class="auth-visual-content">
            <h2 style="margin: 0 0 8px;">Create Your Account</h2>
            <p class="small" style="margin: 0;">
                Register with your SE student or staff ID. New accounts wait for Department Admin verification before login.
            </p>
        </div>
    </div>

    <div class="auth-form-panel">
        <h1 style="margin: 0 0 4px;">Request SE Account</h1>
        <p class="small text-muted" style="margin: 0 0 16px;">Fill in your department details below.</p>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-error">
                <div>
                    <?php foreach ($errors as $err): ?>
                        <div><?= e($err) ?></div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <div id="reg-client-error" class="form-error is-hidden"></div>

        <form id="register-form" method="post" action="register.php">
            <?= csrf_field() ?>

            <div class="form-group">
                <label for="reg-full-name">Full Name</label>
                <input type="text" id="reg-full-name" name="full_name" class="form-control"
                       value="<?= e($form['full_name']) ?>" required maxlength="120" placeholder="e.g., Hana Tesfaye">
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="reg-dept-id">Department / Staff ID</label>
                    <input type="text" id="reg-dept-id" name="dept_id_number" class="form-control mono"
                           value="<?= e($form['dept_id_number']) ?>" required maxlength="40" placeholder="SE-2024-0142">
                </div>

                <div class="form-group">
                    <label for="reg-email">Department Email</label>
                    <input type="email" id="reg-email" name="email" class="form-control"
                           value="<?= e($form['email']) ?>" required maxlength="150" placeholder="name@se.dept.edu">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="reg-role">Role</label>
                    <select id="reg-role" name="role" class="form-control" required>
                        <option value="student" <?= $form['role'] === 'student' ? 'selected' : '' ?>>Student</option>
                        <option value="senior_mentor" <?= $form['role'] === 'senior_mentor' ? 'selected' : '' ?>>Senior Mentor</option>
                        <option value="teacher" <?= $form['role'] === 'teacher' ? 'selected' : '' ?>>Teacher / Faculty</option>
                    </select>
                </div>

                <div class="form-group" id="year-level-group">
                    <label for="reg-year-level">Year Level</label>
                    <select id="reg-year-level" name="year_level" class="form-control">
                        <option value="">-- Select Year --</option>
                        <?php foreach (YEAR_LEVEL_LABELS as $yr_num => $yr_label): ?>
                            <option value="<?= $yr_num ?>" <?= (string) $yr_num === $form['year_level'] ? 'selected' : '' ?>>
                                <?= e($yr_label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="reg-password">Password</label>
                    <div class="password-row">
                        <input type="password" id="reg-password" name="password" class="form-control"
                               required minlength="8" placeholder="Min 8 characters">
                        <button type="button" class="btn btn-outline btn-sm" data-toggle-password="reg-password">Show</button>
                    </div>
                </div>

                <div class="form-group">
                    <label for="reg-password-confirm">Confirm Password</label>
                    <div class="password-row">
                        <input type="password" id="reg-password-confirm" name="password_confirm" class="form-control"
                               required minlength="8" placeholder="Repeat password">
                        <button type="button" class="btn btn-outline btn-sm" data-toggle-password="reg-password-confirm">Show</button>
                    </div>
                </div>
            </div>

            <button type="submit" class="btn btn-primary btn-block">Submit Registration</button>
        </form>

        <div class="card-footer">
            <span class="small text-muted">Already approved?</span>
            <a href="login.php" class="btn btn-outline btn-sm">Sign in here</a>
        </div>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
