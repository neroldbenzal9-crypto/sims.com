<?php
// ============================================================
//  SETTINGS  -  edit this file before running the system
// ============================================================
return [
    // --- Database (XAMPP default shown; on web hosting use the values from your host's panel)
    'db' => [
        'host'    => 'sql209.infinityfree.com',
        'name'    => 'if0_43444329_sims_db',
        'user'    => 'if0_43444329',
        'pass'    => 'Neroldbenzal31',
        'charset' => 'utf8mb4',
    ],

    'app' => [
        'name'   => 'Student Information Management System',
        'school' => 'North Eastern Mindanao State University',
        'campus' => 'Cantilan Campus',
        // Choices shown in the Course dropdown. Edit freely.
        'courses' => ['BSIT', 'BSCS', 'BSED', 'BEED', 'BSBA', 'BSCrim', 'BSHM', 'BSAgri'],
        'year_levels' => [1, 2, 3, 4],
        'per_page' => 10,
        'departments' => [
    'DCS'  => ['name' => 'Department of Computer Studies',        'courses' => ['BSIT', 'BSCS','CPE']],
    'DOE'  => ['name' => 'Department of Education',               'courses' => ['BSED', 'BEED']],
    'DBA'  => ['name' => 'Department of Business Administration', 'courses' => ['BSBA', 'BSHM']],
    'DCRIM'=> ['name' => 'Department of Criminology',            'courses' => ['BSCrim']],
    'DAGRI'=> ['name' => 'Department of Agriculture',            'courses' => ['BSAgri']],
],
    ],

    // --- Registration
    'registration' => [
        'require_approval' => false,
    ],

    // --- Email (Gmail SMTP)
    'mail' => [
        'gmail_address' => 'yedaeludo67@gmail.com',
        'app_password'  => 'gphfohxrqxmmfyvn',
        'sender_name'   => 'NEMSU Registrar',
    ],
];