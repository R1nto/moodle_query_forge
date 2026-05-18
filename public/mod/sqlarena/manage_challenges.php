<?php
// mod_sqlarena/manage_challenges.php
require_once('../../config.php');

$cmid   = required_param('id',     PARAM_INT);
$action = optional_param('action', 'list', PARAM_ALPHA);
$cid    = optional_param('cid',    0,      PARAM_INT);

list($course, $cm) = get_course_and_cm_from_cmid($cmid, 'sqlarena');
$arena = $DB->get_record('sqlarena', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/sqlarena:managechallenges', $context);

$PAGE->set_url('/mod/sqlarena/manage_challenges.php', ['id' => $cmid]);
$PAGE->set_title('Kelola Soal — ' . format_string($arena->name));
$PAGE->set_heading(format_string($course->fullname));

// Proses form simpan soal
if ($action === 'save' && confirm_sesskey()) {
    $data = (object)[
        'arenaid'         => $arena->id,
        'level'           => required_param('level',      PARAM_ALPHA),
        'difficulty'      => required_param('difficulty', PARAM_INT),
        'title'           => required_param('title',      PARAM_TEXT),
        'description'     => required_param('description',PARAM_RAW),
        'schema_setup'    => optional_param('schema_setup',    '', PARAM_RAW),
        'expected_query'  => optional_param('expected_query',  '', PARAM_RAW),
        'expected_result' => optional_param('expected_result', '[]', PARAM_RAW),
        'hint'            => optional_param('hint', '', PARAM_TEXT),
        'points'          => required_param('points', PARAM_INT),
        'timecreated'     => time(),
    ];

    if ($cid) {
        $data->id = $cid;
        $DB->update_record('sqlarena_challenges', $data);
        $msg = 'Soal berhasil diperbarui.';
    } else {
        $DB->insert_record('sqlarena_challenges', $data);
        $msg = 'Soal berhasil ditambahkan.';
    }

    redirect(new moodle_url('/mod/sqlarena/manage_challenges.php', ['id' => $cmid]), $msg,
        null, \core\output\notification::NOTIFY_SUCCESS);
}

// Hapus soal
if ($action === 'delete' && $cid && confirm_sesskey()) {
    $DB->delete_records('sqlarena_challenges',  ['id' => $cid, 'arenaid' => $arena->id]);
    $DB->delete_records('sqlarena_attempts',    ['challengeid' => $cid]);
    redirect(new moodle_url('/mod/sqlarena/manage_challenges.php', ['id' => $cmid]),
        'Soal berhasil dihapus.', null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading('⚙️ Kelola Soal — ' . format_string($arena->name));
echo html_writer::link(new moodle_url('/mod/sqlarena/view.php', ['id' => $cmid]),
    '← Kembali ke Arena', ['class' => 'btn btn-sm btn-outline-secondary mb-3']);

// Form tambah/edit soal
if ($action === 'add' || $action === 'edit') {
    $ch = $cid ? $DB->get_record('sqlarena_challenges', ['id' => $cid], '*', MUST_EXIST) : null;

    echo '<div class="card mb-4"><div class="card-header fw-bold">';
    echo $ch ? '✏️ Edit Soal' : '➕ Tambah Soal Baru';
    echo '</div><div class="card-body">';
    echo '<form method="post">';
    echo html_writer::empty_tag('input', ['type'=>'hidden','name'=>'action',  'value'=>'save']);
    echo html_writer::empty_tag('input', ['type'=>'hidden','name'=>'id',      'value'=>$cmid]);
    echo html_writer::empty_tag('input', ['type'=>'hidden','name'=>'cid',     'value'=>$cid]);
    echo html_writer::empty_tag('input', ['type'=>'hidden','name'=>'sesskey', 'value'=>sesskey()]);

    $f = fn($name, $default='') => s($ch->$name ?? $default);

    echo '<div class="row mb-3">
      <div class="col-md-4">
        <label class="form-label fw-bold">Level SQL</label>
        <select name="level" class="form-select">
          <option value="DDL" ' . (($ch->level??'')==='DDL'?'selected':'') . '>🏗️ DDL</option>
          <option value="DML" ' . (($ch->level??'')==='DML'?'selected':'') . '>✏️ DML</option>
          <option value="DCL" ' . (($ch->level??'')==='DCL'?'selected':'') . '>🔐 DCL</option>
        </select>
      </div>
      <div class="col-md-4">
        <label class="form-label fw-bold">Tingkat Kesulitan</label>
        <select name="difficulty" class="form-select">
          <option value="1" ' . (($ch->difficulty??1)==1?'selected':'') . '>🟢 Mudah</option>
          <option value="2" ' . (($ch->difficulty??1)==2?'selected':'') . '>🟡 Sedang</option>
          <option value="3" ' . (($ch->difficulty??1)==3?'selected':'') . '>🔴 Sulit</option>
        </select>
      </div>
      <div class="col-md-4">
        <label class="form-label fw-bold">Poin</label>
        <input type="number" name="points" class="form-control" value="' . $f('points', '10') . '" min="1" max="100">
      </div>
    </div>';

    echo '<div class="mb-3">
      <label class="form-label fw-bold">Judul Soal</label>
      <input type="text" name="title" class="form-control" value="' . $f('title') . '" required>
    </div>';

    echo '<div class="mb-3">
      <label class="form-label fw-bold">Deskripsi Soal</label>
      <textarea name="description" class="form-control" rows="4" required>' . $f('description') . '</textarea>
    </div>';

    echo '<div class="mb-3">
      <label class="form-label fw-bold">Schema Setup SQL <small class="text-muted">(CREATE TABLE + INSERT data untuk soal ini)</small></label>
      <textarea name="schema_setup" class="form-control font-monospace" rows="6">' . $f('schema_setup') . '</textarea>
    </div>';

    echo '<div class="mb-3">
      <label class="form-label fw-bold">Query Jawaban yang Benar</label>
      <textarea name="expected_query" class="form-control font-monospace" rows="4">' . $f('expected_query') . '</textarea>
    </div>';

    echo '<div class="mb-3">
      <label class="form-label fw-bold">Hasil yang Diharapkan (JSON) <small class="text-muted">Untuk soal DML</small></label>
      <textarea name="expected_result" class="form-control font-monospace" rows="3">' . $f('expected_result', '[]') . '</textarea>
    </div>';

    echo '<div class="mb-3">
      <label class="form-label fw-bold">Petunjuk (Hint) <small class="text-muted">Opsional</small></label>
      <input type="text" name="hint" class="form-control" value="' . $f('hint') . '">
    </div>';

    echo '<button type="submit" class="btn btn-success">💾 Simpan Soal</button> ';
    echo html_writer::link(new moodle_url('/mod/sqlarena/manage_challenges.php', ['id' => $cmid]),
        'Batal', ['class' => 'btn btn-outline-secondary']);
    echo '</form></div></div>';
}

// Daftar soal per level
echo html_writer::link(
    new moodle_url('/mod/sqlarena/manage_challenges.php', ['id' => $cmid, 'action' => 'add']),
    '➕ Tambah Soal Baru', ['class' => 'btn btn-primary mb-3']
);

foreach (['DDL', 'DML', 'DCL'] as $lvl) {
    $challenges = $DB->get_records('sqlarena_challenges',
        ['arenaid' => $arena->id, 'level' => $lvl], 'difficulty ASC, id ASC');

    echo '<h5>' . ['DDL'=>'🏗️','DML'=>'✏️','DCL'=>'🔐'][$lvl] . ' ' . $lvl . '</h5>';

    if (empty($challenges)) {
        echo '<p class="text-muted small">Belum ada soal untuk level ini.</p>';
        continue;
    }

    $table = new html_table();
    $table->head = ['Judul', 'Kesulitan', 'Poin', 'Aksi'];
    $table->attributes['class'] = 'table table-bordered table-sm';

    foreach ($challenges as $ch) {
        $diff = ['1'=>'🟢 Mudah','2'=>'🟡 Sedang','3'=>'🔴 Sulit'][$ch->difficulty] ?? '-';
        $editUrl   = new moodle_url('/mod/sqlarena/manage_challenges.php',
            ['id'=>$cmid,'action'=>'edit','cid'=>$ch->id]);
        $deleteUrl = new moodle_url('/mod/sqlarena/manage_challenges.php',
            ['id'=>$cmid,'action'=>'delete','cid'=>$ch->id,'sesskey'=>sesskey()]);

        $table->data[] = [
            s($ch->title),
            $diff,
            $ch->points . ' pts',
            html_writer::link($editUrl,   '✏️ Edit',   ['class'=>'btn btn-sm btn-outline-primary me-1']) .
            html_writer::link($deleteUrl, '🗑 Hapus', ['class'=>'btn btn-sm btn-outline-danger',
                'onclick'=>"return confirm('Hapus soal ini?')"]),
        ];
    }
    echo html_writer::table($table);
}

echo $OUTPUT->footer();
