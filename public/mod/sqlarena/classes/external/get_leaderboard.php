<?php
// mod_sqlarena/classes/external/get_leaderboard.php
declare(strict_types=1);
namespace mod_sqlarena\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

class get_leaderboard extends external_api {

    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module ID'),
        ]);
    }

    public static function execute(int $cmid): array {
        global $DB;
        $params = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid]);
        [, $cm]  = get_course_and_cm_from_cmid($params['cmid'], 'sqlarena');
        $context = \context_module::instance($cm->id);
        self::validate_context($context);

        $rows = $DB->get_records_sql(
            "SELECT lb.rank_position, lb.total_points, lb.challenges_ok, u.firstname, u.lastname
               FROM {sqlarena_leaderboard} lb
               JOIN {user} u ON u.id = lb.userid
              WHERE lb.arenaid = ?
              ORDER BY lb.rank_position ASC
              LIMIT 10",
            [$cm->instance]
        );

        return ['leaderboard' => array_values(array_map(fn($r) => [
            'rank_position' => (int)$r->rank_position,
            'total_points'  => (int)$r->total_points,
            'challenges_ok' => (int)$r->challenges_ok,
            'firstname'     => $r->firstname,
            'lastname'      => $r->lastname,
        ], $rows))];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'leaderboard' => new external_multiple_structure(
                new external_single_structure([
                    'rank_position' => new external_value(PARAM_INT,  'Peringkat'),
                    'total_points'  => new external_value(PARAM_INT,  'Total poin'),
                    'challenges_ok' => new external_value(PARAM_INT,  'Soal benar'),
                    'firstname'     => new external_value(PARAM_TEXT, 'Nama depan'),
                    'lastname'      => new external_value(PARAM_TEXT, 'Nama belakang'),
                ])
            ),
        ]);
    }
}
