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

defined('MOODLE_INTERNAL') || die();

/**
 * Unit tests for connector metadata and legal-overlap exceptions.
 *
 * @package    qtype_brickbuild
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(connectors::class)]
final class connectors_test extends \advanced_testcase {
    /**
     * Types for axle, wheel and Technic brick tests.
     *
     * @return \stdClass[]
     */
    protected function types(): array {
        return [
            0 => (object) [
                'typeno' => 0, 'partnumber' => '3705', 'width' => 4, 'depth' => 1, 'height' => 2,
                'period' => 2, 'quantity' => 0,
            ],
            1 => (object) [
                'typeno' => 1, 'partnumber' => '6014b', 'width' => 3, 'depth' => 1, 'height' => 2,
                'period' => 2, 'quantity' => 0,
            ],
            2 => (object) [
                'typeno' => 2, 'partnumber' => '3700', 'width' => 1, 'depth' => 2, 'height' => 3,
                'period' => 2, 'quantity' => 0,
            ],
        ];
    }

    public function test_ports_are_defined_for_connector_parts(): void {
        $types = $this->types();
        $this->assertSame('axle', connectors::ports_for_type($types[0])[0]['kind']);
        $this->assertSame('male', connectors::ports_for_type($types[0])[0]['role']);
        $this->assertSame('axle', connectors::ports_for_type($types[1])[0]['kind']);
        $this->assertSame('female', connectors::ports_for_type($types[1])[0]['role']);
        $this->assertSame('axle', connectors::ports_for_type($types[2])[0]['kind']);
        $this->assertSame('female', connectors::ports_for_type($types[2])[0]['role']);
        $normal = (object) ['partnumber' => '3001', 'width' => 2, 'depth' => 4, 'height' => 3];
        $this->assertSame([], connectors::ports_for_type($normal));
    }

    public function test_wheel_connects_to_aligned_axle(): void {
        $types = $this->types();
        $axle = ['type' => 0, 'x' => 2, 'y' => 0, 'z' => 2, 'o' => 0];
        $wheel = ['type' => 1, 'x' => 2, 'y' => 0, 'z' => 2, 'o' => 1];
        $this->assertTrue(connectors::allows_overlap($axle, $types[0], $wheel, $types[1]));
        $this->assertTrue(connectors::allows_overlap($wheel, $types[1], $axle, $types[0]));

        $turned = ['type' => 1, 'x' => 2, 'y' => 0, 'z' => 2, 'o' => 0];
        $this->assertFalse(connectors::allows_overlap($axle, $types[0], $turned, $types[1]));
    }

    public function test_axle_passes_through_technic_hole(): void {
        $types = $this->types();
        $axle = ['type' => 0, 'x' => 2, 'y' => 1, 'z' => 2, 'o' => 1];
        $brick = ['type' => 2, 'x' => 2, 'y' => 0, 'z' => 2, 'o' => 0];
        $this->assertTrue(connectors::allows_overlap($axle, $types[0], $brick, $types[2]));

        $axlewrong = ['type' => 0, 'x' => 2, 'y' => 1, 'z' => 2, 'o' => 0];
        $this->assertFalse(connectors::allows_overlap($axlewrong, $types[0], $brick, $types[2]));
    }

    public function test_clean_allows_legal_connector_overlap_only(): void {
        $types = $this->types();
        $axle = ['type' => 0, 'x' => 2, 'y' => 0, 'z' => 2, 'o' => 0];
        $wheel = ['type' => 1, 'x' => 2, 'y' => 0, 'z' => 2, 'o' => 1];
        [$model, $rejected] = (new model3d([$axle, $wheel]))->clean($types, 8, 8, 24, false);
        $this->assertSame(2, $model->count());
        $this->assertSame([], $rejected);

        $turned = ['type' => 1, 'x' => 2, 'y' => 0, 'z' => 2, 'o' => 0];
        [$model, $rejected] = (new model3d([$axle, $turned]))->clean($types, 8, 8, 24, false);
        $this->assertSame(1, $model->count());
        $this->assertSame([model3d::REJECT_OVERLAP], array_map(fn($r) => $r[1], $rejected));
    }

    public function test_clean_rejects_unconnected_overlap(): void {
        $types = $this->types();
        $brick1 = ['type' => 2, 'x' => 0, 'y' => 0, 'z' => 0, 'o' => 0];
        $brick2 = ['type' => 2, 'x' => 0, 'y' => 0, 'z' => 0, 'o' => 0];
        [$model, $rejected] = (new model3d([$brick1, $brick2]))->clean($types, 8, 8, 24, false);
        $this->assertSame(1, $model->count());
        $this->assertSame([model3d::REJECT_OVERLAP], array_map(fn($r) => $r[1], $rejected));
    }

    public function test_external_name_based_connector_detection(): void {
        $tyre = (object) [
            'typeno' => 0, 'partnumber' => 'exttyre', 'name' => 'Tyre 21 x 9.9',
            'width' => 3, 'depth' => 1, 'height' => 6, 'period' => 2, 'quantity' => 0,
        ];
        $rim = (object) [
            'typeno' => 1, 'partnumber' => 'extrim',
            'name' => 'Wheel 8 x 9 with Round Hole for Wheel Holder Pin',
            'width' => 2, 'depth' => 1, 'height' => 3, 'period' => 2, 'quantity' => 0,
        ];
        $axle = (object) [
            'typeno' => 2, 'partnumber' => 'extaxle', 'name' => 'Technic Axle 7',
            'width' => 7, 'depth' => 1, 'height' => 2, 'period' => 2, 'quantity' => 0,
        ];
        $tyreports = connectors::ports_for_type($tyre);
        $this->assertSame('tyre', $tyreport['kind']);
        $this->assertSame('female', $tyreport['role']);
        $rimports = connectors::ports_for_type($rim);
        $this->assertSame('axle', $rimports[0]['kind']);
        $this->assertSame('female', $rimports[0]['role']);
        $this->assertSame('tyre', $rimports[1]['kind']);
        $this->assertSame('male', $rimports[1]['role']);
        $axleports = connectors::ports_for_type($axle);
        $this->assertSame('axle', $axleports[0]['kind']);
        $this->assertSame('male', $axleports[0]['role']);
        $this->assertEquals(70.0, $axleports[0]['half']);
    }

    public function test_gears_mesh_at_pitch_distance_and_phase(): void {
        $g8 = (object) [
            'typeno' => 0, 'partnumber' => 'gear8', 'name' => 'Technic Gear 8 Tooth',
            'width' => 2, 'depth' => 1, 'height' => 3, 'period' => 2, 'quantity' => 0,
        ];
        $g16 = (object) [
            'typeno' => 1, 'partnumber' => 'gear16', 'name' => 'Technic Gear 16 Tooth',
            'width' => 2, 'depth' => 1, 'height' => 3, 'period' => 2, 'quantity' => 0,
        ];
        $a = ['type' => 0, 'x' => 2, 'y' => 0, 'z' => 2, 'o' => 0, 'a' => 0];
        $b = ['type' => 1, 'x' => 2, 'y' => 0, 'z' => 2, 'o' => 0, 'dx' => 30, 'a' => 1125];
        $this->assertTrue(connectors::allows_overlap($a, $g8, $b, $g16));
        $this->assertFalse(connectors::supports_connection($a, $g8, $b, $g16));

        $wrongphase = ['a' => 0] + $b;
        $this->assertFalse(connectors::allows_overlap($a, $g8, $wrongphase, $g16));
        $wrongdistance = ['dx' => 36] + $b;
        $this->assertFalse(connectors::allows_overlap($a, $g8, $wrongdistance, $g16));

        [$model, $rejected] = (new model3d([$a, $b]))->clean([0 => $g8, 1 => $g16], 8, 8, 24, true);
        $this->assertSame(2, $model->count());
        $this->assertSame([], $rejected);
    }
}
