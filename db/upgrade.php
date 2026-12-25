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

    return true;
}
