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

/**
 * Official LDraw colours, taken from LDConfig.ldr.
 *
 * @package    qtype_brickbuild
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace qtype_brickbuild;

/**
 * Official LDraw colour definitions.
 *
 * @package    qtype_brickbuild
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ldrawcolours {
    /** @var array LDraw colour code => [name, hex]. */
    const COLOURS = [
        0 => ['name' => 'Black', 'hex' => '#1B2A34'],
        1 => ['name' => 'Blue', 'hex' => '#1E5AA8'],
        2 => ['name' => 'Green', 'hex' => '#00852B'],
        3 => ['name' => 'Dark Turquoise', 'hex' => '#069D9F'],
        4 => ['name' => 'Red', 'hex' => '#B40000'],
        5 => ['name' => 'Dark Pink', 'hex' => '#D3359D'],
        6 => ['name' => 'Brown', 'hex' => '#543324'],
        7 => ['name' => 'Light Grey', 'hex' => '#8A928D'],
        8 => ['name' => 'Dark Grey', 'hex' => '#545955'],
        9 => ['name' => 'Light Blue', 'hex' => '#97CBD9'],
        10 => ['name' => 'Bright Green', 'hex' => '#58AB41'],
        11 => ['name' => 'Light Turquoise', 'hex' => '#00AAA4'],
        12 => ['name' => 'Salmon', 'hex' => '#F06D61'],
        13 => ['name' => 'Pink', 'hex' => '#F6A9BB'],
        14 => ['name' => 'Yellow', 'hex' => '#FAC80A'],
        15 => ['name' => 'White', 'hex' => '#F4F4F4'],
        16 => ['name' => 'Main Colour', 'hex' => '#FFFF80'],
        17 => ['name' => 'Light Green', 'hex' => '#ADD9A8'],
        18 => ['name' => 'Light Yellow', 'hex' => '#FFD67F'],
        19 => ['name' => 'Tan', 'hex' => '#B0A06F'],
        20 => ['name' => 'Light Violet', 'hex' => '#AFBED6'],
        21 => ['name' => 'Glow In Dark Opaque', 'hex' => '#E0FFB0'],
        22 => ['name' => 'Purple', 'hex' => '#671F81'],
        23 => ['name' => 'Dark Blue Violet', 'hex' => '#0E3E9A'],
        24 => ['name' => 'Edge Colour', 'hex' => '#7F7F7F'],
        25 => ['name' => 'Orange', 'hex' => '#D67923'],
        26 => ['name' => 'Magenta', 'hex' => '#901F76'],
        27 => ['name' => 'Lime', 'hex' => '#A5CA18'],
        28 => ['name' => 'Dark Tan', 'hex' => '#897D62'],
        29 => ['name' => 'Bright Pink', 'hex' => '#FF9ECD'],
        30 => ['name' => 'Medium Lavender', 'hex' => '#A06EB9'],
        31 => ['name' => 'Lavender', 'hex' => '#CDA4DE'],
        32 => ['name' => 'Trans Black IR Lens', 'hex' => '#000000'],
        33 => ['name' => 'Trans Dark Blue', 'hex' => '#0020A0'],
        34 => ['name' => 'Trans Green', 'hex' => '#237841'],
        35 => ['name' => 'Trans Bright Green', 'hex' => '#56E646'],
        36 => ['name' => 'Trans Red', 'hex' => '#C91A09'],
        37 => ['name' => 'Trans Dark Pink', 'hex' => '#DF6695'],
        38 => ['name' => 'Trans Neon Orange', 'hex' => '#FF800D'],
        39 => ['name' => 'Trans Very Light Blue', 'hex' => '#C1DFF0'],
        40 => ['name' => 'Trans Black', 'hex' => '#635F52'],
        41 => ['name' => 'Trans Medium Blue', 'hex' => '#559AB7'],
        42 => ['name' => 'Trans Neon Green', 'hex' => '#C0FF00'],
        43 => ['name' => 'Trans Light Blue', 'hex' => '#AEE9EF'],
        44 => ['name' => 'Trans Bright Reddish Lilac', 'hex' => '#96709F'],
        45 => ['name' => 'Trans Pink', 'hex' => '#FC97AC'],
        46 => ['name' => 'Trans Yellow', 'hex' => '#F5CD2F'],
        47 => ['name' => 'Trans Clear', 'hex' => '#FCFCFC'],
        52 => ['name' => 'Trans Purple', 'hex' => '#A5A5CB'],
        54 => ['name' => 'Trans Neon Yellow', 'hex' => '#DAB000'],
        57 => ['name' => 'Trans Orange', 'hex' => '#F08F1C'],
        60 => ['name' => 'Chrome Antique Brass', 'hex' => '#645A4C'],
        61 => ['name' => 'Chrome Blue', 'hex' => '#6C96BF'],
        62 => ['name' => 'Chrome Green', 'hex' => '#3CB371'],
        63 => ['name' => 'Chrome Pink', 'hex' => '#AA4D8E'],
        64 => ['name' => 'Chrome Black', 'hex' => '#1B2A34'],
        65 => ['name' => 'Rubber Yellow', 'hex' => '#FAC80A'],
        66 => ['name' => 'Rubber Trans Yellow', 'hex' => '#F5CD2F'],
        67 => ['name' => 'Rubber Trans Clear', 'hex' => '#FCFCFC'],
        68 => ['name' => 'Very Light Orange', 'hex' => '#FDC383'],
        69 => ['name' => 'Bright Reddish Lilac', 'hex' => '#8A12A8'],
        70 => ['name' => 'Reddish Brown', 'hex' => '#5F3109'],
        71 => ['name' => 'Light Bluish Grey', 'hex' => '#969696'],
        72 => ['name' => 'Dark Bluish Grey', 'hex' => '#646464'],
        73 => ['name' => 'Medium Blue', 'hex' => '#7396C8'],
        74 => ['name' => 'Medium Green', 'hex' => '#7FC475'],
        75 => ['name' => 'Speckle Black Copper', 'hex' => '#000000'],
        76 => ['name' => 'Speckle Dark Bluish Grey Silver', 'hex' => '#635F61'],
        77 => ['name' => 'Light Pink', 'hex' => '#FECCCF'],
        78 => ['name' => 'Light Nougat', 'hex' => '#FFC995'],
        79 => ['name' => 'Milky White', 'hex' => '#EEEEEE'],
        80 => ['name' => 'Metallic Silver', 'hex' => '#767676'],
        81 => ['name' => 'Metallic Green', 'hex' => '#C2C06F'],
        82 => ['name' => 'Metallic Gold', 'hex' => '#DBAC34'],
        83 => ['name' => 'Metallic Black', 'hex' => '#0A1327'],
        84 => ['name' => 'Medium Nougat', 'hex' => '#AA7D55'],
        85 => ['name' => 'Medium Lilac', 'hex' => '#441A91'],
        86 => ['name' => 'Medium Brown', 'hex' => '#7B5D41'],
        87 => ['name' => 'Metallic Dark Grey', 'hex' => '#3E3C39'],
        89 => ['name' => 'Blue Violet', 'hex' => '#1C58A7'],
        92 => ['name' => 'Nougat', 'hex' => '#BB805A'],
        100 => ['name' => 'Light Salmon', 'hex' => '#F9B7A5'],
        110 => ['name' => 'Violet', 'hex' => '#26469A'],
        112 => ['name' => 'Medium Violet', 'hex' => '#4861AC'],
        114 => ['name' => 'Glitter Trans Dark Pink', 'hex' => '#DF6695'],
        115 => ['name' => 'Medium Lime', 'hex' => '#B7D425'],
        117 => ['name' => 'Glitter Trans Clear', 'hex' => '#EEEEEE'],
        118 => ['name' => 'Aqua', 'hex' => '#9CD6CC'],
        120 => ['name' => 'Light Lime', 'hex' => '#DEEA92'],
        125 => ['name' => 'Light Orange', 'hex' => '#F9A777'],
        128 => ['name' => 'Dark Nougat', 'hex' => '#AD6140'],
        129 => ['name' => 'Glitter Trans Purple', 'hex' => '#640061'],
        132 => ['name' => 'Speckle Black Silver', 'hex' => '#000000'],
        133 => ['name' => 'Speckle Black Gold', 'hex' => '#000000'],
        134 => ['name' => 'Copper', 'hex' => '#764D3B'],
        135 => ['name' => 'Pearl Light Grey', 'hex' => '#A0A0A0'],
        137 => ['name' => 'Metallic Blue', 'hex' => '#5B7590'],
        142 => ['name' => 'Pearl Light Gold', 'hex' => '#DEAC66'],
        148 => ['name' => 'Pearl Dark Grey', 'hex' => '#484D48'],
        150 => ['name' => 'Pearl Very Light Grey', 'hex' => '#989B99'],
        151 => ['name' => 'Very Light Bluish Grey', 'hex' => '#C8C8C8'],
        178 => ['name' => 'Flat Dark Gold', 'hex' => '#83724F'],
        179 => ['name' => 'Flat Silver', 'hex' => '#898788'],
        183 => ['name' => 'Pearl White', 'hex' => '#F6F2DF'],
        184 => ['name' => 'Metallic Bright Red', 'hex' => '#D60026'],
        185 => ['name' => 'Metallic Bright Blue', 'hex' => '#0059A3'],
        186 => ['name' => 'Metallic Dark Green', 'hex' => '#008E3C'],
        189 => ['name' => 'Reddish Gold', 'hex' => '#AC8247'],
        191 => ['name' => 'Bright Light Orange', 'hex' => '#FCAC00'],
        200 => ['name' => 'Lemon Metallic', 'hex' => '#708224'],
        212 => ['name' => 'Bright Light Blue', 'hex' => '#9DC3F7'],
        216 => ['name' => 'Rust', 'hex' => '#872B17'],
        218 => ['name' => 'Reddish Lilac', 'hex' => '#8E5597'],
        219 => ['name' => 'Lilac', 'hex' => '#564E9D'],
        226 => ['name' => 'Bright Light Yellow', 'hex' => '#FFEC6C'],
        227 => ['name' => 'Trans Bright Light Green', 'hex' => '#B5D96C'],
        231 => ['name' => 'Trans Bright Light Orange', 'hex' => '#FCB76D'],
        232 => ['name' => 'Sky Blue', 'hex' => '#77C9D8'],
        234 => ['name' => 'Trans Fire Yellow', 'hex' => '#FBE890'],
        256 => ['name' => 'Rubber Black', 'hex' => '#1B2A34'],
        272 => ['name' => 'Dark Blue', 'hex' => '#19325A'],
        273 => ['name' => 'Rubber Blue', 'hex' => '#1E5AA8'],
        284 => ['name' => 'Trans Reddish Lilac', 'hex' => '#C281A5'],
        285 => ['name' => 'Trans Light Green', 'hex' => '#7DC291'],
        288 => ['name' => 'Dark Green', 'hex' => '#00451A'],
        293 => ['name' => 'Trans Light Blue Violet', 'hex' => '#6BABE4'],
        294 => ['name' => 'Glow In Dark Trans', 'hex' => '#BDC6AD'],
        295 => ['name' => 'Flamingo Pink', 'hex' => '#FF94C2'],
        297 => ['name' => 'Pearl Gold', 'hex' => '#AA7F2E'],
        300 => ['name' => 'Metallic Copper', 'hex' => '#C27F53'],
        302 => ['name' => 'Glitter Trans Light Blue', 'hex' => '#AEE9EF'],
        308 => ['name' => 'Dark Brown', 'hex' => '#352100'],
        313 => ['name' => 'Maersk Blue', 'hex' => '#ABD9FF'],
        320 => ['name' => 'Dark Red', 'hex' => '#720012'],
        321 => ['name' => 'Dark Azure', 'hex' => '#469BC3'],
        322 => ['name' => 'Medium Azure', 'hex' => '#68C3E2'],
        323 => ['name' => 'Light Aqua', 'hex' => '#D3F2EA'],
        324 => ['name' => 'Rubber Red', 'hex' => '#B40000'],
        326 => ['name' => 'Yellowish Green', 'hex' => '#E2F99A'],
        329 => ['name' => 'Glow In Dark White', 'hex' => '#F5F3D7'],
        330 => ['name' => 'Olive Green', 'hex' => '#77774E'],
        334 => ['name' => 'Chrome Gold', 'hex' => '#DFC176'],
        335 => ['name' => 'Sand Red', 'hex' => '#88605E'],
        339 => ['name' => 'Glitter Trans Neon Green', 'hex' => '#C0FF00'],
        341 => ['name' => 'Glitter Trans Orange', 'hex' => '#F08F1C'],
        350 => ['name' => 'Rubber Orange', 'hex' => '#D67923'],
        351 => ['name' => 'Medium Dark Pink', 'hex' => '#F785B1'],
        353 => ['name' => 'Coral', 'hex' => '#FF6D77'],
        360 => ['name' => 'Opal Trans Clear', 'hex' => '#FCFCFC'],
        362 => ['name' => 'Opal Trans Light Blue', 'hex' => '#AEE9EF'],
        363 => ['name' => 'Opal Trans Black', 'hex' => '#635F52'],
        364 => ['name' => 'Opal Trans Dark Pink', 'hex' => '#DF6695'],
        365 => ['name' => 'Opal Trans Purple', 'hex' => '#671F81'],
        366 => ['name' => 'Earth Orange', 'hex' => '#D86D2C'],
        367 => ['name' => 'Opal Trans Green', 'hex' => '#237841'],
        368 => ['name' => 'Vibrant Yellow', 'hex' => '#EDFF21'],
        370 => ['name' => 'Medium Brown', 'hex' => '#755945'],
        373 => ['name' => 'Sand Purple', 'hex' => '#75657D'],
        375 => ['name' => 'Rubber Light Grey', 'hex' => '#8A928D'],
        378 => ['name' => 'Sand Green', 'hex' => '#708E7C'],
        379 => ['name' => 'Sand Blue', 'hex' => '#70819A'],
        383 => ['name' => 'Chrome Silver', 'hex' => '#CECECE'],
        406 => ['name' => 'Rubber Dark Blue', 'hex' => '#19325A'],
        449 => ['name' => 'Rubber Purple', 'hex' => '#671F81'],
        450 => ['name' => 'Fabuland Brown', 'hex' => '#D27744'],
        462 => ['name' => 'Medium Orange', 'hex' => '#F58624'],
        484 => ['name' => 'Dark Orange', 'hex' => '#91501C'],
        490 => ['name' => 'Rubber Lime', 'hex' => '#A5CA18'],
        493 => ['name' => 'Magnet', 'hex' => '#656761'],
        494 => ['name' => 'Electric Contact Alloy', 'hex' => '#D0D0D0'],
        495 => ['name' => 'Electric Contact Copper', 'hex' => '#AE7A59'],
        496 => ['name' => 'Rubber Light Bluish Grey', 'hex' => '#969696'],
        503 => ['name' => 'Very Light Grey', 'hex' => '#BCB4A5'],
        504 => ['name' => 'Rubber Flat Silver', 'hex' => '#898788'],
        507 => ['name' => 'Light Orange Brown', 'hex' => '#FA9C1C'],
        508 => ['name' => 'Fabuland Red', 'hex' => '#FF8014'],
        509 => ['name' => 'Fabuland Orange', 'hex' => '#CF8A47'],
        510 => ['name' => 'Fabuland Pastel Green', 'hex' => '#78FC78'],
        511 => ['name' => 'Rubber White', 'hex' => '#F4F4F4'],
        10002 => ['name' => 'Rubber Green', 'hex' => '#00852B'],
        10010 => ['name' => 'Rubber Bright Green', 'hex' => '#58AB41'],
        10026 => ['name' => 'Rubber Magenta', 'hex' => '#901F76'],
        10030 => ['name' => 'Rubber Medium Lavender', 'hex' => '#A06EB9'],
        10031 => ['name' => 'Rubber Lavender', 'hex' => '#CDA4DE'],
        10035 => ['name' => 'Rubber Trans Bright Green', 'hex' => '#56E646'],
        10036 => ['name' => 'Rubber Trans Red', 'hex' => '#C91A09'],
        10043 => ['name' => 'Rubber Trans Light Blue', 'hex' => '#AEE9EF'],
        10045 => ['name' => 'Metallic Light Blue', 'hex' => '#97CBD9'],
        10046 => ['name' => 'Metallic Pink', 'hex' => '#AD659A'],
        10047 => ['name' => 'Trans Sticker', 'hex' => '#FFFFFF'],
        10049 => ['name' => 'Metallic Light Pink', 'hex' => '#FECCCF'],
        10070 => ['name' => 'Rubber Reddish Brown', 'hex' => '#5F3109'],
        10073 => ['name' => 'Rubber Medium Blue', 'hex' => '#7396C8'],
        10078 => ['name' => 'Rubber Light Nougat', 'hex' => '#FFC995'],
        10226 => ['name' => 'Rubber Bright Light Yellow', 'hex' => '#FFEC6C'],
        10308 => ['name' => 'Rubber Dark Brown', 'hex' => '#352100'],
        10320 => ['name' => 'Rubber Dark Red', 'hex' => '#720012'],
        10321 => ['name' => 'Rubber Dark Azure', 'hex' => '#469BC3'],
        10322 => ['name' => 'Rubber Medium Azure', 'hex' => '#68C3E2'],
        10323 => ['name' => 'Rubber Light Aqua', 'hex' => '#D3F2EA'],
        10351 => ['name' => 'Glitter Trans Bright Green', 'hex' => '#56E646'],
        10366 => ['name' => 'Opal Trans Dark Blue', 'hex' => '#0020A0'],
        10378 => ['name' => 'Rubber Sand Green', 'hex' => '#708E7C'],
        10484 => ['name' => 'Rubber Dark Orange', 'hex' => '#91501C'],
    ];

    /**
     * Options for a colour select: code => name.
     *
     * @return array
     */
    public static function get_colour_options(): array {
        $options = [];
        foreach (self::COLOURS as $code => $colour) {
            $options[(string) $code] = $colour['name'];
        }
        return $options;
    }

    /**
     * One colour, with a fallback for unknown codes.
     *
     * @param string|int $code
     * @return array [name, hex]
     */
    public static function get($code): array {
        $code = (string) $code;
        if (isset(self::COLOURS[$code])) {
            return self::COLOURS[$code];
        }
        return ['name' => 'Colour ' . $code, 'hex' => '#999999'];
    }
}
