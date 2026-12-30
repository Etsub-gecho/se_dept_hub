<?php
/**
 * Safe Course Material Download Endpoint (download.php)
 *
 * Flow:
 * 1. Require login.
 * 2. Load material row and check user has permission to download.
 * 3. Verify file exists inside uploads/materials/, add +1 to download_count, and stream file.
 */

require_once __DIR__ . '/includes/auth.php';

$user = require_login();
$id   = (int) ($_GET['id'] ?? 0);

if ($id <= 0) {
    set_flash('error', 'Invalid material link.');
    redirect('materials.php');
}

$pdo  = get_pdo();
$stmt = $pdo->prepare('SELECT * FROM materials WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$material = $stmt->fetch();

if (!$material) {
    set_flash('error', 'Material not found.');
    redirect('materials.php');
}

$is_reviewer = ($user['role'] === 'admin' || $user['role'] === 'teacher');
$is_uploader = ((int) $material['uploaded_by'] === (int) $user['id']);

if ($material['status'] !== 'approved' && !$is_reviewer && !$is_uploader) {
    set_flash('error', 'This material is pending approval and cannot be downloaded yet.');
    redirect('materials.php');
}

$stored_name = basename($material['file_path']);
$full_path   = UPLOAD_MATERIALS_DIR . DIRECTORY_SEPARATOR . $stored_name;

if (!is_file($full_path)) {
    set_flash('error', 'File missing on server.');
    redirect('materials.php');
}

if ($material['status'] === 'approved') {
    $pdo->prepare('UPDATE materials SET download_count = download_count + 1 WHERE id = ?')->execute([$id]);
}

$download_name = str_replace('"', '', basename($material['original_filename'])) ?: $stored_name;

header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . $download_name . '"');
header('Content-Length: ' . filesize($full_path));
header('X-Content-Type-Options: nosniff');

readfile($full_path);
exit;
