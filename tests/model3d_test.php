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
 * Unit tests for 3D models, orientations and exact LDU placement rules.
 *
 * @package    qtype_brickbuild
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(model3d::class)]
final class model3d_test extends \advanced_testcase {
    /**
     * A small set of 3D brick types for tests.
     *
     * @return \stdClass[]
     */
    protected function types(): array {
        return [
            0 => (object) ['typeno' => 0, 'width' => 2, 'depth' => 4, 'height' => 3, 'period' => 2, 'quantity' => 0],
            1 => (object) ['typeno' => 1, 'width' => 1, 'depth' => 1, 'height' => 3, 'period' => 1, 'quantity' => 2],
            2 => (object) ['typeno' => 2, 'width' => 2, 'depth' => 2, 'height' => 3, 'period' => 4, 'quantity' => 1],
        ];
    }

    public function test_there_are_24_orientations_with_four_y_rotations_first(): void {
        $all = model3d::orientations();
        $this->assertCount(24, $all);
        $this->assertSame([1, 0, 0, 0, 1, 0, 0, 0, 1], $all[0]);
        $this->assertSame(model3d::axis_matrix('Y', 1), $all[1]);
        $this->assertSame(model3d::matrix_mul(model3d::axis_matrix('Y', 1), model3d::axis_matrix('Y', 1)), $all[2]);
        $this->assertSame(
            model3d::matrix_mul(model3d::axis_matrix('Y', -1), model3d::axis_matrix('Y', 1)),
            $all[0]
        );
    }

    public function test_rotate_orientation_about_each_axis(): void {
        $this->assertSame(1, model3d::rotate_orientation(0, 'Y', 1));
        $this->assertSame(2, model3d::rotate_orientation(1, 'Y', 1));
        $this->assertSame(0, model3d::rotate_orientation(0, 'Y', -1));
        $x = model3d::rotate_orientation(0, 'X', 1);
        $this->assertGreaterThanOrEqual(4, $x);
        $this->assertSame(0, model3d::rotate_orientation($x, 'X', -1));
        $z = model3d::rotate_orientation(0, 'Z', 1);
        $this->assertGreaterThanOrEqual(4, $z);
        $this->assertSame(0, model3d::rotate_orientation($z, 'Z', -1));
    }

    public function test_orientation_period_normalisation_only_for_y_rotation(): void {
        $types = $this->types();
        $this->assertSame(1, model3d::normalise_orientation(1, $types[0]));
        $this->assertSame(0, model3d::normalise_orientation(2, $types[0]));
        $this->assertSame(0, model3d::normalise_orientation(1, $types[1]));
        $tilted = model3d::rotate_orientation(0, 'X', 1);
        $this->assertSame($tilted, model3d::normalise_orientation($tilted, $types[0]));
    }

    public function test_parse_old_and_new_format(): void {
        $old = model3d::parse('0:1,2,3,1');
        $this->assertSame([[
            'type' => 0, 'x' => 1, 'y' => 2, 'z' => 3, 'o' => 1,
            'dx' => 0, 'dy' => 0, 'dz' => 0, 'g' => 0, 'a' => 0,
        ]], $old->get_bricks());
        $this->assertSame('0:1,2,3,1', $old->to_string());

        $new = model3d::parse('0:0,1,2,23;1:3,0,4,0');
        $this->assertSame(2, $new->count());
        $this->assertSame('1:3,0,4,0;0:0,1,2,23', $new->to_string());
        $this->assertSame(0, model3d::parse('0:0,0,0,24')->count());
        $this->assertSame(0, model3d::parse('bad')->count());

        $offset = model3d::parse('0:1,2,3,1,4,-2,6');
        $this->assertSame('0:1,2,3,1,4,-2,6', $offset->to_string());
        $this->assertSame([4, -2, 6], [$offset->get_bricks()[0]['dx'], $offset->get_bricks()[0]['dy'],
            $offset->get_bricks()[0]['dz']]);
        $grouped = model3d::parse('0:1,2,3,1,0,0,0,7');
        $this->assertSame(7, $grouped->get_bricks()[0]['g']);
        $this->assertSame('0:1,2,3,1,0,0,0,7', $grouped->to_string());
        $this->assertSame('0:1,2,3,1', $grouped->to_string(false));
        $angled = model3d::parse('0:1,2,3,1,4,-2,6,0,1125');
        $this->assertSame(1125, $angled->get_bricks()[0]['a']);
        $this->assertSame('0:1,2,3,1,4,-2,6,0,1125', $angled->to_string());
    }

    public function test_rotated_extents_and_bounds_use_ldu_aabb(): void {
        $types = $this->types();
        $x = model3d::rotate_orientation(0, 'X', 1);
        $this->assertSame([40, 24, 80], model3d::brick_extents(['type' => 0, 'o' => 0], $types[0]));
        $this->assertSame([40, 80, 24], model3d::brick_extents(['type' => 0, 'o' => $x], $types[0]));

        // The tilted 2 x 4 brick has a 1.2-stud deep and 10-plate-high bounding box.
        [$model, $rejected] = model3d::parse("0:0,0,0,{$x}")->clean($types, 2, 2, 10, false);
        $this->assertSame(1, $model->count());
        $this->assertSame([], $rejected);
        [$model, $rejected] = model3d::parse("0:0,0,0,{$x}")->clean($types, 2, 2, 9, false);
        $this->assertSame(0, $model->count());
        $this->assertSame([model3d::REJECT_BOUNDS], array_map(fn($r) => $r[1], $rejected));
    }

    public function test_overlap_and_quantity_on_exact_aabb(): void {
        $types = $this->types();
        $types[0]->quantity = 2;
        [$model, $rejected] = model3d::parse('0:0,0,0,0;0:2,0,0,0')->clean($types, 6, 6, 24, false);
        $this->assertSame(2, $model->count());
        $this->assertSame([], $rejected);
        [$model, $rejected] = model3d::parse('0:0,0,0,0;0:1,0,0,0')->clean($types, 6, 6, 24, false);
        $this->assertSame(1, $model->count());
        $this->assertSame([model3d::REJECT_OVERLAP], array_map(fn($r) => $r[1], $rejected));
        [$model, $rejected] = model3d::parse('1:0,0,0,0;1:2,0,0,0;1:4,0,0,0')->clean($types, 6, 6, 24, false);
        $this->assertSame(2, $model->count());
        $this->assertSame([model3d::REJECT_QUANTITY], array_map(fn($r) => $r[1], $rejected));
    }

    public function test_support_uses_aabb_contact_and_snap_tolerance(): void {
        $types = $this->types();
        [$model, $rejected] = model3d::parse('0:0,0,0,0;0:0,3,0,0')->clean($types, 6, 6, 24, true);
        $this->assertSame(2, $model->count());
        $this->assertSame([], $rejected);

        // A floating brick one full plate above is unsupported.
        [$model, $rejected] = model3d::parse('0:0,0,0,0;0:0,4,0,0')->clean($types, 6, 6, 24, true);
        $this->assertSame(1, $model->count());
        $this->assertSame([model3d::REJECT_SUPPORT], array_map(fn($r) => $r[1], $rejected));

        // A tilted part can rest on a non-plate-aligned top within one snap tolerance.
        $x = model3d::rotate_orientation(0, 'X', 1);
        [$model, $rejected] = model3d::parse("1:0,0,0,{$x};1:2,3,0,0")->clean($types, 6, 6, 24, true);
        $this->assertSame(1, $model->count());
        $this->assertSame([model3d::REJECT_SUPPORT], array_map(fn($r) => $r[1], $rejected));
    }

    public function test_matching_uses_symmetry_of_axles_and_bricks(): void {
        $axle = (object) [
            'typeno' => 0, 'partnumber' => '3705', 'name' => 'Technic Axle 4',
            'width' => 4, 'depth' => 1, 'height' => 2, 'period' => 2, 'quantity' => 0,
        ];
        $answer = new model3d([['type' => 0, 'x' => 2, 'y' => 0, 'z' => 2, 'o' => 0]]);
        $flipped = new model3d([['type' => 0, 'x' => 2, 'y' => 0, 'z' => 2, 'o' => 2]]);
        $this->assertSame([0 => 0], $flipped->match($answer, false, true, [0 => $axle]));
        $rotated = model3d::rotate_orientation(0, 'X', 1);
        $turned = new model3d([['type' => 0, 'x' => 2, 'y' => 0, 'z' => 2, 'o' => $rotated]]);
        $this->assertSame([0 => 0], $turned->match($answer, false, true, [0 => $axle]));
        $slid = new model3d([['type' => 0, 'x' => 2, 'y' => 0, 'z' => 2, 'o' => 0, 'dx' => 6]]);
        $this->assertSame([0 => 0], $slid->match($answer, false, true, [0 => $axle]));
        $shifted = new model3d([['type' => 0, 'x' => 3, 'y' => 0, 'z' => 2, 'o' => 0]]);
        $this->assertSame([], $shifted->match($answer, false, true, [0 => $axle]));
        $sideways = new model3d([['type' => 0, 'x' => 2, 'y' => 0, 'z' => 3, 'o' => 0]]);
        $this->assertSame([], $sideways->match($answer, false, true, [0 => $axle]));

        $slope = (object) [
            'typeno' => 1, 'partnumber' => '3039', 'name' => 'Slope 2 x 2',
            'width' => 2, 'depth' => 2, 'height' => 3, 'period' => 4, 'quantity' => 0,
        ];
        $a = new model3d([['type' => 1, 'x' => 1, 'y' => 0, 'z' => 1, 'o' => 0]]);
        $b = new model3d([['type' => 1, 'x' => 1, 'y' => 0, 'z' => 1, 'o' => 1]]);
        $this->assertSame([], $b->match($a, false, true, [1 => $slope]));
    }

    public function test_matching_exact_anywhere_and_rotation(): void {
        $types = $this->types();
        $answer = new model3d([['type' => 0, 'x' => 1, 'y' => 0, 'z' => 1, 'o' => 0]]);
        $same = new model3d([['type' => 0, 'x' => 1, 'y' => 0, 'z' => 1, 'o' => 0]]);
        $moved = new model3d([['type' => 0, 'x' => 3, 'y' => 0, 'z' => 2, 'o' => 0]]);
        $turned = new model3d([['type' => 0, 'x' => 1, 'y' => 0, 'z' => 1, 'o' => 1]]);
        $this->assertSame([0 => 0], $same->match($answer, false, true));
        $this->assertSame([], $moved->match($answer, false, true));
        [$matches, $dx, $dy, $dz] = $moved->match_with_offset($answer, true, true);
        $this->assertSame([0 => 0], $matches);
        $this->assertSame([-2, 0, -1], [$dx, $dy, $dz]);
        $this->assertSame([], $turned->match($answer, true, true));

        $slidanswer = new model3d([[
            'type' => 0, 'x' => 1, 'y' => 0, 'z' => 1, 'o' => 0, 'dx' => 4, 'dy' => 0, 'dz' => 0,
        ]]);
        $slid = new model3d([[
            'type' => 0, 'x' => 1, 'y' => 0, 'z' => 1, 'o' => 0, 'dx' => 0, 'dy' => 0, 'dz' => 0,
        ]]);
        $this->assertSame([0 => 0], $slid->match($slidanswer, false, true));
        $farslid = new model3d([[
            'type' => 0, 'x' => 1, 'y' => 0, 'z' => 1, 'o' => 0, 'dx' => 20, 'dy' => 0, 'dz' => 0,
        ]]);
        $this->assertSame([], $farslid->match($slidanswer, false, true));

        [$model] = model3d::parse('0:0,0,0,0')->clean($types, 6, 6, 24, false);
        $this->assertSame('0:0,0,0,0', $model->to_string());
    }

    public function test_grades_axle_centred_or_slid_between_technic_bricks(): void {
        $types = [
            0 => (object) [
                'typeno' => 0, 'partnumber' => '3700', 'name' => 'Technic Brick 1 x 2 with Hole',
                'width' => 2, 'depth' => 1, 'height' => 3, 'period' => 2, 'quantity' => 2,
            ],
            1 => (object) [
                'typeno' => 1, 'partnumber' => '3705', 'name' => 'Technic Axle 4',
                'width' => 4, 'depth' => 1, 'height' => 2, 'period' => 2, 'quantity' => 1,
            ],
        ];
        [$answer, $rejected] = model3d::parse('0:4,0,3,0;0:4,0,6,0;1:3,3,5,1,10,-16,0')
            ->clean($types, 8, 8, 24, true);
        $this->assertSame(3, $answer->count());
        $this->assertSame([], $rejected);

        $matching = [
            // The axle exactly in the middle between the two Technic bricks.
            '0:4,0,3,0;0:4,0,6,0;1:3,3,5,1,10,-16,0',
            // The same placement as the builder snaps it from y = 0.
            '0:4,0,3,0;0:4,0,6,0;1:3,0,5,1,10,8,0',
            // A slight slide along the axle, and the axle turned about its own length.
            '0:4,0,3,0;0:4,0,6,0;1:3,3,5,1,10,-16,4',
            '0:4,0,3,0;0:4,0,6,0;1:3,3,5,8,10,-20,0',
        ];
        foreach ($matching as $variant) {
            [$response, $responserejected] = model3d::parse($variant)->clean($types, 8, 8, 24, true);
            $this->assertSame(3, $response->count(), $variant);
            $this->assertSame([], $responserejected, $variant);
            $this->assertCount(3, $response->match($answer, true, true, $types), $variant);
        }

        // One stud towards either brick, or more than the tolerance, does not count.
        $toofar = [
            '0:4,0,3,0;0:4,0,6,0;1:3,3,4,1,10,-16,0',
            '0:4,0,3,0;0:4,0,6,0;1:3,3,6,1,10,-16,0',
            '0:4,0,3,0;0:4,0,6,0;1:3,3,5,1,10,-16,12',
        ];
        foreach ($toofar as $variant) {
            [$response, $responserejected] = model3d::parse($variant)->clean($types, 8, 8, 24, true);
            $this->assertSame(3, $response->count(), $variant);
            $this->assertSame([], $responserejected, $variant);
            $this->assertCount(2, $response->match($answer, true, true, $types), $variant);
        }

        // Shifted sideways off the holes, the axle overlaps and is rejected.
        [$sideways, $sidewaysrejected] = model3d::parse('0:4,0,3,0;0:4,0,6,0;1:4,3,5,1,-30,-16,0')
            ->clean($types, 8, 8, 24, true);
        $this->assertSame(2, $sideways->count());
        $this->assertSame([model3d::REJECT_OVERLAP], array_map(fn($r) => $r[1], $sidewaysrejected));
    }

    public function test_steps_order_and_stages(): void {
        $plain = model3d::parse('0:0,0,0,0;0:2,0,0,0');
        $this->assertSame([], $plain->stages());
        $this->assertSame('0:0,0,0,0;0:2,0,0,0', $plain->to_string());

        $steps = model3d::parse(
            '0:0,0,0,0,0,0,0,0,0,1,1;0:2,0,0,0,0,0,0,0,0,2,2;0:4,0,0,0,0,0,0,0,0,2,3;0:6,0,0,0'
        );
        $this->assertSame(
            '0:0,0,0,0,0,0,0,0,0,1,1;0:2,0,0,0,0,0,0,0,0,2,2;0:4,0,0,0,0,0,0,0,0,2,3;0:6,0,0,0',
            $steps->to_string()
        );
        $stages = $steps->stages();
        $this->assertCount(3, $stages);
        $this->assertSame([1, 3, 4], array_map(fn($stage) => $stage->count(), $stages));
        $this->assertSame('0:0,0,0,0,0,0,0,0,0,1,1', $stages[0]->to_string());
        $this->assertSame(4, $stages[2]->count());

        // Metadata survives cleaning.
        $types = [
            0 => (object) ['typeno' => 0, 'width' => 1, 'depth' => 1, 'height' => 3, 'period' => 1, 'quantity' => 0],
        ];
        [$clean] = $steps->clean($types, 8, 8, 24, false);
        $this->assertSame($steps->to_string(), $clean->to_string());
    }
}
