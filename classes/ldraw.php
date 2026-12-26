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
 * Loads and converts LDraw parts on the server.
 *
 * The conversion follows the one used by the standalone brick builder: an
 * LDraw part is read from the configured parts library, its triangles, lines
 * and studs are collected, and the geometry is re-oriented so Y is up and the
 * bottom centre of the part is at the origin. Converted parts are cached.
 *
 * @package    qtype_brickbuild
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ldraw {
    /** Default LDraw parts library base URL. */
    const DEFAULT_URL = 'https://raw.githubusercontent.com/gkjohnson/ldraw-parts-library/master/complete/ldraw/';

    /** Maximum number of LDraw files read for one part. */
    const MAX_FILES = 200;

    /** Maximum number of triangles in one part. */
    const MAX_TRIANGLES = 200000;

    /** @var array raw LDraw files loaded in this request, name => file tree. */
    protected static $files = [];

    /** @var array names currently being loaded, for cycle detection. */
    protected static $loading = [];

    /**
     * The configured LDraw library URL, with a trailing slash.
     *
     * @return string
     */
    public static function base_url(): string {
        $url = get_config('qtype_brickbuild', 'ldrawurl');
        if (!$url) {
            $url = self::DEFAULT_URL;
        }
        return rtrim($url, '/') . '/';
    }

    /**
     * Load and convert one LDraw part.
     *
     * @param string $number part number, for example 3001.
     * @return array part geometry and metadata.
     */
    public static function get_part(string $number): array {
        $number = strtolower(trim($number));
        if ($number === '' || !preg_match('/^[a-z0-9_.-]+$/', $number) || strlen($number) > 80) {
            throw new \moodle_exception('errorpartnumber', 'qtype_brickbuild', '', $number);
        }
        $pre = __DIR__ . '/../pregenerated/catalog/' . $number . '.json';
        if (is_readable($pre)) {
            $part = json_decode((string) file_get_contents($pre), true);
            if (is_array($part) && !empty($part['tris'])) {
                return $part;
            }
        }
        $cache = \cache::make('qtype_brickbuild', 'ldraw');
        $version = (string) (get_config('qtype_brickbuild', 'version') ?: '0');
        $key = 'part_' . sha1(self::base_url() . '|' . $version . '|' . $number);
        $cached = $cache->get($key);
        if (is_array($cached)) {
            return $cached;
        }

        self::$files = [];
        self::$loading = [];
        $file = self::load($number . '.dat');
        $title = $file['title'];
        if (preg_match('/^~Moved to\s+/i', $title)) {
            foreach ($file['items'] as $item) {
                if ($item['type'] === 1 && !empty($item['child']['title'])) {
                    $title = $item['child']['title'];
                    break;
                }
            }
        }
        $title = self::clean_text(ltrim(trim($title), '='));
        $title = preg_replace('/\s+/', ' ', $title);
        if ($title === '') {
            $title = 'Part ' . $number;
        }

        $out = ['tris' => [], 'lines' => [], 'studs' => [], 'body' => [], 'credits' => []];
        self::walk($file, [[1, 0, 0], [0, 1, 0], [0, 0, 1]], [0, 0, 0], $out, false);
        if (empty($out['body'])) {
            throw new \moodle_exception('errorpartempty', 'qtype_brickbuild', '', $number);
        }
        if (count($out['tris']) / 9 > self::MAX_TRIANGLES) {
            throw new \moodle_exception('errorparttoolarge', 'qtype_brickbuild', '', $number);
        }

        $range = function (int $i) use ($out): array {
            $min = INF;
            $max = -INF;
            foreach ($out['body'] as $v) {
                $min = min($min, $v[$i]);
                $max = max($max, $v[$i]);
            }
            return [$min, $max];
        };
        [$x0, $x1] = $range(0);
        [$y0, $bottom] = $range(1);
        [$z0, $z1] = $range(2);
        $cx = ($x0 + $x1) / 2;
        $cz = ($z0 + $z1) / 2;
        $round = fn($n) => round($n, 2);
        // LDraw is Y-down; turn it so Y is up and bottom centre is the origin.
        $move = function (array $v) use ($cx, $bottom, $cz, $round): array {
            return [$round($v[0] - $cx), $round($bottom - $v[1]), $round($cz - $v[2])];
        };
        $w = (int) round(($x1 - $x0) / 20);
        $d = (int) round(($z1 - $z0) / 20);
        $h = (int) round(($bottom - $y0) / 8);
        if ($w < 1 || $d < 1 || $h < 1) {
            throw new \moodle_exception('errorpartempty', 'qtype_brickbuild', '', $number);
        }
        $studs = [];
        foreach ($out['studs'] as $s) {
            $m = $move($s);
            if (abs($m[1] - $h * 8) < 1) {
                $studs[] = [$m[0], $m[2]];
            }
        }
        $tris = [];
        foreach ($out['tris'] as $v) {
            $m = $move($v);
            $tris[] = $m[0];
            $tris[] = $m[1];
            $tris[] = $m[2];
        }
        $lines = [];
        foreach ($out['lines'] as $v) {
            $m = $move($v);
            $lines[] = $m[0];
            $lines[] = $m[1];
            $lines[] = $m[2];
        }
        $credits = array_values(array_unique(array_map([self::class, 'clean_text'], array_keys($out['credits']))));
        sort($credits);
        $period = stripos($title, 'Slope') === 0 ? 4 : ($w === $d ? 1 : 2);
        $part = [
            'partnumber' => $number,
            'name' => $title,
            'w' => $w,
            'd' => $d,
            'h' => $h,
            'period' => $period,
            'studs' => $studs,
            'tris' => $tris,
            'lines' => $lines,
            'credits' => $credits,
        ];
        $cache->set($key, $part);
        return $part;
    }

    /**
     * Make sure a string is valid UTF-8, converting old LDraw Latin-1 text if needed.
     *
     * @param string $text
     * @return string
     */
    public static function clean_text(string $text): string {
        if (function_exists('mb_check_encoding') && !mb_check_encoding($text, 'UTF-8')) {
            $converted = mb_convert_encoding($text, 'UTF-8', 'ISO-8859-1');
            if (is_string($converted) && $converted !== '') {
                $text = $converted;
            }
        }
        return $text;
    }

    /**
     * Download a file from the configured LDraw library.
     *
     * @param string $path path inside the library, for example parts/3001.dat.
     * @return string file contents.
     */
    protected static function download_text(string $path): string {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $parts = explode('/', $path);
        $clean = [];
        foreach ($parts as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                continue;
            }
            $clean[] = $part;
        }
        $url = self::base_url() . implode('/', $clean);
        $result = download_file_content($url, null, null, false, 30, 10, false, null, 0, null, 10, 'Moodle qtype_brickbuild');
        if ($result === false) {
            throw new \moodle_exception('errorpartfetch', 'qtype_brickbuild', '', $path);
        }
        return $result;
    }

    /**
     * Load an LDraw file and its child files.
     *
     * @param string $name file name, optionally with s/, parts/ or p/ prefix.
     * @return array ['title', 'credit', 'items'].
     */
    protected static function load(string $name): array {
        $name = strtolower(str_replace('\\', '/', $name));
        $name = preg_replace('/^\.?\/?(parts|p)\//', '', $name);
        if ($name === '' || strpos($name, '..') !== false) {
            throw new \moodle_exception('errorpartfetch', 'qtype_brickbuild', '', $name);
        }
        if (isset(self::$files[$name])) {
            return self::$files[$name];
        }
        if (isset(self::$loading[$name])) {
            throw new \moodle_exception('errorpartload', 'qtype_brickbuild', '', $name);
        }
        if (count(self::$files) >= self::MAX_FILES) {
            throw new \moodle_exception('errorparttoolarge', 'qtype_brickbuild', '', $name);
        }
        self::$loading[$name] = true;
        try {
            $cache = \cache::make('qtype_brickbuild', 'ldraw');
            $version = (string) (get_config('qtype_brickbuild', 'version') ?: '0');
            $rawkey = 'raw_' . sha1(self::base_url() . '|' . $version . '|' . $name);
            $raw = $cache->get($rawkey);
            if (!is_array($raw) || !isset($raw['text']) || !isset($raw['path'])) {
                $ispart = strpos($name, 's/') === 0 || preg_match('/^\d+[a-z]?\.dat$/', $name);
                $folders = $ispart ? ['parts/', 'p/'] : ['p/', 'parts/'];
                $text = null;
                $path = '';
                $last = null;
                foreach ($folders as $folder) {
                    try {
                        $path = $folder . $name;
                        $text = self::download_text($path);
                        break;
                    } catch (\Throwable $e) {
                        $last = $e;
                    }
                }
                if ($text === null) {
                    throw $last ?? new \moodle_exception('errorpartfetch', 'qtype_brickbuild', '', $name);
                }
                $raw = ['text' => $text, 'path' => $path];
                $cache->set($rawkey, $raw);
            }
            $lines = preg_split('/\r?\n/', $raw['text']);
            $find = function (string $tag) use ($lines): ?string {
                foreach ($lines as $line) {
                    if (strpos($line, $tag) === 0) {
                        return trim(substr($line, strlen($tag)));
                    }
                }
                return null;
            };
            $title = isset($lines[0]) ? trim(substr($lines[0], 1)) : $name;
            $title = preg_replace('/\s+/', ' ', $title);
            $author = self::clean_text($find('0 Author:') ?? 'unknown');
            $license = self::clean_text($find('0 !LICENSE') ?? 'see LDraw CAreadme');
            $title = self::clean_text($title);
            $file = [
                'title' => $title,
                'credit' => self::clean_text($raw['path'] . ': ' . $author . '. ' . $license),
                'items' => [],
            ];
            foreach ($lines as $i => $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                $f = preg_split('/\s+/', $line);
                $type = (int) $f[0];
                if ($type === 1 && count($f) >= 15) {
                    $n = [];
                    for ($k = 2; $k < 14; $k++) {
                        $n[] = (float) $f[$k];
                    }
                    $childname = strtolower(implode(' ', array_slice($f, 14)));
                    $file['items'][] = [
                        'type' => 1,
                        'n' => $n,
                        'name' => $childname,
                        'child' => self::load($childname),
                    ];
                } else if ($type >= 2 && $type <= 4 && count($f) >= 2 + $type * 3) {
                    $n = [];
                    for ($k = 2; $k < 2 + $type * 3; $k++) {
                        $n[] = (float) $f[$k];
                    }
                    $file['items'][] = ['type' => $type, 'n' => $n];
                }
            }
            self::$files[$name] = $file;
            return $file;
        } finally {
            unset(self::$loading[$name]);
        }
    }

    /**
     * Apply a rotation matrix and translation to a point.
     *
     * @param array $m 3x3 matrix.
     * @param array $t translation.
     * @param array $v point.
     * @return array
     */
    protected static function apply(array $m, array $t, array $v): array {
        return [
            $m[0][0] * $v[0] + $m[0][1] * $v[1] + $m[0][2] * $v[2] + $t[0],
            $m[1][0] * $v[0] + $m[1][1] * $v[1] + $m[1][2] * $v[2] + $t[1],
            $m[2][0] * $v[0] + $m[2][1] * $v[1] + $m[2][2] * $v[2] + $t[2],
        ];
    }

    /**
     * Walk a loaded LDraw file and collect geometry and studs.
     *
     * @param array $file loaded LDraw file.
     * @param array $m rotation matrix.
     * @param array $t translation.
     * @param array $out collected output arrays.
     * @param bool $instud whether we are inside a stud.
     * @param int $depth recursion depth.
     */
    protected static function walk(array $file, array $m, array $t, array &$out, bool $instud, int $depth = 0): void {
        if ($depth > 80) {
            throw new \moodle_exception('errorparttoolarge', 'qtype_brickbuild', '', $file['title'] ?? '');
        }
        $out['credits'][$file['credit']] = true;
        foreach ($file['items'] as $item) {
            $n = $item['n'];
            if ($item['type'] === 1) {
                $c = [
                    [$n[3], $n[4], $n[5]],
                    [$n[6], $n[7], $n[8]],
                    [$n[9], $n[10], $n[11]],
                ];
                $m2 = [];
                for ($r = 0; $r < 3; $r++) {
                    $row = $m[$r];
                    $m2[$r] = [];
                    for ($j = 0; $j < 3; $j++) {
                        $m2[$r][$j] = $row[0] * $c[0][$j] + $row[1] * $c[1][$j] + $row[2] * $c[2][$j];
                    }
                }
                $t2 = self::apply($m, $t, [$n[0], $n[1], $n[2]]);
                $isstud = in_array($item['name'], ['stud.dat', 'stud2.dat', 'stud2a.dat'], true);
                if ($isstud) {
                    $out['studs'][] = $t2;
                }
                self::walk($item['child'], $m2, $t2, $out, $instud || $isstud, $depth + 1);
            } else {
                $v = [];
                for ($i = 0; $i < $item['type']; $i++) {
                    $v[] = self::apply($m, $t, [$n[$i * 3], $n[$i * 3 + 1], $n[$i * 3 + 2]]);
                }
                if (!$instud) {
                    foreach ($v as $vx) {
                        $out['body'][] = $vx;
                    }
                }
                if ($item['type'] === 2) {
                    foreach ($v as $vx) {
                        $out['lines'][] = $vx;
                    }
                } else {
                    $out['tris'][] = $v[0];
                    $out['tris'][] = $v[1];
                    $out['tris'][] = $v[2];
                    if ($item['type'] === 4) {
                        $out['tris'][] = $v[0];
                        $out['tris'][] = $v[2];
                        $out['tris'][] = $v[3];
                    }
                }
            }
        }
    }
}
