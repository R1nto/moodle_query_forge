<?php
// mod_sqlarena/lib.php  — Moodle 5.1 / PHP 8.2+
declare(strict_types=1);
defined('MOODLE_INTERNAL') || die();

function sqlarena_add_instance(stdClass $data, ?moodleform $mform = null): int {
    global $DB;
    $data->timecreated  = time();
    $data->timemodified = time();
    $data->id = $DB->insert_record('sqlarena', $data);
    sqlarena_grade_item_update($data);
    return (int)$data->id;
}

function sqlarena_update_instance(stdClass $data, ?moodleform $mform = null): bool {
    global $DB;
    $data->timemodified = time();
    $data->id = $data->instance;
    $DB->update_record('sqlarena', $data);
    sqlarena_grade_item_update($data);
    return true;
}

function sqlarena_delete_instance(int $id): bool {
    global $DB;
    if (!$instance = $DB->get_record('sqlarena', ['id' => $id])) return false;
    sqlarena_grade_item_delete($instance);
    $DB->delete_records('sqlarena_attempts',    ['arenaid' => $id]);
    $DB->delete_records('sqlarena_leaderboard', ['arenaid' => $id]);
    $DB->delete_records('sqlarena_challenges',  ['arenaid' => $id]);
    $DB->delete_records('sqlarena', ['id' => $id]);
    return true;
}

function sqlarena_grade_item_update(stdClass $sqlarena, array|string|null $grades = null): int {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');
    $params = ['itemname' => $sqlarena->name, 'gradetype' => GRADE_TYPE_VALUE, 'grademax' => 100, 'grademin' => 0];
    if ($grades === 'reset') { $params['reset'] = true; $grades = null; }
    return grade_update('mod/sqlarena', $sqlarena->course, 'mod', 'sqlarena', $sqlarena->id, 0, $grades, $params);
}

function sqlarena_grade_item_delete(stdClass $sqlarena): int {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');
    return grade_update('mod/sqlarena', $sqlarena->course, 'mod', 'sqlarena', $sqlarena->id, 0, null, ['deleted' => 1]);
}

function sqlarena_supports(string $feature): ?bool {
    return match($feature) {
        FEATURE_GRADE_HAS_GRADE         => true,
        FEATURE_BACKUP_MOODLE2          => true,
        FEATURE_SHOW_DESCRIPTION        => true,
        FEATURE_MOD_INTRO               => true,
        FEATURE_COMPLETION_TRACKS_VIEWS => true,
        FEATURE_MOD_PURPOSE             => true,
        default                         => null,
    };
}

function sqlarena_get_purpose(): string {
    return MOD_PURPOSE_ASSESSMENT;
}

/**
 * Update leaderboard setelah attempt berhasil.
 */
function sqlarena_update_leaderboard(int $arenaid, int $userid): void {
    global $DB;

    $total = (int)$DB->get_field_sql(
        "SELECT COALESCE(SUM(points_earned),0) FROM {sqlarena_attempts}
          WHERE arenaid=? AND userid=? AND is_correct=1",
        [$arenaid, $userid]
    );

    $correct = $DB->count_records('sqlarena_attempts',
        ['arenaid' => $arenaid, 'userid' => $userid, 'is_correct' => 1]);

    $now      = time();
    $existing = $DB->get_record('sqlarena_leaderboard', ['arenaid' => $arenaid, 'userid' => $userid]);

    if ($existing) {
        $existing->total_points   = $total;
        $existing->challenges_ok  = $correct;
        $existing->timemodified   = $now;
        $DB->update_record('sqlarena_leaderboard', $existing);
    } else {
        $DB->insert_record('sqlarena_leaderboard', (object)[
            'arenaid'       => $arenaid,
            'userid'        => $userid,
            'total_points'  => $total,
            'challenges_ok' => $correct,
            'streak'        => 0,
            'rank_position' => 0,
            'timemodified'  => $now,
        ]);
    }

    // Recalculate rank — gunakan subquery portabel (kompatibel MySQL 8 & MariaDB 10.6+)
    $leaders = $DB->get_records_sql(
        "SELECT userid, total_points FROM {sqlarena_leaderboard}
          WHERE arenaid=? ORDER BY total_points DESC",
        [$arenaid]
    );
    $rank = 1;
    foreach ($leaders as $row) {
        $DB->set_field('sqlarena_leaderboard', 'rank_position', $rank,
            ['arenaid' => $arenaid, 'userid' => $row->userid]);
        $rank++;
    }
}
