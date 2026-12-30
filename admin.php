<?php
/**
 * Department Admin Panel (admin.php)
 *
 * Flow:
 * 1. Allow only 'admin' role via require_role(['admin']).
 * 2. Handle POST actions: approve/reject users, approve/reject materials, add/edit/delete courses,
 *    and post/pin/delete targeted announcements.
 * 3. Load pending items, courses, and announcements and render management tables/forms.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';

$admin = require_role(['admin']);
$pdo   = get_pdo();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf('admin.php');
    $action = $_POST['action'] ?? '';

    if ($action === 'review_user') {
        $target_id = (int) ($_POST['user_id'] ?? 0);
        $decision  = $_POST['decision'] ?? '';

        if ($target_id > 0 && $target_id !== (int) $admin['id'] && ($decision === 'approved' || $decision === 'rejected')) {
            $pdo->prepare('UPDATE users SET approval_status = ? WHERE id = ?')->execute([$decision, $target_id]);
            set_flash('success', 'User status updated to ' . $decision . '.');
        }
        redirect('admin.php#users');
    }

    if ($action === 'review_material') {
        $material_id = (int) ($_POST['material_id'] ?? 0);
        $decision    = $_POST['decision'] ?? '';

        if ($material_id > 0 && ($decision === 'approved' || $decision === 'rejected')) {
            $pdo->prepare("UPDATE materials SET status = ? WHERE id = ? AND status = 'pending'")->execute([$decision, $material_id]);
            set_flash('success', 'Material marked as ' . $decision . '.');
        }
        redirect('admin.php#materials');
    }

    if ($action === 'add_course' || $action === 'edit_course') {
        $course_id   = (int) ($_POST['course_id'] ?? 0);
        $course_code = strtoupper(trim($_POST['course_code'] ?? ''));
        $title       = trim($_POST['title'] ?? '');
        $year_level  = (int) ($_POST['year_level'] ?? 0);
        $semester    = (int) ($_POST['semester'] ?? 0);
        $description = trim($_POST['description'] ?? '');

        if ($course_code === '' || $title === '' || $year_level < 1 || $year_level > 5 || ($semester !== 1 && $semester !== 2)) {
            set_flash('error', 'Please enter valid course code, title, year (1-5), and semester (1-2).');
            redirect('admin.php#courses');
        }

        if ($action === 'add_course') {
            $dup = $pdo->prepare('SELECT id FROM courses WHERE course_code = ? LIMIT 1');
            $dup->execute([$course_code]);
            if ($dup->fetch()) {
                set_flash('error', 'Course code ' . $course_code . ' already exists.');
                redirect('admin.php#courses');
            }
            $pdo->prepare('INSERT INTO courses (course_code, title, year_level, semester, description) VALUES (?, ?, ?, ?, ?)')
                ->execute([$course_code, $title, $year_level, $semester, $description !== '' ? $description : null]);
            set_flash('success', 'Course ' . $course_code . ' added.');
        } else {
            $dup = $pdo->prepare('SELECT id FROM courses WHERE course_code = ? AND id <> ? LIMIT 1');
            $dup->execute([$course_code, $course_id]);
            if ($dup->fetch()) {
                set_flash('error', 'Another course already uses code ' . $course_code . '.');
                redirect('admin.php#courses');
            }
            $pdo->prepare('UPDATE courses SET course_code = ?, title = ?, year_level = ?, semester = ?, description = ? WHERE id = ?')
                ->execute([$course_code, $title, $year_level, $semester, $description !== '' ? $description : null, $course_id]);
            set_flash('success', 'Course ' . $course_code . ' updated.');
        }
        redirect('admin.php#courses');
    }

    if ($action === 'delete_course') {
        $course_id = (int) ($_POST['course_id'] ?? 0);
        $c_stmt    = $pdo->prepare('SELECT course_code FROM courses WHERE id = ? LIMIT 1');
        $c_stmt->execute([$course_id]);
        $course_row = $c_stmt->fetch();

        if (!$course_row) {
            set_flash('error', 'Course not found.');
            redirect('admin.php#courses');
        }

        $m_cnt = $pdo->prepare('SELECT COUNT(*) FROM materials WHERE course_id = ?');
        $m_cnt->execute([$course_id]);
        $materials_count = (int) $m_cnt->fetchColumn();

        $q_cnt = $pdo->prepare('SELECT COUNT(*) FROM questions WHERE course_id = ?');
        $q_cnt->execute([$course_id]);
        $questions_count = (int) $q_cnt->fetchColumn();

        // Block deletion if course already has materials or Q&A questions
        if ($materials_count > 0 || $questions_count > 0) {
            set_flash('error', 'Cannot delete ' . $course_row['course_code'] . ': it still has ' . $materials_count . ' material(s) and ' . $questions_count . ' Q&A question(s).');
            redirect('admin.php#courses');
        }

        $pdo->prepare('DELETE FROM courses WHERE id = ?')->execute([$course_id]);
        set_flash('success', 'Course ' . $course_row['course_code'] . ' deleted.');
        redirect('admin.php#courses');
    }

    if ($action === 'post_announcement') {
        $title       = trim($_POST['title'] ?? '');
        $body        = trim($_POST['body'] ?? '');
        $target_role = trim($_POST['target_role'] ?? 'all');
        $raw_year    = trim($_POST['target_year'] ?? '');
        $is_pinned   = isset($_POST['is_pinned']) ? 1 : 0;

        $allowed_targets = ['all', 'student', 'senior_mentor', 'teacher', 'admin'];
        if ($title === '' || $body === '' || !in_array($target_role, $allowed_targets, true)) {
            set_flash('error', 'Please enter announcement title, message, and valid target role.');
            redirect('admin.php#announcements');
        }

        $target_year = ($raw_year !== '' && (int) $raw_year >= 1 && (int) $raw_year <= 5) ? (int) $raw_year : null;

        $pdo->prepare('INSERT INTO announcements (author_id, title, body, target_year, target_role, is_pinned) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([(int) $admin['id'], $title, $body, $target_year, $target_role, $is_pinned]);

        set_flash('success', 'Announcement published.');
        redirect('admin.php#announcements');
    }

    if ($action === 'toggle_pin_announcement') {
        $ann_id = (int) ($_POST['announcement_id'] ?? 0);
        if ($ann_id > 0) {
            $pdo->prepare('UPDATE announcements SET is_pinned = 1 - is_pinned WHERE id = ?')->execute([$ann_id]);
            set_flash('success', 'Announcement pin updated.');
        }
        redirect('admin.php#announcements');
    }

    if ($action === 'delete_announcement') {
        $ann_id = (int) ($_POST['announcement_id'] ?? 0);
        if ($ann_id > 0) {
            $pdo->prepare('DELETE FROM announcements WHERE id = ?')->execute([$ann_id]);
            set_flash('success', 'Announcement deleted.');
        }
        redirect('admin.php#announcements');
    }
}

$pending_users = $pdo->query(
    "SELECT id, full_name, dept_id_number, email, role, year_level, created_at
     FROM users WHERE approval_status = 'pending' ORDER BY created_at ASC"
)->fetchAll();

$all_users = $pdo->query(
    "SELECT id, full_name, dept_id_number, email, role, year_level, approval_status
     FROM users ORDER BY (approval_status = 'pending') DESC, created_at DESC"
)->fetchAll();

$pending_materials = $pdo->query(
    "SELECT m.*, c.course_code, c.year_level, u.full_name AS uploader_name, u.role AS uploader_role
     FROM materials m
     JOIN courses c ON c.id = m.course_id
     JOIN users u ON u.id = m.uploaded_by
     WHERE m.status = 'pending' ORDER BY m.created_at ASC"
)->fetchAll();

$courses = $pdo->query(
    'SELECT c.*,
            (SELECT COUNT(*) FROM materials m WHERE m.course_id = c.id) AS material_count,
            (SELECT COUNT(*) FROM questions q WHERE q.course_id = c.id) AS question_count
     FROM courses c ORDER BY c.year_level ASC, c.semester ASC, c.course_code ASC'
)->fetchAll();

$announcements = $pdo->query(
    'SELECT * FROM announcements ORDER BY is_pinned DESC, created_at DESC'
)->fetchAll();

$page_title = 'Admin Panel';
require __DIR__ . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Department Admin Panel</h1>
        <p>Approve accounts &amp; materials, manage courses, and post targeted announcements.</p>
    </div>
    <div class="row-actions">
        <a href="#users" class="btn btn-outline btn-sm">Users (<?= count($pending_users) ?>)</a>
        <a href="#materials" class="btn btn-outline btn-sm">Materials (<?= count($pending_materials) ?>)</a>
        <a href="#courses" class="btn btn-outline btn-sm">Courses (<?= count($courses) ?>)</a>
        <a href="#announcements" class="btn btn-outline btn-sm">Notices (<?= count($announcements) ?>)</a>
    </div>
</div>

<div class="stack" style="gap: 20px;">
    <!-- 1. Pending User Registrations -->
    <section id="users" class="card">
        <div class="card-header">
            <h2 class="card-title">Pending User Registrations</h2>
            <span class="badge <?= count($pending_users) > 0 ? 'badge-pending' : 'badge-approved' ?>"><?= count($pending_users) ?> pending</span>
        </div>

        <?php if (empty($pending_users)): ?>
            <div class="empty-state"><strong>No pending registrations.</strong></div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Full Name</th>
                            <th>Dept ID</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Decision</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pending_users as $pu): ?>
                            <tr>
                                <td><strong><?= e($pu['full_name']) ?></strong></td>
                                <td class="mono small"><?= e($pu['dept_id_number']) ?></td>
                                <td class="small"><?= e($pu['email']) ?></td>
                                <td>
                                    <span class="badge badge-role-<?= e($pu['role']) ?>"><?= e(role_label($pu['role'])) ?></span>
                                    <?= $pu['year_level'] ? ' · Y' . (int) $pu['year_level'] : '' ?>
                                </td>
                                <td>
                                    <form method="post" action="admin.php" class="inline-form">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="review_user">
                                        <input type="hidden" name="user_id" value="<?= (int) $pu['id'] ?>">
                                        <button type="submit" name="decision" value="approved" class="btn btn-success btn-sm">Approve</button>
                                        <button type="submit" name="decision" value="rejected" class="btn btn-danger btn-sm" data-confirm="Reject this account?">Reject</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <details style="margin-top: 12px;">
            <summary class="small" style="cursor: pointer; font-weight: 600; color: var(--primary);">View All Accounts (<?= count($all_users) ?>)</summary>
            <div class="table-responsive" style="margin-top: 10px;">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Dept ID</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($all_users as $u): ?>
                            <tr>
                                <td><?= e($u['full_name']) ?></td>
                                <td class="mono small"><?= e($u['dept_id_number']) ?></td>
                                <td class="small"><?= e($u['email']) ?></td>
                                <td><span class="badge badge-role-<?= e($u['role']) ?>"><?= e(role_label($u['role'])) ?></span></td>
                                <td><span class="badge badge-<?= e($u['approval_status']) ?>"><?= e(ucfirst($u['approval_status'])) ?></span></td>
                                <td>
                                    <?php if ((int) $u['id'] !== (int) $admin['id']): ?>
                                        <form method="post" action="admin.php" class="inline-form">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="review_user">
                                            <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                            <?php if ($u['approval_status'] !== 'approved'): ?>
                                                <button type="submit" name="decision" value="approved" class="btn btn-success btn-sm">Approve</button>
                                            <?php endif; ?>
                                            <?php if ($u['approval_status'] !== 'rejected'): ?>
                                                <button type="submit" name="decision" value="rejected" class="btn btn-outline btn-sm" data-confirm="Reject this user?">Reject</button>
                                            <?php endif; ?>
                                        </form>
                                    <?php else: ?>
                                        <span class="small text-muted">Current Admin</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </details>
    </section>

    <!-- 2. Pending Materials -->
    <section id="materials" class="card">
        <div class="card-header">
            <h2 class="card-title">Pending Student Materials</h2>
            <span class="badge <?= count($pending_materials) > 0 ? 'badge-pending' : 'badge-approved' ?>"><?= count($pending_materials) ?> pending</span>
        </div>

        <?php if (empty($pending_materials)): ?>
            <div class="empty-state"><strong>No pending materials.</strong></div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Course</th>
                            <th>Title &amp; File</th>
                            <th>Uploader</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pending_materials as $pm): ?>
                            <tr>
                                <td class="mono small"><?= e($pm['course_code']) ?> (Y<?= (int) $pm['year_level'] ?>)</td>
                                <td>
                                    <strong><?= e($pm['title']) ?></strong><br>
                                    <span class="small text-muted"><?= e($pm['original_filename']) ?> (<?= e(format_bytes($pm['file_size_bytes'])) ?>)</span>
                                </td>
                                <td class="small"><?= e($pm['uploader_name']) ?></td>
                                <td>
                                    <div class="row-actions">
                                        <a href="download.php?id=<?= (int) $pm['id'] ?>" class="btn btn-outline btn-sm">Download</a>
                                        <form method="post" action="admin.php" class="inline-form">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="review_material">
                                            <input type="hidden" name="material_id" value="<?= (int) $pm['id'] ?>">
                                            <button type="submit" name="decision" value="approved" class="btn btn-success btn-sm">Approve</button>
                                            <button type="submit" name="decision" value="rejected" class="btn btn-danger btn-sm" data-confirm="Reject this file?">Reject</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <!-- 3. Manage Courses -->
    <section id="courses" class="split-layout">
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Courses</h2>
                <span class="badge badge-neutral"><?= count($courses) ?> courses</span>
            </div>

            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Course</th>
                            <th>Year/Sem</th>
                            <th>Usage</th>
                            <th>Delete</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($courses as $c):
                            $in_use = ((int) $c['material_count'] > 0) || ((int) $c['question_count'] > 0);
                        ?>
                            <tr>
                                <td class="mono"><strong><?= e($c['course_code']) ?></strong></td>
                                <td>
                                    <?= e($c['title']) ?>
                                    <details style="margin-top: 4px;">
                                        <summary class="small" style="cursor: pointer; color: var(--primary);">Edit</summary>
                                        <form method="post" action="admin.php" style="margin-top: 8px;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="edit_course">
                                            <input type="hidden" name="course_id" value="<?= (int) $c['id'] ?>">
                                            <div class="form-row">
                                                <div class="form-group">
                                                    <label>Code</label>
                                                    <input type="text" name="course_code" class="form-control" required maxlength="20" value="<?= e($c['course_code']) ?>">
                                                </div>
                                                <div class="form-group">
                                                    <label>Title</label>
                                                    <input type="text" name="title" class="form-control" required maxlength="160" value="<?= e($c['title']) ?>">
                                                </div>
                                            </div>
                                            <div class="form-row">
                                                <div class="form-group">
                                                    <label>Year</label>
                                                    <select name="year_level" class="form-control">
                                                        <?php foreach (YEAR_LEVEL_LABELS as $yr_num => $yr_label): ?>
                                                            <option value="<?= $yr_num ?>" <?= (int) $c['year_level'] === $yr_num ? 'selected' : '' ?>><?= e($yr_label) ?></option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>
                                                <div class="form-group">
                                                    <label>Sem</label>
                                                    <select name="semester" class="form-control">
                                                        <option value="1" <?= (int) $c['semester'] === 1 ? 'selected' : '' ?>>Sem 1</option>
                                                        <option value="2" <?= (int) $c['semester'] === 2 ? 'selected' : '' ?>>Sem 2</option>
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="form-group">
                                                <label>Description</label>
                                                <input type="text" name="description" class="form-control" value="<?= e($c['description'] ?? '') ?>">
                                            </div>
                                            <button type="submit" class="btn btn-primary btn-sm">Save</button>
                                        </form>
                                    </details>
                                </td>
                                <td class="small">Y<?= (int) $c['year_level'] ?> · S<?= (int) $c['semester'] ?></td>
                                <td class="small text-muted"><?= (int) $c['material_count'] ?> mat · <?= (int) $c['question_count'] ?> Q&amp;A</td>
                                <td>
                                    <?php if ($in_use): ?>
                                        <span class="small text-muted">In use</span>
                                    <?php else: ?>
                                        <form method="post" action="admin.php" class="inline-form" data-confirm="Delete unused course <?= e($c['course_code']) ?>?">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete_course">
                                            <input type="hidden" name="course_id" value="<?= (int) $c['id'] ?>">
                                            <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="card-title">Add Course</h2></div>
            <form method="post" action="admin.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add_course">

                <div class="form-group">
                    <label for="course-code">Course Code</label>
                    <input type="text" id="course-code" name="course_code" class="form-control" required maxlength="20" placeholder="SE308">
                </div>
                <div class="form-group">
                    <label for="course-title">Course Title</label>
                    <input type="text" id="course-title" name="title" class="form-control" required maxlength="160">
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="course-year">Year</label>
                        <select id="course-year" name="year_level" class="form-control">
                            <?php foreach (YEAR_LEVEL_LABELS as $yr_num => $yr_label): ?>
                                <option value="<?= $yr_num ?>"><?= e($yr_label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="course-sem">Semester</label>
                        <select id="course-sem" name="semester" class="form-control">
                            <option value="1">Semester 1</option>
                            <option value="2">Semester 2</option>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label for="course-desc">Description</label>
                    <textarea id="course-desc" name="description" class="form-control"></textarea>
                </div>
                <button type="submit" class="btn btn-primary btn-block">Add Course</button>
            </form>
        </div>
    </section>

    <!-- 4. Targeted Announcements -->
    <section id="announcements" class="split-layout">
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Announcements</h2>
                <span class="badge badge-neutral"><?= count($announcements) ?> total</span>
            </div>

            <?php if (empty($announcements)): ?>
                <div class="empty-state"><strong>No announcements yet.</strong></div>
            <?php else: ?>
                <div class="stack">
                    <?php foreach ($announcements as $ann): ?>
                        <article class="card <?= $ann['is_pinned'] ? 'card-pinned' : '' ?>" style="padding: 14px;">
                            <div class="card-header">
                                <div>
                                    <strong><?= e($ann['title']) ?></strong>
                                    <div class="card-meta">
                                        <?= e(format_date($ann['created_at'], true)) ?> &middot;
                                        <?= $ann['target_role'] === 'all' ? 'All Roles' : e(role_label($ann['target_role'])) ?>
                                        <?= $ann['target_year'] ? ' · Year ' . (int) $ann['target_year'] : ' · All Years' ?>
                                    </div>
                                </div>
                                <?php if ($ann['is_pinned']): ?>
                                    <span class="badge badge-pinned">Pinned</span>
                                <?php endif; ?>
                            </div>
                            <p class="small"><?= nl2br(e($ann['body'])) ?></p>
                            <div class="row-actions">
                                <form method="post" action="admin.php" class="inline-form">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_pin_announcement">
                                    <input type="hidden" name="announcement_id" value="<?= (int) $ann['id'] ?>">
                                    <button type="submit" class="btn btn-outline btn-sm"><?= $ann['is_pinned'] ? 'Unpin' : 'Pin' ?></button>
                                </form>
                                <form method="post" action="admin.php" class="inline-form" data-confirm="Delete this announcement?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_announcement">
                                    <input type="hidden" name="announcement_id" value="<?= (int) $ann['id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                </form>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="card-title">Post Announcement</h2></div>
            <form method="post" action="admin.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="post_announcement">

                <div class="form-group">
                    <label for="ann-title">Title</label>
                    <input type="text" id="ann-title" name="title" class="form-control" required maxlength="200">
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="ann-role">Target Role</label>
                        <select id="ann-role" name="target_role" class="form-control">
                            <option value="all">All Roles</option>
                            <option value="student">Students</option>
                            <option value="senior_mentor">Senior Mentors</option>
                            <option value="teacher">Teachers</option>
                            <option value="admin">Admins</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="ann-year">Target Year</label>
                        <select id="ann-year" name="target_year" class="form-control">
                            <option value="">All Years</option>
                            <?php foreach (YEAR_LEVEL_LABELS as $yr_num => $yr_label): ?>
                                <option value="<?= $yr_num ?>"><?= e($yr_label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label for="ann-body">Message</label>
                    <textarea id="ann-body" name="body" class="form-control" required></textarea>
                </div>
                <div class="form-group">
                    <label class="checkbox-label">
                        <input type="checkbox" name="is_pinned" value="1">
                        Pin at top of dashboard
                    </label>
                </div>
                <button type="submit" class="btn btn-primary btn-block">Publish Announcement</button>
            </form>
        </div>
    </section>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
