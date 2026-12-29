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
 * Server-side isometric drawings of 3D models.
 *
 * Used for question pictures and review/no-JS views. PNG rendering keeps the
 * answer geometry out of the student HTML; SVG remains as a fallback.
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

    /** Largest number of triangles rendered to a PNG. */
    const MAX_PNG_FACES = 80000;

    /** Default maximum PNG width in pixels. */
    const MAX_PNG_WIDTH = 640;

    /** Default maximum PNG height in pixels. */
    const MAX_PNG_HEIGHT = 480;

    /** Width in LDU of the orientation marker rim outside the baseplate. */
    const RIM_MARGIN = 10;

    /** Inset in LDU of the patterned band from the outer rim edge and the plate. */
    const RIM_INSET = 2;

    /**
     * Polygons of the baseplate orientation marker, in plate coordinates.
     *
     * The front edge (z = depth) has amber dashes, the right edge blue ticks,
     * the back edge a solid orange band and the left edge white squares. A red
     * corner block and a white arrow mark the front left.
     *
     * @param int $bw baseplate width in studs
     * @param int $bd baseplate depth in studs
     * @return array[] list of [points (x, z pairs), fill colour]
     */
    protected static function baseplate_shapes(int $bw, int $bd): array {
        $w = $bw * self::STUD_PITCH;
        $d = $bd * self::STUD_PITCH;
        $m = self::RIM_MARGIN;
        $i = self::RIM_INSET;
        $rect = fn(float $x0, float $z0, float $x1, float $z1) => [[$x0, $z0], [$x1, $z0], [$x1, $z1], [$x0, $z1]];
        $shapes = [];
        $shapes[] = [$rect(-$m, -$m, $w + $m, $d + $m), '#455a64'];
        $shapes[] = [$rect(0, -$m + $i, $w, -$i), '#ff7043'];
        for ($x = 0; $x < $w; $x += 30) {
            $shapes[] = [$rect($x, $d + $i, min($x + 20, $w), $d + $m - $i), '#ffc107'];
        }
        for ($z = 0; $z < $d; $z += 10) {
            $shapes[] = [$rect($w + $i, $z, $w + $m - $i, min($z + 3, $d)), '#42a5f5'];
            $shapes[] = [$rect(-$m + $i + 1, $z + 3, -$m + $i + 5, min($z + 7, $d)), '#ffffff'];
        }
        $shapes[] = [$rect(-$m, $d, 0, $d + $m), '#d32f2f'];
        $shapes[] = [[[4, $d + $i], [16, $d + 5], [4, $d + $m - $i]], '#ffffff'];
        return $shapes;
    }

    /**
     * Project a world point to the isometric plane.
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
     * Build projected faces, baseplate and marks for a model.
     *
     * @param model3d $model
     * @param \stdClass[] $types typeno => type with geometry and colour.
     * @param array|null $baseplate [width studs, depth studs]
     * @param array|null $matches response index => answer index, for marks.
     * @return array scene data.
     */
    protected static function build_scene(
        model3d $model,
        array $types,
        ?array $baseplate = null,
        ?array $matches = null
    ): array {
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

        $base = null;
        $basemarks = [];
        if ($baseplate) {
            [$bw, $bd] = $baseplate;
            $w = $bw * self::STUD_PITCH;
            $d = $bd * self::STUD_PITCH;
            foreach (self::baseplate_shapes($bw, $bd) as [$points, $fill]) {
                $pts = [];
                foreach ($points as [$px, $pz]) {
                    [$sx, $sy] = self::project((float) $px, 0.0, (float) $pz);
                    $grow($sx, $sy);
                    $pts[] = [$sx, $sy];
                }
                $basemarks[] = ['points' => $pts, 'fill' => $fill];
            }
            $corners = [[0, 0, 0], [$w, 0, 0], [$w, 0, $d], [0, 0, $d]];
            $pts = [];
            foreach ($corners as [$x, $y, $z]) {
                [$sx, $sy] = self::project($x, $y, $z);
                $grow($sx, $sy);
                $pts[] = [$sx, $sy];
            }
            $base = $pts;
        }

        $light = [0.36, 0.86, 0.53];
        $lightlen = sqrt($light[0] ** 2 + $light[1] ** 2 + $light[2] ** 2);
        $light = [$light[0] / $lightlen, $light[1] / $lightlen, $light[2] / $lightlen];
        $view = [0.5434, 0.6387, 0.5434];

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
            $h = (int) $geom['h'];
            [$m, $t] = model3d::placement_transform($brick, $type);
            $transform = function (array $v) use ($m, $t): array {
                return [
                    $m[0] * $v[0] + $m[1] * $v[1] + $m[2] * $v[2] + $t[0],
                    $m[3] * $v[0] + $m[4] * $v[1] + $m[5] * $v[2] + $t[1],
                    $m[6] * $v[0] + $m[7] * $v[1] + $m[8] * $v[2] + $t[2],
                ];
            };
            $hex = ldrawcolours::get($type->colour ?? '0')['hex'];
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
                    $pts[] = [$sx, $sy];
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
                if ($nlen <= 0.00001) {
                    continue;
                }
                $normal = [$normal[0] / $nlen, $normal[1] / $nlen, $normal[2] / $nlen];
                // LDraw BFC files wind triangles counter-clockwise as seen from outside.
                if ($normal[0] * $view[0] + $normal[1] * $view[1] + $normal[2] * $view[2] <= 0.001) {
                    continue;
                }
                $dot = max(0, $normal[0] * $light[0] + $normal[1] * $light[1] + $normal[2] * $light[2]);
                $shade = 0.68 + 0.32 * $dot;
                $faces[] = [
                    'depth' => $depth / 3,
                    'points' => $pts,
                    'fill' => self::shade_colour($hex, $shade),
                ];
            }
            if ($matches !== null) {
                $centre = $transform([0, (float) $h * self::PLATE_HEIGHT / 2, 0]);
                [$mx, $my] = self::project($centre[0], $centre[1], $centre[2]);
                $grow($mx - 14, $my - 14);
                $grow($mx + 14, $my + 14);
                $marks[] = ['x' => $mx, 'y' => $my, 'correct' => isset($matches[$i])];
            }
        }

        usort($faces, fn($a, $b) => $a['depth'] <=> $b['depth']);
        return [
            'faces' => $faces,
            'base' => $base,
            'basemarks' => $basemarks,
            'marks' => $marks,
            'bounds' => $minx === INF ? null : [$minx, $miny, $maxx, $maxy],
        ];
    }

    /**
     * Draw a model as an isometric SVG.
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
        $scene = self::build_scene($model, $types, $baseplate, $matches);
        if ($scene['bounds'] === null) {
            return '';
        }
        [$minx, $miny, $maxx, $maxy] = $scene['bounds'];
        $pad = 12;
        $vx = $minx - $pad;
        $vy = $miny - $pad;
        $vw = max(1, $maxx - $minx + $pad * 2);
        $vh = max(1, $maxy - $miny + $pad * 2);
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="' . round($vx, 2) . ' ' . round($vy, 2) . ' '
            . round($vw, 2) . ' ' . round($vh, 2) . '" role="img" aria-label="' . s($label) . '" class="brickbuild3d-svg">';
        foreach ($scene['basemarks'] as $mark) {
            $pts = array_map(fn($p) => round($p[0], 2) . ',' . round($p[1], 2), $mark['points']);
            $svg .= '<polygon points="' . implode(' ', $pts) . '" fill="' . $mark['fill'] . '"/>';
        }
        if ($scene['base']) {
            $pts = array_map(fn($p) => round($p[0], 2) . ',' . round($p[1], 2), $scene['base']);
            $svg .= '<polygon points="' . implode(' ', $pts)
                . '" fill="#8fa89a" stroke="#5f7b6e" stroke-width="1"/>';
        }
        foreach ($scene['faces'] as $face) {
            $pts = array_map(fn($p) => round($p[0], 2) . ',' . round($p[1], 2), $face['points']);
            $svg .= '<polygon points="' . implode(' ', $pts) . '" fill="' . $face['fill'] . '" stroke="'
                . $face['fill'] . '" stroke-width="0.6" stroke-linejoin="round"/>';
        }
        foreach ($scene['marks'] as $mark) {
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
     * Draw a model as a PNG image, rasterised on the server.
     *
     * This keeps the answer geometry out of the student page. Returns null if
     * GD is unavailable or the model is too complex, so callers can fall back.
     *
     * @param model3d $model
     * @param \stdClass[] $types typeno => type with geometry and colour.
     * @param array|null $baseplate [width studs, depth studs]
     * @param array|null $matches
     * @param int $maxwidth
     * @param int $maxheight
     * @return string|null PNG bytes, or null on failure.
     */
    public static function render_png(
        model3d $model,
        array $types,
        ?array $baseplate = null,
        ?array $matches = null,
        int $maxwidth = self::MAX_PNG_WIDTH,
        int $maxheight = self::MAX_PNG_HEIGHT
    ): ?string {
        if (!function_exists('imagecreatetruecolor') || !function_exists('imagefilledpolygon')) {
            return null;
        }
        $scene = self::build_scene($model, $types, $baseplate, $matches);
        if ($scene['bounds'] === null || count($scene['faces']) > self::MAX_PNG_FACES) {
            return null;
        }
        [$minx, $miny, $maxx, $maxy] = $scene['bounds'];
        $pad = 14;
        $vw = max(1, $maxx - $minx + $pad * 2);
        $vh = max(1, $maxy - $miny + $pad * 2);
        $ss = 2;
        $fit = min($maxwidth / $vw, $maxheight / $vh, 3);
        $scale = $fit * $ss;
        $docw = max(1, (int) ceil($vw * $scale));
        $doch = max(1, (int) ceil($vh * $scale));
        if ($docw * $doch > ($maxwidth * $ss) * ($maxheight * $ss)) {
            return null;
        }
        $img = imagecreatetruecolor($docw, $doch);
        if (!$img) {
            return null;
        }
        imagesavealpha($img, false);
        $bg = imagecolorallocate($img, 0xdf, 0xe9, 0xf0);
        imagefill($img, 0, 0, $bg);
        $map = function (array $p) use ($minx, $miny, $pad, $scale): array {
            return [
                (int) round(($p[0] - ($minx - $pad)) * $scale),
                (int) round(($p[1] - ($miny - $pad)) * $scale),
            ];
        };
        $colours = [];
        $colour = function (string $hex) use (&$colours, $img): int {
            if (!isset($colours[$hex])) {
                $hex = ltrim($hex, '#');
                $colours[$hex] = imagecolorallocate(
                    $img,
                    (int) hexdec(substr($hex, 0, 2)),
                    (int) hexdec(substr($hex, 2, 2)),
                    (int) hexdec(substr($hex, 4, 2))
                );
            }
            return $colours[$hex];
        };
        foreach ($scene['basemarks'] as $mark) {
            $pts = [];
            foreach ($mark['points'] as $p) {
                [$px, $py] = $map($p);
                $pts[] = $px;
                $pts[] = $py;
            }
            imagefilledpolygon($img, $pts, $colour($mark['fill']));
        }
        if ($scene['base']) {
            $pts = [];
            foreach ($scene['base'] as $p) {
                [$px, $py] = $map($p);
                $pts[] = $px;
                $pts[] = $py;
            }
            imagefilledpolygon($img, $pts, $colour('#8fa89a'));
            imagepolygon($img, $pts, $colour('#5f7b6e'));
        }
        foreach ($scene['faces'] as $face) {
            $pts = [];
            foreach ($face['points'] as $p) {
                [$px, $py] = $map($p);
                $pts[] = $px;
                $pts[] = $py;
            }
            imagefilledpolygon($img, $pts, $colour($face['fill']));
        }
        foreach ($scene['marks'] as $mark) {
            [$mx, $my] = $map([$mark['x'], $mark['y']]);
            $r = (int) max(4, round(10 * $scale));
            imagefilledellipse($img, $mx, $my, $r * 2, $r * 2, $colour($mark['correct'] ? '#2e7d32' : '#c62828'));
            imageellipse($img, $mx, $my, $r * 2, $r * 2, $colour('#ffffff'));
            imagesetthickness($img, max(2, (int) round(2 * $scale)));
            if ($mark['correct']) {
                imageline($img, $mx - $r / 2, $my, $mx - $r / 8, $my + $r / 3, $colour('#ffffff'));
                imageline($img, $mx - $r / 8, $my + $r / 3, $mx + $r / 2, $my - $r / 2, $colour('#ffffff'));
            } else {
                imageline($img, $mx - $r / 3, $my - $r / 3, $mx + $r / 3, $my + $r / 3, $colour('#ffffff'));
                imageline($img, $mx + $r / 3, $my - $r / 3, $mx - $r / 3, $my + $r / 3, $colour('#ffffff'));
            }
            imagesetthickness($img, 1);
        }
        $outw = max(1, (int) round($docw / $ss));
        $outh = max(1, (int) round($doch / $ss));
        $out = imagecreatetruecolor($outw, $outh);
        if (!$out) {
            imagedestroy($img);
            return null;
        }
        imagecopyresampled($out, $img, 0, 0, 0, 0, $outw, $outh, $docw, $doch);
        imagedestroy($img);
        ob_start();
        imagepng($out, null, 6);
        $data = ob_get_clean();
        imagedestroy($out);
        return is_string($data) && $data !== '' ? $data : null;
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
