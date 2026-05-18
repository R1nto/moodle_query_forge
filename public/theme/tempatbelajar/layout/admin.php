<?php
defined('MOODLE_INTERNAL') || die();
global $USER, $CFG, $DB;

$bodyattributes = $OUTPUT->body_attributes();
$tb_is_admin    = true;

// ── Detect current tab ────────────────────────────────────
$currenturl = $PAGE->url->out();
$currenttab = 'general';

// Map: tab => array of URL substrings that belong to that tab.
// Order matters — more specific patterns first within each tab.
// The tab that matches first wins (break 2).
$_tabpatterns = [

    'users' => [
        '/admin/user',           // /admin/user.php, /admin/user/
        '/admin/roles',
        '/user/editadvanced',
        '/user/profile/index',
        '/cohort/',
        '/admin/tool/uploaduser',
        'category=accounts',
        'category=roles',
        'category=privacy',
        'section=usermanagement',
        'section=userdefaultpreferences',
        'section=userpolicies',
        'section=privacysettings',
        'section=policysettings',
        '/admin/tool/dataprivacy',
        '/admin/tool/cohortroles',
        '/admin/tool/unsuproles',
        '/admin/tool/capability',
    ],

    'courses' => [
        '/course/management',
        '/course/editcategory',
        '/course/edit.php',
        '/course/pending',
        '/course/recommendations',
        '/course/defaultcompletion',
        '/course/customfield',
        '/group/customfield',
        '/group/grouping_customfield',
        '/backup/restorefile',
        '/admin/tool/uploadcourse',
        'category=course',
        'category=groups',
        'category=backups',
        'category=activitychooser',
        'category=coursedefaultsettings',
        'section=coursesettings',
        'section=downloadcoursecontent',
        'section=courserequest',
        'section=backupgeneralsettings',
        'section=importgeneralsettings',
        'section=automated',
        'section=restoregeneralsettings',
        'section=asyncgeneralsettings',
        'section=activitychoosersettings',
    ],

    'grades' => [
        '/grade/edit/scale',
        '/grade/edit/letter',
        '/grade/penalty',
        'category=grade',
        'category=gradereports',
        'category=gradepenalty',
        'section=gradessettings',
        'section=gradecategorysettings',
        'section=gradeitemsettings',
        'section=gradereport',
        'section=supportedplugins',
    ],

    'plugins' => [
        '/admin/plugins',
        '/admin/modules',
        '/admin/blocks',
        '/admin/filters',
        '/admin/qtypes',
        '/admin/repository',
        '/admin/localplugins',
        '/admin/tool/installaddon',
        '/admin/tasklogs',           // log store — plugins
        '/cache/admin',
        '/cache/testperformance',
        '/cache/usage',
        '/sms/sms_gateways',
        '/admin/searchareas',
        'marketplace.moodle.com',
        'category=modsettings',
        'category=blocksettings',
        'category=authsettings',
        'category=enrolments',
        'category=filtersettings',
        'category=qtypesettings',
        'category=repositorysettings',
        'category=editorsettings',
        'category=mediaplayers',
        'category=paymentgateways',
        'category=searchplugins',
        'category=sms',
        'category=localplugins',
        'category=logging',
        'category=antivirussettings',
        'category=availabilitysettings',
        'category=formatsettings',
        'category=tools',
        'category=cache',
        'section=plugin',
        'section=manageauths',
        'section=authsettingemail',
        'section=authsettingmanual',
        'section=manageenrols',
        'section=enrolsettings',
        'section=manageformats',
        'section=manageeditors',
        'section=editorsettings',
        'section=managemediaplayers',
        'section=mediasettings',
        'section=manageglobalsearch',
        'section=managepaymentgateways',
        'section=paymentgateway',
        'section=manageantiviruses',
        'section=managemfa',
        'section=managelogging',
        'section=logsettings',
        'section=manageblocks',
        'section=blocksetting',
        'section=modsetting',
        'section=managemodulescommon',
        'section=toolsmanagement',
        'section=tool_recyclebin',
        'section=managerepos',
        'section=manage',
    ],

    'appearance' => [
        '/admin/themeselector',
        '/admin/tool/usertours',
        '/my/indexsys',
        '/user/profilesys',
        '/tag/manage',
        'category=appear',
        'section=logos',
        'section=coursecolors',
        'section=calendar',
        'section=blog',
        'section=navigation',
        'section=htmlsettings',
        'section=documentation',
        'section=coursecontact',
        'section=ajax',
        'section=additionalhtml',
        'section=templates',
        'section=themesettings',
        'section=frontpage',        // site home is appearance area
        'section=frontpagesettings',
    ],

    'server' => [
        '/admin/environment',
        '/admin/phpinfo',
        '/admin/tool/filetypes',
        '/admin/tool/oauth2',
        '/admin/tool/messageinbound',
        '/admin/webservice/documentation',
        '/admin/webservice/tokens',
        '/admin/tool/task/scheduledtasks',
        '/admin/tool/task/adhoctasks',
        '/admin/tool/task/runningtasks',
        '/admin/tasklogs',
        'category=server',
        'category=taskconfig',
        'category=email',
        'category=webservicesettings',
        'category=webservice',
        'category=file_redactor',
        'section=systempaths',
        'section=supportcontact',
        'section=sessionhandling',
        'section=http',
        'section=maintenancemode',
        'section=cleanup',
        'section=performance',
        'section=updatenotifications',
        'section=exifremover',
        'section=taskprocessing',
        'section=tasklogging',
        'section=outgoingmailconfig',
        'section=messageinbound',
        'section=webservices',
        'section=externalservices',
        'section=webserviceprotocols',
        'section=webservicesoverview',
        'section=messagesettingairnotifier',
    ],

    'reports' => [
        '/report/',
        '/comment/index',
        '/ai/policy_acceptance',
        '/ai/usage_report',
        '/reportbuilder/',
        '/admin/tool/brickfield',
        '/admin/tool/monitor',
        '/admin/tool/spamcleaner',
        '/admin/tool/mfa/factor_report',
        'category=report',
        'category=aireport',
        'category=reportbuilder',
        'category=toolmfareports',
        'section=reportbuilder',
    ],

    'development' => [
        '/admin/purgecaches',
        '/admin/thirdpartylibs',
        '/admin/hooks',
        '/admin/swaggerui',
        '/admin/webservice/testclient',
        '/admin/tool/behat',
        '/admin/tool/generator',
        '/admin/tool/phpunit',
        '/admin/tool/templatelibrary',
        '/admin/tool/xmldb',
        '/admin/tool/dbtransfer',
        'category=experimental',
        'section=debugging',
        'section=experimentalsettings',
    ],
];

foreach ($_tabpatterns as $_tab => $_patterns) {
    foreach ($_patterns as $_p) {
        if (strpos($currenturl, $_p) !== false) {
            $currenttab = $_tab;
            break 2;
        }
    }
}

// ── Tab definitions ───────────────────────────────────────
$admintabs = [
    'general'     => ['label'=>'General',     'url'=>'/admin/index.php',                           'color'=>'#5C7CFA'],
    'users'       => ['label'=>'Users',       'url'=>'/admin/user.php',                            'color'=>'#FF6B6B'],
    'courses'     => ['label'=>'Courses',     'url'=>'/course/management.php',                     'color'=>'#4ECDC4'],
    'grades'      => ['label'=>'Grades',      'url'=>'/admin/settings.php?section=gradessettings', 'color'=>'#6BCB77'],
    'plugins'     => ['label'=>'Plugins',     'url'=>'/admin/plugins.php',                         'color'=>'#FF9F43'],
    'appearance'  => ['label'=>'Appearance',  'url'=>'/admin/settings.php?section=logos',          'color'=>'#A78BFA'],
    'server'      => ['label'=>'Server',      'url'=>'/admin/settings.php?section=systempaths',    'color'=>'#F368E0'],
    'reports'     => ['label'=>'Reports',     'url'=>'/comment/index.php',                         'color'=>'#378ADD'],
    'development' => ['label'=>'Development', 'url'=>'/admin/settings.php?section=debugging',      'color'=>'#FF6B6B'],
];

// ── Full menu data (categories + links) ──────────────────
// Format: ['type'=>'cat|link', 'label'=>'...', 'url'=>'...']
$tabmenus = [

// ════════════════════════════════════════════════════════
'general' => [
    ['type'=>'link','label'=>'Notifications',           'url'=>'/admin/index.php'],
    ['type'=>'link','label'=>'Registration',            'url'=>'/admin/registration/index.php'],
    ['type'=>'link','label'=>'Feedback settings',       'url'=>'/admin/settings.php?section=userfeedback'],
    ['type'=>'link','label'=>'Advanced features',       'url'=>'/admin/settings.php?section=optionalsubsystems'],
    ['type'=>'link','label'=>'Site admin presets',      'url'=>'/admin/tool/admin_presets/index.php'],
    ['type'=>'cat', 'label'=>'AI',                      'url'=>'/admin/category.php?category=ai'],
    ['type'=>'link','label'=>'AI providers',            'url'=>'/admin/settings.php?section=aiprovider'],
    ['type'=>'link','label'=>'AI placements',           'url'=>'/admin/settings.php?section=aiplacement'],
    ['type'=>'cat', 'label'=>'Competencies',            'url'=>'/admin/category.php?category=competencies'],
    ['type'=>'link','label'=>'Competencies settings',   'url'=>'/admin/settings.php?section=competencysettings'],
    ['type'=>'link','label'=>'Migrate frameworks',      'url'=>'/admin/tool/lpmigrate/frameworks.php'],
    ['type'=>'link','label'=>'Import competency framework','url'=>'/admin/tool/lpimportcsv/index.php'],
    ['type'=>'link','label'=>'Export competency framework','url'=>'/admin/tool/lpimportcsv/export.php'],
    ['type'=>'link','label'=>'Competency frameworks',   'url'=>'/admin/tool/lp/competencyframeworks.php?pagecontextid=1'],
    ['type'=>'link','label'=>'Learning plan templates', 'url'=>'/admin/tool/lp/learningplans.php?pagecontextid=1'],
    ['type'=>'cat', 'label'=>'Badges',                  'url'=>'/admin/category.php?category=badges'],
    ['type'=>'link','label'=>'Badges settings',         'url'=>'/admin/settings.php?section=badgesettings'],
    ['type'=>'link','label'=>'Manage badges',           'url'=>'/badges/index.php?type=1'],
    ['type'=>'link','label'=>'Add a new badge',         'url'=>'/badges/edit.php?action=new'],
    ['type'=>'link','label'=>'Manage backpacks',        'url'=>'/badges/backpacks.php'],
    ['type'=>'cat', 'label'=>'H5P',                     'url'=>'/admin/category.php?category=h5p'],
    ['type'=>'link','label'=>'H5P overview',            'url'=>'/h5p/overview.php'],
    ['type'=>'link','label'=>'Manage H5P content types','url'=>'/h5p/libraries.php'],
    ['type'=>'link','label'=>'H5P settings',            'url'=>'/admin/settings.php?section=h5psettings'],
    ['type'=>'cat', 'label'=>'Licence',                 'url'=>'/admin/category.php?category=license'],
    ['type'=>'link','label'=>'Licence settings',        'url'=>'/admin/settings.php?section=licensesettings'],
    ['type'=>'link','label'=>'Licence manager',         'url'=>'/admin/tool/licensemanager/index.php'],
    ['type'=>'cat', 'label'=>'Location',                'url'=>'/admin/category.php?category=location'],
    ['type'=>'link','label'=>'Location settings',       'url'=>'/admin/settings.php?section=locationsettings'],
    ['type'=>'cat', 'label'=>'Language',                'url'=>'/admin/category.php?category=language'],
    ['type'=>'link','label'=>'Language settings',       'url'=>'/admin/settings.php?section=langsettings'],
    ['type'=>'link','label'=>'Language customisation',  'url'=>'/admin/tool/customlang/index.php'],
    ['type'=>'link','label'=>'Language packs',          'url'=>'/admin/tool/langimport/index.php'],
    ['type'=>'cat', 'label'=>'Messaging',               'url'=>'/admin/category.php?category=messaging'],
    ['type'=>'link','label'=>'Messaging settings',      'url'=>'/admin/settings.php?section=messages'],
    ['type'=>'link','label'=>'Notification settings',   'url'=>'/admin/message.php'],
    ['type'=>'link','label'=>'Mobile',                  'url'=>'/admin/settings.php?section=messagesettingairnotifier'],
    ['type'=>'cat', 'label'=>'Payments',                'url'=>'/admin/category.php?category=payment'],
    ['type'=>'link','label'=>'Payment accounts',        'url'=>'/payment/accounts.php'],
    ['type'=>'cat', 'label'=>'Security',                'url'=>'/admin/category.php?category=security'],
    ['type'=>'link','label'=>'IP blocker',              'url'=>'/admin/settings.php?section=ipblocker'],
    ['type'=>'link','label'=>'Site security settings',  'url'=>'/admin/settings.php?section=sitepolicies'],
    ['type'=>'link','label'=>'HTTP security',           'url'=>'/admin/settings.php?section=httpsecurity'],
    ['type'=>'link','label'=>'Notifications',           'url'=>'/admin/settings.php?section=notifications'],
    ['type'=>'cat', 'label'=>'Site home',               'url'=>'/admin/category.php?category=frontpage'],
    ['type'=>'link','label'=>'Site home settings',      'url'=>'/admin/settings.php?section=frontpagesettings'],
    ['type'=>'cat', 'label'=>'Custom fields',           'url'=>'/admin/category.php?category=customfield'],
    ['type'=>'link','label'=>'Shared custom fields',    'url'=>'/customfield/customfield.php'],
    ['type'=>'cat', 'label'=>'MoodleNet',               'url'=>'/admin/category.php?category=moodlenet'],
    ['type'=>'link','label'=>'MoodleNet inbound settings','url'=>'/admin/settings.php?section=tool_moodlenet'],
],

// ════════════════════════════════════════════════════════
'users' => [
    ['type'=>'cat', 'label'=>'Accounts',                'url'=>'/admin/category.php?category=accounts'],
    ['type'=>'link','label'=>'Browse list of users',    'url'=>'/admin/user.php'],
    ['type'=>'link','label'=>'Bulk user actions',       'url'=>'/admin/user/user_bulk.php'],
    ['type'=>'link','label'=>'Add a new user',          'url'=>'/user/editadvanced.php?id=-1'],
    ['type'=>'link','label'=>'User management',         'url'=>'/admin/settings.php?section=usermanagement'],
    ['type'=>'link','label'=>'User default preferences','url'=>'/admin/settings.php?section=userdefaultpreferences'],
    ['type'=>'link','label'=>'User profile fields',     'url'=>'/user/profile/index.php'],
    ['type'=>'link','label'=>'Cohorts',                 'url'=>'/cohort/index.php'],
    ['type'=>'link','label'=>'Cohort custom fields',    'url'=>'/cohort/customfield.php'],
    ['type'=>'link','label'=>'Upload users',            'url'=>'/admin/tool/uploaduser/index.php'],
    ['type'=>'link','label'=>'Upload user pictures',    'url'=>'/admin/tool/uploaduser/picture.php'],
    ['type'=>'cat', 'label'=>'Permissions',             'url'=>'/admin/category.php?category=roles'],
    ['type'=>'link','label'=>'User policies',           'url'=>'/admin/settings.php?section=userpolicies'],
    ['type'=>'link','label'=>'Site administrators',     'url'=>'/admin/roles/admins.php'],
    ['type'=>'link','label'=>'Define roles',            'url'=>'/admin/roles/manage.php'],
    ['type'=>'link','label'=>'Assign system roles',     'url'=>'/admin/roles/assign.php?contextid=1'],
    ['type'=>'link','label'=>'Check system permissions','url'=>'/admin/roles/check.php?contextid=1'],
    ['type'=>'link','label'=>'Capability overview',     'url'=>'/admin/tool/capability/index.php'],
    ['type'=>'link','label'=>'Assign user roles to cohort','url'=>'/admin/tool/cohortroles/index.php'],
    ['type'=>'link','label'=>'Unsupported role assignments','url'=>'/admin/tool/unsuproles/index.php'],
    ['type'=>'cat', 'label'=>'Privacy and policies',   'url'=>'/admin/category.php?category=privacy'],
    ['type'=>'link','label'=>'Privacy settings',        'url'=>'/admin/settings.php?section=privacysettings'],
    ['type'=>'link','label'=>'Policy settings',         'url'=>'/admin/settings.php?section=policysettings'],
    ['type'=>'link','label'=>'Data requests',           'url'=>'/admin/tool/dataprivacy/datarequests.php'],
    ['type'=>'link','label'=>'Data registry',           'url'=>'/admin/tool/dataprivacy/dataregistry.php'],
    ['type'=>'link','label'=>'Data deletion',           'url'=>'/admin/tool/dataprivacy/datadeletion.php'],
    ['type'=>'link','label'=>'Plugin privacy registry', 'url'=>'/admin/tool/dataprivacy/pluginregistry.php'],
],

// ════════════════════════════════════════════════════════
'courses' => [
    ['type'=>'link','label'=>'Manage courses and categories','url'=>'/course/management.php'],
    ['type'=>'link','label'=>'Add a category',          'url'=>'/course/editcategory.php?parent=0'],
    ['type'=>'link','label'=>'Add a new course',        'url'=>'/course/edit.php?category=0'],
    ['type'=>'link','label'=>'Restore course',          'url'=>'/backup/restorefile.php?contextid=1'],
    ['type'=>'link','label'=>'Download course content', 'url'=>'/admin/settings.php?section=downloadcoursecontent'],
    ['type'=>'link','label'=>'Course request',          'url'=>'/admin/settings.php?section=courserequest'],
    ['type'=>'link','label'=>'Pending requests',        'url'=>'/course/pending.php'],
    ['type'=>'link','label'=>'Upload courses',          'url'=>'/admin/tool/uploadcourse/index.php'],
    ['type'=>'cat', 'label'=>'Default settings',        'url'=>'/admin/category.php?category=coursedefaultsettings'],
    ['type'=>'link','label'=>'Course default settings', 'url'=>'/admin/settings.php?section=coursesettings'],
    ['type'=>'link','label'=>'Default activity completion','url'=>'/course/defaultcompletion.php?id=1'],
    ['type'=>'link','label'=>'Course custom fields',    'url'=>'/course/customfield.php'],
    ['type'=>'cat', 'label'=>'Groups',                  'url'=>'/admin/category.php?category=groups'],
    ['type'=>'link','label'=>'Group custom fields',     'url'=>'/group/customfield.php'],
    ['type'=>'link','label'=>'Grouping custom fields',  'url'=>'/group/grouping_customfield.php'],
    ['type'=>'cat', 'label'=>'Activity chooser',        'url'=>'/admin/category.php?category=activitychooser'],
    ['type'=>'link','label'=>'Activity chooser settings','url'=>'/admin/settings.php?section=activitychoosersettings'],
    ['type'=>'link','label'=>'Recommended activities',  'url'=>'/course/recommendations.php'],
    ['type'=>'cat', 'label'=>'Backups',                 'url'=>'/admin/category.php?category=backups'],
    ['type'=>'link','label'=>'General backup defaults', 'url'=>'/admin/settings.php?section=backupgeneralsettings'],
    ['type'=>'link','label'=>'General import defaults', 'url'=>'/admin/settings.php?section=importgeneralsettings'],
    ['type'=>'link','label'=>'Automated backup setup',  'url'=>'/admin/settings.php?section=automated'],
    ['type'=>'link','label'=>'General restore defaults','url'=>'/admin/settings.php?section=restoregeneralsettings'],
    ['type'=>'link','label'=>'Asynchronous backup/restore','url'=>'/admin/settings.php?section=asyncgeneralsettings'],
],

// ════════════════════════════════════════════════════════
'grades' => [
    ['type'=>'link','label'=>'General settings',        'url'=>'/admin/settings.php?section=gradessettings'],
    ['type'=>'link','label'=>'Grade category settings', 'url'=>'/admin/settings.php?section=gradecategorysettings'],
    ['type'=>'link','label'=>'Grade item settings',     'url'=>'/admin/settings.php?section=gradeitemsettings'],
    ['type'=>'link','label'=>'Scales',                  'url'=>'/grade/edit/scale/index.php'],
    ['type'=>'link','label'=>'Letters',                 'url'=>'/grade/edit/letter/index.php'],
    ['type'=>'cat', 'label'=>'Report settings',         'url'=>'/admin/category.php?category=gradereports'],
    ['type'=>'link','label'=>'Grader report',           'url'=>'/admin/settings.php?section=gradereportgrader'],
    ['type'=>'link','label'=>'Grade history',           'url'=>'/admin/settings.php?section=gradereporthistory'],
    ['type'=>'link','label'=>'Overview report',         'url'=>'/admin/settings.php?section=gradereportoverview'],
    ['type'=>'link','label'=>'User report',             'url'=>'/admin/settings.php?section=gradereportuser'],
    ['type'=>'cat', 'label'=>'Grade penalties',         'url'=>'/admin/category.php?category=gradepenalty'],
    ['type'=>'link','label'=>'Manage supported activities','url'=>'/admin/settings.php?section=supportedplugins'],
    ['type'=>'link','label'=>'Manage penalty plugins',  'url'=>'/grade/penalty/manage_penalty_plugins.php'],
],

// ════════════════════════════════════════════════════════
'plugins' => [
    ['type'=>'link','label'=>'Browse new plugins',      'url'=>'https://marketplace.moodle.com/'],
    ['type'=>'link','label'=>'Install plugins',         'url'=>'/admin/tool/installaddon/index.php'],
    ['type'=>'link','label'=>'Plugins overview',        'url'=>'/admin/plugins.php'],
    ['type'=>'cat', 'label'=>'Activity modules',        'url'=>'/admin/category.php?category=modsettings'],
    ['type'=>'link','label'=>'Manage activities',       'url'=>'/admin/modules.php'],
    ['type'=>'link','label'=>'Common activity settings','url'=>'/admin/settings.php?section=managemodulescommon'],
    ['type'=>'link','label'=>'Assignment settings',     'url'=>'/admin/settings.php?section=modsettingassign'],
    ['type'=>'link','label'=>'Book',                    'url'=>'/admin/settings.php?section=modsettingbook'],
    ['type'=>'link','label'=>'Database',                'url'=>'/admin/settings.php?section=modsettingdata'],
    ['type'=>'link','label'=>'Feedback',                'url'=>'/admin/settings.php?section=modsettingfeedback'],
    ['type'=>'link','label'=>'Forum',                   'url'=>'/admin/settings.php?section=modsettingforum'],
    ['type'=>'link','label'=>'Glossary',                'url'=>'/admin/settings.php?section=modsettingglossary'],
    ['type'=>'link','label'=>'H5P activity',            'url'=>'/admin/settings.php?section=modsettingh5pactivity'],
    ['type'=>'link','label'=>'Lesson',                  'url'=>'/admin/settings.php?section=modsettinglesson'],
    ['type'=>'link','label'=>'Quiz settings',           'url'=>'/admin/settings.php?section=modsettingquiz'],
    ['type'=>'link','label'=>'SCORM package',           'url'=>'/admin/settings.php?section=modsettingscorm'],
    ['type'=>'link','label'=>'Workshop',                'url'=>'/admin/settings.php?section=modsettingworkshop'],
    ['type'=>'cat', 'label'=>'Admin tools',             'url'=>'/admin/category.php?category=tools'],
    ['type'=>'link','label'=>'Manage admin tools',      'url'=>'/admin/settings.php?section=toolsmanagement'],
    ['type'=>'link','label'=>'Recycle bin',             'url'=>'/admin/settings.php?section=tool_recyclebin'],
    ['type'=>'link','label'=>'Multi-factor authentication','url'=>'/admin/settings.php?section=managemfa'],
    ['type'=>'cat', 'label'=>'Antivirus plugins',       'url'=>'/admin/category.php?category=antivirussettings'],
    ['type'=>'link','label'=>'Manage antivirus plugins','url'=>'/admin/settings.php?section=manageantiviruses'],
    ['type'=>'cat', 'label'=>'Authentication',          'url'=>'/admin/category.php?category=authsettings'],
    ['type'=>'link','label'=>'Manage authentication',   'url'=>'/admin/settings.php?section=manageauths'],
    ['type'=>'link','label'=>'Email-based self-registration','url'=>'/admin/settings.php?section=authsettingemail'],
    ['type'=>'link','label'=>'Manual accounts',         'url'=>'/admin/settings.php?section=authsettingmanual'],
    ['type'=>'cat', 'label'=>'Availability restrictions','url'=>'/admin/category.php?category=availabilitysettings'],
    ['type'=>'link','label'=>'Manage restrictions',     'url'=>'/admin/tool/availabilityconditions/'],
    ['type'=>'cat', 'label'=>'Blocks',                  'url'=>'/admin/category.php?category=blocksettings'],
    ['type'=>'link','label'=>'Manage blocks',           'url'=>'/admin/blocks.php'],
    ['type'=>'link','label'=>'Online users',            'url'=>'/admin/settings.php?section=blocksettingonline_users'],
    ['type'=>'link','label'=>'Course overview',         'url'=>'/admin/settings.php?section=blocksettingmyoverview'],
    ['type'=>'cat', 'label'=>'Caching',                 'url'=>'/admin/category.php?category=cache'],
    ['type'=>'link','label'=>'Configuration',           'url'=>'/cache/admin.php'],
    ['type'=>'link','label'=>'Test performance',        'url'=>'/cache/testperformance.php'],
    ['type'=>'link','label'=>'Cache usage',             'url'=>'/cache/usage.php'],
    ['type'=>'cat', 'label'=>'Course formats',          'url'=>'/admin/category.php?category=formatsettings'],
    ['type'=>'link','label'=>'Manage course formats',   'url'=>'/admin/settings.php?section=manageformats'],
    ['type'=>'cat', 'label'=>'Enrolments',              'url'=>'/admin/category.php?category=enrolments'],
    ['type'=>'link','label'=>'Manage enrol plugins',    'url'=>'/admin/settings.php?section=manageenrols'],
    ['type'=>'link','label'=>'Cohort sync',             'url'=>'/admin/settings.php?section=enrolsettingscohort'],
    ['type'=>'link','label'=>'Guest access',            'url'=>'/admin/settings.php?section=enrolsettingsguest'],
    ['type'=>'link','label'=>'Manual enrolments',       'url'=>'/admin/settings.php?section=enrolsettingsmanual'],
    ['type'=>'link','label'=>'Self enrolment',          'url'=>'/admin/settings.php?section=enrolsettingsself'],
    ['type'=>'cat', 'label'=>'Filters',                 'url'=>'/admin/category.php?category=filtersettings'],
    ['type'=>'link','label'=>'Manage filters',          'url'=>'/admin/filters.php'],
    ['type'=>'link','label'=>'MathJax',                 'url'=>'/admin/settings.php?section=filtersettingmathjaxloader'],
    ['type'=>'link','label'=>'Multimedia plugins',      'url'=>'/admin/settings.php?section=filtersettingmediaplugin'],
    ['type'=>'cat', 'label'=>'Question types',          'url'=>'/admin/category.php?category=qtypesettings'],
    ['type'=>'link','label'=>'Manage question types',   'url'=>'/admin/qtypes.php'],
    ['type'=>'link','label'=>'Question preview defaults','url'=>'/admin/settings.php?section=qdefaultsetting'],
    ['type'=>'link','label'=>'Multiple choice',         'url'=>'/admin/settings.php?section=qtypesettingmultichoice'],
    ['type'=>'cat', 'label'=>'Repositories',            'url'=>'/admin/category.php?category=repositorysettings'],
    ['type'=>'link','label'=>'Manage repositories',     'url'=>'/admin/repository.php'],
    ['type'=>'link','label'=>'Server files',            'url'=>'/admin/repository.php?action=edit&repos=local'],
    ['type'=>'link','label'=>'Private files',           'url'=>'/admin/repository.php?action=edit&repos=user'],
    ['type'=>'cat', 'label'=>'Text editors',            'url'=>'/admin/category.php?category=editorsettings'],
    ['type'=>'link','label'=>'Manage editors',          'url'=>'/admin/settings.php?section=manageeditors'],
    ['type'=>'link','label'=>'TinyMCE general settings','url'=>'/admin/settings.php?section=editorsettingstiny'],
    ['type'=>'cat', 'label'=>'Media players',           'url'=>'/admin/category.php?category=mediaplayers'],
    ['type'=>'link','label'=>'Manage media players',    'url'=>'/admin/settings.php?section=managemediaplayers'],
    ['type'=>'link','label'=>'VideoJS player',          'url'=>'/admin/settings.php?section=mediasettingvideojs'],
    ['type'=>'link','label'=>'YouTube',                 'url'=>'/admin/settings.php?section=mediasettingyoutube'],
    ['type'=>'cat', 'label'=>'Payment gateways',        'url'=>'/admin/category.php?category=paymentgateways'],
    ['type'=>'link','label'=>'Manage payment gateways', 'url'=>'/admin/settings.php?section=managepaymentgateways'],
    ['type'=>'link','label'=>'PayPal',                  'url'=>'/admin/settings.php?section=paymentgatewaypaypal'],
    ['type'=>'cat', 'label'=>'Search',                  'url'=>'/admin/category.php?category=searchplugins'],
    ['type'=>'link','label'=>'Manage global search',    'url'=>'/admin/settings.php?section=manageglobalsearch'],
    ['type'=>'link','label'=>'Search areas',            'url'=>'/admin/searchareas.php'],
    ['type'=>'cat', 'label'=>'SMS',                     'url'=>'/admin/category.php?category=sms'],
    ['type'=>'link','label'=>'Manage SMS gateways',     'url'=>'/sms/sms_gateways.php'],
    ['type'=>'cat', 'label'=>'Local plugins',           'url'=>'/admin/category.php?category=localplugins'],
    ['type'=>'link','label'=>'Manage local plugins',    'url'=>'/admin/localplugins.php'],
    ['type'=>'cat', 'label'=>'Logging',                 'url'=>'/admin/category.php?category=logging'],
    ['type'=>'link','label'=>'Manage log stores',       'url'=>'/admin/settings.php?section=managelogging'],
    ['type'=>'link','label'=>'Standard log',            'url'=>'/admin/settings.php?section=logsettingstandard'],
],

// ════════════════════════════════════════════════════════
'appearance' => [
    ['type'=>'link','label'=>'Logos',                   'url'=>'/admin/settings.php?section=logos'],
    ['type'=>'link','label'=>'Course card colours',     'url'=>'/admin/settings.php?section=coursecolors'],
    ['type'=>'link','label'=>'Calendar',                'url'=>'/admin/settings.php?section=calendar'],
    ['type'=>'link','label'=>'Blog',                    'url'=>'/admin/settings.php?section=blog'],
    ['type'=>'link','label'=>'Navigation',              'url'=>'/admin/settings.php?section=navigation'],
    ['type'=>'link','label'=>'HTML settings',           'url'=>'/admin/settings.php?section=htmlsettings'],
    ['type'=>'link','label'=>'Moodle Docs',             'url'=>'/admin/settings.php?section=documentation'],
    ['type'=>'link','label'=>'Default Dashboard page',  'url'=>'/my/indexsys.php'],
    ['type'=>'link','label'=>'Default profile page',    'url'=>'/user/profilesys.php'],
    ['type'=>'link','label'=>'Courses',                 'url'=>'/admin/settings.php?section=coursecontact'],
    ['type'=>'link','label'=>'AJAX and Javascript',     'url'=>'/admin/settings.php?section=ajax'],
    ['type'=>'link','label'=>'Manage tags',             'url'=>'/tag/manage.php'],
    ['type'=>'link','label'=>'Additional HTML',         'url'=>'/admin/settings.php?section=additionalhtml'],
    ['type'=>'link','label'=>'Templates',               'url'=>'/admin/settings.php?section=templates'],
    ['type'=>'link','label'=>'Advanced theme settings', 'url'=>'/admin/settings.php?section=themesettingsadvanced'],
    ['type'=>'link','label'=>'Themes',                  'url'=>'/admin/themeselector.php'],
    ['type'=>'link','label'=>'User tours',              'url'=>'/admin/tool/usertours/configure.php'],
],

// ════════════════════════════════════════════════════════
'server' => [
    ['type'=>'link','label'=>'System paths',            'url'=>'/admin/settings.php?section=systempaths'],
    ['type'=>'link','label'=>'Support contact',         'url'=>'/admin/settings.php?section=supportcontact'],
    ['type'=>'link','label'=>'Session handling',        'url'=>'/admin/settings.php?section=sessionhandling'],
    ['type'=>'link','label'=>'HTTP',                    'url'=>'/admin/settings.php?section=http'],
    ['type'=>'link','label'=>'Maintenance mode',        'url'=>'/admin/settings.php?section=maintenancemode'],
    ['type'=>'link','label'=>'Cleanup',                 'url'=>'/admin/settings.php?section=cleanup'],
    ['type'=>'link','label'=>'Environment',             'url'=>'/admin/environment.php'],
    ['type'=>'link','label'=>'PHP info',                'url'=>'/admin/phpinfo.php'],
    ['type'=>'link','label'=>'Performance',             'url'=>'/admin/settings.php?section=performance'],
    ['type'=>'link','label'=>'Update notifications',    'url'=>'/admin/settings.php?section=updatenotifications'],
    ['type'=>'link','label'=>'File types',              'url'=>'/admin/tool/filetypes/index.php'],
    ['type'=>'link','label'=>'OAuth 2 services',        'url'=>'/admin/tool/oauth2/issuers.php'],
    ['type'=>'cat', 'label'=>'File redaction',          'url'=>'/admin/category.php?category=file_redactor'],
    ['type'=>'link','label'=>'EXIF remover',            'url'=>'/admin/settings.php?section=exifremover'],
    ['type'=>'cat', 'label'=>'Tasks',                   'url'=>'/admin/category.php?category=taskconfig'],
    ['type'=>'link','label'=>'Task processing',         'url'=>'/admin/settings.php?section=taskprocessing'],
    ['type'=>'link','label'=>'Task log configuration',  'url'=>'/admin/settings.php?section=tasklogging'],
    ['type'=>'link','label'=>'Task logs',               'url'=>'/admin/tasklogs.php'],
    ['type'=>'link','label'=>'Scheduled tasks',         'url'=>'/admin/tool/task/scheduledtasks.php'],
    ['type'=>'link','label'=>'Ad hoc tasks',            'url'=>'/admin/tool/task/adhoctasks.php'],
    ['type'=>'link','label'=>'Tasks running now',       'url'=>'/admin/tool/task/runningtasks.php'],
    ['type'=>'cat', 'label'=>'Email',                   'url'=>'/admin/category.php?category=email'],
    ['type'=>'link','label'=>'Outgoing mail configuration','url'=>'/admin/settings.php?section=outgoingmailconfig'],
    ['type'=>'link','label'=>'Incoming mail configuration','url'=>'/admin/settings.php?section=messageinbound_mailsettings'],
    ['type'=>'link','label'=>'Message handlers',        'url'=>'/admin/tool/messageinbound/index.php'],
    ['type'=>'cat', 'label'=>'Web services',            'url'=>'/admin/category.php?category=webservicesettings'],
    ['type'=>'link','label'=>'Overview',                'url'=>'/admin/settings.php?section=webservicesoverview'],
    ['type'=>'link','label'=>'API Documentation',       'url'=>'/admin/webservice/documentation.php'],
    ['type'=>'link','label'=>'External services',       'url'=>'/admin/settings.php?section=externalservices'],
    ['type'=>'link','label'=>'Manage protocols',        'url'=>'/admin/settings.php?section=webserviceprotocols'],
    ['type'=>'link','label'=>'Manage tokens',           'url'=>'/admin/webservice/tokens.php'],
],

// ════════════════════════════════════════════════════════
'reports' => [
    ['type'=>'link','label'=>'Comments',                'url'=>'/comment/index.php'],
    ['type'=>'link','label'=>'Backups',                 'url'=>'/report/backups/index.php'],
    ['type'=>'link','label'=>'Config changes',          'url'=>'/report/configlog/index.php'],
    ['type'=>'link','label'=>'Events list',             'url'=>'/report/eventlist/index.php'],
    ['type'=>'link','label'=>'Antivirus failures',      'url'=>'/report/infectedfiles/index.php'],
    ['type'=>'link','label'=>'Logs',                    'url'=>'/report/log/index.php?id=0'],
    ['type'=>'link','label'=>'Live logs',               'url'=>'/report/loglive/index.php'],
    ['type'=>'link','label'=>'Performance overview',    'url'=>'/report/performance/index.php'],
    ['type'=>'link','label'=>'Question instances',      'url'=>'/report/questioninstances/index.php'],
    ['type'=>'link','label'=>'Security checks',         'url'=>'/report/security/index.php'],
    ['type'=>'link','label'=>'System status',           'url'=>'/report/status/index.php'],
    ['type'=>'link','label'=>'Theme usage',             'url'=>'/report/themeusage/index.php'],
    ['type'=>'link','label'=>'Accessibility toolkit',   'url'=>'/admin/tool/brickfield/index.php'],
    ['type'=>'link','label'=>'Event monitoring rules',  'url'=>'/admin/tool/monitor/managerules.php?courseid=0'],
    ['type'=>'link','label'=>'Spam cleaner',            'url'=>'/admin/tool/spamcleaner/index.php'],
    ['type'=>'cat', 'label'=>'AI reports',              'url'=>'/admin/category.php?category=aireports'],
    ['type'=>'link','label'=>'AI policy acceptance',    'url'=>'/ai/policy_acceptance_report.php'],
    ['type'=>'link','label'=>'AI usage',                'url'=>'/ai/usage_report.php'],
    ['type'=>'cat', 'label'=>'Report builder',          'url'=>'/admin/category.php?category=reportbuilder'],
    ['type'=>'link','label'=>'Custom reports',          'url'=>'/reportbuilder/index.php'],
    ['type'=>'link','label'=>'Custom report settings',  'url'=>'/admin/settings.php?section=reportbuildersettings'],
    ['type'=>'link','label'=>'Custom report fields',    'url'=>'/reportbuilder/customfield.php'],
    ['type'=>'cat', 'label'=>'MFA reports',             'url'=>'/admin/category.php?category=toolmfareports'],
    ['type'=>'link','label'=>'All factor report',       'url'=>'/admin/tool/mfa/factor_report.php'],
],

// ════════════════════════════════════════════════════════
'development' => [
    ['type'=>'link','label'=>'Debugging',               'url'=>'/admin/settings.php?section=debugging'],
    ['type'=>'link','label'=>'Moodle REST API UI (SwaggerUI)','url'=>'/admin/swaggerui.php'],
    ['type'=>'link','label'=>'Web service test client', 'url'=>'/admin/webservice/testclient.php'],
    ['type'=>'link','label'=>'Purge caches',            'url'=>'/admin/purgecaches.php'],
    ['type'=>'link','label'=>'Third party libraries',   'url'=>'/admin/thirdpartylibs.php'],
    ['type'=>'link','label'=>'Hooks overview',          'url'=>'/admin/hooks.php'],
    ['type'=>'link','label'=>'Acceptance testing',      'url'=>'/admin/tool/behat/index.php'],
    ['type'=>'link','label'=>'Make test course',        'url'=>'/admin/tool/generator/maketestcourse.php'],
    ['type'=>'link','label'=>'Make JMeter test plan',   'url'=>'/admin/tool/generator/maketestplan.php'],
    ['type'=>'link','label'=>'Create testing scenarios','url'=>'/admin/tool/generator/runtestscenario.php'],
    ['type'=>'link','label'=>'PHPUnit tests',           'url'=>'/admin/tool/phpunit/index.php'],
    ['type'=>'link','label'=>'Template library',        'url'=>'/admin/tool/templatelibrary/index.php'],
    ['type'=>'link','label'=>'XMLDB editor',            'url'=>'/admin/tool/xmldb/'],
    ['type'=>'cat', 'label'=>'Experimental',            'url'=>'/admin/category.php?category=experimental'],
    ['type'=>'link','label'=>'Experimental settings',   'url'=>'/admin/settings.php?section=experimentalsettings'],
    ['type'=>'link','label'=>'Database migration',      'url'=>'/admin/tool/dbtransfer/index.php'],
],

]; // end $tabmenus

// ── Quick stats ───────────────────────────────────────────
$qs = ['users'=>0,'courses'=>0,'enrols'=>0,'files'=>'–'];
try {
    $qs['users']   = $DB->count_records('user',   ['deleted'=>0,'confirmed'=>1]);
    $qs['courses'] = max(0, $DB->count_records('course',['visible'=>1]) - 1);
    $qs['enrols']  = $DB->count_records('user_enrolments');
    $b = (int)$DB->get_field_sql('SELECT SUM(filesize) FROM {files} WHERE filename != ?', ['.']);
    if ($b > 0) {
        $u = ['B','KB','MB','GB','TB']; $i = 0;
        while ($b >= 1024 && $i < 4) { $b /= 1024; $i++; }
        $qs['files'] = round($b,1).' '.$u[$i];
    } else { $qs['files'] = '0 B'; }
} catch (Exception $e) { /* silent */ }

$isAdminIndex = (strpos($currenturl, '/admin/index.php') !== false);
$currentMenu  = $tabmenus[$currenttab] ?? [];
?>
<!DOCTYPE html>
<html <?php echo $OUTPUT->htmlattributes(); ?>>
<head>
    <title><?php echo $OUTPUT->page_title(); ?></title>
    <link rel="shortcut icon" href="<?php echo $OUTPUT->favicon(); ?>" />
    <?php echo $OUTPUT->standard_head_html(); ?>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
</head>
<body <?php echo $bodyattributes; ?>>
<?php echo $OUTPUT->standard_top_of_body_html(); ?>

<?php require(__DIR__ . '/partials/topbar.php'); ?>

<!-- ── SITE ADMIN HEADER + TABS ──────────────────────────── -->
<div class="tb-siteadmin-header">
    <div class="tb-siteadmin-header-inner">
        <div class="tb-siteadmin-title-row">
            <h1 class="tb-siteadmin-title">Site administration</h1>
            <form action="<?php echo new moodle_url('/admin/search.php'); ?>" method="get" class="tb-siteadmin-search">
                <input type="text" name="query" placeholder="Search" autocomplete="off" class="tb-siteadmin-searchinput"/>
                <button type="submit" class="tb-siteadmin-searchbtn"><i class="fa fa-search"></i></button>
            </form>
        </div>
        <nav class="tb-siteadmin-tabs" role="tablist">
            <?php foreach ($admintabs as $key => $tab): ?>
            <a href="<?php echo new moodle_url($tab['url']); ?>"
               class="tb-siteadmin-tab <?php echo ($currenttab === $key) ? 'active' : ''; ?>"
               style="--tab-color:<?php echo $tab['color']; ?>">
                <?php echo $tab['label']; ?>
            </a>
            <?php endforeach; ?>
        </nav>
    </div>
</div>

<!-- ── QUICK STATS ────────────────────────────────────────── -->
<?php if ($isAdminIndex): ?>
<div class="tb-admin-qs-wrap">
    <div class="tb-admin-qs-inner">
        <div class="tb-admin-quickstats">
            <div class="tb-admin-qs-card">
                <div class="tb-admin-qs-icon" style="background:#EEF2FF">👥</div>
                <div><div class="tb-admin-qs-val" style="color:#5C7CFA"><?php echo number_format($qs['users']); ?></div><div class="tb-admin-qs-lbl">Total Pengguna</div></div>
            </div>
            <div class="tb-admin-qs-card">
                <div class="tb-admin-qs-icon" style="background:#E0F7F5">📚</div>
                <div><div class="tb-admin-qs-val" style="color:#4ECDC4"><?php echo number_format($qs['courses']); ?></div><div class="tb-admin-qs-lbl">Kursus Aktif</div></div>
            </div>
            <div class="tb-admin-qs-card">
                <div class="tb-admin-qs-icon" style="background:#E8F8EA">🎓</div>
                <div><div class="tb-admin-qs-val" style="color:#6BCB77"><?php echo number_format($qs['enrols']); ?></div><div class="tb-admin-qs-lbl">Pendaftaran</div></div>
            </div>
            <div class="tb-admin-qs-card">
                <div class="tb-admin-qs-icon" style="background:#FFF0DD">💾</div>
                <div><div class="tb-admin-qs-val" style="color:#FF9F43"><?php echo $qs['files']; ?></div><div class="tb-admin-qs-lbl">Penyimpanan</div></div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- ── BODY: sidebar menu + content ──────────────────────── -->
<div class="tb-siteadmin-body">
    <div class="tb-siteadmin-layout">

        <!-- LEFT: Category + Link Menu -->
        <aside class="tb-siteadmin-sidemenu">
            <?php
            // Render grouped sidebar menu
            $inGroup = false;
            foreach ($currentMenu as $item):
                if ($item['type'] === 'cat'):
                    if ($inGroup) echo '</div>'; // close previous group
                    $inGroup = true;
            ?>
            <div class="tb-sa-group">
                <a href="<?php echo new moodle_url($item['url']); ?>" class="tb-sa-cat">
                    <?php echo htmlspecialchars($item['label']); ?>
                </a>
            <?php else:
                // Smart current-link detection:
                // 1. If the item URL contains a query string (e.g. ?section=logos),
                //    match the full query param — prevents /settings.php matching everything.
                // 2. Otherwise match path only.
                $itemurl  = $item['url'];
                $itempath = parse_url($itemurl, PHP_URL_PATH) ?? $itemurl;
                $itemqs   = parse_url($itemurl, PHP_URL_QUERY) ?? '';

                if ($itemqs !== '') {
                    // Match both path AND full query string fragment
                    $isCurrentLink = (strpos($currenturl, $itempath) !== false)
                                  && (strpos($currenturl, $itemqs)   !== false);
                } else {
                    // Path-only match — strip trailing slashes for safety
                    $isCurrentLink = (strpos($currenturl, rtrim($itempath, '/')) !== false);
                }
            ?>
                <a href="<?php echo new moodle_url($item['url']); ?>"
                   class="tb-sa-link <?php echo $isCurrentLink ? 'active' : ''; ?>">
                    <?php echo htmlspecialchars($item['label']); ?>
                </a>
            <?php
                endif;
            endforeach;
            if ($inGroup) echo '</div>'; // close last group
            ?>
        </aside>

        <!-- RIGHT: Moodle native content -->
        <div class="tb-admin-content" id="tb-admin-content-area">
            <?php
            // Capture main_content and strip the flat settings navigation
            // that Moodle outputs at the top of every admin page
            $maincontent = $OUTPUT->main_content();

            // Moodle renders settingsnav as a block of anchor tags
            // We strip everything before the first <form, <table, <fieldset,
            // <h2, <div class="adminblock, or <div id="adminsettings
            // that is NOT inside a meaningful block
            $maincontent = preg_replace(
                '/<div[^>]*class="[^"]*tertiary-navigation[^"]*"[^>]*>.*?<\/div>/is',
                '',
                $maincontent
            );
            $maincontent = preg_replace(
                '/<div[^>]*class="[^"]*settings-navigation[^"]*"[^>]*>.*?<\/div>/is',
                '',
                $maincontent
            );
            $maincontent = preg_replace(
                '/<div[^>]*class="[^"]*secondary-navigation[^"]*"[^>]*>.*?<\/div>/is',
                '',
                $maincontent
            );
            // Strip context-header (site name h1/h2)
            $maincontent = preg_replace(
                '/<div[^>]*class="[^"]*context-header[^"]*"[^>]*>.*?<\/div>/is',
                '',
                $maincontent
            );
            // Strip the flat admin navigation paragraph/div that contains
            // only anchor links — pattern: multiple <a href="/admin/..."> in a row
            // without any block elements between them
            $maincontent = preg_replace(
                '/(<a\s[^>]*href="[^"]*\/admin\/[^"]*"[^>]*>[^<]+<\/a>\s*){3,}/i',
                '',
                $maincontent
            );
            echo $maincontent;
            ?>
        </div>

    </div>
</div>

<?php require(__DIR__ . '/partials/footer.php'); ?>
<?php echo $OUTPUT->standard_end_of_body_html(); ?>
<script>
function tbToggleDropdown(id) {
    var el = document.getElementById(id);
    if (el) el.classList.toggle('open');
}
document.addEventListener('click', function(e) {
    if (!e.target.closest('.tb-user-menu')) {
        document.querySelectorAll('.tb-user-dropdown').forEach(function(d){ d.classList.remove('open'); });
    }
});

// Clean up Moodle flat link dump in admin content
document.addEventListener('DOMContentLoaded', function() {
    var area = document.getElementById('tb-admin-content-area');
    if (!area) return;

    // Strategy 1: hide known Moodle nav containers
    var navSelectors = [
        '.tertiary-navigation', '.secondary-navigation',
        '.settings-navigation', '.context-header',
        '[data-region="settings-navigation"]',
        '[data-region="tertiary-navigation"]',
        '[data-region="secondary-navigation"]',
        '.page-header-headings', '.page-header-wrapper',
        '#page-header', '.header-content'
    ];
    navSelectors.forEach(function(sel) {
        area.querySelectorAll(sel).forEach(function(el) { el.style.display = 'none'; });
    });

    // Strategy 2: find any element that is ONLY a flat list of admin links
    // (no form, no table, no fieldset children — just <a> tags)
    function isLinkDump(el) {
        var kids = Array.from(el.childNodes).filter(function(n) {
            return !(n.nodeType === 3 && n.textContent.trim() === '');
        });
        if (kids.length < 3) return false;
        var allLinks = kids.every(function(n) {
            return n.nodeType === 3 ||
                   (n.nodeType === 1 && ['A','BR','SPAN'].indexOf(n.tagName) >= 0);
        });
        var hasAdminLinks = el.querySelectorAll('a[href*="/admin/"]').length >= 3;
        return allLinks && hasAdminLinks;
    }

    var regionMain = area.querySelector('#region-main .main-inner') ||
                     area.querySelector('#region-main') || area;

    // Check direct children
    Array.from(regionMain.children).forEach(function(child) {
        var tag = child.tagName;
        var safe = ['FORM','FIELDSET','TABLE','H2','H3','H4'].indexOf(tag) >= 0;
        var safeClass = child.className && (
            child.className.indexOf('adminblock') >= 0 ||
            child.className.indexOf('mform') >= 0 ||
            child.className.indexOf('alert') >= 0 ||
            child.className.indexOf('generaltable') >= 0 ||
            child.className.indexOf('adminsettings') >= 0 ||
            child.className.indexOf('form-') >= 0 ||
            child.id === 'adminsettings'
        );
        if (!safe && !safeClass && isLinkDump(child)) {
            child.style.display = 'none';
        }
        // Also hide H1/H2 that are outside forms (site name heading)
        if ((tag === 'H1' || tag === 'H2') && !child.closest('fieldset') && !child.closest('.mform')) {
            child.style.display = 'none';
        }
    });

    // Strategy 3: deep scan — any <p> or <div> that is purely link dump
    area.querySelectorAll('p, div').forEach(function(el) {
        if (!el.closest('.adminblock') && !el.closest('.mform') &&
            !el.closest('fieldset') && !el.closest('table') &&
            !el.closest('.alert') && isLinkDump(el)) {
            el.style.display = 'none';
        }
    });
});
</script>
</body>
</html>