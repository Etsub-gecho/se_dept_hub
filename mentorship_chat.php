<?php
/**
 * Mentorship Thread Conversation (mentorship_chat.php)
 *
 * Flow:
 * 1. Require login and verify user is either the mentor or mentee on this request.
 * 2. Allow posting messages when status is 'accepted'; show archive read-only if 'completed'.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';

$user       = require_login();
$request_id = (int) ($_GET['id'] ?? 0);

if ($request_id <= 0) {
    set_flash('error', 'Invalid mentorship thread.');
    redirect('mentorship.php');
}

$pdo  = get_pdo();
$stmt = $pdo->prepare(
    'SELECT mr.*,
            mentee.full_name AS mentee_name,
            mentor.full_name AS mentor_name
     FROM mentorship_requests mr
     JOIN users mentee ON mentee.id = mr.mentee_id
     JOIN users mentor ON mentor.id = mr.mentor_id
     WHERE mr.id = ?
     LIMIT 1'
);
$stmt->execute([$request_id]);
$req = $stmt->fetch();

if (!$req) {
    set_flash('error', 'Mentorship request not found.');
    redirect('mentorship.php');
}

if ((int) $req['mentee_id'] !== (int) $user['id'] && (int) $req['mentor_id'] !== (int) $user['id']) {
    set_flash('error', 'Access denied to this mentorship thread.');
    redirect('mentorship.php');
}

if ($req['status'] !== 'accepted' && $req['status'] !== 'completed') {
    set_flash('warning', 'Chat opens only after the mentor accepts the request.');
    redirect('mentorship.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf('mentorship_chat.php?id=' . $request_id);

    if ($req['status'] !== 'accepted') {
        set_flash('warning', 'This mentorship is completed and read-only.');
        redirect('mentorship_chat.php?id=' . $request_id);
    }

    $message_text = trim($_POST['message_text'] ?? '');
    if ($message_text === '' || strlen($message_text) > 2000) {
        set_flash('error', 'Please enter a message (max 2000 characters).');
        redirect('mentorship_chat.php?id=' . $request_id);
    }

    $ins = $pdo->prepare('INSERT INTO mentorship_messages (request_id, sender_id, message_text) VALUES (?, ?, ?)');
    $ins->execute([$request_id, (int) $user['id'], $message_text]);

    redirect('mentorship_chat.php?id=' . $request_id);
}

$msg_stmt = $pdo->prepare(
    'SELECT mm.*, u.full_name AS sender_name, u.role AS sender_role
     FROM mentorship_messages mm
     JOIN users u ON u.id = mm.sender_id
     WHERE mm.request_id = ?
     ORDER BY mm.created_at ASC, mm.id ASC'
);
$msg_stmt->execute([$request_id]);
$messages = $msg_stmt->fetchAll();

$page_title = 'Mentorship Thread';
require __DIR__ . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1><?= e($req['topic']) ?></h1>
        <p>Mentor: <strong><?= e($req['mentor_name']) ?></strong> &middot; Mentee: <strong><?= e($req['mentee_name']) ?></strong></p>
    </div>
    <div class="row-actions">
        <span class="badge badge-<?= e($req['status']) ?>"><?= e(ucfirst($req['status'])) ?></span>
        <a href="mentorship.php" class="btn btn-outline btn-sm">&larr; Back to Mentorship</a>
    </div>
</div>

<div class="card fade-in">
    <div style="margin-bottom: 14px; padding-bottom: 12px; border-bottom: 1px solid var(--border);">
        <div class="small text-muted"><strong>Initial Request:</strong></div>
        <p style="margin: 4px 0 0;"><?= nl2br(e($req['message'])) ?></p>
        <?php if (!empty($req['mentor_reply'])): ?>
            <p class="small text-muted" style="margin: 6px 0 0;"><strong>Mentor Reply:</strong> <?= e($req['mentor_reply']) ?></p>
        <?php endif; ?>
    </div>

    <div class="chat-thread">
        <?php if (empty($messages)): ?>
            <div class="empty-state"><strong>No messages yet.</strong> Send the first message below.</div>
        <?php else: ?>
            <?php foreach ($messages as $msg):
                $is_self = ((int) $msg['sender_id'] === (int) $user['id']);
            ?>
                <div class="chat-bubble <?= $is_self ? 'chat-bubble-self' : '' ?>">
                    <div class="chat-meta">
                        <strong><?= e($is_self ? 'You' : $msg['sender_name']) ?></strong>
                        <span class="badge badge-role-<?= e($msg['sender_role']) ?>"><?= e(role_label($msg['sender_role'])) ?></span>
                        <span><?= e(format_date($msg['created_at'], true)) ?></span>
                    </div>
                    <div><?= nl2br(e($msg['message_text'])) ?></div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <?php if ($req['status'] === 'accepted'): ?>
        <form method="post" action="mentorship_chat.php?id=<?= (int) $request_id ?>">
            <?= csrf_field() ?>
            <div class="form-group">
                <label for="chat-message">Write a Message</label>
                <textarea id="chat-message" name="message_text" class="form-control" required maxlength="2000"></textarea>
            </div>
            <button type="submit" class="btn btn-primary">Send Message</button>
        </form>
    <?php else: ?>
        <div class="alert alert-info" style="margin-bottom: 0;">This mentorship is completed (read-only archive).</div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
