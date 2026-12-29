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
 * Step-by-step navigator for a 3D brickbuild model.
 *
 * @module     qtype_brickbuild/steps
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {attach} from 'qtype_brickbuild/builder3d';

/**
 * Wire up a step navigator.
 *
 * @param {string} id element id of the navigator root
 */
export const init = (id) => {
    const root = document.getElementById(id);
    if (!root || root.dataset.initialised) {
        return;
    }
    root.dataset.initialised = '1';
    const viewer = root.querySelector('[data-region="step-viewer"]');
    const range = root.querySelector('[data-region="step-range"]');
    const count = root.querySelector('[data-region="step-count"]');
    const prev = root.querySelector('[data-action="prev"]');
    const next = root.querySelector('[data-action="next"]');
    let builder = null;
    let models = [];
    let labels = [];
    let alts = [];
    let current = 0;
    const show = (index) => {
        const wanted = Number.isFinite(Number(index)) ? Number(index) : 0;
        const total = Math.max(1, models.length);
        current = Math.max(0, Math.min(total - 1, wanted));
        if (builder && models.length) {
            builder.setModel(models[current]);
        }
        if (range) {
            range.value = String(current + 1);
        }
        if (count) {
            count.textContent = labels[current] || '';
        }
        if (viewer && alts[current]) {
            viewer.setAttribute('aria-label', alts[current]);
        }
        if (prev) {
            prev.disabled = current === 0;
        }
        if (next) {
            next.disabled = current === total - 1;
        }
    };
    const showFallback = () => {
        if (viewer) {
            viewer.classList.add('brickbuild3d-fallback');
        }
    };
    if (viewer) {
        try {
            const config = JSON.parse(viewer.dataset.config || '{}');
            config.readonly = true;
            models = Array.isArray(config.models) ? config.models : [];
            labels = Array.isArray(config.labels) ? config.labels : [];
            alts = Array.isArray(config.alts) ? config.alts : [];
            attach(viewer, null, config).then((instance) => {
                if (!instance) {
                    showFallback();
                    return;
                }
                builder = instance;
                const fallback = viewer.querySelector('[data-region="fallback"]');
                if (fallback) {
                    fallback.remove();
                }
                show(current);
            }).catch(showFallback);
        } catch {
            showFallback();
        }
    }
    if (range) {
        range.addEventListener('input', () => show(Number(range.value) - 1));
    }
    if (prev) {
        prev.addEventListener('click', () => show(current - 1));
    }
    if (next) {
        next.addEventListener('click', () => show(current + 1));
    }
    show(0);
};
