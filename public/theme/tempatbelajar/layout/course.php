<?php
defined('MOODLE_INTERNAL') || die();
global $USER;

$bodyattributes = $OUTPUT->body_attributes();
$blockshtml     = $OUTPUT->blocks('side-pre');
$hasbocks       = (strpos($blockshtml, 'data-block=') !== false || $PAGE->user_is_editing());

// Course info
$course = $PAGE->course;

// Gradient & emoji by course ID
$gradients = [
    'linear-gradient(135deg,#1A3A5C,#0F2440)',
    'linear-gradient(135deg,#0F4C75,#1B262C)',
    'linear-gradient(135deg,#2C003E,#512B81)',
    'linear-gradient(135deg,#0B3D91,#1560BD)',
    'linear-gradient(135deg,#006400,#228B22)',
    'linear-gradient(135deg,#7B0D1E,#C0392B)',
    'linear-gradient(135deg,#1A1A2E,#16213E)',
];
$emojis = ['📐','⚗️','🌐','💻','🎨','🔬','📖','🏛️','🎵','⚽'];
$gradient = $gradients[$course->id % count($gradients)];
$emoji    = $emojis[$course->id % count($emojis)];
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

<!-- COURSE BANNER (only for real courses, not site course id=1) -->
<?php if ($course->id > 1): ?>
<div class="tb-course-banner" style="background:<?php echo $gradient; ?>">
    <div class="tb-course-banner-glow"></div>
    <div class="tb-course-banner-inner">
        <div class="tb-course-banner-left">
            <div class="tb-course-banner-emoji"><?php echo $emoji; ?></div>
            <div class="tb-course-banner-text">
                <?php
                // Get category name safely
                try {
                    $cat = core_course_category::get($course->category, IGNORE_MISSING);
                    $catname = $cat ? format_string($cat->name) : 'Kursus';
                } catch (Exception $e) {
                    $catname = 'Kursus';
                }
                ?>
                <div class="tb-course-banner-cat"><?php echo $catname; ?></div>
                <h1 class="tb-course-banner-title"><?php echo format_string($course->fullname); ?></h1>
                <?php if (!empty($course->summary)):
                    $summary = shorten_text(strip_tags(format_text($course->summary, $course->summaryformat)), 120);
                    if ($summary): ?>
                <p class="tb-course-banner-summary"><?php echo $summary; ?></p>
                <?php endif; endif; ?>
                <div class="tb-course-banner-breadcrumb">
                    <?php echo $OUTPUT->navbar(); ?>
                </div>
            </div>
        </div>
        <?php if ($PAGE->user_allowed_editing()):
            $editurl2 = clone($PAGE->url);
            $editurl2->param('sesskey', sesskey());
            if ($PAGE->user_is_editing()) {
                $editurl2->param('edit', 'off');
                $elabel2 = 'Matikan Edit';
                $eon2    = 'on';
            } else {
                $editurl2->param('edit', 'on');
                $elabel2 = 'Mode Edit';
                $eon2    = '';
            }
        ?>
        <div class="tb-course-banner-right">
            <a href="<?php echo $editurl2->out(false); ?>" class="tb-course-edit-toggle <?php echo $eon2; ?>">
                <span><?php echo $elabel2; ?></span>
                <span class="tb-edit-toggle <?php echo $eon2; ?>">
                    <span class="tb-edit-knob"></span>
                </span>
            </a>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php else: ?>
<!-- Non-course: just breadcrumb -->
<div class="tb-breadcrumb-bar">
    <div class="tb-breadcrumb-inner"><?php echo $OUTPUT->navbar(); ?></div>
</div>
<?php endif; ?>

<!-- EDIT MODE BANNER -->
<?php if ($PAGE->user_is_editing()):
    $offurl = clone($PAGE->url);
    $offurl->param('sesskey', sesskey());
    $offurl->param('edit', 'off');
?>
<div class="tb-editmode-banner">
    <i class="fa fa-pencil"></i>
    Mode Edit Aktif &mdash; seret aktivitas untuk memindahkannya
    <a href="<?php echo $offurl->out(false); ?>" class="tb-editmode-off">Matikan</a>
</div>
<?php endif; ?>

<!-- MAIN -->
<div class="tb-page-wrap <?php echo $hasbocks ? 'has-blocks' : ''; ?>">
    <div class="tb-content-area">
        <?php if ($course->id <= 1): echo $OUTPUT->page_heading(); endif; ?>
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

/* ── Search bar: MutationObserver + polling — inject custom UI ── */
(function() {
    var done = false;

    function injectSearchUI() {
        if (done) return;

        /* Cari form search dengan banyak selector */
        var searchWrap =
            document.getElementById('coursesearch') ||
            document.querySelector('form.searchform') ||
            document.querySelector('[data-region="course-search"]') ||
            document.querySelector('form[action*="search"]') ||
            document.querySelector('.course-search-form') ||
            document.querySelector('.searchform') ||
            document.querySelector('form[method="get"] input[name="search"]') && document.querySelector('form[method="get"]');

        if (!searchWrap) return;

        var realInput = searchWrap.querySelector &&
            (searchWrap.querySelector('input[name="search"], input[name="q"], input[type="text"], input[type="search"]') ||
             (searchWrap.tagName === 'INPUT' ? searchWrap : null));
        var realForm  = searchWrap.closest ? searchWrap.closest('form') : null;
        if (!realForm && searchWrap.tagName === 'FORM') realForm = searchWrap;
        if (!realInput && realForm) realInput = realForm.querySelector('input[name="search"], input[type="text"]');

        if (!realInput) return;

        /* Jangan inject dua kali */
        if (document.getElementById('tb-search-ui')) { done = true; return; }

        done = true;

        /* Tentukan parent untuk insert */
        var insertParent = realForm ? realForm.parentNode : searchWrap.parentNode;
        var insertBefore = realForm || searchWrap;

        /* Sembunyikan form asli */
        var hideTarget = realForm || searchWrap;
        hideTarget.style.cssText = [
            'position:absolute !important',
            'opacity:0 !important',
            'pointer-events:none !important',
            'width:1px !important',
            'height:1px !important',
            'overflow:hidden !important',
            'clip:rect(0,0,0,0) !important'
        ].join(';');

        /* Buat UI baru */
        var ui = document.createElement('div');
        ui.id = 'tb-search-ui';
        ui.innerHTML =
            '<div class="tb-sl">' +
                '<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>' +
                ' CARI KURSUS' +
            '</div>' +
            '<div class="tb-sg" id="tb-sg">' +
                '<span class="tb-si">' +
                    '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>' +
                '</span>' +
                '<input class="tb-sinput" id="tb-sinput" type="text" placeholder="Ketik nama kursus atau topik..." autocomplete="off">' +
                '<div class="tb-sdiv"></div>' +
                '<button class="tb-sbtn" type="button">' +
                    '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="2.8" stroke-linecap="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>' +
                    ' Cari' +
                '</button>' +
            '</div>' +
            '<div class="tb-schips">' +
                '<span class="tb-schip-lbl">Populer:</span>' +
                '<span class="tb-schip">💻 Basis Data</span>' +
                '<span class="tb-schip">🔬 Sains</span>' +
                '<span class="tb-schip">📐 Matematika</span>' +
                '<span class="tb-schip">🌐 Bahasa</span>' +
                '<span class="tb-schip">🎨 Desain</span>' +
            '</div>';

        insertParent.insertBefore(ui, insertBefore);

        /* Sync & submit */
        var cInput = document.getElementById('tb-sinput');
        var cBtn   = ui.querySelector('.tb-sbtn');
        var sg     = document.getElementById('tb-sg');

        /* Pre-fill dari URL jika ada */
        try {
            var urlParams = new URLSearchParams(window.location.search);
            var q = urlParams.get('search') || urlParams.get('q');
            if (q) cInput.value = q;
        } catch(e) {}

        function doSearch() {
            var val = cInput.value.trim();
            if (!val) { cInput.focus(); return; }
            realInput.value = val;
            if (realForm) {
                try { realForm.submit(); } catch(e) {
                    window.location.href = '?search=' + encodeURIComponent(val);
                }
            } else {
                window.location.href = '?search=' + encodeURIComponent(val);
            }
        }

        cInput.addEventListener('keydown', function(e) { if (e.key === 'Enter') doSearch(); });
        cBtn.addEventListener('click', doSearch);

        cInput.addEventListener('focus', function() { sg && sg.classList.add('focused'); });
        cInput.addEventListener('blur',  function() { sg && sg.classList.remove('focused'); });

        /* Chips */
        ui.querySelectorAll('.tb-schip').forEach(function(chip) {
            chip.addEventListener('click', function() {
                cInput.value = this.textContent.replace(/^\S+\s/, '');
                cInput.focus();
            });
        });
    }

    /* Jalankan segera */
    injectSearchUI();

    /* Polling 10x setiap 200ms — total 2 detik */
    var tries = 0;
    var poller = setInterval(function() {
        tries++;
        injectSearchUI();
        if (done || tries >= 10) clearInterval(poller);
    }, 200);

    /* DOMContentLoaded backup */
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', injectSearchUI);
    }

    /* MutationObserver backup */
    if (window.MutationObserver) {
        var observer = new MutationObserver(function() {
            injectSearchUI();
            if (done) observer.disconnect();
        });
        observer.observe(document.body || document.documentElement, {
            childList: true, subtree: true
        });
    }
})();


</script>
</body>
</html>