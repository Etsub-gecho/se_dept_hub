<?php
/**
 * Project & Teammate Board (projects.php)
 *
 * Flow:
 * 1. Require login.
 * 2. Handle POST: create team_finder or showcase post, toggle open/closed status, or delete post.
 * 3. Load posts for the active tab (?tab=team_finder or ?tab=showcase) and render HTML.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';

$user = require_login();
$pdo  = get_pdo();

$tab               = (($_GET['tab'] ?? 'team_finder') === 'showcase') ? 'showcase' : 'team_finder';
$can_post_showcase = in_array($user['role'], ['senior_mentor', 'teacher', 'admin'], true);

$courses = $pdo->query('SELECT id, course_code, title, year_level FROM courses ORDER BY year_level ASC, course_code ASC')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action       = $_POST['action'] ?? '';
    $return_tab   = (($_POST['return_tab'] ?? 'team_finder') === 'showcase') ? 'showcase' : 'team_finder';
    $redirect_url = 'projects.php?tab=' . $return_tab;
    require_csrf($redirect_url);

    if ($action === 'create_post') {
        $post_type    = (($_POST['post_type'] ?? 'team_finder') === 'showcase') ? 'showcase' : 'team_finder';
        $title        = trim($_POST['title'] ?? '');
        $course_id    = (int) ($_POST['course_id'] ?? 0);
        $summary      = trim($_POST['summary'] ?? '');
        $tech_stack   = trim($_POST['tech_stack'] ?? '');
        $roles_needed = trim($_POST['roles_needed'] ?? '');
        $repo_raw     = trim($_POST['repo_url'] ?? '');

        if ($post_type === 'showcase' && !$can_post_showcase) {
            set_flash('error', 'Only senior mentors, teachers, and admins can post to Showcase.');
            redirect('projects.php?tab=showcase');
        }
        if ($title === '' || $summary === '' || $tech_stack === '') {
            set_flash('error', 'Please fill in title, summary, and tech stack.');
            redirect('projects.php?tab=' . $post_type);
        }
        if ($post_type === 'team_finder' && $roles_needed === '') {
            set_flash('error', 'Please list the teammate roles you need.');
            redirect('projects.php?tab=team_finder');
        }

        $repo_url = null;
        if ($repo_raw !== '') {
            $repo_url = safe_external_url($repo_raw);
            if ($repo_url === null) {
                set_flash('error', 'Link must be a valid http:// or https:// URL.');
                redirect('projects.php?tab=' . $post_type);
            }
        }

        $status = ($post_type === 'showcase' && $user['role'] === 'teacher') ? 'featured' : 'open';

        $ins = $pdo->prepare(
            'INSERT INTO project_posts (author_id, course_id, title, summary, tech_stack, post_type, roles_needed, repo_url, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $ins->execute([
            (int) $user['id'],
            $course_id > 0 ? $course_id : null,
            $title,
            $summary,
            $tech_stack,
            $post_type,
            $post_type === 'team_finder' ? $roles_needed : null,
            $repo_url,
            $status,
        ]);

        set_flash('success', 'Project post published!');
        redirect('projects.php?tab=' . $post_type);
    }

    if ($action === 'toggle_status') {
        $post_id = (int) ($_POST['post_id'] ?? 0);
        $p_stmt  = $pdo->prepare('SELECT id, author_id, status FROM project_posts WHERE id = ? LIMIT 1');
        $p_stmt->execute([$post_id]);
        $post = $p_stmt->fetch();

        if ($post && ($user['role'] === 'admin' || (int) $post['author_id'] === (int) $user['id'])) {
            $new_status = $post['status'] === 'open' ? 'closed' : 'open';
            $pdo->prepare('UPDATE project_posts SET status = ? WHERE id = ?')->execute([$new_status, $post_id]);
            set_flash('success', 'Status changed to ' . $new_status . '.');
        }
        redirect($redirect_url);
    }

    if ($action === 'delete_post') {
        $post_id = (int) ($_POST['post_id'] ?? 0);
        $p_stmt  = $pdo->prepare('SELECT id, author_id FROM project_posts WHERE id = ? LIMIT 1');
        $p_stmt->execute([$post_id]);
        $post = $p_stmt->fetch();

        if ($post && ($user['role'] === 'admin' || (int) $post['author_id'] === (int) $user['id'])) {
            $pdo->prepare('DELETE FROM project_posts WHERE id = ?')->execute([$post_id]);
            set_flash('success', 'Post deleted.');
        }
        redirect($redirect_url);
    }
}

$stmt = $pdo->prepare(
    "SELECT pp.*, u.full_name AS author_name, u.email AS author_email, u.role AS author_role, u.year_level AS author_year,
            c.course_code
     FROM project_posts pp
     JOIN users u ON u.id = pp.author_id
     LEFT JOIN courses c ON c.id = pp.course_id
     WHERE pp.post_type = ?
     ORDER BY (pp.status = 'featured') DESC, (pp.status = 'open') DESC, pp.created_at DESC"
);
$stmt->execute([$tab]);
$posts = $stmt->fetchAll();

$page_title = 'Project Board';
require __DIR__ . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Project &amp; Teammate Board</h1>
        <p>Find project teammates or browse completed senior and faculty showcases.</p>
    </div>
</div>

<div class="tabs">
    <a href="projects.php?tab=team_finder" class="tab-link <?= $tab === 'team_finder' ? 'active' : '' ?>">Team Finder</a>
    <a href="projects.php?tab=showcase" class="tab-link <?= $tab === 'showcase' ? 'active' : '' ?>">Capstone &amp; Project Showcase</a>
</div>

<div class="split-layout">
    <section class="stack">
        <div class="filter-bar">
            <label for="project-live-search">Search Projects</label>
            <input type="text" id="project-live-search" class="form-control"
                   placeholder="Filter by title, tech stack, roles, or author..."
                   data-live-filter="#projects-list" data-empty-notice="#projects-filter-empty">
        </div>

        <?php if (empty($posts)): ?>
            <div class="empty-state"><strong>No posts in this tab yet.</strong></div>
        <?php else: ?>
            <div id="projects-list" class="stack">
                <?php foreach ($posts as $p):
                    $can_manage = ($user['role'] === 'admin') || ((int) $p['author_id'] === (int) $user['id']);
                    $safe_url   = safe_external_url($p['repo_url']);
                    $filter_str = $p['title'] . ' ' . $p['tech_stack'] . ' ' . ($p['roles_needed'] ?? '') . ' ' . $p['author_name'];
                ?>
                    <article class="card" data-filter-item data-filter-text="<?= e($filter_str) ?>">
                        <div class="card-header">
                            <div>
                                <div class="row-actions" style="margin-bottom: 4px;">
                                    <?php if (!empty($p['course_code'])): ?>
                                        <span class="badge badge-type mono"><?= e($p['course_code']) ?></span>
                                    <?php endif; ?>
                                    <span class="badge badge-<?= e($p['status']) ?>"><?= e(ucfirst($p['status'])) ?></span>
                                </div>
                                <h2 class="card-title"><?= e($p['title']) ?></h2>
                                <div class="card-meta">
                                    By <strong><?= e($p['author_name']) ?></strong>
                                    <span class="badge badge-role-<?= e($p['author_role']) ?>"><?= e(role_label($p['author_role'])) ?></span>
                                    <?= $p['author_year'] ? ' · Year ' . (int) $p['author_year'] : '' ?>
                                    &middot; <?= e(format_date($p['created_at'])) ?>
                                </div>
                            </div>
                        </div>

                        <p><?= nl2br(e($p['summary'])) ?></p>

                        <?php if ($tab === 'team_finder' && !empty($p['roles_needed'])): ?>
                            <p class="small"><strong>Roles Needed:</strong> <?= e($p['roles_needed']) ?></p>
                        <?php endif; ?>

                        <div class="tag-list">
                            <?php foreach (explode(',', $p['tech_stack']) as $tech): ?>
                                <?php if (trim($tech) !== ''): ?>
                                    <span class="tag"><?= e(trim($tech)) ?></span>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>

                        <div class="card-footer">
                            <div class="row-actions">
                                <?php if ($tab === 'team_finder'): ?>
                                    <span class="small text-muted">Contact: <a href="mailto:<?= e($p['author_email']) ?>"><?= e($p['author_email']) ?></a></span>
                                <?php endif; ?>
                                <?php if ($safe_url): ?>
                                    <a href="<?= e($safe_url) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-accent btn-sm">GitHub / Demo</a>
                                <?php endif; ?>
                            </div>

                            <?php if ($can_manage): ?>
                                <div class="row-actions">
                                    <?php if ($tab === 'team_finder'): ?>
                                        <form method="post" action="projects.php?tab=<?= e($tab) ?>" class="inline-form">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="toggle_status">
                                            <input type="hidden" name="return_tab" value="<?= e($tab) ?>">
                                            <input type="hidden" name="post_id" value="<?= (int) $p['id'] ?>">
                                            <button type="submit" class="btn btn-outline btn-sm"><?= $p['status'] === 'open' ? 'Mark Closed' : 'Reopen' ?></button>
                                        </form>
                                    <?php endif; ?>
                                    <form method="post" action="projects.php?tab=<?= e($tab) ?>" class="inline-form" data-confirm="Delete this post?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_post">
                                        <input type="hidden" name="return_tab" value="<?= e($tab) ?>">
                                        <input type="hidden" name="post_id" value="<?= (int) $p['id'] ?>">
                                        <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                    </form>
                                </div>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
            <div id="projects-filter-empty" class="empty-state is-hidden" style="margin-top: 14px;">
                <strong>No project posts match your search.</strong>
            </div>
        <?php endif; ?>
    </section>

    <aside class="card">
        <div class="card-header">
            <h2 class="card-title"><?= $tab === 'team_finder' ? 'Post Team Idea' : 'Publish Showcase' ?></h2>
        </div>

        <?php if ($tab === 'showcase' && !$can_post_showcase): ?>
            <p class="text-muted small">Showcase posts are for Senior Mentors and Teachers.</p>
            <a href="projects.php?tab=team_finder" class="btn btn-primary btn-block">Post in Team Finder</a>
        <?php else: ?>
            <form method="post" action="projects.php?tab=<?= e($tab) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_post">
                <input type="hidden" name="return_tab" value="<?= e($tab) ?>">
                <input type="hidden" name="post_type" value="<?= e($tab) ?>">

                <div class="form-group">
                    <label for="proj-title">Project Title</label>
                    <input type="text" id="proj-title" name="title" class="form-control" required maxlength="200">
                </div>

                <div class="form-group">
                    <label for="proj-course">Course (Optional)</label>
                    <select id="proj-course" name="course_id" class="form-control">
                        <option value="">-- General --</option>
                        <?php foreach ($courses as $c): ?>
                            <option value="<?= (int) $c['id'] ?>">Y<?= (int) $c['year_level'] ?> · <?= e($c['course_code']) ?> — <?= e($c['title']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="proj-summary">Summary</label>
                    <textarea id="proj-summary" name="summary" class="form-control" required></textarea>
                </div>

                <div class="form-group">
                    <label for="proj-stack">Tech Stack (comma-separated)</label>
                    <input type="text" id="proj-stack" name="tech_stack" class="form-control" required maxlength="255">
                </div>

                <?php if ($tab === 'team_finder'): ?>
                    <div class="form-group">
                        <label for="proj-roles">Roles Needed</label>
                        <input type="text" id="proj-roles" name="roles_needed" class="form-control" required maxlength="255">
                    </div>
                <?php endif; ?>

                <div class="form-group">
                    <label for="proj-repo">GitHub / Demo URL (Optional)</label>
                    <input type="url" id="proj-repo" name="repo_url" class="form-control" maxlength="255" placeholder="https://github.com/...">
                </div>

                <button type="submit" class="btn btn-primary btn-block">Publish</button>
            </form>
        <?php endif; ?>
    </aside>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
