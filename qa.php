<?php
/**
 * Course Q&A Forum (qa.php)
 *
 * Flow:
 * 1. Require login.
 * 2. Handle POST: ask question, post answer, verify/unverify answer, delete question/answer.
 * 3. If ?question_id=X is set, show single question + answers; else show filterable question list.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';

$user = require_login();
$pdo  = get_pdo();

$courses = $pdo->query('SELECT id, course_code, title, year_level FROM courses ORDER BY year_level ASC, course_code ASC')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'ask_question') {
        require_csrf('qa.php');
        $course_id = (int) ($_POST['course_id'] ?? 0);
        $title     = trim($_POST['title'] ?? '');
        $body      = trim($_POST['body'] ?? '');

        $c_check = $pdo->prepare('SELECT id FROM courses WHERE id = ? LIMIT 1');
        $c_check->execute([$course_id]);
        if (!$c_check->fetch()) {
            set_flash('error', 'Please select a valid course.');
            redirect('qa.php');
        }
        if ($title === '' || $body === '') {
            set_flash('error', 'Please enter both a title and question details.');
            redirect('qa.php');
        }

        $ins = $pdo->prepare('INSERT INTO questions (course_id, author_id, title, body, is_resolved) VALUES (?, ?, ?, ?, 0)');
        $ins->execute([$course_id, (int) $user['id'], $title, $body]);

        set_flash('success', 'Question posted.');
        redirect('qa.php?question_id=' . (int) $pdo->lastInsertId());
    }

    if ($action === 'post_answer') {
        $question_id  = (int) ($_POST['question_id'] ?? 0);
        $redirect_url = $question_id > 0 ? 'qa.php?question_id=' . $question_id : 'qa.php';
        require_csrf($redirect_url);

        $body = trim($_POST['body'] ?? '');
        if ($question_id <= 0 || $body === '') {
            set_flash('error', 'Please write an answer.');
            redirect($redirect_url);
        }

        $ins = $pdo->prepare('INSERT INTO answers (question_id, author_id, body, is_verified) VALUES (?, ?, ?, 0)');
        $ins->execute([$question_id, (int) $user['id'], $body]);

        set_flash('success', 'Answer posted.');
        redirect($redirect_url);
    }

    if ($action === 'verify_answer' || $action === 'unverify_answer') {
        $question_id  = (int) ($_POST['question_id'] ?? 0);
        $answer_id    = (int) ($_POST['answer_id'] ?? 0);
        $redirect_url = $question_id > 0 ? 'qa.php?question_id=' . $question_id : 'qa.php';
        require_csrf($redirect_url);

        $q_stmt = $pdo->prepare('SELECT id, author_id FROM questions WHERE id = ? LIMIT 1');
        $q_stmt->execute([$question_id]);
        $q_row = $q_stmt->fetch();

        if (!$q_row) {
            set_flash('error', 'Question not found.');
            redirect('qa.php');
        }

        $can_verify = in_array($user['role'], ['teacher', 'senior_mentor', 'admin'], true) || ((int) $q_row['author_id'] === (int) $user['id']);
        if (!$can_verify) {
            set_flash('error', 'Only teachers, senior mentors, admins, or the author can verify answers.');
            redirect($redirect_url);
        }

        if ($action === 'verify_answer') {
            $pdo->prepare('UPDATE answers SET is_verified = 0 WHERE question_id = ?')->execute([$question_id]);
            $pdo->prepare('UPDATE answers SET is_verified = 1 WHERE id = ? AND question_id = ?')->execute([$answer_id, $question_id]);
            $pdo->prepare('UPDATE questions SET is_resolved = 1 WHERE id = ?')->execute([$question_id]);
            set_flash('success', 'Answer marked Verified / Accepted!');
        } else {
            $pdo->prepare('UPDATE answers SET is_verified = 0 WHERE id = ? AND question_id = ?')->execute([$answer_id, $question_id]);
            $pdo->prepare('UPDATE questions SET is_resolved = 0 WHERE id = ?')->execute([$question_id]);
            set_flash('info', 'Verified status removed.');
        }

        redirect($redirect_url);
    }

    if ($action === 'delete_question') {
        $question_id  = (int) ($_POST['question_id'] ?? 0);
        $redirect_url = $question_id > 0 ? 'qa.php?question_id=' . $question_id : 'qa.php';
        require_csrf($redirect_url);

        $q_stmt = $pdo->prepare('SELECT id, author_id FROM questions WHERE id = ? LIMIT 1');
        $q_stmt->execute([$question_id]);
        $q_row = $q_stmt->fetch();

        if ($q_row && ($user['role'] === 'admin' || (int) $q_row['author_id'] === (int) $user['id'])) {
            $pdo->prepare('DELETE FROM questions WHERE id = ?')->execute([$question_id]);
            set_flash('success', 'Question deleted.');
            redirect('qa.php');
        }
        set_flash('error', 'You cannot delete this question.');
        redirect($redirect_url);
    }

    if ($action === 'delete_answer') {
        $question_id  = (int) ($_POST['question_id'] ?? 0);
        $answer_id    = (int) ($_POST['answer_id'] ?? 0);
        $redirect_url = $question_id > 0 ? 'qa.php?question_id=' . $question_id : 'qa.php';
        require_csrf($redirect_url);

        $a_stmt = $pdo->prepare('SELECT id, author_id FROM answers WHERE id = ? AND question_id = ? LIMIT 1');
        $a_stmt->execute([$answer_id, $question_id]);
        $a_row = $a_stmt->fetch();

        if ($a_row && ($user['role'] === 'admin' || (int) $a_row['author_id'] === (int) $user['id'])) {
            $pdo->prepare('DELETE FROM answers WHERE id = ? AND question_id = ?')->execute([$answer_id, $question_id]);

            // If no verified answer remains, mark question unresolved again
            $cnt = $pdo->prepare('SELECT COUNT(*) FROM answers WHERE question_id = ? AND is_verified = 1');
            $cnt->execute([$question_id]);
            if ((int) $cnt->fetchColumn() === 0) {
                $pdo->prepare('UPDATE questions SET is_resolved = 0 WHERE id = ?')->execute([$question_id]);
            }
            set_flash('success', 'Answer deleted.');
        } else {
            set_flash('error', 'You cannot delete this answer.');
        }
        redirect($redirect_url);
    }
}

// Single Question Detail View
$view_id = (int) ($_GET['question_id'] ?? 0);

if ($view_id > 0) {
    $q_stmt = $pdo->prepare(
        'SELECT q.*, c.course_code, c.year_level, u.full_name AS author_name, u.role AS author_role
         FROM questions q
         JOIN courses c ON c.id = q.course_id
         JOIN users u ON u.id = q.author_id
         WHERE q.id = ? LIMIT 1'
    );
    $q_stmt->execute([$view_id]);
    $question = $q_stmt->fetch();

    if (!$question) {
        set_flash('error', 'Question not found.');
        redirect('qa.php');
    }

    $a_stmt = $pdo->prepare(
        'SELECT a.*, u.full_name AS author_name, u.role AS author_role
         FROM answers a
         JOIN users u ON u.id = a.author_id
         WHERE a.question_id = ?
         ORDER BY a.is_verified DESC, a.created_at ASC'
    );
    $a_stmt->execute([$view_id]);
    $answers = $a_stmt->fetchAll();

    $can_verify          = in_array($user['role'], ['teacher', 'senior_mentor', 'admin'], true) || ((int) $question['author_id'] === (int) $user['id']);
    $can_delete_question = ($user['role'] === 'admin') || ((int) $question['author_id'] === (int) $user['id']);

    $page_title = $question['title'];
    require __DIR__ . '/includes/header.php';
    ?>

    <div class="page-header">
        <div>
            <div class="row-actions" style="margin-bottom: 6px;">
                <span class="badge badge-type mono"><?= e($question['course_code']) ?> · Year <?= (int) $question['year_level'] ?></span>
                <span class="badge <?= $question['is_resolved'] ? 'badge-resolved' : 'badge-unresolved' ?>">
                    <?= $question['is_resolved'] ? 'Resolved' : 'Unresolved' ?>
                </span>
            </div>
            <h1><?= e($question['title']) ?></h1>
            <p>
                Asked by <strong><?= e($question['author_name']) ?></strong>
                <span class="badge badge-role-<?= e($question['author_role']) ?>"><?= e(role_label($question['author_role'])) ?></span>
                &middot; <?= e(format_date($question['created_at'], true)) ?>
            </p>
        </div>
        <div class="row-actions">
            <?php if ($can_delete_question): ?>
                <form method="post" action="qa.php" class="inline-form" data-confirm="Delete this question and all its answers?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete_question">
                    <input type="hidden" name="question_id" value="<?= (int) $question['id'] ?>">
                    <button type="submit" class="btn btn-danger btn-sm">Delete Question</button>
                </form>
            <?php endif; ?>
            <a href="qa.php" class="btn btn-outline btn-sm">&larr; All Questions</a>
        </div>
    </div>

    <div class="stack fade-in">
        <article class="card">
            <p style="margin: 0;"><?= nl2br(e($question['body'])) ?></p>
        </article>

        <h2 class="section-title" style="margin-bottom: 0;">Answers (<?= count($answers) ?>)</h2>

        <?php if (empty($answers)): ?>
            <div class="empty-state"><strong>No answers yet.</strong> Be the first to reply below.</div>
        <?php else: ?>
            <?php foreach ($answers as $ans):
                $can_delete_answer = ($user['role'] === 'admin') || ((int) $ans['author_id'] === (int) $user['id']);
            ?>
                <article class="qa-answer <?= $ans['is_verified'] ? 'qa-answer-verified' : '' ?>">
                    <div class="card-header">
                        <div class="card-meta" style="margin-top: 0;">
                            <strong><?= e($ans['author_name']) ?></strong>
                            <span class="badge badge-role-<?= e($ans['author_role']) ?>"><?= e(role_label($ans['author_role'])) ?></span>
                            <span><?= e(format_date($ans['created_at'], true)) ?></span>
                        </div>
                        <div class="row-actions">
                            <?php if ($ans['is_verified']): ?>
                                <span class="badge badge-verified">Verified / Accepted Answer</span>
                                <?php if ($can_verify): ?>
                                    <form method="post" action="qa.php" class="inline-form" data-confirm="Remove verified status?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="unverify_answer">
                                        <input type="hidden" name="question_id" value="<?= (int) $question['id'] ?>">
                                        <input type="hidden" name="answer_id" value="<?= (int) $ans['id'] ?>">
                                        <button type="submit" class="btn btn-outline btn-sm">Unverify</button>
                                    </form>
                                <?php endif; ?>
                            <?php elseif ($can_verify): ?>
                                <form method="post" action="qa.php" class="inline-form">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="verify_answer">
                                    <input type="hidden" name="question_id" value="<?= (int) $question['id'] ?>">
                                    <input type="hidden" name="answer_id" value="<?= (int) $ans['id'] ?>">
                                    <button type="submit" class="btn btn-success btn-sm">Mark Verified</button>
                                </form>
                            <?php endif; ?>

                            <?php if ($can_delete_answer): ?>
                                <form method="post" action="qa.php" class="inline-form" data-confirm="Delete this answer?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_answer">
                                    <input type="hidden" name="question_id" value="<?= (int) $question['id'] ?>">
                                    <input type="hidden" name="answer_id" value="<?= (int) $ans['id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                    <p style="margin: 0;"><?= nl2br(e($ans['body'])) ?></p>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>

        <section class="card">
            <h3 class="card-title" style="margin-bottom: 10px;">Post an Answer</h3>
            <form method="post" action="qa.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="post_answer">
                <input type="hidden" name="question_id" value="<?= (int) $question['id'] ?>">
                <div class="form-group">
                    <label for="answer-body">Your Answer</label>
                    <textarea id="answer-body" name="body" class="form-control" required></textarea>
                </div>
                <button type="submit" class="btn btn-primary">Submit Answer</button>
            </form>
        </section>
    </div>

    <?php
    require __DIR__ . '/includes/footer.php';
    exit;
}

// Question List View
$filter_course = (int) ($_GET['course_id'] ?? 0);
$filter_status = trim($_GET['status'] ?? 'all');
$search_q      = trim($_GET['q'] ?? '');

$sql    = 'SELECT q.*, c.course_code, c.year_level, u.full_name AS author_name, u.role AS author_role,
                  (SELECT COUNT(*) FROM answers a WHERE a.question_id = q.id) AS answer_count
           FROM questions q
           JOIN courses c ON c.id = q.course_id
           JOIN users u ON u.id = q.author_id
           WHERE 1=1';
$params = [];

if ($filter_course > 0) {
    $sql .= ' AND q.course_id = ?';
    $params[] = $filter_course;
}
if ($filter_status === 'resolved') {
    $sql .= ' AND q.is_resolved = 1';
} elseif ($filter_status === 'unresolved') {
    $sql .= ' AND q.is_resolved = 0';
} else {
    $filter_status = 'all';
}
if ($search_q !== '') {
    $like = '%' . $search_q . '%';
    $sql .= ' AND (q.title LIKE ? OR q.body LIKE ? OR c.course_code LIKE ?)';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$sql .= ' ORDER BY q.is_resolved ASC, q.created_at DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$questions = $stmt->fetchAll();

$page_title = 'Course Q&A Forum';
require __DIR__ . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Course Q&amp;A Forum</h1>
        <p>Ask course questions and view answers verified by teachers and senior mentors.</p>
    </div>
</div>

<form method="get" action="qa.php" class="filter-bar">
    <div class="filter-grid">
        <div>
            <label for="qa-course">Course</label>
            <select id="qa-course" name="course_id" class="form-control">
                <option value="">All Courses</option>
                <?php foreach ($courses as $c): ?>
                    <option value="<?= (int) $c['id'] ?>" <?= $filter_course === (int) $c['id'] ? 'selected' : '' ?>>
                        <?= e($c['course_code']) ?> — <?= e($c['title']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <label for="qa-status">Status</label>
            <select id="qa-status" name="status" class="form-control">
                <option value="all" <?= $filter_status === 'all' ? 'selected' : '' ?>>All</option>
                <option value="unresolved" <?= $filter_status === 'unresolved' ? 'selected' : '' ?>>Unresolved</option>
                <option value="resolved" <?= $filter_status === 'resolved' ? 'selected' : '' ?>>Resolved</option>
            </select>
        </div>

        <div>
            <label for="qa-search">Keyword</label>
            <input type="text" id="qa-search" name="q" class="form-control" value="<?= e($search_q) ?>" placeholder="Search question...">
        </div>

        <div class="row-actions">
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="qa.php" class="btn btn-outline">Reset</a>
        </div>
    </div>
</form>

<div class="split-layout">
    <section class="stack">
        <?php if (empty($questions)): ?>
            <div class="empty-state"><strong>No questions found.</strong></div>
        <?php else: ?>
            <?php foreach ($questions as $q):
                $preview = strlen($q['body']) > 180 ? substr($q['body'], 0, 180) . '...' : $q['body'];
            ?>
                <article class="card">
                    <div class="card-header">
                        <div>
                            <div class="row-actions" style="margin-bottom: 4px;">
                                <span class="badge badge-type mono"><?= e($q['course_code']) ?> · Y<?= (int) $q['year_level'] ?></span>
                                <span class="badge <?= $q['is_resolved'] ? 'badge-resolved' : 'badge-unresolved' ?>">
                                    <?= $q['is_resolved'] ? 'Resolved' : 'Unresolved' ?>
                                </span>
                            </div>
                            <h2 class="card-title"><a href="qa.php?question_id=<?= (int) $q['id'] ?>"><?= e($q['title']) ?></a></h2>
                        </div>
                        <span class="badge badge-neutral"><?= (int) $q['answer_count'] ?> answer(s)</span>
                    </div>

                    <p class="small text-muted"><?= e($preview) ?></p>

                    <div class="card-footer">
                        <span class="small text-muted">
                            Asked by <strong><?= e($q['author_name']) ?></strong> · <?= e(format_date($q['created_at'])) ?>
                        </span>
                        <a href="qa.php?question_id=<?= (int) $q['id'] ?>" class="btn btn-outline btn-sm">View Discussion &rarr;</a>
                    </div>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>

    <aside class="card">
        <div class="card-header">
            <h2 class="card-title">Ask a Question</h2>
        </div>

        <form method="post" action="qa.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="ask_question">

            <div class="form-group">
                <label for="ask-course">Course</label>
                <select id="ask-course" name="course_id" class="form-control" required>
                    <option value="">-- Select Course --</option>
                    <?php foreach ($courses as $c): ?>
                        <option value="<?= (int) $c['id'] ?>">Y<?= (int) $c['year_level'] ?> · <?= e($c['course_code']) ?> — <?= e($c['title']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="ask-title">Title</label>
                <input type="text" id="ask-title" name="title" class="form-control" required maxlength="200">
            </div>

            <div class="form-group">
                <label for="ask-body">Question Details</label>
                <textarea id="ask-body" name="body" class="form-control" required></textarea>
            </div>

            <button type="submit" class="btn btn-primary btn-block">Post Question</button>
        </form>
    </aside>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
