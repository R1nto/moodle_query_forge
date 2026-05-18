<?php
// mod_sqlarena/classes/external/run_query.php
// Moodle 5.1: Namespaced external class — SQL Judge Engine
declare(strict_types=1);
namespace mod_sqlarena\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

require_once(__DIR__ . '/../../lib.php');

class run_query extends external_api {

    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid'        => new external_value(PARAM_INT, 'Course module ID'),
            'challengeid' => new external_value(PARAM_INT, 'Challenge ID'),
            'query'       => new external_value(PARAM_RAW, 'Query SQL dari siswa'),
        ]);
    }

    public static function execute(int $cmid, int $challengeid, string $query): array {
        global $DB, $USER, $CFG;

        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid, 'challengeid' => $challengeid, 'query' => $query,
        ]);

        [$course, $cm] = get_course_and_cm_from_cmid($params['cmid'], 'sqlarena');
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/sqlarena:attempt', $context);

        $challenge = $DB->get_record('sqlarena_challenges',
            ['id' => $params['challengeid'], 'arenaid' => $cm->instance], '*', MUST_EXIST);

        // Keamanan query
        $safety = self::check_safety($params['query'], $challenge->level);
        if (!$safety['safe']) {
            return ['is_correct' => false, 'error' => $safety['reason'],
                    'points_earned' => 0, 'rows' => [], 'columns' => [], 'streak' => 0];
        }

        $start  = microtime(true);
        $result = self::sandbox_execute($params['query'], $challenge->schema_setup ?? '');
        $execMs = (int)((microtime(true) - $start) * 1000);

        $isCorrect    = false;
        $pointsEarned = 0;

        if (empty($result['error'])) {
            $expected  = json_decode($challenge->expected_result ?? '[]', true) ?? [];
            $isCorrect = self::compare($result['rows'], $expected, $challenge->level,
                                       $params['query'], $challenge->expected_query ?? '');
        }

        // Kurangi poin jika sudah coba beberapa kali
        $prevAttempts = $DB->count_records('sqlarena_attempts', [
            'arenaid' => $cm->instance, 'challengeid' => $challenge->id, 'userid' => $USER->id,
        ]);

        if ($isCorrect) {
            $pointsEarned = max(1, $challenge->points - $prevAttempts * 2);
        }

        // Simpan attempt
        $DB->insert_record('sqlarena_attempts', (object)[
            'arenaid'       => $cm->instance,
            'challengeid'   => $challenge->id,
            'userid'        => $USER->id,
            'query_text'    => $params['query'],
            'is_correct'    => $isCorrect ? 1 : 0,
            'error_msg'     => $result['error'] ?? null,
            'exec_time_ms'  => $execMs,
            'points_earned' => $pointsEarned,
            'attempt_num'   => $prevAttempts + 1,
            'timecreated'   => time(),
        ]);

        $streak = 0;
        if ($isCorrect) {
            sqlarena_update_leaderboard($cm->instance, $USER->id);

            // Hitung streak
            $recent = $DB->get_records_sql(
                "SELECT is_correct FROM {sqlarena_attempts}
                  WHERE arenaid=? AND userid=? ORDER BY timecreated DESC LIMIT 10",
                [$cm->instance, $USER->id]
            );
            foreach ($recent as $a) {
                if ($a->is_correct) $streak++;
                else break;
            }

            // Update gradebook
            $totalPts = (int)$DB->get_field_sql(
                "SELECT COALESCE(SUM(points_earned),0) FROM {sqlarena_attempts}
                  WHERE arenaid=? AND userid=? AND is_correct=1",
                [$cm->instance, $USER->id]
            );
            $maxPts = (int)$DB->get_field_sql(
                "SELECT COALESCE(SUM(points),0) FROM {sqlarena_challenges} WHERE arenaid=?",
                [$cm->instance]
            );
            $grade = $maxPts > 0 ? min(100, (int)round($totalPts / $maxPts * 100)) : 0;

            require_once($CFG->libdir . '/gradelib.php');
            grade_update('mod/sqlarena', $course->id, 'mod', 'sqlarena', $cm->instance, 0,
                (object)['userid' => $USER->id, 'rawgrade' => $grade]);
        }

        return [
            'is_correct'    => $isCorrect,
            'error'         => $result['error'] ?? null,
            'points_earned' => $pointsEarned,
            'rows'          => isset($result['rows']) ? array_map('json_encode', $result['rows']) : [],
            'columns'       => $result['columns'] ?? [],
            'streak'        => $streak,
        ];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'is_correct'    => new external_value(PARAM_BOOL,  'Query benar?'),
            'error'         => new external_value(PARAM_TEXT,  'Pesan error', VALUE_OPTIONAL),
            'points_earned' => new external_value(PARAM_INT,   'Poin diperoleh'),
            'rows'          => new external_multiple_structure(
                                 new external_value(PARAM_RAW, 'Row JSON'), 'Baris hasil', VALUE_OPTIONAL),
            'columns'       => new external_multiple_structure(
                                 new external_value(PARAM_TEXT, 'Kolom'), 'Kolom', VALUE_OPTIONAL),
            'streak'        => new external_value(PARAM_INT,   'Streak'),
        ]);
    }

    // ---------------------------------------------------------- SANDBOX
   private static function sandbox_execute(string $query, string $schemaSetup): array {
    global $CFG, $DB;
    try {
        // Gunakan koneksi Moodle yang sudah ada
        $prefix = 'sqlarena_tmp_';

        // Bersihkan tabel sementara lama jika ada
        $DB->execute("SET FOREIGN_KEY_CHECKS = 0");
        $tables = $DB->get_records_sql(
            "SELECT table_name FROM information_schema.tables
              WHERE table_schema = DATABASE()
              AND table_name LIKE ?",
            [$prefix . '%']
        );
        foreach ($tables as $t) {
            $DB->execute("DROP TABLE IF EXISTS `{$t->table_name}`");
        }
        $DB->execute("SET FOREIGN_KEY_CHECKS = 1");

        // Jalankan schema setup — ganti nama tabel dengan prefix tmp
        if ($schemaSetup) {
            $setupSql = self::add_prefix($schemaSetup, $prefix);
            // Split per statement
            foreach (self::split_sql($setupSql) as $stmt) {
                if (trim($stmt)) $DB->execute($stmt);
            }
        }

        // Jalankan query siswa — tambah prefix
        $userQuery = self::add_prefix($query, $prefix);

        // Deteksi apakah SELECT atau bukan
        $isSelect = preg_match('/^\s*(SELECT|SHOW|DESCRIBE|EXPLAIN)/i', trim($userQuery));

        if ($isSelect) {
            $rows = $DB->get_records_sql($userQuery);
            $rows = array_values(array_map(fn($r) => (array)$r, $rows));
            $cols = $rows ? array_keys($rows[0]) : [];
        } else {
            $DB->execute($userQuery);
            $rows = [];
            $cols = [];
        }

        // Cleanup tabel tmp setelah query
        $DB->execute("SET FOREIGN_KEY_CHECKS = 0");
        foreach ($tables as $t) {
            $DB->execute("DROP TABLE IF EXISTS `{$t->table_name}`");
        }
        // Hapus tabel baru yang dibuat schema setup
        $newTables = $DB->get_records_sql(
            "SELECT table_name FROM information_schema.tables
              WHERE table_schema = DATABASE()
              AND table_name LIKE ?",
            [$prefix . '%']
        );
        foreach ($newTables as $t) {
            $DB->execute("DROP TABLE IF EXISTS `{$t->table_name}`");
        }
        $DB->execute("SET FOREIGN_KEY_CHECKS = 1");

        return ['rows' => $rows, 'columns' => $cols, 'error' => null];

    } catch (\Throwable $e) {
        return ['rows' => [], 'columns' => [], 'error' => $e->getMessage()];
    }
}

/**
 * Tambahkan prefix ke nama tabel dalam SQL
 */
private static function add_prefix(string $sql, string $prefix): string {
    // Tangkap nama tabel setelah keyword SQL umum
    $keywords = ['CREATE TABLE', 'ALTER TABLE', 'DROP TABLE', 'INSERT INTO',
                 'UPDATE', 'DELETE FROM', 'FROM', 'JOIN', 'INTO', 'TABLE',
                 'REFERENCES'];
    $pattern = '/\b(' . implode('|', $keywords) . ')\s+`?([a-zA-Z_][a-zA-Z0-9_]*)`?/i';
    return preg_replace_callback($pattern, function($m) use ($prefix) {
        $kw    = $m[1];
        $tname = $m[2];
        // Jangan prefix keyword SQL atau nama reserved
        $reserved = ['IF','EXISTS','NOT','UNIQUE','PRIMARY','FOREIGN','KEY',
                     'INDEX','DATABASE','VIEW','PROCEDURE','FUNCTION'];
        if (in_array(strtoupper($tname), $reserved)) return $m[0];
        return $kw . ' ' . $prefix . $tname;
    }, $sql);
}

/**
 * Split SQL multi-statement
 */
private static function split_sql(string $sql): array {
    return array_filter(
        array_map('trim', explode(';', $sql)),
        fn($s) => !empty($s)
    );
}
    // ---------------------------------------------------------- KEAMANAN
    private static function check_safety(string $query, string $level): array {
        $q = strtoupper(trim($query));
        $blocked = ['DROP DATABASE', 'TRUNCATE', 'SHUTDOWN', 'GRANT ALL',
                    'INTO OUTFILE', 'LOAD_FILE', 'BENCHMARK('];
        foreach ($blocked as $b) {
            if (str_contains($q, $b)) {
                return ['safe' => false, 'reason' => "Perintah '{$b}' tidak diizinkan."];
            }
        }
        $allowed = ['DDL' => ['CREATE', 'ALTER', 'DROP TABLE', 'RENAME'],
                    'DML' => ['SELECT', 'INSERT', 'UPDATE', 'DELETE'],
                    'DCL' => ['GRANT', 'REVOKE', 'CREATE USER']];
        $keywords = $allowed[$level] ?? $allowed['DML'];
        foreach ($keywords as $kw) {
            if (str_starts_with($q, $kw)) return ['safe' => true, 'reason' => ''];
        }
        return ['safe' => false,
                'reason' => "Level {$level}: hanya " . implode(', ', $keywords) . " yang diizinkan."];
    }

    // ---------------------------------------------------------- COMPARE
    private static function compare(array $actual, array $expected, string $level,
                                    string $actualQ, string $expectedQ): bool {
        if ($level === 'DDL') {
            $n = fn($s) => preg_replace('/\s+/', ' ', strtoupper(trim($s)));
            return $n($actualQ) === $n($expectedQ);
        }
        if (count($actual) !== count($expected)) return false;
        $ser = fn($rows) => array_map(
            fn($r) => array_map('strtolower', array_map('trim', array_values($r))),
            $rows
        );
        return $ser($actual) === $ser($expected);
    }
}
