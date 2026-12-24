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

    /** @var array[] bricks, each ['type','x','y','z','r']. */
    protected $bricks = [];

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
                'r' => ((int) $brick['r'] % 4 + 4) % 4,
            ];
        }
        usort($this->bricks, [self::class, 'compare']);
    }

    /**
     * Order bricks by height, x, z, type, rotation.
     *
     * @param array $a
     * @param array $b
     * @return int
     */
    protected static function compare(array $a, array $b): int {
        return [$a['y'], $a['x'], $a['z'], $a['type'], $a['r']] <=> [$b['y'], $b['x'], $b['z'], $b['type'], $b['r']];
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
            if (preg_match('/^(\d{1,3}):(\d{1,3}),(\d{1,3}),(\d{1,3}),([0-3])$/', trim($part), $matches)) {
                $bricks[] = [
                    'type' => (int) $matches[1],
                    'x' => (int) $matches[2],
                    'y' => (int) $matches[3],
                    'z' => (int) $matches[4],
                    'r' => (int) $matches[5],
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
            fn($brick) => "{$brick['type']}:{$brick['x']},{$brick['y']},{$brick['z']},{$brick['r']}",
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
     * Width and depth of a brick with rotation.
     *
     * @param array $brick
     * @param \stdClass $type
     * @return array [width, depth]
     */
    protected static function dims(array $brick, \stdClass $type): array {
        return ($brick['r'] & 1) ? [(int) $type->depth, (int) $type->width] : [(int) $type->width, (int) $type->depth];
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
                $period = max(1, (int) ($type->period ?? 4));
                $norm['r'] = $brick['r'] % $period;
                [$w, $d] = self::dims($norm, $type);
                $h = (int) $type->height;
                if (
                    $norm['x'] < 0 || $norm['z'] < 0 || $norm['y'] < 0 || $norm['x'] + $w > $width
                        || $norm['z'] + $d > $depth || $norm['y'] + $h > $maxheight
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
        [$w, $d] = self::dims($brick, $type);
        $h = (int) $type->height;
        foreach ($placed as $other) {
            $otype = $types[$other['type']];
            [$ow, $od] = self::dims($other, $otype);
            $oh = (int) $otype->height;
            $shares = $brick['x'] < $other['x'] + $ow && $other['x'] < $brick['x'] + $w
                && $brick['z'] < $other['z'] + $od && $other['z'] < $brick['z'] + $d;
            if ($shares && $brick['y'] < $other['y'] + $oh && $other['y'] < $brick['y'] + $h) {
                return true;
            }
        }
        return false;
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
                    if (self::studs_meet($other, $types[$other['type']], $brick, $types[$brick['type']])) {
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
     * Whether the top studs of one brick sit inside the footprint of another.
     *
     * @param array $low
     * @param \stdClass $lowtype
     * @param array $high
     * @param \stdClass $hightype
     * @return bool
     */
    protected static function studs_meet(array $low, \stdClass $lowtype, array $high, \stdClass $hightype): bool {
        if ($low['y'] + (int) $lowtype->height !== $high['y']) {
            return false;
        }
        [$w, $d] = self::dims($low, $lowtype);
        [$hw, $hd] = self::dims($high, $hightype);
        $studs = $lowtype->studs;
        if (is_string($studs)) {
            $studs = json_decode($studs, true) ?: [];
        }
        foreach ($studs as $stud) {
            $sx = (float) $stud[0];
            $sz = (float) $stud[1];
            for ($i = 0; $i < $low['r']; $i++) {
                [$sx, $sz] = [$sz, -$sx];
            }
            $x = (int) floor($low['x'] + $w / 2 + $sx / self::STUD_PITCH);
            $z = (int) floor($low['z'] + $d / 2 + $sz / self::STUD_PITCH);
            if ($x >= $high['x'] && $x < $high['x'] + $hw && $z >= $high['z'] && $z < $high['z'] + $hd) {
                return true;
            }
        }
        return false;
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
            $key = "{$brick['type']}:{$brick['x']},{$brick['y']},{$brick['z']},{$brick['r']}";
            $answerindex[$key] = $i;
        }
        $best = [[], 0, 0, 0];
        foreach ($offsets as [$dx, $dy, $dz]) {
            $matches = [];
            foreach ($this->bricks as $i => $brick) {
                $key = $brick['type'] . ':' . ($brick['x'] + $dx) . ',' . ($brick['y'] + $dy) . ','
                    . ($brick['z'] + $dz) . ',' . $brick['r'];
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
