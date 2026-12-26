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
 * Web services for the brickbuild question type.
 *
 * @package    qtype_brickbuild
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'qtype_brickbuild_get_preview' => [
        'classname' => \qtype_brickbuild\external\get_preview::class,
        'methodname' => 'execute',
        'description' => 'Drawings of the brick types and the answer model for the preview in the brickbuild question form.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'moodle/question:add, moodle/question:editmine, moodle/question:editall',
    ],
    'qtype_brickbuild_get_preview3d' => [
        'classname' => \qtype_brickbuild\external\get_preview3d::class,
        'methodname' => 'execute',
        'description' => 'Preview, swatches and validation for the 3D brick builder in the question form.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'moodle/question:add, moodle/question:editmine, moodle/question:editall',
    ],
    'qtype_brickbuild_get_parts' => [
        'classname' => \qtype_brickbuild\external\get_parts::class,
        'methodname' => 'execute',
        'description' => 'Part names and thumbnails for the visual 3D brick picker.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'moodle/question:add, moodle/question:editmine, moodle/question:editall',
    ],
    'qtype_brickbuild_search_parts' => [
        'classname' => \qtype_brickbuild\external\search_parts::class,
        'methodname' => 'execute',
        'description' => 'Search the bundled LDraw part catalogue for the 3D brick picker.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'moodle/question:add, moodle/question:editmine, moodle/question:editall',
    ],
];
