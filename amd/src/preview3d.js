/**
 * This file is part of Moodle - http://moodle.org/
 *
 * Moodle is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Moodle is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Moodle.  If not, see <http://www.gnu.org/licenses/>.
 */

/**
 * Visual brick picker and live preview for the 3D brick builder question form.
 *
 * @module     qtype_brickbuild/preview3d
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import {attach, renderThumbnail} from 'qtype_brickbuild/builder3d';

const DELAY = 350;
const MODEL = '[data-region="brickbuild3d-modelpreview"]';
const PICKER = '[data-region="brickbuild3d-picker"]';

const CATALOG = {
    'Bricks': [
        ['3001', 'Brick 2 \u00D7 4'], ['3003', 'Brick 2 \u00D7 2'], ['3004', 'Brick 1 \u00D7 2'], ['3005', 'Brick 1 \u00D7 1'],
        ['3006', 'Brick 2 \u00D7 10'], ['3010', 'Brick 1 \u00D7 4'], ['2356', 'Brick 4 \u00D7 6'], ['3002', 'Brick 2 \u00D7 3'],
    ],
    'Plates': [
        ['3020', 'Plate 2 \u00D7 4'], ['3021', 'Plate 2 \u00D7 3'], ['3022', 'Plate 2 \u00D7 2'], ['3023', 'Plate 1 \u00D7 2'],
        ['3024', 'Plate 1 \u00D7 1'], ['3031', 'Plate 4 \u00D7 4'], ['3032', 'Plate 4 \u00D7 6'], ['4282', 'Plate 2 \u00D7 16'],
    ],
    'Tiles': [
        ['3070b', 'Tile 1 \u00D7 1'], ['3069b', 'Tile 1 \u00D7 2'], ['3068b', 'Tile 2 \u00D7 2'], ['2431', 'Tile 1 \u00D7 4'],
        ['6636', 'Tile 1 \u00D7 6'],
    ],
    'Slopes': [
        ['3039', 'Slope 2 \u00D7 2'], ['3040b', 'Slope 2 \u00D7 1'], ['3037', 'Slope 2 \u00D7 4'],
        ['3660', 'Inverted slope 2 \u00D7 2'],
        ['3665', 'Inverted slope 2 \u00D7 1'], ['3038', 'Slope 2 \u00D7 3'],
    ],
    'Rounds': [
        ['3062b', 'Round brick 1 \u00D7 1'], ['3941', 'Round brick 2 \u00D7 2'], ['6141', 'Round plate 1 \u00D7 1'],
        ['4032a', 'Round plate 2 \u00D7 2'], ['98138', 'Round tile 1 \u00D7 1'], ['14769', 'Round tile 2 \u00D7 2'],
    ],
    'Windows & Doors': [
        ['60592', 'Window 1 \u00D7 2 \u00D7 2'], ['60593', 'Window 1 \u00D7 2 \u00D7 3'],
        ['60601', 'Window glass 1 \u00D7 2 \u00D7 2'],
        ['60596', 'Door frame 1 \u00D7 4 \u00D7 6'], ['60623', 'Door 1 \u00D7 4 \u00D7 6'], ['87544', 'Panel 1 \u00D7 2 \u00D7 3'],
    ],
    'Wheels': [
        ['6014b', 'Wheel rim 12 \u00D7 11'], ['6015', 'Tyre 12 \u00D7 11'], ['3641', 'Tyre 6 \u00D7 8'],
    ],
    'Technic & Axles': [
        ['3705', 'Technic Axle 4'], ['32073', 'Technic Axle 5'], ['3706', 'Technic Axle 6'],
        ['3700', 'Technic Brick 1 \u00D7 2 with Hole'], ['3701', 'Technic Brick 1 \u00D7 4 with Holes'],
        ['3894', 'Technic Brick 1 \u00D7 6 with Holes'],
    ],
};

const el = (tag, className = '', text = '') => {
    const node = document.createElement(tag);
    if (className) {
        node.className = className;
    }
    if (text) {
        node.textContent = text;
    }
    return node;
};

const parseTypes = (value) => {
    try {
        const rows = JSON.parse(value || '[]');
        if (!Array.isArray(rows)) {
            return [];
        }
        return rows.filter((r) => r && r.partnumber).map((r) => ({
            typeno: Number(r.typeno) || 0,
            partnumber: String(r.partnumber).toLowerCase(),
            name: String(r.name || ''),
            colour: String(r.colour || '0'),
            quantity: Math.max(0, Number(r.quantity) || 0),
        }));
    } catch {
        return [];
    }
};

export const init = (contextId) => {
    const picker = document.querySelector(PICKER);
    const modelRegion = document.querySelector(MODEL);
    if (!picker || !modelRegion) {
        return;
    }
    const form = picker.closest('form');
    if (!form) {
        return;
    }
    const field = (name) => form.elements.namedItem(name);
    const hidden = field('bricks3json');
    const answerField = field('answermodel');
    const colours = JSON.parse(picker.dataset.colours || '{}');
    const previewColour = colours['71'] ? '71' : (colours['15'] ? '15' : (Object.keys(colours)[0] || '0'));
    let types = parseTypes(hidden?.value);

    const countAnswerTypes = () => {
        const counts = new Map();
        (answerField?.value || '').split(';').forEach((part) => {
            const match = part.trim().match(/^(\d+)\s*:/);
            if (!match) {
                return;
            }
            const typeno = Number(match[1]);
            counts.set(typeno, (counts.get(typeno) || 0) + 1);
        });
        return counts;
    };
    let timer = null;
    let latest = 0;
    let builder = null;

    const colourInfo = (code) => colours[String(code)] || {name: 'Colour ' + code, hex: '#999999'};

    // Thumbnail loading, batched, cached in memory and localStorage, rendered with WebGL.
    const version = picker.dataset.version || '0';
    const storagePrefix = `brickbuild3d:${version}:thumb:`;
    const thumbCache = new Map();
    const pendingThumbs = new Map();
    let thumbTimer = null;
    let thumbActive = 0;
    const maxParallel = 4;
    const validThumbImage = (value) => typeof value === 'string' && value.startsWith('data:image/');
    const storedThumb = (key) => {
        try {
            const raw = window.localStorage.getItem(storagePrefix + key);
            if (!raw) {
                return null;
            }
            const value = JSON.parse(raw);
            return value && validThumbImage(value.image) ? value : null;
        } catch {
            return null;
        }
    };
    const storeThumb = (key, part) => {
        if (!validThumbImage(part.image)) {
            return;
        }
        try {
            window.localStorage.setItem(storagePrefix + key, JSON.stringify({name: part.name, image: part.image}));
        } catch {
            // Ignore storage quota or disabled storage.
        }
    };
    const finishThumb = (entry, part) => {
        if (pendingThumbs.get(entry.key) === entry) {
            pendingThumbs.delete(entry.key);
        }
        thumbCache.set(entry.key, part);
        storeThumb(entry.key, part);
        entry.waiting.forEach((cb) => cb(part));
    };
    const partialThumb = (partnumber, colour) => ({
        name: '',
        error: 'Could not load the part',
        image: '',
        partnumber,
        colour,
    });
    const finishBatch = (entries, result = null) => {
        const bykey = new Map((result?.parts || []).map((p) => [`${p.partnumber}|${p.colour}`, p]));
        entries.forEach((entry) => {
            const part = bykey.get(entry.key);
            if (!part || part.error || !part.geometry) {
                finishThumb(entry, {
                    ...partialThumb(entry.partnumber, entry.colour),
                    error: part?.error || 'Could not load the part',
                });
                return;
            }
            let image = '';
            try {
                const geometry = JSON.parse(part.geometry);
                image = renderThumbnail(geometry, colourInfo(entry.colour).hex, 160, 120);
            } catch {
                image = '';
            }
            if (!validThumbImage(image)) {
                finishThumb(entry, {
                    ...partialThumb(entry.partnumber, entry.colour),
                    name: part.name || '',
                    error: 'Could not draw the part',
                });
                return;
            }
            finishThumb(entry, {
                name: part.name || entry.partnumber,
                error: '',
                image,
                partnumber: entry.partnumber,
                colour: entry.colour,
            });
        });
    };
    const sendThumbBatch = (entries) => {
        thumbActive++;
        Promise.resolve(Ajax.call([{
            methodname: 'qtype_brickbuild_get_parts',
            args: {
                contextid: contextId,
                parts: entries.map((e) => ({partnumber: e.partnumber, colour: e.colour})),
            },
        }])[0]).then((result) => {
            finishBatch(entries, result);
        }).catch(() => {
            finishBatch(entries);
        }).finally(() => {
            thumbActive--;
            if (pendingThumbs.size) {
                flushThumbs();
            }
        });
    };
    const flushThumbs = () => {
        thumbTimer = null;
        const slots = maxParallel - thumbActive;
        const unsent = [...pendingThumbs.values()].filter((entry) => !entry.sent).slice(0, Math.max(0, slots));
        unsent.forEach((entry) => {
            entry.sent = true;
            sendThumbBatch([entry]);
        });
    };
    const thumb = (partnumber, colour, cb) => {
        const key = `${partnumber}|${colour}`;
        if (thumbCache.has(key)) {
            cb(thumbCache.get(key));
            return;
        }
        const cached = storedThumb(key);
        if (cached) {
            thumbCache.set(key, cached);
            cb(cached);
            return;
        }
        let entry = pendingThumbs.get(key);
        if (!entry) {
            entry = {key, partnumber, colour, waiting: [], sent: false};
            pendingThumbs.set(key, entry);
        }
        entry.waiting.push(cb);
        if (!entry.sent && !thumbTimer) {
            thumbTimer = setTimeout(flushThumbs, 10);
        }
    };
    const renderThumb = (region, partnumber, colour) => {
        region.replaceChildren(el('span', 'brickbuild3d-thumb-loading', '\u2026'));
        thumb(partnumber, colour, (part) => {
            if (validThumbImage(part.image)) {
                const img = el('img', 'brickbuild3d-thumb-img');
                img.src = part.image;
                img.alt = '';
                const holder = el('span', 'brickbuild3d-thumb-svg');
                holder.append(img);
                region.replaceChildren(holder);
            } else {
                region.replaceChildren(el('span', 'brickbuild3d-thumb-error', part.error || '?'));
            }
        });
    };

    // Visual tray editor.
    const trayEditor = el('div', 'brickbuild3d-tray-editor');
    const toolbar = el('div', 'brickbuild3d-picker-bar');
    const addBtn = el('button', 'btn btn-primary brickbuild3d-add-btn', 'Add bricks\u2026');
    addBtn.type = 'button';
    const buildBtn = el('button', 'btn btn-secondary brickbuild3d-build-btn', 'Build the model \u2193');
    buildBtn.type = 'button';
    buildBtn.title = 'Go to the 3D answer model builder below';
    buildBtn.addEventListener('click', () => {
        modelRegion.scrollIntoView({behavior: 'smooth', block: 'center'});
        modelRegion.focus?.();
    });
    const syncBtn = el('button', 'btn btn-secondary brickbuild3d-sync-btn', 'Update counts from model');
    syncBtn.type = 'button';
    syncBtn.title = 'Set each brick limit to how many the answer model uses and remove unused brick types';
    const pickerMsg = el('span', 'brickbuild3d-picker-msg');
    pickerMsg.setAttribute('role', 'status');
    pickerMsg.setAttribute('aria-live', 'polite');
    const trayHeading = el('div', 'brickbuild3d-tray-heading', 'Bricks for the student tray');
    toolbar.append(addBtn, buildBtn, syncBtn, pickerMsg);
    picker.replaceChildren(toolbar, trayHeading, trayEditor);

    const persistTypes = () => {
        if (hidden) {
            hidden.value = JSON.stringify(types);
        }
    };

    const focusableSelector = 'a[href], button:not([disabled]), input:not([disabled]), '
        + 'select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';
    const trapFocus = (container, e) => {
        if (e.key !== 'Tab') {
            return;
        }
        const items = [...container.querySelectorAll(focusableSelector)].filter((node) => (
            node.getClientRects().length > 0 && window.getComputedStyle(node).visibility !== 'hidden'
        ));
        if (!items.length) {
            e.preventDefault();
            container.focus();
            return;
        }
        const first = items[0];
        const last = items[items.length - 1];
        const activeInside = container.contains(document.activeElement);
        if (e.shiftKey && (document.activeElement === first || !activeInside)) {
            e.preventDefault();
            last.focus();
        } else if (!e.shiftKey && (document.activeElement === last || !activeInside)) {
            e.preventDefault();
            first.focus();
        }
    };

    // Keep dialogs inside the available main content area, clear of Moodle drawers/sidebars.
    const positionModal = (node, compact = false) => {
        const region = document.querySelector('#region-main-box') || document.querySelector('#region-main')
            || document.querySelector('[role="main"]') || document.querySelector('main');
        const margin = 8;
        const avail = {top: margin, left: margin, right: window.innerWidth - margin, bottom: window.innerHeight - margin};
        if (region) {
            const r = region.getBoundingClientRect();
            if (r.width > 240 && r.height > 200) {
                avail.top = Math.max(margin, r.top + margin);
                avail.left = Math.max(margin, r.left + margin);
                avail.right = Math.min(window.innerWidth - margin, r.right - margin);
                avail.bottom = Math.min(window.innerHeight - margin, r.bottom - margin);
            }
        }
        const width = compact ? Math.min(820, Math.max(240, avail.right - avail.left))
            : Math.max(240, avail.right - avail.left);
        const height = compact ? Math.min(620, Math.max(200, avail.bottom - avail.top))
            : Math.max(200, avail.bottom - avail.top);
        node.style.position = 'fixed';
        node.style.right = 'auto';
        node.style.bottom = 'auto';
        node.style.transform = 'none';
        node.style.width = width + 'px';
        node.style.height = height + 'px';
        node.style.left = (compact ? avail.left + (avail.right - avail.left - width) / 2 : avail.left) + 'px';
        node.style.top = (compact ? avail.top + (avail.bottom - avail.top - height) / 2 : avail.top) + 'px';
    };
    const repositionModals = () => {
        if (gallery && !gallery.hidden) {
            positionModal(gallery);
        }
        if (palette && !palette.hidden) {
            positionModal(palette, true);
        }
    };
    window.addEventListener('resize', repositionModals);
    window.addEventListener('scroll', repositionModals, true);

    // Palette dialog, shared for new bricks and recolouring.
    let palette = null;
    let paletteCallback = null;
    const closePalette = () => {
        if (!palette || palette.hidden) {
            return;
        }
        palette.hidden = true;
        paletteCallback = null;
        const target = palette._returnFocus;
        palette._returnFocus = null;
        if (target && target.isConnected) {
            target.focus({preventScroll: true});
        } else if (gallery && !gallery.hidden) {
            gallery._search?.focus({preventScroll: true});
        } else {
            addBtn.focus({preventScroll: true});
        }
    };
    const openPalette = (title, callback) => {
        paletteCallback = callback;
        if (!palette) {
            palette = el('div', 'brickbuild3d-palette-modal');
            palette.setAttribute('role', 'dialog');
            palette.setAttribute('aria-modal', 'true');
            palette.tabIndex = -1;
            const bar = el('div', 'brickbuild3d-modal-bar');
            palette._title = el('strong', '', 'Choose an official LDraw colour');
            palette._title.id = 'brickbuild3d-palette-title';
            palette.setAttribute('aria-labelledby', palette._title.id);
            bar.append(palette._title);
            const close = el('button', 'btn btn-secondary', 'Close');
            close.type = 'button';
            close.addEventListener('click', closePalette);
            palette._close = close;
            bar.append(close);
            const grid = el('div', 'brickbuild3d-palette-grid');
            grid.setAttribute('role', 'group');
            grid.setAttribute('aria-label', 'Official LDraw colours');
            Object.keys(colours).sort((a, b) => Number(a) - Number(b)).forEach((code) => {
                const info = colourInfo(code);
                const b = el('button', 'brickbuild3d-palette-swatch');
                b.type = 'button';
                b.style.background = info.hex;
                b.title = info.name + ' (code ' + code + ')';
                b.setAttribute('aria-label', `${info.name}, LDraw colour ${code}`);
                b.addEventListener('click', () => {
                    const cb = paletteCallback;
                    closePalette();
                    if (cb) {
                        cb(code);
                    }
                });
                grid.append(b);
            });
            palette.append(bar, grid);
            palette.addEventListener('keydown', (e) => {
                if (e.key === 'Escape') {
                    e.preventDefault();
                    e.stopPropagation();
                    closePalette();
                    return;
                }
                trapFocus(palette, e);
            });
            document.body.append(palette);
        }
        palette._returnFocus = document.activeElement;
        if (palette._title) {
            palette._title.textContent = title || 'Choose an official LDraw colour';
        }
        palette.hidden = false;
        positionModal(palette, true);
        const first = palette.querySelector('.brickbuild3d-palette-swatch') || palette._close;
        first?.focus({preventScroll: true});
    };

    const cleanAnswerForType = (typeno) => {
        if (!answerField) {
            return;
        }
        const value = answerField.value || '';
        const kept = value.split(';').map((p) => p.trim()).filter((p) => p).filter((part) => {
            const m = part.match(/^(\d{1,3}):/);
            return !m || Number(m[1]) !== Number(typeno);
        });
        answerField.value = kept.join(';');
    };

    const renderTray = () => {
        trayEditor.replaceChildren();
        if (!types.length) {
            trayEditor.append(el(
                'p',
                'brickbuild3d-empty',
                'No bricks yet. Click "Add bricks\u2026" to choose bricks for the student tray.'
            ));
            return;
        }
        types.forEach((type) => {
            const card = el('div', 'brickbuild3d-type-card');
            card.dataset.typeno = String(type.typeno);
            const thumbRegion = el('div', 'brickbuild3d-card-thumb');
            renderThumb(thumbRegion, type.partnumber, type.colour);
            const info = el('div', 'brickbuild3d-card-info');
            const name = type.name || type.partnumber;
            info.append(el('div', 'brickbuild3d-card-name', name));
            const cinfo = colourInfo(type.colour);
            const err = el('div', 'brickbuild3d-card-error');
            err.dataset.region = 'type-error';
            const meta = el('div', 'brickbuild3d-card-meta');
            const colourRow = el('button', 'brickbuild3d-card-colour');
            colourRow.type = 'button';
            colourRow.title = 'Change colour: ' + cinfo.name + ' (' + type.partnumber + ')';
            colourRow.setAttribute('aria-label', 'Change colour for ' + name + '. Current colour: ' + cinfo.name);
            const sw = el('span', 'brickbuild3d-swatch-btn');
            sw.style.background = cinfo.hex;
            colourRow.append(sw, el('span', 'brickbuild3d-card-colour-name', cinfo.name));
            meta.append(colourRow, el('span', 'brickbuild3d-card-part', type.partnumber));
            colourRow.addEventListener('click', () => openPalette('Change colour for ' + name, (code) => {
                if (types.some((t) => t.typeno !== type.typeno && t.partnumber === type.partnumber && t.colour === code)) {
                    err.textContent = 'That colour is already in the tray for this brick.';
                    return;
                }
                type.colour = code;
                writeTypes();
            }));
            info.append(meta, err);
            const limitWrap = el('label', 'brickbuild3d-card-limit');
            limitWrap.title = 'How many of this brick the student gets. 0 means unlimited.';
            limitWrap.append(document.createTextNode('Limit '));
            const qty = el('input');
            qty.type = 'number';
            qty.min = '0';
            qty.max = '99';
            qty.value = String(type.quantity || 0);
            qty.placeholder = '\u221E';
            qty.setAttribute('aria-label', 'Number of ' + name + ' in the tray, 0 for unlimited');
            qty.addEventListener('input', () => {
                type.quantity = Math.max(0, parseInt(qty.value, 10) || 0);
                writeTypes(true, true);
            });
            limitWrap.append(qty);
            const remove = el('button', 'brickbuild3d-card-remove', 'Remove');
            remove.type = 'button';
            remove.addEventListener('click', () => {
                types = types.filter((t) => t.typeno !== type.typeno);
                cleanAnswerForType(type.typeno);
                writeTypes();
            });
            const actions = el('div', 'brickbuild3d-card-actions');
            actions.append(limitWrap, remove);
            card.append(thumbRegion, info, actions);
            trayEditor.append(card);
        });
    };

    // Gallery dialog.
    let gallery = null;
    let gallerySearch = '';
    let galleryMessage = '';
    let externalResults = [];
    let externalState = 'idle';
    let externalLatest = 0;
    let externalTimer = null;
    const addPart = (partnumber, name, colour) => {
        if (types.some((t) => t.partnumber === partnumber && t.colour === colour)) {
            return false;
        }
        const max = types.reduce((m, t) => Math.max(m, t.typeno), -1);
        types.push({
            typeno: max + 1,
            partnumber: String(partnumber).toLowerCase(),
            name: name || '',
            colour: colour,
            quantity: 0,
        });
        writeTypes();
        return true;
    };
    const setGalleryMessage = (text) => {
        galleryMessage = text || '';
        if (gallery?._msg) {
            gallery._msg.textContent = galleryMessage;
        }
    };
    const choosePartByNumber = (pn, fallbackName = '') => {
        setGalleryMessage('Loading\u2026');
        thumb(pn, previewColour, (part) => {
            if (part.error || !validThumbImage(part.image)) {
                setGalleryMessage(part.error || 'Could not load that part.');
                return;
            }
            setGalleryMessage('');
            const name = part.name || fallbackName || pn;
            openPalette('Choose a colour for ' + name, (code) => {
                if (!addPart(pn, name, code)) {
                    setGalleryMessage('That brick and colour is already in the tray.');
                    return;
                }
                setGalleryMessage('Added ' + name);
                renderTray();
                renderGallery();
                if (gallery && !gallery.hidden) {
                    gallery._search?.focus({preventScroll: true});
                }
            });
        });
    };
    const closeGallery = () => {
        if (!gallery || gallery.hidden) {
            return;
        }
        gallery.hidden = true;
        const target = gallery._returnFocus;
        gallery._returnFocus = null;
        if (target && target.isConnected) {
            target.focus({preventScroll: true});
        } else {
            addBtn.focus({preventScroll: true});
        }
    };
    const galleryEnsure = () => {
        if (gallery) {
            return;
        }
        gallery = el('div', 'brickbuild3d-gallery-modal');
        gallery.setAttribute('role', 'dialog');
        gallery.setAttribute('aria-modal', 'true');
        gallery.tabIndex = -1;
        const bar = el('div', 'brickbuild3d-modal-bar');
        const title = el('strong', '', 'Add bricks');
        title.id = 'brickbuild3d-gallery-title';
        gallery.setAttribute('aria-labelledby', title.id);
        bar.append(title);
        const close = el('button', 'btn btn-secondary', 'Close');
        close.type = 'button';
        close.addEventListener('click', closeGallery);
        bar.append(close);
        const search = el('input', 'brickbuild3d-gallery-search');
        search.type = 'search';
        search.setAttribute('aria-label', 'Search all bricks by name or number');
        search.placeholder = 'Search parts by name or number, e.g. wheel, figure, 3001';
        gallery._search = search;
        gallery.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                e.preventDefault();
                e.stopPropagation();
                closeGallery();
                return;
            }
            trapFocus(gallery, e);
        });
        search.addEventListener('input', () => {
            const query = search.value.trim();
            gallerySearch = query.toLowerCase();
            clearTimeout(externalTimer);
            externalLatest++;
            if (!query) {
                externalResults = [];
                externalState = 'idle';
                setGalleryMessage('');
                renderGallery();
                return;
            }
            externalResults = [];
            externalState = 'loading';
            setGalleryMessage('Searching all LDraw parts\u2026');
            renderGallery();
            const request = externalLatest;
            externalTimer = setTimeout(() => {
                Promise.resolve(Ajax.call([{
                    methodname: 'qtype_brickbuild_search_parts',
                    args: {contextid: contextId, query: query},
                }])[0]).then((result) => {
                    if (request !== externalLatest) {
                        return;
                    }
                    externalResults = (result && Array.isArray(result.parts)) ? result.parts : [];
                    externalState = 'done';
                    setGalleryMessage(externalResults.length
                        ? `${externalResults.length} more matching parts found.`
                        : 'No additional parts found.');
                    if (gallery && !gallery.hidden) {
                        renderGallery();
                    }
                }).catch(() => {
                    if (request !== externalLatest) {
                        return;
                    }
                    externalResults = [];
                    externalState = 'error';
                    setGalleryMessage('Part search is unavailable.');
                    if (gallery && !gallery.hidden) {
                        renderGallery();
                    }
                });
            }, 250);
        });
        const msg = el('div', 'brickbuild3d-gallery-msg');
        msg.setAttribute('role', 'status');
        msg.setAttribute('aria-live', 'polite');
        msg.textContent = galleryMessage;
        const body = el('div', 'brickbuild3d-gallery-body');
        gallery.append(bar, search, msg, body);
        document.body.append(gallery);
        gallery._body = body;
        gallery._msg = msg;
    };
    const renderGallery = () => {
        galleryEnsure();
        const body = gallery._body;
        body.replaceChildren();
        const catalogMatched = new Set();
        const matches = (partnumber, label) => !gallerySearch
            || label.toLowerCase().includes(gallerySearch) || partnumber.toLowerCase().includes(gallerySearch);
        Object.entries(CATALOG).forEach(([category, parts]) => {
            const shown = parts.filter(([pn, label]) => matches(pn, label));
            if (!shown.length) {
                return;
            }
            shown.forEach(([pn]) => catalogMatched.add(pn));
            const section = el('details', 'brickbuild3d-gallery-section');
            section.open = !!gallerySearch || category === Object.keys(CATALOG)[0];
            section.append(el('summary', '', `${category} (${shown.length})`));
            const grid = el('div', 'brickbuild3d-gallery-grid');
            let loaded = false;
            const loadTiles = () => {
                if (loaded) {
                    return;
                }
                loaded = true;
                shown.forEach(([pn, label]) => {
                    const tile = el('button', 'brickbuild3d-gallery-tile');
                    tile.type = 'button';
                    tile.dataset.partnumber = pn;
                    tile.title = label;
                    const thumbRegion = el('div', 'brickbuild3d-tile-thumb');
                    renderThumb(thumbRegion, pn, previewColour);
                    tile.append(thumbRegion, el('span', 'brickbuild3d-tile-label', label));
                    const added = types.some((t) => t.partnumber === pn);
                    tile.classList.toggle('added', added);
                    tile.setAttribute('aria-label', `${label}, part number ${pn}${added ? ', already in tray' : ''}`);
                    tile.addEventListener('click', () => {
                        openPalette('Choose a colour for ' + label, (code) => {
                            if (addPart(pn, label, code)) {
                                renderTray();
                                renderGallery();
                                gallery?._search?.focus({preventScroll: true});
                            }
                        });
                    });
                    grid.append(tile);
                });
            };
            if (section.open) {
                loadTiles();
            }
            section.addEventListener('toggle', () => {
                if (section.open) {
                    loadTiles();
                }
            });
            section.append(grid);
            body.append(section);
        });
        if (gallerySearch) {
            const section = el('div', 'brickbuild3d-external-section');
            const heading = externalState === 'loading'
                ? 'Searching all LDraw parts\u2026'
                : (externalState === 'error' ? 'Part search is unavailable.' : 'More LDraw parts');
            section.append(el('div', 'brickbuild3d-external-heading', heading));
            const available = externalResults.filter((part) => {
                const pn = String(part.partnumber || '').toLowerCase();
                return pn && !catalogMatched.has(pn);
            });
            const grid = el('div', 'brickbuild3d-gallery-grid');
            if (available.length) {
                available.forEach((part) => {
                    const pn = String(part.partnumber).toLowerCase();
                    const label = part.name || pn;
                    const category = part.category || '';
                    const tile = el('button', 'brickbuild3d-gallery-tile');
                    tile.type = 'button';
                    tile.dataset.partnumber = pn;
                    tile.title = category ? `${label} (${pn}) \u00B7 ${category}` : `${label} (${pn})`;
                    const thumbRegion = el('div', 'brickbuild3d-tile-thumb');
                    renderThumb(thumbRegion, pn, previewColour);
                    const labelSpan = el('span', 'brickbuild3d-tile-label', label);
                    labelSpan.append(el('span', 'brickbuild3d-tile-partnumber', pn));
                    tile.append(thumbRegion, labelSpan);
                    const isAdded = types.some((t) => t.partnumber === pn);
                    tile.classList.toggle('added', isAdded);
                    tile.setAttribute('aria-label', `${label}, part number ${pn}${category ? ', ' + category : ''}`
                        + `${isAdded ? ', already in tray' : ''}`);
                    tile.addEventListener('click', () => choosePartByNumber(pn, label));
                    grid.append(tile);
                });
            } else if (externalState === 'done') {
                section.append(el('p', 'brickbuild3d-external-empty', 'No additional parts found.'));
            }
            if (/^[a-z0-9_.-]{1,40}$/i.test(gallerySearch)
                    && !catalogMatched.has(gallerySearch)
                    && !available.some((p) => String(p.partnumber).toLowerCase() === gallerySearch)) {
                const tile = el('button', 'brickbuild3d-gallery-tile');
                tile.type = 'button';
                tile.title = 'Load LDraw part ' + gallerySearch;
                const thumbRegion = el('div', 'brickbuild3d-tile-thumb');
                thumbRegion.append(el('span', 'brickbuild3d-thumb-loading', 'LDraw'));
                const labelSpan = el('span', 'brickbuild3d-tile-label', 'Load exact part');
                labelSpan.append(el('span', 'brickbuild3d-tile-partnumber', gallerySearch));
                tile.append(thumbRegion, labelSpan);
                tile.setAttribute('aria-label', `Load exact LDraw part number ${gallerySearch}`);
                tile.addEventListener('click', () => choosePartByNumber(gallerySearch));
                grid.append(tile);
            }
            if (grid.children.length) {
                section.append(grid);
            }
            body.prepend(section);
        }
        if (!body.children.length) {
            body.append(el('p', 'brickbuild3d-empty', 'No bricks match your search.'));
        }
    };
    addBtn.addEventListener('click', () => {
        galleryEnsure();
        gallery._returnFocus = document.activeElement;
        gallery.hidden = false;
        renderGallery();
        positionModal(gallery);
        gallery._search?.focus({preventScroll: true});
    });

    // Preview and validation through the server.
    const showErrors = (bricks) => {
        const errors = new Map((bricks || []).map((b) => [Number(b.typeno), b.error]));
        trayEditor.querySelectorAll('.brickbuild3d-type-card').forEach((card) => {
            const err = card.querySelector('[data-region="type-error"]');
            if (err) {
                err.textContent = errors.get(Number(card.dataset.typeno)) || '';
            }
        });
    };
    const previewMessage = (text) => {
        let errorBox = modelRegion.querySelector('.brickbuild3d-modelerror');
        if (!errorBox) {
            errorBox = el('div', 'text-danger small brickbuild3d-modelerror');
            errorBox.setAttribute('role', 'status');
            modelRegion.prepend(errorBox);
        }
        errorBox.textContent = text || '';
    };
    const ensurePreviewSpace = () => {
        if (modelRegion.querySelector('.brickbuild3d-preview')) {
            return;
        }
        const root = el('div', 'brickbuild3d-preview');
        root.innerHTML = '<div class="brickbuild3d-stage" data-region="stage">'
            + '<canvas data-region="view" class="brickbuild3d-canvas"></canvas>'
            + '<div class="brickbuild3d-stage-msg">Loading 3D model builder\u2026</div></div>'
            + '<div class="brickbuild3d-tray" data-region="tray"></div>'
            + '<div class="brickbuild3d-status sr-only" data-region="status" role="status" aria-live="polite"></div>';
        modelRegion.append(root);
    };
    const refresh = () => {
        if (String(field('buildermode')?.value ?? '0') !== '1') {
            return;
        }
        [...modelRegion.childNodes].forEach((node) => {
            if (node.nodeType === 3) {
                node.remove();
            }
        });
        ensurePreviewSpace();
        const request = ++latest;
        Ajax.call([{
            methodname: 'qtype_brickbuild_get_preview3d',
            args: {
                contextid: contextId,
                bricks: types.map((t) => ({typeno: t.typeno, partnumber: t.partnumber, colour: t.colour, quantity: t.quantity})),
                platewidth: parseInt(field('platewidth')?.value) || 8,
                platedepth: parseInt(field('platedepth')?.value) || 8,
                maxheight: parseInt(field('maxheight')?.value) || 24,
                gravity: !!form.querySelector('input[type="checkbox"][name="gravity"]')?.checked,
                showgrid: !!form.querySelector('input[type="checkbox"][name="showgrid"]')?.checked,
                gradingmode: parseInt(field('gradingmode')?.value) || 0,
                answermodel: answerField?.value ?? '',
            },
        }])[0].then((preview) => {
            if (request !== latest) {
                return;
            }
            showErrors(preview.bricks);
            previewMessage(preview.modelerror || '');
            let view = null;
            if (builder && builder.viewState) {
                try {
                    view = builder.viewState();
                } catch {
                    view = null;
                }
            }
            if (builder && builder.destroy) {
                builder.destroy();
                builder = null;
            }
            let config = null;
            if (preview.config) {
                try {
                    config = typeof preview.config === 'string' ? JSON.parse(preview.config) : preview.config;
                } catch {
                    config = null;
                }
            }
            const old = modelRegion.querySelector('.brickbuild3d-preview');
            if (old) {
                old.remove();
            }
            if (!config) {
                return;
            }
            config.designmode = true;
            if (view) {
                config.view = view;
            }
            const root = el('div', 'brickbuild3d-preview');
            root.innerHTML = '<div class="brickbuild3d-stage" data-region="stage">'
                + '<canvas data-region="view" class="brickbuild3d-canvas"></canvas>'
                + '<div class="brickbuild3d-stage-msg"></div></div>'
                + '<div class="brickbuild3d-tray" data-region="tray"></div>'
                + '<div class="brickbuild3d-status sr-only" data-region="status" role="status" aria-live="polite"></div>';
            modelRegion.append(root);
            attach(root, answerField, config).then((b) => {
                if (root.isConnected) {
                    builder = b;
                    const msg = root.querySelector('.brickbuild3d-stage-msg');
                    if (msg) {
                        msg.textContent = '';
                    }
                } else if (b) {
                    b.destroy();
                }
            }).catch(() => {
                const msg = root.querySelector('.brickbuild3d-stage-msg');
                if (msg) {
                    msg.textContent = 'The 3D view could not start. Check that WebGL is available.';
                }
                previewMessage('The 3D view could not start.');
            });
        }).catch(() => {
            previewMessage('The 3D model builder could not be loaded. Check the LDraw library setting and try again.');
            const msg = modelRegion.querySelector('.brickbuild3d-stage-msg');
            if (msg) {
                msg.textContent = 'The 3D model builder could not be loaded.';
            }
        });
    };
    const schedule = () => {
        clearTimeout(timer);
        timer = setTimeout(refresh, DELAY);
    };
    const writeTypes = (noRerender = false, noRefresh = false) => {
        persistTypes();
        if (!noRerender) {
            renderTray();
        }
        if (!noRefresh) {
            schedule();
        }
    };

    syncBtn.addEventListener('click', () => {
        if (!answerField) {
            return;
        }
        const counts = countAnswerTypes();
        const total = [...counts.values()].reduce((sum, count) => sum + count, 0);
        if (!total) {
            pickerMsg.textContent = 'Build the answer model first.';
            return;
        }
        let updated = 0;
        let removed = 0;
        types = types.filter((type) => {
            const count = counts.get(type.typeno) || 0;
            if (count === 0) {
                removed++;
                return false;
            }
            type.quantity = Math.min(99, count);
            updated++;
            return true;
        });
        writeTypes();
        pickerMsg.textContent = `Updated ${updated} brick ${updated === 1 ? 'limit' : 'limits'}`
            + (removed ? ` and removed ${removed} unused ${removed === 1 ? 'type' : 'types'}.` : '.');
    });

    const applyMode = () => {
        const mode = String(field('buildermode')?.value ?? '0');
        const is3d = mode === '1';
        const toggle = (node, show) => {
            if (!node) {
                return;
            }
            const item = node.closest('.fitem') || node.closest('fieldset') || node.closest('tr') || node;
            item.hidden = !show;
            item.style.display = show ? '' : 'none';
        };
        const toggleHeader = (name, show) => {
            const node = form.querySelector(`[id*="${name}"]`);
            toggle(node, show);
        };
        toggle(form.querySelector('#fgroup_id_canvasgroup'), !is3d);
        toggle(field('canvaswidth'), !is3d);
        toggle(field('canvasheight'), !is3d);
        toggle(form.querySelector('#fgroup_id_plategroup'), is3d);
        toggle(field('platewidth'), is3d);
        toggle(field('platedepth'), is3d);
        toggle(field('maxheight'), is3d);
        ['gravity', 'showgrid'].forEach((name) => {
            const box = form.querySelector(`input[type="checkbox"][name="${name}"]`);
            const item = box?.closest('.fitem');
            if (item) {
                item.hidden = false;
                item.style.display = '';
            }
        });
        toggleHeader('bricksheader', !is3d);
        toggleHeader('bricks3header', is3d);
        toggle(form.querySelector('[data-region="brickbuild-modelpreview"]'), !is3d);
        toggle(modelRegion, is3d);
        toggle(picker, is3d);
        form.querySelectorAll('[id^="fgroup_id_bricks_"]').forEach((node) => {
            if (!node.id.startsWith('fgroup_id_bricks3_')) {
                toggle(node, !is3d);
            }
        });
        form.querySelectorAll('[name^="bricks["]').forEach((node) => toggle(node, !is3d));
        form.querySelectorAll('[name="addbricks"], [name="nobricks"], #id_addbricks').forEach((node) => {
            toggle(node, !is3d);
        });
        return is3d;
    };

    field('buildermode')?.addEventListener('change', () => {
        if (applyMode()) {
            renderTray();
            refresh();
        }
    });
    const watched = (name) => ['platewidth', 'platedepth', 'maxheight', 'gravity', 'showgrid', 'gradingmode']
        .includes(name);
    form.addEventListener('change', (e) => {
        if (watched(e.target.name ?? '')) {
            schedule();
        }
    });
    answerField?.addEventListener('input', () => {
        if (String(field('buildermode')?.value ?? '0') === '1') {
            schedule();
        }
    });
    form.addEventListener('submit', () => {
        const pictureField = field('answerpicturedata');
        if (!pictureField || String(field('buildermode')?.value ?? '0') !== '1') {
            return;
        }
        if (builder && builder.captureImage) {
            try {
                pictureField.value = builder.captureImage(960, 720);
            } catch {
                pictureField.value = '';
            }
        }
    });
    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape') {
            return;
        }
        if (palette && !palette.hidden) {
            e.preventDefault();
            closePalette();
            return;
        }
        if (gallery && !gallery.hidden) {
            e.preventDefault();
            closeGallery();
        }
    });

    renderTray();
    applyMode();
    if (String(field('buildermode')?.value ?? '0') === '1') {
        refresh();
    }
};
