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
 * Connector metadata for legal-overlap parts such as axles, wheels and Technic holes.
 *
 * @package    qtype_brickbuild
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class connectors {
    /** Maximum perpendicular distance in LDU for two connectors to align. */
    const TOLERANCE = 6;

    /** Maximum axial offset in LDU for centre-only connectors. */
    const AXIAL_TOLERANCE = 12;

    /** Pitch radius in LDU per gear tooth (LEGO Technic spur gears). */
    const GEAR_TOOTH_PITCH = 1.25;

    /** Maximum centre-distance error in LDU for two meshing gears. */
    const GEAR_MESH_TOLERANCE = 3.0;

    /** Maximum axial offset in LDU for two meshing gears. */
    const GEAR_AXIAL_TOLERANCE = 12.0;

    /** Maximum tooth-phase error, as a fraction of one tooth pitch. */
    const GEAR_PHASE_TOLERANCE = 0.12;

    /** @var string[] Parts with a male axle connector along local X. */
    const AXLES = ['3705', '32073', '3706', '32062'];

    /** @var string[] Wheel rims with a female axle hole and a male tyre hub along local Z. */
    const RIMS = ['6014b', '4624', '4185a'];

    /** @var string[] Tyres with a female hub connector along local Z. */
    const TYRES = ['6015', '3641', '51011'];

    /** @var array Technic bricks and their hole offsets along local X. */
    const HOLE_BRICKS = [
        '3700' => [0],
        '3701' => [-20, 0, 20],
        '3894' => [-40, -20, 0, 20, 40],
    ];

    /**
     * Local connector ports for one brick type.
     *
     * @param \stdClass $type
     * @return array[]
     */
    public static function ports_for_type(\stdClass $type): array {
        $part = strtolower((string) ($type->partnumber ?? ''));
        $name = trim((string) ($type->name ?? ''));
        $w = (int) ($type->width ?? 1);
        $h = (int) ($type->height ?? 1);
        $cy = $h * model3d::PLATE_HEIGHT / 2;
        $ports = [];
        $isaxle = in_array($part, self::AXLES, true)
            || (preg_match('/^(Technic\s+)?Axle\b/i', $name)
                && !preg_match('/\b(Hose|Connector|Pin|Bush|Nut|Winder|Towball|Panel|Separator|Joint)\b/i', $name));
        $istyre = in_array($part, self::TYRES, true) || preg_match('/^(Tyre|Tire)\b/i', $name);
        $isexcludedwheel = preg_match(
            '/^(Wheel\s+(Cover|Holder|Arch|Mudguard|Chair|Steering|Skateboard|Trolley|Wagon|'
                . 'Barrow|Roller|Rail|Train|Bogie)s?\b|Wheelchair\b)/i',
            $name
        );
        $isrim = in_array($part, self::RIMS, true)
            || preg_match('/^(Wheel\s+Rim\b|Rim\b)/i', $name)
            || (preg_match('/^Wheel\b/i', $name) && !$isexcludedwheel);
        $iscompletewheel = $isrim && preg_match('/^Wheel\b.*\b(Tyre|Tire)\b/i', $name);
        if ($isaxle) {
            $ports[] = [
                'kind' => 'axle',
                'role' => 'male',
                'point' => [0.0, 6.0, 0.0],
                'axis' => [1, 0, 0],
                'half' => $w * model3d::STUD_PITCH / 2,
            ];
        }
        if ($isrim) {
            $ports[] = [
                'kind' => 'axle',
                'role' => 'female',
                'point' => [0.0, $cy, 0.0],
                'axis' => [0, 0, 1],
            ];
            if (!$iscompletewheel) {
                $ports[] = [
                    'kind' => 'tyre',
                    'role' => 'male',
                    'point' => [0.0, $cy, 0.0],
                    'axis' => [0, 0, 1],
                    'half' => 0.0,
                ];
            }
        }
        if ($istyre) {
            $ports[] = [
                'kind' => 'tyre',
                'role' => 'female',
                'point' => [0.0, $cy, 0.0],
                'axis' => [0, 0, 1],
            ];
        }
        $holes = self::HOLE_BRICKS[$part] ?? null;
        if (
            $holes === null
            && preg_match('/^Technic\s+(Brick|Beam)\b/i', $name)
            && preg_match('/\b(Hole|Holes|Pin\s+Holes?)\b/i', $name)
            && !preg_match('/\b(Axle|Gear|Connector|Bush|Liftarm|Frame|Steering)\b/i', $name)
        ) {
            $count = max(1, $w - 1);
            $start = -($count - 1) * model3d::STUD_PITCH / 2;
            $holes = [];
            for ($i = 0; $i < $count; $i++) {
                $holes[] = $start + $i * model3d::STUD_PITCH;
            }
        }
        if ($holes !== null) {
            foreach ($holes as $x) {
                $ports[] = [
                    'kind' => 'axle',
                    'role' => 'female',
                    'point' => [(float) $x, 14.0, 0.0],
                    'axis' => [0, 0, 1],
                ];
            }
        }
        if (preg_match('/Gear\s+(\d+)\s+Tooth/i', $name, $gearmatch)) {
            $teeth = max(1, (int) $gearmatch[1]);
            $ports[] = [
                'kind' => 'gear',
                'role' => 'mesh',
                'point' => [0.0, $cy, 0.0],
                'axis' => [0, 0, 1],
                'teeth' => $teeth,
                'radius' => $teeth * self::GEAR_TOOTH_PITCH,
            ];
            $ports[] = [
                'kind' => 'axle',
                'role' => 'female',
                'point' => [0.0, $cy, 0.0],
                'axis' => [0, 0, 1],
            ];
        }
        return $ports;
    }

    /**
     * Whether a type is positioned by its footprint centre rather than its minimum corner.
     *
     * Connector parts are centred in X/Z so axles, wheels and holes can line up on
     * the stud grid.
     *
     * @param \stdClass $type
     * @return bool
     */
    public static function is_centered(\stdClass $type): bool {
        return !empty(self::ports_for_type($type));
    }

    /**
     * Transform a point by an orientation matrix and translation.
     *
     * @param int[] $m
     * @param float[] $t
     * @param float[] $v
     * @return float[]
     */
    protected static function apply(array $m, array $t, array $v): array {
        return [
            $m[0] * $v[0] + $m[1] * $v[1] + $m[2] * $v[2] + $t[0],
            $m[3] * $v[0] + $m[4] * $v[1] + $m[5] * $v[2] + $t[1],
            $m[6] * $v[0] + $m[7] * $v[1] + $m[8] * $v[2] + $t[2],
        ];
    }

    /**
     * World-space connector ports for a placed brick.
     *
     * @param array $brick
     * @param \stdClass $type
     * @return array[]
     */
    public static function world_ports(array $brick, \stdClass $type): array {
        $ports = self::ports_for_type($type);
        if (!$ports) {
            return [];
        }
        $o = (int) ($brick['o'] ?? 0);
        [$m, $t] = model3d::placement_transform($brick, $type);
        $out = [];
        foreach ($ports as $port) {
            $p = self::apply($m, $t, $port['point']);
            $ax = $port['axis'];
            $axis = [
                $m[0] * $ax[0] + $m[1] * $ax[1] + $m[2] * $ax[2],
                $m[3] * $ax[0] + $m[4] * $ax[1] + $m[5] * $ax[2],
                $m[6] * $ax[0] + $m[7] * $ax[1] + $m[8] * $ax[2],
            ];
            $out[] = [
                'kind' => $port['kind'],
                'role' => $port['role'],
                'point' => $p,
                'axis' => $axis,
                'half' => (float) ($port['half'] ?? 0.0),
                'teeth' => (int) ($port['teeth'] ?? 0),
                'radius' => (float) ($port['radius'] ?? 0.0),
            ];
        }
        return $out;
    }

    /**
     * Whether a male and female port align.
     *
     * @param array $male
     * @param array $female
     * @return bool
     */
    protected static function ports_match(array $male, array $female): bool {
        if ($male['kind'] !== $female['kind'] || $male['role'] === $female['role']) {
            return false;
        }
        $axis = $male['axis'];
        $flen = sqrt($axis[0] ** 2 + $axis[1] ** 2 + $axis[2] ** 2);
        if ($flen < 0.0001) {
            return false;
        }
        $axis = [$axis[0] / $flen, $axis[1] / $flen, $axis[2] / $flen];
        $faxis = $female['axis'];
        $gflen = sqrt($faxis[0] ** 2 + $faxis[1] ** 2 + $faxis[2] ** 2);
        if ($gflen < 0.0001) {
            return false;
        }
        $dot = abs(
            ($axis[0] * $faxis[0] + $axis[1] * $faxis[1] + $axis[2] * $faxis[2]) / $gflen
        );
        if ($dot < 0.98) {
            return false;
        }
        $delta = [
            $female['point'][0] - $male['point'][0],
            $female['point'][1] - $male['point'][1],
            $female['point'][2] - $male['point'][2],
        ];
        $along = $delta[0] * $axis[0] + $delta[1] * $axis[1] + $delta[2] * $axis[2];
        $perp = [
            $delta[0] - $axis[0] * $along,
            $delta[1] - $axis[1] * $along,
            $delta[2] - $axis[2] * $along,
        ];
        $dist = sqrt($perp[0] ** 2 + $perp[1] ** 2 + $perp[2] ** 2);
        if ($dist > self::TOLERANCE) {
            return false;
        }
        $half = (float) ($male['half'] ?? 0.0);
        if ($half > 0) {
            return abs($along) <= $half + self::TOLERANCE;
        }
        return abs($along) <= self::AXIAL_TOLERANCE;
    }

    /**
     * Whether two overlapping bricks are joined by a compatible connector.
     *
     * @param array $a
     * @param \stdClass $ta
     * @param array $b
     * @param \stdClass $tb
     * @return bool
     */
    public static function allows_overlap(array $a, \stdClass $ta, array $b, \stdClass $tb): bool {
        if (self::supports_connection($a, $ta, $b, $tb)) {
            return true;
        }
        $pa = self::world_ports($a, $ta);
        $pb = self::world_ports($b, $tb);
        if (self::coaxial_clearance($pa, $pb)) {
            return true;
        }
        return self::gears_mesh($a, $ta, $b, $tb);
    }

    /**
     * Whether a tyre can legally overlap another coaxial hub/axle part.
     *
     * @param array[] $pa
     * @param array[] $pb
     * @return bool
     */
    protected static function coaxial_clearance(array $pa, array $pb): bool {
        foreach ($pa as $x) {
            foreach ($pb as $y) {
                $istyre = ($x['kind'] === 'tyre' && $x['role'] === 'female')
                    || ($y['kind'] === 'tyre' && $y['role'] === 'female');
                if (!$istyre) {
                    continue;
                }
                $alen = sqrt($x['axis'][0] ** 2 + $x['axis'][1] ** 2 + $x['axis'][2] ** 2);
                $blen = sqrt($y['axis'][0] ** 2 + $y['axis'][1] ** 2 + $y['axis'][2] ** 2);
                if ($alen < 0.0001 || $blen < 0.0001) {
                    continue;
                }
                $axis = [$x['axis'][0] / $alen, $x['axis'][1] / $alen, $x['axis'][2] / $alen];
                $dot = abs(
                    ($axis[0] * $y['axis'][0] + $axis[1] * $y['axis'][1]
                        + $axis[2] * $y['axis'][2]) / $blen
                );
                if ($dot < 0.98) {
                    continue;
                }
                $delta = [
                    $y['point'][0] - $x['point'][0],
                    $y['point'][1] - $x['point'][1],
                    $y['point'][2] - $x['point'][2],
                ];
                $along = $delta[0] * $axis[0] + $delta[1] * $axis[1] + $delta[2] * $axis[2];
                $perp = [
                    $delta[0] - $axis[0] * $along,
                    $delta[1] - $axis[1] * $along,
                    $delta[2] - $axis[2] * $along,
                ];
                $dist = sqrt($perp[0] ** 2 + $perp[1] ** 2 + $perp[2] ** 2);
                $limit = max(120.0, self::AXIAL_TOLERANCE, max($x['half'], $y['half']) + self::TOLERANCE);
                if ($dist <= self::TOLERANCE && abs($along) <= $limit) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Whether two bricks are joined by a physical connector (not gear meshing).
     *
     * @param array $a
     * @param \stdClass $ta
     * @param array $b
     * @param \stdClass $tb
     * @return bool
     */
    public static function supports_connection(array $a, \stdClass $ta, array $b, \stdClass $tb): bool {
        $pa = self::world_ports($a, $ta);
        $pb = self::world_ports($b, $tb);
        if (!$pa || !$pb) {
            return false;
        }
        foreach ($pa as $x) {
            if ($x['kind'] === 'gear') {
                continue;
            }
            foreach ($pb as $y) {
                if ($y['kind'] === 'gear') {
                    continue;
                }
                if ($x['role'] === 'male' && self::ports_match($x, $y)) {
                    return true;
                }
                if ($y['role'] === 'male' && self::ports_match($y, $x)) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Fractional tooth-phase error relative to a target phase.
     *
     * @param array $m orientation plus spin matrix
     * @param float[] $delta vector from gear centre to mesh contact
     * @param int $teeth
     * @param float $target 0 for a tooth, 0.5 for a gap
     * @return float
     */
    protected static function gear_phase_error(array $m, array $delta, int $teeth, float $target): float {
        $ux = [$m[0], $m[3], $m[6]];
        $uy = [$m[1], $m[4], $m[7]];
        $lx = $delta[0] * $ux[0] + $delta[1] * $ux[1] + $delta[2] * $ux[2];
        $ly = $delta[0] * $uy[0] + $delta[1] * $uy[1] + $delta[2] * $uy[2];
        $turns = atan2($ly, $lx) / (2 * M_PI) * $teeth;
        $frac = $turns - floor($turns);
        $err = abs($frac - $target);
        return min($err, 1.0 - $err);
    }

    /**
     * Whether two gears occupy a valid meshing position.
     *
     * @param array $a
     * @param \stdClass $ta
     * @param array $b
     * @param \stdClass $tb
     * @return bool
     */
    public static function gears_mesh(array $a, \stdClass $ta, array $b, \stdClass $tb): bool {
        $pa = array_values(array_filter(self::world_ports($a, $ta), fn($p) => $p['kind'] === 'gear'));
        $pb = array_values(array_filter(self::world_ports($b, $tb), fn($p) => $p['kind'] === 'gear'));
        if (!$pa || !$pb) {
            return false;
        }
        [$ma, $taoff] = model3d::placement_transform($a, $ta);
        [$mb, $tboff] = model3d::placement_transform($b, $tb);
        foreach ($pa as $x) {
            foreach ($pb as $y) {
                $alen = sqrt($x['axis'][0] ** 2 + $x['axis'][1] ** 2 + $x['axis'][2] ** 2);
                $blen = sqrt($y['axis'][0] ** 2 + $y['axis'][1] ** 2 + $y['axis'][2] ** 2);
                if ($alen < 0.0001 || $blen < 0.0001) {
                    continue;
                }
                $dot = abs(
                    ($x['axis'][0] * $y['axis'][0] + $x['axis'][1] * $y['axis'][1]
                        + $x['axis'][2] * $y['axis'][2]) / ($alen * $blen)
                );
                if ($dot < 0.98) {
                    continue;
                }
                $axis = [$x['axis'][0] / $alen, $x['axis'][1] / $alen, $x['axis'][2] / $alen];
                $delta = [
                    $y['point'][0] - $x['point'][0],
                    $y['point'][1] - $x['point'][1],
                    $y['point'][2] - $x['point'][2],
                ];
                $axial = $delta[0] * $axis[0] + $delta[1] * $axis[1] + $delta[2] * $axis[2];
                if (abs($axial) > self::GEAR_AXIAL_TOLERANCE) {
                    continue;
                }
                $planar = [
                    $delta[0] - $axis[0] * $axial,
                    $delta[1] - $axis[1] * $axial,
                    $delta[2] - $axis[2] * $axial,
                ];
                $dist = sqrt($planar[0] ** 2 + $planar[1] ** 2 + $planar[2] ** 2);
                $ideal = $x['radius'] + $y['radius'];
                if (abs($dist - $ideal) > self::GEAR_MESH_TOLERANCE) {
                    continue;
                }
                $erria = self::gear_phase_error($ma, $delta, $x['teeth'], 0.0);
                $errib = self::gear_phase_error($mb, [-$delta[0], -$delta[1], -$delta[2]], $y['teeth'], 0.5);
                if ($erria <= self::GEAR_PHASE_TOLERANCE && $errib <= self::GEAR_PHASE_TOLERANCE) {
                    return true;
                }
            }
        }
        return false;
    }
}
