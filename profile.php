<?php
/**
 * User Profile & Mentor Settings (profile.php)
 *
 * Flow:
 * 1. Require login.
 * 2. On POST: update bio/skills, update mentor_profiles (for mentors/teachers), or change password.
 * 3. Load current user and mentor profile data and render forms.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';

$user           = require_login();
$pdo            = get_pdo();
$is_mentor_role = ($user['role'] === 'teacher' || $user['role'] === 'senior_mentor');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf('profile.php');
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $bio    = trim($_POST['bio'] ?? '');
        $skills = trim($_POST['skills'] ?? '');

        if (strlen($skills) > 500) {
            set_flash('error', 'Skills list must be 500 characters or less.');
            redirect('profile.php');
        }

        $stmt = $pdo->prepare('UPDATE users SET bio = ?, skills = ? WHERE id = ?');
        $stmt->execute([
            $bio !== '' ? $bio : null,
            $skills !== '' ? $skills : null,
            (int) $user['id'],
        ]);

        set_flash('success', 'Profile updated.');
        redirect('profile.php');
    }

    if ($action === 'update_mentor' && $is_mentor_role) {
        $specialty_tracks = trim($_POST['specialty_tracks'] ?? '');
        $office_hours     = trim($_POST['office_hours'] ?? '');
        $max_mentees      = (int) ($_POST['max_mentees'] ?? 5);
        $is_accepting     = isset($_POST['is_accepting']) ? 1 : 0;

        if ($specialty_tracks === '' || $office_hours === '') {
            set_flash('error', 'Please fill in both specialty tracks and office hours.');
            redirect('profile.php');
        }
        if ($max_mentees < 1 || $max_mentees > 25) {
            set_flash('error', 'Max mentees must be between 1 and 25.');
            redirect('profile.php');
        }

        $stmt = $pdo->prepare(
            'INSERT INTO mentor_profiles (user_id, specialty_tracks, office_hours, max_mentees, is_accepting)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                specialty_tracks = VALUES(specialty_tracks),
                office_hours = VALUES(office_hours),
                max_mentees = VALUES(max_mentees),
                is_accepting = VALUES(is_accepting)'
        );
        $stmt->execute([(int) $user['id'], $specialty_tracks, $office_hours, $max_mentees, $is_accepting]);

        set_flash('success', 'Mentor settings saved.');
        redirect('profile.php');
    }

    if ($action === 'change_password') {
        $current_pw = $_POST['current_password'] ?? '';
        $new_pw     = $_POST['new_password'] ?? '';
        $confirm_pw = $_POST['confirm_password'] ?? '';

        if (!password_verify($current_pw, $user['password_hash'])) {
            set_flash('error', 'Current password is incorrect.');
            redirect('profile.php');
        }
        if (strlen($new_pw) < 8) {
            set_flash('error', 'New password must be at least 8 characters.');
            redirect('profile.php');
        }
        if ($new_pw !== $confirm_pw) {
            set_flash('error', 'New passwords do not match.');
            redirect('profile.php');
        }

        $upd = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
        $upd->execute([password_hash($new_pw, PASSWORD_DEFAULT), (int) $user['id']]);

        set_flash('success', 'Password updated.');
        redirect('profile.php');
    }
}

$user             = current_user();
$mentor_profile   = null;
$accepted_mentees = 0;

if ($is_mentor_role) {
    $mp_stmt = $pdo->prepare('SELECT * FROM mentor_profiles WHERE user_id = ? LIMIT 1');
    $mp_stmt->execute([(int) $user['id']]);
    $mentor_profile = $mp_stmt->fetch() ?: [
        'specialty_tracks' => '',
        'office_hours'     => '',
        'max_mentees'      => 5,
        'is_accepting'     => 1,
    ];

    $cnt_stmt = $pdo->prepare("SELECT COUNT(*) FROM mentorship_requests WHERE mentor_id = ? AND status = 'accepted'");
    $cnt_stmt->execute([(int) $user['id']]);
    $accepted_mentees = (int) $cnt_stmt->fetchColumn();
}

$page_title = 'My Profile';
require __DIR__ . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>My Profile</h1>
        <p>Update your bio, skills<?= $is_mentor_role ? ', and mentor settings' : '' ?>.</p>
    </div>
</div>

<div class="grid-2 fade-in">
    <section class="card">
        <div class="card-header">
            <h2 class="card-title"><?= e($user['full_name']) ?></h2>
            <span class="badge badge-role-<?= e($user['role']) ?>"><?= e(role_label($user['role'])) ?></span>
        </div>

        <p class="small text-muted">
            <strong>Department ID:</strong> <span class="mono"><?= e($user['dept_id_number']) ?></span><br>
            <strong>Email:</strong> <?= e($user['email']) ?><br>
            <?php if ($user['year_level']): ?>
                <strong>Year Level:</strong> Year <?= (int) $user['year_level'] ?><br>
            <?php endif; ?>
            <strong>Member Since:</strong> <?= e(format_date($user['created_at'])) ?>
        </p>

        <form method="post" action="profile.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_profile">

            <div class="form-group">
                <label for="profile-bio">Bio</label>
                <textarea id="profile-bio" name="bio" class="form-control"
                          placeholder="Write about your Software Engineering interests..."><?= e($user['bio'] ?? '') ?></textarea>
            </div>

            <div class="form-group">
                <label for="profile-skills">Technical Skills (comma-separated)</label>
                <input type="text" id="profile-skills" name="skills" class="form-control" maxlength="500"
                       value="<?= e($user['skills'] ?? '') ?>" placeholder="PHP, MySQL, Java, Git">
            </div>

            <button type="submit" class="btn btn-primary">Save Profile</button>
        </form>
    </section>

    <div class="stack">
        <?php if ($is_mentor_role && $mentor_profile): ?>
            <section class="card">
                <div class="card-header">
                    <h2 class="card-title">Mentor Settings</h2>
                    <span class="badge <?= $mentor_profile['is_accepting'] ? 'badge-approved' : 'badge-neutral' ?>">
                        <?= $mentor_profile['is_accepting'] ? 'Accepting Mentees' : 'Paused' ?>
                    </span>
                </div>

                <p class="small text-muted">Active mentees: <strong><?= $accepted_mentees ?> / <?= (int) $mentor_profile['max_mentees'] ?></strong></p>

                <form method="post" action="profile.php">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update_mentor">

                    <div class="form-group">
                        <label for="specialty-tracks">Specialty Tracks</label>
                        <input type="text" id="specialty-tracks" name="specialty_tracks" class="form-control"
                               maxlength="255" required value="<?= e($mentor_profile['specialty_tracks']) ?>">
                    </div>

                    <div class="form-group">
                        <label for="office-hours">Office Hours</label>
                        <input type="text" id="office-hours" name="office_hours" class="form-control"
                               maxlength="255" required value="<?= e($mentor_profile['office_hours']) ?>">
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="max-mentees">Max Mentees</label>
                            <input type="number" id="max-mentees" name="max_mentees" class="form-control"
                                   min="1" max="25" required value="<?= (int) $mentor_profile['max_mentees'] ?>">
                        </div>

                        <div class="form-group" style="padding-top: 28px;">
                            <label class="checkbox-label">
                                <input type="checkbox" name="is_accepting" value="1" <?= $mentor_profile['is_accepting'] ? 'checked' : '' ?>>
                                Accepting new mentees
                            </label>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-accent">Save Mentor Settings</button>
                </form>
            </section>
        <?php endif; ?>

        <section class="card">
            <div class="card-header">
                <h2 class="card-title">Change Password</h2>
            </div>
            <form method="post" action="profile.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="change_password">

                <div class="form-group">
                    <label for="current-password">Current Password</label>
                    <input type="password" id="current-password" name="current_password" class="form-control" required>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="new-password">New Password</label>
                        <input type="password" id="new-password" name="new_password" class="form-control" required minlength="8">
                    </div>
                    <div class="form-group">
                        <label for="confirm-password">Confirm New Password</label>
                        <input type="password" id="confirm-password" name="confirm_password" class="form-control" required minlength="8">
                    </div>
                </div>

                <button type="submit" class="btn btn-outline">Update Password</button>
            </form>
        </section>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
