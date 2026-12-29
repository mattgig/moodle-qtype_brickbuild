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
 * A 3D model: a response, or the answer a question wants.
 *
 * As a string a model is "type:x,y,z,r" for each brick, separated by
 * semicolons, where type is the typeno of the brick type, x and z are stud
 * positions from the front-left of the baseplate, y is the height in eighth
 * LDU units (8 LDU is one plate height), and r is the rotation in quarter
 * turns. The canonical string lists bricks by y, x, z, type and rotation.
 *
 * @package    qtype_brickbuild
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class model3d {
    /** Reason a brick was left out: its type is not in the question. */
    const REJECT_TYPE = 'type';
    /** Reason a brick was left out: it is not all on the baseplate. */
    const REJECT_BOUNDS = 'bounds';
    /** Reason a brick was left out: it is where another brick is. */
    const REJECT_OVERLAP = 'overlap';
    /** Reason a brick was left out: there are no more of its type. */
    const REJECT_QUANTITY = 'quantity';
    /** Reason a brick was left out: it is not supported. */
    const REJECT_SUPPORT = 'support';

    /** Most bricks a model can have, whatever the baseplate. */
    const MAX_BRICKS = 400;

    /** Stud pitch in LDU. */
    const STUD_PITCH = 20;

    /** Plate height in LDU. */
    const PLATE_HEIGHT = 8;

    /** Maximum offset difference in LDU accepted along or across a connector part when matching. */
    const MATCH_OFFSET_TOLERANCE = 10.0;

    /** @var array[] bricks, each ['type','x','y','z','o']. */
    protected $bricks = [];

    /** @var array[]|null the 24 quarter-turn orientations. */
    protected static $orientations = null;

    /** @var array<string,int>|null matrix key => orientation index. */
    protected static $orientationindex = null;

    /**
     * Multiply two 3x3 matrices.
     *
     * @param int[] $a
     * @param int[] $b
     * @return int[]
     */
    public static function matrix_mul(array $a, array $b): array {
        $r = array_fill(0, 9, 0);
        for ($i = 0; $i < 3; $i++) {
            for ($j = 0; $j < 3; $j++) {
                for ($k = 0; $k < 3; $k++) {
                    $r[$i * 3 + $j] += $a[$i * 3 + $k] * $b[$k * 3 + $j];
                }
            }
        }
        return $r;
    }

    /**
     * Rotation matrix for 90 degrees about an axis.
     *
     * @param string $axis X, Y or Z.
     * @param int $dir 1 or -1.
     * @return int[]
     */
    public static function axis_matrix(string $axis, int $dir): array {
        $dir = $dir >= 0 ? 1 : -1;
        if ($axis === 'X') {
            return $dir > 0 ? [1, 0, 0, 0, 0, -1, 0, 1, 0] : [1, 0, 0, 0, 0, 1, 0, -1, 0];
        }
        if ($axis === 'Z') {
            return $dir > 0 ? [0, -1, 0, 1, 0, 0, 0, 0, 1] : [0, 1, 0, -1, 0, 0, 0, 0, 1];
        }
        return $dir > 0 ? [0, 0, 1, 0, 1, 0, -1, 0, 0] : [0, 0, -1, 0, 1, 0, 1, 0, 0];
    }

    /**
     * The 24 orientations, with the four pure Y rotations first.
     *
     * @return array[] list of 3x3 matrices.
     */
    public static function orientations(): array {
        if (self::$orientations !== null) {
            return self::$orientations;
        }
        $perms = [[0, 1, 2], [0, 2, 1], [1, 0, 2], [1, 2, 0], [2, 0, 1], [2, 1, 0]];
        $all = [];
        foreach ($perms as $p) {
            foreach ([-1, 1] as $s0) {
                foreach ([-1, 1] as $s1) {
                    foreach ([-1, 1] as $s2) {
                        $m = array_fill(0, 9, 0);
                        $m[$p[0]] = $s0;
                        $m[3 + $p[1]] = $s1;
                        $m[6 + $p[2]] = $s2;
                        $det = $m[0] * ($m[4] * $m[8] - $m[5] * $m[7])
                            - $m[1] * ($m[3] * $m[8] - $m[5] * $m[6])
                            + $m[2] * ($m[3] * $m[7] - $m[4] * $m[6]);
                        if ($det === 1) {
                            $all[implode(',', $m)] = $m;
                        }
                    }
                }
            }
        }
        ksort($all, SORT_STRING);
        $ident = [1, 0, 0, 0, 1, 0, 0, 0, 1];
        $y = self::axis_matrix('Y', 1);
        $y2 = self::matrix_mul($y, $y);
        $y3 = self::matrix_mul($y2, $y);
        $pure = [$ident, $y, $y2, $y3];
        $list = [];
        $index = [];
        foreach ($pure as $m) {
            $key = implode(',', $m);
            if (!isset($index[$key])) {
                $index[$key] = count($list);
                $list[] = $m;
            }
        }
        foreach ($all as $key => $m) {
            if (!isset($index[$key])) {
                $index[$key] = count($list);
                $list[] = $m;
            }
        }
        self::$orientations = $list;
        self::$orientationindex = $index;
        return $list;
    }

    /**
     * Matrix for an orientation index.
     *
     * @param int $o
     * @return int[]
     */
    public static function orientation_matrix(int $o): array {
        $all = self::orientations();
        $o = (($o % count($all)) + count($all)) % count($all);
        return $all[$o];
    }

    /**
     * Index of a matrix, or null if not a signed axis rotation.
     *
     * @param int[] $m
     * @return int|null
     */
    public static function orientation_index(array $m): ?int {
        self::orientations();
        $key = implode(',', $m);
        return self::$orientationindex[$key] ?? null;
    }

    /**
     * Rotate an orientation about a world axis.
     *
     * @param int $o
     * @param string $axis
     * @param int $dir
     * @return int
     */
    public static function rotate_orientation(int $o, string $axis, int $dir): int {
        $m = self::matrix_mul(self::axis_matrix($axis, $dir), self::orientation_matrix($o));
        return self::orientation_index($m) ?? $o;
    }

    /**
     * Normalise an orientation, keeping the old Y-axis period rule.
     *
     * @param int $o
     * @param \stdClass $type
     * @return int
     */
    public static function normalise_orientation(int $o, \stdClass $type): int {
        $o = (($o % 24) + 24) % 24;
        if ($o < 4 && empty(connectors::ports_for_type($type))) {
            $period = max(1, (int) ($type->period ?? 4));
            return $o % $period;
        }
        return $o;
    }

    /**
     * World-space width, height and depth in LDU for a brick and orientation.
     *
     * @param array $brick
     * @param \stdClass $type
     * @return array [width, height, depth]
     */
    public static function brick_extents(array $brick, \stdClass $type): array {
        $m = self::orientation_matrix((int) $brick['o']);
        $base = [(int) $type->width * self::STUD_PITCH, (int) $type->height * self::PLATE_HEIGHT,
            (int) $type->depth * self::STUD_PITCH];
        $out = [];
        for ($i = 0; $i < 3; $i++) {
            $sum = 0;
            for ($j = 0; $j < 3; $j++) {
                $sum += abs($m[$i * 3 + $j]) * $base[$j];
            }
            $out[$i] = $sum;
        }
        return $out;
    }

    /**
     * World-space minimum corner of the rotated nominal part box.
     *
     * @param float $wldu
     * @param float $dldu
     * @param float $hldu
     * @param int $o
     * @return array [x, y, z] minima
     */
    public static function rotated_min(float $wldu, float $dldu, float $hldu, int $o): array {
        $m = self::orientation_matrix($o);
        $lo = [-$wldu / 2, 0.0, -$dldu / 2];
        $hi = [$wldu / 2, $hldu, $dldu / 2];
        $out = [];
        for ($i = 0; $i < 3; $i++) {
            $sum = 0;
            for ($j = 0; $j < 3; $j++) {
                $c = $m[$i * 3 + $j];
                $sum += $c >= 0 ? $c * $lo[$j] : $c * $hi[$j];
            }
            $out[$i] = $sum;
        }
        return $out;
    }

    /**
     * Make a model from bricks.
     *
     * @param array[] $bricks each ['type','x','y','z','r'] with optional step and ord.
     */
    public function __construct(array $bricks = []) {
        foreach ($bricks as $brick) {
            $this->bricks[] = [
                'type' => (int) $brick['type'],
                'x' => (int) $brick['x'],
                'y' => (int) $brick['y'],
                'z' => (int) $brick['z'],
                'o' => ((int) ($brick['o'] ?? $brick['r'] ?? 0) % 24 + 24) % 24,
                'dx' => (int) ($brick['dx'] ?? 0),
                'dy' => (int) ($brick['dy'] ?? 0),
                'dz' => (int) ($brick['dz'] ?? 0),
                'g' => (int) ($brick['g'] ?? 0),
                'a' => (((int) ($brick['a'] ?? 0) % 36000) + 36000) % 36000,
                'step' => max(0, (int) ($brick['step'] ?? 0)),
                'ord' => max(0, (int) ($brick['ord'] ?? 0)),
            ];
        }
        usort($this->bricks, [self::class, 'compare']);
    }

    /**
     * Order bricks by height, x, z, type, orientation.
     *
     * @param array $a
     * @param array $b
     * @return int
     */
    protected static function compare(array $a, array $b): int {
        return [
            $a['y'], $a['x'], $a['z'], $a['type'], $a['o'], $a['dx'], $a['dy'], $a['dz'],
            $a['a'] ?? 0, $a['step'] ?? 0, $a['ord'] ?? 0,
        ] <=> [
            $b['y'], $b['x'], $b['z'], $b['type'], $b['o'], $b['dx'], $b['dy'], $b['dz'],
            $b['a'] ?? 0, $b['step'] ?? 0, $b['ord'] ?? 0,
        ];
    }

    /**
     * Read a model from its string.
     *
     * @param string|null $value
     * @param int $maxbricks
     * @return self
     */
    public static function parse(?string $value, int $maxbricks = self::MAX_BRICKS): self {
        $bricks = [];
        $value = trim((string) $value);
        if ($value === '') {
            return new self();
        }
        foreach (array_slice(explode(';', $value, $maxbricks + 1), 0, $maxbricks) as $part) {
            $pattern = '/^(\d{1,3}):(\d{1,3}),(\d{1,3}),(\d{1,3}),(\d{1,2})'
                . '(?:,(-?\d{1,4}),(-?\d{1,4}),(-?\d{1,4})'
                . '(?:,(\d{1,4})(?:,(-?\d{1,5})(?:,(\d{1,4})(?:,(\d{1,4}))?)?)?)?)?$/';
            if (preg_match($pattern, trim($part), $matches)) {
                $o = (int) $matches[5];
                if ($o >= 24) {
                    continue;
                }
                $bricks[] = [
                    'type' => (int) $matches[1],
                    'x' => (int) $matches[2],
                    'y' => (int) $matches[3],
                    'z' => (int) $matches[4],
                    'o' => $o,
                    'dx' => (int) ($matches[6] ?? 0),
                    'dy' => (int) ($matches[7] ?? 0),
                    'dz' => (int) ($matches[8] ?? 0),
                    'g' => (int) ($matches[9] ?? 0),
                    'a' => ((((int) ($matches[10] ?? 0)) % 36000) + 36000) % 36000,
                    'step' => max(0, (int) ($matches[11] ?? 0)),
                    'ord' => max(0, (int) ($matches[12] ?? 0)),
                ];
            }
        }
        return new self($bricks);
    }

    /**
     * Canonical string of the model.
     *
     * @param bool $withgroups whether to include brick groups in the string
     * @return string
     */
    public function to_string(bool $withgroups = true): string {
        return implode(';', array_map(function ($brick) use ($withgroups) {
            $text = "{$brick['type']}:{$brick['x']},{$brick['y']},{$brick['z']},{$brick['o']}";
            $a = (int) ($brick['a'] ?? 0);
            $step = (int) ($brick['step'] ?? 0);
            $ord = (int) ($brick['ord'] ?? 0);
            if ($brick['dx'] || $brick['dy'] || $brick['dz'] || ($withgroups && $brick['g']) || $a || $step || $ord) {
                $text .= ",{$brick['dx']},{$brick['dy']},{$brick['dz']}";
                if (($withgroups && $brick['g']) || $a || $step || $ord) {
                    $text .= ',' . ($withgroups ? $brick['g'] : 0);
                    if ($a || $step || $ord) {
                        $text .= ",{$a}";
                        if ($step || $ord) {
                            $text .= ",{$step},{$ord}";
                        }
                    }
                }
            }
            return $text;
        }, $this->bricks));
    }

    /**
     * The construction stages for the student step-by-step view.
     *
     * Bricks with a step number appear from that stage onwards, in the
     * teacher's order (ord). The complete model is always the last stage.
     *
     * @return model3d[] stages, or empty if no brick has a step.
     */
    public function stages(): array {
        $steps = [];
        foreach ($this->bricks as $brick) {
            $step = (int) ($brick['step'] ?? 0);
            if ($step > 0) {
                $steps[$step] = true;
            }
        }
        if (!$steps) {
            return [];
        }
        ksort($steps);
        $stages = [];
        $shown = 0;
        foreach (array_keys($steps) as $step) {
            $subset = [];
            foreach ($this->bricks as $brick) {
                $bstep = (int) ($brick['step'] ?? 0);
                if ($bstep > 0 && $bstep <= $step) {
                    $subset[] = $brick;
                }
            }
            if (count($subset) > $shown) {
                $stages[] = new self($subset);
                $shown = count($subset);
            }
        }
        if ($shown < count($this->bricks)) {
            $stages[] = new self($this->bricks);
        }
        return $stages;
    }

    /**
     * The bricks, in canonical order.
     *
     * @return array[]
     */
    public function get_bricks(): array {
        return $this->bricks;
    }

    /**
     * Number of bricks.
     *
     * @return int
     */
    public function count(): int {
        return count($this->bricks);
    }

    /**
     * Count bricks by type.
     *
     * @return array typeno => count.
     */
    public function count_by_type(): array {
        $counts = [];
        foreach ($this->bricks as $brick) {
            $counts[$brick['type']] = ($counts[$brick['type']] ?? 0) + 1;
        }
        ksort($counts);
        return $counts;
    }

    /**
     * World-space width, height and depth of a brick with its orientation.
     *
     * @param array $brick
     * @param \stdClass $type
     * @return array [width, height, depth]
     */
    protected static function extents(array $brick, \stdClass $type): array {
        return self::brick_extents($brick, $type);
    }

    /**
     * Local-to-world translation for a placed brick.
     *
     * Connector parts are centred in X/Z; ordinary parts use the minimum corner.
     *
     * @param array $brick
     * @param \stdClass $type
     * @return array [orientation matrix, translation]
     */
    public static function placement_transform(array $brick, \stdClass $type): array {
        $o = (int) ($brick['o'] ?? 0);
        $m = self::orientation_matrix($o);
        $ext = self::brick_extents(['type' => $brick['type'], 'o' => $o], $type);
        $min = self::rotated_min(
            (int) $type->width * self::STUD_PITCH,
            (int) $type->depth * self::STUD_PITCH,
            (int) $type->height * self::PLATE_HEIGHT,
            $o
        );
        if (connectors::is_centered($type)) {
            $kx = (int) floor($ext[0] / (2 * self::STUD_PITCH));
            $kz = (int) floor($ext[2] / (2 * self::STUD_PITCH));
            $x0 = ($brick['x'] - $kx) * self::STUD_PITCH;
            $z0 = ($brick['z'] - $kz) * self::STUD_PITCH;
        } else {
            $x0 = $brick['x'] * self::STUD_PITCH;
            $z0 = $brick['z'] * self::STUD_PITCH;
        }
        $x0 += (int) ($brick['dx'] ?? 0);
        $z0 += (int) ($brick['dz'] ?? 0);
        $y0 = $brick['y'] * self::PLATE_HEIGHT + (int) ($brick['dy'] ?? 0);
        $t = [$x0 - $min[0], $y0 - $min[1], $z0 - $min[2]];
        $spin = (int) ($brick['a'] ?? 0);
        if ($spin) {
            $pivot = [0.0, (int) $type->height * self::PLATE_HEIGHT / 2, 0.0];
            foreach (connectors::ports_for_type($type) as $port) {
                if (($port['kind'] ?? '') === 'gear') {
                    $pivot = [(float) $port['point'][0], (float) $port['point'][1], (float) $port['point'][2]];
                    break;
                }
            }
            $rad = $spin / 100.0 * M_PI / 180.0;
            $c = cos($rad);
            $s = sin($rad);
            $rz = [$c, -$s, 0.0, $s, $c, 0.0, 0.0, 0.0, 1.0];
            $newm = self::matrix_mul($m, $rz);
            $mp = [
                $m[0] * $pivot[0] + $m[1] * $pivot[1] + $m[2] * $pivot[2],
                $m[3] * $pivot[0] + $m[4] * $pivot[1] + $m[5] * $pivot[2],
                $m[6] * $pivot[0] + $m[7] * $pivot[1] + $m[8] * $pivot[2],
            ];
            $mnp = [
                $newm[0] * $pivot[0] + $newm[1] * $pivot[1] + $newm[2] * $pivot[2],
                $newm[3] * $pivot[0] + $newm[4] * $pivot[1] + $newm[5] * $pivot[2],
                $newm[6] * $pivot[0] + $newm[7] * $pivot[1] + $newm[8] * $pivot[2],
            ];
            $t = [
                $t[0] + $mp[0] - $mnp[0],
                $t[1] + $mp[1] - $mnp[1],
                $t[2] + $mp[2] - $mnp[2],
            ];
            $m = $newm;
        }
        return [$m, $t];
    }

    /**
     * World AABB of a brick.
     *
     * @param array $brick
     * @param \stdClass $type
     * @return array [x0, x1, y0, y1, z0, z1]
     */
    protected static function aabb(array $brick, \stdClass $type): array {
        [$w, $h, $d] = self::extents($brick, $type);
        if (connectors::is_centered($type)) {
            $kx = (int) floor($w / (2 * self::STUD_PITCH));
            $kz = (int) floor($d / (2 * self::STUD_PITCH));
            $x0 = ($brick['x'] - $kx) * self::STUD_PITCH;
            $z0 = ($brick['z'] - $kz) * self::STUD_PITCH;
        } else {
            $x0 = $brick['x'] * self::STUD_PITCH;
            $z0 = $brick['z'] * self::STUD_PITCH;
        }
        $x0 += (int) ($brick['dx'] ?? 0);
        $z0 += (int) ($brick['dz'] ?? 0);
        $y0 = $brick['y'] * self::PLATE_HEIGHT + (int) ($brick['dy'] ?? 0);
        return [$x0, $x0 + $w, $y0, $y0 + $h, $z0, $z0 + $d];
    }

    /**
     * Whether two brick AABBs overlap in X/Z.
     *
     * @param array $a
     * @param array $b
     * @return bool
     */
    protected static function xz_overlap(array $a, array $b): bool {
        return $a[0] < $b[1] - 0.001 && $b[0] < $a[1] - 0.001
            && $a[4] < $b[5] - 0.001 && $b[4] < $a[5] - 0.001;
    }

    /**
     * Check the model against a question and keep the bricks that could be there.
     *
     * @param \stdClass[] $types typeno => type, with width, depth, height, period, studs, quantity.
     * @param int $width baseplate width in studs.
     * @param int $depth baseplate depth in studs.
     * @param int $maxheight maximum height in 8-LDU units.
     * @param bool $gravity whether bricks must be supported from the baseplate.
     * @return array [kept model, [[brick, reason], ...]].
     */
    public function clean(array $types, int $width, int $depth, int $maxheight, bool $gravity): array {
        $placed = [];
        $rejected = [];
        $used = [];
        foreach ($this->bricks as $brick) {
            $type = $types[$brick['type']] ?? null;
            $reason = null;
            $norm = $brick;
            if (!$type) {
                $reason = self::REJECT_TYPE;
            } else {
                $norm['o'] = self::normalise_orientation((int) $brick['o'], $type);
                $box = self::aabb($norm, $type);
                if (
                    $box[0] < -0.001 || $box[4] < -0.001 || $box[2] < -0.001
                        || $box[1] > $width * self::STUD_PITCH + 0.001
                        || $box[5] > $depth * self::STUD_PITCH + 0.001
                        || $box[3] > $maxheight * self::PLATE_HEIGHT + 0.001
                ) {
                    $reason = self::REJECT_BOUNDS;
                } else if ($this->overlaps($norm, $type, $placed, $types)) {
                    $reason = self::REJECT_OVERLAP;
                } else if ((int) $type->quantity > 0 && ($used[$norm['type']] ?? 0) >= (int) $type->quantity) {
                    $reason = self::REJECT_QUANTITY;
                }
            }
            if ($reason) {
                $rejected[] = [$brick, $reason];
                continue;
            }
            $used[$norm['type']] = ($used[$norm['type']] ?? 0) + 1;
            $placed[] = $norm;
        }
        if ($gravity) {
            [$placed, $unsupported] = $this->supported_only($placed, $types, $width, $depth);
            foreach ($unsupported as $brick) {
                $rejected[] = [$brick, self::REJECT_SUPPORT];
            }
        }
        return [new self($placed), $rejected];
    }

    /**
     * Whether a brick overlaps any placed brick.
     *
     * @param array $brick
     * @param \stdClass $type
     * @param array[] $placed
     * @param \stdClass[] $types
     * @return bool
     */
    protected function overlaps(array $brick, \stdClass $type, array $placed, array $types): bool {
        $a = self::aabb($brick, $type);
        foreach ($placed as $other) {
            $otype = $types[$other['type']];
            $b = self::aabb($other, $otype);
            $overlap = $a[0] < $b[1] - 0.001 && $b[0] < $a[1] - 0.001
                && $a[2] < $b[3] - 0.001 && $b[2] < $a[3] - 0.001
                && $a[4] < $b[5] - 0.001 && $b[4] < $a[5] - 0.001;
            if ($overlap && !connectors::allows_overlap($brick, $type, $other, $otype)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether one brick rests on top of another.
     *
     * @param array $low
     * @param \stdClass $lowtype
     * @param array $high
     * @param \stdClass $hightype
     * @return bool
     */
    protected static function rests_on(array $low, \stdClass $lowtype, array $high, \stdClass $hightype): bool {
        $a = self::aabb($low, $lowtype);
        $b = self::aabb($high, $hightype);
        if (!self::xz_overlap($a, $b)) {
            return false;
        }
        $top = $a[3];
        $bottom = $b[2];
        return $bottom >= $top - 0.001 && ($bottom - $top) < self::PLATE_HEIGHT - 0.001;
    }

    /**
     * Keep bricks connected to the baseplate through studs below them.
     *
     * @param array[] $bricks
     * @param \stdClass[] $types
     * @param int $width
     * @param int $depth
     * @return array [supported, unsupported]
     */
    protected function supported_only(array $bricks, array $types, int $width, int $depth): array {
        $supported = [];
        do {
            $changed = false;
            foreach ($bricks as $i => $brick) {
                if (isset($supported[$i])) {
                    continue;
                }
                if (self::aabb($brick, $types[$brick['type']])[2] <= 0.001) {
                    $supported[$i] = true;
                    $changed = true;
                    continue;
                }
                foreach ($bricks as $j => $other) {
                    if (!isset($supported[$j])) {
                        continue;
                    }
                    if (
                        self::rests_on($other, $types[$other['type']], $brick, $types[$brick['type']])
                            || connectors::supports_connection($other, $types[$other['type']], $brick, $types[$brick['type']])
                    ) {
                        $supported[$i] = true;
                        $changed = true;
                        break;
                    }
                }
            }
        } while ($changed);
        $yes = [];
        $no = [];
        foreach ($bricks as $i => $brick) {
            if (isset($supported[$i])) {
                $yes[] = $brick;
            } else {
                $no[] = $brick;
            }
        }
        return [$yes, $no];
    }

    /**
     * Local rotations that leave a part looking the same.
     *
     * @param \stdClass $type
     * @return array[]
     */
    protected static function local_symmetry_group(\stdClass $type): array {
        $ports = connectors::ports_for_type($type);
        $name = (string) ($type->name ?? '');
        $hasgear = false;
        $hastyre = false;
        $hasaxlemale = false;
        $hasaxlefemale = false;
        foreach ($ports as $port) {
            if ($port['kind'] === 'gear') {
                $hasgear = true;
            } else if ($port['kind'] === 'tyre') {
                $hastyre = true;
            } else if ($port['kind'] === 'axle') {
                if ($port['role'] === 'male') {
                    $hasaxlemale = true;
                } else {
                    $hasaxlefemale = true;
                }
            }
        }
        $identity = [1, 0, 0, 0, 1, 0, 0, 0, 1];
        if ($hasaxlemale) {
            $plain = preg_match('/\bAxle\b/i', $name)
                && !preg_match('/\b(Stop|Joints?|Notched|Threaded|Limit|CV|Wobble|Pin)\b/i', $name);
            if (!$plain) {
                return [];
            }
            $x = self::axis_matrix('X', 1);
            $x2 = self::matrix_mul($x, $x);
            $x3 = self::matrix_mul($x2, $x);
            $y = self::axis_matrix('Y', 1);
            $y180 = self::matrix_mul($y, $y);
            $group = [$identity, $x, $x2, $x3];
            foreach ([$identity, $x, $x2, $x3] as $rotation) {
                $group[] = self::matrix_mul($y180, $rotation);
            }
            return $group;
        }
        $iswheellike = preg_match('/^(Wheel|Rim|Tyre|Tire)\b/i', $name);
        if ($hastyre || $hasgear || $iswheellike) {
            return [];
        }
        if (!$ports || $hasaxlefemale) {
            $period = max(1, min(4, (int) ($type->period ?? 4)));
            if ($period >= 4) {
                return [];
            }
            $y = self::axis_matrix('Y', 1);
            $y2 = self::matrix_mul($y, $y);
            if ($period === 1) {
                $y3 = self::matrix_mul($y2, $y);
                return [$identity, $y, $y2, $y3];
            }
            return [$identity, $y2];
        }
        return [];
    }

    /**
     * Canonical orientation within a part's local symmetry group.
     *
     * @param int $o
     * @param array[] $group
     * @return int
     */
    protected static function canonical_orientation(int $o, array $group): int {
        if (!$group) {
            return $o;
        }
        $m = self::orientation_matrix($o);
        $best = $o;
        foreach ($group as $symmetry) {
            $index = self::orientation_index(self::matrix_mul($m, $symmetry));
            if ($index !== null && $index < $best) {
                $best = $index;
            }
        }
        return $best;
    }

    /**
     * Effective world-space anchor of a brick in LDU.
     *
     * @param array $brick
     * @return float[]
     */
    protected static function world_position(array $brick): array {
        return [
            (int) $brick['x'] * self::STUD_PITCH + (int) ($brick['dx'] ?? 0),
            (int) $brick['y'] * self::PLATE_HEIGHT + (int) ($brick['dy'] ?? 0),
            (int) $brick['z'] * self::STUD_PITCH + (int) ($brick['dz'] ?? 0),
        ];
    }

    /**
     * World axis along which a connector part can legally slide, or null.
     *
     * @param array $brick
     * @param \stdClass|null $type
     * @return float[]|null
     */
    protected static function sliding_axis(array $brick, ?\stdClass $type): ?array {
        if (!$type) {
            return null;
        }
        $name = (string) ($type->name ?? '');
        $part = strtolower((string) ($type->partnumber ?? ''));
        if (preg_match('/^Technic\s+(Brick|Beam)\b/i', $name) || in_array($part, ['3700', '3701', '3894'], true)) {
            return null;
        }
        $axis = null;
        foreach (connectors::ports_for_type($type) as $port) {
            if ($port['kind'] === 'axle') {
                $axis = $port['axis'];
                break;
            }
        }
        if ($axis === null) {
            return null;
        }
        $m = self::orientation_matrix((int) $brick['o']);
        $world = [
            $m[0] * $axis[0] + $m[1] * $axis[1] + $m[2] * $axis[2],
            $m[3] * $axis[0] + $m[4] * $axis[1] + $m[5] * $axis[2],
            $m[6] * $axis[0] + $m[7] * $axis[1] + $m[8] * $axis[2],
        ];
        $len = sqrt($world[0] ** 2 + $world[1] ** 2 + $world[2] ** 2);
        if ($len < 0.0001) {
            return null;
        }
        return [$world[0] / $len, $world[1] / $len, $world[2] / $len];
    }

    /**
     * Whether two brick positions agree, allowing a slight slide along a mounted axle.
     *
     * @param float[] $diff
     * @param float[]|null $axisa
     * @param float[]|null $axisb
     * @return bool
     */
    protected static function positions_match(array $diff, ?array $axisa, ?array $axisb): bool {
        if ($axisa !== null && $axisb !== null) {
            $dot = abs($axisa[0] * $axisb[0] + $axisa[1] * $axisb[1] + $axisa[2] * $axisb[2]);
            if ($dot >= 0.98) {
                $along = $diff[0] * $axisa[0] + $diff[1] * $axisa[1] + $diff[2] * $axisa[2];
                if (abs($along) > self::MATCH_OFFSET_TOLERANCE) {
                    return false;
                }
                $perp = [
                    $diff[0] - $axisa[0] * $along,
                    $diff[1] - $axisa[1] * $along,
                    $diff[2] - $axisa[2] * $along,
                ];
                return max(abs($perp[0]), abs($perp[1]), abs($perp[2])) <= self::MATCH_OFFSET_TOLERANCE;
            }
        }
        return max(abs($diff[0]), abs($diff[1]), abs($diff[2])) <= self::MATCH_OFFSET_TOLERANCE;
    }

    /**
     * Match this model with an answer.
     *
     * @param model3d $answer
     * @param bool $anywhere
     * @param bool $gravity
     * @param \stdClass[] $types typeno => type, for symmetry-aware orientation matching.
     * @return array [response index => answer index].
     */
    public function match(model3d $answer, bool $anywhere, bool $gravity, array $types = []): array {
        return $this->match_with_offset($answer, $anywhere, $gravity, $types)[0];
    }

    /**
     * Match with an answer, and report the translation used.
     *
     * @param model3d $answer
     * @param bool $anywhere
     * @param bool $gravity
     * @param \stdClass[] $types typeno => type, for symmetry-aware orientation matching.
     * @return array [matches, dx, dy, dz]
     */
    public function match_with_offset(model3d $answer, bool $anywhere, bool $gravity, array $types = []): array {
        $offsets = ['0,0,0' => [0, 0, 0]];
        if ($anywhere) {
            foreach ($this->bricks as $brick) {
                $bpos = self::world_position($brick);
                foreach ($answer->bricks as $abrick) {
                    if ($brick['type'] !== $abrick['type']) {
                        continue;
                    }
                    $apos = self::world_position($abrick);
                    $candidates = [
                        [
                            $abrick['x'] - $brick['x'],
                            $gravity ? 0 : $abrick['y'] - $brick['y'],
                            $abrick['z'] - $brick['z'],
                        ],
                        [
                            (int) round(($apos[0] - $bpos[0]) / self::STUD_PITCH),
                            $gravity ? 0 : (int) round(($apos[1] - $bpos[1]) / self::PLATE_HEIGHT),
                            (int) round(($apos[2] - $bpos[2]) / self::STUD_PITCH),
                        ],
                    ];
                    foreach ($candidates as [$dx, $dy, $dz]) {
                        $offsets["{$dx},{$dy},{$dz}"] = [$dx, $dy, $dz];
                    }
                }
            }
        }
        $groups = [];
        $canonical = function (array $brick) use ($types, &$groups): int {
            $type = $types[$brick['type']] ?? null;
            if (!$type) {
                return (int) $brick['o'];
            }
            if (!array_key_exists($brick['type'], $groups)) {
                $groups[$brick['type']] = self::local_symmetry_group($type);
            }
            return self::canonical_orientation((int) $brick['o'], $groups[$brick['type']]);
        };
        $basekey = fn($brick) => $brick['type'] . ':'
            . $canonical($brick) . ',' . ($brick['a'] ?? 0);
        $answerindex = [];
        $answerworld = [];
        foreach ($answer->bricks as $i => $brick) {
            $answerindex[$basekey($brick)][] = $i;
            $answerworld[$i] = self::world_position($brick);
        }
        $best = [[], 0, 0, 0];
        foreach ($offsets as [$dx, $dy, $dz]) {
            $matches = [];
            $used = [];
            foreach ($this->bricks as $i => $brick) {
                $key = $basekey($brick);
                $type = $types[$brick['type']] ?? null;
                $respaxis = self::sliding_axis($brick, $type);
                $pos = self::world_position($brick);
                $pos[0] += $dx * self::STUD_PITCH;
                $pos[1] += $dy * self::PLATE_HEIGHT;
                $pos[2] += $dz * self::STUD_PITCH;
                foreach ($answerindex[$key] ?? [] as $ai) {
                    if (isset($used[$ai])) {
                        continue;
                    }
                    $abrick = $answer->bricks[$ai];
                    $atype = $types[$abrick['type']] ?? null;
                    $ansaxis = self::sliding_axis($abrick, $atype);
                    $apos = $answerworld[$ai];
                    $diff = [
                        $pos[0] - $apos[0],
                        $pos[1] - $apos[1],
                        $pos[2] - $apos[2],
                    ];
                    if (self::positions_match($diff, $respaxis, $ansaxis)) {
                        $matches[$i] = $ai;
                        $used[$ai] = true;
                        break;
                    }
                }
            }
            if (count($matches) > count($best[0])) {
                $best = [$matches, $dx, $dy, $dz];
            }
        }
        return $best;
    }

    /**
     * A model containing only selected bricks.
     *
     * @param int[] $indexes
     * @return self
     */
    public function subset(array $indexes): self {
        return new self(array_intersect_key($this->bricks, array_flip($indexes)));
    }
}
