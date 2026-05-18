<?php
defined('MOODLE_INTERNAL') || die();

$THEME->name        = 'tempatbelajar';
$THEME->fullname    = 'Tempat Belajar';
$THEME->parents     = ['boost'];
$THEME->sheets      = ['main', 'extra', 'admin', 'course'];
$THEME->layouts     = [
    'login' => [
        'file'    => 'login.php',
        'regions' => [],
    ],
    'frontpage' => [
        'file'    => 'frontpage.php',
        'regions' => ['side-pre'],
        'defaultregion' => 'side-pre',
    ],
    'base' => [
        'file'    => 'columns2.php',
        'regions' => ['side-pre'],
        'defaultregion' => 'side-pre',
    ],
    'standard' => [
        'file'    => 'columns2.php',
        'regions' => ['side-pre'],
        'defaultregion' => 'side-pre',
    ],
    'course' => [
        'file'    => 'course.php',
        'regions' => ['side-pre'],
        'defaultregion' => 'side-pre',
    ],
    'coursecategory' => [
        'file'    => 'course.php',
        'regions' => ['side-pre'],
        'defaultregion' => 'side-pre',
    ],
    'incourse' => [
        'file'    => 'course.php',
        'regions' => ['side-pre'],
        'defaultregion' => 'side-pre',
    ],
    'admin' => [
        'file'    => 'admin.php',
        'regions' => [],
    ],
    'mydashboard' => [
        'file'    => 'frontpage.php',
        'regions' => ['side-pre'],
        'defaultregion' => 'side-pre',
    ],
    'mypublic' => [
        'file'    => 'mypublic.php',
        'regions' => ['side-pre'],
        'defaultregion' => 'side-pre',
    ],
    'report' => [
        'file'    => 'admin.php',
        'regions' => [],
    ],
    'popup' => [
        'file'    => 'columns2.php',
        'regions' => [],
    ],
    'embedded' => [
        'file'    => 'columns2.php',
        'regions' => [],
    ],
    'maintenance' => [
        'file'    => 'columns2.php',
        'regions' => [],
    ],
    'redirect' => [
        'file'    => 'columns2.php',
        'regions' => [],
    ],
];

$THEME->enable_dock          = false;
$THEME->scss                 = false;
$THEME->requiredblocks       = [];
$THEME->addblockposition     = BLOCK_ADDBLOCK_POSITION_FLATNAV;
$THEME->iconsystem           = \core\output\icon_system::FONTAWESOME;
$THEME->usefallback          = true;
$THEME->haseditswitch        = true;
$THEME->activityheaderconfig = ['notitle' => false];
