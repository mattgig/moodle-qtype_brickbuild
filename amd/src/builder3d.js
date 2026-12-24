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

const compare = (a, b) => (a.y - b.y) || (a.x - b.x) || (a.z - b.z) || (a.type - b.type) || (a.r - b.r);

const parseModel = (value) => (value || '').split(';')
    .map((part) => part.trim().match(/^(\d{1,3}):(\d{1,3}),(\d{1,3}),(\d{1,3}),([0-3])$/))
    .filter((m) => m)
    .map((m) => ({
        type: Number(m[1]),
        x: Number(m[2]),
        y: Number(m[3]),
        z: Number(m[4]),
        r: Number(m[5]),
    }))
    .sort(compare);

const formatModel = (bricks) => [...bricks].sort(compare)
    .map((b) => `${b.type}:${b.x},${b.y},${b.z},${b.r}`).join(';');

const clamp = (v, min, max) => Math.max(min, Math.min(max, v));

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
        this.width = Number(config.platewidth) || 8;
        this.depth = Number(config.platedepth) || 8;
        this.maxheight = Number(config.maxheight) || 24;
        this.showgrid = !!config.showgrid;
        this.types = new Map(types.map((t) => [Number(t.typeno), t]));
        this.geometries = geometries;
        this.geometry = new Map();
        this.materials = new Map();
        this.bricks = parseModel(field ? field.value : '');
        this.locked = new Set(config.locked || []);
        this.active = null;
        this.selected = -1;
        this.cur = {x: 0, y: 0, z: 0, r: 0, off: 0};
        this.undoStack = [];
        this.redoStack = [];
        this.controlButtons = {};
        this.counts = {};
        this.destroyed = false;
        this.abort = new AbortController();
        this.pointers = new Map();
        this.drag = null;
        this.carry = null;
        this.highlighted = -1;
        this.view = root.querySelector('[data-region="view"]');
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

        this.initScene();
        this.buildControls();
        this.buildTray();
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
            this.scene.add(new THREE.LineSegments(
                gridgeo,
                new THREE.LineBasicMaterial({color: 0x455a64, transparent: true, opacity: 0.55})
            ));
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

    dims(brick, type = null) {
        const t = type || this.typeFor(brick.type);
        if (!t) {
            return [1, 1];
        }
        return (brick.r % 2 === 1) ? [t.depth, t.width] : [t.width, t.depth];
    }

    height(brick) {
        const t = this.typeFor(brick.type);
        return t ? t.height : 1;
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
        const [w, d] = this.dims(brick, type);
        group.position.set((brick.x + w / 2 - this.width / 2) * S, brick.y * P, (brick.z + d / 2 - this.depth / 2) * S);
        group.rotation.y = brick.r * Math.PI / 2;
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
        add('rotatel', '\u27F2', 'Rotate left (Q)', () => this.rotate(-1));
        add('rotater', '\u27F3', 'Rotate right (R)', () => this.rotate(1));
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
        ['rotatel', 'rotater', 'lift', 'lower'].forEach((k) => {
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
        if (Builder3d.current !== this || !this.root.isConnected) {
            return;
        }
        if (e.target && ['INPUT', 'TEXTAREA', 'SELECT'].includes(e.target.tagName)) {
            return;
        }
        const k = e.key.toLowerCase();
        const step = e.shiftKey ? 4 : 1;
        const actions = {
            r: () => this.rotate(1),
            e: () => this.rotate(1),
            q: () => this.rotate(-1),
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

    sharesColumn(a, b) {
        const [aw, ad] = this.dims(a);
        const [bw, bd] = this.dims(b);
        return a.x < b.x + bw && b.x < a.x + aw && a.z < b.z + bd && b.z < a.z + ad;
    }

    collides(brick, list) {
        const [w, d] = this.dims(brick);
        const h = this.height(brick);
        if (brick.x < 0 || brick.z < 0 || brick.y < 0 || brick.x + w > this.width
                || brick.z + d > this.depth || brick.y + h > this.maxheight) {
            return true;
        }
        return list.some((other) => {
            if (other === brick) {
                return false;
            }
            return this.sharesColumn(brick, other)
                && brick.y < other.y + this.height(other)
                && other.y < brick.y + h;
        });
    }

    studsMeet(low, high) {
        const lowType = this.typeFor(low.type);
        const highType = this.typeFor(high.type);
        if (!lowType || !highType || low.y + lowType.height !== high.y) {
            return false;
        }
        const [w, d] = this.dims(low, lowType);
        const [hw, hd] = this.dims(high, highType);
        const studs = lowType.studs || [];
        return studs.some((stud) => {
            let sx = stud[0];
            let sz = stud[1];
            for (let i = 0; i < low.r; i++) {
                [sx, sz] = [sz, -sx];
            }
            const x = Math.floor(low.x + w / 2 + sx / S);
            const z = Math.floor(low.z + d / 2 + sz / S);
            return x >= high.x && x < high.x + hw && z >= high.z && z < high.z + hd;
        });
    }

    supported(brick, others) {
        if (!this.config.gravity) {
            return true;
        }
        if (brick.y === 0) {
            return true;
        }
        return others.some((other) => other !== brick && this.studsMeet(other, brick));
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
                        if (supported.has(j) && this.studsMeet(list[j], brick)) {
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
            const [w, d] = this.dims({type: Number(typeno), r: 0});
            this.cur = {
                x: Math.floor((this.width - w) / 2),
                z: Math.floor((this.depth - d) / 2),
                y: 0,
                r: 0,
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
        const [w, d] = this.dims({type: this.active, r: this.cur.r});
        this.cur.x = clamp(this.cur.x, 0, Math.max(0, this.width - w));
        this.cur.z = clamp(this.cur.z, 0, Math.max(0, this.depth - d));
        const probe = {type: this.active, x: this.cur.x, y: 0, z: this.cur.z, r: this.cur.r};
        const top = Math.max(0, ...this.bricks.filter((o) => this.sharesColumn(probe, o))
            .map((o) => o.y + this.height(o)));
        this.cur.y = clamp(Math.max(0, top + this.cur.off), 0, Math.max(0, this.maxheight - type.height));
    }

    previewBrick() {
        const period = Math.max(1, this.typeFor(this.active)?.period || 4);
        return {
            type: this.active,
            x: this.cur.x,
            y: this.cur.y,
            z: this.cur.z,
            r: this.cur.r % period,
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
        return this.locked.has(`${brick.type}:${brick.x},${brick.y},${brick.z},${brick.r}`);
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
        this.cur = {x: brick.x, y: brick.y, z: brick.z, r: brick.r, off: 0};
        return true;
    }

    rotate(n) {
        if (!this.ensureActiveFromSelection()) {
            return;
        }
        const old = this.dims({type: this.active, r: this.cur.r});
        this.cur.r = (this.cur.r + n + 4) % 4;
        const now = this.dims({type: this.active, r: this.cur.r});
        this.cur.x += Math.trunc((old[0] - now[0]) / 2);
        this.cur.z += Math.trunc((old[1] - now[1]) / 2);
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
        this.cur = {x: brick.x, y: 0, z: brick.z, r: brick.r, off: 0};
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
        const [w, d] = this.dims({type: this.active, r: this.cur.r});
        const oldx = this.cur.x;
        const oldz = this.cur.z;
        const oldy = this.cur.y;
        this.cur.x = Math.round(at.x / S + this.width / 2 - w / 2);
        this.cur.z = Math.round(at.z / S + this.depth / 2 - d / 2);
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
        if (this.drag?.mode === 'slide') {
            if (this.active !== null) {
                this.place();
                if (this.active !== null && this.movingRestore) {
                    this.cancel();
                }
            }
        } else if (this.drag?.mode === 'context') {
            if (this.active !== null) {
                this.rotate(1);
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

    rebuildPlaced() {
        this.placed.clear();
        this.bricks.forEach((brick, index) => {
            const model = this.createModel(brick, 'normal');
            model.userData.index = index;
            model.traverse((o) => {
                o.userData.index = index;
            });
            this.placed.add(model);
            if (index === this.selected) {
                const box = new THREE.Box3().setFromObject(model);
                if (!box.isEmpty()) {
                    this.placed.add(new THREE.Box3Helper(box, 0xff9800));
                }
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
        if (!this.field) {
            return;
        }
        const value = formatModel(this.bricks);
        if (this.field.value !== value) {
            this.field.value = value;
            this.field.dispatchEvent(new Event('change', {bubbles: true}));
        }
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
                studs: raw.studs || geometry.studs || [],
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
