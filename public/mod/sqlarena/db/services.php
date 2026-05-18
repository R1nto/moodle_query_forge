<?php
// mod_sqlarena/db/services.php — Moodle 5.1
defined('MOODLE_INTERNAL') || die();

$functions = [
    'mod_sqlarena_run_query' => [
        'classname'     => 'mod_sqlarena\external\run_query',
        'methodname'    => 'execute',
        'description'   => 'Jalankan query SQL siswa di sandbox',
        'type'          => 'write',
        'ajax'          => true,
        'loginrequired' => true,
    ],
    'mod_sqlarena_get_leaderboard' => [
        'classname'     => 'mod_sqlarena\external\get_leaderboard',
        'methodname'    => 'execute',
        'description'   => 'Ambil data leaderboard real-time',
        'type'          => 'read',
        'ajax'          => true,
        'loginrequired' => true,
    ],
];
