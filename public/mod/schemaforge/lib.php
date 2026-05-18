<?php
// mod_schemaforge/lib.php
// Moodle 5.1 kompatibel: PHP 8.2+, Hooks API, typed properties
declare(strict_types=1);
defined('MOODLE_INTERNAL') || die();

/**
 * Tambahkan instance SchemaForge ke course.
 */
function schemaforge_add_instance(stdClass $data, ?moodleform $mform = null): int {
    global $DB;
    $data->timecreated  = time();
    $data->timemodified = time();
    $data->id = $DB->insert_record('schemaforge', $data);
    schemaforge_grade_item_update($data);
    return (int)$data->id;
}

/**
 * Update instance SchemaForge.
 */
function schemaforge_update_instance(stdClass $data, ?moodleform $mform = null): bool {
    global $DB;
    $data->timemodified = time();
    $data->id = $data->instance;
    $DB->update_record('schemaforge', $data);
    schemaforge_grade_item_update($data);
    return true;
}

/**
 * Hapus instance SchemaForge.
 */
function schemaforge_delete_instance(int $id): bool {
    global $DB;
    if (!$instance = $DB->get_record('schemaforge', ['id' => $id])) {
        return false;
    }
    schemaforge_grade_item_delete($instance);
    $DB->delete_records('schemaforge_submissions', ['schemaforgerid' => $id]);
    $DB->delete_records('schemaforge', ['id' => $id]);
    return true;
}

/**
 * Update/buat grade item di Gradebook Moodle.
 */
function schemaforge_grade_item_update(stdClass $schemaforge, array|string|null $grades = null): int {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');

    $params = [
        'itemname' => $schemaforge->name,
        'gradetype' => GRADE_TYPE_VALUE,
        'grademax'  => 100,
        'grademin'  => 0,
    ];

    if ($grades === 'reset') {
        $params['reset'] = true;
        $grades = null;
    }

    return grade_update(
        'mod/schemaforge',
        $schemaforge->course,
        'mod',
        'schemaforge',
        $schemaforge->id,
        0,
        $grades,
        $params
    );
}

/**
 * Hapus grade item dari Gradebook.
 */
function schemaforge_grade_item_delete(stdClass $schemaforge): int {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');
    return grade_update(
        'mod/schemaforge',
        $schemaforge->course,
        'mod',
        'schemaforge',
        $schemaforge->id,
        0,
        null,
        ['deleted' => 1]
    );
}

/**
 * Kembalikan fitur yang didukung plugin ini.
 * Moodle 5.1: gunakan FEATURE_MOD_PURPOSE untuk kategorisasi aktivitas
 */
function schemaforge_supports(string $feature): ?bool {
    return match($feature) {
        FEATURE_GRADE_HAS_GRADE         => true,
        FEATURE_BACKUP_MOODLE2          => true,
        FEATURE_SHOW_DESCRIPTION        => true,
        FEATURE_MOD_INTRO               => true,
        FEATURE_COMPLETION_TRACKS_VIEWS => true,
        FEATURE_MOD_PURPOSE             => true,  // Moodle 5.x
        default                         => null,
    };
}

/**
 * Moodle 5.1: Daftarkan activity purpose untuk kategorisasi di course page.
 */
function schemaforge_get_purpose(): string {
    return MOD_PURPOSE_ASSESSMENT;
}

/**
 * Kembalikan info tambahan untuk course module (ikon, badge, dll).
 * Moodle menggunakan ini untuk menampilkan ikon di course page.
 */
function schemaforge_get_coursemodule_info(stdClass $coursemodule): cached_cm_info {
    global $DB;

    $info = new cached_cm_info();

    $schemaforge = $DB->get_record('schemaforge', ['id' => $coursemodule->instance], 'id, name, duedate');
    if (!$schemaforge) {
        return $info;
    }

    // Simpan customdata agar view.php bisa membacanya
    $info->customdata = json_encode([
        'duedate' => $schemaforge->duedate ?? 0,
    ]);

    return $info;
}

/**
 * Kembalikan SVG logo SchemaForge sebagai string.
 * Dipanggil dari view.php dan grading.php untuk menampilkan ikon bermerek.
 *
 * @param int $size  Ukuran dalam pixel (default: 48)
 * @return string    SVG HTML string
 */
function schemaforge_get_logo_svg(int $size = 48): string {
    return '
<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 56 56" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="SchemaForge logo">
  <title>SchemaForge</title>
  <rect x="0" y="0" width="56" height="56" rx="12" fill="#185FA5"/>
  <rect x="0" y="0" width="56" height="28" rx="12" fill="#378ADD" opacity="0.35"/>
  <rect x="0" y="24" width="56" height="4" fill="#378ADD" opacity="0.1"/>
  <rect x="4" y="5" width="20" height="18" rx="3" fill="#E6F1FB" stroke="#B5D4F4" stroke-width="1"/>
  <rect x="4" y="5" width="20" height="7" rx="3" fill="#378ADD"/>
  <rect x="4" y="9" width="20" height="3" fill="#378ADD"/>
  <text x="14" y="11" text-anchor="middle" font-family="Segoe UI,sans-serif" font-size="3.5" font-weight="700" fill="#fff">ENTITY</text>
  <rect x="32" y="5" width="20" height="18" rx="3" fill="#FAEEDA" stroke="#FAC775" stroke-width="1"/>
  <rect x="34" y="7" width="16" height="14" rx="2" fill="none" stroke="#FAC775" stroke-width="0.8"/>
  <rect x="32" y="5" width="20" height="7" rx="3" fill="#EF9F27"/>
  <rect x="32" y="9" width="20" height="3" fill="#EF9F27"/>
  <text x="42" y="11" text-anchor="middle" font-family="Segoe UI,sans-serif" font-size="3.5" font-weight="700" fill="#fff">WEAK</text>
  <polygon points="28,32 38,38 28,44 18,38" fill="#EAF3DE" stroke="#639922" stroke-width="1.2"/>
  <text x="28" y="40" text-anchor="middle" font-family="Segoe UI,sans-serif" font-size="3.5" font-weight="700" fill="#3B6D11">REL</text>
  <line x1="14" y1="23" x2="22" y2="34" stroke="#B5D4F4" stroke-width="0.8" stroke-dasharray="2,1.5"/>
  <line x1="42" y1="23" x2="34" y2="34" stroke="#FAC775" stroke-width="0.8" stroke-dasharray="2,1.5"/>
  <text x="17" y="30" font-family="Segoe UI,sans-serif" font-size="5" font-weight="700" fill="#fff">1</text>
  <text x="36" y="30" font-family="Segoe UI,sans-serif" font-size="5" font-weight="700" fill="#fff">N</text>
  <ellipse cx="12" cy="51" rx="10" ry="4.5" fill="#E6F1FB" stroke="#185FA5" stroke-width="1"/>
  <text x="12" y="52.5" text-anchor="middle" font-family="Segoe UI,sans-serif" font-size="3" fill="#185FA5" font-weight="700" text-decoration="underline">pk</text>
  <line x1="12" y1="46.5" x2="19" y2="44" stroke="#185FA5" stroke-width="0.7"/>
  <ellipse cx="44" cy="51" rx="10" ry="4.5" fill="#F1EFE8" stroke="#888780" stroke-width="1"/>
  <ellipse cx="44" cy="51" rx="7" ry="3" fill="none" stroke="#888780" stroke-width="0.7"/>
  <text x="44" y="52.5" text-anchor="middle" font-family="Segoe UI,sans-serif" font-size="3" fill="#5F5E5A">mv</text>
  <line x1="44" y1="46.5" x2="37" y2="44" stroke="#888780" stroke-width="0.7"/>
</svg>';
}