<?php
/**
 * Landing Page (index.php)
 *
 * Flow:
 * 1. If already logged in, go to dashboard.php.
 * 2. Otherwise show the department welcome banner and portal cards.
 */

require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

$page_title = 'Welcome';
require __DIR__ . '/includes/header.php';
?>

<section class="hero-card fade-in">
    <div class="hero-banner-wrap">
        <img src="assets/img/wcu-hero-banner.jpg"
             alt="<?= e(APP_NAME) ?> Banner"
             class="hero-banner-img">
    </div>

    <div class="hero-body">
        <div class="hero-crest">
            <img src="assets/img/wcu-crest.png" alt="Wachemo University Crest">
        </div>

        <h1 style="margin: 0 0 6px;"><?= e(APP_NAME) ?></h1>
        <p class="text-muted" style="margin: 0 0 16px;">
            Exclusive portal for Software Engineering students, senior mentors, teachers, and department admins.
            Access verified course materials, request mentorship, ask Q&amp;A questions, and build project teams.
        </p>

        <div class="row-actions">
            <a href="login.php" class="btn btn-primary">Sign In to Portal</a>
            <a href="register.php" class="btn btn-outline">Request Account</a>
        </div>
    </div>
</section>

<div class="grid-2 fade-in">
    <article class="card">
        <div class="card-header">
            <h2 class="card-title">Course Material Hub</h2>
            <span class="badge badge-official">Official Resources</span>
        </div>
        <p class="text-muted">
            Browse lecture slides, lab manuals, past exams, and notes organized by Year Level and Course.
            Teacher uploads are published immediately as Official; student notes are reviewed first.
        </p>
    </article>

    <article class="card">
        <div class="card-header">
            <h2 class="card-title">Faculty &amp; Senior Mentorship</h2>
            <span class="badge badge-role-senior_mentor">1-on-1 Guidance</span>
        </div>
        <p class="text-muted">
            Browse teachers and senior mentors, check office hours and remaining mentee capacity,
            submit session requests, and chat in private mentorship threads.
        </p>
    </article>

    <article class="card">
        <div class="card-header">
            <h2 class="card-title">Course Q&amp;A Forum</h2>
            <span class="badge badge-verified">Verified Answers</span>
        </div>
        <p class="text-muted">
            Ask course-specific questions, help classmates with answers, and look for answers marked
            Verified / Accepted by teachers, senior mentors, or question authors.
        </p>
    </article>

    <article class="card">
        <div class="card-header">
            <h2 class="card-title">Project &amp; Teammate Board</h2>
            <span class="badge badge-role-student">Team Finder &amp; Showcase</span>
        </div>
        <p class="text-muted">
            Recruit backend, frontend, UI, or QA teammates for semester projects and explore
            completed capstone projects showcased by seniors and teachers.
        </p>
    </article>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
