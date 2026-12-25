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
        if ($o < 4) {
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
     * @param array[] $bricks each ['type','x','y','z','r'].
     */
    public function __construct(array $bricks = []) {
        foreach ($bricks as $brick) {
            $this->bricks[] = [
                'type' => (int) $brick['type'],
                'x' => (int) $brick['x'],
                'y' => (int) $brick['y'],
                'z' => (int) $brick['z'],
                'o' => ((int) ($brick['o'] ?? $brick['r'] ?? 0) % 24 + 24) % 24,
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
        return [$a['y'], $a['x'], $a['z'], $a['type'], $a['o']] <=> [$b['y'], $b['x'], $b['z'], $b['type'], $b['o']];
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
            if (preg_match('/^(\d{1,3}):(\d{1,3}),(\d{1,3}),(\d{1,3}),(\d{1,2})$/', trim($part), $matches)) {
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
                ];
            }
        }
        return new self($bricks);
    }

    /**
     * Canonical string of the model.
     *
     * @return string
     */
    public function to_string(): string {
        return implode(';', array_map(
            fn($brick) => "{$brick['type']}:{$brick['x']},{$brick['y']},{$brick['z']},{$brick['o']}",
            $this->bricks
        ));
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
     * World AABB of a brick.
     *
     * @param array $brick
     * @param \stdClass $type
     * @return array [x0, x1, y0, y1, z0, z1]
     */
    protected static function aabb(array $brick, \stdClass $type): array {
        [$w, $h, $d] = self::extents($brick, $type);
        $x0 = $brick['x'] * self::STUD_PITCH;
        $y0 = $brick['y'] * self::PLATE_HEIGHT;
        $z0 = $brick['z'] * self::STUD_PITCH;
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
                [$w, $h, $d] = self::extents($norm, $type);
                $x0 = $norm['x'] * self::STUD_PITCH;
                $y0 = $norm['y'] * self::PLATE_HEIGHT;
                $z0 = $norm['z'] * self::STUD_PITCH;
                if (
                    $norm['x'] < 0 || $norm['z'] < 0 || $norm['y'] < 0
                        || $x0 + $w > $width * self::STUD_PITCH + 0.001
                        || $z0 + $d > $depth * self::STUD_PITCH + 0.001
                        || $y0 + $h > $maxheight * self::PLATE_HEIGHT + 0.001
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
            if ($overlap) {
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
                if ($brick['y'] === 0) {
                    $supported[$i] = true;
                    $changed = true;
                    continue;
                }
                foreach ($bricks as $j => $other) {
                    if (!isset($supported[$j])) {
                        continue;
                    }
                    if (self::rests_on($other, $types[$other['type']], $brick, $types[$brick['type']])) {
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
     * Match this model with an answer.
     *
     * @param model3d $answer
     * @param bool $anywhere
     * @param bool $gravity
     * @return array [response index => answer index].
     */
    public function match(model3d $answer, bool $anywhere, bool $gravity): array {
        return $this->match_with_offset($answer, $anywhere, $gravity)[0];
    }

    /**
     * Match with an answer, and report the translation used.
     *
     * @param model3d $answer
     * @param bool $anywhere
     * @param bool $gravity
     * @return array [matches, dx, dy, dz]
     */
    public function match_with_offset(model3d $answer, bool $anywhere, bool $gravity): array {
        $offsets = ['0,0,0' => [0, 0, 0]];
        if ($anywhere) {
            foreach ($this->bricks as $brick) {
                foreach ($answer->bricks as $abrick) {
                    if ($brick['type'] !== $abrick['type']) {
                        continue;
                    }
                    $dx = $abrick['x'] - $brick['x'];
                    $dy = $gravity ? 0 : $abrick['y'] - $brick['y'];
                    $dz = $abrick['z'] - $brick['z'];
                    $offsets["{$dx},{$dy},{$dz}"] = [$dx, $dy, $dz];
                }
            }
        }
        $answerindex = [];
        foreach ($answer->bricks as $i => $brick) {
            $key = "{$brick['type']}:{$brick['x']},{$brick['y']},{$brick['z']},{$brick['o']}";
            $answerindex[$key] = $i;
        }
        $best = [[], 0, 0, 0];
        foreach ($offsets as [$dx, $dy, $dz]) {
            $matches = [];
            foreach ($this->bricks as $i => $brick) {
                $key = $brick['type'] . ':' . ($brick['x'] + $dx) . ',' . ($brick['y'] + $dy) . ','
                    . ($brick['z'] + $dz) . ',' . $brick['o'];
                if (isset($answerindex[$key])) {
                    $matches[$i] = $answerindex[$key];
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
