<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Upgrade steps for the brickbuild question type.
 *
 * @package    qtype_brickbuild
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade the brickbuild question type.
 *
 * @param int $oldversion the version being upgraded from.
 * @return bool
 */
function xmldb_qtype_brickbuild_upgrade($oldversion) {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026121802) {
        // Young learners mode, and a guide on the canvas.
        $table = new xmldb_table('qtype_brickbuild_options');
        $fields = [
            new xmldb_field('youngmode', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'answermodel'),
            new xmldb_field('guide', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '0', 'youngmode'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        upgrade_plugin_savepoint(true, 2026121802, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026121803) {
        // Young mode is extra help for any student who needs it, not only young learners.
        $table = new xmldb_table('qtype_brickbuild_options');
        $field = new xmldb_field('youngmode', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'answermodel');
        if ($dbman->field_exists($table, $field)) {
            $dbman->rename_field($table, $field, 'extrahelp');
        }
        $value = get_config('qtype_brickbuild', 'youngmode');
        if ($value !== false) {
            set_config('extrahelp', $value, 'qtype_brickbuild');
            unset_config('youngmode', 'qtype_brickbuild');
        }
        upgrade_plugin_savepoint(true, 2026121803, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026121804) {
        // Shapes from other plugins have keys "component:name", longer than the built-in ones.
        $table = new xmldb_table('qtype_brickbuild_bricks');
        $field = new xmldb_field('shape', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, null, 'typeno');
        $dbman->change_field_precision($table, $field);
        upgrade_plugin_savepoint(true, 2026121804, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122200) {
        // Confetti is thrown by local_confetti, in a style chosen for each question.
        $table = new xmldb_table('qtype_brickbuild_options');
        $field = new xmldb_field('confetti', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null, 'guide');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
            // Existing questions threw confetti like the realistic preset, so they keep it.
            $DB->set_field('qtype_brickbuild_options', 'confetti', 'realistic');
        }
        $field = new xmldb_field('confettitext', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null, 'confetti');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026122200, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122400) {
        // 3D builder mode, baseplate options and 3D brick types.
        $table = new xmldb_table('qtype_brickbuild_options');
        $fields = [
            new xmldb_field('buildermode', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '0', 'questionid'),
            new xmldb_field('platewidth', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '8', 'buildermode'),
            new xmldb_field('platedepth', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '8', 'platewidth'),
            new xmldb_field('maxheight', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '24', 'platedepth'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        $table = new xmldb_table('qtype_brickbuild_3d_bricks');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('questionid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('typeno', XMLDB_TYPE_INTEGER, '3', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('partnumber', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, null);
            $table->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
            $table->add_field('colour', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
            $table->add_field('quantity', XMLDB_TYPE_INTEGER, '3', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('width', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '1');
            $table->add_field('depth', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '1');
            $table->add_field('height', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '3');
            $table->add_field('period', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '4');
            $table->add_field('studs', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('questionid', XMLDB_KEY_FOREIGN, ['questionid'], 'question', ['id']);
            $table->add_index('questionid-typeno', XMLDB_INDEX_UNIQUE, ['questionid', 'typeno']);
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026122400, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122401) {
        // XMLDB does not allow an empty string default on a CHAR NOT NULL field.
        $table = new xmldb_table('qtype_brickbuild_3d_bricks');
        if ($dbman->table_exists($table)) {
            $field = new xmldb_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null, 'partnumber');
            if ($dbman->field_exists($table, $field)) {
                $dbman->change_field_default($table, $field);
            }
        }
        upgrade_plugin_savepoint(true, 2026122401, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122402) {
        // Server-side rendered answer pictures and cleaned 3D code paths.
        upgrade_plugin_savepoint(true, 2026122402, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122403) {
        // WebGL picker thumbnails and cached part geometry.
        upgrade_plugin_savepoint(true, 2026122403, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122404) {
        // Connector metadata and legal-overlap exceptions for axles, wheels and Technic holes.
        upgrade_plugin_savepoint(true, 2026122404, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122405) {
        // Centre connector parts on the grid so axles and wheel sockets align with holes.
        upgrade_plugin_savepoint(true, 2026122405, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122406) {
        // Connector snapping with small sub-grid offsets.
        upgrade_plugin_savepoint(true, 2026122406, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122407) {
        // Temporary multi-selection and permanent brick groups.
        upgrade_plugin_savepoint(true, 2026122407, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122408) {
        // Compact grouped builder toolbar and six-direction shifting.
        upgrade_plugin_savepoint(true, 2026122408, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122409) {
        // Show brick thumbnails in the builder tray.
        upgrade_plugin_savepoint(true, 2026122409, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122410) {
        // Load picker thumbnails independently so one slow part does not block others.
        upgrade_plugin_savepoint(true, 2026122410, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122411) {
        // Bundled geometry for the curated picker catalog.
        upgrade_plugin_savepoint(true, 2026122411, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122412) {
        // Fix picker AJAX queue and canvas resize loop.
        upgrade_plugin_savepoint(true, 2026122412, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122413) {
        // Allow temporary vertical shifting of selected groups.
        upgrade_plugin_savepoint(true, 2026122413, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122414) {
        // Keep connector orientations, allow rim/tyre insertion and pan the 3D view.
        upgrade_plugin_savepoint(true, 2026122414, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122415) {
        // Auto-limit 3D student tray quantities from the answer model.
        $table = new xmldb_table('qtype_brickbuild_options');
        $field = new xmldb_field('autolimit', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'checkpartial');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026122415, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122416) {
        // Hide all 2D-only form settings when the 3D builder is selected.
        upgrade_plugin_savepoint(true, 2026122416, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122417) {
        // Fix auto-limit checkbox lookup for Moodle's advcheckbox markup.
        upgrade_plugin_savepoint(true, 2026122417, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122418) {
        // Guard thumbnail images against invalid cached image values.
        upgrade_plugin_savepoint(true, 2026122418, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122419) {
        // Allow deleting a picked-up brick and re-enable connector auto-alignment when moving.
        upgrade_plugin_savepoint(true, 2026122419, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122420) {
        // Snap connector part footprints to the stud grid so they align with other bricks.
        upgrade_plugin_savepoint(true, 2026122420, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122421) {
        // Match builder connector tolerances to server validation.
        upgrade_plugin_savepoint(true, 2026122421, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122422) {
        // Redesign the teacher tray cards with larger part previews and condensed details.
        upgrade_plugin_savepoint(true, 2026122422, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122423) {
        // Declare the autolimit property on the question class for PHP 8.2+.
        upgrade_plugin_savepoint(true, 2026122423, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122424) {
        // Free connector snapping, connected-component moves and gear meshing.
        upgrade_plugin_savepoint(true, 2026122424, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122425) {
        // Explicit Snap action for two selected parts.
        upgrade_plugin_savepoint(true, 2026122425, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122426) {
        // Allow tyre clearance around coaxial axles, hubs and mountings.
        upgrade_plugin_savepoint(true, 2026122426, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122427) {
        // Make the shared gravity setting visible and toggleable in 3D design mode.
        upgrade_plugin_savepoint(true, 2026122427, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122428) {
        // Axial sliding of mounted connector parts and tolerant grading of slight slides.
        upgrade_plugin_savepoint(true, 2026122428, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122429) {
        // Searchable external LDraw part index in the 3D picker.
        upgrade_plugin_savepoint(true, 2026122429, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122430) {
        // Keyboard and screen-reader accessibility for the 3D builder and picker.
        upgrade_plugin_savepoint(true, 2026122430, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122431) {
        // Combined name and number search with a broader parts index.
        upgrade_plugin_savepoint(true, 2026122431, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122432) {
        // Generalised wheel, tyre, axle and Technic-hole connector metadata for external parts.
        upgrade_plugin_savepoint(true, 2026122432, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122433) {
        // Replace the auto-limit option with a one-shot update button.
        $table = new xmldb_table('qtype_brickbuild_options');
        $field = new xmldb_field('autolimit', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'checkpartial');
        if ($dbman->field_exists($table, $field)) {
            $dbman->drop_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026122433, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122434) {
        // Grade symmetry-equivalent orientations consistently.
        upgrade_plugin_savepoint(true, 2026122434, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122435) {
        // Grade axial slides fairly and render the 3D view on demand.
        upgrade_plugin_savepoint(true, 2026122435, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122436) {
        // Accept only a slight slide along an axle, not a whole stud out of place.
        upgrade_plugin_savepoint(true, 2026122436, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122437) {
        // Mark the baseplate orientation and let the teacher shift the preview view.
        upgrade_plugin_savepoint(true, 2026122437, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122438) {
        // Teacher-defined build order and steps for the student step-by-step view.
        upgrade_plugin_savepoint(true, 2026122438, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122439) {
        // Draw the step-by-step stages with the JavaScript 3D viewer.
        upgrade_plugin_savepoint(true, 2026122439, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122440) {
        // Show the step-by-step view in place of the Build this picture for students.
        upgrade_plugin_savepoint(true, 2026122440, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122441) {
        // Hide the stage slider and buttons when there is only one stage.
        upgrade_plugin_savepoint(true, 2026122441, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122442) {
        // Use the step-by-step view in place of the model to build view in review.
        upgrade_plugin_savepoint(true, 2026122442, 'qtype', 'brickbuild');
    }

    if ($oldversion < 2026122443) {
        // Give the step-by-step view the same width as the builder views.
        upgrade_plugin_savepoint(true, 2026122443, 'qtype', 'brickbuild');
    }

    return true;
}
