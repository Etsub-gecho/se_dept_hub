<?php
/**
 * File Upload Helper (Max 5 MB + Extension & MIME Type Check)
 */

require_once __DIR__ . '/../config/constants.php';

function handle_material_upload($file)
{
    if (empty($file) || !isset($file['error'])) {
        return ['ok' => false, 'error' => 'Please select a file to upload.'];
    }

    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
        return ['ok' => false, 'error' => 'File exceeds the 5 MB upload limit.'];
    }
    if ($file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'error' => 'Please choose a file to upload.'];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Upload failed. Please try again.'];
    }

    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > MAX_UPLOAD_BYTES) {
        return ['ok' => false, 'error' => 'File size must be between 1 byte and 5 MB.'];
    }

    $orig_name = basename((string) $file['name']);
    $ext       = strtolower(pathinfo($orig_name, PATHINFO_EXTENSION));

    if (!in_array($ext, ALLOWED_UPLOAD_EXTENSIONS, true)) {
        return ['ok' => false, 'error' => 'Unsupported file extension (.' . $ext . ').'];
    }

    // Check real file MIME type using finfo_file
    $tmp_path = $file['tmp_name'];
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime  = strtolower((string) finfo_file($finfo, $tmp_path));
        finfo_close($finfo);

        if ($mime !== '' && !is_allowed_mime_for_extension($ext, $mime)) {
            return ['ok' => false, 'error' => 'File contents do not match the .' . $ext . ' extension.'];
        }
    }

    if (!is_dir(UPLOAD_MATERIALS_DIR)) {
        mkdir(UPLOAD_MATERIALS_DIR, 0755, true);
    }

    // Clean filename and add unique prefix so files never overwrite each other
    $base_name   = pathinfo($orig_name, PATHINFO_FILENAME);
    $safe_base   = preg_replace('/[^a-zA-Z0-9_-]+/', '_', $base_name);
    $safe_base   = trim($safe_base, '_-') ?: 'material';
    $stored_name = uniqid('mat_') . '_' . substr($safe_base, 0, 60) . '.' . $ext;
    $destination = UPLOAD_MATERIALS_DIR . DIRECTORY_SEPARATOR . $stored_name;

    if (!move_uploaded_file($tmp_path, $destination)) {
        return ['ok' => false, 'error' => 'Could not save uploaded file.'];
    }

    return [
        'ok'                => true,
        'file_path'         => $stored_name,
        'original_filename' => $orig_name,
        'file_size_bytes'   => $size,
    ];
}

function is_allowed_mime_for_extension($ext, $mime)
{
    // Always block executable or script MIME types
    $blocked = ['php', 'html', 'javascript', 'x-executable', 'x-dosexec', 'x-sh'];
    foreach ($blocked as $bad) {
        if (strpos($mime, $bad) !== false) {
            return false;
        }
    }

    $allowed_map = [
        'pdf'  => ['application/pdf', 'application/x-pdf'],
        'doc'  => ['application/msword', 'application/cdfv2', 'application/vnd.ms-office', 'application/octet-stream'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/x-zip-compressed', 'application/octet-stream'],
        'ppt'  => ['application/vnd.ms-powerpoint', 'application/cdfv2', 'application/vnd.ms-office', 'application/octet-stream'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip', 'application/x-zip-compressed', 'application/octet-stream'],
        'zip'  => ['application/zip', 'application/x-zip-compressed', 'multipart/x-zip', 'application/octet-stream'],
        'png'  => ['image/png'],
        'jpg'  => ['image/jpeg', 'image/pjpeg'],
    ];

    if ($ext === 'txt') {
        return strpos($mime, 'text/') === 0 || $mime === 'inode/x-empty' || $mime === 'application/octet-stream';
    }

    return isset($allowed_map[$ext]) && in_array($mime, $allowed_map[$ext], true);
}
