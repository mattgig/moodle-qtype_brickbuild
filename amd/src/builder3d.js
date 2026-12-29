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
const RIM_MARGIN = 10;
const RIM_INSET = 2;
const PAN_STEP = 48;
const MAX_STEPS = 12;

const compare = (a, b) => (a.y - b.y) || (a.x - b.x) || (a.z - b.z)
    || (a.type - b.type) || ((a.o ?? 0) - (b.o ?? 0))
    || ((a.dx ?? 0) - (b.dx ?? 0)) || ((a.dy ?? 0) - (b.dy ?? 0)) || ((a.dz ?? 0) - (b.dz ?? 0))
    || ((a.a ?? 0) - (b.a ?? 0)) || ((a.step ?? 0) - (b.step ?? 0)) || ((a.ord ?? 0) - (b.ord ?? 0));

const MODEL_PART_PATTERN = new RegExp(
    '^(\\d{1,3}):(\\d{1,3}),(\\d{1,3}),(\\d{1,3}),(\\d{1,2})'
    + '(?:,(-?\\d{1,4}),(-?\\d{1,4}),(-?\\d{1,4})'
    + '(?:,(\\d{1,4})(?:,(-?\\d{1,5})(?:,(\\d{1,4})(?:,(\\d{1,4}))?)?)?)?)?$'
);
const parseModel = (value) => (value || '').split(';')
    .map((part) => part.trim().match(MODEL_PART_PATTERN))
    .filter((m) => m && Number(m[5]) < 24)
    .map((m) => ({
        type: Number(m[1]),
        x: Number(m[2]),
        y: Number(m[3]),
        z: Number(m[4]),
        o: Number(m[5]),
        dx: Number(m[6] || 0),
        dy: Number(m[7] || 0),
        dz: Number(m[8] || 0),
        g: Number(m[9] || 0),
        a: ((Number(m[10] || 0) % 36000) + 36000) % 36000,
        step: Number(m[11] || 0),
        ord: Number(m[12] || 0),
    }))
    .sort(compare);

const formatModel = (bricks) => [...bricks].sort(compare)
    .map((b) => {
        let text = `${b.type}:${b.x},${b.y},${b.z},${b.o ?? 0}`;
        const a = ((Number(b.a) || 0) % 36000 + 36000) % 36000;
        const step = Number(b.step) || 0;
        const ord = Number(b.ord) || 0;
        if (b.dx || b.dy || b.dz || b.g || a || step || ord) {
            text += `,${b.dx || 0},${b.dy || 0},${b.dz || 0}`;
            if (b.g || a || step || ord) {
                text += `,${b.g || 0}`;
                if (a || step || ord) {
                    text += `,${a}`;
                    if (step || ord) {
                        text += `,${step},${ord}`;
                    }
                }
            }
        }
        return text;
    }).join(';');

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

const orientationOrderCache = new Map();
const orientationOrder = (start) => {
    if (orientationOrderCache.has(start)) {
        return orientationOrderCache.get(start);
    }
    const dist = new Map([[start, 0]]);
    const queue = [start];
    while (queue.length) {
        const o = queue.shift();
        const d = dist.get(o);
        for (const axis of ['X', 'Y', 'Z']) {
            for (const dir of [-1, 1]) {
                const next = rotateOrientation(o, axis, dir);
                if (!dist.has(next)) {
                    dist.set(next, d + 1);
                    queue.push(next);
                }
            }
        }
    }
    const order = [...dist.entries()].sort((a, b) => a[1] - b[1] || a[0] - b[0]);
    orientationOrderCache.set(start, order);
    return order;
};

const unitVector = (v) => {
    const len = Math.hypot(v[0], v[1], v[2]);
    return len > 0.0001 ? [v[0] / len, v[1] / len, v[2] / len] : [0, 0, 0];
};

const normaliseOrientation = (o, type) => {
    let v = ((Number(o) || 0) % 24 + 24) % 24;
    if (v < 4 && !(type && type.connectors && type.connectors.length)) {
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

const isCenteredType = (type) => !!(type && type.connectors && type.connectors.length);

const placementTransform = (brick, type) => {
    const o = brick.o ?? 0;
    let m = orientationMatrix(o);
    const ext = brickExtents({...brick, o}, type);
    const min = rotatedMin(type.width * S, type.depth * S, type.height * P, o);
    const centered = isCenteredType(type);
    const snap = (size) => (centered ? Math.floor(size / (2 * S)) * S : 0);
    const x0 = brick.x * S - snap(ext[0]) + (brick.dx || 0);
    const z0 = brick.z * S - snap(ext[2]) + (brick.dz || 0);
    const y0 = brick.y * P + (brick.dy || 0);
    let t = [x0 - min[0], y0 - min[1], z0 - min[2]];
    const spin = ((Number(brick.a) || 0) % 36000 + 36000) % 36000;
    if (spin) {
        let pivot = [0, type.height * P / 2, 0];
        for (const port of (type.connectors || [])) {
            if (port.kind === 'gear') {
                pivot = port.point;
                break;
            }
        }
        const rad = spin / 100 * Math.PI / 180;
        const c = Math.cos(rad);
        const s = Math.sin(rad);
        const rz = [c, -s, 0, s, c, 0, 0, 0, 1];
        const nm = matrixMul(m, rz);
        const mp = [
            m[0] * pivot[0] + m[1] * pivot[1] + m[2] * pivot[2],
            m[3] * pivot[0] + m[4] * pivot[1] + m[5] * pivot[2],
            m[6] * pivot[0] + m[7] * pivot[1] + m[8] * pivot[2],
        ];
        const mnp = [
            nm[0] * pivot[0] + nm[1] * pivot[1] + nm[2] * pivot[2],
            nm[3] * pivot[0] + nm[4] * pivot[1] + nm[5] * pivot[2],
            nm[6] * pivot[0] + nm[7] * pivot[1] + nm[8] * pivot[2],
        ];
        t = [t[0] + mp[0] - mnp[0], t[1] + mp[1] - mnp[1], t[2] + mp[2] - mnp[2]];
        m = nm;
    }
    return {m, t, ext, centered};
};

const brickAabb = (brick, type) => {
    const ext = brickExtents(brick, type);
    const centered = isCenteredType(type);
    const snap = (size) => (centered ? Math.floor(size / (2 * S)) * S : 0);
    const x0 = brick.x * S - snap(ext[0]) + (brick.dx || 0);
    const y0 = brick.y * P + (brick.dy || 0);
    const z0 = brick.z * S - snap(ext[2]) + (brick.dz || 0);
    return [x0, x0 + ext[0], y0, y0 + ext[1], z0, z0 + ext[2]];
};

const xzOverlap = (a, b) => a[0] < b[1] - 0.001 && b[0] < a[1] - 0.001
    && a[4] < b[5] - 0.001 && b[4] < a[5] - 0.001;

const CONNECTOR_TOLERANCE = 6;
const CONNECTOR_AXIAL_TOLERANCE = 12;
const CONNECTOR_SNAP_RADIUS = 64;
const CONNECTOR_SNAP_VERTICAL = 160;
const GEAR_MESH_TOLERANCE = 3;
const GEAR_AXIAL_TOLERANCE = 12;
const GEAR_PHASE_TOLERANCE = 0.12;

const connectorWorldPorts = (brick, type) => {
    const ports = type.connectors || [];
    if (!ports.length) {
        return [];
    }
    const {m, t} = placementTransform(brick, type);
    return ports.map((port) => ({
        kind: port.kind,
        role: port.role,
        half: Number(port.half) || 0,
        teeth: Number(port.teeth) || 0,
        radius: Number(port.radius) || 0,
        point: [
            m[0] * port.point[0] + m[1] * port.point[1] + m[2] * port.point[2] + t[0],
            m[3] * port.point[0] + m[4] * port.point[1] + m[5] * port.point[2] + t[1],
            m[6] * port.point[0] + m[7] * port.point[1] + m[8] * port.point[2] + t[2],
        ],
        axis: [
            m[0] * port.axis[0] + m[1] * port.axis[1] + m[2] * port.axis[2],
            m[3] * port.axis[0] + m[4] * port.axis[1] + m[5] * port.axis[2],
            m[6] * port.axis[0] + m[7] * port.axis[1] + m[8] * port.axis[2],
        ],
    }));
};

const connectorPortsMatch = (male, female) => {
    if (male.kind !== female.kind || male.role === female.role) {
        return false;
    }
    const alen = Math.hypot(male.axis[0], male.axis[1], male.axis[2]);
    const flen = Math.hypot(female.axis[0], female.axis[1], female.axis[2]);
    if (alen < 0.0001 || flen < 0.0001) {
        return false;
    }
    const axis = male.axis.map((v) => v / alen);
    const dot = Math.abs(
        (axis[0] * female.axis[0] + axis[1] * female.axis[1] + axis[2] * female.axis[2]) / flen
    );
    if (dot < 0.98) {
        return false;
    }
    const delta = [
        female.point[0] - male.point[0],
        female.point[1] - male.point[1],
        female.point[2] - male.point[2],
    ];
    const along = delta[0] * axis[0] + delta[1] * axis[1] + delta[2] * axis[2];
    const perp = [
        delta[0] - axis[0] * along,
        delta[1] - axis[1] * along,
        delta[2] - axis[2] * along,
    ];
    const dist = Math.hypot(perp[0], perp[1], perp[2]);
    if (dist > CONNECTOR_TOLERANCE) {
        return false;
    }
    if (male.half > 0) {
        return Math.abs(along) <= male.half + CONNECTOR_TOLERANCE;
    }
    return Math.abs(along) <= CONNECTOR_AXIAL_TOLERANCE;
};

const connectorSupportsOverlap = (a, ta, b, tb) => {
    const pa = connectorWorldPorts(a, ta);
    const pb = connectorWorldPorts(b, tb);
    if (!pa.length || !pb.length) {
        return false;
    }
    for (const x of pa) {
        if (x.kind === 'gear') {
            continue;
        }
        for (const y of pb) {
            if (y.kind === 'gear') {
                continue;
            }
            if (x.role === 'male' && connectorPortsMatch(x, y)) {
                return true;
            }
            if (y.role === 'male' && connectorPortsMatch(y, x)) {
                return true;
            }
        }
    }
    return false;
};

const gearPhaseError = (m, delta, teeth, target) => {
    const ux = [m[0], m[3], m[6]];
    const uy = [m[1], m[4], m[7]];
    const lx = delta[0] * ux[0] + delta[1] * ux[1] + delta[2] * ux[2];
    const ly = delta[0] * uy[0] + delta[1] * uy[1] + delta[2] * uy[2];
    const turns = Math.atan2(ly, lx) / (2 * Math.PI) * teeth;
    const frac = turns - Math.floor(turns);
    const err = Math.abs(frac - target);
    return Math.min(err, 1 - err);
};

const gearsMesh = (a, ta, b, tb) => {
    const pa = connectorWorldPorts(a, ta).filter((p) => p.kind === 'gear');
    const pb = connectorWorldPorts(b, tb).filter((p) => p.kind === 'gear');
    if (!pa.length || !pb.length) {
        return false;
    }
    const ma = placementTransform(a, ta).m;
    const mb = placementTransform(b, tb).m;
    for (const x of pa) {
        for (const y of pb) {
            const alen = Math.hypot(x.axis[0], x.axis[1], x.axis[2]);
            const blen = Math.hypot(y.axis[0], y.axis[1], y.axis[2]);
            if (alen < 0.0001 || blen < 0.0001) {
                continue;
            }
            const dot = Math.abs(
                (x.axis[0] * y.axis[0] + x.axis[1] * y.axis[1] + x.axis[2] * y.axis[2]) / (alen * blen)
            );
            if (dot < 0.98) {
                continue;
            }
            const axis = x.axis.map((v) => v / alen);
            const delta = [
                y.point[0] - x.point[0],
                y.point[1] - x.point[1],
                y.point[2] - x.point[2],
            ];
            const axial = delta[0] * axis[0] + delta[1] * axis[1] + delta[2] * axis[2];
            if (Math.abs(axial) > GEAR_AXIAL_TOLERANCE) {
                continue;
            }
            const planar = delta.map((v, i) => v - axis[i] * axial);
            const dist = Math.hypot(planar[0], planar[1], planar[2]);
            const ideal = x.radius + y.radius;
            if (Math.abs(dist - ideal) > GEAR_MESH_TOLERANCE) {
                continue;
            }
            const erria = gearPhaseError(ma, delta, x.teeth, 0);
            const errib = gearPhaseError(mb, delta.map((v) => -v), y.teeth, 0.5);
            if (erria <= GEAR_PHASE_TOLERANCE && errib <= GEAR_PHASE_TOLERANCE) {
                return true;
            }
        }
    }
    return false;
};

const coaxialClearance = (pa, pb) => {
    for (const x of pa) {
        for (const y of pb) {
            const isTyre = (x.kind === 'tyre' && x.role === 'female')
                || (y.kind === 'tyre' && y.role === 'female');
            if (!isTyre) {
                continue;
            }
            const alen = Math.hypot(x.axis[0], x.axis[1], x.axis[2]);
            const blen = Math.hypot(y.axis[0], y.axis[1], y.axis[2]);
            if (alen < 0.0001 || blen < 0.0001) {
                continue;
            }
            const axis = x.axis.map((v) => v / alen);
            const dot = Math.abs(
                (axis[0] * y.axis[0] + axis[1] * y.axis[1] + axis[2] * y.axis[2]) / blen
            );
            if (dot < 0.98) {
                continue;
            }
            const delta = [
                y.point[0] - x.point[0],
                y.point[1] - x.point[1],
                y.point[2] - x.point[2],
            ];
            const along = delta[0] * axis[0] + delta[1] * axis[1] + delta[2] * axis[2];
            const perp = delta.map((v, i) => v - axis[i] * along);
            const dist = Math.hypot(perp[0], perp[1], perp[2]);
            const limit = Math.max(120, CONNECTOR_AXIAL_TOLERANCE, Math.max(x.half, y.half) + CONNECTOR_TOLERANCE);
            if (dist <= CONNECTOR_TOLERANCE && Math.abs(along) <= limit) {
                return true;
            }
        }
    }
    return false;
};

const connectorsOverlap = (a, ta, b, tb) => {
    if (connectorSupportsOverlap(a, ta, b, tb)) {
        return true;
    }
    const pa = connectorWorldPorts(a, ta);
    const pb = connectorWorldPorts(b, tb);
    if (coaxialClearance(pa, pb)) {
        return true;
    }
    return gearsMesh(a, ta, b, tb);
};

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

let thumbState = null;

/**
 * Render a part geometry to a small transparent PNG data URL using WebGL.
 *
 * @param {Object} geometry part geometry array
 * @param {string} hex colour hex
 * @param {number} width
 * @param {number} height
 * @returns {string} PNG data URL, or empty string on failure
 */
export const renderThumbnail = (geometry, hex, width = 160, height = 120) => {
    try {
        if (!thumbState) {
            const canvas = document.createElement('canvas');
            const renderer = new THREE.WebGLRenderer({
                canvas,
                antialias: true,
                alpha: true,
                preserveDrawingBuffer: true,
            });
            renderer.outputEncoding = THREE.sRGBEncoding;
            const scene = new THREE.Scene();
            scene.background = null;
            addLights(scene);
            const camera = new THREE.OrthographicCamera(-1, 1, 1, -1, 1, 2000);
            thumbState = {canvas, renderer, scene, camera, object: null};
        }
        const state = thumbState;
        if (state.object) {
            state.scene.remove(state.object);
            state.object.traverse((o) => {
                if (o.geometry) {
                    o.geometry.dispose();
                }
                if (o.material) {
                    o.material.dispose();
                }
            });
            state.object = null;
        }
        const make = (array) => {
            const g = new THREE.BufferGeometry();
            g.setAttribute('position', new THREE.Float32BufferAttribute(array || [], 3));
            if (array && array.length) {
                g.computeVertexNormals();
            }
            return g;
        };
        const group = new THREE.Group();
        group.add(
            new THREE.Mesh(make(geometry.tris), material(hex)),
            new THREE.LineSegments(make(geometry.lines), new THREE.LineBasicMaterial({color: 0x222222}))
        );
        const centre = new THREE.Vector3(0, (Number(geometry.h) || 1) * P / 2, 0);
        const radius = Math.sqrt(
            Math.pow((Number(geometry.w) || 1) * S / 2, 2)
                + Math.pow((Number(geometry.h) || 1) * P / 2, 2)
                + Math.pow((Number(geometry.d) || 1) * S / 2, 2)
        ) * 1.08;
        const half = Math.max(radius, 12);
        const aspect = width / height;
        state.camera.left = -half * aspect;
        state.camera.right = half * aspect;
        state.camera.top = half;
        state.camera.bottom = -half;
        state.camera.updateProjectionMatrix();
        state.camera.position.set(1, 0.9, 1.3).normalize().multiplyScalar(600).add(centre);
        state.camera.lookAt(centre);
        state.scene.add(group);
        state.object = group;
        state.renderer.setSize(width, height, false);
        state.renderer.render(state.scene, state.camera);
        return state.canvas.toDataURL('image/png');
    } catch {
        return '';
    }
};

class Builder3d {
    constructor(root, field, config, types, geometries) {
        this.root = root;
        this.field = field;
        this.config = config;
        this.readonly = !!config.readonly;
        this.designmode = !!config.designmode;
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
        this.selection = new Set();
        this.selectionShift = null;
        this.orientationLocked = false;
        this.pan = {x: 0, y: 0, z: 0};
        this.cur = {x: 0, y: 0, z: 0, o: 0, dx: 0, dy: 0, dz: 0, g: 0, a: 0, step: 0, ord: 0, off: 0};
        this.previewLimit = null;
        this.stepsMarks = [];
        this.stepsReady = false;
        this.stepsPanel = null;
        this.stepsPreviewLabel = null;
        this.stepsMarkButton = null;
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
        const view = config.view;
        if (view && typeof view === 'object') {
            if (Number.isFinite(Number(view.theta))) {
                this.theta = Number(view.theta);
            }
            if (Number.isFinite(Number(view.phi))) {
                this.phi = clamp(Number(view.phi), 0.12, 1.5);
            }
            if (Number.isFinite(Number(view.dist))) {
                this.dist = clamp(Number(view.dist), 80, 2500);
            }
            if (view.pan && Number.isFinite(Number(view.pan.x)) && Number.isFinite(Number(view.pan.y))
                    && Number.isFinite(Number(view.pan.z))) {
                this.pan = {x: Number(view.pan.x), y: Number(view.pan.y), z: Number(view.pan.z)};
            }
        }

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
            this.setupAccessibility();
            if (this.designmode) {
                this.initSteps();
            }
        }
        this.bindEvents();
        this.setupResizeObserver();
        this.refresh();
        if (!Builder3d.current) {
            Builder3d.current = this;
        }
        this.requestRender();
    }

    setupResizeObserver() {
        const onResize = () => {
            if (this.destroyed) {
                return;
            }
            this.fit();
            this.requestRender();
        };
        if (typeof window.ResizeObserver !== 'undefined') {
            this.resizeObserver = new window.ResizeObserver(onResize);
            this.resizeObserver.observe(this.stage || this.view);
        }
        window.addEventListener('resize', onResize, {signal: this.abort.signal});
    }

    requestRender() {
        if (this.destroyed || this.renderQueued) {
            return;
        }
        this.renderQueued = true;
        this.raf = requestAnimationFrame(() => {
            this.renderQueued = false;
            if (!this.destroyed) {
                this.renderNow();
            }
        });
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
            new THREE.PlaneGeometry(this.width * S + 2 * RIM_MARGIN, this.depth * S + 2 * RIM_MARGIN),
            new THREE.MeshStandardMaterial({map: this.makeBaseplateTexture()})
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

    /**
     * Texture for the ground plane: the baseplate with its orientation marker.
     *
     * The front edge has amber dashes, the right edge blue ticks, the back edge
     * an orange band and the left edge white squares. A red corner block and a
     * white arrow mark the front left.
     *
     * @returns {THREE.CanvasTexture}
     */
    makeBaseplateTexture() {
        const m = RIM_MARGIN;
        const inset = RIM_INSET;
        const w = this.width * S;
        const d = this.depth * S;
        const k = Math.max(1, Math.min(6, Math.floor(1024 / Math.max(w + 2 * m, d + 2 * m))));
        const canvas = document.createElement('canvas');
        canvas.width = Math.round((w + 2 * m) * k);
        canvas.height = Math.round((d + 2 * m) * k);
        const g = canvas.getContext('2d');
        const px = (x) => (x + m) * k;
        const py = (z) => (z + m) * k;
        const rect = (x0, z0, x1, z1, colour) => {
            g.fillStyle = colour;
            g.fillRect(
                Math.round(px(x0)),
                Math.round(py(z0)),
                Math.max(1, Math.round((x1 - x0) * k)),
                Math.max(1, Math.round((z1 - z0) * k))
            );
        };
        rect(-m, -m, w + m, d + m, '#455a64');
        rect(0, -m + inset, w, -inset, '#ff7043');
        for (let x = 0; x < w; x += 30) {
            rect(x, d + inset, Math.min(x + 20, w), d + m - inset, '#ffc107');
        }
        for (let z = 0; z < d; z += 10) {
            rect(w + inset, z, w + m - inset, Math.min(z + 3, d), '#42a5f5');
            rect(-m + inset + 1, z + 3, -m + inset + 5, Math.min(z + 7, d), '#ffffff');
        }
        rect(-m, d, 0, d + m, '#d32f2f');
        g.fillStyle = '#ffffff';
        g.beginPath();
        g.moveTo(px(4), py(d + inset));
        g.lineTo(px(16), py(d + 5));
        g.lineTo(px(4), py(d + m - inset));
        g.closePath();
        g.fill();
        rect(0, 0, w, d, '#8fa89a');
        g.strokeStyle = '#5f7b6e';
        g.lineWidth = Math.max(1, Math.round(k * 0.5));
        g.strokeRect(Math.round(px(0)), Math.round(py(0)), Math.round(w * k), Math.round(d * k));
        const texture = new THREE.CanvasTexture(canvas);
        texture.encoding = THREE.sRGBEncoding;
        texture.needsUpdate = true;
        if (this.renderer.capabilities && this.renderer.capabilities.getMaxAnisotropy) {
            texture.anisotropy = Math.min(8, this.renderer.capabilities.getMaxAnisotropy());
        }
        return texture;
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
        const {m, t} = placementTransform(brick, type);
        group.position.set(
            t[0] - this.width * S / 2,
            t[1],
            t[2] - this.depth * S / 2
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

    setupAccessibility() {
        if (!this.root.id) {
            this.root.id = 'brickbuild3d-' + Math.random().toString(36).slice(2, 9);
        }
        let keyhelp = document.getElementById(this.root.id + '-keyhelp');
        if (!keyhelp) {
            keyhelp = document.createElement('p');
            keyhelp.id = this.root.id + '-keyhelp';
            keyhelp.className = 'visually-hidden';
            keyhelp.textContent = '3D building area. Choose a brick from the tray, move with the arrow keys, '
                + 'lift with Page Up and Page Down, rotate with Q, R, W, S, A and D, and press Enter to place. '
                + 'Tab to a brick in the model to select it, press Enter to pick it up, Delete to remove it, '
                + 'M to pick up the selection, and [ or ] to slide along an axle. Escape cancels.';
            this.root.append(keyhelp);
        }
        this.keyhelp = keyhelp;
        if (this.stage) {
            this.stage.tabIndex = 0;
            if (!this.stage.getAttribute('role')) {
                this.stage.setAttribute('role', 'application');
            }
            if (!this.stage.getAttribute('aria-label')) {
                this.stage.setAttribute('aria-label', '3D building area');
            }
            this.stage.setAttribute('aria-describedby', keyhelp.id);
            this.stage.addEventListener('focus', () => this.setActive(this), {signal: this.abort.signal});
        }
        this.a11y = document.createElement('div');
        this.a11y.className = 'brickbuild3d-a11y visually-hidden';
        this.a11y.setAttribute('role', 'group');
        this.a11y.setAttribute('aria-label', 'Bricks in your model');
        this.root.append(this.a11y);
        this.a11y.addEventListener('focusin', (e) => {
            if (this.previewLimit !== null) {
                return;
            }
            const btn = e.target.closest?.('.brickbuild3d-a11y-brick');
            if (!btn) {
                return;
            }
            const index = Number(btn.dataset.index);
            if (!Number.isInteger(index) || index < 0) {
                return;
            }
            if (!this.selection.has(index) || this.selection.size !== 1) {
                this.setActive(this);
                this.selectBrick(index, false);
                this.refresh();
            }
        }, {signal: this.abort.signal});
        this.a11y.addEventListener('click', (e) => {
            if (this.previewLimit !== null) {
                return;
            }
            const btn = e.target.closest?.('.brickbuild3d-a11y-brick');
            if (!btn) {
                return;
            }
            const index = Number(btn.dataset.index);
            if (Number.isInteger(index) && (!this.selection.has(index) || this.selection.size !== 1)) {
                this.selectBrick(index, false);
                this.refresh();
            }
        }, {signal: this.abort.signal});
        this.a11y.addEventListener('keydown', (e) => {
            if (this.previewLimit !== null) {
                return;
            }
            const btn = e.target.closest?.('.brickbuild3d-a11y-brick');
            if (!btn) {
                return;
            }
            const index = Number(btn.dataset.index);
            const buttons = [...this.a11y.querySelectorAll('.brickbuild3d-a11y-brick')];
            if (['ArrowLeft', 'ArrowUp', 'ArrowRight', 'ArrowDown', 'Home', 'End'].includes(e.key)) {
                e.preventDefault();
                e.stopPropagation();
                let next = index;
                if (e.key === 'Home') {
                    next = 0;
                } else if (e.key === 'End') {
                    next = buttons.length - 1;
                } else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') {
                    next = Math.max(0, index - 1);
                } else {
                    next = Math.min(buttons.length - 1, index + 1);
                }
                buttons[next]?.focus();
                return;
            }
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                e.stopPropagation();
                if (this.active !== null) {
                    this.place();
                    return;
                }
                if (!this.selection.has(index)) {
                    this.selectBrick(index, false);
                    this.refresh();
                }
                if (this.startMoveSelected()) {
                    this.stage?.focus({preventScroll: true});
                }
                return;
            }
            if (e.key === 'Delete' || e.key === 'Backspace') {
                e.preventDefault();
                e.stopPropagation();
                if (!this.selection.has(index)) {
                    this.selectBrick(index, false);
                    this.refresh();
                }
                this.removeSelected();
            }
        }, {signal: this.abort.signal});
    }

    describeBrick(brick) {
        const type = this.typeFor(brick.type);
        const label = (type && (type.label || type.name)) || ('Brick type ' + ((Number(brick.type) || 0) + 1));
        const col = (Number(brick.x) || 0) + 1;
        const row = (Number(brick.z) || 0) + 1;
        const height = (Number(brick.y) || 0) + 1;
        let text = `${label}, column ${col}, row ${row}, height ${height}`;
        if (Number(brick.o) || 0) {
            text += ', rotated';
        }
        if (Number(brick.a) || 0) {
            text += `, turned ${(Number(brick.a) / 100).toFixed(1)} degrees`;
        }
        return text;
    }

    updateAccessibleBricks() {
        if (!this.a11y) {
            return;
        }
        const active = document.activeElement;
        const hadFocus = !!(active && active.classList?.contains('brickbuild3d-a11y-brick')
            && this.a11y.contains(active));
        const focusIndex = hadFocus ? Number(active.dataset.index) : -1;
        const selected = this.selectionIndices();
        const tabTarget = hadFocus && Number.isInteger(focusIndex) && focusIndex >= 0 && focusIndex < this.bricks.length
            ? focusIndex : (selected.length ? selected[0] : 0);
        this.a11y.replaceChildren();
        this.bricks.forEach((brick, index) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'brickbuild3d-a11y-brick';
            btn.dataset.index = String(index);
            const desc = this.describeBrick(brick);
            const isSelected = this.selection.has(index);
            btn.setAttribute('aria-pressed', isSelected ? 'true' : 'false');
            btn.setAttribute('aria-label', `${desc}. ${isSelected ? 'Selected. ' : ''}`
                + 'Press Enter to pick up, Delete to remove.');
            btn.textContent = desc;
            btn.tabIndex = index === tabTarget ? 0 : -1;
            this.a11y.append(btn);
        });
        if (hadFocus) {
            const target = this.a11y.querySelector(`[data-index="${focusIndex}"]`) || this.a11y.firstElementChild;
            target?.focus({preventScroll: true});
        }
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
        controls.setAttribute('role', 'group');
        controls.setAttribute('aria-label', 'Builder controls');
        const add = (parent, key, label, title, fn, className = '', shortcut = '') => {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = ('brickbuild3d-ctrl ' + className).trim();
            b.title = title;
            b.setAttribute('aria-label', title);
            const span = document.createElement('span');
            span.textContent = label;
            b.append(span);
            if (shortcut) {
                const kbd = document.createElement('kbd');
                kbd.textContent = shortcut;
                b.append(kbd);
            }
            b.addEventListener('click', (e) => {
                e.preventDefault();
                this.setActive(this);
                fn();
            }, {signal: this.abort.signal});
            parent.append(b);
            this.controlButtons[key] = b;
            return b;
        };
        const menu = (title) => {
            const details = document.createElement('details');
            details.className = 'brickbuild3d-menu';
            const summary = document.createElement('summary');
            summary.textContent = title;
            details.append(summary);
            const pop = document.createElement('div');
            pop.className = 'brickbuild3d-menu-pop';
            details.append(pop);
            details.addEventListener('toggle', () => {
                if (details.open) {
                    controls.querySelectorAll('details[open]').forEach((other) => {
                        if (other !== details) {
                            other.open = false;
                        }
                    });
                }
            }, {signal: this.abort.signal});
            controls.append(details);
            return pop;
        };

        add(controls, 'place', 'Place', 'Place the brick in your hand (Enter)', () => this.place(), 'primary', 'Enter');
        add(
            controls, 'snap', 'Snap', 'Snap the two selected parts together (J). The mounted/first part stays fixed.',
            () => this.snapSelected(), '', 'J'
        );
        if (this.designmode) {
            const gravityLabel = document.createElement('label');
            gravityLabel.className = 'brickbuild3d-toggle';
            gravityLabel.title = 'Whether bricks must rest on the baseplate or on bricks below them.';
            const gravityBox = document.createElement('input');
            gravityBox.type = 'checkbox';
            gravityBox.checked = !!this.config.gravity;
            gravityBox.setAttribute('aria-label', 'Gravity');
            gravityLabel.append(gravityBox, document.createTextNode('Gravity'));
            controls.append(gravityLabel);
            this.gravityBox = gravityBox;
            gravityBox.addEventListener('change', () => {
                this.config.gravity = gravityBox.checked;
                const ownerForm = this.root.closest('form');
                const formBox = ownerForm?.querySelector('input[type="checkbox"][name="gravity"]');
                if (formBox && formBox.checked !== gravityBox.checked) {
                    formBox.checked = gravityBox.checked;
                    formBox.dispatchEvent(new Event('change', {bubbles: true}));
                }
                this.refresh();
            }, {signal: this.abort.signal});
        }

        const movePop = menu('Move');
        add(movePop, 'shiftleft', '\u2190 Left', 'Move left (Left Arrow)', () => this.nudge(-1, 0), '', '\u2190');
        add(movePop, 'shiftright', 'Right \u2192', 'Move right (Right Arrow)', () => this.nudge(1, 0), '', '\u2192');
        add(movePop, 'shiftback', '\u2191 Back', 'Move away (Up Arrow)', () => this.nudge(0, -1), '', '\u2191');
        add(movePop, 'shiftfront', 'Forward \u2193', 'Move towards viewer (Down Arrow)', () => this.nudge(0, 1), '', '\u2193');
        add(movePop, 'lift', '\u25B2 Up', 'Move up one plate (Page Up)', () => this.lift(1), '', 'PgUp');
        add(movePop, 'lower', '\u25BC Down', 'Move down one plate (Page Down)', () => this.lift(-1), '', 'PgDn');
        add(
            movePop, 'slidein', 'Slide \u2212', 'Slide along the axle or hole axis ( [ )',
            () => this.slideSelected(-1), '', '['
        );
        add(
            movePop, 'slideout', 'Slide +', 'Slide along the axle or hole axis ( ] )',
            () => this.slideSelected(1), '', ']'
        );
        const moveSep = document.createElement('div');
        moveSep.className = 'brickbuild3d-menu-sep';
        movePop.append(moveSep);
        add(
            movePop, 'move', 'Pick up selected', 'Pick up the selected brick to place it (M)',
            () => this.startMoveSelected(), '', 'M'
        );

        const rotPop = menu('Rotate');
        add(rotPop, 'rotatel', 'Y \u27F2', 'Rotate around Y axis left (Q)', () => this.rotate('Y', -1), '', 'Q');
        add(rotPop, 'rotater', 'Y \u27F3', 'Rotate around Y axis right (R)', () => this.rotate('Y', 1), '', 'R');
        add(rotPop, 'pitchl', 'X \u27F2', 'Tilt around X axis back (W)', () => this.rotate('X', -1), '', 'W');
        add(rotPop, 'pitchr', 'X \u27F3', 'Tilt around X axis forward (S)', () => this.rotate('X', 1), '', 'S');
        add(rotPop, 'rolll', 'Z \u27F2', 'Roll around Z axis left (A)', () => this.rotate('Z', -1), '', 'A');
        add(rotPop, 'rollr', 'Z \u27F3', 'Roll around Z axis right (D)', () => this.rotate('Z', 1), '', 'D');

        const editPop = menu('Edit');
        add(editPop, 'delete', 'Delete selected', 'Delete the selected brick(s) (Delete)', () => this.removeSelected(), '', 'Del');
        add(editPop, 'group', 'Group', 'Group selected bricks (G)', () => this.groupSelected(), '', 'G');
        add(editPop, 'ungroup', 'Ungroup', 'Ungroup selected bricks (U)', () => this.ungroupSelected(), '', 'U');
        const editSep = document.createElement('div');
        editSep.className = 'brickbuild3d-menu-sep';
        editPop.append(editSep);
        add(editPop, 'clear', 'Clear all', 'Remove all bricks', () => this.clearAll());

        if (this.designmode) {
            const viewPop = menu('View');
            add(
                viewPop, 'viewup', '\u2191 Up', 'Shift the view up (Alt+Up Arrow)',
                () => this.shiftView(0, -PAN_STEP), '', 'Alt+\u2191'
            );
            add(
                viewPop, 'viewdown', '\u2193 Down', 'Shift the view down (Alt+Down Arrow)',
                () => this.shiftView(0, PAN_STEP), '', 'Alt+\u2193'
            );
            add(
                viewPop, 'viewleft', '\u2190 Left', 'Shift the view left (Alt+Left Arrow)',
                () => this.shiftView(-PAN_STEP, 0), '', 'Alt+\u2190'
            );
            add(
                viewPop, 'viewright', '\u2192 Right', 'Shift the view right (Alt+Right Arrow)',
                () => this.shiftView(PAN_STEP, 0), '', 'Alt+\u2192'
            );
            add(viewPop, 'viewreset', 'Reset view', 'Centre the view on the baseplate again', () => this.resetView());
        }

        add(controls, 'undo', 'Undo', 'Undo (Ctrl+Z)', () => this.undo(), '', 'Ctrl+Z');
        add(controls, 'redo', 'Redo', 'Redo (Ctrl+Y)', () => this.redo(), '', 'Ctrl+Y');

        window.addEventListener('pointerdown', (e) => {
            if (!controls.contains(e.target)) {
                controls.querySelectorAll('details[open]').forEach((d) => {
                    d.open = false;
                });
            }
        }, {signal: this.abort.signal});
    }

    updateControls() {
        const b = this.controlButtons;
        const selected = this.selectionIndices();
        const canRotate = this.active !== null || selected.length === 1;
        const canTranslate = this.active !== null || selected.length >= 1;
        const canSelected = selected.length >= 1;
        if (b.place) {
            b.place.disabled = this.active === null;
        }
        ['rotatel', 'rotater', 'pitchl', 'pitchr', 'rolll', 'rollr'].forEach((k) => {
            if (b[k]) {
                b[k].disabled = !canRotate;
            }
        });
        ['lift', 'lower', 'shiftleft', 'shiftright', 'shiftback', 'shiftfront'].forEach((k) => {
            if (b[k]) {
                b[k].disabled = !canTranslate;
            }
        });
        ['slidein', 'slideout'].forEach((k) => {
            if (b[k]) {
                b[k].disabled = !canSelected;
            }
        });
        if (b.move) {
            b.move.disabled = selected.length !== 1;
        }
        if (b.snap) {
            b.snap.disabled = selected.length !== 2;
        }
        if (this.gravityBox) {
            this.gravityBox.checked = !!this.config.gravity;
        }
        if (b.delete) {
            b.delete.disabled = !canSelected;
        }
        if (b.group) {
            b.group.disabled = selected.length < 1;
        }
        if (b.ungroup) {
            b.ungroup.disabled = !canSelected;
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
        this.tray.setAttribute('role', 'group');
        this.tray.setAttribute('aria-label', 'Bricks tray');
        const sorted = [...this.types.values()].sort((a, b) => a.typeno - b.typeno);
        sorted.forEach((type) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'brickbuild3d-tray-brick';
            button.dataset.typeno = String(type.typeno);
            button.title = type.label;
            button.setAttribute('aria-label', type.label);
            const image = renderThumbnail(type.geometry, type.colorhex, 96, 72);
            if (typeof image === 'string' && image.startsWith('data:image/')) {
                const thumb = document.createElement('img');
                thumb.className = 'brickbuild3d-tray-thumb';
                thumb.src = image;
                thumb.alt = '';
                button.append(thumb);
            } else {
                const swatch = document.createElement('span');
                swatch.className = 'brickbuild3d-swatch';
                swatch.style.background = type.colorhex;
                button.append(swatch);
            }
            const label = document.createElement('span');
            label.className = 'brickbuild3d-tray-label';
            label.textContent = type.label;
            const count = document.createElement('span');
            count.className = 'brickbuild3d-tray-count';
            count.setAttribute('aria-hidden', 'true');
            button.append(label, count);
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

    enterAction() {
        if (this.active !== null) {
            this.place();
            return;
        }
        if (this.selectionIndices().length === 1) {
            if (this.startMoveSelected()) {
                this.stage?.focus({preventScroll: true});
            }
        }
    }

    onKeyDown(e) {
        if (this.readonly || Builder3d.current !== this || !this.root.isConnected) {
            return;
        }
        if (e.target && ['INPUT', 'TEXTAREA', 'SELECT'].includes(e.target.tagName)) {
            return;
        }
        if ((e.key === 'Enter' || e.key === ' ')
                && e.target?.closest?.('button, a, summary, input, textarea, select')) {
            return;
        }
        const k = e.key.toLowerCase();
        const step = e.shiftKey ? 4 : 1;
        if (this.designmode && e.altKey) {
            const views = {
                arrowup: [0, -PAN_STEP],
                arrowdown: [0, PAN_STEP],
                arrowleft: [-PAN_STEP, 0],
                arrowright: [PAN_STEP, 0],
            };
            if (views[k]) {
                e.preventDefault();
                this.shiftView(views[k][0], views[k][1]);
                return;
            }
        }
        if (this.previewLimit !== null) {
            return;
        }
        const actions = {
            r: () => this.rotate('Y', 1),
            e: () => this.rotate('Y', 1),
            q: () => this.rotate('Y', -1),
            w: () => this.rotate('X', -1),
            s: () => this.rotate('X', 1),
            a: () => this.rotate('Z', -1),
            d: () => this.rotate('Z', 1),
            escape: () => this.cancel(),
            delete: () => (this.active !== null ? this.deleteActive() : this.removeSelected()),
            backspace: () => (this.active !== null ? this.deleteActive() : this.removeSelected()),
            enter: () => this.enterAction(),
            ' ': () => this.enterAction(),
            '[': () => this.slideSelected(-1),
            ']': () => this.slideSelected(1),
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
        if (k === 'g') {
            e.preventDefault();
            this.groupSelected();
            return;
        }
        if (k === 'u') {
            e.preventDefault();
            this.ungroupSelected();
            return;
        }
        if (k === 'j') {
            e.preventDefault();
            this.snapSelected();
            return;
        }
        if (actions[k]) {
            e.preventDefault();
            actions[k]();
        }
    }

    renderNow() {
        this.fit();
        const target = new THREE.Vector3(
            this.pan.x,
            this.pan.y + Math.min(this.maxheight * P * 0.3, 40),
            this.pan.z
        );
        this.camera.position.set(
            Math.sin(this.phi) * Math.sin(this.theta),
            Math.cos(this.phi),
            Math.sin(this.phi) * Math.cos(this.theta)
        ).multiplyScalar(this.dist).add(target);
        this.camera.lookAt(target);
        if (this.view.clientWidth && this.view.clientHeight) {
            this.renderer.render(this.scene, this.camera);
        }
    }

    fit() {
        const w = this.view.clientWidth;
        const h = this.view.clientHeight;
        if (!w || !h) {
            return;
        }
        const ratio = this.renderer.getPixelRatio();
        if (this.view.width !== Math.floor(w * ratio) || this.view.height !== Math.floor(h * ratio)) {
            this.renderer.setSize(w, h, false);
            this.camera.aspect = w / h;
            this.camera.updateProjectionMatrix();
        }
    }

    zoom(factor) {
        this.dist = clamp(this.dist * factor, 80, 2500);
        this.requestRender();
    }

    panBy(dx, dy) {
        const height = Math.max(1, this.view.clientHeight);
        const scale = 2 * this.dist * Math.tan((this.camera.fov * Math.PI / 180) / 2) / height;
        this.camera.updateMatrixWorld();
        const right = new THREE.Vector3().setFromMatrixColumn(this.camera.matrixWorld, 0);
        const up = new THREE.Vector3().setFromMatrixColumn(this.camera.matrixWorld, 1);
        this.pan.x += (-dx * right.x + dy * up.x) * scale;
        this.pan.y += (-dx * right.y + dy * up.y) * scale;
        this.pan.z += (-dx * right.z + dy * up.z) * scale;
        this.requestRender();
    }

    shiftView(dx, dy) {
        this.panBy(dx, dy);
    }

    setModel(value) {
        this.bricks = parseModel(value || '');
        this.active = null;
        this.selection.clear();
        this.selectionShift = null;
        this.undoStack = [];
        this.redoStack = [];
        this.refresh();
    }

    viewState() {
        return {
            theta: this.theta,
            phi: this.phi,
            dist: this.dist,
            pan: {x: this.pan.x, y: this.pan.y, z: this.pan.z},
        };
    }

    resetView() {
        this.theta = 0.6;
        this.phi = 0.95;
        this.dist = Math.max(160, Math.max(this.width, this.depth) * S * 1.9);
        this.pan = {x: 0, y: 0, z: 0};
        this.requestRender();
        this.announce('View centred.');
    }

    initSteps() {
        this.stepsReady = true;
        const bricks = this.bricks;
        const hasord = bricks.some((b) => (b.ord || 0) > 0);
        const sorted = [...bricks].sort((a, b) => {
            const ao = (a.ord || 0) || (hasord ? Number.MAX_SAFE_INTEGER : 0);
            const bo = (b.ord || 0) || (hasord ? Number.MAX_SAFE_INTEGER : 0);
            return (ao - bo) || compare(a, b);
        });
        sorted.forEach((b, i) => {
            b.ord = i + 1;
        });
        const steps = [...new Set(bricks.map((b) => b.step || 0).filter((s) => s > 0))]
            .sort((a, b) => a - b);
        this.stepsMarks = [];
        let upto = 0;
        steps.forEach((s) => {
            const top = bricks.reduce((m, b) => (
                (b.step || 0) > 0 && (b.step || 0) <= s ? Math.max(m, b.ord || 0) : m
            ), 0);
            if (top > upto) {
                upto = top;
                this.stepsMarks.push(top);
            }
        });
        this.applySteps();
        this.stepsPanel = document.createElement('div');
        this.stepsPanel.className = 'brickbuild3d-stepsbox';
        this.stepsPanel.dataset.region = 'stepsbox';
        this.root.insertBefore(this.stepsPanel, this.tray || null);
    }

    syncSteps() {
        const bricks = this.bricks;
        const hasord = bricks.some((b) => (b.ord || 0) > 0);
        const sorted = [...bricks].sort((a, b) => {
            const ao = (a.ord || 0) || (hasord ? Number.MAX_SAFE_INTEGER : 0);
            const bo = (b.ord || 0) || (hasord ? Number.MAX_SAFE_INTEGER : 0);
            return (ao - bo) || compare(a, b);
        });
        sorted.forEach((b, i) => {
            b.ord = i + 1;
        });
        const n = bricks.length;
        this.stepsMarks = [...new Set(this.stepsMarks.map((m) => Math.min(m, n)).filter((m) => m > 0))]
            .sort((a, b) => a - b);
        if (this.previewLimit !== null) {
            this.previewLimit = this.previewLimit >= n ? null : Math.max(0, this.previewLimit);
        }
        this.applySteps();
        this.renderStepsPanel();
    }

    applySteps() {
        const marks = this.stepsMarks;
        this.bricks.forEach((b) => {
            const ord = b.ord || 0;
            let step = 0;
            for (let i = 0; i < marks.length; i++) {
                if (ord <= marks[i]) {
                    step = i + 1;
                    break;
                }
            }
            b.step = step;
        });
    }

    renderStepsPanel() {
        if (!this.stepsPanel) {
            return;
        }
        const panel = this.stepsPanel;
        panel.replaceChildren();
        const n = this.bricks.length;
        const ordered = [...this.bricks].sort((a, b) => (a.ord || 0) - (b.ord || 0));
        const head = document.createElement('div');
        head.className = 'brickbuild3d-steps-head';
        const title = document.createElement('strong');
        title.textContent = 'Steps';
        const hint = document.createElement('span');
        hint.className = 'brickbuild3d-steps-hint';
        hint.textContent = 'Order the bricks and mark points in time. The complete model is always the last step.';
        head.append(title, hint);
        panel.append(head);
        if (!n) {
            const empty = document.createElement('p');
            empty.className = 'brickbuild3d-steps-empty';
            empty.textContent = 'Place bricks to set the build order and steps.';
            panel.append(empty);
            return;
        }
        const list = document.createElement('ol');
        list.className = 'brickbuild3d-steps-order';
        ordered.forEach((brick, index) => {
            const item = document.createElement('li');
            item.className = 'brickbuild3d-steps-item';
            const swatch = document.createElement('span');
            swatch.className = 'brickbuild3d-steps-swatch';
            const type = this.typeFor(brick.type);
            swatch.style.background = type ? type.colorhex : '#999999';
            const text = document.createElement('span');
            text.className = 'brickbuild3d-steps-name';
            text.textContent = `${index + 1}. ${this.describeBrick(brick)}`;
            const makeButton = (label, dir, disabled, title) => {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'brickbuild3d-steps-move';
                button.textContent = label;
                button.disabled = disabled;
                button.title = title;
                button.setAttribute('aria-label', title);
                button.addEventListener('click', (e) => {
                    e.preventDefault();
                    this.moveStepBrick(index, dir);
                }, {signal: this.abort.signal});
                return button;
            };
            const name = this.describeBrick(brick);
            item.append(
                swatch,
                text,
                makeButton('\u2191', -1, index === 0, `Move ${name} earlier`),
                makeButton('\u2193', 1, index === ordered.length - 1, `Move ${name} later`)
            );
            list.append(item);
        });
        panel.append(list);
        const sliderRow = document.createElement('div');
        sliderRow.className = 'brickbuild3d-steps-slider';
        const range = document.createElement('input');
        range.type = 'range';
        range.min = '0';
        range.max = String(n);
        range.step = '1';
        range.value = String(this.previewLimit === null ? n : Math.min(this.previewLimit, n));
        range.setAttribute('aria-label', 'Preview how many bricks are built at a point in time');
        range.addEventListener('input', () => {
            this.setStagePreview(Number(range.value));
        }, {signal: this.abort.signal});
        const previewLabel = document.createElement('span');
        previewLabel.className = 'brickbuild3d-steps-preview';
        this.stepsPreviewLabel = previewLabel;
        sliderRow.append(range, previewLabel);
        panel.append(sliderRow);
        const markRow = document.createElement('div');
        markRow.className = 'brickbuild3d-steps-marks';
        const markButton = document.createElement('button');
        markButton.type = 'button';
        markButton.className = 'btn btn-secondary btn-sm';
        markButton.textContent = 'Mark step';
        markButton.title = 'Mark the shown point as a step';
        markButton.addEventListener('click', () => {
            this.addStepMark(this.previewLimit === null ? n : this.previewLimit);
        }, {signal: this.abort.signal});
        this.stepsMarkButton = markButton;
        markRow.append(markButton);
        this.stepsMarks.forEach((m, index) => {
            const chip = document.createElement('span');
            chip.className = 'brickbuild3d-steps-chip';
            const label = document.createElement('span');
            label.textContent = `After ${m} ${m === 1 ? 'brick' : 'bricks'}`;
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'brickbuild3d-steps-remove';
            remove.textContent = '\u00d7';
            remove.title = `Remove step after ${m} bricks`;
            remove.setAttribute('aria-label', `Remove step after ${m} bricks`);
            remove.addEventListener('click', () => {
                this.removeStepMark(index);
            }, {signal: this.abort.signal});
            chip.append(label, remove);
            markRow.append(chip);
        });
        panel.append(markRow);
        this.updateStepControls();
    }

    updateStepControls() {
        const n = this.bricks.length;
        const limit = this.previewLimit;
        const value = limit === null ? n : limit;
        if (this.stepsPreviewLabel) {
            this.stepsPreviewLabel.textContent = limit === null
                ? `Showing all ${n} bricks`
                : `Showing first ${limit} of ${n} bricks`;
        }
        if (this.stepsMarkButton) {
            this.stepsMarkButton.disabled = value < 1 || this.stepsMarks.includes(value)
                || this.stepsMarks.length >= MAX_STEPS;
        }
    }

    setStagePreview(k) {
        if (!this.stepsReady) {
            return;
        }
        const n = this.bricks.length;
        this.previewLimit = (k === null || k >= n) ? null : Math.max(0, k);
        this.active = null;
        this.selection.clear();
        this.rebuildPlaced();
        this.rebuildOverlay();
        this.updateControls();
        this.updateStepControls();
        this.requestRender();
    }

    addStepMark(value) {
        if (!this.stepsReady || value < 1 || this.stepsMarks.length >= MAX_STEPS) {
            return;
        }
        if (!this.stepsMarks.includes(value)) {
            this.stepsMarks.push(value);
            this.stepsMarks.sort((a, b) => a - b);
            this.applySteps();
            this.refresh();
        }
    }

    removeStepMark(index) {
        if (!this.stepsReady || index < 0 || index >= this.stepsMarks.length) {
            return;
        }
        this.stepsMarks.splice(index, 1);
        if (!this.stepsMarks.length) {
            this.previewLimit = null;
        }
        this.applySteps();
        this.refresh();
    }

    moveStepBrick(index, dir) {
        const ordered = [...this.bricks].sort((a, b) => (a.ord || 0) - (b.ord || 0));
        const other = index + dir;
        if (!ordered[index] || !ordered[other]) {
            return;
        }
        const tmp = ordered[index].ord;
        ordered[index].ord = ordered[other].ord;
        ordered[other].ord = tmp;
        this.refresh();
    }

    connectorsAllow(a, b) {
        const ta = this.typeFor(a.type);
        const tb = this.typeFor(b.type);
        if (!ta || !tb) {
            return false;
        }
        return connectorsOverlap(a, ta, b, tb);
    }

    connectorsSupportAllow(a, b) {
        const ta = this.typeFor(a.type);
        const tb = this.typeFor(b.type);
        if (!ta || !tb) {
            return false;
        }
        return connectorSupportsOverlap(a, ta, b, tb);
    }

    connectedComponent(startIndex) {
        const found = new Set([startIndex]);
        const queue = [startIndex];
        while (queue.length) {
            const i = queue.shift();
            const brick = this.bricks[i];
            if (!brick) {
                continue;
            }
            this.bricks.forEach((other, j) => {
                if (!found.has(j) && this.connectorsSupportAllow(brick, other)) {
                    found.add(j);
                    queue.push(j);
                }
            });
        }
        return [...found].sort((a, b) => a - b);
    }

    snapCandidatesFor(fromBrick, fromType, toBrick, toType, o) {
        const base = {...fromBrick, o};
        const fromPorts = connectorWorldPorts(base, fromType);
        const toPorts = connectorWorldPorts(toBrick, toType);
        const candidates = [];
        for (const fp of fromPorts) {
            if (fp.kind === 'gear') {
                continue;
            }
            for (const tp of toPorts) {
                if (tp.kind === 'gear' || fp.kind !== tp.kind || fp.role === tp.role) {
                    continue;
                }
                if (fp.role !== 'male' && tp.role !== 'male') {
                    continue;
                }
                const ma = unitVector(fp.axis);
                const mb = unitVector(tp.axis);
                if (Math.abs(ma[0] * mb[0] + ma[1] * mb[1] + ma[2] * mb[2]) < 0.98) {
                    continue;
                }
                const delta = [
                    tp.point[0] - fp.point[0],
                    tp.point[1] - fp.point[1],
                    tp.point[2] - fp.point[2],
                ];
                const malePort = fp.role === 'male' ? fp : tp;
                let shift = delta;
                if (malePort.half > 0) {
                    const axis = malePort.role === 'male' && fp.role === 'male'
                        ? unitVector(fp.axis)
                        : unitVector(tp.axis);
                    const along = delta[0] * axis[0] + delta[1] * axis[1] + delta[2] * axis[2];
                    shift = [
                        delta[0] - axis[0] * along,
                        delta[1] - axis[1] * along,
                        delta[2] - axis[2] * along,
                    ];
                }
                candidates.push({
                    ...base,
                    dx: (base.dx || 0) + Math.round(shift[0]),
                    dy: (base.dy || 0) + Math.round(shift[1]),
                    dz: (base.dz || 0) + Math.round(shift[2]),
                });
            }
        }
        const fg = fromPorts.find((p) => p.kind === 'gear');
        const tg = toPorts.find((p) => p.kind === 'gear');
        if (fg && tg) {
            const ma = unitVector(fg.axis);
            const mb = unitVector(tg.axis);
            if (Math.abs(ma[0] * mb[0] + ma[1] * mb[1] + ma[2] * mb[2]) >= 0.98) {
                const axis = mb;
                const delta = [
                    fg.point[0] - tg.point[0],
                    fg.point[1] - tg.point[1],
                    fg.point[2] - tg.point[2],
                ];
                const along = delta[0] * axis[0] + delta[1] * axis[1] + delta[2] * axis[2];
                const planar = delta.map((v, i) => v - axis[i] * along);
                const dist = Math.hypot(planar[0], planar[1], planar[2]);
                let dir = dist > 0.001 ? planar.map((v) => v / dist) : [1, 0, 0];
                const ad = dir[0] * axis[0] + dir[1] * axis[1] + dir[2] * axis[2];
                dir = dir.map((v, i) => v - axis[i] * ad);
                const dl = Math.hypot(dir[0], dir[1], dir[2]);
                dir = dl > 0.0001 ? dir.map((v) => v / dl) : [1, 0, 0];
                const tm = placementTransform(toBrick, toType).m;
                const uB = [tm[0], tm[3], tm[6]];
                const vB = [tm[1], tm[4], tm[7]];
                const lx = dir[0] * uB[0] + dir[1] * uB[1] + dir[2] * uB[2];
                const ly = dir[0] * vB[0] + dir[1] * vB[1] + dir[2] * vB[2];
                const turns = Math.atan2(ly, lx) / (2 * Math.PI) * tg.teeth;
                const kb = Math.round(turns - 0.5);
                const theta = (kb + 0.5) * 2 * Math.PI / tg.teeth;
                const gap = [
                    Math.cos(theta) * uB[0] + Math.sin(theta) * vB[0],
                    Math.cos(theta) * uB[1] + Math.sin(theta) * vB[1],
                    Math.cos(theta) * uB[2] + Math.sin(theta) * vB[2],
                ];
                const ideal = fg.radius + tg.radius;
                const desired = [
                    tg.point[0] + gap[0] * ideal,
                    tg.point[1] + gap[1] * ideal,
                    tg.point[2] + gap[2] * ideal,
                ];
                const shift = desired.map((v, i) => v - fg.point[i]);
                const mO = orientationMatrix(o);
                const uA = [mO[0], mO[3], mO[6]];
                const vA = [mO[1], mO[4], mO[7]];
                const contact = [-gap[0], -gap[1], -gap[2]];
                const phi = Math.atan2(
                    contact[0] * vA[0] + contact[1] * vA[1] + contact[2] * vA[2],
                    contact[0] * uA[0] + contact[1] * uA[1] + contact[2] * uA[2]
                );
                const pitch = 2 * Math.PI / fg.teeth;
                const curRad = (Number(base.a) || 0) / 100 * Math.PI / 180;
                const ka = Math.round((phi - curRad) / pitch);
                let aRad = phi - ka * pitch;
                aRad = ((aRad % (2 * Math.PI)) + 2 * Math.PI) % (2 * Math.PI);
                let a = Math.round(aRad * 180 / Math.PI * 100) % 36000;
                if (a < 0) {
                    a += 36000;
                }
                candidates.push({
                    ...base,
                    dx: (base.dx || 0) + Math.round(shift[0]),
                    dy: (base.dy || 0) + Math.round(shift[1]),
                    dz: (base.dz || 0) + Math.round(shift[2]),
                    a,
                });
            }
        }
        return candidates;
    }

    snapSelected() {
        const order = [...this.selection].filter((i) => i >= 0 && i < this.bricks.length);
        if (order.length !== 2) {
            this.announce('Select exactly two parts to snap.');
            return false;
        }
        const countConnections = (index) => this.bricks.reduce((count, brick, j) => (
            j !== index && this.connectorsSupportAllow(this.bricks[index], brick) ? count + 1 : count
        ), 0);
        let fixedIndex = order[0];
        let moveIndex = order[1];
        if (countConnections(moveIndex) > countConnections(fixedIndex)) {
            [fixedIndex, moveIndex] = [moveIndex, fixedIndex];
        }
        const fixed = this.bricks[fixedIndex];
        const moving = this.bricks[moveIndex];
        if (this.isLocked(moving)) {
            this.announce('That brick is locked because it is right.');
            return false;
        }
        const fixedType = this.typeFor(fixed.type);
        const movingType = this.typeFor(moving.type);
        if (!fixedType || !movingType) {
            return false;
        }
        const orderData = orientationOrder(moving.o ?? 0);
        const others = this.bricks.filter((_, i) => i !== moveIndex);
        let best = null;
        let hadCandidate = false;
        for (const [o, dist] of orderData) {
            for (const candidate of this.snapCandidatesFor(moving, movingType, fixed, fixedType, o)) {
                hadCandidate = true;
                if (this.collides(candidate, others)) {
                    continue;
                }
                if (dist > 2) {
                    continue;
                }
                const list = this.bricks.map((b, i) => (i === moveIndex ? candidate : b));
                if (!this.allSupported(list)) {
                    continue;
                }
                const shift = Math.hypot(
                    (candidate.dx || 0) - (moving.dx || 0),
                    (candidate.dy || 0) - (moving.dy || 0),
                    (candidate.dz || 0) - (moving.dz || 0)
                );
                const score = dist * 500 + shift + ((candidate.a || 0) !== (moving.a || 0) ? 20 : 0);
                if (!best || score < best.score) {
                    best = {score, candidate};
                }
            }
            if (best && best.score < 500) {
                break;
            }
        }
        if (!best) {
            if (hadCandidate) {
                this.announce('Cannot snap there: the parts would collide or be unsupported.');
            } else {
                this.announce('These parts have no matching connector.');
            }
            return false;
        }
        this.pushUndo();
        this.bricks[moveIndex] = best.candidate;
        this.selectionShift = null;
        this.refresh();
        this.announce(`Snapped ${this.describeBrick(best.candidate)} to ${this.describeBrick(fixed)}.`);
        return true;
    }

    slideAxis(indices) {
        const selected = new Set(indices);
        for (const i of indices) {
            const brick = this.bricks[i];
            const type = this.typeFor(brick.type);
            if (!type) {
                continue;
            }
            const ports = connectorWorldPorts(brick, type).filter((p) => p.kind === 'axle');
            if (!ports.length) {
                continue;
            }
            for (let j = 0; j < this.bricks.length; j++) {
                if (selected.has(j)) {
                    continue;
                }
                const other = this.bricks[j];
                const ot = this.typeFor(other.type);
                if (!ot) {
                    continue;
                }
                const oports = connectorWorldPorts(other, ot).filter((p) => p.kind === 'axle');
                for (const a of ports) {
                    for (const b of oports) {
                        if (a.role === b.role) {
                            continue;
                        }
                        const ma = unitVector(a.axis);
                        const mb = unitVector(b.axis);
                        if (Math.abs(ma[0] * mb[0] + ma[1] * mb[1] + ma[2] * mb[2]) < 0.98) {
                            continue;
                        }
                        const male = a.role === 'male' ? a : b;
                        const female = a.role === 'male' ? b : a;
                        if (male.half <= 0 || !connectorPortsMatch(male, female)) {
                            continue;
                        }
                        return unitVector(male.axis);
                    }
                }
            }
        }
        return null;
    }

    slideSelected(direction) {
        if (this.active !== null) {
            this.announce('Place or cancel the brick in your hand first.');
            return false;
        }
        const indices = this.selectionIndices();
        if (!indices.length) {
            this.announce('Select a part mounted on an axle to slide it.');
            return false;
        }
        if (indices.some((i) => this.isLocked(this.bricks[i]))) {
            this.announce('That brick is locked because it is right.');
            return false;
        }
        const axis = this.slideAxis(indices);
        if (!axis) {
            this.announce('The selected part is not mounted on a slidable axle.');
            return false;
        }
        const step = direction * 2;
        const moving = new Set(indices);
        const candidate = this.bricks.map((b, i) => (moving.has(i)
            ? {
                ...b,
                dx: (b.dx || 0) + Math.round(axis[0] * step),
                dy: (b.dy || 0) + Math.round(axis[1] * step),
                dz: (b.dz || 0) + Math.round(axis[2] * step),
            }
            : b));
        for (const i of indices) {
            const others = candidate.filter((_, j) => j !== i);
            if (this.collides(candidate[i], others)) {
                this.announce('Cannot slide there.');
                return false;
            }
        }
        if (!this.allSupported(candidate)) {
            this.announce('Cannot slide there: the part would be unsupported.');
            return false;
        }
        this.pushUndo();
        this.bricks = candidate;
        this.selectionShift = null;
        this.refresh();
        this.announce(`Slid ${this.describeBrick(candidate[indices[0]])}.`);
        return true;
    }

    connectorSnapShifts(brick, type) {
        const pa = connectorWorldPorts(brick, type);
        if (!pa.length) {
            return [];
        }
        const shifts = new Map();
        this.bricks.forEach((other) => {
            const ot = this.typeFor(other.type);
            if (!ot || !isCenteredType(ot)) {
                return;
            }
            const pb = connectorWorldPorts(other, ot);
            pa.forEach((a) => {
                pb.forEach((b) => {
                    if (a.kind !== b.kind || a.role === b.role) {
                        return;
                    }
                    const ma = unitVector(a.axis);
                    const mb = unitVector(b.axis);
                    if (Math.abs(ma[0] * mb[0] + ma[1] * mb[1] + ma[2] * mb[2]) < 0.98) {
                        return;
                    }
                    const axis = a.role === 'male' ? ma : mb;
                    const male = a.role === 'male' ? a : b;
                    const female = a.role === 'male' ? b : a;
                    const delta = a.role === 'male'
                        ? [
                            female.point[0] - male.point[0],
                            female.point[1] - male.point[1],
                            female.point[2] - male.point[2],
                        ]
                        : [
                            male.point[0] - female.point[0],
                            male.point[1] - female.point[1],
                            male.point[2] - female.point[2],
                        ];
                    let shift;
                    if (male.half > 0) {
                        const along = delta[0] * axis[0] + delta[1] * axis[1] + delta[2] * axis[2];
                        if (Math.abs(along) > male.half + CONNECTOR_TOLERANCE) {
                            return;
                        }
                        shift = [
                            delta[0] - axis[0] * along,
                            delta[1] - axis[1] * along,
                            delta[2] - axis[2] * along,
                        ];
                    } else {
                        shift = delta;
                    }
                    const snap = {
                        dx: Math.round(shift[0]),
                        dy: Math.round(shift[1]),
                        dz: Math.round(shift[2]),
                    };
                    if (Math.hypot(snap.dx, snap.dz) <= CONNECTOR_SNAP_RADIUS
                            && Math.abs(snap.dy) <= CONNECTOR_SNAP_VERTICAL) {
                        shifts.set(`${snap.dx},${snap.dy},${snap.dz}`, snap);
                    }
                });
            });
        });
        return [...shifts.values()];
    }

    gearSnapShifts(brick, type) {
        const activePort = connectorWorldPorts(brick, type).find((p) => p.kind === 'gear');
        if (!activePort) {
            return [];
        }
        const shifts = new Map();
        const mO = orientationMatrix(brick.o ?? 0);
        const uA = [mO[0], mO[3], mO[6]];
        const vA = [mO[1], mO[4], mO[7]];
        this.bricks.forEach((other) => {
            const ot = this.typeFor(other.type);
            const otherPort = connectorWorldPorts(other, ot).find((p) => p.kind === 'gear');
            if (!otherPort) {
                return;
            }
            const ma = unitVector(activePort.axis);
            const mb = unitVector(otherPort.axis);
            if (Math.abs(ma[0] * mb[0] + ma[1] * mb[1] + ma[2] * mb[2]) < 0.98) {
                return;
            }
            const axis = mb;
            const delta = [
                activePort.point[0] - otherPort.point[0],
                activePort.point[1] - otherPort.point[1],
                activePort.point[2] - otherPort.point[2],
            ];
            const along = delta[0] * axis[0] + delta[1] * axis[1] + delta[2] * axis[2];
            const planar = delta.map((v, i) => v - axis[i] * along);
            const dist = Math.hypot(planar[0], planar[1], planar[2]);
            const ideal = activePort.radius + otherPort.radius;
            if (dist > ideal + 180) {
                return;
            }
            let dir = dist > 0.001 ? planar.map((v) => v / dist) : [1, 0, 0];
            const ad = dir[0] * axis[0] + dir[1] * axis[1] + dir[2] * axis[2];
            dir = dir.map((v, i) => v - axis[i] * ad);
            const dl = Math.hypot(dir[0], dir[1], dir[2]);
            if (dl < 0.0001) {
                dir = [1, 0, 0];
            } else {
                dir = dir.map((v) => v / dl);
            }
            const pm = placementTransform(other, ot).m;
            const uB = [pm[0], pm[3], pm[6]];
            const vB = [pm[1], pm[4], pm[7]];
            const lx = dir[0] * uB[0] + dir[1] * uB[1] + dir[2] * uB[2];
            const ly = dir[0] * vB[0] + dir[1] * vB[1] + dir[2] * vB[2];
            const turns = Math.atan2(ly, lx) / (2 * Math.PI) * otherPort.teeth;
            const kb = Math.round(turns - 0.5);
            const theta = (kb + 0.5) * 2 * Math.PI / otherPort.teeth;
            const gap = [
                Math.cos(theta) * uB[0] + Math.sin(theta) * vB[0],
                Math.cos(theta) * uB[1] + Math.sin(theta) * vB[1],
                Math.cos(theta) * uB[2] + Math.sin(theta) * vB[2],
            ];
            const desired = [
                otherPort.point[0] + gap[0] * ideal,
                otherPort.point[1] + gap[1] * ideal,
                otherPort.point[2] + gap[2] * ideal,
            ];
            const shift = [
                desired[0] - activePort.point[0],
                desired[1] - activePort.point[1],
                desired[2] - activePort.point[2],
            ];
            const contact = [-gap[0], -gap[1], -gap[2]];
            const phi = Math.atan2(
                contact[0] * vA[0] + contact[1] * vA[1] + contact[2] * vA[2],
                contact[0] * uA[0] + contact[1] * uA[1] + contact[2] * uA[2]
            );
            const pitchA = 2 * Math.PI / activePort.teeth;
            const curRad = (Number(brick.a) || 0) / 100 * Math.PI / 180;
            const ka = Math.round((phi - curRad) / pitchA);
            let aRad = phi - ka * pitchA;
            aRad = ((aRad % (2 * Math.PI)) + 2 * Math.PI) % (2 * Math.PI);
            let a = Math.round(aRad * 180 / Math.PI * 100) % 36000;
            if (a < 0) {
                a += 36000;
            }
            const snap = {
                dx: Math.round(shift[0]),
                dy: Math.round(shift[1]),
                dz: Math.round(shift[2]),
                a,
            };
            if (Math.hypot(snap.dx, snap.dz) <= CONNECTOR_SNAP_RADIUS + ideal
                    && Math.abs(snap.dy) <= CONNECTOR_SNAP_VERTICAL) {
                shifts.set(`${snap.dx},${snap.dy},${snap.dz},${snap.a}`, snap);
            }
        });
        return [...shifts.values()];
    }

    snapActive() {
        const type = this.typeFor(this.active);
        this.cur.dx = 0;
        this.cur.dy = 0;
        this.cur.dz = 0;
        if (!isCenteredType(type)) {
            return;
        }
        let best = null;
        const current = normaliseOrientation(this.cur.o ?? 0, type);
        const orientations = this.orientationLocked
            ? [[current, 0]]
            : orientationOrder(current).filter(([, dist]) => dist <= 2);
        for (const [o, dist] of orientations) {
            const base = {
                type: this.active,
                x: this.cur.x,
                y: this.cur.y,
                z: this.cur.z,
                o,
                dx: 0,
                dy: 0,
                dz: 0,
                a: this.cur.a || 0,
            };
            const shifts = [...this.connectorSnapShifts(base, type), ...this.gearSnapShifts(base, type)];
            for (const snap of shifts) {
                const shift = Math.hypot(snap.dx, snap.dy, snap.dz);
                const candidate = {...base, ...snap};
                if (!this.valid(candidate)) {
                    continue;
                }
                if (!best || dist < best.dist || (dist === best.dist && shift < best.shift)) {
                    best = {o, dist, shift, ...snap};
                }
            }
            if (best && best.dist === 0) {
                break;
            }
        }
        if (best) {
            this.cur.o = best.o;
            this.cur.dx = best.dx;
            this.cur.dy = best.dy;
            this.cur.dz = best.dz;
            if (best.a !== undefined) {
                this.cur.a = best.a;
            }
        }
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
            brick.y < 0 || a[0] < -0.001 || a[2] < -0.001 || a[4] < -0.001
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
            const overlap = a[0] < b[1] - 0.001 && b[0] < a[1] - 0.001
                && a[2] < b[3] - 0.001 && b[2] < a[3] - 0.001
                && a[4] < b[5] - 0.001 && b[4] < a[5] - 0.001;
            return overlap && !this.connectorsAllow(brick, other);
        });
    }

    supported(brick, others) {
        if (!this.config.gravity) {
            return true;
        }
        if (this.aabbFor(brick)[2] <= 0.001) {
            return true;
        }
        return others.some((other) => other !== brick
            && (this.restsOn(other, brick) || this.connectorsSupportAllow(other, brick)));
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
                let ok = this.aabbFor(brick)[2] <= 0.001;
                if (!ok) {
                    for (let j = 0; j < list.length; j++) {
                        if (supported.has(j)
                                && (this.restsOn(list[j], brick) || this.connectorsSupportAllow(list[j], brick))) {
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
        if (this.designmode) {
            return Infinity;
        }
        return type.quantity === 0 ? Infinity : Math.max(0, type.quantity - this.usedCount(type.typeno));
    }

    valid(brick) {
        const type = this.typeFor(brick.type);
        if (!type || this.collides(brick, this.bricks)) {
            return false;
        }
        if (!this.designmode && type.quantity !== 0 && this.usedCount(type.typeno) >= type.quantity) {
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
        if (!this.designmode && type.quantity !== 0
                && others.filter((b) => b.type === type.typeno).length >= type.quantity) {
            return false;
        }
        return this.supported(brick, others);
    }

    choose(typeno) {
        const type = this.typeFor(typeno);
        if (!type || this.previewLimit !== null) {
            return;
        }
        this.setActive(this);
        if (this.active === Number(typeno)) {
            this.active = null;
            this.cur.off = 0;
            this.orientationLocked = false;
            this.announce(`${type.label} put back.`);
        } else {
            if (this.remaining(type) < 1) {
                this.announce(`There are no more ${type.label} in the tray.`);
                return;
            }
            this.active = Number(typeno);
            this.selection.clear();
            this.selectionShift = null;
            this.orientationLocked = false;
            const centered = isCenteredType(type);
            const ext = this.extentsFor({type: Number(typeno), o: 0});
            this.cur = {
                x: Math.floor((this.width * S - ext[0]) / (2 * S))
                    + (centered ? Math.floor(ext[0] / (2 * S)) : 0),
                z: Math.floor((this.depth * S - ext[2]) / (2 * S))
                    + (centered ? Math.floor(ext[2] / (2 * S)) : 0),
                y: 0,
                o: 0,
                dx: 0,
                dy: 0,
                dz: 0,
                g: 0,
                a: 0,
                step: 0,
                ord: 0,
                off: 0,
            };
            this.settle();
            this.announce(`${type.label} ready. Move with arrow keys, Page Up and Page Down; press Enter to place.`);
        }
        this.refresh();
    }

    cancel() {
        const hadActive = this.active !== null;
        if (this.active !== null && this.movingRestore) {
            this.bricks.splice(this.movingRestore.index, 0, this.movingRestore.brick);
        }
        this.active = null;
        this.movingRestore = null;
        this.drag = null;
        this.selectionShift = null;
        this.refresh();
        if (hadActive) {
            this.announce('Put back.');
        }
    }

    deleteActive() {
        if (this.active === null) {
            return;
        }
        const restore = this.movingRestore;
        if (!restore) {
            this.cancel();
            return;
        }
        const original = [...this.bricks];
        original.splice(restore.index, 0, restore.brick);
        this.undoStack.push(formatModel(original));
        if (this.undoStack.length > 50) {
            this.undoStack.shift();
        }
        this.redoStack = [];
        this.active = null;
        this.movingRestore = null;
        this.drag = null;
        this.selection.clear();
        this.selectionShift = null;
        this.cur.off = 0;
        this.refresh();
        this.announce(`Removed ${this.describeBrick(restore.brick)}. Bricks in the model: ${this.bricks.length}.`);
    }

    settle() {
        if (this.active === null) {
            return;
        }
        const type = this.typeFor(this.active);
        const probe = {type: this.active, x: this.cur.x, y: 0, z: this.cur.z, o: this.cur.o};
        const ext = this.extentsFor(probe, type);
        const centered = isCenteredType(type);
        const offX = centered ? Math.floor(ext[0] / (2 * S)) : 0;
        const offZ = centered ? Math.floor(ext[2] / (2 * S)) : 0;
        const minX = offX;
        const maxX = offX + Math.max(0, Math.floor((this.width * S - ext[0] + 0.001) / S));
        const minZ = offZ;
        const maxZ = offZ + Math.max(0, Math.floor((this.depth * S - ext[2] + 0.001) / S));
        this.cur.x = clamp(this.cur.x, minX, Math.max(minX, maxX));
        this.cur.z = clamp(this.cur.z, minZ, Math.max(minZ, maxZ));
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
        this.snapActive();
    }

    previewBrick() {
        const type = this.typeFor(this.active);
        return {
            type: this.active,
            x: this.cur.x,
            y: this.cur.y,
            z: this.cur.z,
            o: normaliseOrientation(this.cur.o, type),
            dx: Math.round(this.cur.dx || 0),
            dy: Math.round(this.cur.dy || 0),
            dz: Math.round(this.cur.dz || 0),
            g: this.cur.g || 0,
            a: ((Number(this.cur.a) || 0) % 36000 + 36000) % 36000,
            step: Number(this.cur.step) || 0,
            ord: Number(this.cur.ord) || 0,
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
        if (!this.designmode && type.quantity !== 0 && this.usedCount(type.typeno) >= type.quantity) {
            this.active = null;
        } else {
            this.settle();
        }
        this.refresh();
        this.announce(`Placed ${this.describeBrick(brick)}. Bricks in the model: ${this.bricks.length}.`);
    }

    undo() {
        if (!this.undoStack.length) {
            return;
        }
        this.redoStack.push(formatModel(this.bricks));
        this.bricks = parseModel(this.undoStack.pop());
        this.selection.clear();
        this.selectionShift = null;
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
        this.selection.clear();
        this.selectionShift = null;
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
        this.selection.clear();
        this.selectionShift = null;
        this.active = null;
        this.movingRestore = null;
        this.refresh();
        this.announce('All bricks cleared.');
    }

    selectionIndices() {
        return [...this.selection].filter((i) => i >= 0 && i < this.bricks.length).sort((a, b) => a - b);
    }

    selectBrick(index, additive = false) {
        const brick = this.bricks[index];
        this.selectionShift = null;
        if (!brick) {
            if (!additive) {
                this.selection.clear();
            }
            return;
        }
        const group = brick.g
            ? this.bricks.map((b, i) => (b.g === brick.g ? i : -1)).filter((i) => i >= 0)
            : [index];
        if (additive) {
            const allSelected = group.every((i) => this.selection.has(i));
            group.forEach((i) => {
                if (allSelected) {
                    this.selection.delete(i);
                } else {
                    this.selection.add(i);
                }
            });
        } else {
            this.selection.clear();
            group.forEach((i) => this.selection.add(i));
        }
    }

    groupSelected() {
        const indices = this.selectionIndices();
        if (!indices.length) {
            return;
        }
        const max = this.bricks.reduce((m, b) => Math.max(m, Number(b.g) || 0), 0);
        const g = max + 1;
        this.selectionShift = null;
        this.pushUndo();
        indices.forEach((i) => {
            this.bricks[i].g = g;
        });
        this.refresh();
        this.announce(`Grouped ${indices.length} bricks.`);
    }

    ungroupSelected() {
        const indices = this.selectionIndices();
        if (!indices.length) {
            return;
        }
        this.selectionShift = null;
        this.pushUndo();
        indices.forEach((i) => {
            this.bricks[i].g = 0;
        });
        this.refresh();
        this.announce('Ungrouped selected bricks.');
    }

    translateSelection(dx, dy, dz) {
        const indices = this.selectionIndices();
        if (!indices.length) {
            return false;
        }
        if (indices.some((i) => this.isLocked(this.bricks[i]))) {
            this.announce('A selected brick is locked because it is right.');
            return false;
        }
        const base = this.selectionShift || {dx: 0, dy: 0, dz: 0};
        const next = {dx: base.dx + dx, dy: base.dy + dy, dz: base.dz + dz};
        if (!next.dx && !next.dy && !next.dz) {
            this.selectionShift = null;
            this.refresh();
            return true;
        }
        const moving = new Set(indices);
        const candidate = this.bricks.map((b, i) => (moving.has(i)
            ? {...b, x: b.x + next.dx, y: b.y + next.dy, z: b.z + next.dz}
            : b));
        for (const i of indices) {
            const brick = candidate[i];
            const others = candidate.filter((_, j) => j !== i);
            if (this.collides(brick, others)) {
                return false;
            }
        }
        if (this.allSupported(candidate)) {
            this.pushUndo();
            this.bricks = candidate;
            this.selectionShift = null;
            this.refresh();
            return true;
        }
        // Keep an unsupported move as a temporary visual shift so the group can be
        // moved over a support before it is committed.
        this.selectionShift = next;
        this.refresh();
        return true;
    }

    startMoveSelected() {
        const indices = this.selectionIndices();
        if (indices.length !== 1) {
            if (indices.length > 1) {
                this.announce('Drag the selection or use the arrow keys to move it together.');
            }
            return false;
        }
        if (!this.startMoveIndex(indices[0])) {
            return false;
        }
        const picked = this.movingRestore?.brick;
        this.settle();
        this.refresh();
        this.announce(picked
            ? `Picked up ${this.describeBrick(picked)}. Move with arrow keys and press Enter to place, Escape to cancel.`
            : 'Brick picked up. Move with arrow keys and press Enter to place, Escape to cancel.');
        return true;
    }

    ensureActiveFromSelection() {
        if (this.active !== null) {
            return true;
        }
        const indices = this.selectionIndices();
        if (indices.length === 1) {
            return this.startMoveSelected();
        }
        return false;
    }

    isLocked(brick) {
        return this.locked.has(formatModel([{...brick, g: 0}]));
    }

    removeSelected() {
        const indices = this.selectionIndices();
        if (!indices.length) {
            return;
        }
        if (indices.some((i) => this.isLocked(this.bricks[i]))) {
            this.announce('That brick is locked because it is right.');
            return;
        }
        this.selectionShift = null;
        const moving = new Set(indices);
        const removedDescriptions = indices.map((i) => this.describeBrick(this.bricks[i]));
        const rest = this.bricks.filter((_, i) => !moving.has(i));
        if (!this.allSupported(rest)) {
            this.announce('Remove the bricks held by this one first.');
            return;
        }
        this.pushUndo();
        this.bricks = rest;
        this.selection.clear();
        this.refresh();
        this.announce(indices.length > 1
            ? `Removed ${indices.length} bricks. Bricks in the model: ${this.bricks.length}.`
            : `Removed ${removedDescriptions[0]}. Bricks in the model: ${this.bricks.length}.`);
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
        this.selection.clear();
        this.selectionShift = null;
        this.orientationLocked = false;
        this.cur = {
            x: brick.x,
            y: brick.y,
            z: brick.z,
            o: brick.o ?? 0,
            dx: brick.dx || 0,
            dy: brick.dy || 0,
            dz: brick.dz || 0,
            g: brick.g || 0,
            a: brick.a || 0,
            step: brick.step || 0,
            ord: brick.ord || 0,
            off: 0,
        };
        return true;
    }

    rotate(axis, dir) {
        if (!this.ensureActiveFromSelection()) {
            return;
        }
        this.selectionShift = null;
        const type = this.typeFor(this.active);
        const centered = isCenteredType(type);
        const old = this.extentsFor({type: this.active, o: this.cur.o}, type);
        this.cur.o = rotateOrientation(this.cur.o ?? 0, axis, dir);
        this.orientationLocked = true;
        const now = this.extentsFor({type: this.active, o: this.cur.o}, type);
        if (centered) {
            const oldW = Math.round(old[0] / S);
            const oldD = Math.round(old[2] / S);
            const newW = Math.round(now[0] / S);
            const newD = Math.round(now[2] / S);
            const cx = 2 * this.cur.x + (oldW % 2);
            const cz = 2 * this.cur.z + (oldD % 2);
            this.cur.x = Math.round((cx - (newW % 2)) / 2);
            this.cur.z = Math.round((cz - (newD % 2)) / 2);
        } else {
            this.cur.x += Math.trunc((old[0] - now[0]) / (2 * S));
            this.cur.z += Math.trunc((old[2] - now[2]) / (2 * S));
        }
        this.settle();
        this.refresh();
        this.announce(`Rotated ${type.label}.`);
    }

    lift(n) {
        if (this.active === null && this.selectionIndices().length) {
            if (!this.translateSelection(0, n, 0)) {
                this.announce('The selected bricks cannot move there.');
            }
            return;
        }
        if (!this.ensureActiveFromSelection()) {
            return;
        }
        this.cur.off += n;
        this.settle();
        this.refresh();
        const moved = this.previewBrick();
        this.announce(`Moved ${this.describeBrick(moved)}.${this.softValid(moved) ? '' : ' It cannot go here.'}`);
    }

    nudge(dx, dz) {
        const turns = ((Math.round(this.theta / (Math.PI / 2)) % 4) + 4) % 4;
        for (let i = 0; i < turns; i++) {
            [dx, dz] = [dz, -dx];
        }
        if (this.active === null && this.selectionIndices().length) {
            if (!this.translateSelection(dx, 0, dz)) {
                this.announce('The selected bricks cannot move there.');
            }
            return;
        }
        if (!this.ensureActiveFromSelection()) {
            return;
        }
        this.cur.x += dx;
        this.cur.z += dz;
        this.cur.off = 0;
        this.settle();
        this.refresh();
        const moved = this.previewBrick();
        this.announce(`Moved ${this.describeBrick(moved)}.${this.softValid(moved) ? '' : ' It cannot go here.'}`);
    }

    pickSame() {
        const indices = this.selectionIndices();
        if (this.active !== null || indices.length !== 1) {
            return;
        }
        const brick = this.bricks[indices[0]];
        const type = this.typeFor(brick.type);
        if (!type || this.remaining(type) < 1) {
            return;
        }
        this.active = brick.type;
        this.selection.clear();
        this.selectionShift = null;
        this.orientationLocked = false;
        this.cur = {
            x: brick.x,
            y: 0,
            z: brick.z,
            o: brick.o ?? 0,
            dx: brick.dx || 0,
            dy: brick.dy || 0,
            dz: brick.dz || 0,
            g: 0,
            a: brick.a || 0,
            step: 0,
            ord: 0,
            off: 0,
        };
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
        const type = this.typeFor(this.active);
        const ext = this.extentsFor({type: this.active, o: this.cur.o});
        const old = {
            x: this.cur.x, y: this.cur.y, z: this.cur.z, o: this.cur.o,
            dx: this.cur.dx, dy: this.cur.dy, dz: this.cur.dz, a: this.cur.a,
        };
        const centered = isCenteredType(type);
        const minX = Math.round((at.x + this.width * S / 2 - ext[0] / 2) / S);
        const minZ = Math.round((at.z + this.depth * S / 2 - ext[2] / 2) / S);
        this.cur.x = minX + (centered ? Math.floor(ext[0] / (2 * S)) : 0);
        this.cur.z = minZ + (centered ? Math.floor(ext[2] / (2 * S)) : 0);
        this.cur.off = 0;
        this.settle();
        if (this.cur.x !== old.x || this.cur.z !== old.z || this.cur.y !== old.y
                || this.cur.o !== old.o || this.cur.dx !== old.dx || this.cur.dy !== old.dy
                || this.cur.dz !== old.dz || (this.cur.a || 0) !== (old.a || 0)) {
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
            if (e.button === 1 || e.button === 2 || (e.button === 0 && e.shiftKey)) {
                this.drag.mode = 'pan';
            }
            return;
        }
        if (this.previewLimit !== null) {
            if (e.button === 1 || e.button === 2 || (e.button === 0 && e.shiftKey)) {
                this.drag.mode = 'pan';
            }
            return;
        }
        if (e.button === 1) {
            this.drag.mode = 'pan';
            return;
        }
        if (e.button === 2) {
            this.drag.mode = this.active !== null ? 'context' : 'pan';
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
                const additive = e.shiftKey || e.ctrlKey || e.metaKey;
                if (additive) {
                    this.selectBrick(hit.index, true);
                    this.drag.mode = 'select';
                    this.refresh();
                    return;
                }
                if (!this.selection.has(hit.index)) {
                    this.selectBrick(hit.index, false);
                }
                const indices = this.selectionIndices();
                if (indices.length > 1) {
                    this.drag.mode = 'group';
                    this.drag.indices = indices;
                    this.drag.start = hit.hit.point.clone();
                    this.drag.plane = new THREE.Plane(new THREE.Vector3(0, 1, 0), -hit.hit.point.y);
                    this.drag.originals = indices.map((i) => ({...this.bricks[i]}));
                    this.drag.before = formatModel(this.bricks);
                    this.drag.lastDx = 0;
                    this.drag.lastDz = 0;
                    this.drag.undoPushed = false;
                } else {
                    this.drag.mode = 'grab';
                    this.drag.index = hit.index;
                    this.drag.point = hit.hit.point.clone();
                }
                this.refresh();
            }
        }
    }

    moveGroupDrag(e) {
        const raycaster = this.aim(e);
        const at = raycaster.ray.intersectPlane(this.drag.plane, new THREE.Vector3());
        if (!at) {
            return;
        }
        const dx = Math.round((at.x - this.drag.start.x) / S);
        const dz = Math.round((at.z - this.drag.start.z) / S);
        if (dx === this.drag.lastDx && dz === this.drag.lastDz) {
            return;
        }
        const moving = new Set(this.drag.indices);
        const originalByIndex = new Map();
        this.drag.indices.forEach((i, n) => originalByIndex.set(i, this.drag.originals[n]));
        const candidate = this.bricks.map((b, i) => {
            if (!moving.has(i)) {
                return b;
            }
            const o = originalByIndex.get(i);
            return {...o, x: o.x + dx, z: o.z + dz};
        });
        for (const i of this.drag.indices) {
            const others = candidate.filter((_, j) => j !== i);
            if (this.collides(candidate[i], others)) {
                return;
            }
        }
        if (!this.allSupported(candidate)) {
            return;
        }
        if (!this.drag.undoPushed) {
            this.undoStack.push(this.drag.before);
            if (this.undoStack.length > 50) {
                this.undoStack.shift();
            }
            this.redoStack = [];
            this.drag.undoPushed = true;
        }
        this.bricks = candidate;
        this.drag.lastDx = dx;
        this.drag.lastDz = dz;
        this.refresh();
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
                const component = this.connectedComponent(this.drag.index);
                if (component.length > 1) {
                    this.selection = new Set(component);
                    this.selectionShift = null;
                    this.drag.mode = 'group';
                    this.drag.indices = component;
                    this.drag.start = this.drag.point.clone();
                    this.drag.plane = new THREE.Plane(new THREE.Vector3(0, 1, 0), -this.drag.point.y);
                    this.drag.originals = component.map((i) => ({...this.bricks[i]}));
                    this.drag.before = formatModel(this.bricks);
                    this.drag.lastDx = 0;
                    this.drag.lastDz = 0;
                    this.drag.undoPushed = false;
                    this.refresh();
                } else if (this.startMoveIndex(this.drag.index)) {
                    this.drag.mode = 'slide';
                } else {
                    this.drag.mode = 'orbit';
                }
            }
        }
        if (this.drag.mode === 'context') {
            this.drag.mode = 'pan';
        }
        if (this.drag.mode === 'slide' || this.drag.mode === 'ghost') {
            this.targetFromEvent(e);
        } else if (this.drag.mode === 'group') {
            this.moveGroupDrag(e);
        } else if (this.drag.mode === 'orbit') {
            this.theta -= (now.x - old.x) * 0.008;
            this.phi = clamp(this.phi - (now.y - old.y) * 0.008, 0.12, 1.5);
            this.requestRender();
        } else if (this.drag.mode === 'pan') {
            this.panBy(now.x - old.x, now.y - old.y);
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
            if (this.active !== null && !this.drag.moved) {
                this.rotate('Y', 1);
            }
        } else if (this.drag?.mode === 'ghost') {
            this.targetFromEvent(e);
            this.place();
        } else if (this.drag?.mode === 'group' || this.drag?.mode === 'select') {
            // Selection and group translation were handled on pointerdown/move.
        } else if (this.drag && !this.drag.moved && e.button === 0) {
            if (this.active !== null) {
                this.targetFromEvent(e);
                this.place();
            } else if (!e.shiftKey && !e.ctrlKey && !e.metaKey) {
                const hit = this.brickAt(e);
                if (!hit) {
                    this.selection.clear();
                    this.selectionShift = null;
                    this.refresh();
                }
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
        if (this.designmode && this.stepsReady) {
            this.syncSteps();
        }
        this.rebuildPlaced();
        this.rebuildOverlay();
        this.updateTray();
        this.updateControls();
        this.updateField();
        this.requestRender();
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
        const shift = this.selectionShift;
        this.bricks.forEach((brick, index) => {
            if (this.previewLimit !== null && (brick.ord || 0) > this.previewLimit) {
                return;
            }
            const shown = shift && this.selection.has(index)
                ? {...brick, x: brick.x + shift.dx, y: brick.y + shift.dy, z: brick.z + shift.dz}
                : brick;
            const model = this.createModel(shown, 'normal');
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
            if (this.selection.has(index) && !box.isEmpty()) {
                this.placed.add(new THREE.Box3Helper(box, 0xff9800));
            }
        });
        this.updateAccessibleBricks();
    }

    rebuildOverlay() {
        this.overlay.clear();
        if (this.config.hint) {
            const hintModel = this.createModel(this.config.hint, 'hint');
            this.overlay.add(hintModel);
        }
        if (this.active !== null && this.previewLimit === null) {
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
        const withSteps = this.designmode && this.stepsMarks && this.stepsMarks.length > 0;
        const bricks = withSteps ? this.bricks : this.bricks.map((b) => ({...b, step: 0, ord: 0}));
        const value = formatModel(bricks);
        if (this.field.value !== value) {
            this.field.value = value;
            this.field.dispatchEvent(new Event('change', {bubbles: true}));
        }
    }

    captureImage(width = 960, height = 720) {
        if (this.selectionShift) {
            this.selectionShift = null;
            this.rebuildPlaced();
        }
        const oldLimit = this.previewLimit;
        if (oldLimit !== null) {
            this.previewLimit = null;
            this.rebuildPlaced();
        }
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
        const target = new THREE.Vector3(
            this.pan.x,
            this.pan.y + Math.min(this.maxheight * P * 0.3, 40),
            this.pan.z
        );
        cam.position.set(
            Math.sin(this.phi) * Math.sin(this.theta),
            Math.cos(this.phi),
            Math.sin(this.phi) * Math.cos(this.theta)
        ).multiplyScalar(this.dist).add(target);
        cam.lookAt(target);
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
        if (oldLimit !== null) {
            this.previewLimit = oldLimit;
            this.rebuildPlaced();
        }
        return url;
    }

    destroy() {
        this.destroyed = true;
        cancelAnimationFrame(this.raf);
        if (this.resizeObserver) {
            this.resizeObserver.disconnect();
            this.resizeObserver = null;
        }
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
                connectors: raw.connectors || [],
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
