<?php
/**
 * Mentorship Directory & Requests (mentorship.php)
 *
 * Flow:
 * 1. Require login.
 * 2. Handle POST: send request, withdraw pending request, accept/decline (respecting max_mentees), or mark completed.
 * 3. Load mentor directory, incoming requests (for mentors), and user's sent requests.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';

$user           = require_login();
$pdo            = get_pdo();
$is_mentor_role = ($user['role'] === 'teacher' || $user['role'] === 'senior_mentor');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf('mentorship.php');
    $action = $_POST['action'] ?? '';

    if ($action === 'request_mentorship') {
        $mentor_id      = (int) ($_POST['mentor_id'] ?? 0);
        $topic          = trim($_POST['topic'] ?? '');
        $preferred_slot = trim($_POST['preferred_slot'] ?? '');
        $message        = trim($_POST['message'] ?? '');

        if ($mentor_id <= 0 || $mentor_id === (int) $user['id']) {
            set_flash('error', 'Please select a valid mentor.');
            redirect('mentorship.php');
        }
        if ($topic === '' || $preferred_slot === '' || $message === '') {
            set_flash('error', 'Please fill in topic, preferred slot, and message.');
            redirect('mentorship.php');
        }

        // Check mentor exists, is accepting, and still has free slots
        $m_stmt = $pdo->prepare(
            "SELECT u.id, u.full_name, mp.max_mentees, mp.is_accepting,
                    (SELECT COUNT(*) FROM mentorship_requests mr WHERE mr.mentor_id = u.id AND mr.status = 'accepted') AS accepted_count
             FROM users u
             JOIN mentor_profiles mp ON mp.user_id = u.id
             WHERE u.id = ? AND u.approval_status = 'approved' AND u.role IN ('teacher', 'senior_mentor')
             LIMIT 1"
        );
        $m_stmt->execute([$mentor_id]);
        $mentor = $m_stmt->fetch();

        if (!$mentor || !$mentor['is_accepting']) {
            set_flash('warning', 'This mentor is currently not accepting requests.');
            redirect('mentorship.php');
        }
        if ((int) $mentor['accepted_count'] >= (int) $mentor['max_mentees']) {
            set_flash('warning', $mentor['full_name'] . ' has reached max mentee capacity.');
            redirect('mentorship.php');
        }

        // Avoid duplicate open request with same mentor
        $dup = $pdo->prepare(
            "SELECT id FROM mentorship_requests WHERE mentee_id = ? AND mentor_id = ? AND status IN ('pending', 'accepted') LIMIT 1"
        );
        $dup->execute([(int) $user['id'], $mentor_id]);
        if ($dup->fetch()) {
            set_flash('warning', 'You already have an active or pending request with ' . $mentor['full_name'] . '.');
            redirect('mentorship.php');
        }

        $ins = $pdo->prepare(
            "INSERT INTO mentorship_requests (mentee_id, mentor_id, topic, message, preferred_slot, status)
             VALUES (?, ?, ?, ?, ?, 'pending')"
        );
        $ins->execute([(int) $user['id'], $mentor_id, $topic, $message, $preferred_slot]);

        set_flash('success', 'Mentorship request sent to ' . $mentor['full_name'] . '.');
        redirect('mentorship.php');
    }

    if ($action === 'respond_request' && $is_mentor_role) {
        $request_id   = (int) ($_POST['request_id'] ?? 0);
        $decision     = $_POST['decision'] ?? '';
        $mentor_reply = trim($_POST['mentor_reply'] ?? '');

        if ($request_id <= 0 || ($decision !== 'accept' && $decision !== 'decline')) {
            set_flash('error', 'Invalid action.');
            redirect('mentorship.php');
        }

        // Make sure request belongs to this mentor and is still pending
        $req_stmt = $pdo->prepare('SELECT id, status FROM mentorship_requests WHERE id = ? AND mentor_id = ? LIMIT 1');
        $req_stmt->execute([$request_id, (int) $user['id']]);
        $req = $req_stmt->fetch();

        if (!$req || $req['status'] !== 'pending') {
            set_flash('error', 'Request not found or already handled.');
            redirect('mentorship.php');
        }

        if ($decision === 'accept') {
            $mp_stmt = $pdo->prepare('SELECT max_mentees FROM mentor_profiles WHERE user_id = ? LIMIT 1');
            $mp_stmt->execute([(int) $user['id']]);
            $mp          = $mp_stmt->fetch();
            $max_mentees = $mp ? (int) $mp['max_mentees'] : 5;

            $cnt_stmt = $pdo->prepare("SELECT COUNT(*) FROM mentorship_requests WHERE mentor_id = ? AND status = 'accepted'");
            $cnt_stmt->execute([(int) $user['id']]);
            $active_count = (int) $cnt_stmt->fetchColumn();

            if ($active_count >= $max_mentees) {
                set_flash('error', 'Cannot accept: you reached your max mentees limit (' . $max_mentees . ').');
                redirect('mentorship.php');
            }
        }

        $new_status = $decision === 'accept' ? 'accepted' : 'declined';
        $upd = $pdo->prepare('UPDATE mentorship_requests SET status = ?, mentor_reply = ? WHERE id = ?');
        $upd->execute([$new_status, $mentor_reply !== '' ? $mentor_reply : null, $request_id]);

        set_flash('success', $decision === 'accept' ? 'Mentorship accepted! Thread opened.' : 'Mentorship declined.');
        redirect('mentorship.php');
    }

    if ($action === 'complete_request' && $is_mentor_role) {
        $request_id = (int) ($_POST['request_id'] ?? 0);
        $pdo->prepare("UPDATE mentorship_requests SET status = 'completed' WHERE id = ? AND mentor_id = ? AND status = 'accepted'")
            ->execute([$request_id, (int) $user['id']]);
        set_flash('success', 'Mentorship marked as completed.');
        redirect('mentorship.php');
    }

    if ($action === 'cancel_request') {
        $request_id = (int) ($_POST['request_id'] ?? 0);
        $del = $pdo->prepare("DELETE FROM mentorship_requests WHERE id = ? AND mentee_id = ? AND status = 'pending'");
        $del->execute([$request_id, (int) $user['id']]);
        set_flash($del->rowCount() > 0 ? 'info' : 'error', $del->rowCount() > 0 ? 'Pending request withdrawn.' : 'Cannot cancel this request.');
        redirect('mentorship.php');
    }
}

// Load Mentor Directory
$role_filter = trim($_GET['role'] ?? '');
$mentor_sql  = "SELECT u.id, u.full_name, u.role, u.year_level, u.bio, u.skills,
                       mp.specialty_tracks, mp.office_hours, mp.max_mentees, mp.is_accepting,
                       (SELECT COUNT(*) FROM mentorship_requests mr WHERE mr.mentor_id = u.id AND mr.status = 'accepted') AS accepted_count
                FROM users u
                JOIN mentor_profiles mp ON mp.user_id = u.id
                WHERE u.approval_status = 'approved' AND u.role IN ('teacher', 'senior_mentor')";

$mentor_params = [];
if ($role_filter === 'teacher' || $role_filter === 'senior_mentor') {
    $mentor_sql .= ' AND u.role = ?';
    $mentor_params[] = $role_filter;
} else {
    $role_filter = '';
}
$mentor_sql .= " ORDER BY (u.role = 'teacher') DESC, mp.is_accepting DESC, u.full_name ASC";

$mentor_stmt = $pdo->prepare($mentor_sql);
$mentor_stmt->execute($mentor_params);
$mentors = $mentor_stmt->fetchAll();

// Incoming requests for teachers / senior mentors
$incoming_requests = [];
if ($is_mentor_role) {
    $in_stmt = $pdo->prepare(
        "SELECT mr.*, u.full_name AS mentee_name, u.year_level AS mentee_year, u.skills AS mentee_skills
         FROM mentorship_requests mr
         JOIN users u ON u.id = mr.mentee_id
         WHERE mr.mentor_id = ?
         ORDER BY (mr.status = 'pending') DESC, mr.created_at DESC"
    );
    $in_stmt->execute([(int) $user['id']]);
    $incoming_requests = $in_stmt->fetchAll();
}

// Outgoing requests sent by current user
$out_stmt = $pdo->prepare(
    'SELECT mr.*, u.full_name AS mentor_name, u.role AS mentor_role
     FROM mentorship_requests mr
     JOIN users u ON u.id = mr.mentor_id
     WHERE mr.mentee_id = ?
     ORDER BY mr.updated_at DESC'
);
$out_stmt->execute([(int) $user['id']]);
$outgoing_requests = $out_stmt->fetchAll();

$page_title = 'Mentorship';
require __DIR__ . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>SE Mentorship Hub</h1>
        <p>Connect with Software Engineering teachers and senior student mentors.</p>
    </div>
    <?php if ($is_mentor_role): ?>
        <a href="profile.php" class="btn btn-outline btn-sm">Edit My Mentor Settings</a>
    <?php endif; ?>
</div>

<?php if ($is_mentor_role): ?>
    <section class="card fade-in" style="margin-bottom: 20px;">
        <div class="card-header">
            <h2 class="card-title">Incoming Mentorship Requests</h2>
            <span class="badge badge-neutral"><?= count($incoming_requests) ?> total</span>
        </div>

        <?php if (empty($incoming_requests)): ?>
            <div class="empty-state"><strong>No incoming requests yet.</strong></div>
        <?php else: ?>
            <div class="stack">
                <?php foreach ($incoming_requests as $req): ?>
                    <article class="card" style="padding: 14px;">
                        <div class="card-header">
                            <div>
                                <strong><?= e($req['topic']) ?></strong>
                                <div class="card-meta">
                                    From <strong><?= e($req['mentee_name']) ?></strong>
                                    <?= $req['mentee_year'] ? ' · Year ' . (int) $req['mentee_year'] : '' ?>
                                    · Slot: <?= e($req['preferred_slot']) ?>
                                </div>
                            </div>
                            <span class="badge badge-<?= e($req['status']) ?>"><?= e(ucfirst($req['status'])) ?></span>
                        </div>

                        <p class="small"><?= nl2br(e($req['message'])) ?></p>

                        <?php if (!empty($req['mentee_skills'])): ?>
                            <div class="small text-muted" style="margin-bottom: 8px;"><strong>Skills:</strong> <?= e($req['mentee_skills']) ?></div>
                        <?php endif; ?>

                        <?php if ($req['status'] === 'pending'): ?>
                            <form method="post" action="mentorship.php">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="respond_request">
                                <input type="hidden" name="request_id" value="<?= (int) $req['id'] ?>">
                                <div class="form-group" style="margin-bottom: 8px;">
                                    <input type="text" name="mentor_reply" class="form-control" placeholder="Optional reply...">
                                </div>
                                <div class="row-actions">
                                    <button type="submit" name="decision" value="accept" class="btn btn-success btn-sm">Accept</button>
                                    <button type="submit" name="decision" value="decline" class="btn btn-danger btn-sm" data-confirm="Decline this request?">Decline</button>
                                </div>
                            </form>
                        <?php elseif ($req['status'] === 'accepted'): ?>
                            <div class="row-actions">
                                <a href="mentorship_chat.php?id=<?= (int) $req['id'] ?>" class="btn btn-primary btn-sm">Open Thread</a>
                                <form method="post" action="mentorship.php" class="inline-form" data-confirm="Mark this mentorship completed?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="complete_request">
                                    <input type="hidden" name="request_id" value="<?= (int) $req['id'] ?>">
                                    <button type="submit" class="btn btn-outline btn-sm">Mark Completed</button>
                                </form>
                            </div>
                        <?php elseif ($req['status'] === 'completed'): ?>
                            <a href="mentorship_chat.php?id=<?= (int) $req['id'] ?>" class="btn btn-outline btn-sm">View Thread Archive</a>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php if (!empty($outgoing_requests)): ?>
    <section class="card fade-in" style="margin-bottom: 20px;">
        <div class="card-header">
            <h2 class="card-title">My Sent Mentorship Requests</h2>
        </div>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Mentor</th>
                        <th>Topic</th>
                        <th>Preferred Slot</th>
                        <th>Status</th>
                        <th>Mentor Reply</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($outgoing_requests as $out): ?>
                        <tr>
                            <td>
                                <strong><?= e($out['mentor_name']) ?></strong><br>
                                <span class="badge badge-role-<?= e($out['mentor_role']) ?>"><?= e(role_label($out['mentor_role'])) ?></span>
                            </td>
                            <td><?= e($out['topic']) ?></td>
                            <td class="small"><?= e($out['preferred_slot']) ?></td>
                            <td><span class="badge badge-<?= e($out['status']) ?>"><?= e(ucfirst($out['status'])) ?></span></td>
                            <td class="small text-muted"><?= e($out['mentor_reply'] ?? '—') ?></td>
                            <td>
                                <?php if ($out['status'] === 'accepted' || $out['status'] === 'completed'): ?>
                                    <a href="mentorship_chat.php?id=<?= (int) $out['id'] ?>" class="btn btn-primary btn-sm">
                                        <?= $out['status'] === 'accepted' ? 'Open Chat' : 'View Archive' ?>
                                    </a>
                                <?php elseif ($out['status'] === 'pending'): ?>
                                    <form method="post" action="mentorship.php" class="inline-form" data-confirm="Withdraw this pending request?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="cancel_request">
                                        <input type="hidden" name="request_id" value="<?= (int) $out['id'] ?>">
                                        <button type="submit" class="btn btn-danger btn-sm">Cancel</button>
                                    </form>
                                <?php else: ?>
                                    <span class="small text-muted">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>

<section>
    <div class="page-header" style="margin-bottom: 12px;">
        <h2 class="section-title" style="margin: 0;">Mentor Directory</h2>
        <div class="row-actions">
            <a href="mentorship.php" class="btn btn-sm <?= $role_filter === '' ? 'btn-primary' : 'btn-outline' ?>">All</a>
            <a href="mentorship.php?role=teacher" class="btn btn-sm <?= $role_filter === 'teacher' ? 'btn-primary' : 'btn-outline' ?>">Teachers</a>
            <a href="mentorship.php?role=senior_mentor" class="btn btn-sm <?= $role_filter === 'senior_mentor' ? 'btn-primary' : 'btn-outline' ?>">Senior Mentors</a>
        </div>
    </div>

    <div class="filter-bar">
        <label for="mentor-live-search">Search Mentors</label>
        <input type="text" id="mentor-live-search" class="form-control"
               placeholder="Filter by name, specialty track, or skill..."
               data-live-filter="#mentor-directory-grid" data-empty-notice="#mentor-filter-empty">
    </div>

    <?php if (empty($mentors)): ?>
        <div class="empty-state"><strong>No mentors found.</strong></div>
    <?php else: ?>
        <div id="mentor-directory-grid" class="grid-2">
            <?php foreach ($mentors as $m):
                $accepted = (int) $m['accepted_count'];
                $max      = (int) $m['max_mentees'];
                $has_slot = $m['is_accepting'] && ($accepted < $max);
                $is_self  = ((int) $m['id'] === (int) $user['id']);
                $search_text = $m['full_name'] . ' ' . $m['specialty_tracks'] . ' ' . ($m['skills'] ?? '');
            ?>
                <article class="card" data-filter-item data-filter-text="<?= e($search_text) ?>">
                    <div class="card-header">
                        <div>
                            <h3 class="card-title"><?= e($m['full_name']) ?></h3>
                            <div class="card-meta">
                                <span class="badge badge-role-<?= e($m['role']) ?>"><?= e(role_label($m['role'])) ?></span>
                                <?= $m['year_level'] ? ' · Year ' . (int) $m['year_level'] : '' ?>
                            </div>
                        </div>
                        <div style="text-align: right;">
                            <span class="badge <?= $has_slot ? 'badge-approved' : 'badge-neutral' ?>">
                                <?= $has_slot ? 'Accepting' : ($m['is_accepting'] ? 'Full' : 'Paused') ?>
                            </span>
                            <div class="small text-muted">Capacity: <strong><?= $accepted ?> / <?= $max ?></strong></div>
                        </div>
                    </div>

                    <p class="small">
                        <strong>Tracks:</strong> <?= e($m['specialty_tracks'] ?: 'General SE') ?><br>
                        <strong>Office Hours:</strong> <?= e($m['office_hours'] ?: 'By appointment') ?>
                    </p>

                    <?php if (!empty($m['bio'])): ?>
                        <p class="small text-muted"><?= e($m['bio']) ?></p>
                    <?php endif; ?>

                    <?php if (!empty($m['skills'])): ?>
                        <div class="tag-list">
                            <?php foreach (explode(',', $m['skills']) as $skill): ?>
                                <?php if (trim($skill) !== ''): ?>
                                    <span class="tag"><?= e(trim($skill)) ?></span>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <div class="card-footer">
                        <?php if ($is_self): ?>
                            <span class="small text-muted">This is your profile.</span>
                        <?php elseif (!$has_slot): ?>
                            <span class="small text-muted">Unavailable for new requests.</span>
                        <?php else: ?>
                            <details style="width: 100%;">
                                <summary class="btn btn-primary btn-sm">Request Mentorship</summary>
                                <form method="post" action="mentorship.php" style="margin-top: 12px;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="request_mentorship">
                                    <input type="hidden" name="mentor_id" value="<?= (int) $m['id'] ?>">

                                    <div class="form-group">
                                        <label>Topic</label>
                                        <input type="text" name="topic" class="form-control" required maxlength="200">
                                    </div>
                                    <div class="form-group">
                                        <label>Preferred Time Slot</label>
                                        <input type="text" name="preferred_slot" class="form-control" required maxlength="120">
                                    </div>
                                    <div class="form-group">
                                        <label>Message</label>
                                        <textarea name="message" class="form-control" required></textarea>
                                    </div>
                                    <button type="submit" class="btn btn-accent btn-sm">Send Request</button>
                                </form>
                            </details>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
        <div id="mentor-filter-empty" class="empty-state is-hidden" style="margin-top: 14px;">
            <strong>No mentors match your search.</strong>
        </div>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
