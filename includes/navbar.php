<?php
/**
 * Shared Top Navigation Bar
 */

$nav_user     = current_user();
$current_page = basename($_SERVER['PHP_SELF'] ?? 'index.php');
?>
<header class="site-header">
    <div class="container nav-container">
        <a href="<?= $nav_user ? 'dashboard.php' : 'index.php' ?>" class="brand">
            <img src="assets/img/wcu-crest.png" alt="Wachemo University Crest" class="brand-crest">
            <span class="brand-text">
                <strong><?= e(APP_SHORT_NAME) ?></strong>
                <small>WCU Software Engineering</small>
            </span>
        </a>

        <button type="button" class="nav-toggle" data-nav-toggle aria-label="Toggle menu">
            <span></span>
            <span></span>
            <span></span>
        </button>

        <nav id="primary-nav" class="primary-nav">
            <?php if ($nav_user): ?>
                <ul class="nav-links">
                    <li><a href="dashboard.php" class="<?= $current_page === 'dashboard.php' ? 'active' : '' ?>">Dashboard</a></li>
                    <li><a href="materials.php" class="<?= $current_page === 'materials.php' ? 'active' : '' ?>">Materials</a></li>
                    <li><a href="mentorship.php" class="<?= ($current_page === 'mentorship.php' || $current_page === 'mentorship_chat.php') ? 'active' : '' ?>">Mentorship</a></li>
                    <li><a href="qa.php" class="<?= $current_page === 'qa.php' ? 'active' : '' ?>">Q&amp;A</a></li>
                    <li><a href="projects.php" class="<?= $current_page === 'projects.php' ? 'active' : '' ?>">Projects</a></li>
                    <?php if ($nav_user['role'] === 'admin'): ?>
                        <li><a href="admin.php" class="<?= $current_page === 'admin.php' ? 'active' : '' ?>">Admin</a></li>
                    <?php endif; ?>
                </ul>

                <div class="nav-user">
                    <a href="profile.php" class="user-chip">
                        <?= e($nav_user['full_name']) ?>
                        <span class="badge badge-role-<?= e($nav_user['role']) ?>"><?= e(role_label($nav_user['role'])) ?></span>
                    </a>
                    <form method="post" action="logout.php" class="inline-form">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-outline btn-sm">Logout</button>
                    </form>
                </div>
            <?php else: ?>
                <ul class="nav-links">
                    <li><a href="index.php" class="<?= $current_page === 'index.php' ? 'active' : '' ?>">Home</a></li>
                    <li><a href="login.php" class="<?= $current_page === 'login.php' ? 'active' : '' ?>">Login</a></li>
                    <li><a href="register.php" class="btn btn-primary btn-sm">Register</a></li>
                </ul>
            <?php endif; ?>
        </nav>
    </div>
</header>
