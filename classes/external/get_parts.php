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

namespace qtype_brickbuild\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use qtype_brickbuild\ldraw;
use qtype_brickbuild\ldrawcolours;
use qtype_brickbuild\render3d;

/**
 * Part names and thumbnails for the visual brick picker in the question form.
 *
 * @package    qtype_brickbuild
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_parts extends external_api {
    /** Most parts resolved in one request. */
    const MAX_PARTS = 60;

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'Context of the question being edited'),
            'parts' => new external_multiple_structure(new external_single_structure([
                'partnumber' => new external_value(PARAM_RAW_TRIMMED, 'LDraw part number'),
                'colour' => new external_value(PARAM_RAW_TRIMMED, 'LDraw colour code'),
            ]), 'Parts to draw'),
        ]);
    }

    /**
     * Resolve parts and draw thumbnails.
     *
     * @param int $contextid
     * @param array $parts
     * @return array
     */
    public static function execute(int $contextid, array $parts): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'contextid' => $contextid,
            'parts' => $parts,
        ]);
        $context = \context::instance_by_id($params['contextid']);
        self::validate_context($context);
        $capabilities = ['moodle/question:add', 'moodle/question:editmine', 'moodle/question:editall'];
        if (!has_any_capability($capabilities, $context)) {
            throw new \required_capability_exception($context, 'moodle/question:add', 'nopermissions', '');
        }
        $colours = ldrawcolours::get_colour_options();
        $result = [];
        foreach (array_slice($params['parts'], 0, self::MAX_PARTS) as $row) {
            $partnumber = strtolower(trim((string) $row['partnumber']));
            $colour = (string) $row['colour'];
            $item = [
                'partnumber' => $partnumber,
                'colour' => $colour,
                'name' => '',
                'html' => '',
                'error' => '',
            ];
            if (!preg_match('/^[a-z0-9_.-]+$/i', $partnumber) || strlen($partnumber) > 80) {
                $item['error'] = get_string('errorpartnumber', 'qtype_brickbuild', $partnumber);
                $result[] = $item;
                continue;
            }
            if (!isset($colours[$colour])) {
                $item['error'] = get_string('errorcolour', 'qtype_brickbuild');
                $result[] = $item;
                continue;
            }
            try {
                $part = ldraw::get_part($partnumber);
                $colourinfo = ldrawcolours::get($colour);
                $label = $colourinfo['name'] . ' ' . $part['name'];
                $item['name'] = $part['name'];
                $item['html'] = render3d::thumbnail($part, $colour, $label);
            } catch (\Throwable $e) {
                $item['error'] = get_string('errorpartload', 'qtype_brickbuild', $partnumber);
            }
            $result[] = $item;
        }
        return ['parts' => $result];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'parts' => new external_multiple_structure(new external_single_structure([
                'partnumber' => new external_value(PARAM_RAW, 'LDraw part number'),
                'colour' => new external_value(PARAM_RAW, 'LDraw colour code'),
                'name' => new external_value(PARAM_TEXT, 'Part name'),
                'html' => new external_value(PARAM_RAW, 'SVG thumbnail'),
                'error' => new external_value(PARAM_TEXT, 'Why the part could not be loaded, or empty'),
            ])),
        ]);
    }
}
