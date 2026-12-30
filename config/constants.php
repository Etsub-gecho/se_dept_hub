<?php
/**
 * Application Constants & Lists
 */

define('APP_NAME', 'WCU Software Engineering Nexus');
define('APP_SHORT_NAME', 'SE Nexus');

// Base folder (htdocs/) and upload folder
define('APP_ROOT', dirname(__DIR__));
define('UPLOAD_MATERIALS_DIR', APP_ROOT . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'materials');

// Max upload size: 5 MB
define('MAX_UPLOAD_BYTES', 5 * 1024 * 1024);

define('ALLOWED_UPLOAD_EXTENSIONS', [
    'pdf', 'doc', 'docx', 'ppt', 'pptx', 'txt', 'zip', 'png', 'jpg',
]);

define('ROLE_LABELS', [
    'student'       => 'Student',
    'senior_mentor' => 'Senior Mentor',
    'teacher'       => 'Teacher',
    'admin'         => 'Department Admin',
]);

define('MATERIAL_TYPE_LABELS', [
    'slides'     => 'Lecture Slides',
    'lab_manual' => 'Lab Manual',
    'past_exam'  => 'Past Exam',
    'notes'      => 'Study Notes',
    'reference'  => 'Reference',
]);

define('YEAR_LEVEL_LABELS', [
    1 => 'Year 1',
    2 => 'Year 2',
    3 => 'Year 3',
    4 => 'Year 4',
    5 => 'Year 5',
]);
