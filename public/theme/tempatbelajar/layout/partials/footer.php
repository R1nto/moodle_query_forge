<?php
// layout/partials/footer.php
defined('MOODLE_INTERNAL') || die();
global $CFG;
?>
<footer class="tb-footer <?php echo !empty($tb_is_admin) ? 'tb-admin-footer' : ''; ?>">

    <!-- Main 3-column grid -->
    <div class="tb-footer-inner">

        <!-- Col 1: Brand -->
        <div class="tb-footer-brand">
            <strong>🎓 Tempat Belajar</strong>
            <span>Platform pembelajaran modern berbasis Moodle 5.1 — dirancang untuk generasi masa depan yang siap belajar kapan saja dan di mana saja.</span>
            <div class="tb-footer-badges">
                <span class="tb-footer-badge">⚡ Moodle 5.1</span>
                <span class="tb-footer-badge">🔒 Aman</span>
                <span class="tb-footer-badge">📱 Responsif</span>
            </div>
        </div>

        <!-- Col 2: Navigasi -->
        <div class="tb-footer-col">
            <div class="tb-footer-col-title">Navigasi</div>
            <div class="tb-footer-links">
                <a href="<?php echo new moodle_url('/'); ?>">Beranda</a>
                <a href="<?php echo new moodle_url('/course/index.php'); ?>">Semua Kursus</a>
                <a href="<?php echo new moodle_url('/calendar/view.php'); ?>">Kalender</a>
                <a href="<?php echo new moodle_url('/message/index.php'); ?>">Pesan</a>
                <?php if (isloggedin()): ?>
                <a href="<?php echo new moodle_url('/user/profile.php', ['id' => $USER->id]); ?>">Profil Saya</a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Col 3: Admin / Sistem -->
        <div class="tb-footer-col">
            <div class="tb-footer-col-title">Sistem</div>
            <div class="tb-footer-links">
                <?php if (is_siteadmin()): ?>
                <a href="<?php echo new moodle_url('/admin/index.php'); ?>">Admin Panel</a>
                <a href="<?php echo new moodle_url('/admin/plugins.php'); ?>">Plugin</a>
                <a href="<?php echo new moodle_url('/report/overview/index.php'); ?>">Laporan</a>
                <?php else: ?>
                <a href="<?php echo new moodle_url('/user/preferences.php'); ?>">Preferensi</a>
                <a href="<?php echo new moodle_url('/grade/report/mygrades/index.php'); ?>">Nilai Saya</a>
                <?php endif; ?>
                <a href="<?php echo new moodle_url('/login/logout.php', ['sesskey' => sesskey()]); ?>">Keluar</a>
            </div>
        </div>

    </div>

    <!-- Bottom bar -->
    <div class="tb-footer-bottom">
        <div class="tb-footer-copy">
            &copy; <?php echo date('Y'); ?> Tempat Belajar &mdash; All rights reserved
        </div>
        <div class="tb-footer-tagline">
            Dibuat dengan ❤️ untuk pendidikan Indonesia
        </div>
    </div>

</footer>