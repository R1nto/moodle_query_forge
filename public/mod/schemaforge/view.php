<?php
// mod_schemaforge/view.php — Moodle 5.1, tanpa AMD
// Versi: ERD + CDM + PDM support
declare(strict_types=1);
require_once('../../config.php');
require_once($CFG->dirroot . '/mod/schemaforge/lib.php');

$id = required_param('id', PARAM_INT);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'schemaforge');
$schemaforge   = $DB->get_record('schemaforge', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/schemaforge:view', $context);

$completion = new completion_info($course);
$completion->set_module_viewed($cm);

$submission = $DB->get_record('schemaforge_submissions', [
    'schemaforgerid' => $schemaforge->id,
    'userid'         => $USER->id,
]);

// ── PROSES SUBMIT / SAVE DRAFT via POST ───────────────────────────────────
$isPost  = ($_SERVER['REQUEST_METHOD'] === 'POST');
$message = null;
$msgType = 'success';

if ($isPost) {
    $action      = $_POST['sf_action']    ?? '';
    $schemaJson  = $_POST['schema_json']  ?? '{}';
    $genDdl      = $_POST['generated_ddl'] ?? '';
    $sesskey     = $_POST['sesskey']       ?? '';

    if ($sesskey !== sesskey()) {
        $message = 'Sesi tidak valid, refresh halaman.';
        $msgType = 'danger';
    } elseif ($action === 'save_draft') {
        $now = time();
        if ($submission && $submission->status === 'draft') {
            $submission->schema_json  = $schemaJson;
            $submission->timemodified = $now;
            $DB->update_record('schemaforge_submissions', $submission);
        } elseif (!$submission) {
            $submission = (object)[
                'schemaforgerid' => $schemaforge->id,
                'userid'         => $USER->id,
                'schema_json'    => $schemaJson,
                'generated_ddl'  => '',
                'status'         => 'draft',
                'timecreated'    => $now,
                'timemodified'   => $now,
            ];
            $submission->id = $DB->insert_record('schemaforge_submissions', $submission);
        }
        $message = 'Draft berhasil disimpan!';

    } elseif ($action === 'submit') {
        require_capability('mod/schemaforge:submit', $context);

        $score = 0.0;
        try {
            $schema   = json_decode($schemaJson, true, 512, JSON_THROW_ON_ERROR);
            $nodes    = $schema['nodes'] ?? [];
            $edges    = $schema['edges'] ?? [];
            $entities = array_filter($nodes, fn($n) => in_array($n['type'], ['entity','weak','cdm_entity','pdm_table']));
            $relations= array_filter($nodes, fn($n) => in_array($n['type'], ['relation','cdm_relation']));
            $score += min(40.0, count($entities) * 10.0);
            $score += min(20.0, count($relations) * 5.0);
            foreach ($entities as $e) {
                if (!empty(array_filter($e['attrs'] ?? [], fn($a) => $a['isPK'] ?? false))) {
                    $score += 5.0;
                }
            }
            $score += min(20.0, count($edges) * 5.0);
            $score  = min(100.0, $score);
        } catch (\Exception $e) {
            $score = 0.0;
        }

        $now = time();
        if ($submission) {
            $submission->schema_json   = $schemaJson;
            $submission->generated_ddl = $genDdl;
            $submission->score         = $score;
            $submission->status        = 'submitted';
            $submission->timemodified  = $now;
            $DB->update_record('schemaforge_submissions', $submission);
        } else {
            $submission = (object)[
                'schemaforgerid' => $schemaforge->id,
                'userid'         => $USER->id,
                'schema_json'    => $schemaJson,
                'generated_ddl'  => $genDdl,
                'score'          => $score,
                'status'         => 'submitted',
                'timecreated'    => $now,
                'timemodified'   => $now,
            ];
            $submission->id = $DB->insert_record('schemaforge_submissions', $submission);
        }

        require_once($CFG->libdir . '/gradelib.php');
        grade_update('mod/schemaforge', $course->id, 'mod', 'schemaforge',
            $cm->instance, 0, (object)['userid' => $USER->id, 'rawgrade' => $score]);

        $message = '✅ Desain berhasil dikumpulkan! Skor otomatis: ' . number_format($score, 1) . '/100';
    }
}

// ── RENDER ────────────────────────────────────────────────────────────────
$PAGE->set_url('/mod/schemaforge/view.php', ['id' => $cm->id]);
$PAGE->set_title(format_string($schemaforge->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$isSubmitted = $submission && $submission->status !== 'draft';
$savedJson   = $submission->schema_json ?? '{}';

echo $OUTPUT->header();

// ── LOGO + HEADING BRANDED ────────────────────────────────────────────────
echo '
<div class="d-flex align-items-center gap-3 mb-3" style="border-bottom:2px solid #e9ecef;padding-bottom:14px;">
  <!-- Logo SVG SchemaForge -->
  <div style="flex-shrink:0;">
    <svg width="56" height="56" viewBox="0 0 56 56" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="SchemaForge logo">
      <title>SchemaForge</title>
      <!-- Kartu biru utama -->
      <rect x="0" y="0" width="56" height="56" rx="12" fill="#185FA5"/>
      <rect x="0" y="0" width="56" height="28" rx="12" fill="#378ADD" opacity="0.35"/>
      <rect x="0" y="24" width="56" height="4" fill="#378ADD" opacity="0.1"/>
      <!-- Entity box (kiri atas) -->
      <rect x="4" y="5" width="20" height="18" rx="3" fill="#E6F1FB" stroke="#B5D4F4" stroke-width="1"/>
      <rect x="4" y="5" width="20" height="7" rx="3" fill="#378ADD"/>
      <rect x="4" y="9" width="20" height="3" fill="#378ADD"/>
      <text x="14" y="11" text-anchor="middle" font-family="Segoe UI,sans-serif" font-size="3.5" font-weight="700" fill="#fff">ENTITY</text>
      <!-- Entity lemah (kanan atas) -->
      <rect x="32" y="5" width="20" height="18" rx="3" fill="#FAEEDA" stroke="#FAC775" stroke-width="1"/>
      <rect x="34" y="7" width="16" height="14" rx="2" fill="none" stroke="#FAC775" stroke-width="0.8"/>
      <rect x="32" y="5" width="20" height="7" rx="3" fill="#EF9F27"/>
      <rect x="32" y="9" width="20" height="3" fill="#EF9F27"/>
      <text x="42" y="11" text-anchor="middle" font-family="Segoe UI,sans-serif" font-size="3.5" font-weight="700" fill="#fff">WEAK</text>
      <!-- Diamond relasi -->
      <polygon points="28,32 38,38 28,44 18,38" fill="#EAF3DE" stroke="#639922" stroke-width="1.2"/>
      <text x="28" y="40" text-anchor="middle" font-family="Segoe UI,sans-serif" font-size="3.5" font-weight="700" fill="#3B6D11">REL</text>
      <!-- Garis koneksi ke diamond -->
      <line x1="14" y1="23" x2="22" y2="34" stroke="#B5D4F4" stroke-width="0.8" stroke-dasharray="2,1.5"/>
      <line x1="42" y1="23" x2="34" y2="34" stroke="#FAC775" stroke-width="0.8" stroke-dasharray="2,1.5"/>
      <!-- Label kardinalitas -->
      <text x="17" y="30" font-family="Segoe UI,sans-serif" font-size="5" font-weight="700" fill="#fff">1</text>
      <text x="36" y="30" font-family="Segoe UI,sans-serif" font-size="5" font-weight="700" fill="#fff">N</text>
      <!-- Atribut ellipse bawah kiri -->
      <ellipse cx="12" cy="51" rx="10" ry="4.5" fill="#E6F1FB" stroke="#185FA5" stroke-width="1"/>
      <text x="12" y="52.5" text-anchor="middle" font-family="Segoe UI,sans-serif" font-size="3" fill="#185FA5" font-weight="700" text-decoration="underline">pk</text>
      <line x1="12" y1="46.5" x2="19" y2="44" stroke="#185FA5" stroke-width="0.7"/>
      <!-- Atribut multivalued bawah kanan -->
      <ellipse cx="44" cy="51" rx="10" ry="4.5" fill="#F1EFE8" stroke="#888780" stroke-width="1"/>
      <ellipse cx="44" cy="51" rx="7" ry="3" fill="none" stroke="#888780" stroke-width="0.7"/>
      <text x="44" y="52.5" text-anchor="middle" font-family="Segoe UI,sans-serif" font-size="3" fill="#5F5E5A">mv</text>
      <line x1="44" y1="46.5" x2="37" y2="44" stroke="#888780" stroke-width="0.7"/>
    </svg>
  </div>
  <!-- Wordmark dan nama aktivitas -->
  <div>
    <div style="display:flex;align-items:baseline;gap:6px;line-height:1;">
      <span style="font-size:22px;font-weight:700;color:#185FA5;letter-spacing:-0.5px;">Schema</span><span style="font-size:22px;font-weight:700;color:#EF9F27;letter-spacing:-0.5px;">Forge</span>
      <span style="font-size:11px;font-weight:500;color:#888;letter-spacing:1.5px;text-transform:uppercase;margin-left:4px;">ER Diagram Builder</span>
    </div>
    <div style="font-size:18px;font-weight:600;color:#333;margin-top:4px;">' . format_string($schemaforge->name) . '</div>
  </div>
</div>';

if ($schemaforge->intro) {
    echo $OUTPUT->box(format_module_intro('schemaforge', $schemaforge, $cm->id), 'generalbox mb-3');
}

if ($submission && $submission->status === 'graded') {
    echo '<div class="alert alert-success">
            <strong>Skor Anda: ' . number_format((float)$submission->score, 1) . '/100</strong><br>
            Umpan Balik: ' . s($submission->feedback ?? '') . '
          </div>';
}

if ($message) {
    echo '<div class="alert alert-' . $msgType . '">' . s($message) . '</div>';
}

if ($schemaforge->duedate) {
    $now = time();
    $alertType = $now > $schemaforge->duedate ? 'danger' : 'warning';
    echo '<div class="alert alert-' . $alertType . '">
            <i class="fa fa-clock"></i> Batas waktu: <strong>' . userdate($schemaforge->duedate) . '</strong>
          </div>';
}

if (has_capability('mod/schemaforge:grade', $context)) {
    echo html_writer::link(
        new moodle_url('/mod/schemaforge/grading.php', ['id' => $cm->id]),
        '📋 Kelola Penilaian', ['class' => 'btn btn-outline-secondary btn-sm mb-3']
    );
}

// ── MODEL SWITCHER ────────────────────────────────────────────────────────
echo '<div class="card mb-3 border-0 shadow-sm">
  <div class="card-body py-2 px-3">
    <div class="d-flex align-items-center gap-3 flex-wrap">
      <span class="fw-bold text-muted small">MODEL DIAGRAM:</span>
      <div class="btn-group" role="group" id="sf-model-switcher">
        <input type="radio" class="btn-check" name="sfmodel" id="sf-model-erd" value="erd" autocomplete="off" checked>
        <label class="btn btn-outline-primary btn-sm" for="sf-model-erd">
          <span class="me-1">🔷</span>ERD
          <span class="badge bg-primary ms-1 text-white" style="font-size:9px;">Entity Relationship</span>
        </label>
        <input type="radio" class="btn-check" name="sfmodel" id="sf-model-cdm" value="cdm" autocomplete="off">
        <label class="btn btn-outline-success btn-sm" for="sf-model-cdm">
          <span class="me-1">🟢</span>CDM
          <span class="badge bg-success ms-1 text-white" style="font-size:9px;">Conceptual</span>
        </label>
        <input type="radio" class="btn-check" name="sfmodel" id="sf-model-pdm" value="pdm" autocomplete="off">
        <label class="btn btn-outline-danger btn-sm" for="sf-model-pdm">
          <span class="me-1">🔴</span>PDM
          <span class="badge bg-danger ms-1 text-white" style="font-size:9px;">Physical</span>
        </label>
      </div>
      <div id="sf-model-desc" class="small text-muted fst-italic">
        ERD: Diagram konseptual entitas, relasi, dan atribut secara visual.
      </div>
    </div>
  </div>
</div>';

// ── TOOLBAR ───────────────────────────────────────────────────────────────
echo '<div class="card mb-3">
  <div class="card-body p-2">
    <div class="d-flex flex-wrap gap-2 align-items-center" id="sf-toolbar">

      <!-- ERD Toolbar -->
      <div id="sf-tb-erd" class="d-flex flex-wrap gap-2 align-items-center">
        <span class="fw-bold small text-muted">ERD:</span>
        <button class="btn btn-sm btn-primary"    id="sf-add-entity">🟦 Entitas</button>
        <button class="btn btn-sm btn-warning"    id="sf-add-weak">🔶 Entitas Lemah</button>
        <button class="btn btn-sm btn-success"    id="sf-add-relation">🔷 Relasi</button>
        <button class="btn btn-sm btn-secondary btn-sm" id="sf-add-attr-node">🏷️ Atribut</button>
      </div>

      <!-- CDM Toolbar -->
      <div id="sf-tb-cdm" class="d-flex flex-wrap gap-2 align-items-center" style="display:none!important">
        <span class="fw-bold small text-muted">CDM:</span>
        <button class="btn btn-sm btn-success"    id="sf-add-cdm-entity">🟢 Entitas</button>
        <button class="btn btn-sm btn-info"       id="sf-add-cdm-relation">🔗 Asosiasi</button>
        <button class="btn btn-sm btn-secondary"  id="sf-add-cdm-generalization">🔼 Generalisasi</button>
      </div>

      <!-- PDM Toolbar -->
      <div id="sf-tb-pdm" class="d-flex flex-wrap gap-2 align-items-center" style="display:none!important">
        <span class="fw-bold small text-muted">PDM:</span>
        <button class="btn btn-sm btn-danger"     id="sf-add-pdm-table">🔴 Tabel</button>
        <button class="btn btn-sm btn-dark"       id="sf-add-pdm-view">📄 View</button>
        <button class="btn btn-sm btn-secondary"  id="sf-add-pdm-fk">🔑 FK Link</button>
      </div>

      <div class="vr mx-1"></div>
      <button class="btn btn-sm btn-info"           id="sf-validate">✓ Validasi</button>
      <button class="btn btn-sm btn-secondary"      id="sf-generate-ddl">💻 Generate DDL</button>
      <button class="btn btn-sm btn-outline-dark"   id="sf-export-img">🖼️ Export PNG</button>
      <div class="vr mx-1"></div>
      <button class="btn btn-sm btn-outline-success" id="sf-save-draft" ' . ($isSubmitted ? 'disabled' : '') . '>
        💾 Simpan Draft
      </button>
      <button class="btn btn-sm btn-danger" id="sf-submit" ' . ($isSubmitted ? 'disabled' : '') . '>
        ' . ($isSubmitted ? '✅ Sudah Dikumpulkan' : '📤 Kumpulkan') . '
      </button>
    </div>
  </div>
</div>';

// ── CANVAS + PANEL KANAN ──────────────────────────────────────────────────
echo '<div class="row">
  <div class="col-md-8">
    <div class="card">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span id="sf-canvas-title">🎨 Canvas — <span id="sf-canvas-mode-label" class="badge bg-primary">ERD</span></span>
        <small class="text-muted">Klik kanan node untuk opsi · Drag untuk pindah · Klik badge relasi untuk ubah kardinalitas</small>
      </div>
      <div class="card-body p-0">
        <div id="sf-canvas" style="width:100%;height:560px;position:relative;overflow:hidden;background-color:#f8f9fa;background-image:linear-gradient(rgba(0,0,0,0.06) 1px,transparent 1px),linear-gradient(90deg,rgba(0,0,0,0.06) 1px,transparent 1px);background-size:24px 24px;border-radius:0 0 4px 4px;"></div>
      </div>
    </div>
  </div>
  <div class="col-md-4">

    <!-- Legend Panel -->
    <div class="card mb-3" id="sf-legend-panel">
      <div class="card-header py-2 d-flex justify-content-between align-items-center">
        <span>📖 Legenda</span>
        <button class="btn btn-sm btn-link p-0" id="sf-legend-toggle">Sembunyikan</button>
      </div>
      <div class="card-body p-2" id="sf-legend-content"></div>
    </div>

    <div class="card mb-3">
      <div class="card-header">⚙️ Properti</div>
      <div class="card-body" id="sf-properties-content">
        <p class="text-muted small">Klik node untuk edit properti.</p>
      </div>
    </div>
    <div class="card mb-3" id="sf-validation-panel" style="display:none">
      <div class="card-header">✅ Hasil Validasi</div>
      <div class="card-body" id="sf-validation-content"></div>
    </div>
    <div class="card" id="sf-ddl-panel" style="display:none">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span>💻 Generated DDL</span>
        <button id="sf-copy-ddl" class="btn btn-sm btn-outline-secondary">Salin</button>
      </div>
      <div class="card-body p-2">
        <pre id="sf-ddl-output" style="font-size:11px;max-height:260px;overflow-y:auto;margin:0"></pre>
      </div>
    </div>
  </div>
</div>';

// Form hidden
$formUrl = (new moodle_url('/mod/schemaforge/view.php', ['id' => $cm->id]))->out(false);
echo '<form id="sf-form" method="post" action="' . $formUrl . '" style="display:none">
  <input type="hidden" name="sesskey"       value="' . sesskey() . '">
  <input type="hidden" name="sf_action"     id="sf-form-action" value="">
  <input type="hidden" name="schema_json"   id="sf-form-json"   value="">
  <input type="hidden" name="generated_ddl" id="sf-form-ddl"    value="">
</form>';

// ── JAVASCRIPT ────────────────────────────────────────────────────────────
$savedJsonEscaped = json_encode($savedJson);
echo '<style>
/* Badge kardinalitas pada edge — bisa diklik */
.sf-edge-badge {
    position: absolute;
    padding: 1px 8px;
    font-size: 11px;
    font-weight: 700;
    background: #fff;
    border: 1.5px solid #0d6efd;
    border-radius: 12px;
    cursor: pointer;
    transform: translate(-50%, -50%);
    z-index: 50;
    color: #0d6efd;
    box-shadow: 0 1px 4px rgba(0,0,0,.13);
    white-space: nowrap;
    transition: background .13s, color .13s;
    user-select: none;
}
.sf-edge-badge:hover { background: #0d6efd; color: #fff; }
.sf-edge-badge.sf-fk  { border-color: #dc3545; color: #dc3545; }
.sf-edge-badge.sf-fk:hover { background: #dc3545; color: #fff; }
.sf-edge-badge.sf-gen { border-color: #6610f2; color: #6610f2; }
.sf-edge-badge.sf-gen:hover { background: #6610f2; color: #fff; }

/* Popup kardinalitas */
.sf-card-popup {
    position: absolute;
    background: #fff;
    border: 1px solid #dee2e6;
    border-radius: 10px;
    box-shadow: 0 4px 18px rgba(0,0,0,.15);
    z-index: 9999;
    padding: 10px 14px 12px;
    min-width: 210px;
    font-size: 13px;
}
.sf-card-popup h6 {
    font-size: 11px;
    font-weight: 600;
    color: #6c757d;
    margin: 0 0 8px 0;
}
.sf-card-popup .sf-opt-row {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}
.sf-card-popup .sf-opt-btn {
    padding: 3px 12px;
    border-radius: 20px;
    border: 1.5px solid #dee2e6;
    background: transparent;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
    color: #343a40;
    transition: all .13s;
}
.sf-card-popup .sf-opt-btn:hover { background: #e9ecef; }
.sf-card-popup .sf-opt-btn.sf-active { background: #0d6efd; color: #fff; border-color: #0d6efd; }
.sf-card-popup .sf-popup-sep {
    margin-top: 10px;
    padding-top: 8px;
    border-top: 1px solid #dee2e6;
    font-size: 11px;
    color: #6c757d;
}
.sf-card-popup .sf-popup-sep label {
    display: flex;
    align-items: center;
    gap: 6px;
    cursor: pointer;
}
.sf-card-popup .sf-del-btn {
    margin-top: 10px;
    width: 100%;
    padding: 4px;
    border: none;
    background: transparent;
    color: #dc3545;
    font-size: 11px;
    cursor: pointer;
    border-radius: 4px;
    text-align: center;
}
.sf-card-popup .sf-del-btn:hover { background: #fff0f0; }
</style>';

echo '<script>
(function() {
"use strict";

// ══════════════════════════════════════════════════════════════════
// STATE
// ══════════════════════════════════════════════════════════════════
var state = {
    nodes: [], edges: [],
    selected: null, dragging: null,
    dragOffset: {x:0, y:0},
    nodeCounter: 0, edgeCounter: 0,
    connectMode: false,
    // "erd" | "cdm" | "pdm"
    mode: "erd",
    // separate schemas per mode
    schemas: { erd: null, cdm: null, pdm: null },
};

var canvas, svg;

// ══════════════════════════════════════════════════════════════════
// MODEL METADATA
// ══════════════════════════════════════════════════════════════════
var MODEL_META = {
    erd: {
        label: "ERD",
        badgeClass: "bg-primary",
        desc: "ERD: Diagram konseptual entitas, relasi, dan atribut secara visual.",
        bgColor: "#f8f9fa",
        legend: [
            { shape: "rect", color: "#0d6efd", label: "Entitas" },
            { shape: "rect", color: "#fd7e14", dbl: true, label: "Entitas Lemah" },
            { shape: "diamond", color: "#198754", label: "Relasi" },
            { shape: "ellipse", color: "#6c757d", label: "Atribut" },
            { shape: "line", color: "#6c757d", label: "Koneksi" },
        ]
    },
    cdm: {
        label: "CDM",
        badgeClass: "bg-success",
        desc: "CDM: Model konseptual tingkat tinggi — entitas, asosiasi, dan generalisasi tanpa detail teknis.",
        bgColor: "#f0fff4",
        legend: [
            { shape: "rect", color: "#198754", label: "Entitas CDM" },
            { shape: "diamond", color: "#0dcaf0", label: "Asosiasi" },
            { shape: "triangle", color: "#6610f2", label: "Generalisasi/Inheritance" },
            { shape: "line", color: "#6c757d", label: "Asosiasi Link" },
            { shape: "line", color: "#6610f2", dashed: true, label: "Generalisasi Link" },
        ]
    },
    pdm: {
        label: "PDM",
        badgeClass: "bg-danger",
        desc: "PDM: Model fisik basis data — tabel, kolom, tipe data, PK/FK/UK/Index.",
        bgColor: "#fff5f5",
        legend: [
            { shape: "rect", color: "#dc3545", label: "Tabel" },
            { shape: "rect", color: "#495057", label: "View" },
            { shape: "line", color: "#dc3545", label: "FK Relationship" },
            { shape: "key", color: "#fd7e14", label: "PK (Primary Key)" },
            { shape: "key", color: "#6c757d", label: "FK (Foreign Key)" },
            { shape: "key", color: "#0d6efd", label: "UK (Unique Key)" },
        ]
    }
};

// ══════════════════════════════════════════════════════════════════
// INIT
// ══════════════════════════════════════════════════════════════════
window.addEventListener("DOMContentLoaded", function() {
    canvas = document.getElementById("sf-canvas");
    if (!canvas) return;

    svg = document.createElementNS("http://www.w3.org/2000/svg","svg");
    svg.style.cssText = "position:absolute;top:0;left:0;width:100%;height:100%;pointer-events:none;";
    canvas.appendChild(svg);

    var saved = ' . $savedJsonEscaped . ';
    if (saved && saved !== "{}") {
        try {
            var parsed = JSON.parse(saved);
            // support both old flat format and new multi-mode format
            if (parsed.schemas) {
                state.schemas = Object.assign({ erd:null, cdm:null, pdm:null }, parsed.schemas);
                state.mode = parsed.activeMode || "erd";
            } else {
                // old format: treat as ERD
                state.schemas.erd = parsed;
            }
        } catch(e) {}
    }

    bindModelSwitcher();
    bindToolbar();
    bindCanvas();
    loadCurrentMode();
    renderLegend();
    autoSave();
});

// ══════════════════════════════════════════════════════════════════
// MODEL SWITCHER
// ══════════════════════════════════════════════════════════════════
function bindModelSwitcher() {
    ["erd","cdm","pdm"].forEach(function(m) {
        var radio = document.getElementById("sf-model-" + m);
        if (!radio) return;
        radio.addEventListener("change", function() {
            if (radio.checked) switchMode(m);
        });
    });
    // set initial radio
    var r = document.getElementById("sf-model-" + state.mode);
    if (r) r.checked = true;
}

function switchMode(newMode) {
    closeCardPopup(); // tutup popup kardinalitas jika terbuka
    // Save current canvas to schema store
    state.schemas[state.mode] = captureSchema();

    // Clear canvas
    clearCanvas();
    state.mode = newMode;

    // Update UI chrome
    updateModeUI();

    // Load saved schema for new mode
    loadCurrentMode();
    renderLegend();
}

function updateModeUI() {
    var meta = MODEL_META[state.mode];

    // badge label
    var lbl = document.getElementById("sf-canvas-mode-label");
    if (lbl) { lbl.textContent = meta.label; lbl.className = "badge " + meta.badgeClass; }

    // description
    var desc = document.getElementById("sf-model-desc");
    if (desc) desc.textContent = meta.desc;

    // canvas bg
    var gridLine = "rgba(0,0,0,0.06)";
    canvas.style.backgroundColor = meta.bgColor;
    canvas.style.backgroundImage = "linear-gradient(" + gridLine + " 1px,transparent 1px),linear-gradient(90deg," + gridLine + " 1px,transparent 1px)";
    canvas.style.backgroundSize = "24px 24px";

    // toolbars
    ["erd","cdm","pdm"].forEach(function(m) {
        var tb = document.getElementById("sf-tb-" + m);
        if (tb) tb.style.display = (m === state.mode) ? "" : "none";
    });

    // hide DDL / validation panels on mode switch
    var vp = document.getElementById("sf-validation-panel");
    var dp = document.getElementById("sf-ddl-panel");
    if (vp) vp.style.display = "none";
    if (dp) dp.style.display = "none";
}

// ══════════════════════════════════════════════════════════════════
// TOOLBAR
// ══════════════════════════════════════════════════════════════════
function bindToolbar() {
    // ERD
    q("sf-add-entity",   function(){ addNode("entity",   80, 80);  });
    q("sf-add-weak",     function(){ addNode("weak",     80, 220); });
    q("sf-add-relation", function(){ addNode("relation", 270, 150); });
    q("sf-add-attr-node",function(){ addNode("attr",     200, 300); });

    // CDM
    q("sf-add-cdm-entity",         function(){ addNode("cdm_entity",       80,  80);  });
    q("sf-add-cdm-relation",       function(){ addNode("cdm_relation",     270, 150); });
    q("sf-add-cdm-generalization", function(){ addNode("cdm_generalization",200, 300); });

    // PDM
    q("sf-add-pdm-table", function(){ addNode("pdm_table", 80,  80);  });
    q("sf-add-pdm-view",  function(){ addNode("pdm_view",  80,  260); });
    q("sf-add-pdm-fk",    function(){ startEdgePDMFK(); });

    // Actions
    q("sf-validate",    validateSchema);
    q("sf-generate-ddl",generateDDL);
    q("sf-export-img",  exportImage);
    q("sf-copy-ddl", function(){
        var txt = document.getElementById("sf-ddl-output").textContent;
        navigator.clipboard.writeText(txt).then(function(){ alert("DDL berhasil disalin!"); });
    });
    q("sf-save-draft", function(){
        document.getElementById("sf-form-action").value = "save_draft";
        document.getElementById("sf-form-json").value   = getSchemaJSON();
        document.getElementById("sf-form-ddl").value    = "";
        document.getElementById("sf-form").submit();
    });
    q("sf-submit", function(){
        if (!confirm("Yakin ingin mengumpulkan? Tidak bisa diubah setelah dikumpulkan.")) return;
        generateDDL();
        var ddl = document.getElementById("sf-ddl-output")?.textContent || "";
        document.getElementById("sf-form-action").value = "submit";
        document.getElementById("sf-form-json").value   = getSchemaJSON();
        document.getElementById("sf-form-ddl").value    = ddl;
        document.getElementById("sf-form").submit();
    });
    q("sf-legend-toggle", function(){
        var lc = document.getElementById("sf-legend-content");
        var btn = document.getElementById("sf-legend-toggle");
        if (!lc) return;
        if (lc.style.display === "none") { lc.style.display=""; btn.textContent="Sembunyikan"; }
        else { lc.style.display="none"; btn.textContent="Tampilkan"; }
    });

    // Init toolbar visibility
    updateModeUI();
}

function q(id, fn) {
    var el = document.getElementById(id);
    if (el) el.addEventListener("click", fn);
}

// ══════════════════════════════════════════════════════════════════
// CANVAS EVENTS
// ══════════════════════════════════════════════════════════════════
function bindCanvas() {
    canvas.addEventListener("mousedown",   onCanvasMouseDown);
    canvas.addEventListener("mousemove",   onCanvasMouseMove);
    canvas.addEventListener("mouseup",     onCanvasMouseUp);
    canvas.addEventListener("contextmenu", function(e){ e.preventDefault(); });
}
function onCanvasMouseDown(e) {
    if (e.button === 0 && !state.dragging) {
        state.selected = null;
        state.nodes.forEach(function(n){ if(n.el) n.el.style.outline=""; });
        document.getElementById("sf-properties-content").innerHTML =
            "<p class=\"text-muted small\">Klik node untuk edit properti.</p>";
    }
}
function onCanvasMouseMove(e) {
    if (!state.dragging) return;
    var rect = canvas.getBoundingClientRect();
    state.dragging.x = Math.max(0, e.clientX - rect.left - state.dragOffset.x);
    state.dragging.y = Math.max(0, e.clientY - rect.top  - state.dragOffset.y);
    state.dragging.el.style.left = state.dragging.x + "px";
    state.dragging.el.style.top  = state.dragging.y + "px";
    redrawEdges();
}
function onCanvasMouseUp() { state.dragging = null; }

// ══════════════════════════════════════════════════════════════════
// NODE FACTORIES — berdasarkan mode & type
// ══════════════════════════════════════════════════════════════════
function defaultNodeData(type, counter) {
    var base = { id: "n"+counter, type: type, attrs: [], cardinality: "1:N" };
    switch(type) {
        // ERD
        case "entity":
            return Object.assign(base, { name:"Entitas_"+counter, attrs:[{name:"id",isPK:true,datatype:"INT",isFK:false,isUK:false}] });
        case "weak":
            return Object.assign(base, { name:"Lemah_"+counter, attrs:[{name:"id",isPK:true,datatype:"INT",isFK:false,isUK:false}] });
        case "relation":
            return Object.assign(base, { name:"Relasi_"+counter, cardinality:"1:N" });
        case "attr":
            return Object.assign(base, { name:"atribut_"+counter, isMultivalued:false, isDerived:false });
        // CDM
        case "cdm_entity":
            return Object.assign(base, { name:"Entitas_"+counter, attrs:[{name:"id",isPK:true,datatype:"INT"}], stereotype:"" });
        case "cdm_relation":
            return Object.assign(base, { name:"Asosiasi_"+counter, cardinality:"1:N" });
        case "cdm_generalization":
            return Object.assign(base, { name:"Generalisasi_"+counter });
        // PDM
        case "pdm_table":
            return Object.assign(base, {
                name:"tabel_"+counter,
                attrs:[
                    {name:"id", isPK:true, isFK:false, isUK:false, isIndex:false, datatype:"INT", nullable:false, defaultVal:"", autoIncrement:true},
                    {name:"created_at", isPK:false, isFK:false, isUK:false, isIndex:false, datatype:"DATETIME", nullable:true, defaultVal:"CURRENT_TIMESTAMP", autoIncrement:false}
                ],
                engine:"InnoDB", charset:"utf8mb4"
            });
        case "pdm_view":
            return Object.assign(base, { name:"view_"+counter, definition:"SELECT * FROM ...", attrs:[] });
        default:
            return base;
    }
}

function addNode(type, x, y) {
    state.nodeCounter++;
    var node = defaultNodeData(type, state.nodeCounter);
    node.x = x; node.y = y;
    state.nodes.push(node);
    renderNode(node);
    selectNode(node);
    return node;
}

// ══════════════════════════════════════════════════════════════════
// NODE RENDER — dispatch by type
// ══════════════════════════════════════════════════════════════════
function renderNode(node) {
    var el = document.createElement("div");
    el.id = "node-" + node.id;
    el.dataset.nodeId = node.id;
    el.style.position   = "absolute";
    el.style.left       = node.x + "px";
    el.style.top        = node.y + "px";
    el.style.cursor     = "move";
    el.style.userSelect = "none";
    el.style.zIndex     = "10";
    el.style.minWidth   = "140px";

    refreshNodeEl(el, node);

    el.addEventListener("mousedown", function(e){ onNodeMouseDown(e, node); });
    el.addEventListener("click",     function(e){ e.stopPropagation(); selectNode(node); });
    el.addEventListener("contextmenu", function(e){ e.preventDefault(); showNodeMenu(e, node); });
    canvas.insertBefore(el, svg);
    node.el = el;
    redrawEdges();
}

function refreshNodeEl(el, node) {
    switch(node.type) {
        case "entity":      renderERDEntity(el, node, false); break;
        case "weak":        renderERDEntity(el, node, true);  break;
        case "relation":    renderERDRelation(el, node);       break;
        case "attr":        renderERDAttr(el, node);           break;
        case "cdm_entity":  renderCDMEntity(el, node);         break;
        case "cdm_relation":renderCDMRelation(el, node);       break;
        case "cdm_generalization": renderCDMGen(el, node);     break;
        case "pdm_table":   renderPDMTable(el, node);          break;
        case "pdm_view":    renderPDMView(el, node);           break;
    }
}

// ─── ERD renders ─────────────────────────────────────────────────
function renderERDEntity(el, node, isWeak) {
    var headerBg = isWeak ? "#fd7e14" : "#0d6efd";
    var border   = isWeak ? "3px double #fd7e14" : "2px solid #0d6efd";
    el.style.background   = isWeak ? "#fff8e1" : "#fff";
    el.style.border       = border;
    el.style.borderRadius = "4px";

    var rows = (node.attrs || []).map(function(a) {
        var icons = "";
        if (a.isPK) icons += "<span title=\"PK\" style=\"color:#fd7e14;font-weight:700;font-size:10px;\">PK</span> ";
        if (a.isFK) icons += "<span title=\"FK\" style=\"color:#6c757d;font-size:10px;\">FK</span> ";
        return "<div style=\"padding:2px 8px;font-size:11px;border-top:1px solid #dee2e6;display:flex;gap:4px;align-items:center;\">" +
               icons + "<span>" + escHtml(a.name) + "</span>" +
               "<span style=\"color:#6c757d;margin-left:auto;\">" + escHtml(a.datatype) + "</span></div>";
    }).join("");

    el.innerHTML = "<div style=\"padding:4px 10px;font-weight:700;font-size:13px;background:" + headerBg +
                   ";color:#fff;border-radius:2px 2px 0 0;\">" + escHtml(node.name) + "</div>" + rows;
}

function renderERDRelation(el, node) {
    el.style.background = "transparent";
    el.style.border     = "none";
    el.style.textAlign  = "center";
    el.style.minWidth   = "120px";
    el.innerHTML = "<div style=\"padding:8px 14px;background:#d1fae5;border:2px solid #198754;" +
        "transform:rotate(45deg);margin:14px auto;width:76px;height:76px;" +
        "display:flex;align-items:center;justify-content:center;" +
        "font-size:11px;font-weight:700;word-break:break-word;\">" +
        "<span style=\"transform:rotate(-45deg);\">" + escHtml(node.name) + "</span></div>";
}

function renderERDAttr(el, node) {
    el.style.background = "transparent";
    el.style.border     = "none";
    el.style.textAlign  = "center";
    el.style.minWidth   = "90px";
    var borderStyle = node.isMultivalued ? "2px solid #6c757d" : "1.5px solid #6c757d";
    var bg = node.isDerived ? "#f8f9fa" : "#fff";
    el.innerHTML = "<div style=\"padding:4px 10px;background:" + bg + ";border:" + borderStyle + ";" +
        "border-radius:50%;font-size:11px;font-style:" + (node.isDerived?"italic":"normal") + ";\">" +
        escHtml(node.name) + "</div>";
    if (node.isMultivalued) {
        el.innerHTML = "<div style=\"position:relative;display:inline-block;\">" +
            "<div style=\"padding:4px 10px;background:#fff;border:1.5px solid #6c757d;border-radius:50%;font-size:11px;\">" + escHtml(node.name) + "</div>" +
            "<div style=\"position:absolute;top:-3px;left:-3px;right:-3px;bottom:-3px;border:1.5px solid #6c757d;border-radius:50%;pointer-events:none;\"></div>" +
            "</div>";
    }
}

// ─── CDM renders ─────────────────────────────────────────────────
function renderCDMEntity(el, node) {
    el.style.background   = "#f0fff4";
    el.style.border       = "2px solid #198754";
    el.style.borderRadius = "4px";

    var stereo = node.stereotype ? "<div style=\"text-align:center;font-size:10px;color:#198754;font-style:italic;\">«"+escHtml(node.stereotype)+"»</div>" : "";
    var rows = (node.attrs || []).map(function(a) {
        var icon = a.isPK ? "<span style=\"color:#198754;font-weight:700;font-size:10px;margin-right:3px;\">●</span>" : "<span style=\"margin-right:3px;opacity:0;\">●</span>";
        return "<div style=\"padding:2px 8px;font-size:11px;border-top:1px solid #c3e6cb;display:flex;gap:4px;align-items:center;\">" +
               icon + "<span>" + escHtml(a.name) + "</span>" +
               "<span style=\"color:#6c757d;margin-left:auto;font-size:10px;\">" + escHtml(a.datatype||"") + "</span></div>";
    }).join("");

    el.innerHTML = stereo +
        "<div style=\"padding:4px 10px;font-weight:700;font-size:13px;background:#198754;color:#fff;\">" + escHtml(node.name) + "</div>" +
        rows;
}

function renderCDMRelation(el, node) {
    el.style.background = "transparent";
    el.style.border     = "none";
    el.style.textAlign  = "center";
    el.style.minWidth   = "120px";
    el.innerHTML = "<div style=\"padding:8px 14px;background:#cff4fc;border:2px solid #0dcaf0;" +
        "transform:rotate(45deg);margin:14px auto;width:76px;height:76px;" +
        "display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;\">" +
        "<span style=\"transform:rotate(-45deg);\">" + escHtml(node.name) + "</span></div>";
}

function renderCDMGen(el, node) {
    el.style.background = "transparent";
    el.style.border     = "none";
    el.style.textAlign  = "center";
    el.style.minWidth   = "100px";
    // Triangle symbol
    el.innerHTML = "<div style=\"display:inline-block;width:0;height:0;" +
        "border-left:36px solid transparent;border-right:36px solid transparent;" +
        "border-bottom:50px solid #6610f2;margin:0 auto;\"></div>" +
        "<div style=\"font-size:10px;color:#6610f2;font-weight:700;margin-top:2px;\">" + escHtml(node.name) + "</div>";
}

// ─── PDM renders ─────────────────────────────────────────────────
function renderPDMTable(el, node) {
    el.style.background   = "#fff";
    el.style.border       = "2px solid #dc3545";
    el.style.borderRadius = "4px";

    var rows = (node.attrs || []).map(function(a) {
        var icons = "";
        if (a.isPK)    icons += "<span title=\"PK\" style=\"color:#fd7e14;font-size:9px;font-weight:700;\">PK</span> ";
        if (a.isFK)    icons += "<span title=\"FK\" style=\"color:#6c757d;font-size:9px;\">FK</span> ";
        if (a.isUK)    icons += "<span title=\"UK\" style=\"color:#0d6efd;font-size:9px;\">UK</span> ";
        if (a.isIndex) icons += "<span title=\"IDX\" style=\"color:#20c997;font-size:9px;\">IDX</span> ";
        var nullable = a.nullable ? "" : "<span style=\"color:#dc3545;font-size:9px;\"> NN</span>";
        var ai = a.autoIncrement ? "<span style=\"color:#6610f2;font-size:9px;\"> AI</span>" : "";
        return "<div style=\"padding:2px 6px;font-size:11px;border-top:1px solid #f5c6cb;display:flex;gap:3px;align-items:center;\">" +
               "<span style=\"min-width:30px;\">" + icons + "</span>" +
               "<span>" + escHtml(a.name) + nullable + ai + "</span>" +
               "<span style=\"color:#6c757d;margin-left:auto;font-size:10px;\">" + escHtml(a.datatype||"") + "</span></div>";
    }).join("");

    var meta = "<div style=\"padding:1px 8px;font-size:9px;background:#fff5f5;color:#6c757d;border-top:1px solid #f5c6cb;\">" +
               "Engine: " + escHtml(node.engine||"InnoDB") + " | Charset: " + escHtml(node.charset||"utf8mb4") + "</div>";

    el.innerHTML = "<div style=\"padding:4px 10px;font-weight:700;font-size:13px;background:#dc3545;color:#fff;\">" +
                   "🔴 " + escHtml(node.name) + "</div>" + rows + meta;
}

function renderPDMView(el, node) {
    el.style.background   = "#f8f9fa";
    el.style.border       = "2px dashed #495057";
    el.style.borderRadius = "4px";
    el.style.minWidth     = "150px";
    el.innerHTML = "<div style=\"padding:4px 10px;font-weight:700;font-size:13px;background:#495057;color:#fff;\">📄 " +
                   escHtml(node.name) + "</div>" +
                   "<div style=\"padding:4px 8px;font-size:10px;color:#6c757d;font-style:italic;max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;\">" +
                   escHtml(node.definition||"SELECT ...") + "</div>";
}

// ══════════════════════════════════════════════════════════════════
// NODE MOUSE / SELECT
// ══════════════════════════════════════════════════════════════════
function onNodeMouseDown(e, node) {
    if (e.button !== 0) return;
    if (state.connectMode) return;
    e.stopPropagation();
    var rect = canvas.getBoundingClientRect();
    state.dragging   = node;
    state.dragOffset = { x: e.clientX - rect.left - node.x, y: e.clientY - rect.top - node.y };
}

function selectNode(node) {
    state.nodes.forEach(function(n){ if(n.el) n.el.style.outline=""; });
    state.selected = node;
    if (node.el) node.el.style.outline = "3px solid #ffc107";
    renderPropertiesPanel(node);
}

// ══════════════════════════════════════════════════════════════════
// PROPERTIES PANEL — dispatch by mode
// ══════════════════════════════════════════════════════════════════
function renderPropertiesPanel(node) {
    var panel = document.getElementById("sf-properties-content");
    if (!panel) return;

    var html = "<div class=\"mb-2\"><span class=\"badge bg-secondary\">" + escHtml(node.type) + "</span></div>";

    // Common: name
    html += "<label class=\"form-label fw-bold small mb-0\">Nama</label>" +
            "<input type=\"text\" class=\"form-control form-control-sm mb-2\" id=\"prop-name\" value=\"" + escHtml(node.name) + "\">";

    if (node.type === "attr") {
        html += "<div class=\"form-check form-check-inline\"><input class=\"form-check-input\" type=\"checkbox\" id=\"prop-multival\" " +
                (node.isMultivalued?"checked":"") + "><label class=\"form-check-label small\" for=\"prop-multival\">Multivalued</label></div>" +
                "<div class=\"form-check form-check-inline\"><input class=\"form-check-input\" type=\"checkbox\" id=\"prop-derived\" " +
                (node.isDerived?"checked":"") + "><label class=\"form-check-label small\" for=\"prop-derived\">Derived</label></div>";

    } else if (node.type === "relation" || node.type === "cdm_relation") {
        html += "<label class=\"form-label fw-bold small mb-0\">Kardinalitas</label>" +
                "<select class=\"form-select form-select-sm mb-2\" id=\"prop-card\">" +
                ["1:1","1:N","N:M"].map(function(v){
                    return "<option value=\""+v+"\""+(node.cardinality===v?" selected":"")+">"+v+"</option>";
                }).join("") + "</select>";

    } else if (node.type === "cdm_entity") {
        html += "<label class=\"form-label fw-bold small mb-0\">Stereotype</label>" +
                "<input type=\"text\" class=\"form-control form-control-sm mb-2\" id=\"prop-stereotype\" value=\"" + escHtml(node.stereotype||"") + "\" placeholder=\"e.g. abstract\">" +
                buildAttrTable(node, ["isPK"], ["PK"]);

    } else if (node.type === "entity" || node.type === "weak") {
        html += buildAttrTable(node, ["isPK","isFK"], ["PK","FK"]);

    } else if (node.type === "pdm_table") {
        html += "<label class=\"form-label fw-bold small mb-0\">Engine</label>" +
                "<select class=\"form-select form-select-sm mb-1\" id=\"prop-engine\">" +
                ["InnoDB","MyISAM","MEMORY","CSV"].map(function(v){
                    return "<option "+(node.engine===v?"selected":"")+">"+v+"</option>";
                }).join("") + "</select>" +
                "<label class=\"form-label fw-bold small mb-0\">Charset</label>" +
                "<select class=\"form-select form-select-sm mb-2\" id=\"prop-charset\">" +
                ["utf8mb4","utf8","latin1","ascii"].map(function(v){
                    return "<option "+(node.charset===v?"selected":"")+">"+v+"</option>";
                }).join("") + "</select>" +
                buildAttrTable(node, ["isPK","isFK","isUK","isIndex","nullable","autoIncrement"], ["PK","FK","UK","IDX","NULL","AI"]);

    } else if (node.type === "pdm_view") {
        html += "<label class=\"form-label fw-bold small mb-0\">Definisi SQL</label>" +
                "<textarea class=\"form-control form-control-sm mb-2\" id=\"prop-def\" rows=\"3\">" + escHtml(node.definition||"") + "</textarea>";
    }

    panel.innerHTML = html;

    // Live bindings
    panel.querySelectorAll("input,select,textarea").forEach(function(el){
        el.addEventListener("input",  function(){ savePropPanel(node); });
        el.addEventListener("change", function(){ savePropPanel(node); });
    });

    // Add attr button (for tables / entities)
    var addBtn = panel.querySelector("#btn-add-attr");
    if (addBtn) {
        addBtn.addEventListener("click", function(){
            if (node.type === "pdm_table") {
                node.attrs.push({name:"kolom_"+node.attrs.length, isPK:false, isFK:false, isUK:false, isIndex:false, datatype:"VARCHAR(255)", nullable:true, defaultVal:"", autoIncrement:false});
            } else {
                node.attrs.push({name:"kolom_"+node.attrs.length, isPK:false, isFK:false, datatype:"VARCHAR(255)"});
            }
            renderPropertiesPanel(node);
            refreshNodeEl(node.el, node);
            redrawEdges();
        });
    }

    window._sfDelAttr = function(i) {
        node.attrs.splice(i, 1);
        renderPropertiesPanel(node);
        refreshNodeEl(node.el, node);
        redrawEdges();
    };
}

function buildAttrTable(node, flags, flagLabels) {
    var flagHeaders = flags.map(function(f,i){ return "<th class=\"text-center\" style=\"font-size:10px;\">"+flagLabels[i]+"</th>"; }).join("");
    var rows = (node.attrs||[]).map(function(a,i){
        var flagCells = flags.map(function(f){
            return "<td class=\"text-center\"><input type=\"checkbox\" class=\"form-check-input\" id=\"attr-"+f+"-"+i+"\" "+(a[f]?"checked":"")+" style=\"width:13px;height:13px;\"></td>";
        }).join("");
        return "<tr>" +
            "<td style=\"min-width:70px;\"><input type=\"text\" class=\"form-control form-control-sm px-1\" id=\"attr-n-"+i+"\" value=\""+escHtml(a.name)+"\"></td>" +
            "<td><select class=\"form-select form-select-sm px-1\" id=\"attr-t-"+i+"\">" +
            ["INT","BIGINT","SMALLINT","TINYINT","VARCHAR(255)","VARCHAR(100)","CHAR(10)","TEXT","DATE","DATETIME","TIMESTAMP","DECIMAL(10,2)","FLOAT","DOUBLE","BOOLEAN","BLOB","JSON"].map(function(t){
                return "<option "+(a.datatype===t?"selected":"")+">"+t+"</option>";
            }).join("") + "</select></td>" +
            flagCells +
            "<td><button class=\"btn btn-sm btn-outline-danger p-0 px-1\" style=\"font-size:10px;\" onclick=\"window._sfDelAttr("+i+")\">×</button></td></tr>";
    }).join("");

    return "<label class=\"form-label fw-bold small mb-0 mt-1\">Kolom/Atribut</label>" +
           "<div style=\"overflow-x:auto;max-height:220px;overflow-y:auto;\">" +
           "<table class=\"table table-sm table-bordered mb-1\" style=\"font-size:11px;min-width:320px;\">" +
           "<thead><tr><th>Nama</th><th>Tipe</th>" + flagHeaders + "<th></th></tr></thead>" +
           "<tbody>" + rows + "</tbody></table></div>" +
           "<button class=\"btn btn-sm btn-outline-primary\" id=\"btn-add-attr\">+ Kolom</button>";
}

function savePropPanel(node) {
    var getChk = function(id){ var e=document.getElementById(id); return e?e.checked:false; };

    var nameEl = document.getElementById("prop-name");
    if (nameEl) node.name = nameEl.value;

    if (node.type === "relation" || node.type === "cdm_relation") {
        var c = document.getElementById("prop-card");
        if (c) node.cardinality = c.value;

    } else if (node.type === "cdm_entity") {
        var s = document.getElementById("prop-stereotype");
        if (s) node.stereotype = s.value;
        saveAttrFlags(node, ["isPK"]);

    } else if (node.type === "entity" || node.type === "weak") {
        saveAttrFlags(node, ["isPK","isFK"]);

    } else if (node.type === "pdm_table") {
        var eng = document.getElementById("prop-engine");
        var chs = document.getElementById("prop-charset");
        if (eng) node.engine = eng.value;
        if (chs) node.charset = chs.value;
        saveAttrFlags(node, ["isPK","isFK","isUK","isIndex","nullable","autoIncrement"]);

    } else if (node.type === "pdm_view") {
        var def = document.getElementById("prop-def");
        if (def) node.definition = def.value;

    } else if (node.type === "attr") {
        node.isMultivalued = getChk("prop-multival");
        node.isDerived     = getChk("prop-derived");
    }

    refreshNodeEl(node.el, node);
    redrawEdges();
}

function saveAttrFlags(node, flags) {
    (node.attrs||[]).forEach(function(a,i){
        var n = document.getElementById("attr-n-"+i);
        var t = document.getElementById("attr-t-"+i);
        if (n) a.name     = n.value;
        if (t) a.datatype = t.value;
        flags.forEach(function(f){
            var cb = document.getElementById("attr-"+f+"-"+i);
            if (cb) a[f] = cb.checked;
        });
    });
}

// ══════════════════════════════════════════════════════════════════
// CONTEXT MENU
// ══════════════════════════════════════════════════════════════════
function showNodeMenu(e, node) {
    document.getElementById("sf-node-menu")?.remove();
    var menu = document.createElement("div");
    menu.id = "sf-node-menu";
    menu.style.cssText = "position:fixed;left:"+e.clientX+"px;top:"+e.clientY+"px;background:#fff;" +
        "border:1px solid #dee2e6;border-radius:4px;box-shadow:0 2px 8px rgba(0,0,0,.15);z-index:9999;min-width:170px;font-size:13px;";

    var items = [
        { act:"connect", label:"🔗 Sambungkan ke..." },
        { act:"duplicate", label:"📋 Duplikat" },
        { act:"delete",  label:"🗑 Hapus Node", style:"color:#dc3545;" }
    ];

    items.forEach(function(it){
        var d = document.createElement("div");
        d.style.cssText = "padding:8px 16px;cursor:pointer;" + (it.style||"");
        d.textContent = it.label;
        d.addEventListener("mouseenter", function(){ d.style.background="#f8f9fa"; });
        d.addEventListener("mouseleave", function(){ d.style.background=""; });
        d.addEventListener("click", function(){
            menu.remove();
            if (it.act === "delete")    deleteNode(node);
            if (it.act === "connect")   startConnect(node);
            if (it.act === "duplicate") duplicateNode(node);
        });
        menu.appendChild(d);
    });

    document.body.appendChild(menu);
    setTimeout(function(){ document.addEventListener("click", function(){ menu.remove(); }, {once:true}); }, 50);
}

// ══════════════════════════════════════════════════════════════════
// CONNECT / EDGE
// ══════════════════════════════════════════════════════════════════

function nodeFromPoint(x, y) {
    var rect = canvas.getBoundingClientRect();
    for (var i = state.nodes.length - 1; i >= 0; i--) {
        var n = state.nodes[i];
        if (!n.el) continue;
        var nx = n.x, ny = n.y;
        var nw = n.el.offsetWidth  || 140;
        var nh = n.el.offsetHeight || 60;
        if (x >= nx - 8 && x <= nx + nw + 8 && y >= ny - 8 && y <= ny + nh + 8) {
            return n;
        }
    }
    return null;
}

function showConnectHint(text, color) {
    var hint = document.getElementById("sf-connect-hint");
    if (!hint) {
        hint = document.createElement("div");
        hint.id = "sf-connect-hint";
        hint.style.cssText = "position:absolute;top:8px;left:50%;transform:translateX(-50%);" +
            "padding:6px 16px;border-radius:20px;font-size:12px;font-weight:600;" +
            "pointer-events:none;z-index:9000;box-shadow:0 2px 8px rgba(0,0,0,.2);";
        canvas.appendChild(hint);
    }
    hint.style.background = color || "#0d6efd";
    hint.style.color = "#fff";
    hint.textContent = text;
    hint.style.display = "";
}

function hideConnectHint() {
    var hint = document.getElementById("sf-connect-hint");
    if (hint) hint.style.display = "none";
}

function endConnectMode() {
    state.connectMode = false;
    canvas.style.cursor  = "";
    canvas.style.outline = "";
    hideConnectHint();
    state.nodes.forEach(function(n){ if(n.el) n.el.style.outline = ""; });
}

function startConnect(fromNode) {
    state.connectMode = true;
    canvas.style.cursor  = "crosshair";
    canvas.style.outline = "2px dashed #0d6efd";
    showConnectHint("🔗 Klik node tujuan untuk menghubungkan — [ESC] batal", "#0d6efd");

    if (fromNode.el) fromNode.el.style.outline = "3px solid #0d6efd";

    function onMouseUp(e) {
        if (e.button !== 0) return;

        var rect = canvas.getBoundingClientRect();
        if (e.clientX < rect.left || e.clientX > rect.right ||
            e.clientY < rect.top  || e.clientY > rect.bottom) return;

        var cx = e.clientX - rect.left;
        var cy = e.clientY - rect.top;
        var toNode = nodeFromPoint(cx, cy);

        document.removeEventListener("mouseup", onMouseUp);
        document.removeEventListener("keydown", onEsc);
        endConnectMode();

        if (toNode && toNode.id !== fromNode.id) {
            addEdge(fromNode, toNode, "1:N", "normal");
            selectNode(fromNode);
        }
    }

    function onEsc(e) {
        if (e.key === "Escape") {
            document.removeEventListener("mouseup", onMouseUp);
            document.removeEventListener("keydown", onEsc);
            endConnectMode();
        }
    }

    document.addEventListener("mouseup", onMouseUp);
    document.addEventListener("keydown", onEsc);
}

function startEdgePDMFK() {
    state.connectMode = true;
    canvas.style.cursor  = "crosshair";
    canvas.style.outline = "2px dashed #dc3545";
    showConnectHint("🔑 Klik tabel SUMBER FK — [ESC] batal", "#dc3545");

    var fromNode = null;

    function onMouseUp(e) {
        if (e.button !== 0) return;

        var rect = canvas.getBoundingClientRect();
        if (e.clientX < rect.left || e.clientX > rect.right ||
            e.clientY < rect.top  || e.clientY > rect.bottom) return;

        var cx = e.clientX - rect.left;
        var cy = e.clientY - rect.top;
        var node = nodeFromPoint(cx, cy);
        if (!node) return;

        if (!fromNode) {
            fromNode = node;
            if (fromNode.el) fromNode.el.style.outline = "3px dashed #dc3545";
            showConnectHint("🔑 Sekarang klik tabel TUJUAN FK — [ESC] batal", "#dc3545");
        } else if (fromNode.id !== node.id) {
            document.removeEventListener("mouseup", onMouseUp);
            document.removeEventListener("keydown", onEsc);
            endConnectMode();
            addEdge(fromNode, node, "1:N", "fk");
        }
    }

    function onEsc(e) {
        if (e.key === "Escape") {
            document.removeEventListener("mouseup", onMouseUp);
            document.removeEventListener("keydown", onEsc);
            endConnectMode();
        }
    }

    document.addEventListener("mouseup", onMouseUp);
    document.addEventListener("keydown", onEsc);
}

function addEdge(fromNode, toNode, cardinality, edgeType) {
    var dup = state.edges.find(function(e){
        return (e.fromId===fromNode.id && e.toId===toNode.id) ||
               (e.fromId===toNode.id  && e.toId===fromNode.id);
    });
    if (dup) return;
    state.edgeCounter++;
    state.edges.push({
        id:"e"+state.edgeCounter,
        fromId:fromNode.id,
        toId:toNode.id,
        cardinality: cardinality||"1:N",
        edgeType: edgeType||"normal"
    });
    redrawEdges();
}

function deleteNode(node) {
    state.edges = state.edges.filter(function(e){ return e.fromId!==node.id && e.toId!==node.id; });
    if (node.el) node.el.remove();
    state.nodes = state.nodes.filter(function(n){ return n.id!==node.id; });
    if (state.selected && state.selected.id === node.id) {
        state.selected = null;
        var p = document.getElementById("sf-properties-content");
        if (p) p.innerHTML = "<p class=\"text-muted small\">Klik node untuk edit properti.</p>";
    }
    redrawEdges();
}

function duplicateNode(node) {
    state.nodeCounter++;
    var copy = JSON.parse(JSON.stringify(node));
    copy.id = "n" + state.nodeCounter;
    copy.x += 30; copy.y += 30;
    copy.el = null;
    state.nodes.push(copy);
    renderNode(copy);
}

// ══════════════════════════════════════════════════════════════════
// SVG EDGES — dengan badge kardinalitas yang bisa diklik
// ══════════════════════════════════════════════════════════════════
function nodeCenter(node) {
    if (!node.el) return { x: node.x+70, y: node.y+30 };
    return { x: node.x + (node.el.offsetWidth||140)/2, y: node.y + (node.el.offsetHeight||60)/2 };
}

function redrawEdges() {
    // Bersihkan SVG lines
    while (svg.firstChild) svg.removeChild(svg.firstChild);
    // Bersihkan badge lama
    document.querySelectorAll(".sf-edge-badge").forEach(function(el){ el.remove(); });

    var defs = document.createElementNS("http://www.w3.org/2000/svg","defs");
    defs.innerHTML =
        "<marker id=\"arr-gray\"  markerWidth=\"10\" markerHeight=\"7\" refX=\"9\" refY=\"3.5\" orient=\"auto\"><polygon points=\"0 0, 10 3.5, 0 7\" fill=\"#6c757d\"/></marker>" +
        "<marker id=\"arr-red\"   markerWidth=\"10\" markerHeight=\"7\" refX=\"9\" refY=\"3.5\" orient=\"auto\"><polygon points=\"0 0, 10 3.5, 0 7\" fill=\"#dc3545\"/></marker>" +
        "<marker id=\"arr-purple\"markerWidth=\"10\" markerHeight=\"7\" refX=\"9\" refY=\"3.5\" orient=\"auto\"><polygon points=\"0 0, 10 3.5, 0 7\" fill=\"#6610f2\"/></marker>";
    svg.appendChild(defs);

    state.edges.forEach(function(edge) {
        var fn = state.nodes.find(function(n){ return n.id===edge.fromId; });
        var tn = state.nodes.find(function(n){ return n.id===edge.toId;   });
        if (!fn || !tn) return;
        var f = nodeCenter(fn), t = nodeCenter(tn);

        var isFK    = edge.edgeType === "fk";
        var isGen   = edge.edgeType === "generalization";
        var color   = isFK ? "#dc3545" : (isGen ? "#6610f2" : "#6c757d");
        var marker  = isFK ? "url(#arr-red)" : (isGen ? "url(#arr-purple)" : "url(#arr-gray)");
        var dashArr = isGen ? "6,3" : "0";

        var line = document.createElementNS("http://www.w3.org/2000/svg","line");
        line.setAttribute("x1",f.x); line.setAttribute("y1",f.y);
        line.setAttribute("x2",t.x); line.setAttribute("y2",t.y);
        line.setAttribute("stroke",color);
        line.setAttribute("stroke-width","1.5");
        line.setAttribute("stroke-dasharray",dashArr);
        line.setAttribute("marker-end",marker);
        svg.appendChild(line);

        // ── Badge kardinalitas yang bisa diklik ──
        if (edge.cardinality) {
            var mx = (f.x + t.x) / 2;
            var my = (f.y + t.y) / 2;

            var btn = document.createElement("button");
            var badgeClass = "sf-edge-badge";
            if (isFK)  badgeClass += " sf-fk";
            if (isGen) badgeClass += " sf-gen";
            btn.className = badgeClass;
            btn.textContent = edge.cardinality;
            btn.title = "Klik untuk ubah kardinalitas";
            btn.style.left = mx + "px";
            btn.style.top  = my + "px";

            btn.addEventListener("click", function(e) {
                e.stopPropagation();
                showCardinalityPopup(btn, edge, mx, my);
            });

            canvas.appendChild(btn);
        }
    });
}

// ══════════════════════════════════════════════════════════════════
// CARDINALITY POPUP
// ══════════════════════════════════════════════════════════════════
var _cardPopup = null;

function closeCardPopup() {
    if (_cardPopup) { _cardPopup.remove(); _cardPopup = null; }
}

function showCardinalityPopup(btn, edge, mx, my) {
    closeCardPopup();

    var options = ["1:1", "1:N", "N:M", "0:1", "0:N", "N:1"];
    var popup = document.createElement("div");
    popup.className = "sf-card-popup";
    _cardPopup = popup;

    // Hitung posisi popup agar tidak keluar canvas
    var left = mx + 12;
    var top  = my - 140;
    if (top < 4) top = my + 24;
    if (left + 220 > canvas.offsetWidth) left = mx - 228;
    if (left < 4) left = 4;
    popup.style.left = left + "px";
    popup.style.top  = top  + "px";

    // Judul
    var title = document.createElement("h6");
    title.textContent = "Kardinalitas relasi";
    popup.appendChild(title);

    // Tombol opsi kardinalitas
    var row = document.createElement("div");
    row.className = "sf-opt-row";
    options.forEach(function(opt) {
        var b = document.createElement("button");
        b.className = "sf-opt-btn" + (edge.cardinality === opt ? " sf-active" : "");
        b.textContent = opt;
        b.addEventListener("click", function(e) {
            e.stopPropagation();
            edge.cardinality = opt;
            closeCardPopup();
            redrawEdges();
        });
        row.appendChild(b);
    });
    popup.appendChild(row);

    // Separator + toggle FK
    var sep = document.createElement("div");
    sep.className = "sf-popup-sep";
    var fkLbl = document.createElement("label");
    var fkChk = document.createElement("input");
    fkChk.type    = "checkbox";
    fkChk.checked = (edge.edgeType === "fk");
    fkChk.addEventListener("change", function() {
        edge.edgeType = fkChk.checked ? "fk" : "normal";
        closeCardPopup();
        redrawEdges();
    });
    fkLbl.appendChild(fkChk);
    fkLbl.appendChild(document.createTextNode(" Tandai sebagai FK"));
    sep.appendChild(fkLbl);
    popup.appendChild(sep);

    // Tombol hapus relasi
    var delBtn = document.createElement("button");
    delBtn.className = "sf-del-btn";
    delBtn.textContent = "× Hapus relasi ini";
    delBtn.addEventListener("mouseenter", function(){ delBtn.style.background="#fff0f0"; });
    delBtn.addEventListener("mouseleave", function(){ delBtn.style.background="transparent"; });
    delBtn.addEventListener("click", function(e) {
        e.stopPropagation();
        state.edges = state.edges.filter(function(e2){ return e2.id !== edge.id; });
        closeCardPopup();
        redrawEdges();
    });
    popup.appendChild(delBtn);

    canvas.appendChild(popup);

    // Tutup popup saat klik di luar
    setTimeout(function() {
        document.addEventListener("click", function handler(e) {
            if (!popup.contains(e.target)) {
                closeCardPopup();
                document.removeEventListener("click", handler);
            }
        });
    }, 50);
}

// ══════════════════════════════════════════════════════════════════
// VALIDASI — per mode
// ══════════════════════════════════════════════════════════════════
function validateSchema() {
    var errors = [], warnings = [];

    if (state.mode === "erd") {
        validateERD(errors, warnings);
    } else if (state.mode === "cdm") {
        validateCDM(errors, warnings);
    } else if (state.mode === "pdm") {
        validatePDM(errors, warnings);
    }

    var panel   = document.getElementById("sf-validation-panel");
    var content = document.getElementById("sf-validation-content");
    panel.style.display = "";
    var html = "";
    if (!errors.length && !warnings.length) {
        html = "<div class=\"alert alert-success mb-0\">✅ Skema valid! Tidak ada error.</div>";
    } else {
        errors.forEach(function(e){   html += "<div class=\"alert alert-danger  py-1 mb-1\">❌ "+escHtml(e)+"</div>"; });
        warnings.forEach(function(w){ html += "<div class=\"alert alert-warning py-1 mb-1\">⚠️ "+escHtml(w)+"</div>"; });
    }
    content.innerHTML = html;
}

function validateERD(errors, warnings) {
    state.nodes.filter(function(n){ return n.type==="entity"||n.type==="weak"; }).forEach(function(n){
        if (!n.attrs.some(function(a){ return a.isPK; }))
            errors.push("Entitas \""+n.name+"\" tidak memiliki Primary Key.");
        if (n.attrs.length < 2)
            warnings.push("Entitas \""+n.name+"\" hanya memiliki "+n.attrs.length+" atribut.");
    });
    state.nodes.filter(function(n){ return n.type==="relation"; }).forEach(function(n){
        var conn = state.edges.filter(function(e){ return e.fromId===n.id||e.toId===n.id; });
        if (conn.length < 2)
            errors.push("Relasi \""+n.name+"\" harus terhubung ke minimal 2 entitas.");
    });
    state.nodes.filter(function(n){ return n.type==="entity"; }).forEach(function(n){
        var conn = state.edges.filter(function(e){ return e.fromId===n.id||e.toId===n.id; });
        if (conn.length === 0)
            warnings.push("Entitas \""+n.name+"\" belum terhubung ke relasi manapun.");
    });
    if (state.nodes.length === 0) errors.push("Canvas kosong. Tambahkan minimal satu entitas.");
}

function validateCDM(errors, warnings) {
    var entities = state.nodes.filter(function(n){ return n.type==="cdm_entity"; });
    if (!entities.length) errors.push("CDM harus memiliki minimal satu entitas.");
    entities.forEach(function(n){
        if (!n.attrs || !n.attrs.some(function(a){ return a.isPK; }))
            warnings.push("Entitas CDM \""+n.name+"\" tidak memiliki identifier (PK).");
        var conn = state.edges.filter(function(e){ return e.fromId===n.id||e.toId===n.id; });
        if (conn.length === 0)
            warnings.push("Entitas CDM \""+n.name+"\" belum dihubungkan ke asosiasi manapun.");
    });
    state.nodes.filter(function(n){ return n.type==="cdm_relation"; }).forEach(function(n){
        var conn = state.edges.filter(function(e){ return e.fromId===n.id||e.toId===n.id; });
        if (conn.length < 2)
            errors.push("Asosiasi \""+n.name+"\" harus terhubung ke minimal 2 entitas.");
    });
}

function validatePDM(errors, warnings) {
    var tables = state.nodes.filter(function(n){ return n.type==="pdm_table"; });
    if (!tables.length) errors.push("PDM harus memiliki minimal satu tabel.");
    tables.forEach(function(n){
        if (!n.attrs || !n.attrs.some(function(a){ return a.isPK; }))
            errors.push("Tabel \""+n.name+"\" tidak memiliki Primary Key.");
        var hasFKCol = n.attrs.some(function(a){ return a.isFK; });
        var hasFKEdge = state.edges.some(function(e){ return (e.fromId===n.id||e.toId===n.id) && e.edgeType==="fk"; });
        if (hasFKCol && !hasFKEdge)
            warnings.push("Tabel \""+n.name+"\" memiliki kolom FK tapi belum ada relasi FK tergambar.");
        if (n.attrs.length < 2)
            warnings.push("Tabel \""+n.name+"\" hanya memiliki "+n.attrs.length+" kolom.");
    });
}

// ══════════════════════════════════════════════════════════════════
// GENERATE DDL — per mode
// ══════════════════════════════════════════════════════════════════
function generateDDL() {
    var ddl = "";
    if (state.mode === "erd")      ddl = generateERDDDL();
    else if (state.mode === "cdm") ddl = generateCDMDDL();
    else if (state.mode === "pdm") ddl = generatePDMDDL();

    document.getElementById("sf-ddl-panel").style.display = "";
    document.getElementById("sf-ddl-output").textContent = ddl || "-- Belum ada node.";
}

function generateERDDDL() {
    var ddl = "-- ===================================\n-- ERD → DDL (auto-generated)\n-- ===================================\n\n";
    var entities = state.nodes.filter(function(n){ return n.type==="entity"||n.type==="weak"; });
    entities.forEach(function(node) {
        ddl += "CREATE TABLE " + san(node.name) + " (\n";
        var cols = node.attrs.map(function(a){
            return "    " + san(a.name) + " " + a.datatype + (a.isPK ? " NOT NULL" : "");
        });
        state.edges.forEach(function(edge){
            if (edge.toId === node.id && edge.cardinality === "1:N") {
                var other = state.nodes.find(function(n){ return n.id===edge.fromId; });
                if (other && (other.type==="entity"||other.type==="weak")) {
                    var pk = other.attrs.find(function(a){ return a.isPK; });
                    if (pk) cols.push("    " + san(other.name) + "_id " + pk.datatype + " NOT NULL");
                }
            }
        });
        var pks = node.attrs.filter(function(a){ return a.isPK; }).map(function(a){ return san(a.name); });
        if (pks.length) cols.push("    PRIMARY KEY (" + pks.join(", ") + ")");
        ddl += cols.join(",\n") + "\n);\n\n";
    });

    state.nodes.filter(function(n){ return n.type==="relation"; }).forEach(function(rel){
        var connected = state.edges
            .filter(function(e){ return e.fromId===rel.id||e.toId===rel.id; })
            .map(function(e){ return state.nodes.find(function(n){ return n.id===(e.fromId===rel.id?e.toId:e.fromId); }); })
            .filter(function(n){ return n && (n.type==="entity"||n.type==="weak"); });
        if (connected.length >= 2) {
            ddl += "-- Junction table for relation: " + rel.name + "\n";
            ddl += "CREATE TABLE " + san(rel.name) + " (\n";
            var cols2 = connected.map(function(n){
                var pk = n.attrs.find(function(a){ return a.isPK; });
                return "    " + san(n.name) + "_id " + (pk ? pk.datatype : "INT") + " NOT NULL";
            });
            cols2.push("    PRIMARY KEY (" + connected.map(function(n){ return san(n.name)+"_id"; }).join(", ") + ")");
            ddl += cols2.join(",\n") + "\n);\n\n";
        }
    });
    return ddl;
}

function generateCDMDDL() {
    var ddl = "-- ===================================\n-- CDM Notes (Conceptual — no physical DDL)\n-- ===================================\n\n";
    state.nodes.filter(function(n){ return n.type==="cdm_entity"; }).forEach(function(n){
        ddl += "-- ENTITY: " + n.name + (n.stereotype?" ["+n.stereotype+"]":"") + "\n";
        (n.attrs||[]).forEach(function(a){
            ddl += "--   " + (a.isPK?"[PK] ":"     ") + a.name + " : " + (a.datatype||"?") + "\n";
        });
        ddl += "\n";
    });
    state.nodes.filter(function(n){ return n.type==="cdm_relation"; }).forEach(function(n){
        var connected = state.edges
            .filter(function(e){ return e.fromId===n.id||e.toId===n.id; })
            .map(function(e){ return state.nodes.find(function(nd){ return nd.id===(e.fromId===n.id?e.toId:e.fromId); }); })
            .filter(Boolean);
        ddl += "-- ASSOCIATION: " + n.name + " [" + n.cardinality + "] between: " +
               connected.map(function(nd){ return nd.name; }).join(" <-> ") + "\n\n";
    });
    state.nodes.filter(function(n){ return n.type==="cdm_generalization"; }).forEach(function(n){
        var connected = state.edges
            .filter(function(e){ return e.fromId===n.id||e.toId===n.id; })
            .map(function(e){ return state.nodes.find(function(nd){ return nd.id===(e.fromId===n.id?e.toId:e.fromId); }); })
            .filter(Boolean);
        ddl += "-- GENERALIZATION: " + n.name + " -> " + connected.map(function(nd){ return nd.name; }).join(", ") + "\n\n";
    });
    return ddl;
}

function generatePDMDDL() {
    var ddl = "-- ===================================\n-- PDM → DDL (Physical Data Model)\n-- ===================================\n\n";
    state.nodes.filter(function(n){ return n.type==="pdm_table"; }).forEach(function(node){
        ddl += "CREATE TABLE `" + san(node.name) + "` (\n";
        var cols = (node.attrs||[]).map(function(a){
            var line = "    `" + san(a.name) + "` " + (a.datatype||"VARCHAR(255)");
            if (!a.nullable) line += " NOT NULL";
            if (a.autoIncrement) line += " AUTO_INCREMENT";
            if (a.defaultVal && a.defaultVal !== "") line += " DEFAULT " + a.defaultVal;
            return line;
        });
        var pks = (node.attrs||[]).filter(function(a){ return a.isPK; }).map(function(a){ return "`"+san(a.name)+"`"; });
        if (pks.length) cols.push("    PRIMARY KEY (" + pks.join(", ") + ")");
        var uks = (node.attrs||[]).filter(function(a){ return a.isUK && !a.isPK; }).map(function(a){ return "`"+san(a.name)+"`"; });
        if (uks.length) cols.push("    UNIQUE KEY uk_" + san(node.name) + " (" + uks.join(", ") + ")");
        var idxs = (node.attrs||[]).filter(function(a){ return a.isIndex && !a.isPK && !a.isUK; }).map(function(a){ return "`"+san(a.name)+"`"; });
        if (idxs.length) cols.push("    INDEX idx_" + san(node.name) + " (" + idxs.join(", ") + ")");
        ddl += cols.join(",\n") + "\n) ENGINE=" + (node.engine||"InnoDB") + " DEFAULT CHARSET=" + (node.charset||"utf8mb4") + ";\n\n";
    });

    // FK constraints
    var fkEdges = state.edges.filter(function(e){ return e.edgeType==="fk"; });
    if (fkEdges.length) {
        ddl += "-- Foreign Key Constraints\n";
        fkEdges.forEach(function(edge){
            var fromNode = state.nodes.find(function(n){ return n.id===edge.fromId; });
            var toNode   = state.nodes.find(function(n){ return n.id===edge.toId;   });
            if (!fromNode || !toNode) return;
            var toPK = (toNode.attrs||[]).find(function(a){ return a.isPK; });
            if (!toPK) return;
            ddl += "ALTER TABLE `" + san(fromNode.name) + "`\n" +
                   "  ADD CONSTRAINT fk_" + san(fromNode.name) + "_" + san(toNode.name) + "\n" +
                   "  FOREIGN KEY (`" + san(toNode.name) + "_id`)\n" +
                   "  REFERENCES `" + san(toNode.name) + "` (`" + san(toPK.name) + "`)\n" +
                   "  ON DELETE CASCADE ON UPDATE CASCADE;\n\n";
        });
    }

    // Views
    state.nodes.filter(function(n){ return n.type==="pdm_view"; }).forEach(function(node){
        ddl += "CREATE OR REPLACE VIEW `" + san(node.name) + "` AS\n  " + (node.definition||"SELECT 1") + ";\n\n";
    });

    return ddl;
}

// ══════════════════════════════════════════════════════════════════
// LEGEND
// ══════════════════════════════════════════════════════════════════
function renderLegend() {
    var content = document.getElementById("sf-legend-content");
    if (!content) return;
    var items = MODEL_META[state.mode].legend;
    var html = "<div class=\"d-flex flex-wrap gap-2\">";
    items.forEach(function(item){
        var shapeHtml = "";
        if (item.shape === "rect") {
            var outline = item.dbl ? "3px double "+item.color : "2px solid "+item.color;
            shapeHtml = "<div style=\"width:20px;height:14px;border:"+outline+";background:"+item.color+"22;display:inline-block;vertical-align:middle;\"></div>";
        } else if (item.shape === "diamond") {
            shapeHtml = "<div style=\"width:14px;height:14px;background:"+item.color+"33;border:1.5px solid "+item.color+";transform:rotate(45deg);display:inline-block;vertical-align:middle;\"></div>";
        } else if (item.shape === "ellipse") {
            shapeHtml = "<div style=\"width:20px;height:12px;border:1.5px solid "+item.color+";border-radius:50%;display:inline-block;vertical-align:middle;\"></div>";
        } else if (item.shape === "triangle") {
            shapeHtml = "<div style=\"width:0;height:0;border-left:8px solid transparent;border-right:8px solid transparent;border-bottom:14px solid "+item.color+";display:inline-block;vertical-align:middle;\"></div>";
        } else if (item.shape === "line") {
            var dash = item.dashed ? "dashed" : "solid";
            shapeHtml = "<div style=\"width:20px;border-top:2px "+dash+" "+item.color+";display:inline-block;vertical-align:middle;\"></div>";
        } else if (item.shape === "key") {
            shapeHtml = "<span style=\"font-size:12px;color:"+item.color+"\">🔑</span>";
        }
        html += "<div class=\"d-flex align-items-center gap-1\" style=\"font-size:11px;\">" +
                shapeHtml + " <span>" + escHtml(item.label) + "</span></div>";
    });
    html += "</div>";
    content.innerHTML = html;
}

// ══════════════════════════════════════════════════════════════════
// SCHEMA JSON — multi-mode format
// ══════════════════════════════════════════════════════════════════
function captureSchema() {
    return {
        nodes: state.nodes.map(function(n){
            return { id:n.id, type:n.type, x:n.x, y:n.y, name:n.name,
                     attrs:n.attrs, cardinality:n.cardinality,
                     stereotype:n.stereotype||null, isMultivalued:n.isMultivalued||false,
                     isDerived:n.isDerived||false, definition:n.definition||null,
                     engine:n.engine||null, charset:n.charset||null };
        }),
        edges: state.edges.map(function(e){
            return { id:e.id, fromId:e.fromId, toId:e.toId, cardinality:e.cardinality, edgeType:e.edgeType||"normal" };
        }),
    };
}

function getSchemaJSON() {
    state.schemas[state.mode] = captureSchema();
    return JSON.stringify({ activeMode: state.mode, schemas: state.schemas });
}

function clearCanvas() {
    state.nodes.forEach(function(n){ if(n.el) n.el.remove(); });
    // Bersihkan badge saat clear
    document.querySelectorAll(".sf-edge-badge").forEach(function(el){ el.remove(); });
    state.nodes  = [];
    state.edges  = [];
    state.selected = null;
    state.nodeCounter = 0;
    state.edgeCounter = 0;
    redrawEdges();
    var p = document.getElementById("sf-properties-content");
    if (p) p.innerHTML = "<p class=\"text-muted small\">Klik node untuk edit properti.</p>";
}

function loadCurrentMode() {
    var saved = state.schemas[state.mode];
    if (saved && saved.nodes && saved.nodes.length > 0) {
        loadSchema(saved);
    } else if (state.mode === "erd") {
        var e1 = addNode("entity", 60, 60);
        e1.name = "Contoh"; if(e1.el) refreshNodeEl(e1.el, e1);
    } else if (state.mode === "cdm") {
        var c1 = addNode("cdm_entity", 60, 60);
        c1.name = "Entitas_CDM"; if(c1.el) refreshNodeEl(c1.el, c1);
    } else if (state.mode === "pdm") {
        var p1 = addNode("pdm_table", 60, 60);
        p1.name = "tabel_contoh"; if(p1.el) refreshNodeEl(p1.el, p1);
    }
}

function loadSchema(saved) {
    if (!saved || !saved.nodes) return;
    saved.nodes.forEach(function(n) {
        state.nodeCounter++;
        var node = Object.assign({}, n, { el:null });
        state.nodes.push(node);
        renderNode(node);
    });
    if (saved.edges) {
        saved.edges.forEach(function(e) {
            var from = state.nodes.find(function(n){ return n.id===e.fromId; });
            var to   = state.nodes.find(function(n){ return n.id===e.toId;   });
            if (from && to) {
                state.edgeCounter++;
                state.edges.push({ id:e.id, fromId:e.fromId, toId:e.toId,
                                   cardinality:e.cardinality||"1:N", edgeType:e.edgeType||"normal" });
            }
        });
    }
    redrawEdges();
}

// ══════════════════════════════════════════════════════════════════
// EXPORT PNG
// ══════════════════════════════════════════════════════════════════
function exportImage() {
    var canvasEl = document.getElementById("sf-canvas");
    if (!canvasEl) return;
    if (typeof html2canvas !== "undefined") {
        html2canvas(canvasEl).then(function(c){
            var a = document.createElement("a");
            a.href = c.toDataURL("image/png");
            a.download = "schemaforge_" + state.mode + ".png";
            a.click();
        });
    } else {
        alert("Export PNG memerlukan library html2canvas. Silakan screenshot secara manual atau tambahkan html2canvas ke halaman ini.");
    }
}

// ══════════════════════════════════════════════════════════════════
// AUTO SAVE
// ══════════════════════════════════════════════════════════════════
function autoSave() {
    setInterval(function() {
        try { localStorage.setItem("sf_draft_' . $cm->id . '", getSchemaJSON()); } catch(e) {}
    }, 15000);
}

// ══════════════════════════════════════════════════════════════════
// UTILS
// ══════════════════════════════════════════════════════════════════
function escHtml(str) {
    return String(str||"").replace(/&/g,"&amp;").replace(/</g,"&lt;").replace(/>/g,"&gt;").replace(/"/g,"&quot;");
}
function san(name) {
    return (name||"kolom").replace(/[^a-zA-Z0-9_]/g,"_").toLowerCase();
}

})();
</script>';

echo $OUTPUT->footer();