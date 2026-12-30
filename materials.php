<?php
/**
 * Course Material Hub (materials.php)
 *
 * Flow:
 * 1. Require login.
 * 2. Handle POST: upload material (teachers/admins -> Official & approved; students/mentors -> pending),
 *    review pending material (teachers/admins), or delete material.
 * 3. Load approved materials filtered by Year, Course, Type, and keyword.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/upload_helper.php';

$user        = require_login();
$pdo         = get_pdo();
$is_reviewer = ($user['role'] === 'teacher' || $user['role'] === 'admin');

$courses = $pdo->query('SELECT * FROM courses ORDER BY year_level ASC, semester ASC, course_code ASC')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf('materials.php');
    $action = $_POST['action'] ?? '';

    if ($action === 'upload_material') {
        $course_id     = (int) ($_POST['course_id'] ?? 0);
        $title         = trim($_POST['title'] ?? '');
        $material_type = trim($_POST['material_type'] ?? '');
        $description   = trim($_POST['description'] ?? '');

        // Check selected course exists
        $course_check = $pdo->prepare('SELECT id FROM courses WHERE id = ? LIMIT 1');
        $course_check->execute([$course_id]);
        if (!$course_check->fetch()) {
            set_flash('error', 'Please select a valid course.');
            redirect('materials.php');
        }
        if ($title === '' || strlen($title) > 200) {
            set_flash('error', 'Please enter a material title.');
            redirect('materials.php');
        }
        if (!isset(MATERIAL_TYPE_LABELS[$material_type])) {
            set_flash('error', 'Please choose a valid material type.');
            redirect('materials.php');
        }

        $upload = handle_material_upload($_FILES['material_file'] ?? []);
        if (!$upload['ok']) {
            set_flash('error', $upload['error']);
            redirect('materials.php');
        }

        // Teachers & admins are automatically Official and approved; students/mentors wait for review
        $is_official = $is_reviewer ? 1 : 0;
        $status      = $is_official ? 'approved' : 'pending';

        $stmt = $pdo->prepare(
            'INSERT INTO materials
                (course_id, uploaded_by, title, description, material_type, file_path, original_filename, file_size_bytes, is_official, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $course_id,
            (int) $user['id'],
            $title,
            $description !== '' ? $description : null,
            $material_type,
            $upload['file_path'],
            $upload['original_filename'],
            $upload['file_size_bytes'],
            $is_official,
            $status,
        ]);

        if ($status === 'approved') {
            set_flash('success', 'Material uploaded and published as Official.');
        } else {
            set_flash('info', 'Material uploaded! It is Pending until approved by a Teacher or Admin.');
        }
        redirect('materials.php');
    }

    if ($action === 'delete_material') {
        $material_id = (int) ($_POST['material_id'] ?? 0);
        $stmt        = $pdo->prepare('SELECT id, uploaded_by, file_path FROM materials WHERE id = ? LIMIT 1');
        $stmt->execute([$material_id]);
        $mat = $stmt->fetch();

        if (!$mat) {
            set_flash('error', 'Material not found.');
            redirect('materials.php');
        }
        if ($user['role'] !== 'admin' && (int) $mat['uploaded_by'] !== (int) $user['id']) {
            set_flash('error', 'You cannot delete someone else\'s material.');
            redirect('materials.php');
        }

        $pdo->prepare('DELETE FROM materials WHERE id = ?')->execute([$material_id]);

        $disk_path = UPLOAD_MATERIALS_DIR . DIRECTORY_SEPARATOR . basename($mat['file_path']);
        if (is_file($disk_path)) {
            unlink($disk_path);
        }

        set_flash('success', 'Material deleted.');
        redirect('materials.php');
    }

    if ($action === 'review_material' && $is_reviewer) {
        $material_id = (int) ($_POST['material_id'] ?? 0);
        $decision    = $_POST['decision'] ?? '';

        if ($material_id > 0 && ($decision === 'approved' || $decision === 'rejected')) {
            $upd = $pdo->prepare("UPDATE materials SET status = ? WHERE id = ? AND status = 'pending'");
            $upd->execute([$decision, $material_id]);
            set_flash('success', $decision === 'approved' ? 'Material approved.' : 'Material rejected.');
        }
        redirect('materials.php');
    }
}

// Read GET filter values
$filter_year   = (int) ($_GET['year'] ?? 0);
$filter_course = (int) ($_GET['course_id'] ?? 0);
$filter_type   = trim($_GET['type'] ?? '');
$search_q      = trim($_GET['q'] ?? '');

$sql    = "SELECT m.*, c.course_code, c.title AS course_title, c.year_level,
                  u.full_name AS uploader_name, u.role AS uploader_role
           FROM materials m
           JOIN courses c ON c.id = m.course_id
           JOIN users u ON u.id = m.uploaded_by
           WHERE m.status = 'approved'";
$params = [];

if ($filter_year >= 1 && $filter_year <= 5) {
    $sql .= ' AND c.year_level = ?';
    $params[] = $filter_year;
}
if ($filter_course > 0) {
    $sql .= ' AND m.course_id = ?';
    $params[] = $filter_course;
}
if (isset(MATERIAL_TYPE_LABELS[$filter_type])) {
    $sql .= ' AND m.material_type = ?';
    $params[] = $filter_type;
}
if ($search_q !== '') {
    $like     = '%' . $search_q . '%';
    $sql .= ' AND (m.title LIKE ? OR m.description LIKE ? OR c.course_code LIKE ? OR c.title LIKE ?)';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$sql .= ' ORDER BY c.year_level ASC, c.course_code ASC, m.is_official DESC, m.created_at DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$materials = $stmt->fetchAll();

// Group materials by Year Level -> Course
$grouped = [];
foreach ($materials as $mat) {
    $yr   = (int) $mat['year_level'];
    $name = $mat['course_code'] . ' — ' . $mat['course_title'];
    $grouped[$yr][$name][] = $mat;
}

// Current user's pending/rejected uploads
$my_stmt = $pdo->prepare(
    "SELECT m.*, c.course_code
     FROM materials m
     JOIN courses c ON c.id = m.course_id
     WHERE m.uploaded_by = ? AND m.status IN ('pending', 'rejected')
     ORDER BY m.created_at DESC"
);
$my_stmt->execute([(int) $user['id']]);
$my_submissions = $my_stmt->fetchAll();

// Pending uploads waiting for Teacher / Admin approval
$pending_reviews = [];
if ($is_reviewer) {
    $pending_reviews = $pdo->query(
        "SELECT m.*, c.course_code, c.year_level, u.full_name AS uploader_name, u.role AS uploader_role
         FROM materials m
         JOIN courses c ON c.id = m.course_id
         JOIN users u ON u.id = m.uploaded_by
         WHERE m.status = 'pending'
         ORDER BY m.created_at ASC"
    )->fetchAll();
}

$page_title = 'Course Materials';
require __DIR__ . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Course Material Hub</h1>
        <p>Browse by Year Level &rarr; Course &rarr; Material Type. Max upload size: 5 MB.</p>
    </div>
</div>

<form method="get" action="materials.php" class="filter-bar">
    <div class="filter-grid">
        <div>
            <label for="filter-year">Year Level</label>
            <select id="filter-year" name="year" class="form-control">
                <option value="">All Years</option>
                <?php foreach (YEAR_LEVEL_LABELS as $yr_num => $yr_label): ?>
                    <option value="<?= $yr_num ?>" <?= $filter_year === $yr_num ? 'selected' : '' ?>><?= e($yr_label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <label for="filter-course">Course</label>
            <select id="filter-course" name="course_id" class="form-control">
                <option value="">All Courses</option>
                <?php foreach ($courses as $c): ?>
                    <option value="<?= (int) $c['id'] ?>" <?= $filter_course === (int) $c['id'] ? 'selected' : '' ?>>
                        Y<?= (int) $c['year_level'] ?> · <?= e($c['course_code']) ?> — <?= e($c['title']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <label for="filter-type">Material Type</label>
            <select id="filter-type" name="type" class="form-control">
                <option value="">All Types</option>
                <?php foreach (MATERIAL_TYPE_LABELS as $k => $lbl): ?>
                    <option value="<?= e($k) ?>" <?= $filter_type === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <label for="filter-q">Keyword</label>
            <input type="text" id="filter-q" name="q" class="form-control" value="<?= e($search_q) ?>" placeholder="Search title or course...">
        </div>

        <div class="row-actions">
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="materials.php" class="btn btn-outline">Reset</a>
        </div>
    </div>
</form>

<div class="split-layout">
    <section class="stack">
        <?php if (!empty($pending_reviews)): ?>
            <div class="card card-pinned">
                <div class="card-header">
                    <h2 class="card-title">Pending Reviews (Teacher / Admin)</h2>
                    <span class="badge badge-pending"><?= count($pending_reviews) ?> pending</span>
                </div>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Course</th>
                                <th>Material</th>
                                <th>Uploader</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pending_reviews as $pr): ?>
                                <tr>
                                    <td class="mono small"><?= e($pr['course_code']) ?> (Y<?= (int) $pr['year_level'] ?>)</td>
                                    <td>
                                        <strong><?= e($pr['title']) ?></strong><br>
                                        <span class="badge badge-type"><?= e(material_type_label($pr['material_type'])) ?></span>
                                        <span class="small text-muted"><?= e(format_bytes($pr['file_size_bytes'])) ?></span>
                                    </td>
                                    <td class="small">
                                        <?= e($pr['uploader_name']) ?><br>
                                        <span class="badge badge-role-<?= e($pr['uploader_role']) ?>"><?= e(role_label($pr['uploader_role'])) ?></span>
                                    </td>
                                    <td>
                                        <div class="row-actions">
                                            <a href="download.php?id=<?= (int) $pr['id'] ?>" class="btn btn-outline btn-sm">Inspect</a>
                                            <form method="post" action="materials.php" class="inline-form">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="review_material">
                                                <input type="hidden" name="material_id" value="<?= (int) $pr['id'] ?>">
                                                <button type="submit" name="decision" value="approved" class="btn btn-success btn-sm">Approve</button>
                                                <button type="submit" name="decision" value="rejected" class="btn btn-danger btn-sm"
                                                        data-confirm="Reject this material?">Reject</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!empty($my_submissions)): ?>
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title">My Pending / Rejected Uploads</h2>
                </div>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Course</th>
                                <th>Title</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($my_submissions as $sub): ?>
                                <tr>
                                    <td class="mono small"><?= e($sub['course_code']) ?></td>
                                    <td><?= e($sub['title']) ?></td>
                                    <td><span class="badge badge-<?= e($sub['status']) ?>"><?= e(ucfirst($sub['status'])) ?></span></td>
                                    <td class="row-actions">
                                        <a href="download.php?id=<?= (int) $sub['id'] ?>" class="btn btn-outline btn-sm">File</a>
                                        <form method="post" action="materials.php" class="inline-form" data-confirm="Delete this submission?">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete_material">
                                            <input type="hidden" name="material_id" value="<?= (int) $sub['id'] ?>">
                                            <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

        <?php if (empty($grouped)): ?>
            <div class="empty-state">
                <strong>No approved course materials match your filters.</strong>
            </div>
        <?php else: ?>
            <?php foreach ($grouped as $year_num => $course_groups): ?>
                <div class="stack">
                    <h2 class="section-title" style="margin-bottom: 0;">Year <?= (int) $year_num ?> Resources</h2>
                    <?php foreach ($course_groups as $course_heading => $items): ?>
                        <div class="card">
                            <div class="card-header">
                                <h3 class="card-title"><?= e($course_heading) ?></h3>
                                <span class="badge badge-neutral"><?= count($items) ?> file(s)</span>
                            </div>

                            <div class="stack">
                                <?php foreach ($items as $mat): ?>
                                    <div style="border-top: 1px solid var(--border); padding-top: 10px;">
                                        <div class="row-actions" style="justify-content: space-between;">
                                            <div class="row-actions">
                                                <strong><?= e($mat['title']) ?></strong>
                                                <span class="badge badge-type"><?= e(material_type_label($mat['material_type'])) ?></span>
                                                <?php if ($mat['is_official']): ?>
                                                    <span class="badge badge-official">Official</span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="row-actions">
                                                <a href="download.php?id=<?= (int) $mat['id'] ?>" class="btn btn-accent btn-sm">Download</a>
                                                <?php if ($user['role'] === 'admin' || (int) $mat['uploaded_by'] === (int) $user['id']): ?>
                                                    <form method="post" action="materials.php" class="inline-form" data-confirm="Delete this material?">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="action" value="delete_material">
                                                        <input type="hidden" name="material_id" value="<?= (int) $mat['id'] ?>">
                                                        <button type="submit" class="btn btn-outline btn-sm">Delete</button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        </div>

                                        <?php if (!empty($mat['description'])): ?>
                                            <p class="small text-muted" style="margin: 4px 0;"><?= e($mat['description']) ?></p>
                                        <?php endif; ?>

                                        <div class="small text-muted">
                                            <span class="mono"><?= e($mat['original_filename']) ?></span>
                                            (<?= e(format_bytes($mat['file_size_bytes'])) ?>) &middot;
                                            By <?= e($mat['uploader_name']) ?> &middot;
                                            <?= (int) $mat['download_count'] ?> downloads &middot;
                                            <?= e(format_date($mat['created_at'])) ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>

    <aside class="card">
        <div class="card-header">
            <h2 class="card-title">Upload Material</h2>
        </div>

        <p class="small text-muted">
            <?php if ($is_reviewer): ?>
                Your uploads are published immediately and marked <span class="badge badge-official">Official</span>.
            <?php else: ?>
                Student and mentor uploads wait as <span class="badge badge-pending">Pending</span> until a Teacher or Admin approves them.
            <?php endif; ?>
        </p>

        <form method="post" action="materials.php" enctype="multipart/form-data" data-upload-form>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="upload_material">

            <div class="form-group">
                <label for="upload-course">Course</label>
                <select id="upload-course" name="course_id" class="form-control" required>
                    <option value="">-- Select Course --</option>
                    <?php foreach ($courses as $c): ?>
                        <option value="<?= (int) $c['id'] ?>">
                            Year <?= (int) $c['year_level'] ?> · <?= e($c['course_code']) ?> — <?= e($c['title']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="upload-title">Material Title</label>
                <input type="text" id="upload-title" name="title" class="form-control" required maxlength="200">
            </div>

            <div class="form-group">
                <label for="upload-type">Material Type</label>
                <select id="upload-type" name="material_type" class="form-control" required>
                    <?php foreach (MATERIAL_TYPE_LABELS as $k => $lbl): ?>
                        <option value="<?= e($k) ?>"><?= e($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="upload-desc">Description (Optional)</label>
                <textarea id="upload-desc" name="description" class="form-control"></textarea>
            </div>

            <div class="form-group">
                <label for="upload-file">Choose File (Max 5 MB)</label>
                <input type="file" id="upload-file" name="material_file" class="form-control" required
                       accept=".pdf,.doc,.docx,.ppt,.pptx,.txt,.zip,.png,.jpg">
                <span class="form-help">Allowed: pdf, doc, docx, ppt, pptx, txt, zip, png, jpg</span>
                <div class="small text-muted" data-upload-info style="margin-top: 4px;"></div>
                <div class="form-error is-hidden" data-upload-error></div>
            </div>

            <button type="submit" class="btn btn-primary btn-block">Upload Material</button>
        </form>
    </aside>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
