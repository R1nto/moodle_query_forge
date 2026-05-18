<?php
// mod_schemaforge/grading.php
require_once('../../config.php');
require_once($CFG->dirroot . '/mod/schemaforge/lib.php');

$cmid   = required_param('id', PARAM_INT);
$subid  = optional_param('subid', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

list($course, $cm) = get_course_and_cm_from_cmid($cmid, 'schemaforge');
$schemaforge = $DB->get_record('schemaforge', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/schemaforge:grade', $context);

$PAGE->set_url('/mod/schemaforge/grading.php', ['id' => $cmid]);
$PAGE->set_title('Penilaian — ' . format_string($schemaforge->name));
$PAGE->set_heading(format_string($course->fullname));

// Proses save nilai dari guru
if ($action === 'savemark' && confirm_sesskey()) {
    $sid      = required_param('subid', PARAM_INT);
    $score    = required_param('score', PARAM_FLOAT);
    $feedback = required_param('feedback', PARAM_TEXT);

    $sub = $DB->get_record('schemaforge_submissions', ['id' => $sid], '*', MUST_EXIST);
    $sub->score        = min(100, max(0, $score));
    $sub->feedback     = $feedback;
    $sub->status       = 'graded';
    $sub->timemodified = time();
    $DB->update_record('schemaforge_submissions', $sub);

    // Update Moodle Gradebook
    require_once($CFG->libdir . '/gradelib.php');
    $grade = (object)['userid' => $sub->userid, 'rawgrade' => $sub->score];
    grade_update('mod/schemaforge', $course->id, 'mod', 'schemaforge', $cm->instance, 0, $grade);

    redirect(new moodle_url('/mod/schemaforge/grading.php', ['id' => $cmid]),
        'Nilai berhasil disimpan.', null, \core\output\notification::NOTIFY_SUCCESS);
}

// Ambil semua submission
$submissions = $DB->get_records_sql(
    "SELECT s.*, u.firstname, u.lastname, u.email
       FROM {schemaforge_submissions} s
       JOIN {user} u ON u.id = s.userid
      WHERE s.schemaforgerid = ?
   ORDER BY s.timemodified DESC",
    [$cm->instance]
);

echo $OUTPUT->header();

// ── LOGO HEADER ───────────────────────────────────────────────────────────
echo '
<div class="d-flex align-items-center gap-3 mb-3" style="border-bottom:2px solid #e9ecef;padding-bottom:14px;">
  <div style="flex-shrink:0;">' . schemaforge_get_logo_svg(48) . '</div>
  <div>
    <div style="display:flex;align-items:baseline;gap:6px;line-height:1;">
      <span style="font-size:20px;font-weight:700;color:#185FA5;letter-spacing:-0.5px;">Schema</span><span style="font-size:20px;font-weight:700;color:#EF9F27;letter-spacing:-0.5px;">Forge</span>
      <span style="font-size:11px;font-weight:500;color:#888;letter-spacing:1.5px;text-transform:uppercase;margin-left:4px;">Penilaian</span>
    </div>
    <div style="font-size:16px;font-weight:600;color:#333;margin-top:3px;">' . format_string($schemaforge->name) . '</div>
  </div>
</div>';

echo $OUTPUT->heading('📋 Daftar Submission — ' . format_string($schemaforge->name));
echo html_writer::link(new moodle_url('/mod/schemaforge/view.php', ['id' => $cmid]),
    '← Kembali ke aktivitas', ['class' => 'btn btn-sm btn-outline-secondary mb-3']);

if (empty($submissions)) {
    echo $OUTPUT->notification('Belum ada siswa yang mengumpulkan.', 'notifyinfo');
} else {
    // Tabel daftar submission
    $table = new html_table();
    $table->head = ['Siswa', 'Status', 'Skor', 'Waktu', 'Aksi'];
    $table->attributes['class'] = 'table table-hover table-bordered';

    foreach ($submissions as $sub) {
        $badge = $sub->status === 'graded' ?
            '<span class="badge bg-success">Dinilai</span>' :
            '<span class="badge bg-warning text-dark">Menunggu</span>';

        $table->data[] = [
            s($sub->firstname . ' ' . $sub->lastname),
            $badge,
            $sub->score !== null ? number_format($sub->score, 1) . '/100' : '-',
            userdate($sub->timemodified),
            html_writer::link(
                new moodle_url('/mod/schemaforge/grading.php', ['id' => $cmid, 'subid' => $sub->id]),
                'Beri Nilai', ['class' => 'btn btn-sm btn-primary']
            ),
        ];
    }
    echo html_writer::table($table);
}

// Form penilaian untuk submission tertentu
if ($subid) {
    $sub = $DB->get_record('schemaforge_submissions', ['id' => $subid], '*', MUST_EXIST);
    $student = $DB->get_record('user', ['id' => $sub->userid]);

    echo $OUTPUT->heading('Penilaian: ' . fullname($student), 4);

    // Tampilkan DDL yang digenerate siswa
    echo '<div class="card mb-3"><div class="card-header">Generated DDL Siswa</div>';
    echo '<div class="card-body"><pre style="font-size:12px;max-height:300px;overflow-y:auto;">';
    echo s($sub->generated_ddl ?: '(Tidak ada DDL)');
    echo '</pre></div></div>';

    // Form nilai
    echo '<form method="post" action="">';
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action',  'value' => 'savemark']);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'id',      'value' => $cmid]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'subid',   'value' => $subid]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);

    echo '<div class="row mb-3"><div class="col-md-3">';
    echo '<label class="form-label fw-bold">Skor (0–100)</label>';
    echo html_writer::empty_tag('input', [
        'type' => 'number', 'name' => 'score', 'class' => 'form-control',
        'min' => 0, 'max' => 100, 'value' => $sub->score ?? '',
    ]);
    echo '</div></div>';

    echo '<div class="mb-3">';
    echo '<label class="form-label fw-bold">Umpan Balik</label>';
    echo html_writer::tag('textarea', s($sub->feedback ?? ''), [
        'name' => 'feedback', 'class' => 'form-control', 'rows' => 4,
    ]);
    echo '</div>';

    echo '<button type="submit" class="btn btn-success">💾 Simpan Nilai</button>';
    echo '</form>';
}

echo $OUTPUT->footer();