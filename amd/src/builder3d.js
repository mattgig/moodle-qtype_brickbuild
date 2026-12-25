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
 * 3D brick builder for qtype_brickbuild.
 *
 * @module     qtype_brickbuild/builder3d
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import * as THREE from 'qtype_brickbuild/three';

const S = 20;
const P = 8;
const ROOTS = new WeakMap();

const compare = (a, b) => (a.y - b.y) || (a.x - b.x) || (a.z - b.z)
    || (a.type - b.type) || ((a.o ?? 0) - (b.o ?? 0));

const parseModel = (value) => (value || '').split(';')
    .map((part) => part.trim().match(/^(\d{1,3}):(\d{1,3}),(\d{1,3}),(\d{1,3}),(\d{1,2})$/))
    .filter((m) => m && Number(m[5]) < 24)
    .map((m) => ({
        type: Number(m[1]),
        x: Number(m[2]),
        y: Number(m[3]),
        z: Number(m[4]),
        o: Number(m[5]),
    }))
    .sort(compare);

const formatModel = (bricks) => [...bricks].sort(compare)
    .map((b) => `${b.type}:${b.x},${b.y},${b.z},${b.o ?? 0}`).join(';');

const clamp = (v, min, max) => Math.max(min, Math.min(max, v));

const matrixMul = (a, b) => {
    const r = new Array(9).fill(0);
    for (let i = 0; i < 3; i++) {
        for (let j = 0; j < 3; j++) {
            for (let k = 0; k < 3; k++) {
                r[i * 3 + j] += a[i * 3 + k] * b[k * 3 + j];
            }
        }
    }
    return r;
};

const axisMatrix = (axis, dir) => {
    const d = dir >= 0 ? 1 : -1;
    if (axis === 'X') {
        return d > 0 ? [1, 0, 0, 0, 0, -1, 0, 1, 0] : [1, 0, 0, 0, 0, 1, 0, -1, 0];
    }
    if (axis === 'Z') {
        return d > 0 ? [0, -1, 0, 1, 0, 0, 0, 0, 1] : [0, 1, 0, -1, 0, 0, 0, 0, 1];
    }
    return d > 0 ? [0, 0, 1, 0, 1, 0, -1, 0, 0] : [0, 0, -1, 0, 1, 0, 1, 0, 0];
};

const orientationData = (() => {
    const perms = [[0, 1, 2], [0, 2, 1], [1, 0, 2], [1, 2, 0], [2, 0, 1], [2, 1, 0]];
    const all = new Map();
    for (const p of perms) {
        for (const s0 of [-1, 1]) {
            for (const s1 of [-1, 1]) {
                for (const s2 of [-1, 1]) {
                    const m = new Array(9).fill(0);
                    m[p[0]] = s0;
                    m[3 + p[1]] = s1;
                    m[6 + p[2]] = s2;
                    const det = m[0] * (m[4] * m[8] - m[5] * m[7])
                        - m[1] * (m[3] * m[8] - m[5] * m[6])
                        + m[2] * (m[3] * m[7] - m[4] * m[6]);
                    if (det === 1) {
                        all.set(m.join(','), m);
                    }
                }
            }
        }
    }
    const sortedKeys = [...all.keys()].sort();
    const y = axisMatrix('Y', 1);
    const y2 = matrixMul(y, y);
    const y3 = matrixMul(y2, y);
    const pure = [[1, 0, 0, 0, 1, 0, 0, 0, 1], y, y2, y3];
    const list = [];
    const index = new Map();
    for (const m of pure) {
        const key = m.join(',');
        if (!index.has(key)) {
            index.set(key, list.length);
            list.push(m);
        }
    }
    for (const key of sortedKeys) {
        if (!index.has(key)) {
            index.set(key, list.length);
            list.push(all.get(key));
        }
    }
    return {list, index};
})();

const orientationMatrix = (o) => orientationData.list[((Number(o) || 0) % 24 + 24) % 24];

const rotateOrientation = (o, axis, dir) => {
    const m = matrixMul(axisMatrix(axis, dir), orientationMatrix(o));
    return orientationData.index.get(m.join(',')) ?? o;
};

const normaliseOrientation = (o, type) => {
    let v = ((Number(o) || 0) % 24 + 24) % 24;
    if (v < 4) {
        const period = Math.max(1, Number(type?.period) || 4);
        v %= period;
    }
    return v;
};

const rotatedMin = (wldu, dldu, hldu, o) => {
    const m = orientationMatrix(o);
    const lo = [-wldu / 2, 0, -dldu / 2];
    const hi = [wldu / 2, hldu, dldu / 2];
    const out = [0, 0, 0];
    for (let i = 0; i < 3; i++) {
        let sum = 0;
        for (let j = 0; j < 3; j++) {
            const c = m[i * 3 + j];
            sum += c >= 0 ? c * lo[j] : c * hi[j];
        }
        out[i] = sum;
    }
    return out;
};

const brickExtents = (brick, type) => {
    const m = orientationMatrix(brick.o ?? 0);
    const base = [type.width * S, type.height * P, type.depth * S];
    return [0, 1, 2].map((i) => {
        let sum = 0;
        for (let j = 0; j < 3; j++) {
            sum += Math.abs(m[i * 3 + j]) * base[j];
        }
        return sum;
    });
};

const brickAabb = (brick, type) => {
    const [w, h, d] = brickExtents(brick, type);
    const x0 = brick.x * S;
    const y0 = brick.y * P;
    const z0 = brick.z * S;
    return [x0, x0 + w, y0, y0 + h, z0, z0 + d];
};

const xzOverlap = (a, b) => a[0] < b[1] - 0.001 && b[0] < a[1] - 0.001
    && a[4] < b[5] - 0.001 && b[4] < a[5] - 0.001;

const loadGeometry = async(type) => {
    if (type.geometry) {
        return type.geometry;
    }
    if (type.geometryurl) {
        const response = await fetch(type.geometryurl, {credentials: 'same-origin'});
        if (!response.ok) {
            throw new Error('Could not load part geometry');
        }
        return await response.json();
    }
    throw new Error('Missing part geometry');
};

const material = (hex, ghost = false, opacity = 1) => new THREE.MeshStandardMaterial({
    color: hex,
    roughness: 0.35,
    flatShading: true,
    side: THREE.DoubleSide,
    transparent: ghost || opacity < 1,
    opacity: ghost ? 0.55 : opacity,
    polygonOffset: true,
    polygonOffsetFactor: 1,
    polygonOffsetUnits: 1,
});

const addLights = (scene) => {
    scene.add(new THREE.HemisphereLight(0xffffff, 0x888888, 1.05));
    const sun = new THREE.DirectionalLight(0xffffff, 0.85);
    sun.position.set(200, 500, 300);
    scene.add(sun);
    const fill = new THREE.DirectionalLight(0xffffff, 0.35);
    fill.position.set(-300, 200, -200);
    scene.add(fill);
};

class Builder3d {
    constructor(root, field, config, types, geometries) {
        this.root = root;
        this.field = field;
        this.config = config;
        this.readonly = !!config.readonly;
        this.width = Number(config.platewidth) || 8;
        this.depth = Number(config.platedepth) || 8;
        this.maxheight = Number(config.maxheight) || 24;
        this.showgrid = !!config.showgrid;
        this.types = new Map(types.map((t) => [Number(t.typeno), t]));
        this.geometry = new Map();
        this.materials = new Map();
        this.bricks = parseModel(field ? field.value : (config.model || ''));
        this.locked = new Set(config.locked || []);
        this.active = null;
        this.selected = -1;
        this.cur = {x: 0, y: 0, z: 0, o: 0, off: 0};
        this.undoStack = [];
        this.redoStack = [];
        this.controlButtons = {};
        this.destroyed = false;
        this.abort = new AbortController();
        this.pointers = new Map();
        this.drag = null;
        this.carry = null;
        this.view = root.querySelector('[data-region="stage"] > [data-region="view"]')
            || root.querySelector('[data-region="view"]');
        this.stage = root.querySelector('[data-region="stage"]') || this.view.parentElement;
        this.tray = root.querySelector('[data-region="tray"]');
        this.status = root.querySelector('[data-region="status"]');
        this.theta = 0.6;
        this.phi = 0.95;
        this.dist = Math.max(160, Math.max(this.width, this.depth) * S * 1.9);

        for (const t of this.types.values()) {
            const geom = geometries.get(Number(t.typeno));
            this.geometry.set(Number(t.typeno), {
                tris: this.makeBuffer(geom.tris || []),
                lines: this.makeBuffer(geom.lines || []),
                w: geom.w,
                d: geom.d,
                h: geom.h,
            });
            this.materials.set(`${t.typeno}|normal`, material(t.colorhex));
            this.materials.set(`${t.typeno}|ghost`, material(t.colorhex, true));
        }
        this.edgeDark = new THREE.LineBasicMaterial({color: 0x222222});
        this.edgeLight = new THREE.LineBasicMaterial({color: 0x666666});
        this.markTextures = new Map();

        this.initScene();
        if (!this.readonly) {
            this.buildControls();
            this.buildTray();
        }
        this.bindEvents();
        this.refresh();
        if (!Builder3d.current) {
            Builder3d.current = this;
        }
        this.loop = this.loop.bind(this);
        this.raf = requestAnimationFrame(this.loop);
    }

    makeBuffer(array) {
        const geometry = new THREE.BufferGeometry();
        geometry.setAttribute('position', new THREE.Float32BufferAttribute(array, 3));
        if (array.length) {
            geometry.computeVertexNormals();
        }
        return geometry;
    }

    initScene() {
        this.scene = new THREE.Scene();
        this.scene.background = new THREE.Color('#dfe9f0');
        addLights(this.scene);
        this.camera = new THREE.PerspectiveCamera(45, 1, 1, 6000);
        this.renderer = new THREE.WebGLRenderer({canvas: this.view, antialias: true});
        this.renderer.outputEncoding = THREE.sRGBEncoding;

        const ground = new THREE.Mesh(
            new THREE.PlaneGeometry(this.width * S, this.depth * S),
            new THREE.MeshStandardMaterial({color: '#8fa89a'})
        );
        ground.rotation.x = -Math.PI / 2;
        ground.position.y = -0.5;
        this.scene.add(ground);
        if (this.showgrid) {
            const pts = [];
            const hw = this.width * S / 2;
            const hd = this.depth * S / 2;
            for (let x = 0; x <= this.width; x++) {
                const wx = -hw + x * S;
                pts.push(wx, 0.4, -hd, wx, 0.4, hd);
            }
            for (let z = 0; z <= this.depth; z++) {
                const wz = -hd + z * S;
                pts.push(-hw, 0.4, wz, hw, 0.4, wz);
            }
            const gridgeo = new THREE.BufferGeometry();
            gridgeo.setAttribute('position', new THREE.Float32BufferAttribute(pts, 3));
            this.grid = new THREE.LineSegments(
                gridgeo,
                new THREE.LineBasicMaterial({color: 0x455a64, transparent: true, opacity: 0.55})
            );
            this.scene.add(this.grid);
        }
        this.placed = new THREE.Group();
        this.overlay = new THREE.Group();
        this.guideGroup = new THREE.Group();
        this.scene.add(this.placed, this.overlay, this.guideGroup);
        this.buildGuide();
    }

    buildGuide() {
        const guide = this.config.guide || [];
        if (!guide.length) {
            return;
        }
        guide.forEach((brick) => {
            const type = this.typeFor(brick.type);
            if (!type) {
                return;
            }
            const model = this.createModel(brick, 'guide');
            this.guideGroup.add(model);
        });
    }

    typeFor(typeno) {
        return this.types.get(Number(typeno)) || null;
    }

    extentsFor(brick, type = null) {
        const t = type || this.typeFor(brick.type);
        if (!t) {
            return [S, P, S];
        }
        return brickExtents({...brick, o: brick.o ?? 0}, t);
    }

    aabbFor(brick, type = null) {
        const t = type || this.typeFor(brick.type);
        if (!t) {
            return [0, 0, 0, 0, 0, 0];
        }
        return brickAabb({...brick, o: brick.o ?? 0}, t);
    }

    createModel(brick, mode = 'normal') {
        const type = this.typeFor(brick.type);
        const group = new THREE.Group();
        const geo = this.geometry.get(Number(brick.type));
        if (!type || !geo) {
            return group;
        }
        let mesh;
        if (mode === 'ghost' || mode === 'guide' || mode === 'hint') {
            const opacity = mode === 'guide' ? 0.2 : (mode === 'hint' ? 0.45 : 0.55);
            const hex = mode === 'hint' ? 0x43a047 : type.colorhex;
            mesh = new THREE.Mesh(geo.tris, material(hex, true, opacity));
        } else {
            mesh = new THREE.Mesh(geo.tris, this.materials.get(`${type.typeno}|normal`));
        }
        group.add(mesh);
        const lineMaterial = type.colour === '0' ? this.edgeLight : this.edgeDark;
        group.add(new THREE.LineSegments(geo.lines, lineMaterial));
        const o = brick.o ?? 0;
        const m = orientationMatrix(o);
        const min = rotatedMin(type.width * S, type.depth * S, type.height * P, o);
        group.position.set(
            brick.x * S - min[0] - this.width * S / 2,
            brick.y * P - min[1],
            brick.z * S - min[2] - this.depth * S / 2
        );
        const mat4 = new THREE.Matrix4().set(
            m[0], m[1], m[2], 0,
            m[3], m[4], m[5], 0,
            m[6], m[7], m[8], 0,
            0, 0, 0, 1
        );
        group.quaternion.setFromRotationMatrix(mat4);
        group.userData.brick = brick;
        return group;
    }

    buildControls() {
        let controls = this.root.querySelector('[data-region="controls"]');
        if (!controls) {
            controls = document.createElement('div');
            controls.className = 'brickbuild3d-controls';
            controls.dataset.region = 'controls';
            this.root.insertBefore(controls, this.tray || null);
        }
        controls.replaceChildren();
        const add = (key, label, title, fn, className = '') => {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = ('brickbuild3d-ctrl ' + className).trim();
            b.textContent = label;
            b.title = title;
            b.setAttribute('aria-label', title);
            b.addEventListener('click', (e) => {
                e.preventDefault();
                this.setActive(this);
                fn();
            }, {signal: this.abort.signal});
            controls.append(b);
            this.controlButtons[key] = b;
        };
        add('place', 'Place', 'Place the brick in your hand (Enter)', () => this.place(), 'primary');
        add('rotatel', '\u27F2', 'Rotate around Y axis left (Q)', () => this.rotate('Y', -1));
        add('rotater', '\u27F3', 'Rotate around Y axis right (R)', () => this.rotate('Y', 1));
        add('pitchl', 'X \u27F2', 'Tilt around X axis back (W)', () => this.rotate('X', -1));
        add('pitchr', 'X \u27F3', 'Tilt around X axis forward (S)', () => this.rotate('X', 1));
        add('rolll', 'Z \u27F2', 'Roll around Z axis left (A)', () => this.rotate('Z', -1));
        add('rollr', 'Z \u27F3', 'Roll around Z axis right (D)', () => this.rotate('Z', 1));
        add('lift', '\u25B2', 'Lift one plate (Page Up)', () => this.lift(1));
        add('lower', '\u25BC', 'Lower one plate (Page Down)', () => this.lift(-1));
        add('move', 'Move', 'Move the selected brick (M)', () => this.startMoveSelected());
        add('delete', 'Delete', 'Delete the selected brick (Delete)', () => this.removeSelected());
        add('undo', 'Undo', 'Undo (Ctrl+Z)', () => this.undo());
        add('redo', 'Redo', 'Redo (Ctrl+Y)', () => this.redo());
        add('clear', 'Clear', 'Remove all bricks', () => this.clearAll());
    }

    updateControls() {
        const b = this.controlButtons;
        const canEdit = this.active !== null || this.selected >= 0;
        const canSelected = this.selected >= 0 && this.selected < this.bricks.length;
        if (b.place) {
            b.place.disabled = this.active === null;
        }
        ['rotatel', 'rotater', 'pitchl', 'pitchr', 'rolll', 'rollr', 'lift', 'lower'].forEach((k) => {
            if (b[k]) {
                b[k].disabled = !canEdit;
            }
        });
        if (b.move) {
            b.move.disabled = !canSelected;
        }
        if (b.delete) {
            b.delete.disabled = !canSelected;
        }
        if (b.undo) {
            b.undo.disabled = !this.undoStack.length;
        }
        if (b.redo) {
            b.redo.disabled = !this.redoStack.length;
        }
        if (b.clear) {
            b.clear.disabled = !this.bricks.length;
        }
    }

    buildTray() {
        if (!this.tray) {
            return;
        }
        this.tray.replaceChildren();
        const sorted = [...this.types.values()].sort((a, b) => a.typeno - b.typeno);
        sorted.forEach((type) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'brickbuild3d-tray-brick';
            button.dataset.typeno = String(type.typeno);
            button.title = type.label;
            button.setAttribute('aria-label', type.label);
            const swatch = document.createElement('span');
            swatch.className = 'brickbuild3d-swatch';
            swatch.style.background = type.colorhex;
            const label = document.createElement('span');
            label.className = 'brickbuild3d-tray-label';
            label.textContent = type.label;
            const count = document.createElement('span');
            count.className = 'brickbuild3d-tray-count';
            button.append(swatch, label, count);
            button.addEventListener('click', () => {
                this.choose(Number(type.typeno));
            }, {signal: this.abort.signal});
            button.addEventListener('pointerdown', (e) => {
                if (e.button !== 0) {
                    return;
                }
                this.carry = {typeno: Number(type.typeno), x: e.clientX, y: e.clientY, on: false};
            }, {signal: this.abort.signal});
            this.tray.append(button);
        });
        window.addEventListener('pointermove', (e) => {
            if (!this.carry) {
                return;
            }
            if (!this.carry.on && Math.hypot(e.clientX - this.carry.x, e.clientY - this.carry.y) > 6) {
                this.carry.on = true;
                if (this.active !== this.carry.typeno) {
                    this.choose(this.carry.typeno);
                }
            }
            if (this.carry.on && this.stage && this.stage.contains(e.target)) {
                this.targetFromEvent(e);
            }
        }, {signal: this.abort.signal});
        window.addEventListener('pointerup', (e) => {
            if (this.carry?.on && this.stage && this.stage.contains(e.target)) {
                this.targetFromEvent(e);
                this.place();
            }
            this.carry = null;
        }, {signal: this.abort.signal});
        window.addEventListener('pointercancel', () => {
            this.carry = null;
        }, {signal: this.abort.signal});
    }

    bindEvents() {
        const canvas = this.view;
        const signal = this.abort.signal;
        canvas.addEventListener('pointerdown', (e) => this.onPointerDown(e), {signal});
        canvas.addEventListener('pointermove', (e) => this.onPointerMove(e), {signal});
        canvas.addEventListener('pointerup', (e) => this.onPointerUp(e), {signal});
        canvas.addEventListener('pointercancel', (e) => this.onPointerCancel(e), {signal});
        canvas.addEventListener('contextmenu', (e) => e.preventDefault(), {signal});
        canvas.addEventListener('wheel', (e) => {
            e.preventDefault();
            this.zoom(e.deltaY > 0 ? 1.1 : 0.9);
        }, {passive: false, signal});
        canvas.addEventListener('dblclick', () => this.pickSame(), {signal});
        const keyHandler = (e) => this.onKeyDown(e);
        window.addEventListener('keydown', keyHandler, {signal});
    }

    setActive(builder) {
        Builder3d.current = builder;
    }

    onKeyDown(e) {
        if (this.readonly || Builder3d.current !== this || !this.root.isConnected) {
            return;
        }
        if (e.target && ['INPUT', 'TEXTAREA', 'SELECT'].includes(e.target.tagName)) {
            return;
        }
        const k = e.key.toLowerCase();
        const step = e.shiftKey ? 4 : 1;
        const actions = {
            r: () => this.rotate('Y', 1),
            e: () => this.rotate('Y', 1),
            q: () => this.rotate('Y', -1),
            w: () => this.rotate('X', -1),
            s: () => this.rotate('X', 1),
            a: () => this.rotate('Z', -1),
            d: () => this.rotate('Z', 1),
            escape: () => this.cancel(),
            delete: () => this.removeSelected(),
            backspace: () => this.removeSelected(),
            enter: () => this.place(),
            ' ': () => this.place(),
            pageup: () => this.lift(1),
            pagedown: () => this.lift(-1),
            arrowleft: () => this.nudge(-step, 0),
            arrowright: () => this.nudge(step, 0),
            arrowup: () => this.nudge(0, -step),
            arrowdown: () => this.nudge(0, step),
        };
        if ((e.ctrlKey || e.metaKey) && (k === 'z' && e.shiftKey || k === 'y')) {
            e.preventDefault();
            this.redo();
            return;
        }
        if ((e.ctrlKey || e.metaKey) && k === 'z') {
            e.preventDefault();
            this.undo();
            return;
        }
        if (k === 'm') {
            e.preventDefault();
            this.startMoveSelected();
            return;
        }
        if (actions[k]) {
            e.preventDefault();
            actions[k]();
        }
    }

    loop() {
        if (this.destroyed) {
            return;
        }
        this.fit();
        const cx = 0;
        const cy = Math.min(this.maxheight * P * 0.3, 40);
        const cz = 0;
        this.camera.position.set(
            Math.sin(this.phi) * Math.sin(this.theta),
            Math.cos(this.phi),
            Math.sin(this.phi) * Math.cos(this.theta)
        ).multiplyScalar(this.dist).add(new THREE.Vector3(cx, cy, cz));
        this.camera.lookAt(cx, cy, cz);
        if (this.view.clientWidth && this.view.clientHeight) {
            this.renderer.render(this.scene, this.camera);
        }
        this.raf = requestAnimationFrame(this.loop);
    }

    fit() {
        const w = this.view.clientWidth;
        const h = this.view.clientHeight;
        if (!w || !h) {
            return;
        }
        if (this.view.width !== w || this.view.height !== h) {
            this.renderer.setSize(w, h, false);
            this.camera.aspect = w / h;
            this.camera.updateProjectionMatrix();
        }
    }

    zoom(factor) {
        this.dist = clamp(this.dist * factor, 80, 2500);
    }

    restsOn(low, high) {
        const a = this.aabbFor(low);
        const b = this.aabbFor(high);
        if (!xzOverlap(a, b)) {
            return false;
        }
        const top = a[3];
        const bottom = b[2];
        return bottom >= top - 0.001 && (bottom - top) < P - 0.001;
    }

    collides(brick, list) {
        const type = this.typeFor(brick.type);
        if (!type) {
            return true;
        }
        const a = this.aabbFor(brick, type);
        if (
            brick.x < 0 || brick.z < 0 || brick.y < 0
                || a[1] > this.width * S + 0.001
                || a[5] > this.depth * S + 0.001
                || a[3] > this.maxheight * P + 0.001
        ) {
            return true;
        }
        return list.some((other) => {
            if (other === brick) {
                return false;
            }
            const b = this.aabbFor(other);
            return a[0] < b[1] - 0.001 && b[0] < a[1] - 0.001
                && a[2] < b[3] - 0.001 && b[2] < a[3] - 0.001
                && a[4] < b[5] - 0.001 && b[4] < a[5] - 0.001;
        });
    }

    supported(brick, others) {
        if (!this.config.gravity) {
            return true;
        }
        if (brick.y === 0) {
            return true;
        }
        return others.some((other) => other !== brick && this.restsOn(other, brick));
    }

    allSupported(list) {
        if (!this.config.gravity) {
            return true;
        }
        const supported = new Set();
        let changed = true;
        while (changed) {
            changed = false;
            for (let i = 0; i < list.length; i++) {
                if (supported.has(i)) {
                    continue;
                }
                const brick = list[i];
                let ok = brick.y === 0;
                if (!ok) {
                    for (let j = 0; j < list.length; j++) {
                        if (supported.has(j) && this.restsOn(list[j], brick)) {
                            ok = true;
                            break;
                        }
                    }
                }
                if (ok) {
                    supported.add(i);
                    changed = true;
                }
            }
        }
        return supported.size === list.length;
    }

    usedCount(typeno) {
        return this.bricks.reduce((count, b) => count + (b.type === Number(typeno) ? 1 : 0), 0);
    }

    remaining(type) {
        if (!type) {
            return 0;
        }
        return type.quantity === 0 ? Infinity : Math.max(0, type.quantity - this.usedCount(type.typeno));
    }

    valid(brick) {
        const type = this.typeFor(brick.type);
        if (!type || this.collides(brick, this.bricks)) {
            return false;
        }
        if (type.quantity !== 0 && this.usedCount(type.typeno) >= type.quantity) {
            return false;
        }
        return this.supported(brick, this.bricks);
    }

    softValid(brick) {
        const type = this.typeFor(brick.type);
        if (!type) {
            return false;
        }
        const others = this.bricks.filter((b) => b !== brick);
        if (this.collides(brick, others)) {
            return false;
        }
        if (type.quantity !== 0 && others.filter((b) => b.type === type.typeno).length >= type.quantity) {
            return false;
        }
        return this.supported(brick, others);
    }

    choose(typeno) {
        const type = this.typeFor(typeno);
        if (!type) {
            return;
        }
        this.setActive(this);
        if (this.active === Number(typeno)) {
            this.active = null;
            this.cur.off = 0;
        } else {
            if (this.remaining(type) < 1) {
                this.announce('There are no more of this brick.');
                return;
            }
            this.active = Number(typeno);
            this.selected = -1;
            const ext = this.extentsFor({type: Number(typeno), o: 0});
            this.cur = {
                x: Math.floor((this.width * S - ext[0]) / (2 * S)),
                z: Math.floor((this.depth * S - ext[2]) / (2 * S)),
                y: 0,
                o: 0,
                off: 0,
            };
            this.settle();
        }
        this.refresh();
    }

    cancel() {
        if (this.active !== null && this.movingRestore) {
            this.bricks.splice(this.movingRestore.index, 0, this.movingRestore.brick);
        }
        this.active = null;
        this.movingRestore = null;
        this.drag = null;
        this.refresh();
    }

    settle() {
        if (this.active === null) {
            return;
        }
        const type = this.typeFor(this.active);
        const probe = {type: this.active, x: this.cur.x, y: 0, z: this.cur.z, o: this.cur.o};
        const ext = this.extentsFor(probe, type);
        const maxX = Math.max(0, Math.floor((this.width * S - ext[0] + 0.001) / S));
        const maxZ = Math.max(0, Math.floor((this.depth * S - ext[2] + 0.001) / S));
        this.cur.x = clamp(this.cur.x, 0, maxX);
        this.cur.z = clamp(this.cur.z, 0, maxZ);
        probe.x = this.cur.x;
        probe.z = this.cur.z;
        const pa = this.aabbFor(probe, type);
        const tops = [];
        this.bricks.forEach((other) => {
            const oa = this.aabbFor(other);
            if (oa[0] < pa[1] - 0.001 && pa[0] < oa[1] - 0.001
                    && oa[4] < pa[5] - 0.001 && pa[4] < oa[5] - 0.001) {
                tops.push(oa[3]);
            }
        });
        const top = tops.length ? Math.max(0, ...tops) : 0;
        const baseY = Math.ceil((top - 0.000001) / P);
        const maxY = Math.max(0, Math.floor((this.maxheight * P - ext[1] + 0.001) / P));
        this.cur.y = clamp(Math.max(0, baseY + this.cur.off), 0, maxY);
    }

    previewBrick() {
        const type = this.typeFor(this.active);
        return {
            type: this.active,
            x: this.cur.x,
            y: this.cur.y,
            z: this.cur.z,
            o: normaliseOrientation(this.cur.o, type),
        };
    }

    pushUndo() {
        this.undoStack.push(formatModel(this.bricks));
        if (this.undoStack.length > 50) {
            this.undoStack.shift();
        }
        this.redoStack = [];
    }

    place() {
        if (this.active === null) {
            return;
        }
        this.settle();
        const brick = this.previewBrick();
        if (!this.valid(brick)) {
            return;
        }
        this.pushUndo();
        this.bricks.push(brick);
        this.movingRestore = null;
        this.cur.off = 0;
        const type = this.typeFor(this.active);
        if (type.quantity !== 0 && this.usedCount(type.typeno) >= type.quantity) {
            this.active = null;
        } else {
            this.settle();
        }
        this.refresh();
        this.announce('Brick placed.');
    }

    undo() {
        if (!this.undoStack.length) {
            return;
        }
        this.redoStack.push(formatModel(this.bricks));
        this.bricks = parseModel(this.undoStack.pop());
        this.selected = -1;
        this.active = null;
        this.movingRestore = null;
        this.refresh();
        this.announce('Undone.');
    }

    redo() {
        if (!this.redoStack.length) {
            return;
        }
        this.undoStack.push(formatModel(this.bricks));
        this.bricks = parseModel(this.redoStack.pop());
        this.selected = -1;
        this.active = null;
        this.movingRestore = null;
        this.refresh();
        this.announce('Redone.');
    }

    clearAll() {
        if (!this.bricks.length) {
            return;
        }
        this.pushUndo();
        this.bricks = this.bricks.filter((brick) => this.isLocked(brick));
        this.selected = -1;
        this.active = null;
        this.movingRestore = null;
        this.refresh();
        this.announce('All bricks cleared.');
    }

    startMoveSelected() {
        if (this.selected < 0) {
            return false;
        }
        if (!this.startMoveIndex(this.selected)) {
            return false;
        }
        this.settle();
        this.refresh();
        this.announce('Brick picked up. Click the baseplate to place it.');
        return true;
    }

    ensureActiveFromSelection() {
        if (this.active !== null) {
            return true;
        }
        if (this.selected >= 0) {
            return this.startMoveSelected();
        }
        return false;
    }

    isLocked(brick) {
        return this.locked.has(`${brick.type}:${brick.x},${brick.y},${brick.z},${brick.o ?? 0}`);
    }

    removeSelected() {
        if (this.selected < 0 || this.selected >= this.bricks.length) {
            return;
        }
        const brick = this.bricks[this.selected];
        if (this.isLocked(brick)) {
            this.announce('That brick is locked because it is right.');
            return;
        }
        const rest = this.bricks.filter((_, i) => i !== this.selected);
        if (!this.allSupported(rest)) {
            this.announce('Remove the bricks held by this one first.');
            return;
        }
        this.pushUndo();
        this.bricks = rest;
        this.selected = -1;
        this.refresh();
        this.announce('Brick removed.');
    }

    startMoveIndex(index) {
        const brick = this.bricks[index];
        if (!brick) {
            return false;
        }
        if (this.isLocked(brick)) {
            this.announce('That brick is locked because it is right.');
            return false;
        }
        const rest = this.bricks.filter((_, i) => i !== index);
        if (!this.allSupported(rest)) {
            this.announce('Remove the bricks held by this one first.');
            return false;
        }
        this.movingRestore = {brick, index};
        this.bricks = rest;
        this.active = brick.type;
        this.selected = -1;
        this.cur = {x: brick.x, y: brick.y, z: brick.z, o: brick.o ?? 0, off: 0};
        return true;
    }

    rotate(axis, dir) {
        if (!this.ensureActiveFromSelection()) {
            return;
        }
        const type = this.typeFor(this.active);
        const old = this.extentsFor({type: this.active, o: this.cur.o}, type);
        this.cur.o = rotateOrientation(this.cur.o ?? 0, axis, dir);
        const now = this.extentsFor({type: this.active, o: this.cur.o}, type);
        this.cur.x += Math.trunc((old[0] - now[0]) / (2 * S));
        this.cur.z += Math.trunc((old[2] - now[2]) / (2 * S));
        this.settle();
        this.refresh();
    }

    lift(n) {
        if (!this.ensureActiveFromSelection()) {
            return;
        }
        this.cur.off += n;
        this.settle();
        this.refresh();
    }

    nudge(dx, dz) {
        if (!this.ensureActiveFromSelection()) {
            return;
        }
        const turns = ((Math.round(this.theta / (Math.PI / 2)) % 4) + 4) % 4;
        for (let i = 0; i < turns; i++) {
            [dx, dz] = [dz, -dx];
        }
        this.cur.x += dx;
        this.cur.z += dz;
        this.cur.off = 0;
        this.settle();
        this.refresh();
    }

    pickSame() {
        if (this.active !== null || this.selected < 0 || this.selected >= this.bricks.length) {
            return;
        }
        const brick = this.bricks[this.selected];
        const type = this.typeFor(brick.type);
        if (!type || this.remaining(type) < 1) {
            return;
        }
        this.active = brick.type;
        this.selected = -1;
        this.cur = {x: brick.x, y: 0, z: brick.z, o: brick.o ?? 0, off: 0};
        this.settle();
        this.refresh();
    }

    announce(message) {
        if (this.status) {
            this.status.textContent = message;
        }
    }

    aim(e) {
        const rect = this.view.getBoundingClientRect();
        const mouse = new THREE.Vector2(
            ((e.clientX - rect.left) / rect.width) * 2 - 1,
            1 - ((e.clientY - rect.top) / rect.height) * 2
        );
        const raycaster = new THREE.Raycaster();
        this.camera.updateMatrixWorld();
        raycaster.setFromCamera(mouse, this.camera);
        return raycaster;
    }

    targetFromEvent(e) {
        if (this.active === null) {
            return;
        }
        const raycaster = this.aim(e);
        const hits = raycaster.intersectObjects([this.placed, this.scene.children.find((o) => o.isMesh)], true)
            .filter((h) => h.object.isMesh);
        if (!hits.length) {
            return;
        }
        const hit = hits[0];
        const normal = hit.face.normal.clone().transformDirection(hit.object.matrixWorld);
        if (normal.dot(raycaster.ray.direction) > 0) {
            normal.negate();
        }
        const at = hit.point.clone().addScaledVector(normal, 1);
        const ext = this.extentsFor({type: this.active, o: this.cur.o});
        const oldx = this.cur.x;
        const oldz = this.cur.z;
        const oldy = this.cur.y;
        this.cur.x = Math.round((at.x + this.width * S / 2 - ext[0] / 2) / S);
        this.cur.z = Math.round((at.z + this.depth * S / 2 - ext[2] / 2) / S);
        this.cur.off = 0;
        this.settle();
        if (this.cur.x !== oldx || this.cur.z !== oldz || this.cur.y !== oldy) {
            this.refresh();
        }
    }

    brickAt(e) {
        const raycaster = this.aim(e);
        const hits = raycaster.intersectObjects([this.placed], true).filter((h) => h.object.isMesh);
        for (const hit of hits) {
            let o = hit.object;
            while (o && o.userData.brick === undefined && o.parent) {
                o = o.parent;
            }
            if (o?.userData.index !== undefined) {
                return {index: o.userData.index, hit};
            }
        }
        return null;
    }

    onPointerDown(e) {
        this.setActive(this);
        if (e.target.closest && e.target.closest('button')) {
            return;
        }
        this.view.setPointerCapture(e.pointerId);
        this.pointers.set(e.pointerId, {x: e.clientX, y: e.clientY});
        if (this.pointers.size > 1) {
            if (this.drag) {
                this.drag.moved = true;
            }
            return;
        }
        this.drag = {x: e.clientX, y: e.clientY, moved: false, mode: 'orbit', button: e.button};
        if (this.readonly) {
            return;
        }
        if (e.button === 2) {
            if (this.active !== null) {
                this.drag.mode = 'context';
            }
            return;
        }
        if (e.button !== 0) {
            return;
        }
        if (this.active !== null) {
            this.drag.mode = 'ghost';
            this.targetFromEvent(e);
        } else {
            const hit = this.brickAt(e);
            if (hit) {
                this.selected = hit.index;
                this.drag.mode = 'grab';
                this.drag.index = hit.index;
                this.drag.point = hit.hit.point.clone();
                this.refresh();
            }
        }
    }

    onPointerMove(e) {
        const old = this.pointers.get(e.pointerId);
        if (!old) {
            if (e.pointerType === 'mouse' && this.active !== null) {
                this.targetFromEvent(e);
            }
            return;
        }
        const now = {x: e.clientX, y: e.clientY};
        this.pointers.set(e.pointerId, now);
        if (this.pointers.size === 2) {
            const other = [...this.pointers].find(([id]) => id !== e.pointerId)?.[1];
            if (other) {
                const before = Math.hypot(old.x - other.x, old.y - other.y);
                const after = Math.hypot(now.x - other.x, now.y - other.y);
                this.zoom(before / Math.max(1, after));
            }
            return;
        }
        if (!this.drag) {
            return;
        }
        if (!this.drag.moved) {
            if (Math.hypot(now.x - this.drag.x, now.y - this.drag.y) <= 6) {
                return;
            }
            this.drag.moved = true;
            if (this.drag.mode === 'grab') {
                if (this.startMoveIndex(this.drag.index)) {
                    this.drag.mode = 'slide';
                } else {
                    this.drag.mode = 'orbit';
                }
            }
        }
        if (this.drag.mode === 'slide' || this.drag.mode === 'ghost') {
            this.targetFromEvent(e);
        } else if (this.drag.mode === 'orbit') {
            this.theta -= (now.x - old.x) * 0.008;
            this.phi = clamp(this.phi - (now.y - old.y) * 0.008, 0.12, 1.5);
        }
    }

    onPointerUp(e) {
        this.pointers.delete(e.pointerId);
        if (this.readonly) {
            if (!this.pointers.size) {
                this.drag = null;
            }
            return;
        }
        if (this.drag?.mode === 'slide') {
            if (this.active !== null) {
                this.place();
                if (this.active !== null && this.movingRestore) {
                    this.cancel();
                }
            }
        } else if (this.drag?.mode === 'context') {
            if (this.active !== null) {
                this.rotate('Y', 1);
            }
        } else if (this.drag?.mode === 'ghost') {
            this.targetFromEvent(e);
            this.place();
        } else if (this.drag && !this.drag.moved && e.button === 0) {
            if (this.active !== null) {
                this.targetFromEvent(e);
                this.place();
            } else {
                const hit = this.brickAt(e);
                this.selected = hit ? hit.index : -1;
                this.refresh();
            }
        }
        if (!this.pointers.size) {
            this.drag = null;
        }
    }

    onPointerCancel(e) {
        this.pointers.delete(e.pointerId);
        if (this.drag?.mode === 'slide' && this.movingRestore) {
            this.cancel();
        }
        this.drag = null;
    }

    refresh() {
        this.rebuildPlaced();
        this.rebuildOverlay();
        this.updateTray();
        this.updateControls();
        this.updateField();
    }

    markTexture(correct) {
        if (!this.markTextures.has(correct)) {
            const canvas = document.createElement('canvas');
            canvas.width = 64;
            canvas.height = 64;
            const g = canvas.getContext('2d');
            g.beginPath();
            g.arc(32, 32, 28, 0, Math.PI * 2);
            g.fillStyle = correct ? '#2e7d32' : '#c62828';
            g.fill();
            g.lineWidth = 4;
            g.strokeStyle = '#ffffff';
            g.stroke();
            g.strokeStyle = '#ffffff';
            g.lineWidth = 7;
            g.lineCap = 'round';
            g.lineJoin = 'round';
            g.beginPath();
            if (correct) {
                g.moveTo(16, 33);
                g.lineTo(28, 45);
                g.lineTo(48, 20);
            } else {
                g.moveTo(20, 20);
                g.lineTo(44, 44);
                g.moveTo(44, 20);
                g.lineTo(20, 44);
            }
            g.stroke();
            const texture = new THREE.CanvasTexture(canvas);
            texture.encoding = THREE.sRGBEncoding;
            this.markTextures.set(correct, texture);
        }
        return this.markTextures.get(correct);
    }

    rebuildPlaced() {
        this.placed.clear();
        const marks = this.readonly && Array.isArray(this.config.marks) ? this.config.marks : null;
        const markSize = Math.max(24, Math.max(this.width, this.depth) * S * 0.045);
        this.bricks.forEach((brick, index) => {
            const model = this.createModel(brick, 'normal');
            model.userData.index = index;
            model.traverse((o) => {
                o.userData.index = index;
            });
            const box = new THREE.Box3().setFromObject(model);
            if (marks && marks[index] !== null && marks[index] !== undefined) {
                const sprite = new THREE.Sprite(new THREE.SpriteMaterial({
                    map: this.markTexture(!!marks[index]),
                    depthTest: false,
                    depthWrite: false,
                    transparent: true,
                }));
                box.getCenter(sprite.position);
                sprite.scale.set(markSize, markSize, 1);
                sprite.renderOrder = 10;
                this.placed.add(sprite);
            }
            this.placed.add(model);
            if (index === this.selected && !box.isEmpty()) {
                this.placed.add(new THREE.Box3Helper(box, 0xff9800));
            }
        });
    }

    rebuildOverlay() {
        this.overlay.clear();
        if (this.config.hint) {
            const hintModel = this.createModel(this.config.hint, 'hint');
            this.overlay.add(hintModel);
        }
        if (this.active !== null) {
            this.settle();
            const brick = this.previewBrick();
            const ok = this.softValid(brick);
            const ghost = this.createModel(brick, 'ghost');
            if (!ok) {
                ghost.traverse((o) => {
                    if (o.isMesh) {
                        o.material = material('#d50000', true);
                    }
                });
            }
            this.overlay.add(ghost);
            const box = new THREE.Box3().setFromObject(ghost);
            if (!box.isEmpty()) {
                const helper = new THREE.Box3Helper(box, ok ? 0x00c853 : 0xd50000);
                this.overlay.add(helper);
            }
        }
        this.overlay.visible = true;
    }

    updateTray() {
        if (!this.tray) {
            return;
        }
        this.tray.querySelectorAll('.brickbuild3d-tray-brick').forEach((button) => {
            const typeno = Number(button.dataset.typeno);
            const type = this.typeFor(typeno);
            if (!type) {
                return;
            }
            const left = this.remaining(type);
            const count = button.querySelector('.brickbuild3d-tray-count');
            if (count) {
                count.textContent = left === Infinity ? '\u221E' : String(left);
            }
            const none = left < 1;
            button.classList.toggle('brickbuild3d-noneleft', none);
            button.disabled = none;
            button.classList.toggle('active', this.active === typeno);
            button.setAttribute('aria-pressed', this.active === typeno ? 'true' : 'false');
            button.setAttribute('aria-label', `${type.label} (${left === Infinity ? 'unlimited' : left + ' left'})`);
        });
    }

    updateField() {
        if (!this.field || this.readonly) {
            return;
        }
        const value = formatModel(this.bricks);
        if (this.field.value !== value) {
            this.field.value = value;
            this.field.dispatchEvent(new Event('change', {bubbles: true}));
        }
    }

    captureImage(width = 960, height = 720) {
        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;
        let renderer;
        try {
            renderer = new THREE.WebGLRenderer({
                canvas,
                antialias: true,
                preserveDrawingBuffer: true,
            });
        } catch {
            return '';
        }
        const oldOverlay = this.overlay.visible;
        const oldGuide = this.guideGroup.visible;
        const oldGrid = this.grid ? this.grid.visible : false;
        this.overlay.visible = false;
        this.guideGroup.visible = false;
        if (this.grid) {
            this.grid.visible = false;
        }
        const cam = this.camera.clone();
        cam.aspect = width / height;
        cam.updateProjectionMatrix();
        const cy = Math.min(this.maxheight * P * 0.3, 40);
        cam.position.set(
            Math.sin(this.phi) * Math.sin(this.theta),
            Math.cos(this.phi),
            Math.sin(this.phi) * Math.cos(this.theta)
        ).multiplyScalar(this.dist).add(new THREE.Vector3(0, cy, 0));
        cam.lookAt(0, cy, 0);
        renderer.outputEncoding = THREE.sRGBEncoding;
        renderer.setPixelRatio(1);
        renderer.setSize(width, height, false);
        renderer.render(this.scene, cam);
        let url = '';
        try {
            url = canvas.toDataURL('image/png');
        } catch {
            url = '';
        }
        if (renderer.forceContextLoss) {
            renderer.forceContextLoss();
        }
        renderer.dispose();
        this.overlay.visible = oldOverlay;
        this.guideGroup.visible = oldGuide;
        if (this.grid) {
            this.grid.visible = oldGrid;
        }
        return url;
    }

    destroy() {
        this.destroyed = true;
        cancelAnimationFrame(this.raf);
        this.abort.abort();
        if (this.root.contains(this.view)) {
            // The canvas may still be in the root; keep it for form previews that reuse it.
        }
        if (this.renderer.forceContextLoss) {
            this.renderer.forceContextLoss();
        }
        this.renderer.dispose();
        this.scene.traverse((o) => {
            if (o.geometry) {
                o.geometry.dispose();
            }
        });
        this.materials.forEach((mat) => mat.dispose());
        this.markTextures.forEach((tex) => tex.dispose());
        if (Builder3d.current === this) {
            Builder3d.current = null;
        }
    }
}

Builder3d.current = null;

/**
 * Attach a 3D builder to a root element.
 *
 * @param {HTMLElement} root
 * @param {HTMLInputElement|HTMLTextAreaElement} field
 * @param {Object} config
 * @returns {Promise<Builder3d|null>}
 */
export const attach = async(root, field, config) => {
    const existing = ROOTS.get(root);
    if (existing) {
        existing.destroy();
        ROOTS.delete(root);
    }
    const rawtypes = config.types || [];
    const geometries = new Map();
    const types = [];
    for (const raw of rawtypes) {
        try {
            const geometry = await loadGeometry(raw);
            const typeno = Number(raw.typeno);
            const type = {
                ...raw,
                typeno,
                colour: String(raw.colour),
                colorhex: raw.colorhex || '#999999',
                quantity: Number(raw.quantity) || 0,
                width: Number(raw.width) || geometry.w,
                depth: Number(raw.depth) || geometry.d,
                height: Number(raw.height) || geometry.h,
                period: Number(raw.period) || geometry.period || 4,
                geometry,
            };
            types.push(type);
            geometries.set(typeno, geometry);
        } catch {
            // Part geometry could not be loaded; skip the type if it has no geometry.
        }
    }
    if (!root.querySelector('[data-region="view"]')) {
        return null;
    }
    const builder = new Builder3d(root, field, config, types, geometries);
    ROOTS.set(root, builder);
    return builder;
};

/**
 * Initialise the 3D builder for a question root.
 *
 * @param {string} id
 */
export const init = (id) => {
    const root = document.getElementById(id);
    if (!root) {
        return;
    }
    const field = root.querySelector('[data-region="model"]');
    let config = {};
    try {
        config = JSON.parse(root.dataset.config || '{}');
    } catch {
        return;
    }
    Builder3d.current = null;
    attach(root, field, config).catch(() => {
        // Leave the page usable even if WebGL or geometry fails.
    });
};

/**
 * Initialise a read-only 3D viewer, used for the question picture.
 *
 * @param {string} id
 */
export const initViewer = (id) => {
    const root = document.getElementById(id);
    if (!root) {
        return;
    }
    let config = {};
    try {
        config = JSON.parse(root.dataset.config || '{}');
    } catch {
        return;
    }
    config.readonly = true;
    const showFallback = () => root.classList.add('brickbuild3d-fallback');
    attach(root, null, config).then((builder) => {
        if (builder) {
            const fallback = root.querySelector('[data-region="fallback"]');
            if (fallback) {
                fallback.remove();
            }
        } else {
            showFallback();
        }
    }).catch(() => {
        showFallback();
    });
};
