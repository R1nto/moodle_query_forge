<?php
defined('MOODLE_INTERNAL') || die();
global $USER;

$bodyattributes = $OUTPUT->body_attributes();
$blockshtml     = $OUTPUT->blocks('side-pre');
$hasbocks       = (strpos($blockshtml, 'data-block=') !== false || $PAGE->user_is_editing());

// Profile user — safe fallback to current user
$profileuserid = optional_param('id', $USER->id, PARAM_INT);
try {
    $profileuser = core_user::get_user($profileuserid, '*', MUST_EXIST);
} catch (Exception $e) {
    $profileuser = $USER;
}

$profileinitials = strtoupper(
    substr($profileuser->firstname ?? 'U', 0, 1) .
    substr($profileuser->lastname  ?? '', 0, 1)
);
$avatarcolors = ['#5C7CFA','#FF6B6B','#4ECDC4','#A78BFA','#FF9F43','#6BCB77','#F368E0'];
$avatarcolor  = $avatarcolors[$profileuser->id % count($avatarcolors)];

// Member duration
$timecreated  = !empty($profileuser->timecreated) ? $profileuser->timecreated : time();
$memberdays   = max(1, (int)round((time() - $timecreated) / 86400));
$membertext   = $memberdays > 365 ? round($memberdays / 365) . ' tahun' : $memberdays . ' hari';

// Course count — safe
try {
    $usercourses = enrol_get_users_courses($profileuser->id, true);
    $coursecount = count($usercourses);
} catch (Exception $e) {
    $coursecount = 0;
}

// Badge count — safe, only if badges enabled
$badgecount = 0;
if (!empty($CFG->enablebadges)) {
    try {
        require_once($CFG->dirroot . '/lib/badgeslib.php');
        $badges = badges_get_user_badges($profileuser->id);
        $badgecount = is_array($badges) ? count($badges) : 0;
    } catch (Exception $e) {
        $badgecount = 0;
    }
}

// Profile picture URL — safe
try {
    $userpicture = new user_picture($profileuser);
    $userpicture->size = 100;
    $profilepicurl = $userpicture->get_url($PAGE)->out(false);
} catch (Exception $e) {
    $profilepicurl = '';
}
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

<!-- PROFILE BANNER -->
<div class="tb-profile-banner">
    <div class="tb-profile-banner-inner">

        <!-- Avatar -->
        <div class="tb-profile-avatar-wrap">
            <div class="tb-profile-avatar-big" style="background:<?php echo $avatarcolor; ?>">
                <?php if ($profilepicurl): ?>
                <img src="<?php echo $profilepicurl; ?>"
                     alt="<?php echo s(fullname($profileuser)); ?>"
                     class="tb-profile-avatar-img"
                     onerror="this.style.display='none'"/>
                <?php endif; ?>
                <span class="tb-profile-avatar-initials"><?php echo $profileinitials; ?></span>
            </div>
            <?php if ($profileuser->id == $USER->id): ?>
            <a href="<?php echo new moodle_url('/user/edit.php', ['id' => $USER->id]); ?>"
               class="tb-profile-edit-btn" title="Edit Profil">
                <i class="fa fa-pencil"></i>
            </a>
            <?php endif; ?>
        </div>

        <!-- Info -->
        <div class="tb-profile-info">
            <h1 class="tb-profile-name"><?php echo fullname($profileuser); ?></h1>
            <?php if (!empty($profileuser->department)): ?>
            <div class="tb-profile-dept"><?php echo s($profileuser->department); ?></div>
            <?php endif; ?>
            <?php if (!empty($profileuser->institution)): ?>
            <div class="tb-profile-inst"><i class="fa fa-building"></i> <?php echo s($profileuser->institution); ?></div>
            <?php endif; ?>
            <div class="tb-profile-meta">
                <?php if (!empty($profileuser->email) && ($profileuser->id == $USER->id || is_siteadmin())): ?>
                <span><i class="fa fa-envelope"></i> <?php echo s($profileuser->email); ?></span>
                <?php endif; ?>
                <?php if (!empty($profileuser->city)): ?>
                <span><i class="fa fa-map-marker"></i> <?php echo s($profileuser->city); ?></span>
                <?php endif; ?>
                <span><i class="fa fa-clock-o"></i> Bergabung <?php echo $membertext; ?> lalu</span>
            </div>
        </div>

        <!-- Stats -->
        <div class="tb-profile-stats">
            <div class="tb-profile-stat">
                <div class="tb-profile-stat-val"><?php echo $coursecount; ?></div>
                <div class="tb-profile-stat-lbl">Kursus</div>
            </div>
            <div class="tb-profile-stat-div"></div>
            <div class="tb-profile-stat">
                <div class="tb-profile-stat-val"><?php echo $badgecount; ?></div>
                <div class="tb-profile-stat-lbl">Lencana</div>
            </div>
            <div class="tb-profile-stat-div"></div>
            <div class="tb-profile-stat">
                <div class="tb-profile-stat-val"><?php echo $membertext; ?></div>
                <div class="tb-profile-stat-lbl">Bergabung</div>
            </div>
        </div>
    </div>

    <!-- Profile tabs -->
    <div class="tb-profile-tabs">
        <div class="tb-profile-tabs-inner">
            <a href="<?php echo new moodle_url('/user/profile.php', ['id' => $profileuser->id]); ?>"
               class="tb-profile-tab <?php echo strpos($PAGE->url->out(), 'profile.php') !== false ? 'active' : ''; ?>">
               <i class="fa fa-user"></i> Profil
            </a>
            <?php if ($profileuser->id == $USER->id): ?>
            <a href="<?php echo new moodle_url('/user/edit.php', ['id' => $USER->id]); ?>"
               class="tb-profile-tab <?php echo strpos($PAGE->url->out(), 'edit.php') !== false ? 'active' : ''; ?>">
               <i class="fa fa-pencil"></i> Edit Profil
            </a>
            <a href="<?php echo new moodle_url('/user/preferences.php'); ?>"
               class="tb-profile-tab <?php echo strpos($PAGE->url->out(), 'preferences.php') !== false ? 'active' : ''; ?>">
               <i class="fa fa-cog"></i> Preferensi
            </a>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- MAIN -->
<div class="tb-page-wrap <?php echo $hasbocks ? 'has-blocks' : ''; ?> tb-profile-wrap">
    <div class="tb-content-area">
        <?php echo $OUTPUT->course_content_header(); ?>
        <?php echo $OUTPUT->main_content(); ?>
        <?php echo $OUTPUT->course_content_footer(); ?>
    </div>
    <?php if ($hasbocks): ?>
    <aside class="tb-sidebar">
        <?php echo $blockshtml; ?>
    </aside>
    <?php endif; ?>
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
</script>
</body>
</html>
