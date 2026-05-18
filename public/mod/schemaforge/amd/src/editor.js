// mod_schemaforge/amd/src/editor.js
// AMD module: ER Diagram Builder dengan bentuk ERD standar (SVG-based)
// Bentuk standar:
//   - Entity          → Persegi panjang (rectangle)
//   - Weak Entity     → Persegi panjang ganda (double rectangle)
//   - Relation        → Belah ketupat (diamond)
//   - Identifying Rel → Belah ketupat ganda (double diamond)
//   - Attribute       → Oval/Ellipse
//   - Key Attribute   → Oval dengan teks bergaris bawah
//   - Derived Attr    → Oval putus-putus (dashed)
//   - Multivalued     → Oval ganda (double oval)

define(['jquery', 'core/ajax', 'core/notification', 'core/str'], function($, Ajax, Notification, Str) {

    'use strict';

    // ---------------------------------------------------------- constants
    const NODE_TYPES = {
        entity:       { label: 'Entitas',          shape: 'rectangle',       color: '#1a73e8', bg: '#e8f0fe' },
        weak:         { label: 'Entitas Lemah',    shape: 'double-rectangle', color: '#b31412', bg: '#fce8e6' },
        relation:     { label: 'Relasi',            shape: 'diamond',         color: '#188038', bg: '#e6f4ea' },
        identifying:  { label: 'Relasi Identifikasi', shape: 'double-diamond', color: '#e37400', bg: '#fef7e0' },
        attribute:    { label: 'Atribut',           shape: 'ellipse',         color: '#5f6368', bg: '#f1f3f4' },
        key_attr:     { label: 'Atribut Kunci',    shape: 'key-ellipse',     color: '#1a73e8', bg: '#e8f0fe' },
        derived_attr: { label: 'Atribut Turunan',  shape: 'dashed-ellipse',  color: '#5f6368', bg: '#f8f9fa' },
        multi_attr:   { label: 'Atribut Multival', shape: 'double-ellipse',  color: '#5f6368', bg: '#f1f3f4' },
    };

    const CARDINALITIES = ['1', 'N', 'M'];

    // ---------------------------------------------------------- state
    let state = {
        cmid: null,
        userid: null,
        nodes: [],
        edges: [],
        selected: null,
        dragging: null,
        dragOffset: { x: 0, y: 0 },
        connecting: null,
        nodeCounter: 0,
        edgeCounter: 0,
        sesskey: null,
        wwwroot: null,
        svgW: 0,
        svgH: 0,
    };

    let svgEl;  // satu SVG canvas untuk semua rendering

    // ============================================================== INIT
    function init(config) {
        state.cmid    = config.cmid;
        state.userid  = config.userid;
        state.sesskey = config.sesskey;
        state.wwwroot = config.wwwroot;

        let container = document.getElementById('sf-canvas');
        if (!container) return;

        // Buat SVG penuh sebagai kanvas utama
        svgEl = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svgEl.style.cssText = 'width:100%;height:100%;display:block;cursor:default;';
        svgEl.setAttribute('xmlns', 'http://www.w3.org/2000/svg');
        container.appendChild(svgEl);

        // Defs untuk marker dan filter
        svgEl.innerHTML = buildDefs();

        resizeSVG(container);
        window.addEventListener('resize', () => resizeSVG(container));

        if (config.schemaJson) {
            try { loadSchema(JSON.parse(config.schemaJson)); } catch(e) {}
        }

        bindToolbar();
        bindSVGEvents();
        autoSaveInterval();
    }

    function resizeSVG(container) {
        state.svgW = container.clientWidth;
        state.svgH = container.clientHeight;
        svgEl.setAttribute('viewBox', `0 0 ${state.svgW} ${state.svgH}`);
    }

    function buildDefs() {
        return `<defs>
            <marker id="arrow-end" markerWidth="10" markerHeight="7" refX="9" refY="3.5" orient="auto">
                <polygon points="0 0,10 3.5,0 7" fill="#80868b"/>
            </marker>
            <marker id="arrow-end-double" markerWidth="14" markerHeight="7" refX="13" refY="3.5" orient="auto">
                <polygon points="0 0,10 3.5,0 7" fill="#1a73e8"/>
                <polygon points="4 0,14 3.5,4 7" fill="#1a73e8"/>
            </marker>
            <filter id="shadow" x="-20%" y="-20%" width="140%" height="140%">
                <feDropShadow dx="0" dy="2" stdDeviation="3" flood-color="rgba(0,0,0,0.15)"/>
            </filter>
            <filter id="shadow-sel" x="-20%" y="-20%" width="140%" height="140%">
                <feDropShadow dx="0" dy="0" stdDeviation="5" flood-color="#1a73e8" flood-opacity="0.6"/>
            </filter>
        </defs>`;
    }

    // ============================================================== TOOLBAR
    function bindToolbar() {
        const map = {
            'sf-add-entity':       () => addNode('entity',       120, 80),
            'sf-add-weak':         () => addNode('weak',         120, 220),
            'sf-add-relation':     () => addNode('relation',     350, 150),
            'sf-add-identifying':  () => addNode('identifying',  350, 280),
            'sf-add-attribute':    () => addNode('attribute',    560, 80),
            'sf-add-key-attr':     () => addNode('key_attr',     560, 180),
            'sf-add-derived':      () => addNode('derived_attr', 560, 280),
            'sf-add-multi':        () => addNode('multi_attr',   560, 380),
            'sf-validate':         validateSchema,
            'sf-generate-ddl':     generateDDL,
            'sf-submit':           submitSchema,
            'sf-copy-ddl':         copyDDL,
            'sf-clear':            clearCanvas,
        };
        Object.entries(map).forEach(([id, fn]) => {
            document.getElementById(id)?.addEventListener('click', fn);
        });
    }

    // ============================================================== NODE
    function addNode(type, x, y) {
        state.nodeCounter++;
        let id = 'n' + state.nodeCounter;
        let cfg = NODE_TYPES[type] || NODE_TYPES.entity;
        let defaultName = {
            entity: 'Entitas', weak: 'Ent_Lemah', relation: 'Relasi',
            identifying: 'Rel_Id', attribute: 'atribut', key_attr: 'id_pk',
            derived_attr: 'turunan', multi_attr: 'multival',
        }[type] || 'Node';
        defaultName += '_' + state.nodeCounter;

        let node = {
            id, type, x, y, name: defaultName,
            attrs: (type === 'entity' || type === 'weak')
                ? [{ name: 'id', isPK: true, datatype: 'INT', derived: false, multival: false }]
                : [],
        };
        state.nodes.push(node);
        renderNode(node);
        selectNode(node);
    }

    function nodeSize(node) {
        // Kembalikan {w, h} sesuai tipe node
        if (node.type === 'relation' || node.type === 'identifying') {
            return { w: 120, h: 60 };
        }
        if (node.type === 'attribute' || node.type === 'key_attr' ||
            node.type === 'derived_attr' || node.type === 'multi_attr') {
            let len = Math.max(node.name.length * 7, 80);
            return { w: len, h: 36 };
        }
        // entity / weak
        let attrCount = (node.attrs || []).length;
        return { w: 150, h: 32 + attrCount * 22 };
    }

    // Gambar satu node ke SVG (hapus dulu jika ada)
    function renderNode(node) {
        document.getElementById('sfnode-' + node.id)?.remove();

        let g = document.createElementNS('http://www.w3.org/2000/svg', 'g');
        g.setAttribute('id', 'sfnode-' + node.id);
        g.setAttribute('data-node-id', node.id);
        g.style.cursor = 'move';
        g.setAttribute('filter', 'url(#shadow)');

        let { w, h } = nodeSize(node);
        let cfg = NODE_TYPES[node.type] || NODE_TYPES.entity;

        switch (node.type) {
            case 'entity':
                drawRectangle(g, node, w, h, cfg, false);
                break;
            case 'weak':
                drawRectangle(g, node, w, h, cfg, true);
                break;
            case 'relation':
                drawDiamond(g, node, w, h, cfg, false);
                break;
            case 'identifying':
                drawDiamond(g, node, w, h, cfg, true);
                break;
            case 'attribute':
                drawEllipse(g, node, w, h, cfg, 'normal');
                break;
            case 'key_attr':
                drawEllipse(g, node, w, h, cfg, 'key');
                break;
            case 'derived_attr':
                drawEllipse(g, node, w, h, cfg, 'dashed');
                break;
            case 'multi_attr':
                drawEllipse(g, node, w, h, cfg, 'double');
                break;
        }

        // Event: drag
        g.addEventListener('mousedown', e => onNodeMouseDown(e, node));
        g.addEventListener('click', e => { e.stopPropagation(); selectNode(node); });
        g.addEventListener('contextmenu', e => { e.preventDefault(); e.stopPropagation(); showNodeMenu(e, node); });

        // Masukkan sebelum overlay edges (agar edges selalu di atas)
        let edgeGroup = document.getElementById('sf-edge-group');
        if (edgeGroup) {
            svgEl.insertBefore(g, edgeGroup);
        } else {
            svgEl.appendChild(g);
        }

        node.svgG = g;
        updateNodePosition(node);
        redrawEdges();
    }

    function updateNodePosition(node) {
        if (!node.svgG) return;
        node.svgG.setAttribute('transform', `translate(${node.x}, ${node.y})`);
    }

    // ---------- Rectangle (Entity / Weak Entity)
    function drawRectangle(g, node, w, h, cfg, isDouble) {
        // Background rect
        let rect = svgRect(0, 0, w, h, 6, cfg.bg, cfg.color, 2);
        g.appendChild(rect);

        if (isDouble) {
            // Double border
            let rect2 = svgRect(4, 4, w - 8, h - 8, 4, 'none', cfg.color, 1.5);
            g.appendChild(rect2);
        }

        // Header background
        let header = svgRect(0, 0, w, 28, '6 6 0 0', cfg.color, 'none', 0);
        g.appendChild(header);

        // Nama entitas di header (bold, putih)
        let title = svgText(w / 2, 18, node.name, '#fff', 13, 'bold');
        g.appendChild(title);

        // Atribut di bawah header
        (node.attrs || []).forEach((a, i) => {
            let y = 28 + i * 22 + 15;

            // Baris latar belang bergantian
            if (i % 2 === 0) {
                let row = svgRect(1, 28 + i * 22, w - 2, 22, 0, '#f8f9fa', 'none', 0);
                g.appendChild(row);
            }

            // Icon PK / FK
            let icon = '';
            if (a.isPK) icon = '🔑';
            else if (a.isFK) icon = '🔗';

            let label = svgText(10, y, icon + ' ' + a.name, '#333', 11, a.isPK ? '600' : 'normal');
            label.setAttribute('text-anchor', 'start');
            g.appendChild(label);

            let dtype = svgText(w - 6, y, a.datatype, '#6c757d', 10, 'normal');
            dtype.setAttribute('text-anchor', 'end');
            g.appendChild(dtype);
        });
    }

    // ---------- Diamond (Relation / Identifying Relation)
    function drawDiamond(g, node, w, h, cfg, isDouble) {
        // cx=w/2, cy=h/2 — titik tengah relatif terhadap g
        let cx = w / 2, cy = h / 2;
        let pts = diamondPoints(cx, cy, w / 2 - 2, h / 2 - 2);

        let poly = document.createElementNS('http://www.w3.org/2000/svg', 'polygon');
        poly.setAttribute('points', pts);
        poly.setAttribute('fill', cfg.bg);
        poly.setAttribute('stroke', cfg.color);
        poly.setAttribute('stroke-width', '2');
        g.appendChild(poly);

        if (isDouble) {
            let pts2 = diamondPoints(cx, cy, w / 2 - 8, h / 2 - 8);
            let poly2 = document.createElementNS('http://www.w3.org/2000/svg', 'polygon');
            poly2.setAttribute('points', pts2);
            poly2.setAttribute('fill', 'none');
            poly2.setAttribute('stroke', cfg.color);
            poly2.setAttribute('stroke-width', '1.5');
            g.appendChild(poly2);
        }

        let label = svgText(cx, cy + 5, node.name, cfg.color, 12, 'bold');
        g.appendChild(label);
    }

    function diamondPoints(cx, cy, rx, ry) {
        return `${cx},${cy - ry} ${cx + rx},${cy} ${cx},${cy + ry} ${cx - rx},${cy}`;
    }

    // ---------- Ellipse (Attribute variants)
    function drawEllipse(g, node, w, h, cfg, variant) {
        let cx = w / 2, cy = h / 2;
        let rx = w / 2 - 2, ry = h / 2 - 2;

        let ell = document.createElementNS('http://www.w3.org/2000/svg', 'ellipse');
        ell.setAttribute('cx', cx); ell.setAttribute('cy', cy);
        ell.setAttribute('rx', rx); ell.setAttribute('ry', ry);
        ell.setAttribute('fill', cfg.bg);
        ell.setAttribute('stroke', cfg.color);
        ell.setAttribute('stroke-width', '1.5');
        if (variant === 'dashed') ell.setAttribute('stroke-dasharray', '5,3');
        g.appendChild(ell);

        if (variant === 'double') {
            let ell2 = document.createElementNS('http://www.w3.org/2000/svg', 'ellipse');
            ell2.setAttribute('cx', cx); ell2.setAttribute('cy', cy);
            ell2.setAttribute('rx', rx - 5); ell2.setAttribute('ry', ry - 4);
            ell2.setAttribute('fill', 'none');
            ell2.setAttribute('stroke', cfg.color);
            ell2.setAttribute('stroke-width', '1.5');
            g.appendChild(ell2);
        }

        let txt = svgText(cx, cy + 5, node.name, '#333', 12, variant === 'key' ? '700' : 'normal');
        if (variant === 'key') {
            txt.setAttribute('text-decoration', 'underline');
        }
        g.appendChild(txt);
    }

    // ---------- SVG helpers
    function svgRect(x, y, w, h, r, fill, stroke, sw) {
        let el = document.createElementNS('http://www.w3.org/2000/svg', 'rect');
        el.setAttribute('x', x); el.setAttribute('y', y);
        el.setAttribute('width', w); el.setAttribute('height', h);
        if (typeof r === 'string') el.setAttribute('rx', r.split(' ')[0]);
        else el.setAttribute('rx', r);
        el.setAttribute('fill', fill);
        if (stroke !== 'none') { el.setAttribute('stroke', stroke); el.setAttribute('stroke-width', sw); }
        return el;
    }

    function svgText(x, y, text, fill, size, weight) {
        let el = document.createElementNS('http://www.w3.org/2000/svg', 'text');
        el.setAttribute('x', x); el.setAttribute('y', y);
        el.setAttribute('fill', fill);
        el.setAttribute('font-size', size);
        el.setAttribute('font-weight', weight || 'normal');
        el.setAttribute('font-family', 'Segoe UI, system-ui, sans-serif');
        el.setAttribute('text-anchor', 'middle');
        el.setAttribute('pointer-events', 'none');
        el.textContent = text;
        return el;
    }

    // ============================================================== SELECT
    function selectNode(node) {
        // Reset semua
        state.nodes.forEach(n => {
            if (n.svgG) n.svgG.setAttribute('filter', 'url(#shadow)');
        });
        state.selected = node;
        if (node.svgG) node.svgG.setAttribute('filter', 'url(#shadow-sel)');
        renderPropertiesPanel(node);
    }

    // ============================================================== PROPERTIES PANEL
    function renderPropertiesPanel(node) {
        let panel = document.getElementById('sf-properties-content');
        if (!panel) return;

        let cfg = NODE_TYPES[node.type] || NODE_TYPES.entity;
        let isEntity = node.type === 'entity' || node.type === 'weak';
        let isRelation = node.type === 'relation' || node.type === 'identifying';
        let isAttr = !isEntity && !isRelation;

        let html = `
          <div class="mb-2">
            <span class="badge rounded-pill" style="background:${cfg.color};font-size:11px;">${cfg.label}</span>
          </div>
          <div class="mb-2">
            <label class="form-label fw-bold mb-1">Nama</label>
            <input type="text" class="form-control form-control-sm" id="prop-name" value="${escHtml(node.name)}">
          </div>`;

        if (isRelation) {
            html += `
              <div class="mb-2">
                <label class="form-label fw-bold mb-1">Kardinalitas (default edge)</label>
                <select class="form-select form-select-sm" id="prop-card">
                  <option value="1:1" ${node.cardinality==='1:1'?'selected':''}>1:1</option>
                  <option value="1:N" ${node.cardinality==='1:N'?'selected':''}>1:N</option>
                  <option value="N:M" ${node.cardinality==='N:M'?'selected':''}>N:M</option>
                </select>
              </div>`;
        }

        if (isEntity) {
            let attrRows = (node.attrs || []).map((a, i) => `
              <tr>
                <td><input type="text" class="form-control form-control-sm" id="attr-name-${i}" value="${escHtml(a.name)}"></td>
                <td>
                  <select class="form-select form-select-sm" id="attr-type-${i}">
                    ${['INT','BIGINT','VARCHAR(50)','VARCHAR(255)','TEXT','DATE','DATETIME','DECIMAL(10,2)','FLOAT','BOOLEAN','CHAR(1)'].map(t =>
                      `<option ${a.datatype===t?'selected':''}>${t}</option>`).join('')}
                  </select>
                </td>
                <td class="text-center"><input type="checkbox" class="form-check-input" id="attr-pk-${i}" ${a.isPK?'checked':''}></td>
                <td class="text-center"><input type="checkbox" class="form-check-input" id="attr-nn-${i}" ${a.notNull?'checked':''}></td>
                <td class="text-center"><input type="checkbox" class="form-check-input" id="attr-uq-${i}" ${a.unique?'checked':''}></td>
                <td><button class="btn btn-xs btn-outline-danger px-1 py-0" style="font-size:11px;" onclick="window._sfRemoveAttr(${i})">✕</button></td>
              </tr>`).join('');

            html += `
              <label class="form-label fw-bold mb-1">Atribut</label>
              <div style="overflow-x:auto;max-height:220px;overflow-y:auto;">
              <table class="table table-sm table-bordered mb-1" style="font-size:12px;">
                <thead class="table-light">
                  <tr><th>Nama</th><th>Tipe Data</th><th title="Primary Key">PK</th><th title="Not Null">NN</th><th title="Unique">UQ</th><th></th></tr>
                </thead>
                <tbody id="attr-tbody">${attrRows}</tbody>
              </table></div>
              <button class="btn btn-sm btn-outline-primary w-100 mt-1" id="add-attr-btn">＋ Tambah Atribut</button>`;
        }

        html += `
          <hr class="my-2">
          <button class="btn btn-sm btn-outline-danger w-100" id="prop-delete-btn">🗑 Hapus Node</button>`;

        panel.innerHTML = html;

        // Bind perubahan
        panel.querySelectorAll('input, select').forEach(el => {
            el.addEventListener('change', () => savePropertiesFromPanel(node));
            el.addEventListener('input',  () => savePropertiesFromPanel(node));
        });

        document.getElementById('add-attr-btn')?.addEventListener('click', () => {
            node.attrs.push({ name: 'kolom_baru', isPK: false, notNull: false, unique: false, datatype: 'VARCHAR(255)' });
            renderNode(node);
            renderPropertiesPanel(node);
        });

        document.getElementById('prop-delete-btn')?.addEventListener('click', () => deleteNode(node));

        window._sfRemoveAttr = (i) => {
            node.attrs.splice(i, 1);
            renderNode(node);
            renderPropertiesPanel(node);
        };
    }

    function savePropertiesFromPanel(node) {
        let nameEl = document.getElementById('prop-name');
        if (nameEl) node.name = nameEl.value;

        if (node.type === 'relation' || node.type === 'identifying') {
            let cardEl = document.getElementById('prop-card');
            if (cardEl) node.cardinality = cardEl.value;
        } else {
            (node.attrs || []).forEach((a, i) => {
                let n  = document.getElementById('attr-name-' + i);
                let t  = document.getElementById('attr-type-' + i);
                let pk = document.getElementById('attr-pk-' + i);
                let nn = document.getElementById('attr-nn-' + i);
                let uq = document.getElementById('attr-uq-' + i);
                if (n)  a.name    = n.value;
                if (t)  a.datatype = t.value;
                if (pk) a.isPK    = pk.checked;
                if (nn) a.notNull = nn.checked;
                if (uq) a.unique  = uq.checked;
            });
        }
        renderNode(node);
        redrawEdges();
    }

    // ============================================================== DRAG
    function onNodeMouseDown(e, node) {
        if (e.button !== 0) return;
        e.stopPropagation();
        let rect = svgEl.getBoundingClientRect();
        let scale = state.svgW / rect.width;
        state.dragging = node;
        state.dragOffset = {
            x: (e.clientX - rect.left) * scale - node.x,
            y: (e.clientY - rect.top)  * scale - node.y,
        };
    }

    function bindSVGEvents() {
        svgEl.addEventListener('mousedown', e => {
            if (e.button === 0 && !state.dragging) {
                state.selected = null;
                state.nodes.forEach(n => n.svgG && n.svgG.setAttribute('filter', 'url(#shadow)'));
                let panel = document.getElementById('sf-properties-content');
                if (panel) panel.innerHTML = '<p class="text-muted small">Klik node untuk edit properti.</p>';
            }
        });

        svgEl.addEventListener('mousemove', e => {
            if (!state.dragging) return;
            let rect = svgEl.getBoundingClientRect();
            let scale = state.svgW / rect.width;
            state.dragging.x = Math.max(0, (e.clientX - rect.left) * scale - state.dragOffset.x);
            state.dragging.y = Math.max(0, (e.clientY - rect.top)  * scale - state.dragOffset.y);
            updateNodePosition(state.dragging);
            redrawEdges();
        });

        svgEl.addEventListener('mouseup', () => { state.dragging = null; });
        svgEl.addEventListener('mouseleave', () => { state.dragging = null; });
        svgEl.addEventListener('contextmenu', e => e.preventDefault());
    }

    // ============================================================== CONTEXT MENU
    function showNodeMenu(e, node) {
        document.getElementById('sf-node-menu')?.remove();
        let menu = document.createElement('div');
        menu.id = 'sf-node-menu';
        menu.style.cssText = `position:fixed;left:${e.clientX}px;top:${e.clientY}px;
            background:#fff;border:1px solid #dee2e6;border-radius:6px;
            box-shadow:0 4px 16px rgba(0,0,0,.15);z-index:9999;min-width:180px;font-size:13px;overflow:hidden;`;

        let items = [
            { icon: '🔗', label: 'Sambungkan ke...', action: 'connect' },
            { icon: '📋', label: 'Duplikat Node', action: 'duplicate' },
            { icon: '🗑', label: 'Hapus Node', action: 'delete', danger: true },
        ];

        items.forEach(item => {
            let div = document.createElement('div');
            div.style.cssText = `padding:9px 16px;cursor:pointer;display:flex;align-items:center;gap:8px;
                color:${item.danger ? '#dc3545' : '#333'};`;
            div.innerHTML = `<span>${item.icon}</span><span>${item.label}</span>`;
            div.addEventListener('mouseenter', () => div.style.background = '#f8f9fa');
            div.addEventListener('mouseleave', () => div.style.background = '');
            div.addEventListener('click', () => {
                menu.remove();
                if (item.action === 'delete')    deleteNode(node);
                if (item.action === 'connect')   startConnect(node);
                if (item.action === 'duplicate') duplicateNode(node);
            });
            menu.appendChild(div);
        });

        document.body.appendChild(menu);
        setTimeout(() => document.addEventListener('click', () => menu.remove(), { once: true }), 50);
    }

    // ============================================================== CONNECT
    function startConnect(fromNode) {
        state.connecting = fromNode;
        svgEl.style.cursor = 'crosshair';

        // Toast hint
        showToast('Klik node tujuan untuk membuat koneksi. Tekan Esc untuk batal.', 'info');

        function onTargetClick(e) {
            let target = e.target.closest('[data-node-id]');
            if (target && target.dataset.nodeId !== fromNode.id) {
                let toNode = state.nodes.find(n => n.id === target.dataset.nodeId);
                if (toNode) addEdge(fromNode, toNode);
            }
            svgEl.style.cursor = '';
            state.connecting = null;
            svgEl.removeEventListener('click', onTargetClick);
            document.removeEventListener('keydown', onEsc);
        }

        function onEsc(e) {
            if (e.key === 'Escape') {
                svgEl.style.cursor = '';
                state.connecting = null;
                svgEl.removeEventListener('click', onTargetClick);
                document.removeEventListener('keydown', onEsc);
            }
        }

        svgEl.addEventListener('click', onTargetClick);
        document.addEventListener('keydown', onEsc);
    }

    function addEdge(fromNode, toNode) {
        if (state.edges.find(e =>
            (e.fromId === fromNode.id && e.toId === toNode.id) ||
            (e.fromId === toNode.id  && e.toId === fromNode.id))) {
            showToast('Koneksi sudah ada!', 'warning');
            return;
        }
        state.edgeCounter++;

        // Default cardinality berdasarkan jenis koneksi
        let card = '1:N';
        if (fromNode.type === 'attribute' || toNode.type === 'attribute' ||
            fromNode.type === 'key_attr' || toNode.type === 'key_attr' ||
            fromNode.type === 'derived_attr' || toNode.type === 'derived_attr' ||
            fromNode.type === 'multi_attr' || toNode.type === 'multi_attr') {
            card = '';  // atribut tidak pakai kardinalitas
        }

        let edge = {
            id: 'e' + state.edgeCounter,
            fromId: fromNode.id,
            toId: toNode.id,
            cardinality: card,
            fromCard: '1',   // kardinalitas di sisi fromNode
            toCard: 'N',     // kardinalitas di sisi toNode
            participation: 'partial', // partial | total
        };
        state.edges.push(edge);
        redrawEdges();
        // Langsung buka editor edge di panel kanan
        showEdgeProperties(edge);
    }

    function showEdgeProperties(edge) {
        let panel = document.getElementById('sf-properties-content');
        if (!panel) return;

        let fromNode = state.nodes.find(n => n.id === edge.fromId);
        let toNode   = state.nodes.find(n => n.id === edge.toId);

        panel.innerHTML = `
          <div class="mb-2"><span class="badge bg-secondary">Koneksi / Garis</span></div>
          <div class="mb-2">
            <label class="form-label fw-bold mb-1">Dari → ${escHtml(fromNode?.name || '?')}</label>
            <select class="form-select form-select-sm" id="edge-from-card">
              ${CARDINALITIES.map(c => `<option ${edge.fromCard===c?'selected':''}>${c}</option>`).join('')}
            </select>
          </div>
          <div class="mb-2">
            <label class="form-label fw-bold mb-1">Ke → ${escHtml(toNode?.name || '?')}</label>
            <select class="form-select form-select-sm" id="edge-to-card">
              ${CARDINALITIES.map(c => `<option ${edge.toCard===c?'selected':''}>${c}</option>`).join('')}
            </select>
          </div>
          <div class="mb-2">
            <label class="form-label fw-bold mb-1">Partisipasi</label>
            <select class="form-select form-select-sm" id="edge-participation">
              <option value="partial" ${edge.participation==='partial'?'selected':''}>Parsial (garis tunggal)</option>
              <option value="total"   ${edge.participation==='total'?'selected':''}>Total (garis ganda)</option>
            </select>
          </div>
          <hr class="my-2">
          <button class="btn btn-sm btn-outline-danger w-100" id="edge-delete-btn">🗑 Hapus Koneksi</button>`;

        ['edge-from-card','edge-to-card','edge-participation'].forEach(id => {
            document.getElementById(id)?.addEventListener('change', () => {
                edge.fromCard = document.getElementById('edge-from-card')?.value || '1';
                edge.toCard   = document.getElementById('edge-to-card')?.value || 'N';
                edge.participation = document.getElementById('edge-participation')?.value || 'partial';
                edge.cardinality = edge.fromCard + ':' + edge.toCard;
                redrawEdges();
            });
        });

        document.getElementById('edge-delete-btn')?.addEventListener('click', () => {
            state.edges = state.edges.filter(e => e.id !== edge.id);
            redrawEdges();
            panel.innerHTML = '<p class="text-muted small">Klik node untuk edit properti.</p>';
        });
    }

    // ============================================================== EDGES (SVG)
    function redrawEdges() {
        // Pastikan ada grup untuk edge
        let edgeGroup = document.getElementById('sf-edge-group');
        if (!edgeGroup) {
            edgeGroup = document.createElementNS('http://www.w3.org/2000/svg', 'g');
            edgeGroup.setAttribute('id', 'sf-edge-group');
            svgEl.appendChild(edgeGroup);
        }

        // Kosongkan
        while (edgeGroup.firstChild) edgeGroup.removeChild(edgeGroup.firstChild);

        state.edges.forEach(edge => {
            let fn = state.nodes.find(n => n.id === edge.fromId);
            let tn = state.nodes.find(n => n.id === edge.toId);
            if (!fn || !tn) return;

            let { w: fw, h: fh } = nodeSize(fn);
            let { w: tw, h: th } = nodeSize(tn);
            let fx = fn.x + fw / 2, fy = fn.y + fh / 2;
            let tx = tn.x + tw / 2, ty = tn.y + th / 2;

            let isAttrEdge = ['attribute','key_attr','derived_attr','multi_attr']
                .includes(fn.type) || ['attribute','key_attr','derived_attr','multi_attr'].includes(tn.type);

            // Garis utama
            let line = document.createElementNS('http://www.w3.org/2000/svg', 'line');
            line.setAttribute('x1', fx); line.setAttribute('y1', fy);
            line.setAttribute('x2', tx); line.setAttribute('y2', ty);
            line.setAttribute('stroke', isAttrEdge ? '#80868b' : '#333');
            line.setAttribute('stroke-width', isAttrEdge ? '1' : '1.5');

            if (isAttrEdge) {
                // Atribut: garis tipis abu-abu, tanpa kardinalitas
                edgeGroup.appendChild(line);
                return;
            }

            edgeGroup.appendChild(line);

            // Garis ganda untuk partisipasi total
            if (edge.participation === 'total') {
                let dx = ty - fy, dy = fx - tx;
                let len = Math.sqrt(dx*dx + dy*dy) || 1;
                let offset = 4;
                let line2 = document.createElementNS('http://www.w3.org/2000/svg', 'line');
                line2.setAttribute('x1', fx + dx/len*offset); line2.setAttribute('y1', fy + dy/len*offset);
                line2.setAttribute('x2', tx + dx/len*offset); line2.setAttribute('y2', ty + dy/len*offset);
                line2.setAttribute('stroke', '#333'); line2.setAttribute('stroke-width', '1.5');
                edgeGroup.appendChild(line2);
            }

            // Kardinalitas di ujung garis
            if (edge.fromCard || edge.toCard) {
                let mx = fx + (tx - fx) * 0.15;
                let my = fy + (ty - fy) * 0.15;
                let cardFrom = svgCardLabel(mx, my, edge.fromCard || '1');
                edgeGroup.appendChild(cardFrom);

                let ex = fx + (tx - fx) * 0.85;
                let ey = fy + (ty - fy) * 0.85;
                let cardTo = svgCardLabel(ex, ey, edge.toCard || 'N');
                edgeGroup.appendChild(cardTo);
            }

            // Tanda crow's foot untuk N/M
            if (edge.toCard === 'N' || edge.toCard === 'M') {
                drawCrowsFoot(edgeGroup, fx, fy, tx, ty);
            }
            if (edge.fromCard === 'N' || edge.fromCard === 'M') {
                drawCrowsFoot(edgeGroup, tx, ty, fx, fy);
            }
        });

        // Angkat edge group ke depan (di atas node)
        svgEl.appendChild(edgeGroup);
    }

    function svgCardLabel(x, y, text) {
        let bg = document.createElementNS('http://www.w3.org/2000/svg', 'rect');
        bg.setAttribute('x', x - 9); bg.setAttribute('y', y - 10);
        bg.setAttribute('width', 18); bg.setAttribute('height', 14);
        bg.setAttribute('rx', 3); bg.setAttribute('fill', '#fff');
        bg.setAttribute('stroke', '#dee2e6'); bg.setAttribute('stroke-width', '1');

        let txt = svgText(x, y, text, '#1a73e8', 11, '700');
        txt.setAttribute('pointer-events', 'none');

        let g = document.createElementNS('http://www.w3.org/2000/svg', 'g');
        g.appendChild(bg); g.appendChild(txt);
        return g;
    }

    // Crow's foot notation: tanda "banyak" di ujung garis
    function drawCrowsFoot(parent, x1, y1, x2, y2) {
        let dx = x2 - x1, dy = y2 - y1;
        let len = Math.sqrt(dx*dx + dy*dy) || 1;
        let ux = dx/len, uy = dy/len;
        let px = -uy, py = ux; // perpendicular

        let ex = x2 - ux * 15, ey = y2 - uy * 15; // titik 15px dari ujung
        let spread = 8;

        let path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
        let d = `M ${x2} ${y2} L ${ex + px*spread} ${ey + py*spread}
                 M ${x2} ${y2} L ${ex - px*spread} ${ey - py*spread}
                 M ${x2} ${y2} L ${ex} ${ey}`;
        path.setAttribute('d', d);
        path.setAttribute('stroke', '#333');
        path.setAttribute('stroke-width', '1.5');
        path.setAttribute('fill', 'none');
        parent.appendChild(path);
    }

    // ============================================================== DELETE / DUPLICATE
    function deleteNode(node) {
        state.edges = state.edges.filter(e => e.fromId !== node.id && e.toId !== node.id);
        node.svgG?.remove();
        state.nodes = state.nodes.filter(n => n.id !== node.id);
        state.selected = null;
        let panel = document.getElementById('sf-properties-content');
        if (panel) panel.innerHTML = '<p class="text-muted small">Klik node untuk edit properti.</p>';
        redrawEdges();
    }

    function duplicateNode(node) {
        let offset = 30;
        state.nodeCounter++;
        let id = 'n' + state.nodeCounter;
        let newNode = {
            id,
            type: node.type,
            x: node.x + offset,
            y: node.y + offset,
            name: node.name + '_copy',
            attrs: JSON.parse(JSON.stringify(node.attrs || [])),
            cardinality: node.cardinality,
        };
        state.nodes.push(newNode);
        renderNode(newNode);
        selectNode(newNode);
    }

    // ============================================================== CLEAR
    function clearCanvas() {
        if (!confirm('Yakin ingin menghapus semua elemen di kanvas?')) return;
        state.nodes.forEach(n => n.svgG?.remove());
        state.nodes = [];
        state.edges = [];
        state.selected = null;
        redrawEdges();
    }

    // ============================================================== VALIDATE
    function validateSchema() {
        let errors = [], warnings = [];

        let entities = state.nodes.filter(n => n.type === 'entity' || n.type === 'weak');
        let relations = state.nodes.filter(n => n.type === 'relation' || n.type === 'identifying');

        if (entities.length === 0) {
            errors.push('Diagram belum memiliki entitas. Tambahkan minimal satu Entitas.');
        }

        entities.forEach(n => {
            let pks = (n.attrs || []).filter(a => a.isPK);
            if (pks.length === 0) errors.push(`Entitas "${n.name}" tidak memiliki Primary Key.`);
            if ((n.attrs || []).length < 2) warnings.push(`Entitas "${n.name}" hanya memiliki ${n.attrs.length} atribut. Pertimbangkan menambah lebih banyak.`);

            let connectedEdges = state.edges.filter(e => e.fromId === n.id || e.toId === n.id);
            if (connectedEdges.length === 0) warnings.push(`Entitas "${n.name}" tidak terhubung ke relasi manapun.`);
        });

        relations.forEach(n => {
            let connected = state.edges.filter(e => e.fromId === n.id || e.toId === n.id);
            if (connected.length < 2) errors.push(`Relasi "${n.name}" harus terhubung ke minimal 2 entitas.`);
        });

        // Cek weak entity harus punya identifying relation
        state.nodes.filter(n => n.type === 'weak').forEach(n => {
            let hasIdentifying = state.edges.some(e => {
                let other = state.nodes.find(o => o.id === (e.fromId === n.id ? e.toId : e.fromId));
                return (e.fromId === n.id || e.toId === n.id) && other?.type === 'identifying';
            });
            if (!hasIdentifying) warnings.push(`Entitas Lemah "${n.name}" sebaiknya terhubung ke Relasi Identifikasi.`);
        });

        let panel = document.getElementById('sf-validation-panel');
        let content = document.getElementById('sf-validation-content');
        panel.style.display = '';

        let html = '';
        if (errors.length === 0 && warnings.length === 0) {
            html = '<div class="alert alert-success mb-0"><i class="fa fa-check-circle"></i> Skema valid! Tidak ada masalah ditemukan.</div>';
        } else {
            errors.forEach(e => html += `<div class="alert alert-danger py-1 mb-1 small"><i class="fa fa-times-circle"></i> ${escHtml(e)}</div>`);
            warnings.forEach(w => html += `<div class="alert alert-warning py-1 mb-1 small"><i class="fa fa-exclamation-triangle"></i> ${escHtml(w)}</div>`);
        }
        content.innerHTML = html;
    }

    // ============================================================== DDL
    function generateDDL() {
        let ddl = '';
        let entities = state.nodes.filter(n => n.type === 'entity' || n.type === 'weak');

        entities.forEach(node => {
            ddl += `-- =============================================\n`;
            ddl += `-- Tabel: ${node.name}${node.type === 'weak' ? ' (Entitas Lemah)' : ''}\n`;
            ddl += `-- =============================================\n`;
            ddl += `CREATE TABLE ${sanitizeName(node.name)} (\n`;

            let cols = (node.attrs || []).map(a => {
                let col = `    ${sanitizeName(a.name)} ${a.datatype}`;
                if (a.isPK || a.notNull) col += ' NOT NULL';
                if (a.unique && !a.isPK) col += ' UNIQUE';
                return col;
            });

            // Tambah FK dari relasi 1:N (sisi "banyak")
            state.edges.forEach(edge => {
                let other = null;
                if (edge.fromId === node.id) other = state.nodes.find(n => n.id === edge.toId);
                if (edge.toId   === node.id) other = state.nodes.find(n => n.id === edge.fromId);
                if (other && (other.type === 'entity' || other.type === 'weak')) {
                    let isMany = (edge.toCard === 'N' || edge.toCard === 'M') && edge.toId === node.id;
                    if (isMany) {
                        let pkAttr = (other.attrs || []).find(a => a.isPK);
                        if (pkAttr) {
                            cols.push(`    ${sanitizeName(other.name)}_${sanitizeName(pkAttr.name)} ${pkAttr.datatype} NOT NULL`);
                        }
                    }
                }
            });

            let pks = (node.attrs || []).filter(a => a.isPK).map(a => sanitizeName(a.name));
            if (pks.length > 0) cols.push(`    PRIMARY KEY (${pks.join(', ')})`);

            // FK constraints
            state.edges.forEach(edge => {
                let other = null;
                let isTo = false;
                if (edge.toId === node.id) { other = state.nodes.find(n => n.id === edge.fromId); isTo = true; }
                if (other && (other.type === 'entity' || other.type === 'weak')) {
                    let isMany = (edge.toCard === 'N' || edge.toCard === 'M') && isTo;
                    if (isMany) {
                        let pkAttr = (other.attrs || []).find(a => a.isPK);
                        if (pkAttr) {
                            let fkCol = `${sanitizeName(other.name)}_${sanitizeName(pkAttr.name)}`;
                            cols.push(`    CONSTRAINT fk_${sanitizeName(node.name)}_${sanitizeName(other.name)}\n` +
                                      `        FOREIGN KEY (${fkCol})\n` +
                                      `        REFERENCES ${sanitizeName(other.name)}(${sanitizeName(pkAttr.name)})`);
                        }
                    }
                }
            });

            ddl += cols.join(',\n') + '\n);\n\n';
        });

        // Tabel junction untuk relasi N:M
        state.nodes.filter(n => n.type === 'relation' || n.type === 'identifying').forEach(rel => {
            let connected = state.edges
                .filter(e => e.fromId === rel.id || e.toId === rel.id)
                .map(e => state.nodes.find(n => n.id === (e.fromId === rel.id ? e.toId : e.fromId)))
                .filter(Boolean)
                .filter(n => n.type === 'entity' || n.type === 'weak');

            if (connected.length >= 2) {
                let hasNM = state.edges.some(e =>
                    (e.fromId === rel.id || e.toId === rel.id) &&
                    (e.fromCard === 'N' || e.fromCard === 'M' || e.toCard === 'N' || e.toCard === 'M'));

                if (hasNM || rel.type === 'identifying') {
                    ddl += `-- Tabel junction: ${rel.name}\n`;
                    ddl += `CREATE TABLE ${sanitizeName(rel.name)} (\n`;
                    let cols = connected.map(n => {
                        let pk = (n.attrs || []).find(a => a.isPK);
                        return `    ${sanitizeName(n.name)}_id ${pk ? pk.datatype : 'INT'} NOT NULL`;
                    });
                    let pks = connected.map(n => sanitizeName(n.name) + '_id');
                    cols.push(`    PRIMARY KEY (${pks.join(', ')})`);
                    connected.forEach(n => {
                        let pk = (n.attrs || []).find(a => a.isPK);
                        if (pk) {
                            cols.push(`    CONSTRAINT fk_${sanitizeName(rel.name)}_${sanitizeName(n.name)}\n` +
                                      `        FOREIGN KEY (${sanitizeName(n.name)}_id)\n` +
                                      `        REFERENCES ${sanitizeName(n.name)}(${sanitizeName(pk.name)})`);
                        }
                    });
                    ddl += cols.join(',\n') + '\n);\n\n';
                }
            }
        });

        let panel = document.getElementById('sf-ddl-panel');
        let output = document.getElementById('sf-ddl-output');
        panel.style.display = '';
        output.textContent = ddl || '-- Belum ada entitas untuk di-generate.';
    }

    function copyDDL() {
        let text = document.getElementById('sf-ddl-output')?.textContent || '';
        navigator.clipboard.writeText(text).then(() => showToast('DDL berhasil disalin!', 'success'));
    }

    // ============================================================== SUBMIT & SAVE
    function getSchemaJSON() {
        return JSON.stringify({
            nodes: state.nodes.map(n => ({
                id: n.id, type: n.type, x: n.x, y: n.y,
                name: n.name, attrs: n.attrs || [], cardinality: n.cardinality
            })),
            edges: state.edges.map(e => ({
                id: e.id, fromId: e.fromId, toId: e.toId,
                cardinality: e.cardinality,
                fromCard: e.fromCard, toCard: e.toCard,
                participation: e.participation,
            })),
        });
    }

    function loadSchema(saved) {
        state.nodes = []; state.edges = [];
        // Hapus semua node SVG
        svgEl.querySelectorAll('[data-node-id]').forEach(el => el.remove());
        document.getElementById('sf-edge-group')?.remove();

        let maxId = 0;
        (saved.nodes || []).forEach(n => {
            let node = {
                id: n.id, type: n.type, x: n.x, y: n.y,
                name: n.name, attrs: n.attrs || [], cardinality: n.cardinality
            };
            state.nodes.push(node);
            renderNode(node);
            let num = parseInt(n.id.replace('n','')) || 0;
            if (num > maxId) maxId = num;
        });
        state.nodeCounter = maxId;

        let maxEId = 0;
        (saved.edges || []).forEach(e => {
            let fn = state.nodes.find(n => n.id === e.fromId);
            let tn = state.nodes.find(n => n.id === e.toId);
            if (fn && tn) {
                state.edges.push({
                    id: e.id, fromId: e.fromId, toId: e.toId,
                    cardinality: e.cardinality,
                    fromCard: e.fromCard || '1', toCard: e.toCard || 'N',
                    participation: e.participation || 'partial',
                });
                let num = parseInt(e.id.replace('e','')) || 0;
                if (num > maxEId) maxEId = num;
            }
        });
        state.edgeCounter = maxEId;
        redrawEdges();
    }

    function autoSaveInterval() {
        setInterval(() => {
            Ajax.call([{
                methodname: 'mod_schemaforge_save_draft',
                args: { cmid: state.cmid, schema_json: getSchemaJSON() },
            }]);
        }, 30000);
    }

    function submitSchema() {
        let btn = document.getElementById('sf-submit');
        if (btn?.classList.contains('disabled')) return;

        generateDDL();
        let ddl = document.getElementById('sf-ddl-output')?.textContent || '';

        Ajax.call([{
            methodname: 'mod_schemaforge_submit',
            args: { cmid: state.cmid, schema_json: getSchemaJSON(), generated_ddl: ddl },
            done: function(result) {
                if (result.success) {
                    Notification.alert('Berhasil!',
                        'Desain skema berhasil dikumpulkan. Skor sementara: ' + (result.score ?? 'Menunggu penilaian'));
                    if (btn) btn.classList.add('disabled');
                } else {
                    Notification.exception({ message: result.error || 'Terjadi kesalahan.' });
                }
            },
            fail: Notification.exception,
        }]);
    }

    // ============================================================== TOAST
    function showToast(msg, type) {
        let t = document.createElement('div');
        t.style.cssText = `position:fixed;bottom:24px;right:24px;z-index:99999;
            padding:10px 18px;border-radius:8px;font-size:13px;font-weight:500;
            box-shadow:0 4px 16px rgba(0,0,0,.2);
            background:${type==='success'?'#188038':type==='warning'?'#e37400':type==='info'?'#1a73e8':'#dc3545'};
            color:#fff;transition:opacity .4s;`;
        t.textContent = msg;
        document.body.appendChild(t);
        setTimeout(() => { t.style.opacity = '0'; setTimeout(() => t.remove(), 400); }, 2500);
    }

    // ============================================================== UTILS
    function escHtml(str) {
        return String(str || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    function sanitizeName(name) {
        return (name || 'kolom').replace(/[^a-zA-Z0-9_]/g, '_').toLowerCase();
    }

    return { init };
});