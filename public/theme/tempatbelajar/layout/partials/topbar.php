<?php
// layout/partials/topbar.php
// Shared topbar — included by all layouts
// Requires: $PAGE, $OUTPUT, $CFG to be in scope
defined('MOODLE_INTERNAL') || die();

global $USER, $CFG;

// Build edit-mode toggle data safely
// Only show edit toggle for admins, managers, and teachers — NOT students
$tb_editurl   = null;
$tb_editing   = false;

if ($PAGE->user_allowed_editing()) {
    // Check if user has actual editing capability (not just student toggle)
    $context = $PAGE->context;
    $can_edit_page = has_capability('moodle/site:manageblocks', $context, null, false)
                  || has_capability('moodle/course:manageactivities', $context, null, false)
                  || has_capability('moodle/course:update', $context, null, false)
                  || is_siteadmin();

    if ($can_edit_page) {
        $tb_editurl = clone($PAGE->url);
        $tb_editurl->param('sesskey', sesskey());
        $tb_editing = $PAGE->user_is_editing();
        if ($tb_editing) {
            $tb_editurl->param('edit', 'off');
        } else {
            $tb_editurl->param('edit', 'on');
        }
    }
}
?>
<header class="tb-topbar">
    <div class="tb-topbar-inner">

        <a class="tb-brand" href="<?php echo new moodle_url('/'); ?>">
            <div class="tb-brand-logo">
                <svg width="28" height="28" viewBox="0 0 52 52" fill="none">
                    <rect width="52" height="52" rx="14" fill="rgba(255,255,255,0.2)"/>
                    <path d="M26 11L41 19.5V32.5L26 41L11 32.5V19.5L26 11Z" fill="white" fill-opacity="0.95"/>
                    <path d="M26 17L35 22V30L26 35L17 30V22L26 17Z" fill="#FF6B6B" fill-opacity="0.75"/>
                    <circle cx="26" cy="26" r="4" fill="white"/>
                </svg>
            </div>
            <span>Tempat Belajar</span>
        </a>

        <?php if (!empty($tb_is_admin)): ?>
        <!-- Admin nav -->
        <nav class="tb-sitenav">
            <a href="<?php echo new moodle_url('/'); ?>">Home</a>
            <a href="<?php echo new moodle_url('/my/'); ?>">Dashboard</a>
            <a href="<?php echo new moodle_url('/course/index.php'); ?>">My courses</a>
            <a href="<?php echo new moodle_url('/admin/index.php'); ?>" class="tb-sitenav-admin">Site administration</a>
        </nav>
        <?php else: ?>
        <!-- Normal nav -->
        <nav class="tb-nav">
            <a href="<?php echo new moodle_url('/'); ?>"><i class="fa fa-home"></i> Beranda</a>
            <a href="<?php echo new moodle_url('/course/index.php'); ?>"><i class="fa fa-book"></i> Kursus</a>
            <a href="<?php echo new moodle_url('/calendar/view.php'); ?>"><i class="fa fa-calendar"></i> Kalender</a>
            <a href="<?php echo new moodle_url('/message/index.php'); ?>"><i class="fa fa-envelope"></i> Pesan</a>
        </nav>
        <?php endif; ?>

        <div class="tb-topbar-right">

            <?php if ($tb_editurl): ?>
            <a href="<?php echo $tb_editurl->out(false); ?>" class="tb-edit-btn" title="<?php echo $tb_editing ? 'Matikan Edit' : 'Mode Edit'; ?>">
                <span class="tb-edit-label">Edit mode</span>
                <span class="tb-edit-toggle <?php echo $tb_editing ? 'on' : ''; ?>">
                    <span class="tb-edit-knob"></span>
                </span>
            </a>
            <?php endif; ?>

            <?php if (isloggedin()): ?>
            <a href="<?php echo new moodle_url('/message/index.php'); ?>" class="tb-icon-btn" title="Notifikasi">
                <i class="fa fa-bell"></i>
            </a>
            <div class="tb-user-menu">
                <div class="tb-avatar <?php echo !empty($tb_is_admin) ? 'tb-avatar-admin' : ''; ?>"
                     onclick="tbToggleDropdown('tb-nav-userdrop')"
                     title="<?php echo fullname($USER); ?>">
                    <?php echo strtoupper(
                        substr($USER->firstname ?? 'U', 0, 1) .
                        substr($USER->lastname  ?? '', 0, 1)
                    ); ?>
                </div>
                <div class="tb-user-dropdown" id="tb-nav-userdrop">
                    <div class="tb-user-info">
                        <strong><?php echo fullname($USER); ?></strong>
                        <span><?php echo s($USER->email); ?></span>
                    </div>
                    <a href="<?php echo new moodle_url('/user/profile.php', ['id' => $USER->id]); ?>">
                        <i class="fa fa-user"></i> Profil Saya
                    </a>
                    <a href="<?php echo new moodle_url('/user/preferences.php'); ?>">
                        <i class="fa fa-cog"></i> Pengaturan
                    </a>
                    <?php if (is_siteadmin()): ?>
                    <a href="<?php echo new moodle_url('/admin/index.php'); ?>">
                        <i class="fa fa-shield"></i> Admin Panel
                    </a>
                    <?php endif; ?>
                    <div class="tb-dropdown-divider"></div>
                    <a href="<?php echo new moodle_url('/login/logout.php', ['sesskey' => sesskey()]); ?>" class="tb-logout">
                        <i class="fa fa-sign-out"></i> Keluar
                    </a>
                </div>
            </div>
            <?php else: ?>
            <a href="<?php echo new moodle_url('/login/index.php'); ?>" class="tb-btn-login">Masuk</a>
            <?php endif; ?>

        </div>
    </div>
</header>