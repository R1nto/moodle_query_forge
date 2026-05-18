// mod_sqlarena/amd/src/arena.js
// AMD module: SQL editor, run query via AJAX, timer, hint, leaderboard polling

define(['jquery', 'core/ajax', 'core/notification'], function($, Ajax, Notification) {

    'use strict';

    let cfg = {};
    let timerInterval = null;
    let secondsLeft   = 0;

    // ================================================================== INIT
    function init(config) {
        cfg = config;
        bindEditorButtons();
        if (cfg.mode === 'competition' && cfg.timelimit > 0) startTimer(cfg.timelimit);
        pollLeaderboard();
    }

    // ============================================================= STOP TIMER
    // Dipanggil saat jawaban benar — hentikan timer dan tampilkan waktu tersisa
    function stopTimer() {
        if (timerInterval) {
            clearInterval(timerInterval);
            timerInterval = null;
        }
        let timerEl = document.getElementById('arena-timer');
        if (timerEl) {
            timerEl.classList.remove('bg-danger');
            timerEl.classList.add('bg-success');
            let display = document.getElementById('timer-display');
            let timeStr = display ? display.textContent : formatTime(secondsLeft);
            timerEl.innerHTML = '<strong>✅ Selesai — sisa ' + timeStr + '</strong>';
        }
    }

    // ============================================================= BIND BUTTONS
    function bindEditorButtons() {
        // Run Query
        $(document).on('click', '.btn-run-query', function() {
            let btn         = $(this);
            let challengeid = parseInt(btn.data('challengeid'));
            let cmid        = parseInt(btn.data('cmid'));
            let editor      = $('.sql-editor[data-challengeid="' + challengeid + '"]');
            let query       = editor.val().trim();

            if (!query) {
                showResult('warning', 'Query tidak boleh kosong.');
                return;
            }
            if (!cmid || !challengeid) {
                showResult('danger', 'Error: cmid atau challengeid tidak valid.');
                return;
            }

            btn.prop('disabled', true)
               .html('<i class="fa fa-spinner fa-spin"></i> Menjalankan...');

            Ajax.call([{
                methodname: 'mod_sqlarena_run_query',
                args: { cmid: cmid, challengeid: challengeid, query: query },
                done: function(result) {
                    btn.prop('disabled', false)
                       .html('<i class="fa fa-play"></i> Jalankan Query');
                    // FIX: teruskan btn dan editor sebagai parameter
                    handleQueryResult(result, btn, editor);
                },
                fail: function(err) {
                    btn.prop('disabled', false)
                       .html('<i class="fa fa-play"></i> Jalankan Query');
                    let msg = err.message || err.error || JSON.stringify(err);
                    showResult('danger', 'Server error: ' + msg);
                }
            }]);
        });

        // Show Hint
        $(document).on('click', '#btn-show-hint', function() {
            $('#hint-panel').toggle();
        });

        // Clear editor
        $(document).on('click', '#btn-clear-editor', function() {
            $('.sql-editor:visible, #sql-editor').val('');
        });

        // Keyboard shortcut: Ctrl+Enter = run
        $(document).on('keydown', '.sql-editor, #sql-editor', function(e) {
            if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
                e.preventDefault();
                // Klik tombol run yang terkait dengan editor ini
                let challengeid = $(this).data('challengeid');
                if (challengeid) {
                    $('.btn-run-query[data-challengeid="' + challengeid + '"]').click();
                } else {
                    $('.btn-run-query').first().click();
                }
            }
        });
    }

    // ============================================================= HANDLE RESULT
    // FIX: terima btn dan editor sebagai parameter — bukan hanya result
    function handleQueryResult(result, btn, editor) {
        let panel   = document.getElementById('result-panel');
        let content = document.getElementById('result-content');
        if (!panel || !content) return;
        panel.style.display = '';

        // FIX: rows dari server adalah array of JSON strings — parse dulu
        let rows = [];
        if (result.rows && result.rows.length > 0) {
            rows = result.rows.map(function(r) {
                try { return JSON.parse(r); } catch(e) { return r; }
            });
        }

        if (result.is_correct) {
            // ── FIX: Hentikan timer saat jawaban benar ──
            stopTimer();

            content.innerHTML =
                '<div class="alert alert-success mb-2">' +
                  '<i class="fa fa-check-circle"></i> ' +
                  '<strong>Benar! +' + result.points_earned + ' poin</strong>' +
                  (result.streak > 1
                    ? ' <span class="badge bg-warning ms-2">🔥 ' + result.streak + 'x Streak!</span>'
                    : '') +
                '</div>' +
                renderTable(rows, result.columns);

            // Tandai tombol run sebagai selesai
            if (btn) btn.addClass('disabled').html('✅ Selesai');

            // Kunci editor
            if (editor) editor.attr('readonly', true);

            // Confetti
            showConfettiEffect();

            // Refresh leaderboard setelah 1 detik
            setTimeout(pollLeaderboard, 1000);

        } else {
            let errorHtml = '';
            if (result.error) {
                errorHtml =
                    '<div class="alert alert-danger mb-2">' +
                      '<i class="fa fa-times-circle"></i> ' +
                      '<strong>Error SQL:</strong> ' + escHtml(result.error) +
                    '</div>';
            } else {
                errorHtml =
                    '<div class="alert alert-warning mb-2">' +
                      '<i class="fa fa-exclamation-triangle"></i> ' +
                      '<strong>Belum tepat.</strong> Hasil tidak sesuai yang diharapkan.' +
                    '</div>';
            }

            let resultHtml = rows.length > 0 ? renderTable(rows, result.columns) : '';
            content.innerHTML = errorHtml + resultHtml;
        }
    }

    // ============================================================= RENDER TABLE
    function renderTable(rows, columns) {
        if (!rows || rows.length === 0) {
            return '<p class="text-muted small mb-0">Query berhasil dijalankan (0 baris).</p>';
        }

        // FIX: pastikan rows adalah array of objects
        let parsedRows = rows.map(function(r) {
            if (typeof r === 'string') { try { return JSON.parse(r); } catch(e) { return r; } }
            return r;
        });

        let cols = columns && columns.length > 0
            ? columns
            : Object.keys(parsedRows[0] || {});

        let html = '<div class="table-responsive"><table class="table table-sm table-bordered table-hover mb-0">';
        html += '<thead class="table-secondary"><tr>';
        cols.forEach(function(c) { html += '<th>' + escHtml(c) + '</th>'; });
        html += '</tr></thead><tbody>';

        parsedRows.slice(0, 50).forEach(function(row) {
            html += '<tr>';
            cols.forEach(function(c) {
                let val = (row && row[c] !== undefined && row[c] !== null) ? String(row[c]) : '';
                html += '<td>' + escHtml(val) + '</td>';
            });
            html += '</tr>';
        });

        if (parsedRows.length > 50) {
            html += '<tr><td colspan="' + cols.length + '" class="text-center text-muted small">... dan ' + (parsedRows.length - 50) + ' baris lainnya</td></tr>';
        }
        html += '</tbody></table></div>';
        return html;
    }

    // FIX: showResult hanya butuh 2 parameter (type, message) — tidak ada challengeid
    function showResult(type, message) {
        let panel   = document.getElementById('result-panel');
        let content = document.getElementById('result-content');
        if (!panel || !content) return;
        panel.style.display = '';
        let icons = {
            success: 'check-circle',
            warning: 'exclamation-triangle',
            danger:  'times-circle',
            info:    'info-circle'
        };
        content.innerHTML =
            '<div class="alert alert-' + type + ' mb-0">' +
              '<i class="fa fa-' + (icons[type] || 'info-circle') + '"></i> ' +
              escHtml(message) +
            '</div>';
    }

    // ============================================================= TIMER
    function startTimer(seconds) {
        secondsLeft = seconds;
        let display = document.getElementById('timer-display');
        let timerEl = document.getElementById('arena-timer');
        if (!timerEl) return;
        timerEl.style.display = '';

        timerInterval = setInterval(function() {
            secondsLeft--;
            if (display) display.textContent = formatTime(secondsLeft);

            if (secondsLeft <= 60) timerEl.classList.add('bg-danger');

            if (secondsLeft <= 0) {
                clearInterval(timerInterval);
                timerInterval = null;
                timerEl.innerHTML = '<strong>⏱ Waktu Habis!</strong>';
                $('.btn-run-query').addClass('disabled');
                $('.sql-editor, #sql-editor').attr('readonly', true);
                Notification.alert('Waktu Habis!', 'Sesi kompetisi telah berakhir.');
            }
        }, 1000);
    }

    function formatTime(secs) {
        let m = Math.floor(Math.max(0, secs) / 60).toString().padStart(2, '0');
        let s = Math.max(0, secs % 60).toString().padStart(2, '0');
        return m + ':' + s;
    }

    // ============================================================= LEADERBOARD POLL
    function pollLeaderboard() {
        if (!cfg.cmid) return;
        Ajax.call([{
            methodname: 'mod_sqlarena_get_leaderboard',
            args: { cmid: cfg.cmid },
            done: function(result) {
                updateLeaderboardUI(result.leaderboard || []);
            },
            fail: function() { /* silent fail */ },
        }]);
    }

    function updateLeaderboardUI(rows) {
        let tbody = document.querySelector('#leaderboard-table tbody, .leaderboard-table tbody, .table tbody');
        if (!tbody || rows.length === 0) return;
        let html = '';
        rows.forEach(function(r) {
            let medal = r.rank_position === 1 ? '🥇' : r.rank_position === 2 ? '🥈' : r.rank_position === 3 ? '🥉' : r.rank_position;
            html +=
                '<tr>' +
                  '<td>' + medal + '</td>' +
                  '<td>' + escHtml(r.firstname + ' ' + r.lastname) + '</td>' +
                  '<td><strong>' + r.total_points + '</strong></td>' +
                  '<td>' + r.challenges_ok + '</td>' +
                '</tr>';
        });
        tbody.innerHTML = html;
    }

    // Poll leaderboard setiap 15 detik jika mode kompetisi
    setInterval(function() {
        if (cfg.mode === 'competition') pollLeaderboard();
    }, 15000);

    // ============================================================= CONFETTI
    function showConfettiEffect() {
        let container = document.body;
        let colors = ['#ffc107','#28a745','#007bff','#dc3545','#6f42c1'];
        for (let i = 0; i < 35; i++) {
            let dot = document.createElement('div');
            dot.style.cssText =
                'position:fixed;' +
                'left:' + (Math.random() * 100) + 'vw;' +
                'top:-10px;' +
                'width:8px;height:8px;' +
                'border-radius:50%;' +
                'background:' + colors[Math.floor(Math.random() * colors.length)] + ';' +
                'animation:fall ' + (1 + Math.random() * 2) + 's linear forwards;' +
                'z-index:9999;';
            container.appendChild(dot);
            setTimeout(function() { if (dot.parentNode) dot.parentNode.removeChild(dot); }, 3000);
        }

        if (!document.getElementById('confetti-style')) {
            let style = document.createElement('style');
            style.id = 'confetti-style';
            style.textContent = '@keyframes fall { to { transform:translateY(105vh) rotate(720deg); opacity:0; } }';
            document.head.appendChild(style);
        }
    }

    // ============================================================= UTILS
    function escHtml(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    return { init };
});