<?php
// mod_schemaforge/db/services.php
// Moodle 5.1: classname menggunakan fully-qualified namespace
defined('MOODLE_INTERNAL') || die();

$functions = [

    'mod_schemaforge_save_draft' => [
        // Moodle 5.1: pakai namespace penuh, bukan classpath lagi
        'classname'     => 'mod_schemaforge\external\save_draft',
        'methodname'    => 'execute',
        'description'   => 'Simpan draft skema ER diagram siswa',
        'type'          => 'write',
        'ajax'          => true,
        'loginrequired' => true,
        'services'      => [],
    ],

    'mod_schemaforge_submit' => [
        'classname'     => 'mod_schemaforge\external\submit',
        'methodname'    => 'execute',
        'description'   => 'Kumpulkan skema ER diagram final',
        'type'          => 'write',
        'ajax'          => true,
        'loginrequired' => true,
        'services'      => [],
    ],

];
