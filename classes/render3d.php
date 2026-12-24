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

namespace qtype_brickbuild;

/**
 * Server-side isometric SVG drawings of 3D models.
 *
 * Used for drawn question pictures, review, correct answers and no-JS pages,
 * so those do not need WebGL or JavaScript.
 *
 * @package    qtype_brickbuild
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class render3d {
    /** Stud pitch in LDU. */
    const STUD_PITCH = 20;

    /** Plate height in LDU (8 LDU = 1 unit). */
    const PLATE_HEIGHT = 8;

    /**
     * Project a world point to the SVG plane.
     *
     * @param float $x
     * @param float $y
     * @param float $z
     * @return array [sx, sy]
     */
    protected static function project(float $x, float $y, float $z): array {
        return [
            ($x - $z) * 0.8660254,
            ($x + $z) * 0.5 - $y * 0.85,
        ];
    }

    /**
     * Draw a model as an isometric SVG.
     *
     * Each type needs width, depth, height and a colour code, plus either a
     * `geometry` array or geometry loaded by the caller. Geometry arrays have
     * tris, lines, w, d and h as returned by ldraw::get_part().
     *
     * @param model3d $model
     * @param \stdClass[] $types typeno => type with geometry and colour.
     * @param array|null $baseplate [width studs, depth studs] to draw underneath.
     * @param array|null $matches response index => answer index, for review marks.
     * @param string $label accessible label.
     * @return string SVG HTML.
     */
    public static function render(
        model3d $model,
        array $types,
        ?array $baseplate = null,
        ?array $matches = null,
        string $label = ''
    ): string {
        $faces = [];
        $marks = [];
        $minx = INF;
        $miny = INF;
        $maxx = -INF;
        $maxy = -INF;
        $grow = function (float $x, float $y) use (&$minx, &$miny, &$maxx, &$maxy): void {
            $minx = min($minx, $x);
            $miny = min($miny, $y);
            $maxx = max($maxx, $x);
            $maxy = max($maxy, $y);
        };

        $symbols = [];
        $base = '';
        if ($baseplate) {
            [$bw, $bd] = $baseplate;
            $w = $bw * self::STUD_PITCH;
            $d = $bd * self::STUD_PITCH;
            $corners = [[0, 0, 0], [$w, 0, 0], [$w, 0, $d], [0, 0, $d]];
            $pts = [];
            foreach ($corners as [$x, $y, $z]) {
                [$sx, $sy] = self::project($x, $y, $z);
                $grow($sx, $sy);
                $pts[] = round($sx, 2) . ',' . round($sy, 2);
            }
            $base = '<polygon points="' . implode(' ', $pts)
                . '" fill="#8fa89a" stroke="#5f7b6e" stroke-width="1"/>';
        }

        $index = 0;
        foreach ($model->get_bricks() as $i => $brick) {
            $type = $types[$brick['type']] ?? null;
            if (!$type) {
                continue;
            }
            $geom = $type->geometry ?? null;
            if (is_string($geom)) {
                $geom = json_decode($geom, true);
            }
            if (!$geom) {
                continue;
            }
            $w = (int) $geom['w'];
            $d = (int) $geom['d'];
            $rotated = ($brick['r'] % 2 === 1) ? [$d, $w] : [$w, $d];
            $offx = ($brick['x'] + $rotated[0] / 2) * self::STUD_PITCH;
            $offz = ($brick['z'] + $rotated[1] / 2) * self::STUD_PITCH;
            $offy = $brick['y'] * self::PLATE_HEIGHT;
            $angle = $brick['r'] * M_PI / 2;
            $cos = cos($angle);
            $sin = sin($angle);
            $transform = function (array $v) use ($cos, $sin, $offx, $offy, $offz): array {
                $x = $v[0] * $cos + $v[2] * $sin + $offx;
                $z = -$v[0] * $sin + $v[2] * $cos + $offz;
                $y = $v[1] + $offy;
                return [$x, $y, $z];
            };
            $colour = ldrawcolours::get($type->colour ?? '0');
            $hex = $colour['hex'];
            $brickcentre = $transform([0, (float) $geom['h'] * self::PLATE_HEIGHT / 2, 0]);
            $light = [0.36, 0.86, 0.53];
            $lightlen = sqrt($light[0] ** 2 + $light[1] ** 2 + $light[2] ** 2);
            $light = [$light[0] / $lightlen, $light[1] / $lightlen, $light[2] / $lightlen];
            // Direction towards the viewer, normal to the isometric projection plane.
            $view = [0.5434, 0.6387, 0.5434];
            $tris = $geom['tris'] ?? [];
            for ($t = 0; $t + 8 < count($tris); $t += 9) {
                $pts = [];
                $world = [];
                $depth = 0;
                for ($v = 0; $v < 3; $v++) {
                    $p = $transform([$tris[$t + $v * 3], $tris[$t + $v * 3 + 1], $tris[$t + $v * 3 + 2]]);
                    $world[] = $p;
                    [$sx, $sy] = self::project($p[0], $p[1], $p[2]);
                    $grow($sx, $sy);
                    $pts[] = round($sx, 2) . ',' . round($sy, 2);
                    $depth += $p[0] + $p[2] + $p[1] * 1.17647;
                }
                $u = [$world[1][0] - $world[0][0], $world[1][1] - $world[0][1], $world[1][2] - $world[0][2]];
                $v = [$world[2][0] - $world[0][0], $world[2][1] - $world[0][1], $world[2][2] - $world[0][2]];
                $normal = [
                    $u[1] * $v[2] - $u[2] * $v[1],
                    $u[2] * $v[0] - $u[0] * $v[2],
                    $u[0] * $v[1] - $u[1] * $v[0],
                ];
                $nlen = sqrt($normal[0] ** 2 + $normal[1] ** 2 + $normal[2] ** 2);
                if ($nlen > 0.00001) {
                    $normal = [$normal[0] / $nlen, $normal[1] / $nlen, $normal[2] / $nlen];
                }
                $cx = ($world[0][0] + $world[1][0] + $world[2][0]) / 3 - $brickcentre[0];
                $cy = ($world[0][1] + $world[1][1] + $world[2][1]) / 3 - $brickcentre[1];
                $cz = ($world[0][2] + $world[1][2] + $world[2][2]) / 3 - $brickcentre[2];
                if ($normal[0] * $cx + $normal[1] * $cy + $normal[2] * $cz < 0) {
                    $normal = [-$normal[0], -$normal[1], -$normal[2]];
                }
                // Skip faces pointing away from the viewer.
                if ($normal[0] * $view[0] + $normal[1] * $view[1] + $normal[2] * $view[2] <= 0.001) {
                    continue;
                }
                $dot = max(0, $normal[0] * $light[0] + $normal[1] * $light[1] + $normal[2] * $light[2]);
                $shade = 0.68 + 0.32 * $dot;
                $fill = self::shade_colour($hex, $shade);
                $faces[] = [
                    'depth' => $depth / 3,
                    'pts' => implode(' ', $pts),
                    'fill' => $fill,
                    'stroke' => $fill,
                ];
            }
            if ($matches !== null) {
                $centre = $transform([0, (float) $geom['h'] * self::PLATE_HEIGHT / 2, 0]);
                [$mx, $my] = self::project($centre[0], $centre[1], $centre[2]);
                $grow($mx - 14, $my - 14);
                $grow($mx + 14, $my + 14);
                $marks[] = [
                    'x' => $mx,
                    'y' => $my,
                    'correct' => isset($matches[$i]),
                ];
            }
            $index++;
        }

        if ($minx === INF) {
            return '';
        }
        $pad = 12;
        $vx = $minx - $pad;
        $vy = $miny - $pad;
        $vw = max(1, $maxx - $minx + $pad * 2);
        $vh = max(1, $maxy - $miny + $pad * 2);

        usort($faces, fn($a, $b) => $a['depth'] <=> $b['depth']);
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="' . round($vx, 2) . ' ' . round($vy, 2) . ' '
            . round($vw, 2) . ' ' . round($vh, 2) . '" role="img" aria-label="' . s($label) . '" class="brickbuild3d-svg">';
        $svg .= $base;
        foreach ($faces as $face) {
            $svg .= '<polygon points="' . $face['pts'] . '" fill="' . $face['fill'] . '" stroke="' . $face['stroke']
                . '" stroke-width="0.6" stroke-linejoin="round"/>';
        }
        foreach ($marks as $mark) {
            $fill = $mark['correct'] ? '#2e7d32' : '#c62828';
            $svg .= '<circle cx="' . round($mark['x'], 2) . '" cy="' . round($mark['y'], 2)
                . '" r="10" fill="' . $fill . '" stroke="#fff" stroke-width="1.5"/>';
            if ($mark['correct']) {
                $svg .= '<path d="M' . round($mark['x'] - 5, 2) . ',' . round($mark['y'], 2)
                    . ' l3,4 l7,-8" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>';
            } else {
                $svg .= '<path d="M' . round($mark['x'] - 4, 2) . ',' . round($mark['y'] - 4, 2)
                    . ' l8,8 m0,-8 l-8,8" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round"/>';
            }
        }
        $svg .= '</svg>';
        return $svg;
    }

    /**
     * A small drawing of one brick, for swatches and trays.
     *
     * @param array $geometry part geometry array.
     * @param string $colourcode LDraw colour code.
     * @param string $label
     * @return string SVG HTML.
     */
    public static function thumbnail(array $geometry, string $colourcode, string $label = ''): string {
        $type = (object) [
            'colour' => $colourcode,
            'geometry' => $geometry,
            'width' => $geometry['w'],
            'depth' => $geometry['d'],
            'height' => $geometry['h'],
        ];
        $model = new model3d([['type' => 0, 'x' => 0, 'y' => 0, 'z' => 0, 'r' => 0]]);
        return self::render($model, [0 => $type], null, null, $label);
    }

    /**
     * A darker or lighter version of a fill colour.
     *
     * @param string $hex
     * @param float $factor
     * @return string
     */
    protected static function shade_colour(string $hex, float $factor): string {
        $hex = ltrim($hex, '#');
        if (strlen($hex) !== 6) {
            return '#263238';
        }
        $r = min(255, max(0, (int) round(hexdec(substr($hex, 0, 2)) * $factor)));
        $g = min(255, max(0, (int) round(hexdec(substr($hex, 2, 2)) * $factor)));
        $b = min(255, max(0, (int) round(hexdec(substr($hex, 4, 2)) * $factor)));
        return sprintf('#%02x%02x%02x', $r, $g, $b);
    }
}
