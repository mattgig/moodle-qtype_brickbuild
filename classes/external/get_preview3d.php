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
use qtype_brickbuild;
use qtype_brickbuild\ldraw;
use qtype_brickbuild\ldrawcolours;
use qtype_brickbuild\render3d;

global $CFG;
require_once($CFG->dirroot . '/question/type/brickbuild/questiontype.php');

/**
 * Preview, swatches and validation for the 3D brick builder in the edit form.
 *
 * @package    qtype_brickbuild
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_preview3d extends external_api {
    /** Most brick type rows drawn. */
    const MAX_ROWS = 50;

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'Context of the question being edited'),
            'bricks' => new external_multiple_structure(new external_single_structure([
                'typeno' => new external_value(PARAM_INT, 'Row of the brick type in the form'),
                'partnumber' => new external_value(PARAM_RAW_TRIMMED, 'LDraw part number'),
                'colour' => new external_value(PARAM_RAW_TRIMMED, 'LDraw colour code'),
                'quantity' => new external_value(PARAM_INT, 'Number in the tray, 0 for unlimited'),
            ]), 'The 3D brick type rows'),
            'platewidth' => new external_value(PARAM_INT, 'Baseplate width'),
            'platedepth' => new external_value(PARAM_INT, 'Baseplate depth'),
            'maxheight' => new external_value(PARAM_INT, 'Maximum height'),
            'gravity' => new external_value(PARAM_BOOL, 'Whether bricks must be supported'),
            'showgrid' => new external_value(PARAM_BOOL, 'Whether to show grid lines'),
            'gradingmode' => new external_value(PARAM_INT, 'Grading mode'),
            'answermodel' => new external_value(PARAM_RAW_TRIMMED, 'The answer model as typed'),
        ]);
    }

    /**
     * Build preview data.
     *
     * @param int $contextid
     * @param array $bricks
     * @param int $platewidth
     * @param int $platedepth
     * @param int $maxheight
     * @param bool $gravity
     * @param bool $showgrid
     * @param int $gradingmode
     * @param string $answermodel
     * @return array
     */
    public static function execute(
        int $contextid,
        array $bricks,
        int $platewidth,
        int $platedepth,
        int $maxheight,
        bool $gravity,
        bool $showgrid,
        int $gradingmode,
        string $answermodel
    ): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'contextid' => $contextid,
            'bricks' => $bricks,
            'platewidth' => $platewidth,
            'platedepth' => $platedepth,
            'maxheight' => $maxheight,
            'gravity' => $gravity,
            'showgrid' => $showgrid,
            'gradingmode' => $gradingmode,
            'answermodel' => $answermodel,
        ]);
        $context = \context::instance_by_id($params['contextid']);
        self::validate_context($context);
        $capabilities = ['moodle/question:add', 'moodle/question:editmine', 'moodle/question:editall'];
        if (!has_any_capability($capabilities, $context)) {
            throw new \required_capability_exception($context, 'moodle/question:add', 'nopermissions', '');
        }

        $result = ['bricks' => [], 'config' => '', 'modelerror' => ''];
        $types = [];
        $configtypes = [];
        $colours = ldrawcolours::get_colour_options();

        foreach (array_slice($params['bricks'], 0, self::MAX_ROWS) as $row) {
            $typeno = (int) $row['typeno'];
            if ($typeno < 0 || $typeno >= 1000) {
                continue;
            }
            $partnumber = strtolower(trim((string) $row['partnumber']));
            $colour = (string) $row['colour'];
            $quantity = max(0, (int) $row['quantity']);
            $error = '';
            $html = '';
            if (!preg_match('/^[a-z0-9_.-]+$/i', $partnumber) || strlen($partnumber) > 80) {
                $error = get_string('errorpartnumber', 'qtype_brickbuild', $partnumber);
            } else if (!isset($colours[$colour])) {
                $error = get_string('errorcolour', 'qtype_brickbuild');
            } else {
                try {
                    $part = ldraw::get_part($partnumber);
                } catch (\Throwable $e) {
                    $error = get_string('errorpartload', 'qtype_brickbuild', $partnumber);
                }
            }
            if (!$error) {
                $colourinfo = ldrawcolours::get($colour);
                $label = $colourinfo['name'] . ' ' . $part['name'];
                $html = render3d::thumbnail($part, $colour, $label);
                $type = (object) [
                    'typeno' => $typeno,
                    'partnumber' => strtolower($part['partnumber']),
                    'name' => $part['name'],
                    'colour' => $colour,
                    'quantity' => $quantity,
                    'width' => (int) $part['w'],
                    'depth' => (int) $part['d'],
                    'height' => (int) $part['h'],
                    'period' => (int) $part['period'],
                    'studs' => $part['studs'],
                ];
                $types[$typeno] = $type;
                $configtypes[] = [
                    'typeno' => $typeno,
                    'partnumber' => $type->partnumber,
                    'name' => $type->name,
                    'label' => $label,
                    'colour' => $colour,
                    'colorhex' => $colourinfo['hex'],
                    'quantity' => $quantity,
                    'width' => $type->width,
                    'depth' => $type->depth,
                    'height' => $type->height,
                    'period' => $type->period,
                    'studs' => $type->studs,
                    'geometry' => $part,
                ];
            }
            $result['bricks'][] = ['typeno' => $typeno, 'html' => $html, 'error' => $error];
        }

        $width = (int) $params['platewidth'];
        $depth = (int) $params['platedepth'];
        $maxheight = (int) $params['maxheight'];
        if (
            !isset(qtype_brickbuild::get_plate_width_options()[$width])
                || !isset(qtype_brickbuild::get_plate_depth_options()[$depth])
        ) {
            $result['modelerror'] = get_string('errorplate', 'qtype_brickbuild');
            return $result;
        }
        if (!isset(qtype_brickbuild::get_max_height_options()[$maxheight])) {
            $result['modelerror'] = get_string('errormaxheight', 'qtype_brickbuild');
            return $result;
        }
        $answermodel = trim((string) $params['answermodel']);
        if ((int) $params['gradingmode'] !== \qtype_brickbuild_question::GRADING_FREE && $answermodel !== '') {
            $result['modelerror'] = qtype_brickbuild::get_answer_model_error3d(
                $answermodel,
                $types,
                $width,
                $depth,
                $maxheight,
                (bool) $params['gravity']
            ) ?? '';
        }
        $result['config'] = json_encode([
            'platewidth' => $width,
            'platedepth' => $depth,
            'maxheight' => $maxheight,
            'gravity' => (bool) $params['gravity'],
            'showgrid' => (bool) $params['showgrid'],
            'positionmode' => \qtype_brickbuild_question::POSITION_ANYWHERE,
            'gradingmode' => (int) $params['gradingmode'],
            'freebuild' => (int) $params['gradingmode'] === \qtype_brickbuild_question::GRADING_FREE,
            'extrahelp' => false,
            'types' => $configtypes,
            'locked' => [],
            'hint' => null,
            'guide' => [],
        ], JSON_INVALID_UTF8_SUBSTITUTE);
        if ($result['config'] === false) {
            $result['config'] = '{}';
        }
        return $result;
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'bricks' => new external_multiple_structure(new external_single_structure([
                'typeno' => new external_value(PARAM_INT, 'Row of the brick type in the form'),
                'html' => new external_value(PARAM_RAW, 'SVG thumbnail of the brick, empty on error'),
                'error' => new external_value(PARAM_TEXT, 'Why the row cannot be used, or empty'),
            ])),
            'config' => new external_value(PARAM_RAW, 'JSON settings of the 3D builder'),
            'modelerror' => new external_value(PARAM_TEXT, 'What is wrong with the answer model, or empty'),
        ]);
    }
}
