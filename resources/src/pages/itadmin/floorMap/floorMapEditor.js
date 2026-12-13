/*
 * FloorMap editor (2026-12-07) — createFloorMap(rootEl, config) -> { destroy(), isDirty() }
 *
 * A canvas of a fixed logical size (width × height) scaled to fit, an optional background picture (opacity) and shapes:
 *   desk · room · block · label · printer · legend   {id, kind, x, y, w, h, color, fill, title, port, text, fontSize, assetIDs[], employeeID}
 * View mode (default): a click on a person / device calls cfg.openEmployee / cfg.openAsset.
 * Edit mode: drag to move, corner handle to resize (10 px grid), side panel to edit / link, Delete / arrows / Ctrl+D, Save.
 * What a desk shows about its person / devices is computed live from the catalog (never stored as text).
 * Server calls go through cfg.api.* (Promises); messages through cfg.toast; texts through T() (cfg.lang 'es' -> ES).
 */

var GRID = 10;
var PALETTE = ['#0078d4', '#107c10', '#d13438', '#ca5010', '#8764b8', '#038387', '#e3008c', '#475569', '#5c2d91', '#0063b1', '#ffb900', '#000000'];
var FILLS = ['#fdf3dc', '#deecf9', '#dff6dd', '#fde7e9', '#fbe7dc', '#efe8f8', '#d9f2f2', '#fce4f3', '#f1f5f9', '#ffffff',
    '#0078d4', '#107c10', '#d13438', '#ca5010', '#8764b8', '#038387', '#475569', 'transparent'];
var KINDS = {
    desk: {label: 'Desk', icon: 'fa-solid fa-chair', w: 140, h: 90, color: '#0078d4', fill: '#fdf3dc', title: '', fontSize: 12},
    room: {label: 'Room', icon: 'fa-regular fa-square', w: 300, h: 200, color: '#0078d4', fill: '#ffffff', title: 'Room', fontSize: 13},
    block: {label: 'Block', icon: 'fa-solid fa-square', w: 40, h: 40, color: '#ffffff', fill: '#ca5010', title: '', fontSize: 11},
    label: {label: 'Label', icon: 'fa-solid fa-font', w: 180, h: 30, color: '#0078d4', fill: 'transparent', title: 'Main Entrance', fontSize: 16},
    printer: {label: 'Printer', icon: 'fa-solid fa-print', w: 180, h: 70, color: '#8764b8', fill: '#efe8f8', title: '', fontSize: 12},
    legend: {label: 'Legend', icon: 'fa-solid fa-list', w: 210, h: 170, color: '#475569', fill: '#ffffff', title: 'Legend', fontSize: 12}
};
var LINKS_PERSON = {desk: 1, room: 1};
var LINKS_ASSETS = {desk: 1, room: 1, printer: 1};
var HAS_PORT = {desk: 1, room: 1, printer: 1};

/* Spanish texts (Latin America) for every visible English string */
var ES = {
    'Desk': 'Escritorio',
    'Room': 'Sala',
    'Block': 'Bloque',
    'Label': 'Etiqueta',
    'Printer': 'Impresora',
    'Legend': 'Leyenda',
    'Main Entrance': 'Entrada principal',
    'Add a ': 'Agregar: ',
    'View': 'Ver',
    'Edit': 'Editar',
    'Background…': 'Fondo…',
    'Canvas size (logical pixels)': 'Tamaño del lienzo (píxeles lógicos)',
    'Save': 'Guardar',
    'Back to the last saved version': 'Volver a la última versión guardada',
    'Unsaved changes': 'Cambios sin guardar',
    'Show / hide the legend': 'Mostrar / ocultar la leyenda',
    'Zoom out': 'Alejar',
    'Zoom in': 'Acercar',
    'Fit to the window': 'Ajustar a la ventana',
    'Fit': 'Ajustar',
    'Floor map options': 'Opciones del plano',
    'Rename floor': 'Renombrar plano',
    'Delete floor map': 'Eliminar plano',
    'Upload picture': 'Subir imagen',
    'Remove': 'Quitar',
    'Canvas takes the picture\'s proportions': 'El lienzo toma las proporciones de la imagen',
    'Fit canvas to picture': 'Ajustar lienzo a la imagen',
    'Opacity': 'Opacidad',
    'JPG, PNG, WEBP or GIF — e.g. the floor plan exported from Visio. Saved in the office files.': 'JPG, PNG, WEBP o GIF — p. ej. el plano exportado de Visio. Se guarda en los archivos de la oficina.',
    'Device #': 'Equipo #',
    ' is not active at this location': ' no está activo en esta ubicación',
    'Not an active employee of this location': 'No es un empleado activo de esta ubicación',
    'ext ': 'ext ',
    'Network port': 'Punto de red',
    'Computer (last IP octet)': 'Computadora (último octeto de IP)',
    'Laptop': 'Laptop',
    'Desk phone / extension': 'Teléfono de escritorio / extensión',
    'Column / wall': 'Columna / pared',
    'Resize': 'Cambiar tamaño',
    'You have unsaved changes on this floor map.\n\nOK = discard them · Cancel = keep editing (then Save)': 'Tienes cambios sin guardar en este plano.\n\nAceptar = descartarlos · Cancelar = seguir editando (y luego Guardar)',
    'Floor map saved': 'Plano guardado',
    'Could not save the floor map': 'No se pudo guardar el plano',
    'Could not load the location\'s devices and people': 'No se pudieron cargar los equipos y personas de la ubicación',
    'Close': 'Cerrar',
    'Text': 'Texto',
    'Title': 'Título',
    'Port #': 'Punto #',
    'e.g. 523': 'p. ej. 523',
    'Person': 'Persona',
    ' (not active)': ' (inactivo)',
    'Change person…': 'Cambiar persona…',
    'Find a person…': 'Buscar una persona…',
    'Devices': 'Equipos',
    'Find a device (tag, IP, person)…': 'Buscar un equipo (etiqueta, IP, persona)…',
    'Extra lines': 'Líneas extra',
    'W': 'An',
    'H': 'Al',
    'Text size': 'Tamaño de texto',
    'Text color': 'Color del texto',
    'Line / text color': 'Color de línea / texto',
    'Fill': 'Relleno',
    'Duplicate': 'Duplicar',
    'Bring to front': 'Traer al frente',
    'Send to back': 'Enviar al fondo',
    'Delete key': 'Tecla Supr',
    'Delete': 'Eliminar',
    'Nothing found': 'No se encontró nada',
    'Loading…': 'Cargando…',
    'Added ': 'Se agregaron ',
    ' device(s) assigned to ': ' equipo(s) asignado(s) a ',
    'Device': 'Equipo',
    'Employee': 'Empleado',
    'Go back to the last saved version?': '¿Volver a la última versión guardada?',
    'Name of this floor map': 'Nombre de este plano',
    'Floor map renamed': 'Plano renombrado',
    'Could not rename': 'No se pudo renombrar',
    'Delete the floor map "': '¿Eliminar el plano "',
    '" and its background picture?': '" y su imagen de fondo?',
    'Could not delete': 'No se pudo eliminar',
    'Background saved': 'Fondo guardado',
    'Could not upload the picture': 'No se pudo subir la imagen',
    'Remove the background picture?': '¿Quitar la imagen de fondo?',
    'Background removed': 'Fondo quitado',
    'Could not remove the picture': 'No se pudo quitar la imagen'
};

function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
        return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c];
    });
}
function snap(v) { return Math.round(v / GRID) * GRID; }
function newId() { return 's' + Date.now().toString(36) + Math.random().toString(36).slice(2, 6); }
function clone(o) { return JSON.parse(JSON.stringify(o)); }
function octets(ip, n) {
    if (!ip) return '';
    var p = String(ip).split('.');
    return p.length === 4 ? (n === 2 ? p[2] + '.' + p[3] : '.' + p[3]) : String(ip);
}

export function createFloorMap(root, cfg) {
    var T = function (s) { return (cfg.lang === 'es' && ES[s]) || s; };
    var api = cfg.api || {};
    function toast(msg, type) {
        if (cfg.toast) cfg.toast(msg, type || 'success');
    }
    function errorOf(err, def) { return (err && err.message) || T(def); }

    // every document / window listener goes through here so destroy() can remove it
    var globalListeners = [];
    function listen(target, type, fn, opts) {
        target.addEventListener(type, fn, opts);
        globalListeners.push([target, type, fn, opts]);
    }
    var destroyed = false;

    var saved = clone(cfg.items || []);
    var items = clone(saved);
    var state = {mode: 'view', sel: null, zoom: 1, dirty: false, width: cfg.width, height: cfg.height,
        opacity: cfg.opacity == null ? 100 : cfg.opacity, bg: cfg.background, legend: false, fitted: true};
    var savedMeta = {width: cfg.width, height: cfg.height, opacity: state.opacity};
    var cat = {assets: {}, employees: {}, assetList: [], empList: [], loaded: false};

    items.forEach(function (s) { if (!s.id) s.id = newId(); });

    /* ---------- DOM ---------- */
    var addBtns = Object.keys(KINDS).map(function (k) {
        return '<button type="button" class="hfm-btn hfm-btn-add" data-add="' + k + '" title="' + esc(T('Add a ') + T(KINDS[k].label).toLowerCase()) + '"><i class="' + KINDS[k].icon + '"></i> ' + esc(T(KINDS[k].label)) + '</button>';
    }).join('');
    root.innerHTML =
        '<div class="hfm-bar">' +
        '<div class="hfm-seg"><button type="button" data-mode="view" class="is-on"><i class="fa-solid fa-eye"></i> ' + T('View') + '</button>' +
        '<button type="button" data-mode="edit"><i class="fa-solid fa-pen-ruler"></i> ' + T('Edit') + '</button></div>' +
        '<span class="hfm-edit-only hfm-adds"><span class="hfm-plus">+</span>' + addBtns + '</span>' +
        '<span class="hfm-edit-only"><button type="button" class="hfm-btn hfm-btn-teal" data-act="bg"><i class="fa-regular fa-image"></i> ' + T('Background…') + '</button></span>' +
        '<span class="hfm-edit-only hfm-size" title="' + esc(T('Canvas size (logical pixels)')) + '"><i class="fa-solid fa-expand"></i>' +
        '<input type="number" min="300" max="8000" step="10" data-size="width"> × <input type="number" min="200" max="8000" step="10" data-size="height"></span>' +
        '<span class="hfm-edit-only"><button type="button" class="hfm-btn hfm-btn-green" data-act="save"><i class="fa-solid fa-check"></i> ' + T('Save') + '</button>' +
        '<button type="button" class="hfm-btn hfm-btn-plain" data-act="discard" title="' + esc(T('Back to the last saved version')) + '"><i class="fa-solid fa-rotate-left"></i></button></span>' +
        '<span class="hfm-dirty" hidden>' + T('Unsaved changes') + '</span>' +
        '<span class="hfm-sp"></span>' +
        '<button type="button" class="hfm-btn hfm-btn-purple hfm-legend-btn" data-act="legend" title="' + esc(T('Show / hide the legend')) + '"><i class="fa-solid fa-circle-info"></i><span class="hfm-lbl"> ' + T('Legend') + '</span></button>' +
        '<span class="hfm-zoom"><button type="button" data-act="zout" title="' + esc(T('Zoom out')) + '">−</button><span class="hfm-zpct">100%</span>' +
        '<button type="button" data-act="zin" title="' + esc(T('Zoom in')) + '">+</button><button type="button" data-act="fit" title="' + esc(T('Fit to the window')) + '">' + T('Fit') + '</button></span>' +
        '<span class="hfm-menu-wrap"><button type="button" class="hfm-btn hfm-btn-plain" data-act="menu" title="' + esc(T('Floor map options')) + '"><i class="fa-solid fa-ellipsis-vertical"></i></button>' +
        '<div class="hfm-menu" hidden><button type="button" data-act="rename"><i class="fa-solid fa-i-cursor"></i> ' + T('Rename floor') + '</button>' +
        (cfg.canDelete ? '<button type="button" data-act="delete" class="is-red"><i class="fa-solid fa-trash"></i> ' + T('Delete floor map') + '</button>' : '') +
        '</div></span>' +
        '</div>' +
        '<div class="hfm-bgpop" hidden>' +
        '<div class="hfm-bgpop-row"><label class="hfm-btn hfm-btn-teal"><i class="fa-solid fa-upload"></i> ' + T('Upload picture') + '<input type="file" accept=".jpg,.jpeg,.png,.webp,.gif" hidden data-bgfile></label>' +
        '<button type="button" class="hfm-btn hfm-btn-red" data-act="bgremove"><i class="fa-solid fa-trash"></i> ' + T('Remove') + '</button>' +
        '<button type="button" class="hfm-btn hfm-btn-plain" data-act="bgfit" title="' + esc(T('Canvas takes the picture\'s proportions')) + '">' + T('Fit canvas to picture') + '</button></div>' +
        '<div class="hfm-bgpop-row"><span>' + T('Opacity') + '</span><input type="range" min="0" max="100" step="5" data-opacity><b class="hfm-opv"></b></div>' +
        '<div class="hfm-bgpop-hint">' + T('JPG, PNG, WEBP or GIF — e.g. the floor plan exported from Visio. Saved in the office files.') + '</div>' +
        '</div>' +
        '<div class="hfm-body">' +
        '<div class="hfm-stage"><div class="hfm-sizer"><div class="hfm-canvas">' +
        '<img class="hfm-bg" alt="" draggable="false"><div class="hfm-grid"></div><div class="hfm-layer"></div>' +
        '</div></div></div>' +
        '<div class="hfm-legend-pop" hidden></div>' +
        '<aside class="hfm-panel" hidden></aside>' +
        '</div>';

    var $ = function (sel) { return root.querySelector(sel); };
    var bar = $('.hfm-bar'), stage = $('.hfm-stage'), sizer = $('.hfm-sizer'), canvas = $('.hfm-canvas'), layer = $('.hfm-layer'),
        bgImg = $('.hfm-bg'), panel = $('.hfm-panel'), bgpop = $('.hfm-bgpop'), legendPop = $('.hfm-legend-pop');

    // cfg.canEdit === false: view only -- the mode switch and every editing control are taken out of the page
    var canEdit = cfg.canEdit !== false;
    if (!canEdit) {
        root.querySelectorAll('.hfm-seg, .hfm-edit-only, .hfm-menu-wrap, .hfm-bgpop').forEach(function (el) { el.remove(); });
    }

    /* ---------- rendering ---------- */
    function assetLine(id, octN) {
        var a = cat.assets[id];
        if (!a) {
            return cat.loaded ? '<span class="hfm-asset is-missing" title="' + esc(T('Device #') + id + T(' is not active at this location')) + '"><i class="fa-solid fa-ban"></i> #' + id + '</span>' : '';
        }
        var tip = [a.assetTag, a.type, a.make, a.ipAddress, a.hostname && a.hostname !== a.assetTag ? a.hostname : '', a.assignedTo].filter(Boolean).join(' · ');
        var ip = octets(a.ipAddress, octN || 1);
        return '<span class="hfm-asset" data-asset="' + a.id + '" title="' + esc(tip) + '"><i class="' + esc(a.icon) + '"></i> ' + esc(ip || a.assetTag) + '</span>';
    }
    function personLines(s) {
        if (!s.employeeID) return '';
        var e = cat.employees[s.employeeID];
        if (!e) return cat.loaded ? '<div class="hfm-name is-missing" title="' + esc(T('Not an active employee of this location')) + '">' + esc(s.employeeID) + '</div>' : '';
        var tip = [e.fullName, e.job, e.ext ? T('ext ') + e.ext : '', e.officePhone].filter(Boolean).join(' · ');
        return '<div class="hfm-name" data-emp="' + esc(e.employeeID) + '" title="' + esc(tip) + '">' + esc(e.fullName) + '</div>' +
            (e.ext ? '<div class="hfm-ext"><i class="fa-solid fa-phone"></i> ' + esc(e.ext) + '</div>' : '');
    }
    function textLines(s) {
        if (!s.text) return '';
        return s.text.split(/\r?\n/).map(function (l) { return '<div class="hfm-tline">' + esc(l) + '</div>'; }).join('');
    }
    function legendHtml() {
        return '<div class="hfm-lg-row"><span class="hfm-port">523</span> ' + T('Network port') + '</div>' +
            '<div class="hfm-lg-row"><i class="fa-solid fa-desktop"></i> ' + T('Computer (last IP octet)') + '</div>' +
            '<div class="hfm-lg-row"><i class="fa-solid fa-laptop"></i> ' + T('Laptop') + '</div>' +
            '<div class="hfm-lg-row"><i class="fa-solid fa-phone"></i> ' + T('Desk phone / extension') + '</div>' +
            '<div class="hfm-lg-row"><i class="fa-solid fa-print"></i> ' + T('Printer') + '</div>' +
            '<div class="hfm-lg-row"><span class="hfm-lg-sw" style="background:#ca5010"></span> ' + T('Column / wall') + '</div>';
    }
    function inner(s) {
        var port = s.port && HAS_PORT[s.kind] ? '<span class="hfm-port">' + esc(s.port) + '</span>' : '';
        var assets = (s.assetIDs || []).map(function (id) { return assetLine(id); }).join('');
        switch (s.kind) {
            case 'desk':
                var who = personLines(s);
                return port + '<div class="hfm-in">' +
                    (s.title ? '<div class="' + (who ? 'hfm-sub' : 'hfm-name') + '">' + esc(s.title) + '</div>' : '') + who +
                    (assets ? '<div class="hfm-assets">' + assets + '</div>' : '') + textLines(s) + '</div>';
            case 'room':
                return port + '<div class="hfm-room-title">' + esc(s.title) + '</div><div class="hfm-in">' + personLines(s) +
                    (assets ? '<div class="hfm-assets">' + assets + '</div>' : '') + textLines(s) + '</div>';
            case 'block':
                return '<div class="hfm-center">' + esc(s.title) + '</div>';
            case 'label':
                return '<div class="hfm-center">' + esc(s.title) + (s.text ? '<div class="hfm-tline">' + esc(s.text) + '</div>' : '') + '</div>';
            case 'printer':
                var p = (s.assetIDs || []).map(function (id) { return cat.assets[id]; }).filter(Boolean);
                var first = p[0];
                var head = s.title || (first ? first.assetTag : T('Printer'));
                return port + '<div class="hfm-in hfm-printer-in"><i class="fa-solid fa-print hfm-printer-ico"></i><div>' +
                    '<div class="hfm-name"' + (first ? ' data-asset="' + first.id + '"' : '') + '>' + esc(head) + '</div>' +
                    p.map(function (a) {
                        return '<div class="hfm-tline" data-asset="' + a.id + '">' + esc(a.make || a.type) + (a.ipAddress ? ' · ' + esc(octets(a.ipAddress, 2)) : '') + '</div>';
                    }).join('') + textLines(s) + '</div></div>';
            case 'legend':
                return '<div class="hfm-room-title">' + esc(s.title || T('Legend')) + '</div><div class="hfm-in">' + legendHtml() + textLines(s) + '</div>';
        }
        return '';
    }
    function styleOf(s) {
        var d = KINDS[s.kind] || KINDS.desk;
        var color = s.color || d.color, fill = s.fill || d.fill;
        return 'left:' + s.x + 'px;top:' + s.y + 'px;width:' + s.w + 'px;height:' + s.h + 'px;' +
            '--c:' + color + ';background:' + fill + ';font-size:' + (s.fontSize || d.fontSize) + 'px';
    }
    function shapeEl(s) {
        var el = document.createElement('div');
        el.className = 'hfm-shape k-' + s.kind + (state.sel === s.id ? ' is-sel' : '');
        el.setAttribute('data-id', s.id);
        el.setAttribute('style', styleOf(s));
        el.innerHTML = inner(s) + '<span class="hfm-h" title="' + esc(T('Resize')) + '"></span>';
        return el;
    }
    function render() {
        canvas.style.width = state.width + 'px';
        canvas.style.height = state.height + 'px';
        layer.innerHTML = '';
        var frag = document.createDocumentFragment();
        items.forEach(function (s) { frag.appendChild(shapeEl(s)); });
        layer.appendChild(frag);
        if (state.bg) { bgImg.src = state.bg; bgImg.hidden = false; } else { bgImg.removeAttribute('src'); bgImg.hidden = true; }
        bgImg.style.opacity = state.opacity / 100;
        applyZoom();
    }
    function rerenderOne(s) {
        var old = layer.querySelector('[data-id="' + s.id + '"]');
        if (old) old.replaceWith(shapeEl(s));
    }
    function find(id) { for (var i = 0; i < items.length; i++) if (items[i].id === id) return items[i]; return null; }

    /* ---------- zoom ---------- */
    function applyZoom() {
        var z = state.zoom;
        canvas.style.transform = 'scale(' + z + ')';
        sizer.style.width = Math.ceil(state.width * z) + 'px';
        sizer.style.height = Math.ceil(state.height * z) + 'px';
        $('.hfm-zpct').textContent = Math.round(z * 100) + '%';
    }
    function fit() {
        var w = stage.clientWidth - 16, h = stage.clientHeight - 16;
        state.zoom = Math.max(0.1, Math.min(3, Math.min(w / state.width, h / state.height)));
        state.fitted = true;
        applyZoom();
    }
    function zoomBy(f) {
        state.zoom = Math.max(0.1, Math.min(4, state.zoom * f));
        state.fitted = false;
        applyZoom();
    }
    function sizeStage() {
        var top = stage.getBoundingClientRect().top;
        stage.style.height = Math.max(380, window.innerHeight - top - 10) + 'px';
        panel.style.maxHeight = stage.style.height;
        if (state.fitted) fit();
    }

    /* ---------- mode / dirty ---------- */
    function setDirty(v) {
        state.dirty = v;
        root.querySelector('.hfm-dirty').hidden = !v;
    }
    function setMode(m) {
        if (m === state.mode || (m === 'edit' && !canEdit)) return;
        if (m === 'view' && state.dirty) {
            if (!confirm(T('You have unsaved changes on this floor map.\n\nOK = discard them · Cancel = keep editing (then Save)'))) return;
            discard();
        }
        state.mode = m;
        root.classList.toggle('is-edit', m === 'edit');
        bar.querySelectorAll('[data-mode]').forEach(function (b) { b.classList.toggle('is-on', b.getAttribute('data-mode') === m); });
        if (m === 'view') { select(null); bgpop.hidden = true; }
        sizeStage();
    }
    function discard() {
        items = clone(saved);
        state.width = savedMeta.width; state.height = savedMeta.height; state.opacity = savedMeta.opacity;
        syncInputs();
        setDirty(false);
        select(null);
        render();
    }
    function syncInputs() {
        if (!canEdit) return;
        bar.querySelector('[data-size="width"]').value = state.width;
        bar.querySelector('[data-size="height"]').value = state.height;
        bgpop.querySelector('[data-opacity]').value = state.opacity;
        bgpop.querySelector('.hfm-opv').textContent = state.opacity + '%';
    }

    /* ---------- server (through cfg.api) ---------- */
    function save() {
        var body = {items: items, width: state.width, height: state.height, backgroundOpacity: state.opacity};
        Promise.resolve().then(function () { return api.update(body); })
            .then(function () {
                if (destroyed) return;
                saved = clone(items);
                savedMeta = {width: state.width, height: state.height, opacity: state.opacity};
                setDirty(false);
                toast(T('Floor map saved'));
            })
            .catch(function (err) { toast(errorOf(err, 'Could not save the floor map'), 'error'); });
    }
    function loadCatalog() {
        Promise.resolve().then(function () { return api.catalog(); }).then(function (r) {
            if (destroyed) return;
            r = r || {};
            cat.assetList = r.assets || [];
            cat.empList = r.employees || [];
            cat.assets = {}; cat.employees = {};
            cat.assetList.forEach(function (a) { cat.assets[a.id] = a; });
            cat.empList.forEach(function (e) { cat.employees[e.employeeID] = e; });
            cat.loaded = true;
            render();
            renderPanel();
        }).catch(function () { if (!destroyed) toast(T('Could not load the location\'s devices and people'), 'error'); });
    }

    /* ---------- shapes ---------- */
    function addShape(kind) {
        var d = KINDS[kind];
        var cx = (stage.scrollLeft + stage.clientWidth / 2) / state.zoom, cy = (stage.scrollTop + stage.clientHeight / 2) / state.zoom;
        var s = {id: newId(), kind: kind, x: snap(Math.max(0, Math.min(state.width - d.w, cx - d.w / 2))),
            y: snap(Math.max(0, Math.min(state.height - d.h, cy - d.h / 2))), w: d.w, h: d.h,
            color: d.color, fill: d.fill, title: d.title ? T(d.title) : '', port: '', text: '', fontSize: d.fontSize, assetIDs: [], employeeID: null};
        if (kind === 'room') items.unshift(s); else items.push(s); // rooms go behind the desks
        setDirty(true);
        render();
        select(s.id);
    }
    function removeSel() {
        if (!state.sel) return;
        items = items.filter(function (s) { return s.id !== state.sel; });
        state.sel = null;
        setDirty(true);
        render();
        renderPanel();
    }
    function duplicateSel() {
        var s = find(state.sel);
        if (!s) return;
        var c = clone(s);
        c.id = newId(); c.x += 20; c.y += 20;
        if (c.kind === 'desk' || c.kind === 'room') { c.employeeID = null; c.assetIDs = []; } // a copy is a new desk, not the same person
        items.splice(items.indexOf(s) + 1, 0, c);
        setDirty(true);
        render();
        select(c.id);
    }
    function reorder(toFront) {
        var s = find(state.sel);
        if (!s) return;
        items.splice(items.indexOf(s), 1);
        if (toFront) items.push(s); else items.unshift(s);
        setDirty(true);
        render();
    }
    function select(id) {
        state.sel = id;
        layer.querySelectorAll('.hfm-shape').forEach(function (el) { el.classList.toggle('is-sel', el.getAttribute('data-id') === id); });
        renderPanel();
    }

    /* ---------- side panel ---------- */
    function swatches(list, cur, attr) {
        return '<div class="hfm-sw">' + list.map(function (c) {
            return '<button type="button" ' + attr + '="' + c + '" class="' + (c === cur ? 'is-on' : '') + (c === 'transparent' ? ' is-none' : '') + '" style="background:' + (c === 'transparent' ? '#fff' : c) + '" title="' + c + '"></button>';
        }).join('') + '</div>';
    }
    function assetLabel(a) { return [a.assetTag, a.type, a.ipAddress, a.assignedTo].filter(Boolean).join(' · '); }
    function empLabel(e) { return [e.fullName, e.ext ? T('ext ') + e.ext : '', e.job].filter(Boolean).join(' · '); }

    function renderPanel() {
        var s = state.mode === 'edit' ? find(state.sel) : null;
        if (!s) { panel.hidden = true; panel.innerHTML = ''; return; }
        var d = KINDS[s.kind];
        var h = '<div class="hfm-p-head"><i class="' + d.icon + '"></i> <b>' + esc(T(d.label)) + '</b><button type="button" class="hfm-x" data-p="close" title="' + esc(T('Close')) + '">✕</button></div>';
        h += '<label>' + (s.kind === 'label' ? T('Text') : T('Title')) + '<input type="text" data-f="title" maxlength="160" value="' + esc(s.title) + '"></label>';
        if (HAS_PORT[s.kind]) h += '<label>' + T('Port #') + '<input type="text" data-f="port" maxlength="20" value="' + esc(s.port) + '" placeholder="' + esc(T('e.g. 523')) + '"></label>';
        if (LINKS_PERSON[s.kind]) {
            var e = s.employeeID ? cat.employees[s.employeeID] : null;
            h += '<div class="hfm-p-sec"><span class="hfm-p-lbl"><i class="fa-solid fa-user"></i> ' + T('Person') + '</span>' +
                (s.employeeID ? '<span class="hfm-chip">' + esc(e ? e.fullName : s.employeeID + T(' (not active)')) + '<button type="button" data-p="unemp" title="' + esc(T('Remove')) + '">✕</button></span>' : '') +
                '<div class="hfm-pick" data-pick="emp"><input type="text" placeholder="' + esc(s.employeeID ? T('Change person…') : T('Find a person…')) + '"><div class="hfm-pick-list" hidden></div></div></div>';
        }
        if (LINKS_ASSETS[s.kind]) {
            h += '<div class="hfm-p-sec"><span class="hfm-p-lbl"><i class="fa-solid fa-desktop"></i> ' + T('Devices') + '</span>' +
                (s.assetIDs || []).map(function (id) {
                    var a = cat.assets[id];
                    return '<span class="hfm-chip">' + (a ? '<i class="' + esc(a.icon) + '"></i> ' + esc(a.assetTag) + (a.ipAddress ? ' · ' + esc(a.ipAddress) : '') : '#' + id + esc(T(' (not active)'))) +
                        '<button type="button" data-p="unasset" data-id="' + id + '" title="' + esc(T('Remove')) + '">✕</button></span>';
                }).join('') +
                '<div class="hfm-pick" data-pick="asset"><input type="text" placeholder="' + esc(T('Find a device (tag, IP, person)…')) + '"><div class="hfm-pick-list" hidden></div></div></div>';
        }
        h += '<label>' + T('Extra lines') + '<textarea data-f="text" rows="2" maxlength="2000">' + esc(s.text) + '</textarea></label>';
        h += '<div class="hfm-p-row"><label>' + T('W') + '<input type="number" data-f="w" min="10" step="10" value="' + s.w + '"></label>' +
            '<label>' + T('H') + '<input type="number" data-f="h" min="10" step="10" value="' + s.h + '"></label>' +
            '<label>' + T('Text size') + '<input type="number" data-f="fontSize" min="8" max="72" value="' + (s.fontSize || d.fontSize) + '"></label></div>';
        h += '<span class="hfm-p-lbl">' + (s.kind === 'block' ? T('Text color') : T('Line / text color')) + '</span>' + swatches(PALETTE.concat(['#ffffff']), s.color || d.color, 'data-color');
        h += '<span class="hfm-p-lbl">' + T('Fill') + '</span>' + swatches(FILLS, s.fill || d.fill, 'data-fill');
        h += '<div class="hfm-p-actions"><button type="button" class="hfm-btn hfm-btn-blue" data-p="dup" title="Ctrl+D"><i class="fa-regular fa-copy"></i> ' + T('Duplicate') + '</button>' +
            '<button type="button" class="hfm-btn hfm-btn-plain" data-p="front" title="' + esc(T('Bring to front')) + '"><i class="fa-solid fa-arrow-up"></i></button>' +
            '<button type="button" class="hfm-btn hfm-btn-plain" data-p="back" title="' + esc(T('Send to back')) + '"><i class="fa-solid fa-arrow-down"></i></button>' +
            '<button type="button" class="hfm-btn hfm-btn-red" data-p="del" title="' + esc(T('Delete key')) + '"><i class="fa-solid fa-trash"></i> ' + T('Delete') + '</button></div>';
        panel.innerHTML = h;
        panel.hidden = false;
        bindPickers(s);
    }

    function bindPickers(s) {
        panel.querySelectorAll('.hfm-pick').forEach(function (box) {
            var kind = box.getAttribute('data-pick'), input = box.querySelector('input'), list = box.querySelector('.hfm-pick-list');
            function show() {
                var q = input.value.toLowerCase().split(/\s+/).filter(Boolean);
                var src = kind === 'emp' ? cat.empList : cat.assetList.filter(function (a) { return (s.assetIDs || []).indexOf(a.id) < 0; });
                if (kind === 'asset' && s.kind === 'printer') { // printers first on a printer box
                    src = src.slice().sort(function (a, b) { return (a.type === 'Printer' ? 0 : 1) - (b.type === 'Printer' ? 0 : 1); });
                }
                var out = [];
                for (var i = 0; i < src.length && out.length < 40; i++) {
                    var label = kind === 'emp' ? empLabel(src[i]) : assetLabel(src[i]) + ' ' + (src[i].hostname || '');
                    var low = label.toLowerCase();
                    if (q.every(function (t) { return low.indexOf(t) >= 0; })) out.push(src[i]);
                }
                list.innerHTML = out.length ? out.map(function (o) {
                    return kind === 'emp'
                        ? '<div class="hfm-opt" data-v="' + esc(o.employeeID) + '"><i class="fa-solid fa-user"></i> ' + esc(empLabel(o)) + '</div>'
                        : '<div class="hfm-opt" data-v="' + o.id + '"><i class="' + esc(o.icon) + '"></i> ' + esc(assetLabel(o)) + '</div>';
                }).join('') : '<div class="hfm-opt is-none">' + (cat.loaded ? T('Nothing found') : T('Loading…')) + '</div>';
                list.hidden = false;
            }
            input.addEventListener('focus', show);
            input.addEventListener('input', show);
            input.addEventListener('blur', function () { setTimeout(function () { list.hidden = true; }, 180); });
            list.addEventListener('mousedown', function (ev) {
                var opt = ev.target.closest('.hfm-opt[data-v]');
                if (!opt) return;
                ev.preventDefault();
                var v = opt.getAttribute('data-v');
                if (kind === 'emp') {
                    s.employeeID = v;
                    // a desk with no devices yet gets the person's computer / desk phone at this location
                    if (!(s.assetIDs || []).length) {
                        var mine = cat.assetList.filter(function (a) { return a.employeeID === v && (a.type === 'Computer' || a.type === 'Phone'); });
                        s.assetIDs = mine.map(function (a) { return a.id; });
                        if (mine.length) toast(T('Added ') + mine.length + T(' device(s) assigned to ') + cat.employees[v].fullName);
                    }
                } else {
                    s.assetIDs = (s.assetIDs || []).concat([parseInt(v, 10)]);
                }
                setDirty(true);
                rerenderOne(s);
                renderPanel();
                var again = panel.querySelector('.hfm-pick[data-pick="' + kind + '"] input');
                if (again && kind === 'asset') again.focus();
            });
        });
    }

    panel.addEventListener('input', function (ev) {
        var f = ev.target.getAttribute('data-f'), s = find(state.sel);
        if (!f || !s) return;
        var v = ev.target.value;
        if (f === 'w' || f === 'h' || f === 'fontSize') { v = parseInt(v, 10); if (!(v > 0)) return; }
        s[f] = v;
        setDirty(true);
        rerenderOne(s);
    });
    panel.addEventListener('click', function (ev) {
        var s = find(state.sel);
        if (!s) return;
        var b = ev.target.closest('button');
        if (!b) return;
        if (b.hasAttribute('data-color')) { s.color = b.getAttribute('data-color'); setDirty(true); rerenderOne(s); renderPanel(); return; }
        if (b.hasAttribute('data-fill')) { s.fill = b.getAttribute('data-fill'); setDirty(true); rerenderOne(s); renderPanel(); return; }
        switch (b.getAttribute('data-p')) {
            case 'close': select(null); break;
            case 'unemp': s.employeeID = null; setDirty(true); rerenderOne(s); renderPanel(); break;
            case 'unasset':
                var id = parseInt(b.getAttribute('data-id'), 10);
                s.assetIDs = (s.assetIDs || []).filter(function (x) { return x !== id; });
                setDirty(true); rerenderOne(s); renderPanel(); break;
            case 'dup': duplicateSel(); break;
            case 'front': reorder(true); break;
            case 'back': reorder(false); break;
            case 'del': removeSel(); break;
        }
    });

    /* ---------- canvas interactions ---------- */
    var drag = null;
    layer.addEventListener('pointerdown', function (ev) {
        if (state.mode !== 'edit' || ev.button !== 0) return;
        var el = ev.target.closest('.hfm-shape');
        if (!el) return;
        ev.preventDefault();
        var s = find(el.getAttribute('data-id'));
        if (state.sel !== s.id) select(s.id);
        drag = {s: s, el: el, resize: !!ev.target.closest('.hfm-h'), sx: ev.clientX, sy: ev.clientY, ox: s.x, oy: s.y, ow: s.w, oh: s.h, moved: false};
        try { el.setPointerCapture(ev.pointerId); } catch (e) { /* synthetic event */ }
    });
    layer.addEventListener('pointermove', function (ev) {
        if (!drag) return;
        var dx = (ev.clientX - drag.sx) / state.zoom, dy = (ev.clientY - drag.sy) / state.zoom;
        if (!drag.moved && Math.abs(dx) < 2 && Math.abs(dy) < 2) return;
        drag.moved = true;
        var s = drag.s;
        if (drag.resize) {
            s.w = Math.max(GRID, snap(drag.ow + dx));
            s.h = Math.max(GRID, snap(drag.oh + dy));
            drag.el.style.width = s.w + 'px';
            drag.el.style.height = s.h + 'px';
        } else {
            s.x = snap(drag.ox + dx);
            s.y = snap(drag.oy + dy);
            drag.el.style.left = s.x + 'px';
            drag.el.style.top = s.y + 'px';
        }
    });
    function endDrag() {
        if (!drag) return;
        if (drag.moved) { setDirty(true); renderPanel(); }
        drag = null;
    }
    layer.addEventListener('pointerup', endDrag);
    layer.addEventListener('pointercancel', endDrag);
    stage.addEventListener('pointerdown', function (ev) {
        if (state.mode === 'edit' && !ev.target.closest('.hfm-shape') && !ev.target.closest('.hfm-legend-pop')) select(null);
    });
    layer.addEventListener('click', function (ev) {
        if (state.mode !== 'view') return;
        var a = ev.target.closest('[data-asset]'), e = ev.target.closest('[data-emp]');
        if (a) {
            var aid = a.getAttribute('data-asset');
            var asset = cat.assets[aid];
            if (cfg.openAsset) cfg.openAsset(aid, asset ? asset.assetTag : T('Device'));
        } else if (e) {
            var eid = e.getAttribute('data-emp');
            var emp = cat.employees[eid];
            if (cfg.openEmployee) cfg.openEmployee(eid, emp ? emp.fullName : T('Employee'));
        }
    });
    stage.addEventListener('wheel', function (ev) {
        if (!ev.ctrlKey) return;
        ev.preventDefault();
        zoomBy(ev.deltaY < 0 ? 1.1 : 1 / 1.1);
    }, {passive: false});

    listen(document, 'keydown', function (ev) {
        if (!canEdit || state.mode !== 'edit' || !state.sel) return;
        var t = ev.target;
        if (t && (t.tagName === 'INPUT' || t.tagName === 'TEXTAREA' || t.tagName === 'SELECT' || t.isContentEditable)) return;
        var s = find(state.sel);
        if (!s) return;
        var step = ev.shiftKey ? 1 : GRID, moved = true;
        switch (ev.key) {
            case 'Delete': case 'Backspace': removeSel(); ev.preventDefault(); return;
            case 'Escape': select(null); return;
            case 'ArrowLeft': s.x -= step; break;
            case 'ArrowRight': s.x += step; break;
            case 'ArrowUp': s.y -= step; break;
            case 'ArrowDown': s.y += step; break;
            default:
                moved = false;
                if ((ev.ctrlKey || ev.metaKey) && (ev.key === 'd' || ev.key === 'D')) { ev.preventDefault(); duplicateSel(); }
        }
        if (moved) { ev.preventDefault(); setDirty(true); rerenderOne(s); }
    });

    /* ---------- toolbar ---------- */
    bar.addEventListener('click', function (ev) {
        var b = ev.target.closest('button');
        if (!b) return;
        if (b.hasAttribute('data-mode')) { setMode(b.getAttribute('data-mode')); return; }
        if (b.hasAttribute('data-add')) { addShape(b.getAttribute('data-add')); return; }
        var menu = bar.querySelector('.hfm-menu');
        switch (b.getAttribute('data-act')) {
            case 'save': save(); break;
            case 'discard': if (!state.dirty || confirm(T('Go back to the last saved version?'))) discard(); break;
            case 'bg':
                bgpop.style.top = (bar.offsetTop + bar.offsetHeight + 4) + 'px';
                bgpop.hidden = !bgpop.hidden;
                break;
            case 'zin': zoomBy(1.2); break;
            case 'zout': zoomBy(1 / 1.2); break;
            case 'fit': fit(); break;
            case 'legend':
                state.legend = !state.legend;
                legendPop.hidden = !state.legend;
                legendPop.innerHTML = '<b>' + T('Legend') + '</b>' + legendHtml();
                b.classList.toggle('is-on', state.legend);
                break;
            case 'menu': menu.hidden = !menu.hidden; break;
            case 'rename':
                menu.hidden = true;
                var name = prompt(T('Name of this floor map'), cfg.name);
                if (!name || !name.trim() || name.trim() === cfg.name) return;
                var newName = name.trim();
                Promise.resolve().then(function () { return api.update({name: newName}); })
                    .then(function () {
                        cfg.name = newName;
                        if (cfg.onRenamed) cfg.onRenamed(newName);
                        toast(T('Floor map renamed'));
                    }).catch(function (err) { toast(errorOf(err, 'Could not rename'), 'error'); });
                break;
            case 'delete':
                menu.hidden = true;
                if (!confirm(T('Delete the floor map "') + cfg.name + T('" and its background picture?'))) return;
                Promise.resolve().then(function () { return api.destroy(); })
                    .then(function () { setDirty(false); if (cfg.onDeleted) cfg.onDeleted(); })
                    .catch(function (err) { toast(errorOf(err, 'Could not delete'), 'error'); });
                break;
        }
    });
    bar.addEventListener('change', function (ev) {
        var k = ev.target.getAttribute('data-size');
        if (!k) return;
        var v = parseInt(ev.target.value, 10);
        var min = k === 'width' ? 300 : 200;
        if (!(v >= min)) { ev.target.value = state[k]; return; }
        state[k] = Math.min(8000, v);
        setDirty(true);
        render();
        if (state.fitted) fit();
    });
    listen(document, 'click', function (ev) {
        var menu = bar.querySelector('.hfm-menu');
        if (!menu) return; // view only: no menu / background popover
        if (!menu.hidden &&!ev.target.closest('.hfm-menu-wrap')) menu.hidden = true;
        if (!bgpop.hidden && !ev.target.closest('.hfm-bgpop') && !ev.target.closest('[data-act="bg"]')) bgpop.hidden = true;
    });

    /* ---------- background ---------- */
    bgpop.querySelector('[data-bgfile]').addEventListener('change', function () {
        var f = this.files && this.files[0];
        if (!f) return;
        var input = this;
        Promise.resolve().then(function () { return api.background(f); })
            .then(function (r) {
                input.value = '';
                if (destroyed) return;
                r = r || {};
                state.bg = r.url;
                state.natural = r.natural;
                if (!items.length && r.height) { state.height = savedMeta.height = r.height; }
                syncInputs();
                render();
                fit();
                toast(T('Background saved'));
            }, function (err) {
                input.value = '';
                toast(errorOf(err, 'Could not upload the picture'), 'error');
            });
    });
    bgpop.addEventListener('click', function (ev) {
        var b = ev.target.closest('button');
        if (!b) return;
        if (b.getAttribute('data-act') === 'bgremove') {
            if (!state.bg || !confirm(T('Remove the background picture?'))) return;
            Promise.resolve().then(function () { return api.backgroundRemove(); })
                .then(function () { if (destroyed) return; state.bg = null; render(); toast(T('Background removed')); })
                .catch(function (err) { toast(errorOf(err, 'Could not remove the picture'), 'error'); });
        } else if (b.getAttribute('data-act') === 'bgfit') {
            var nw = bgImg.naturalWidth, nh = bgImg.naturalHeight;
            if (!state.bg || !nw) return;
            state.height = Math.max(200, Math.min(8000, Math.round(state.width * nh / nw)));
            syncInputs();
            setDirty(true);
            render();
            fit();
        }
    });
    bgpop.querySelector('[data-opacity]').addEventListener('input', function () {
        state.opacity = parseInt(this.value, 10) || 0;
        bgImg.style.opacity = state.opacity / 100;
        bgpop.querySelector('.hfm-opv').textContent = state.opacity + '%';
        setDirty(true);
    });

    listen(window, 'beforeunload', function (ev) {
        if (state.dirty) { ev.preventDefault(); ev.returnValue = ''; }
    });
    listen(window, 'resize', sizeStage);

    syncInputs();
    render();
    sizeStage();
    fit();
    bgImg.addEventListener('load', function () { if (state.fitted) fit(); });
    loadCatalog();

    return {
        destroy: function () {
            destroyed = true;
            globalListeners.forEach(function (l) { l[0].removeEventListener(l[1], l[2], l[3]); });
            globalListeners = [];
            root.innerHTML = '';
            root.classList.remove('is-edit');
        },
        isDirty: function () { return state.dirty; }
    };
}
