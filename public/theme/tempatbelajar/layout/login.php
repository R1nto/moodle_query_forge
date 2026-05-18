<?php
defined('MOODLE_INTERNAL') || die();
$bodyattributes = $OUTPUT->body_attributes();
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

<div class="tb-login-wrap">

    <!-- LEFT PANEL -->
    <div class="tb-login-left">
        <div class="tb-blob tb-blob-1"></div>
        <div class="tb-blob tb-blob-2"></div>
        <div class="tb-blob tb-blob-3"></div>
        <div class="tb-bubble tb-bubble-a">📐</div>
        <div class="tb-bubble tb-bubble-b">🔬</div>
        <div class="tb-bubble tb-bubble-c">🎨</div>
        <div class="tb-bubble tb-bubble-d">💡</div>
        <div class="tb-bubble tb-bubble-e">🌍</div>

        <div class="tb-login-content">
            <div class="tb-login-brand">
                <div class="tb-login-logo-wrap">
                    <svg width="52" height="52" viewBox="0 0 52 52" fill="none">
                        <rect width="52" height="52" rx="16" fill="rgba(255,255,255,0.18)"/>
                        <rect x="1.5" y="1.5" width="49" height="49" rx="15" stroke="rgba(255,255,255,0.28)" stroke-width="1"/>
                        <path d="M26 11L41 19.5V32.5L26 41L11 32.5V19.5L26 11Z" fill="white" fill-opacity="0.95"/>
                        <path d="M26 17L35 22V30L26 35L17 30V22L26 17Z" fill="#FF6B6B" fill-opacity="0.75"/>
                        <circle cx="26" cy="26" r="4" fill="white"/>
                    </svg>
                </div>
                <h1 class="tb-site-name">Tempat Belajar</h1>
                <p class="tb-site-tagline">Platform pembelajaran modern untuk generasi masa depan 🚀</p>
            </div>

            <div class="tb-login-stats">
                <div class="tb-login-stat">
                    <span class="tb-login-stat-num">500+</span>
                    <span class="tb-login-stat-lbl">Materi</span>
                </div>
                <div class="tb-login-stat-div"></div>
                <div class="tb-login-stat">
                    <span class="tb-login-stat-num">1.2K</span>
                    <span class="tb-login-stat-lbl">Siswa</span>
                </div>
                <div class="tb-login-stat-div"></div>
                <div class="tb-login-stat">
                    <span class="tb-login-stat-num">98%</span>
                    <span class="tb-login-stat-lbl">Kepuasan</span>
                </div>
            </div>

            <div class="tb-features">
                <div class="tb-feature-item">
                    <div class="tb-feature-icon" style="background:rgba(255,107,107,0.22);">📚</div>
                    <div>
                        <div class="tb-feature-title">Materi Lengkap &amp; Terstruktur</div>
                        <div class="tb-feature-desc">Video, modul, kuis dalam satu tempat</div>
                    </div>
                </div>
                <div class="tb-feature-item">
                    <div class="tb-feature-icon" style="background:rgba(78,205,196,0.22);">📊</div>
                    <div>
                        <div class="tb-feature-title">Pantau Perkembangan</div>
                        <div class="tb-feature-desc">Lacak kemajuan belajar secara real-time</div>
                    </div>
                </div>
                <div class="tb-feature-item">
                    <div class="tb-feature-icon" style="background:rgba(255,230,109,0.22);">🏆</div>
                    <div>
                        <div class="tb-feature-title">Raih Sertifikat &amp; Prestasi</div>
                        <div class="tb-feature-desc">Penghargaan digital yang bisa dibagikan</div>
                    </div>
                </div>
            </div>

            <div class="tb-login-footer-text">
                &copy; <?php echo date('Y'); ?> Tempat Belajar &middot; Dibuat dengan ❤️ untuk pendidikan
            </div>
        </div>
    </div>

    <!-- RIGHT PANEL -->
    <div class="tb-login-right">
        <div class="tb-login-card">
            <div class="tb-login-card-header">
                <div class="tb-login-wave">👋</div>
                <h2>Selamat Datang!</h2>
                <p>Masuk ke akun kamu dan mulai belajar hari ini</p>
            </div>
            <div class="tb-login-form-wrap">
                <?php echo $OUTPUT->main_content(); ?>
            </div>
            <?php if (!empty($CFG->registerauth)): ?>
            <div class="tb-login-register">
                Belum punya akun?
                <a href="<?php echo new moodle_url('/login/signup.php'); ?>">Daftar gratis &rarr;</a>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php echo $OUTPUT->standard_end_of_body_html(); ?>
</body>
</html>
