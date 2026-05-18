<?php
// mod_sqlarena/view.php — versi form POST, fixed
require_once('../../config.php');
require_once($CFG->dirroot . '/mod/sqlarena/lib.php');

$id = optional_param('id', 0, PARAM_INT);
$a  = optional_param('a',  0, PARAM_INT);

if ($id) {
    [$course, $cm] = get_course_and_cm_from_cmid($id, 'sqlarena');
    $arena = $DB->get_record('sqlarena', ['id' => $cm->instance], '*', MUST_EXIST);
} else {
    $arena = $DB->get_record('sqlarena', ['id' => $a], '*', MUST_EXIST);
    $cm    = get_coursemodule_from_instance('sqlarena', $arena->id, 0, false, MUST_EXIST);
    $course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
    $id = $cm->id;
}

require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/sqlarena:view', $context);

// ─── PROSES SUBMIT QUERY ───────────────────────────────────────────────────
$queryResult       = null;
$activeChallengeId = 0;
$submittedQuery    = '';
$isPost = ($_SERVER['REQUEST_METHOD'] === 'POST');

if ($isPost) {
    $activeChallengeId = (int)($_POST['challengeid'] ?? 0);
    $submittedQuery    = trim($_POST['query_text'] ?? '');
    $sesskey           = $_POST['sesskey'] ?? '';
    $sesskeyValid      = ($sesskey === sesskey());

    if (!$sesskeyValid) {
        $queryResult = ['ok'=>false,'error'=>'Sesi tidak valid, refresh dan coba lagi.','rows'=>[],'cols'=>[],'is_correct'=>false,'points'=>0,'attempt_no'=>0];

    } elseif (!$activeChallengeId || !$submittedQuery) {
        $queryResult = ['ok'=>false,'error'=>'Query tidak boleh kosong.','rows'=>[],'cols'=>[],'is_correct'=>false,'points'=>0,'attempt_no'=>0];

    } else {
        require_capability('mod/sqlarena:attempt', $context);
        $challenge = $DB->get_record('sqlarena_challenges',
            ['id'=>$activeChallengeId,'arenaid'=>$arena->id], '*', MUST_EXIST);

        $alreadySolved = $DB->record_exists('sqlarena_attempts', [
            'arenaid'=>$arena->id,'challengeid'=>$challenge->id,
            'userid'=>$USER->id,'is_correct'=>1,
        ]);

        if ($alreadySolved) {
            $queryResult = ['ok'=>true,'is_correct'=>true,'points'=>0,'rows'=>[],'cols'=>[],'error'=>null,'attempt_no'=>0,'already'=>true];
        } else {
            // Safety check
            $q = strtoupper(trim($submittedQuery));
            $blocked = ['DROP DATABASE','TRUNCATE','SHUTDOWN','GRANT ALL','INTO OUTFILE','LOAD_FILE','BENCHMARK('];
            $safeErr = null;
            foreach ($blocked as $b) {
                if (str_contains($q, $b)) { $safeErr = "Perintah '{$b}' tidak diizinkan."; break; }
            }

            if ($safeErr) {
                $queryResult = ['ok'=>false,'error'=>$safeErr,'rows'=>[],'cols'=>[],'is_correct'=>false,'points'=>0,'attempt_no'=>0];
            } else {
                // Hitung attempt SEBELUM insert
                $prevAttempts = (int)$DB->count_records('sqlarena_attempts', [
                    'arenaid'=>$arena->id,'challengeid'=>$challenge->id,'userid'=>$USER->id,
                ]);

                // Sandbox
                $prefix    = 'sqltmp_';
                $rows      = [];
                $cols      = [];
                $execError = null;

                $addPrefix = function(string $sql) use ($prefix): string {
                    return preg_replace_callback(
                        '/\b(CREATE\s+TABLE(?:\s+IF\s+NOT\s+EXISTS)?|INSERT\s+INTO|ALTER\s+TABLE|DROP\s+TABLE(?:\s+IF\s+EXISTS)?|UPDATE|REFERENCES|INTO)\s+`?([a-zA-Z_]\w*)`?/i',
                        function($m) use ($prefix) {
                            $reserved = ['IF','EXISTS','NOT','SET','DATABASE','VALUES','SELECT'];
                            if (in_array(strtoupper($m[2]), $reserved)) return $m[0];
                            return $m[1] . ' `' . $prefix . $m[2] . '`';
                        },
                        $sql
                    );
                };

                try {
                    $DB->execute("SET FOREIGN_KEY_CHECKS = 0");
                    $oldTbls = $DB->get_records_sql(
                        "SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name LIKE ?",
                        [$prefix.'%']
                    );
                    foreach ($oldTbls as $t) $DB->execute("DROP TABLE IF EXISTS `{$t->table_name}`");
                    $DB->execute("SET FOREIGN_KEY_CHECKS = 1");

                    // Schema setup — pakai prefix agar tidak bentrok tabel Moodle
                    if (!empty($challenge->schema_setup)) {
                        $stmts = array_filter(array_map('trim', explode(';', $challenge->schema_setup)));
                        foreach ($stmts as $stmt) {
                            if (empty($stmt)) continue;
                            try {
                                $DB->execute($addPrefix($stmt));
                            } catch (\Throwable $e) {
                                // Abaikan error schema setup — lanjut saja
                            }
                        }
                    }

                    // Query siswa
                    $isSelect = (bool)preg_match('/^\s*(SELECT|SHOW|DESCRIBE|EXPLAIN)/i', trim($submittedQuery));
                    $isDDL    = (bool)preg_match('/^\s*(CREATE|ALTER|DROP|RENAME)/i', trim($submittedQuery));
                    $isDCL    = (bool)preg_match('/^\s*(GRANT|REVOKE|CREATE\s+USER|DROP\s+USER)/i', trim($submittedQuery));

                    if ($isDDL) {
                        // DDL: JANGAN dieksekusi ke DB Moodle — langsung bandingkan string saja
                        // Tidak perlu eksekusi, cek jawaban dilakukan di blok "Cek jawaban" bawah
                        $execError = null; // pastikan tidak ada error

                    } elseif ($isDCL) {
                        // DCL: juga skip eksekusi, langsung anggap tidak error
                        $execError = null;

                    } elseif ($isSelect) {
                        // SELECT: jalankan dengan prefix tabel sesuai schema setup
                        try {
                            $userQuery = $addPrefix($submittedQuery);
                            $rawRows   = $DB->get_records_sql($userQuery);
                            $rows      = array_values(array_map(fn($r) => (array)$r, $rawRows));
                            $cols      = $rows ? array_keys($rows[0]) : [];
                        } catch (\Throwable $e) {
                            $execError = $e->getMessage();
                        }

                    } else {
                        // DML non-SELECT (INSERT/UPDATE/DELETE)
                        try {
                            $DB->execute($addPrefix($submittedQuery));
                        } catch (\Throwable $e) {
                            $execError = $e->getMessage();
                        }
                    }

                    // Cleanup
                    $DB->execute("SET FOREIGN_KEY_CHECKS = 0");
                    $newTbls = $DB->get_records_sql(
                        "SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name LIKE ?",
                        [$prefix.'%']
                    );
                    foreach ($newTbls as $t) $DB->execute("DROP TABLE IF EXISTS `{$t->table_name}`");
                    $DB->execute("SET FOREIGN_KEY_CHECKS = 1");

                } catch (\Throwable $e) {
                    $DB->execute("SET FOREIGN_KEY_CHECKS = 1");
                    $execError = $e->getMessage();
                }

                // Cek jawaban
                $isCorrect = false;

                $normSql = function(string $s): string {
                    $s = preg_replace('/--[^\n]*/', '', $s);
                    $s = preg_replace('/\/\*.*?\*\//s', '', $s);
                    $s = preg_replace('/\s+/', ' ', $s);
                    $s = str_replace([';','`','"'], ['','','\''], $s);
                    return strtoupper(trim($s));
                };

                if ($challenge->level === 'DDL') {
                    // DDL: abaikan execError, langsung bandingkan string
                    $studentNorm  = $normSql($submittedQuery);
                    $expectedNorm = $normSql($challenge->expected_query ?? '');
                    $isCorrect = empty($expectedNorm) ? true : ($studentNorm === $expectedNorm);

                } elseif ($challenge->level === 'DCL') {
                    // DCL: abaikan execError, langsung benar
                    $isCorrect = true;

                } elseif ($challenge->level === 'DML') {
                    // DML: cek hanya jika tidak ada error eksekusi
                    if (!$execError) {
                        $expected = json_decode($challenge->expected_result ?? '[]', true) ?? [];
                        if (empty($expected)) {
                            $isCorrect = true;
                        } elseif (count($rows) === count($expected)) {
                            $flatRow = fn($r) => array_map(
                                fn($v) => strtolower(trim((string)($v ?? ''))),
                                array_values((array)$r)
                            );
                            $isCorrect = array_map($flatRow, $rows) === array_map($flatRow, $expected);
                        }
                    }
                }

                // ── DEBUG SEMENTARA ───────────────────────────────────────
                $debugInfo = [
                    'level'          => $challenge->level,
                    'execError'      => $execError ?? 'NONE',
                    'isCorrect'      => $isCorrect,
                    'rowsActual'     => $rows,
                    'expectedResult' => $challenge->expected_result,
                    'studentQuery'   => $submittedQuery,
                ];
                if ($challenge->level === 'DDL') {
                    $debugInfo['studentNorm']  = $normSql($submittedQuery);
                    $debugInfo['expectedNorm'] = $normSql($challenge->expected_query ?? '');
                    $debugInfo['match']        = $debugInfo['studentNorm'] === $debugInfo['expectedNorm'];
                }
                // ── END DEBUG ─────────────────────────────────────────────

                $pointsEarned = $isCorrect ? max(1, $challenge->points - $prevAttempts * 2) : 0;

                // Simpan attempt
                $DB->insert_record('sqlarena_attempts', (object)[
                    'arenaid'      => $arena->id,
                    'challengeid'  => $challenge->id,
                    'userid'       => $USER->id,
                    'query_text'   => $submittedQuery,
                    'is_correct'   => $isCorrect ? 1 : 0,
                    'error_msg'    => $execError,
                    'exec_time_ms' => 0,
                    'points_earned'=> $pointsEarned,
                    'attempt_num'  => $prevAttempts + 1,
                    'timecreated'  => time(),
                ]);

                if ($isCorrect) {
                    sqlarena_update_leaderboard($arena->id, $USER->id);
                    $totalPts = (int)$DB->get_field_sql(
                        "SELECT COALESCE(SUM(points_earned),0) FROM {sqlarena_attempts} WHERE arenaid=? AND userid=? AND is_correct=1",
                        [$arena->id, $USER->id]
                    );
                    $maxPts = (int)$DB->get_field_sql(
                        "SELECT COALESCE(SUM(points),0) FROM {sqlarena_challenges} WHERE arenaid=?",
                        [$arena->id]
                    );
                    $grade = $maxPts > 0 ? min(100, (int)round($totalPts / $maxPts * 100)) : 0;
                    require_once($CFG->libdir . '/gradelib.php');
                    grade_update('mod/sqlarena', $course->id, 'mod', 'sqlarena', $arena->id, 0,
                        (object)['userid'=>$USER->id,'rawgrade'=>$grade]);
                }

                $queryResult = [
                    'ok'         => true,
                    'is_correct' => $isCorrect,
                    'points'     => $pointsEarned,
                    'rows'       => $rows,
                    'cols'       => $cols,
                    'error'      => $execError,
                    'attempt_no' => $prevAttempts + 1,
                    'debug'      => $debugInfo,
                ];
            }
        }
    }
}

// ─── RENDER ───────────────────────────────────────────────────────────────
$completion = new completion_info($course);
$completion->set_module_viewed($cm);
$PAGE->set_url('/mod/sqlarena/view.php', ['id' => $id]);
$PAGE->set_title(format_string($arena->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

echo $OUTPUT->header();

$modeLabel    = ['practice'=>'🟢 Latihan','competition'=>'🏆 Kompetisi','exam'=>'📝 Ujian'][$arena->mode] ?? $arena->mode;
$modeBadgeCol = ['practice'=>'#6BCB77','competition'=>'#FF9F43','exam'=>'#5C7CFA'][$arena->mode] ?? '#5C7CFA';
$timelimitSec = (int)$arena->timelimit;
$storageKey   = 'sqlarena_timer_' . $arena->id . '_' . $USER->id;

// ── ICON SVG (inline) ──────────────────────────────────────────────────────
$iconSvg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100" width="64" height="64">
  <defs>
    <linearGradient id="sa-bg" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" style="stop-color:#1A3A5C"/>
      <stop offset="100%" style="stop-color:#2C003E"/>
    </linearGradient>
    <linearGradient id="sa-s1" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" style="stop-color:#FFE66D"/>
      <stop offset="100%" style="stop-color:#FF9F43"/>
    </linearGradient>
    <linearGradient id="sa-s2" x1="100%" y1="0%" x2="0%" y2="100%">
      <stop offset="0%" style="stop-color:#5CE1E6"/>
      <stop offset="100%" style="stop-color:#5C7CFA"/>
    </linearGradient>
    <linearGradient id="sa-db" x1="0%" y1="0%" x2="0%" y2="100%">
      <stop offset="0%" style="stop-color:#4ECDC4"/>
      <stop offset="100%" style="stop-color:#1A6B8A"/>
    </linearGradient>
    <filter id="sa-glow"><feGaussianBlur stdDeviation="1.5" result="b"/><feMerge><feMergeNode in="b"/><feMergeNode in="SourceGraphic"/></feMerge></filter>
  </defs>
  <circle cx="50" cy="50" r="48" fill="url(#sa-bg)"/>
  <circle cx="50" cy="50" r="44" fill="none" stroke="rgba(255,255,255,0.08)" stroke-width="1"/>
  <line x1="24" y1="24" x2="72" y2="72" stroke="url(#sa-s1)" stroke-width="3.5" stroke-linecap="round"/>
  <line x1="24" y1="24" x2="72" y2="72" stroke="rgba(255,255,255,0.25)" stroke-width="1" stroke-linecap="round"/>
  <line x1="30" y1="37" x2="44" y2="23" stroke="#FFE66D" stroke-width="3" stroke-linecap="round"/>
  <circle cx="24" cy="24" r="3.5" fill="#FF9F43"/><circle cx="24" cy="24" r="2" fill="#FFE66D"/>
  <line x1="76" y1="24" x2="28" y2="72" stroke="url(#sa-s2)" stroke-width="3.5" stroke-linecap="round"/>
  <line x1="76" y1="24" x2="28" y2="72" stroke="rgba(255,255,255,0.25)" stroke-width="1" stroke-linecap="round"/>
  <line x1="70" y1="37" x2="56" y2="23" stroke="#5CE1E6" stroke-width="3" stroke-linecap="round"/>
  <circle cx="76" cy="24" r="3.5" fill="#378ADD"/><circle cx="76" cy="24" r="2" fill="#5CE1E6"/>
  <circle cx="50" cy="50" r="6" fill="rgba(255,230,109,0.18)"/>
  <g filter="url(#sa-glow)">
    <rect x="40" y="47" width="20" height="14" fill="url(#sa-db)" rx="2"/>
    <ellipse cx="50" cy="47" rx="10" ry="4" fill="#4ECDC4"/>
    <ellipse cx="50" cy="61" rx="10" ry="4" fill="#1A6B8A"/>
    <ellipse cx="50" cy="46.5" rx="7" ry="2.5" fill="none" stroke="rgba(255,255,255,0.4)" stroke-width="0.8"/>
    <line x1="42" y1="52" x2="58" y2="52" stroke="rgba(255,255,255,0.25)" stroke-width="0.8"/>
    <line x1="42" y1="55.5" x2="58" y2="55.5" stroke="rgba(255,255,255,0.25)" stroke-width="0.8"/>
    <line x1="42" y1="59" x2="58" y2="59" stroke="rgba(255,255,255,0.2)" stroke-width="0.8"/>
  </g>
  <text x="50" y="84" font-family="Courier New,monospace" font-size="9" font-weight="bold" text-anchor="middle" fill="rgba(255,255,255,0.9)" letter-spacing="2">SQL</text>
  <text x="26" y="84" font-family="Courier New,monospace" font-size="8" fill="rgba(92,124,250,0.7)">&lt;</text>
  <text x="69" y="84" font-family="Courier New,monospace" font-size="8" fill="rgba(92,124,250,0.7)">/&gt;</text>
  <circle cx="50" cy="50" r="48" fill="none" stroke="rgba(92,124,250,0.2)" stroke-width="2"/>
</svg>';

// ── HERO BANNER ─────────────────────────────────────────────────────────────
echo '
<div style="
    background: linear-gradient(135deg, #1A3A5C 0%, #0F2440 55%, #2C003E 100%);
    border-radius: 20px;
    padding: 28px 32px;
    margin-bottom: 24px;
    position: relative;
    overflow: hidden;
    box-shadow: 0 8px 32px rgba(26,58,92,0.35);
">
  <!-- decorative glows -->
  <div style="position:absolute;top:-60px;right:-60px;width:240px;height:240px;border-radius:50%;background:rgba(92,124,250,0.07);pointer-events:none"></div>
  <div style="position:absolute;bottom:-40px;left:20%;width:180px;height:180px;border-radius:50%;background:rgba(78,205,196,0.05);pointer-events:none"></div>

  <div style="position:relative;z-index:1;display:flex;align-items:center;justify-content:space-between;gap:20px;flex-wrap:wrap;">

    <!-- Left: icon + title -->
    <div style="display:flex;align-items:center;gap:20px;">
      <div style="flex-shrink:0;filter:drop-shadow(0 4px 16px rgba(0,0,0,0.4));">'
        . $iconSvg .
      '</div>
      <div>
        <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:1.5px;color:rgba(255,255,255,0.45);margin-bottom:4px;">SQL Challenge Arena</div>
        <h1 style="margin:0 0 10px;font-size:26px;font-weight:800;color:#fff;letter-spacing:-0.4px;line-height:1.2;">'
          . format_string($arena->name) .
        '</h1>
        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
          <span style="display:inline-flex;align-items:center;gap:6px;background:rgba(255,255,255,0.1);border:1px solid rgba(255,255,255,0.15);border-radius:99px;padding:4px 14px;font-size:12.5px;font-weight:600;color:rgba(255,255,255,0.85);">
            <span style="width:8px;height:8px;border-radius:50%;background:' . $modeBadgeCol . ';flex-shrink:0;box-shadow:0 0 6px ' . $modeBadgeCol . ';"></span>
            ' . $modeLabel . '
          </span>
          <span style="display:inline-flex;align-items:center;gap:5px;background:rgba(255,255,255,0.08);border:1px solid rgba(255,255,255,0.12);border-radius:99px;padding:4px 14px;font-size:12px;color:rgba(255,255,255,0.6);">
            ⏱ ' . gmdate('i:s', $timelimitSec) . ' menit
          </span>
        </div>
      </div>
    </div>

    <!-- Right: live timer -->
    <div style="text-align:center;flex-shrink:0;">
      <div style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:1px;color:rgba(255,255,255,0.4);margin-bottom:4px;">Waktu Tersisa</div>
      <div id="timer-display" style="
          font-family: Courier New, monospace;
          font-size: 32px;
          font-weight: 800;
          color: #5CE1E6;
          text-shadow: 0 0 20px rgba(92,225,230,0.4);
          letter-spacing: 2px;
          min-width: 110px;
          text-align: center;
      ">--:--</div>
    </div>

  </div>
</div>';

if ($arena->intro) {
    echo $OUTPUT->box(format_module_intro('sqlarena', $arena, $cm->id), 'generalbox mb-3');
}

// Timer JS — pakai localStorage agar tidak reset saat form POST
echo '<script>
(function() {
    var LIMIT   = ' . $timelimitSec . ';
    var KEY     = ' . json_encode($storageKey) . ';
    var display = document.getElementById("timer-display");

    // ── Fungsi stop global — bisa dipanggil dari script manapun ──
    window._sqlarenaEnded = false;
    window.sqlarenaStopTimer = function(label) {
        window._sqlarenaEnded = true;
        localStorage.removeItem(KEY);
        if (display) {
            display.textContent = label || "✅ Selesai!";
            display.style.color = "#198754";
            display.style.textShadow = "0 0 20px rgba(25,135,84,0.5)";
        }
    };

    var startTime = localStorage.getItem(KEY);
    if (!startTime) {
        startTime = Date.now();
        localStorage.setItem(KEY, startTime);
    } else {
        startTime = parseInt(startTime);
    }

    function fmt(s) {
        s = Math.max(0, s);
        return Math.floor(s/60).toString().padStart(2,"0") + ":" + (s%60).toString().padStart(2,"0");
    }

    function tick() {
        if (window._sqlarenaEnded) return;
        var elapsed   = Math.floor((Date.now() - startTime) / 1000);
        var remaining = LIMIT - elapsed;

        if (remaining <= 0) {
            window._sqlarenaEnded = true;
            localStorage.removeItem(KEY);
            if (display) { display.textContent = "⏱ 00:00"; display.style.color = "#dc3545"; }
            document.querySelectorAll("button[type=submit]").forEach(function(b) {
                b.disabled = true; b.textContent = "⏱ Waktu Habis!";
                b.classList.remove("btn-primary"); b.classList.add("btn-danger");
            });
            document.querySelectorAll("textarea").forEach(function(t){ t.readOnly = true; });
            alert("⏱ Waktu habis! Sesi telah berakhir.");
            return;
        }

        if (display) {
            display.textContent = fmt(remaining);
            if (remaining <= 60) {
                display.style.color = "#dc3545";
                display.style.textShadow = "0 0 20px rgba(220,53,69,0.6)";
                display.style.fontWeight = "bold";
            } else if (remaining <= 300) {
                display.style.color = "#fd7e14";
                display.style.textShadow = "0 0 20px rgba(253,126,20,0.4)";
            } else {
                display.style.color = "#5CE1E6";
                display.style.textShadow = "0 0 20px rgba(92,225,230,0.4)";
            }
        }
        setTimeout(tick, 1000);
    }

    tick();
})();
</script>';

if (has_capability('mod/sqlarena:managechallenges', $context)) {
    echo html_writer::link(
        new moodle_url('/mod/sqlarena/manage_challenges.php', ['id'=>$id]),
        '⚙️ Kelola Soal', ['class'=>'btn btn-outline-secondary btn-sm mb-3']
    );
}

// ─── SOAL ─────────────────────────────────────────────────────────────────
// Hitung total soal & soal yang sudah selesai untuk timer
$totalChallenges = (int)$DB->count_records('sqlarena_challenges', ['arenaid' => $arena->id]);
$solvedChallenges = (int)$DB->count_records_sql(
    "SELECT COUNT(DISTINCT challengeid) FROM {sqlarena_attempts}
      WHERE arenaid = ? AND userid = ? AND is_correct = 1",
    [$arena->id, $USER->id]
);
$allSolved = ($totalChallenges > 0 && $solvedChallenges >= $totalChallenges);

// Kirim info ke JS — stop timer jika semua soal selesai
echo '<script>
(function() {
    var allDone = ' . ($allSolved ? 'true' : 'false') . ';
    if (allDone && typeof window.sqlarenaStopTimer === "function") {
        window.sqlarenaStopTimer("✅ Selesai!");
    }
})();
</script>';

foreach (['DDL'=>'🏗️ DDL','DML'=>'✏️ DML','DCL'=>'🔐 DCL'] as $lvl => $lvlLabel) {
    $challenges = $DB->get_records('sqlarena_challenges',
        ['arenaid'=>$arena->id,'level'=>$lvl], 'difficulty ASC, id ASC');
    if (empty($challenges)) continue;

    echo '<h4 class="mt-4 mb-3">' . $lvlLabel . '</h4><div class="row">';

    foreach ($challenges as $ch) {
        $diffColor = ['1'=>'success','2'=>'warning','3'=>'danger'][$ch->difficulty] ?? 'secondary';
        $diffLabel = ['1'=>'🟢 Mudah','2'=>'🟡 Sedang','3'=>'🔴 Sulit'][$ch->difficulty] ?? '-';

        $solved = $DB->record_exists('sqlarena_attempts', [
            'arenaid'=>$arena->id,'challengeid'=>$ch->id,'userid'=>$USER->id,'is_correct'=>1,
        ]);

        $attemptCount = (int)$DB->count_records('sqlarena_attempts', [
            'arenaid'=>$arena->id,'challengeid'=>$ch->id,'userid'=>$USER->id,
        ]);

        echo '<div class="col-md-6 mb-4">';
        echo '<div class="card h-100 ' . ($solved ? 'border-success' : '') . '">';
        echo '<div class="card-header d-flex justify-content-between align-items-center">';
        echo '<strong>' . s($ch->title) . '</strong>';
        if ($solved) echo '<span class="badge bg-success">✅ Selesai</span>';
        echo '</div>';
        echo '<div class="card-body d-flex flex-column">';
        echo '<p class="small text-muted">' . format_text($ch->description, FORMAT_HTML) . '</p>';
        echo '<div class="d-flex justify-content-between mb-3">
                <span class="badge bg-'.$diffColor.'">'.$diffLabel.'</span>
                <span class="badge bg-secondary">💎 '.$ch->points.' poin</span>
                <span class="badge bg-light text-dark border">🔁 '.$attemptCount.'x percobaan</span>
              </div>';

        if ($ch->hint) {
            echo '<details class="mb-3">
                    <summary style="cursor:pointer;font-size:13px;color:#0d6efd">💡 Tampilkan Petunjuk</summary>
                    <div class="alert alert-info mt-2 small mb-0">'.s($ch->hint).'</div>
                  </details>';
        }

        // Tampilkan hasil submit untuk card ini
        if ($isPost && $activeChallengeId === (int)$ch->id && $queryResult !== null) {
            // ── DEBUG BOX — hapus setelah fix ────────────────────────────
            if (!empty($queryResult['debug'])) {
                $dbg = $queryResult['debug'];
                echo '<div class="alert alert-secondary mt-2" style="font-size:11px;font-family:monospace">';
                echo '<strong>🔍 DEBUG INFO:</strong><br>';
                echo 'Level: ' . s($dbg['level']) . '<br>';
                echo 'ExecError: ' . s($dbg['execError'] ?? 'none') . '<br>';
                echo 'isCorrect: ' . ($dbg['isCorrect'] ? 'TRUE' : 'FALSE') . '<br>';
                echo 'Rows actual: ' . s(json_encode($dbg['rowsActual'])) . '<br>';
                echo 'Expected result JSON: ' . s($dbg['expectedResult']) . '<br>';
                if (isset($dbg['studentNorm'])) {
                    echo '<br><strong>Student SQL (normalized):</strong><br>' . s($dbg['studentNorm']) . '<br>';
                    echo '<strong>Expected SQL (normalized):</strong><br>' . s($dbg['expectedNorm']) . '<br>';
                    echo '<strong>Match:</strong> ' . ($dbg['studentNorm'] === $dbg['expectedNorm'] ? '✅ SAMA' : '❌ BEDA') . '<br>';
                }
                echo '</div>';
            }
            // ── END DEBUG BOX ─────────────────────────────────────────────
            if (!$queryResult['ok']) {
                echo '<div class="alert alert-danger mt-2"><strong>❌ Error:</strong> '.s($queryResult['error']).'</div>';
            } elseif (!empty($queryResult['already'])) {
                echo '<div class="alert alert-info mt-2">Soal ini sudah kamu selesaikan sebelumnya.</div>';
            } elseif ($queryResult['is_correct']) {
                // Cek apakah ini soal terakhir
                $nowSolved = (int)$DB->count_records_sql(
                    "SELECT COUNT(DISTINCT challengeid) FROM {sqlarena_attempts}
                      WHERE arenaid = ? AND userid = ? AND is_correct = 1",
                    [$arena->id, $USER->id]
                );
                $isLastSolved = ($nowSolved >= $totalChallenges && $totalChallenges > 0);

                echo '<div class="alert alert-success mt-2">
                        <strong>✅ BENAR!</strong> +<strong>'.(int)$queryResult['points'].' poin</strong>
                        <br><small class="text-muted">Percobaan ke-'.(int)$queryResult['attempt_no'].'</small>
                      </div>';

                if ($isLastSolved) {
                    echo '<script>
                        if (typeof window.sqlarenaStopTimer === "function") {
                            window.sqlarenaStopTimer("✅ Selesai!");
                        }
                    </script>';
                }
                if (!empty($queryResult['rows'])) {
                    echo '<div class="table-responsive"><table class="table table-sm table-bordered">';
                    echo '<thead class="table-light"><tr>';
                    foreach ($queryResult['cols'] as $col) echo '<th>'.s($col).'</th>';
                    echo '</tr></thead><tbody>';
                    foreach (array_slice($queryResult['rows'], 0, 20) as $row) {
                        echo '<tr>';
                        foreach ($row as $val) echo '<td>'.s((string)($val??'')).'</td>';
                        echo '</tr>';
                    }
                    echo '</tbody></table></div>';
                }
            } else {
                echo '<div class="alert alert-warning mt-2">
                        <strong>❌ SALAH.</strong> Hasil tidak sesuai jawaban yang diharapkan.
                        <br><small class="text-muted">Percobaan ke-'.(int)$queryResult['attempt_no'].' — poin berkurang tiap percobaan!</small>
                      </div>';
                if (!empty($queryResult['rows'])) {
                    echo '<p class="small text-muted mt-2 mb-1">Hasil query kamu:</p>';
                    echo '<div class="table-responsive"><table class="table table-sm table-bordered">';
                    echo '<thead class="table-light"><tr>';
                    foreach ($queryResult['cols'] as $col) echo '<th>'.s($col).'</th>';
                    echo '</tr></thead><tbody>';
                    foreach (array_slice($queryResult['rows'], 0, 10) as $row) {
                        echo '<tr>';
                        foreach ($row as $val) echo '<td>'.s((string)($val??'')).'</td>';
                        echo '</tr>';
                    }
                    echo '</tbody></table></div>';
                }
            }
        }

        // Form submit
        if (!$solved) {
            if ($isPost && $activeChallengeId === (int)$ch->id) {
                $lastQ = $submittedQuery;
            } else {
                $lastAttempt = $DB->get_record_sql(
                    "SELECT query_text FROM {sqlarena_attempts}
                      WHERE arenaid=? AND challengeid=? AND userid=?
                      ORDER BY timecreated DESC LIMIT 1",
                    [$arena->id, $ch->id, $USER->id]
                );
                $lastQ = $lastAttempt ? $lastAttempt->query_text : '';
            }

            $formUrl = (new moodle_url('/mod/sqlarena/view.php', ['id'=>$id]))->out(false);
            echo '<form method="post" action="'.$formUrl.'" class="mt-auto">';
            echo '<input type="hidden" name="sesskey"     value="'.sesskey().'">';
            echo '<input type="hidden" name="challengeid" value="'.$ch->id.'">';
            echo '<label class="form-label fw-bold small mt-2">✍️ Query SQL kamu:</label>';
            echo '<textarea name="query_text"
                            class="form-control font-monospace mb-2"
                            rows="6"
                            style="font-size:13px;resize:vertical"
                            placeholder="-- Tulis query SQL di sini">'.s($lastQ).'</textarea>';
            echo '<button type="submit" class="btn btn-primary w-100">▶ Jalankan Query</button>';
            echo '</form>';
        } else {
            echo '<div class="alert alert-success mt-auto mb-0">🎉 Soal selesai!</div>';
        }

        echo '</div></div></div>';
    }
    echo '</div>';
}

// ─── LEADERBOARD ──────────────────────────────────────────────────────────
echo '<hr class="my-4"><h4>🏆 Papan Peringkat</h4>';
$leaders = $DB->get_records_sql(
    "SELECT lb.rank_position, lb.total_points, lb.challenges_ok, u.firstname, u.lastname
       FROM {sqlarena_leaderboard} lb
       JOIN {user} u ON u.id = lb.userid
      WHERE lb.arenaid = ?
      ORDER BY lb.rank_position ASC LIMIT 10",
    [$arena->id]
);
if (empty($leaders)) {
    echo '<p class="text-muted small">Belum ada data. Selesaikan soal untuk masuk leaderboard!</p>';
} else {
    echo '<div class="table-responsive">
    <table class="table table-bordered table-hover table-sm">
      <thead class="table-dark">
        <tr><th>#</th><th>Nama</th><th>Total Poin</th><th>Soal Benar</th></tr>
      </thead><tbody>';
    foreach ($leaders as $r) {
        $medal = ['1'=>'🥇','2'=>'🥈','3'=>'🥉'][$r->rank_position] ?? '#'.$r->rank_position;
        echo '<tr>
                <td>'.$medal.'</td>
                <td>'.s($r->firstname.' '.$r->lastname).'</td>
                <td><strong>'.(int)$r->total_points.'</strong></td>
                <td>'.(int)$r->challenges_ok.'</td>
              </tr>';
    }
    echo '</tbody></table></div>';
}
echo html_writer::link(
    new moodle_url('/mod/sqlarena/view.php', ['id'=>$id]),
    '🔄 Refresh', ['class'=>'btn btn-outline-secondary btn-sm mt-2']
);

echo $OUTPUT->footer();