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
 * Unit tests for server-side 3D rendering (SVG fallback and PNG pictures).
 *
 * @package    qtype_brickbuild
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(render3d::class)]
final class render3d_test extends \advanced_testcase {
    /**
     * A cube-like geometry fixture.
     *
     * @return array
     */
    protected function geometry(): array {
        return [
            'w' => 1,
            'd' => 1,
            'h' => 3,
            'tris' => [
                // Top face.
                -10, 24, -10, 10, 24, -10, 10, 24, 10,
                -10, 24, -10, 10, 24, 10, -10, 24, 10,
                // Two visible sides.
                -10, 0, 10, 10, 0, 10, 10, 24, 10,
                -10, 0, 10, 10, 24, 10, -10, 24, 10,
                10, 0, -10, 10, 0, 10, 10, 24, 10,
                10, 0, -10, 10, 24, 10, 10, 24, -10,
            ],
            'lines' => [],
        ];
    }

    /**
     * A model with one brick of one type.
     *
     * @return array [model3d, types]
     */
    protected function model_and_types(): array {
        $type = (object) [
            'colour' => '4',
            'geometry' => $this->geometry(),
            'width' => 1,
            'depth' => 1,
            'height' => 3,
        ];
        return [new model3d([['type' => 0, 'x' => 1, 'y' => 0, 'z' => 1, 'o' => 0]]), [0 => $type]];
    }

    public function test_svg_contains_a_polygon_and_label(): void {
        [$model, $types] = $this->model_and_types();
        $svg = render3d::render($model, $types, [4, 4], null, 'A red brick');
        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringContainsString('<polygon', $svg);
        $this->assertStringContainsString('aria-label="A red brick"', $svg);
    }

    public function test_png_rendering(): void {
        if (!function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('GD extension is not installed.');
        }
        [$model, $types] = $this->model_and_types();
        $png = render3d::render_png($model, $types, [4, 4]);
        $this->assertNotNull($png);
        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", $png);
        $info = getimagesizefromstring($png);
        $this->assertNotFalse($info);
        $this->assertLessThanOrEqual(render3d::MAX_PNG_WIDTH, $info[0]);
        $this->assertLessThanOrEqual(render3d::MAX_PNG_HEIGHT, $info[1]);
    }

    public function test_rotated_brick_renders(): void {
        [$model, $types] = $this->model_and_types();
        $tilted = new model3d([[
            'type' => 0, 'x' => 1, 'y' => 0, 'z' => 1,
            'o' => model3d::rotate_orientation(0, 'X', 1),
        ]]);
        $svg = render3d::render($tilted, $types, [4, 4], null, 'Tilted');
        $this->assertStringContainsString('<polygon', $svg);
    }

    public function test_baseplate_shows_orientation_marker(): void {
        [$model, $types] = $this->model_and_types();
        $svg = render3d::render($model, $types, [4, 4], null, 'Marked baseplate');
        foreach (['#455a64', '#ffc107', '#42a5f5', '#ff7043', '#ffffff', '#d32f2f'] as $colour) {
            $this->assertStringContainsString('fill="' . $colour . '"', $svg);
        }

        $unmarked = render3d::render($model, $types, null, null, 'No baseplate');
        $this->assertStringNotContainsString('#d32f2f', $unmarked);
        $this->assertStringNotContainsString('#ffc107', $unmarked);
    }

    public function test_empty_model_renders_nothing(): void {
        [$unused, $types] = $this->model_and_types();
        $this->assertSame('', render3d::render(new model3d(), $types, [4, 4], null, 'Empty'));
    }
}
