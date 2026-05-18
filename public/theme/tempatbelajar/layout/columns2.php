<?php
defined('MOODLE_INTERNAL') || die();
global $USER;

$bodyattributes = $OUTPUT->body_attributes();
$blockshtml     = $OUTPUT->blocks('side-pre');
$hasbocks       = (strpos($blockshtml, 'data-block=') !== false || $PAGE->user_is_editing());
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

<!-- BREADCRUMB -->
<div class="tb-breadcrumb-bar">
    <div class="tb-breadcrumb-inner">
        <?php echo $OUTPUT->navbar(); ?>
    </div>
</div>

<!-- EDIT MODE BANNER -->
<?php if ($PAGE->user_is_editing()):
    $offurl = clone($PAGE->url);
    $offurl->param('sesskey', sesskey());
    $offurl->param('edit', 'off');
?>
<div class="tb-editmode-banner">
    <i class="fa fa-pencil"></i>
    Mode Edit Aktif &mdash; seret blok untuk memindahkannya
    <a href="<?php echo $offurl->out(false); ?>" class="tb-editmode-off">Matikan</a>
</div>
<?php endif; ?>

<!-- MAIN -->
<div class="tb-page-wrap <?php echo $hasbocks ? 'has-blocks' : ''; ?>">
    <div class="tb-content-area">
        <?php echo $OUTPUT->page_heading(); ?>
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

        /* ── Cari .tb-content-area sebagai parent target ── */
        var contentArea =
            document.querySelector('.tb-content-area') ||
            document.querySelector('#region-main') ||
            document.querySelector('[role="main"]') ||
            document.querySelector('main') ||
            (realForm ? realForm.parentNode : searchWrap.parentNode);

        /* Insert UI di awal .tb-content-area, sebelum elemen pertamanya */
        var insertParent = contentArea;
        var insertBefore = contentArea.firstChild;

        /* Sembunyikan form asli (tetap di DOM untuk submit) */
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

/* ── Course card enrichment — inject badge, chip, cat tag ── */
(function() {
    var catColors = [
        { bg: 'rgba(92,124,250,0.18)', color: '#3D5EDB' },
        { bg: 'rgba(255,107,107,0.18)', color: '#C0392B' },
        { bg: 'rgba(167,139,250,0.18)', color: '#7C3AED' },
        { bg: 'rgba(78,205,196,0.18)',  color: '#0E8A7A' },
        { bg: 'rgba(92,124,250,0.15)',  color: '#1D6FBF' },
        { bg: 'rgba(243,104,224,0.15)', color: '#9C1B8E' },
    ];
    var catLabels = ['Teknologi','Sains','Matematika','Bahasa','Desain','Sejarah','Ekonomi','Biologi','Fisika','Sastra'];
    var chipLabels = ['12 Modul','8 Modul','16 Modul','10 Modul','6 Modul','14 Modul'];

    var boxes = document.querySelectorAll('.courses .coursebox, div.coursebox');
    boxes.forEach(function(box, i) {
        var imgWrap = box.querySelector('.courseimage');
        var info    = box.querySelector('.info');
        if (!imgWrap || !info) return;

        var ci = i % 6;
        var cc = catColors[ci];

        /* Badge "Kursus" frosted glass di sudut kiri atas gambar */
        if (!imgWrap.querySelector('.tb-cb-badge')) {
            var badge = document.createElement('span');
            badge.className = 'tb-cb-badge';
            badge.textContent = '📚 Kursus';
            imgWrap.appendChild(badge);
        }

        /* Chip modul di sudut kanan bawah gambar */
        if (!imgWrap.querySelector('.tb-cb-chip')) {
            var chip = document.createElement('span');
            chip.className = 'tb-cb-chip';
            chip.innerHTML = '▶ ' + chipLabels[i % chipLabels.length];
            imgWrap.appendChild(chip);
        }

        /* Tag kategori berwarna di dalam info (sebelum judul) */
        if (!info.querySelector('.tb-cb-cat')) {
            var catTag = document.createElement('span');
            catTag.className = 'tb-cb-cat';
            catTag.style.background = cc.bg;
            catTag.style.color = cc.color;
            catTag.textContent = catLabels[i % catLabels.length];
            var firstChild = info.firstChild;
            info.insertBefore(catTag, firstChild);
        }
    });
})();
</script>
</body>
</html>