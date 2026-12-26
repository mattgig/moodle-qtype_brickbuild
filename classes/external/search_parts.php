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

/**
 * Search the bundled index of LDraw building parts for the teacher picker.
 *
 * @package    qtype_brickbuild
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class search_parts extends external_api {
    /** Most search results returned at once. */
    const MAX_RESULTS = 24;

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'Context of the question being edited'),
            'query' => new external_value(PARAM_RAW_TRIMMED, 'Part name or number to search for'),
        ]);
    }

    /**
     * Search for parts by name, number or category.
     *
     * @param int $contextid
     * @param string $query
     * @return array
     */
    public static function execute(int $contextid, string $query): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'contextid' => $contextid,
            'query' => $query,
        ]);
        $context = \context::instance_by_id($params['contextid']);
        self::validate_context($context);
        $capabilities = ['moodle/question:add', 'moodle/question:editmine', 'moodle/question:editall'];
        if (!has_any_capability($capabilities, $context)) {
            throw new \required_capability_exception($context, 'moodle/question:add', 'nopermissions', '');
        }
        $query = trim((string) $params['query']);
        if ($query === '' || \core_text::strlen($query) > 80) {
            return ['parts' => []];
        }
        $file = __DIR__ . '/../../pregenerated/parts-index.json';
        if (!is_readable($file)) {
            return ['parts' => []];
        }
        $cache = \cache::make('qtype_brickbuild', 'ldraw');
        $cachekey = 'search2_' . sha1($file . '|' . filemtime($file) . '|' . filesize($file) . '|' . $query);
        $cached = $cache->get($cachekey);
        if (is_array($cached)) {
            return ['parts' => $cached];
        }
        $index = json_decode((string) file_get_contents($file), true);
        if (!is_array($index)) {
            return ['parts' => []];
        }
        $needle = \core_text::strtolower($query);
        $tokens = preg_split('/\s+/', $needle);
        $aliases = [
            'figure' => ['figure', 'minifig', 'minidoll'],
            'figures' => ['figure', 'minifig', 'minidoll'],
            'minifig' => ['minifig', 'figure', 'minidoll'],
            'minifigs' => ['minifig', 'figure', 'minidoll'],
            'tyre' => ['tyre', 'tire'],
            'tyres' => ['tyre', 'tire'],
            'tire' => ['tyre', 'tire'],
            'tires' => ['tyre', 'tire'],
            'colour' => ['colour', 'color'],
            'color' => ['colour', 'color'],
        ];
        $groups = [];
        foreach ($tokens as $token) {
            if ($token !== '') {
                $groups[] = $aliases[$token] ?? [$token];
            }
        }
        $matches = [];
        foreach ($index as $item) {
            if (!is_array($item) || count($item) < 2) {
                continue;
            }
            $pn = \core_text::strtolower((string) $item[0]);
            $name = (string) $item[1];
            $cat = (string) ($item[2] ?? '');
            $namelower = \core_text::strtolower($name);
            $haystack = $pn . ' ' . $namelower . ' ' . \core_text::strtolower($cat);
            $ok = true;
            foreach ($groups as $alternatives) {
                $found = false;
                foreach ($alternatives as $alt) {
                    if (strpos($haystack, $alt) !== false) {
                        $found = true;
                        break;
                    }
                }
                if (!$found) {
                    $ok = false;
                    break;
                }
            }
            if (!$ok) {
                continue;
            }
            $aliasprefix = false;
            $aliascontains = false;
            foreach ($groups as $alternatives) {
                foreach ($alternatives as $alt) {
                    if ($alt === $needle) {
                        continue;
                    }
                    if (strpos($namelower, $alt) === 0 || strpos(\core_text::strtolower($cat), $alt) === 0) {
                        $aliasprefix = true;
                    } else if (strpos($namelower, $alt) !== false) {
                        $aliascontains = true;
                    }
                }
            }
            if ($pn === $needle) {
                $score = 0;
            } else if ($namelower === $needle) {
                $score = 1;
            } else if (strpos($namelower, $needle) === 0) {
                $score = 10;
            } else if ($aliasprefix) {
                $score = 12;
            } else if (strpos($pn, $needle) === 0) {
                $score = 20;
            } else if (strpos($namelower, $needle) !== false) {
                $score = 30;
            } else if ($aliascontains) {
                $score = 32;
            } else if (strpos($pn, $needle) !== false) {
                $score = 40;
            } else {
                $score = 50;
            }
            $matches[] = [$score, strlen($name), $pn, $name, $cat];
        }
        usort($matches, fn($a, $b) => [$a[0], $a[1], $a[2]] <=> [$b[0], $b[1], $b[2]]);
        $parts = [];
        foreach (array_slice($matches, 0, self::MAX_RESULTS) as $m) {
            $parts[] = [
                'partnumber' => $m[2],
                'name' => $m[3],
                'category' => $m[4],
            ];
        }
        $cache->set($cachekey, $parts);
        return ['parts' => $parts];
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
                'name' => new external_value(PARAM_TEXT, 'Part name'),
                'category' => new external_value(PARAM_TEXT, 'Part category'),
            ])),
        ]);
    }
}
