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
 * Question type class for the brickbuild question type.
 *
 * @package    qtype_brickbuild
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/questionlib.php');
require_once($CFG->dirroot . '/question/engine/lib.php');
require_once($CFG->dirroot . '/question/type/brickbuild/question.php');

/**
 * The brickbuild question type.
 *
 * @package    qtype_brickbuild
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_brickbuild extends question_type {
    /** File area holding the uploaded picture of the model (itemid is the question id). */
    const FILEAREA_IMAGE = 'brickimage';

    /** File area holding the question audio, such as the question read aloud (itemid is the question id). */
    const FILEAREA_AUDIO = 'questionaudio';

    /** File area holding the converted 3D part geometry files (itemid is the question id). */
    const FILEAREA_GEOMETRY = 'partgeometry';

    /** File area holding the pre-rendered 3D answer picture (itemid is the question id). */
    const FILEAREA_ANSWER = 'answerpicture';

    /** Builder mode: the 2D picture builder. */
    const BUILDER_2D = 0;

    /** Builder mode: the 3D model builder. */
    const BUILDER_3D = 1;

    /** Table holding the 3D brick types of each question. */
    const BRICKS3_TABLE = 'qtype_brickbuild_3d_bricks';

    /** Narrowest 3D baseplate, in studs. */
    const MIN_PLATE_SIZE = 4;
    /** Widest 3D baseplate, in studs. */
    const MAX_PLATE_SIZE = 32;
    /** Default 3D baseplate width and depth. */
    const DEFAULT_PLATE_SIZE = 8;
    /** Lowest 3D maximum height, in 8-LDU units. */
    const MIN_MAX_HEIGHT = 3;
    /** Highest 3D maximum height, in 8-LDU units. */
    const MAX_MAX_HEIGHT = 60;
    /** Default 3D maximum height (eight bricks high). */
    const DEFAULT_MAX_HEIGHT = 24;
    /** Most 3D brick types a question can have. */
    const MAX_3D_BRICK_TYPES = 20;

    /** Longest side, in pixels, an uploaded picture is saved at. */
    const IMAGE_MAX_SIZE = 1200;

    /** Table holding the brick types of each question. */
    const BRICKS_TABLE = 'qtype_brickbuild_bricks';

    /** Narrowest canvas, in studs. */
    const MIN_CANVAS_WIDTH = 6;
    /** Widest canvas, in studs. */
    const MAX_CANVAS_WIDTH = 24;
    /** Default canvas width. */
    const DEFAULT_CANVAS_WIDTH = 12;
    /** Lowest canvas, in rows. */
    const MIN_CANVAS_HEIGHT = 4;
    /** Highest canvas, in rows. */
    const MAX_CANVAS_HEIGHT = 16;
    /** Default canvas height. */
    const DEFAULT_CANVAS_HEIGHT = 8;
    /** Most brick types a question can have. */
    const MAX_BRICK_TYPES = 20;

    /** @var array the brick types a new question starts with: [shape, width, height, colour, quantity]. */
    const STARTER_BRICKS = [
        ['brick', 2, 1, 'red', 0],
        ['brick', 4, 1, 'blue', 0],
        ['brick', 2, 1, 'yellow', 0],
        ['slopeleft', 2, 1, 'green', 0],
    ];

    /** The fields of a brick type, as in the form and the bricks table. */
    const BRICK_FIELDS = ['shape', 'width', 'height', 'colour', 'quantity'];

    /** The fields of a 3D brick type, as in the 3D bricks table. */
    const BRICK3_FIELDS = ['partnumber', 'colour', 'quantity'];

    /** The confetti for new questions, and for those from before it could be chosen. */
    const CONFETTI_DEFAULT = 'realistic';

    #[\Override]
    public function extra_question_fields() {
        return [
            'qtype_brickbuild_options',
            'buildermode',
            'platewidth',
            'platedepth',
            'maxheight',
            'canvaswidth',
            'canvasheight',
            'gravity',
            'positionmode',
            'showgrid',
            'gradingmode',
            'checkpartial',
            'imagesource',
            'imagealt',
            'answermodel',
            'extrahelp',
            'guide',
            'confetti',
            'confettitext',
        ];
    }

    /**
     * Whether confetti can be thrown: local_confetti, which throws it, is installed.
     *
     * @return bool
     */
    public static function confetti_available(): bool {
        return class_exists(\local_confetti\api::class);
    }

    /**
     * The choices for the canvas width.
     *
     * @return array studs => studs.
     */
    public static function get_canvas_width_options(): array {
        $range = range(self::MIN_CANVAS_WIDTH, self::MAX_CANVAS_WIDTH);
        return array_combine($range, $range);
    }

    /**
     * The choices for the canvas height.
     *
     * @return array rows => rows.
     */
    public static function get_canvas_height_options(): array {
        $range = range(self::MIN_CANVAS_HEIGHT, self::MAX_CANVAS_HEIGHT);
        return array_combine($range, $range);
    }

    /**
     * The choices for where the model must be.
     *
     * @return array mode => name.
     */
    public static function get_position_mode_options(): array {
        return [
            qtype_brickbuild_question::POSITION_ANYWHERE => get_string('positionanywhere', 'qtype_brickbuild'),
            qtype_brickbuild_question::POSITION_EXACT => get_string('positionexact', 'qtype_brickbuild'),
        ];
    }

    /**
     * The choices for the grading mode.
     *
     * @return array mode => name.
     */
    public static function get_grading_mode_options(): array {
        return [
            qtype_brickbuild_question::GRADING_PARTIAL => get_string('gradingpartial', 'qtype_brickbuild'),
            qtype_brickbuild_question::GRADING_ALL_OR_NOTHING => get_string('gradingallornothing', 'qtype_brickbuild'),
            qtype_brickbuild_question::GRADING_FREE => get_string('gradingfree', 'qtype_brickbuild'),
        ];
    }

    /**
     * Options for 3D baseplate width.
     *
     * @return array
     */
    public static function get_plate_width_options(): array {
        $range = range(self::MIN_PLATE_SIZE, self::MAX_PLATE_SIZE);
        return array_combine($range, $range);
    }

    /**
     * Options for 3D baseplate depth.
     *
     * @return array
     */
    public static function get_plate_depth_options(): array {
        $range = range(self::MIN_PLATE_SIZE, self::MAX_PLATE_SIZE);
        return array_combine($range, $range);
    }

    /**
     * Options for 3D maximum height.
     *
     * @return array
     */
    public static function get_max_height_options(): array {
        $range = range(self::MIN_MAX_HEIGHT, self::MAX_MAX_HEIGHT, 3);
        return array_combine($range, $range);
    }

    /**
     * Options for the builder mode.
     *
     * @return array
     */
    public static function get_builder_mode_options(): array {
        return [
            self::BUILDER_2D => get_string('builder2d', 'qtype_brickbuild'),
            self::BUILDER_3D => get_string('builder3d', 'qtype_brickbuild'),
        ];
    }

    /**
     * 3D brick type rows from form data, keyed by typeno.
     *
     * @param array $rows row number => [partnumber, colour, quantity]
     * @return \stdClass[] typeno => type
     */
    public static function bricks3_from_form(array $rows): array {
        $types = [];
        foreach ($rows as $typeno => $row) {
            $row = (array) $row;
            $partnumber = strtolower(trim((string) ($row['partnumber'] ?? '')));
            if ($partnumber === '') {
                continue;
            }
            $types[(int) $typeno] = (object) [
                'typeno' => (int) $typeno,
                'partnumber' => $partnumber,
                'colour' => trim((string) ($row['colour'] ?? '0')),
                'quantity' => max(0, (int) ($row['quantity'] ?? 0)),
            ];
        }
        return $types;
    }

    /**
     * Decode and validate a PNG data URL submitted by the teacher form.
     *
     * @param string $data
     * @return string|null PNG bytes, or null if invalid or too large.
     */
    public static function decode_answer_picture_data(string $data): ?string {
        $data = trim($data);
        if (!preg_match('/^data:image\/png;base64,([A-Za-z0-9+\/=]+)$/', $data, $matches)) {
            return null;
        }
        $png = base64_decode($matches[1], true);
        if (!is_string($png) || $png === '' || strlen($png) > 5 * 1024 * 1024) {
            return null;
        }
        if (strncmp($png, "\x89PNG\r\n\x1a\n", 8) !== 0) {
            return null;
        }
        if (function_exists('getimagesizefromstring')) {
            $info = getimagesizefromstring($png);
            if (
                !$info || ($info[2] ?? 0) !== IMAGETYPE_PNG || $info[0] < 32 || $info[1] < 32
                    || $info[0] > 2400 || $info[1] > 2400
            ) {
                return null;
            }
        }
        return $png;
    }

    /**
     * 3D brick type rows from the JSON used by the visual brick picker.
     *
     * @param string $json
     * @return \stdClass[] typeno => type
     */
    public static function bricks3_from_json(string $json): array {
        $rows = json_decode($json, true);
        if (!is_array($rows)) {
            return [];
        }
        $types = [];
        $next = 0;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $partnumber = strtolower(trim((string) ($row['partnumber'] ?? '')));
            if ($partnumber === '') {
                continue;
            }
            $typeno = isset($row['typeno']) && is_numeric($row['typeno']) ? (int) $row['typeno'] : $next;
            if ($typeno < 0) {
                $typeno = $next;
            }
            while (isset($types[$typeno])) {
                $typeno++;
            }
            $types[$typeno] = (object) [
                'typeno' => $typeno,
                'partnumber' => $partnumber,
                'colour' => trim((string) ($row['colour'] ?? '0')),
                'quantity' => max(0, (int) ($row['quantity'] ?? 0)),
            ];
            $next = max($next, $typeno + 1);
        }
        ksort($types);
        return $types;
    }

    /**
     * Resolve and enrich one 3D brick type using the LDraw library.
     *
     * @param \stdClass $type with partnumber, colour, quantity, typeno.
     * @return array [type record, geometry array]
     */
    public static function resolve_3d_type(\stdClass $type): array {
        $part = \qtype_brickbuild\ldraw::get_part($type->partnumber);
        $record = (object) [
            'typeno' => (int) $type->typeno,
            'partnumber' => strtolower($part['partnumber']),
            'name' => $part['name'],
            'colour' => (string) $type->colour,
            'quantity' => (int) $type->quantity,
            'width' => (int) $part['w'],
            'depth' => (int) $part['d'],
            'height' => (int) $part['h'],
            'period' => (int) $part['period'],
            'studs' => json_encode($part['studs']),
        ];
        return [$record, $part];
    }

    /**
     * A description of a 3D model for alt text.
     *
     * @param \qtype_brickbuild\model3d $model
     * @param \stdClass[] $types typeno => type with name and colour.
     * @return string
     */
    public static function describe_model3d(\qtype_brickbuild\model3d $model, array $types): string {
        $parts = [];
        foreach ($model->count_by_type() as $typeno => $count) {
            if (!isset($types[$typeno])) {
                continue;
            }
            $type = $types[$typeno];
            $colour = \qtype_brickbuild\ldrawcolours::get($type->colour);
            $label = $colour['name'] . ' ' . strtolower($type->name);
            $parts[] = get_string('summarisetype', 'qtype_brickbuild', (object) ['count' => $count, 'brick' => $label]);
        }
        return get_string($model->count() === 1 ? 'imagealtdrawnone' : 'imagealtdrawn', 'qtype_brickbuild', (object) [
            'count' => $model->count(),
            'bricks' => implode('; ', $parts),
        ]);
    }

    /**
     * What is wrong with a 3D answer model, if anything.
     *
     * @param string $value
     * @param \stdClass[] $types typeno => type
     * @param int $width
     * @param int $depth
     * @param int $maxheight
     * @param bool $gravity
     * @return string|null
     */
    public static function get_answer_model_error3d(
        string $value,
        array $types,
        int $width,
        int $depth,
        int $maxheight,
        bool $gravity
    ): ?string {
        $parts = array_filter(array_map('trim', explode(';', $value)), fn($part) => $part !== '');
        if (!$parts) {
            return get_string('errormodelempty', 'qtype_brickbuild');
        }
        $model = \qtype_brickbuild\model3d::parse($value);
        if ($model->count() !== count($parts)) {
            return get_string('errormodelunreadable3d', 'qtype_brickbuild');
        }
        [, $rejected] = $model->clean($types, $width, $depth, $maxheight, $gravity);
        if ($rejected) {
            [$brick, $reason] = $rejected[0];
            $a = (int) ($brick['a'] ?? 0);
            $text = "{$brick['type']}:{$brick['x']},{$brick['y']},{$brick['z']},{$brick['o']}";
            if ($brick['dx'] || $brick['dy'] || $brick['dz'] || $a) {
                $text .= ",{$brick['dx']},{$brick['dy']},{$brick['dz']},0";
                if ($a) {
                    $text .= ",{$a}";
                }
            }
            return get_string('errormodel' . $reason, 'qtype_brickbuild', (object) [
                'brick' => $text,
                'type' => $brick['type'],
            ]);
        }
        return null;
    }

    /**
     * Normalise 3D brick type records.
     *
     * @param \stdClass[] $bricks
     * @return \stdClass[] typeno => type
     */
    public static function normalise_bricks3(array $bricks): array {
        $types = [];
        foreach ($bricks as $brick) {
            $studs = is_string($brick->studs ?? null) ? (json_decode($brick->studs, true) ?: []) : ($brick->studs ?? []);
            $types[(int) $brick->typeno] = (object) [
                'typeno' => (int) $brick->typeno,
                'partnumber' => (string) ($brick->partnumber ?? ''),
                'name' => (string) ($brick->name ?? ''),
                'colour' => (string) ($brick->colour ?? '0'),
                'quantity' => (int) ($brick->quantity ?? 0),
                'width' => (int) ($brick->width ?? 1),
                'depth' => (int) ($brick->depth ?? 1),
                'height' => (int) ($brick->height ?? 3),
                'period' => (int) ($brick->period ?? 4),
                'studs' => $studs,
            ];
        }
        ksort($types);
        return $types;
    }

    /**
     * The choices for where the picture comes from.
     *
     * @return array source => name.
     */
    public static function get_image_source_options(): array {
        return [
            qtype_brickbuild_question::IMAGE_DRAWN => get_string('imagedrawn', 'qtype_brickbuild'),
            qtype_brickbuild_question::IMAGE_UPLOADED => get_string('imageuploaded', 'qtype_brickbuild'),
        ];
    }

    /**
     * The brick types in form data, as records keyed by typeno. Rows without
     * a shape are not used. The typeno is the row number, so the answer model
     * keeps working when a row above is emptied.
     *
     * @param array $rows row number => [shape, width, height, colour, quantity], as from the form.
     * @return \stdClass[] typeno => brick type.
     */
    public static function bricks_from_form(array $rows): array {
        $types = [];
        foreach ($rows as $typeno => $row) {
            $row = (array) $row;
            if (trim((string) ($row['shape'] ?? '')) === '') {
                continue;
            }
            $type = (object) ['typeno' => (int) $typeno];
            foreach (self::BRICK_FIELDS as $field) {
                $type->$field = $row[$field] ?? '';
            }
            $types[(int) $typeno] = $type;
        }
        return self::normalise_bricks($types);
    }

    /**
     * A description of a model for the picture, e.g. "A model of 3 bricks: ...".
     *
     * @param \qtype_brickbuild\model $model
     * @param \stdClass[] $types typeno => brick type.
     * @return string
     */
    public static function describe_model(\qtype_brickbuild\model $model, array $types): string {
        $parts = [];
        foreach ($model->count_by_type() as $typeno => $count) {
            if (isset($types[$typeno])) {
                $parts[] = get_string('summarisetype', 'qtype_brickbuild', (object) [
                    'count' => $count,
                    'brick' => \qtype_brickbuild\bricks::get_label($types[$typeno]),
                ]);
            }
        }
        return get_string($model->count() === 1 ? 'imagealtdrawnone' : 'imagealtdrawn', 'qtype_brickbuild', (object) [
            'count' => $model->count(),
            'bricks' => implode('; ', $parts),
        ]);
    }

    /**
     * What is wrong with the answer model, if anything.
     *
     * @param string $value the answer model as typed.
     * @param \stdClass[] $types brick types, typeno => type.
     * @param int $width canvas width.
     * @param int $height canvas height.
     * @param bool $gravity
     * @return string|null the error, or null if the model is fine.
     */
    public static function get_answer_model_error(string $value, array $types, int $width, int $height, bool $gravity): ?string {
        $parts = array_filter(array_map('trim', explode(';', $value)), fn($part) => $part !== '');
        if (!$parts) {
            return get_string('errormodelempty', 'qtype_brickbuild');
        }
        $model = \qtype_brickbuild\model::parse($value);
        if ($model->count() !== count($parts)) {
            return get_string('errormodelunreadable', 'qtype_brickbuild');
        }
        [, $rejected] = $model->clean($types, $width, $height, $gravity);
        if ($rejected) {
            [$brick, $reason] = $rejected[0];
            return get_string('errormodel' . $reason, 'qtype_brickbuild', (object) [
                'brick' => "{$brick['type']}:{$brick['col']},{$brick['row']}",
                'type' => $brick['type'],
            ]);
        }
        return null;
    }

    /**
     * The choices for the guide on the canvas.
     *
     * @return array guide => name.
     */
    public static function get_guide_options(): array {
        return [
            qtype_brickbuild_question::GUIDE_NONE => get_string('guidenone', 'qtype_brickbuild'),
            qtype_brickbuild_question::GUIDE_OUTLINE => get_string('guideoutline', 'qtype_brickbuild'),
        ];
    }

    /**
     * Options for the draft area of the question audio.
     *
     * @return array
     */
    public static function audio_file_options(): array {
        return ['subdirs' => 0, 'maxbytes' => 0, 'maxfiles' => 1, 'accepted_types' => ['web_audio']];
    }

    /**
     * Options for the draft area of the uploaded picture.
     *
     * @return array
     */
    public static function image_file_options(): array {
        return ['subdirs' => 0, 'maxbytes' => 0, 'maxfiles' => 1, 'accepted_types' => ['web_image']];
    }

    #[\Override]
    public function move_files($questionid, $oldcontextid, $newcontextid) {
        parent::move_files($questionid, $oldcontextid, $newcontextid);
        foreach (
            [
                self::FILEAREA_IMAGE,
                self::FILEAREA_AUDIO,
                self::FILEAREA_GEOMETRY,
                self::FILEAREA_ANSWER,
            ] as $filearea
        ) {
            get_file_storage()->move_area_files_to_new_context(
                $oldcontextid,
                $newcontextid,
                'qtype_brickbuild',
                $filearea,
                $questionid
            );
        }
        $this->move_files_in_combined_feedback($questionid, $oldcontextid, $newcontextid);
        $this->move_files_in_hints($questionid, $oldcontextid, $newcontextid);
    }

    #[\Override]
    protected function delete_files($questionid, $contextid) {
        parent::delete_files($questionid, $contextid);
        get_file_storage()->delete_area_files($contextid, 'qtype_brickbuild', self::FILEAREA_IMAGE, $questionid);
        get_file_storage()->delete_area_files($contextid, 'qtype_brickbuild', self::FILEAREA_AUDIO, $questionid);
        get_file_storage()->delete_area_files($contextid, 'qtype_brickbuild', self::FILEAREA_GEOMETRY, $questionid);
        get_file_storage()->delete_area_files($contextid, 'qtype_brickbuild', self::FILEAREA_ANSWER, $questionid);
        $this->delete_files_in_combined_feedback($questionid, $contextid);
        $this->delete_files_in_hints($questionid, $contextid);
    }

    #[\Override]
    public function delete_question($questionid, $contextid) {
        global $DB;
        $DB->delete_records(self::BRICKS_TABLE, ['questionid' => $questionid]);
        $DB->delete_records(self::BRICKS3_TABLE, ['questionid' => $questionid]);
        parent::delete_question($questionid, $contextid);
    }

    #[\Override]
    protected function make_hint($hint) {
        return \qtype_brickbuild\hint::load_from_record($hint);
    }

    /**
     * The options of a hint, from the form (lock and next checkboxes) or from an
     * import (the options as they were stored).
     *
     * @param stdClass $formdata
     * @param int $number the hint number.
     * @param bool $withparts
     * @return string|null "lock", "next", "lock,next", or null for none.
     */
    #[\Override]
    protected function save_hint_options($formdata, $number, $withparts) {
        if (isset($formdata->hintoptions[$number])) {
            $options = \qtype_brickbuild\hint::parse_options($formdata->hintoptions[$number]);
        } else {
            $options = [];
            if (!empty($formdata->hintlockcorrect[$number])) {
                $options[] = \qtype_brickbuild\hint::LOCK;
            }
            if (!empty($formdata->hintshownext[$number])) {
                $options[] = \qtype_brickbuild\hint::NEXT;
            }
        }
        return $options ? implode(',', $options) : null;
    }

    #[\Override]
    protected function is_hint_empty_in_form_data($formdata, $number, $withparts) {
        return parent::is_hint_empty_in_form_data($formdata, $number, $withparts)
            && $this->save_hint_options($formdata, $number, $withparts) === null;
    }

    #[\Override]
    public function save_question_options($formdata) {
        global $DB;

        foreach (['gravity', 'showgrid', 'checkpartial', 'extrahelp'] as $field) {
            if (isset($formdata->$field)) {
                $formdata->$field = empty($formdata->$field) ? 0 : 1;
            }
        }

        // Questions made without the form, for example by a generator, have no confetti.
        $formdata->confetti = clean_param($formdata->confetti ?? '', PARAM_ALPHANUMEXT);
        $formdata->confettitext = core_text::substr(trim($formdata->confettitext ?? ''), 0, 255);
        if (self::confetti_available() && !\local_confetti\api::is_preset($formdata->confetti)) {
            $formdata->confetti = '';
        }

        // The guide shows where to build, so the model must be built there.
        if (!empty($formdata->guide)) {
            $formdata->guide = qtype_brickbuild_question::GUIDE_OUTLINE;
            $formdata->positionmode = qtype_brickbuild_question::POSITION_EXACT;
        }

        $formdata->buildermode = empty($formdata->buildermode) ? self::BUILDER_2D : self::BUILDER_3D;
        $formdata->platewidth = (int) ($formdata->platewidth ?? self::DEFAULT_PLATE_SIZE);
        if (!isset(self::get_plate_width_options()[$formdata->platewidth])) {
            $formdata->platewidth = self::DEFAULT_PLATE_SIZE;
        }
        $formdata->platedepth = (int) ($formdata->platedepth ?? self::DEFAULT_PLATE_SIZE);
        if (!isset(self::get_plate_depth_options()[$formdata->platedepth])) {
            $formdata->platedepth = self::DEFAULT_PLATE_SIZE;
        }
        $formdata->maxheight = (int) ($formdata->maxheight ?? self::DEFAULT_MAX_HEIGHT);
        if (!isset(self::get_max_height_options()[$formdata->maxheight])) {
            $formdata->maxheight = self::DEFAULT_MAX_HEIGHT;
        }
        $formdata->gradingmode = (int) ($formdata->gradingmode ?? qtype_brickbuild_question::GRADING_PARTIAL);
        if (!array_key_exists($formdata->gradingmode, self::get_grading_mode_options())) {
            $formdata->gradingmode = qtype_brickbuild_question::GRADING_PARTIAL;
        }
        $uploaded = ($formdata->imagesource ?? null) == qtype_brickbuild_question::IMAGE_UPLOADED;

        if ($formdata->buildermode == self::BUILDER_3D) {
            $types2 = [];
            $json = trim((string) ($formdata->bricks3json ?? ''));
            $rawtypes = $json !== '' ? self::bricks3_from_json($json)
                : self::bricks3_from_form($formdata->bricks3 ?? []);
            $types3 = [];
            $geometries = [];
            foreach ($rawtypes as $typeno => $raw) {
                [$record, $geometry] = self::resolve_3d_type($raw);
                $types3[$typeno] = $record;
                $geometries[$typeno] = $geometry;
            }
            $model3d = \qtype_brickbuild\model3d::parse($formdata->answermodel ?? '');
            [$clean3] = $model3d->clean(
                $types3,
                (int) $formdata->platewidth,
                (int) $formdata->platedepth,
                (int) $formdata->maxheight,
                !empty($formdata->gravity)
            );
            $formdata->answermodel = $clean3->to_string();
            if (!$uploaded && trim($formdata->imagealt ?? '') === '') {
                $formdata->imagealt = $clean3->count()
                    ? self::describe_model3d($clean3, $types3)
                    : (string) ($formdata->name ?? '');
            }
            $formdata->model3dtypes = $types3;
            $formdata->geometries = $geometries;
            $types = $types2;
            $model = null;
        } else {
            $types = self::bricks_from_form($formdata->bricks ?? []);
            $model = \qtype_brickbuild\model::parse($formdata->answermodel ?? '');
            $formdata->answermodel = $model->to_string();
            if (!$uploaded && trim($formdata->imagealt ?? '') === '') {
                $formdata->imagealt = $model->count() ? self::describe_model($model, $types) : (string) ($formdata->name ?? '');
            }
            $formdata->model3dtypes = [];
            $formdata->geometries = [];
        }

        $types3 = $formdata->model3dtypes;
        $geometries = $formdata->geometries;
        unset($formdata->model3dtypes, $formdata->geometries);
        parent::save_question_options($formdata);

        $options = $DB->get_record('qtype_brickbuild_options', ['questionid' => $formdata->id], '*', MUST_EXIST);
        $options = $this->save_combined_feedback_helper($options, $formdata, $formdata->context, true);
        $DB->update_record('qtype_brickbuild_options', $options);

        $DB->delete_records(self::BRICKS_TABLE, ['questionid' => $formdata->id]);
        if ($formdata->buildermode == self::BUILDER_2D) {
            foreach ($types as $type) {
                $type->questionid = $formdata->id;
                $DB->insert_record(self::BRICKS_TABLE, $type);
            }
            $DB->delete_records(self::BRICKS3_TABLE, ['questionid' => $formdata->id]);
            get_file_storage()->delete_area_files(
                $formdata->context->id,
                'qtype_brickbuild',
                self::FILEAREA_GEOMETRY,
                $formdata->id
            );
            get_file_storage()->delete_area_files(
                $formdata->context->id,
                'qtype_brickbuild',
                self::FILEAREA_ANSWER,
                $formdata->id
            );
        } else {
            $DB->delete_records(self::BRICKS3_TABLE, ['questionid' => $formdata->id]);
            $fs = get_file_storage();
            $fs->delete_area_files($formdata->context->id, 'qtype_brickbuild', self::FILEAREA_GEOMETRY, $formdata->id);
            $fs->delete_area_files($formdata->context->id, 'qtype_brickbuild', self::FILEAREA_ANSWER, $formdata->id);
            $rendertypes = [];
            foreach ($types3 as $typeno => $record) {
                $record->questionid = $formdata->id;
                $DB->insert_record(self::BRICKS3_TABLE, $record);
                $fs->create_file_from_string([
                    'contextid' => $formdata->context->id,
                    'component' => 'qtype_brickbuild',
                    'filearea' => self::FILEAREA_GEOMETRY,
                    'itemid' => $formdata->id,
                    'filepath' => '/',
                    'filename' => "part-{$typeno}.json",
                ], json_encode($geometries[$typeno], JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}');
                $rt = clone $record;
                $rt->geometry = $geometries[$typeno];
                $rendertypes[$typeno] = $rt;
            }
            if (
                ($formdata->imagesource ?? null) != qtype_brickbuild_question::IMAGE_UPLOADED
                    && $clean3->count() && $rendertypes
            ) {
                $png = self::decode_answer_picture_data($formdata->answerpicturedata ?? '');
                if ($png === null) {
                    $png = \qtype_brickbuild\render3d::render_png(
                        $clean3,
                        $rendertypes,
                        [(int) $formdata->platewidth, (int) $formdata->platedepth]
                    );
                }
                if ($png !== null) {
                    $fs->create_file_from_string([
                        'contextid' => $formdata->context->id,
                        'component' => 'qtype_brickbuild',
                        'filearea' => self::FILEAREA_ANSWER,
                        'itemid' => $formdata->id,
                        'filepath' => '/',
                        'filename' => 'answer.png',
                    ], $png);
                }
            }
        }

        $this->save_hints($formdata, true);

        if (isset($formdata->questionaudio)) {
            file_save_draft_area_files(
                $formdata->questionaudio,
                $formdata->context->id,
                'qtype_brickbuild',
                self::FILEAREA_AUDIO,
                $formdata->id,
                self::audio_file_options()
            );
        }

        if (!$uploaded) {
            // A drawn picture needs no file; drop any left from an earlier upload.
            get_file_storage()->delete_area_files($formdata->context->id, 'qtype_brickbuild', self::FILEAREA_IMAGE, $formdata->id);
        } else if (isset($formdata->brickimage)) {
            file_save_draft_area_files(
                $formdata->brickimage,
                $formdata->context->id,
                'qtype_brickbuild',
                self::FILEAREA_IMAGE,
                $formdata->id,
                self::image_file_options()
            );
        }
    }

    #[\Override]
    public function get_question_options($question) {
        global $DB;
        // All the fields, including the combined feedback.
        $question->options = $DB->get_record('qtype_brickbuild_options', ['questionid' => $question->id], '*', MUST_EXIST);
        $question->options->bricks = [];
        foreach ($DB->get_records(self::BRICKS_TABLE, ['questionid' => $question->id], 'typeno') as $brick) {
            $question->options->bricks[(int) $brick->typeno] = $brick;
        }
        $question->options->bricks3 = [];
        foreach ($DB->get_records(self::BRICKS3_TABLE, ['questionid' => $question->id], 'typeno') as $brick) {
            $question->options->bricks3[(int) $brick->typeno] = $brick;
        }
        return parent::get_question_options($question);
    }

    #[\Override]
    protected function initialise_question_instance(question_definition $question, $questiondata) {
        parent::initialise_question_instance($question, $questiondata);
        $question->gravity = (bool) $question->gravity;
        $question->showgrid = (bool) $question->showgrid;
        $question->checkpartial = (bool) $question->checkpartial;
        $question->extrahelp = (bool) $question->extrahelp;
        $question->guide = (int) $question->guide;
        $question->buildermode = (int) ($question->buildermode ?? self::BUILDER_2D);
        $question->platewidth = (int) ($question->platewidth ?? self::DEFAULT_PLATE_SIZE);
        $question->platedepth = (int) ($question->platedepth ?? self::DEFAULT_PLATE_SIZE);
        $question->maxheight = (int) ($question->maxheight ?? self::DEFAULT_MAX_HEIGHT);
        $question->gradingmode = (int) ($question->gradingmode ?? qtype_brickbuild_question::GRADING_PARTIAL);
        $question->bricks = self::normalise_bricks($questiondata->options->bricks ?? []);
        $question->bricks3 = self::normalise_bricks3($questiondata->options->bricks3 ?? []);
        $this->initialise_combined_feedback($question, $questiondata, true);
    }

    /**
     * Brick types with whole numbers where they should be, keyed by typeno.
     *
     * @param \stdClass[] $bricks records from the bricks table.
     * @return \stdClass[] typeno => brick type.
     */
    public static function normalise_bricks(array $bricks): array {
        $types = [];
        foreach ($bricks as $brick) {
            $types[(int) $brick->typeno] = (object) [
                'typeno' => (int) $brick->typeno,
                'shape' => (string) $brick->shape,
                'width' => (int) $brick->width,
                'height' => (int) $brick->height,
                'colour' => (string) $brick->colour,
                'quantity' => (int) $brick->quantity,
            ];
        }
        ksort($types);
        return $types;
    }

    #[\Override]
    public function get_random_guess_score($questiondata) {
        return 0;
    }

    /**
     * For response analysis, each brick of the answer is a part that is either
     * placed or not.
     *
     * @param stdClass $questiondata
     * @return array answer brick index => [class => question_possible_response].
     */
    #[\Override]
    public function get_possible_responses($questiondata) {
        if ((int) ($questiondata->options->gradingmode ?? 0) == qtype_brickbuild_question::GRADING_FREE) {
            return [];
        }
        if ((int) ($questiondata->options->buildermode ?? 0) == self::BUILDER_3D) {
            $types = self::normalise_bricks3($questiondata->options->bricks3 ?? []);
            [$answer] = \qtype_brickbuild\model3d::parse($questiondata->options->answermodel ?? '')->clean(
                $types,
                (int) ($questiondata->options->platewidth ?? self::DEFAULT_PLATE_SIZE),
                (int) ($questiondata->options->platedepth ?? self::DEFAULT_PLATE_SIZE),
                (int) ($questiondata->options->maxheight ?? self::DEFAULT_MAX_HEIGHT),
                (bool) $questiondata->options->gravity
            );
        } else {
            $types = self::normalise_bricks($questiondata->options->bricks ?? []);
            [$answer] = \qtype_brickbuild\model::parse($questiondata->options->answermodel)->clean(
                $types,
                (int) $questiondata->options->canvaswidth,
                (int) $questiondata->options->canvasheight,
                (bool) $questiondata->options->gravity
            );
        }
        $responses = [];
        foreach ($answer->get_bricks() as $i => $brick) {
            $responses[$i] = [
                1 => new question_possible_response(get_string('brickplaced', 'qtype_brickbuild'), 1),
                0 => new question_possible_response(get_string('bricknotplaced', 'qtype_brickbuild'), 0),
                null => question_possible_response::no_response(),
            ];
        }
        return $responses;
    }

    /**
     * Import a brickbuild question from Moodle XML.
     *
     * Returns the same data as the edit form, with the picture in a draft
     * area, so save_question_options() saves it.
     *
     * @param array $data the question XML, as parsed by xmlize().
     * @param stdClass $question not used.
     * @param qformat_xml $format the importer.
     * @param mixed $extra not used.
     * @return stdClass|false the question data, or false if this is not a brickbuild question.
     */
    public function import_from_xml($data, $question, qformat_xml $format, $extra = null) {
        if (!isset($data['@']['type']) || $data['@']['type'] != $this->name()) {
            return false;
        }
        $question = $format->import_headers($data);
        $question->qtype = $this->name();

        $defaults = [
            'buildermode' => self::BUILDER_2D,
            'platewidth' => self::DEFAULT_PLATE_SIZE,
            'platedepth' => self::DEFAULT_PLATE_SIZE,
            'maxheight' => self::DEFAULT_MAX_HEIGHT,
            'canvaswidth' => self::DEFAULT_CANVAS_WIDTH,
            'canvasheight' => self::DEFAULT_CANVAS_HEIGHT,
            'gravity' => 1,
            'positionmode' => qtype_brickbuild_question::POSITION_ANYWHERE,
            'showgrid' => 0,
            'gradingmode' => qtype_brickbuild_question::GRADING_PARTIAL,
            'checkpartial' => 0,
            'imagesource' => qtype_brickbuild_question::IMAGE_DRAWN,
            'answermodel' => '',
            'extrahelp' => 0,
            'guide' => qtype_brickbuild_question::GUIDE_NONE,
        ];
        foreach ($defaults as $field => $default) {
            $question->$field = $format->getpath($data, ['#', $field, 0, '#'], $default);
        }
        $question->imagealt = $format->getpath($data, ['#', 'imagealt', 0, '#', 'text', 0, '#'], '', true);
        // Files from before confetti could be chosen threw it like the realistic preset.
        $question->confetti = $format->getpath($data, ['#', 'confetti', 0, '#'], self::CONFETTI_DEFAULT);
        $question->confettitext = $format->getpath($data, ['#', 'confettitext', 0, '#'], '', true);

        $question->bricks = [];
        foreach ($format->getpath($data, ['#', 'brick'], []) as $brickxml) {
            $typeno = (int) $format->getpath($brickxml, ['#', 'typeno', 0, '#'], count($question->bricks));
            foreach (self::BRICK_FIELDS as $field) {
                $question->bricks[$typeno][$field] = $format->getpath($brickxml, ['#', $field, 0, '#'], '');
            }
        }
        $question->bricks3 = [];
        foreach ($format->getpath($data, ['#', 'brick3'], []) as $brickxml) {
            $typeno = (int) $format->getpath($brickxml, ['#', 'typeno', 0, '#'], count($question->bricks3));
            foreach (self::BRICK3_FIELDS as $field) {
                $question->bricks3[$typeno][$field] = $format->getpath($brickxml, ['#', $field, 0, '#'], '');
            }
        }

        $filexml = $format->getpath($data, ['#', 'brickimage', 0, '#', 'file'], []);
        if ($filexml) {
            $question->brickimage = $format->import_files_as_draft($filexml);
        }
        $audioxml = $format->getpath($data, ['#', 'questionaudio', 0, '#', 'file'], []);
        if ($audioxml) {
            $question->questionaudio = $format->import_files_as_draft($audioxml);
        }
        $format->import_combined_feedback($question, $data, true);
        $format->import_hints($question, $data, true, true, $format->get_format($question->questiontextformat));

        return $question;
    }

    /**
     * Export a brickbuild question to Moodle XML, including its brick types and picture.
     *
     * @param stdClass $question the question data.
     * @param qformat_xml $format the exporter.
     * @param mixed $extra not used.
     * @return string the XML for the question type specific part.
     */
    public function export_to_xml($question, qformat_xml $format, $extra = null) {
        $options = $question->options;
        $output = '';
        $fields = ['buildermode', 'platewidth', 'platedepth', 'maxheight',
            'canvaswidth', 'canvasheight', 'gravity', 'positionmode', 'showgrid', 'gradingmode', 'checkpartial',
            'imagesource', 'answermodel', 'extrahelp', 'guide', 'confetti', 'confettitext'];
        foreach ($fields as $field) {
            $output .= "    <{$field}>" . s($options->$field ?? '') . "</{$field}>\n";
        }
        $output .= "    <imagealt>\n" . $format->writetext($options->imagealt ?? '', 3) . "    </imagealt>\n";

        foreach ($options->bricks ?? [] as $brick) {
            $output .= "    <brick>\n      <typeno>" . (int) $brick->typeno . "</typeno>\n";
            foreach (self::BRICK_FIELDS as $field) {
                $output .= "      <{$field}>" . s($brick->$field) . "</{$field}>\n";
            }
            $output .= "    </brick>\n";
        }
        foreach ($options->bricks3 ?? [] as $brick) {
            $output .= "    <brick3>\n      <typeno>" . (int) $brick->typeno . "</typeno>\n";
            foreach (self::BRICK3_FIELDS as $field) {
                $output .= "      <{$field}>" . s($brick->$field ?? '') . "</{$field}>\n";
            }
            $output .= "    </brick3>\n";
        }

        $files = get_file_storage()->get_area_files($question->contextid, 'qtype_brickbuild', self::FILEAREA_IMAGE, $question->id);
        if ($image = $format->write_files($files)) {
            $output .= "    <brickimage>\n      {$image}    </brickimage>\n";
        }
        $files = get_file_storage()->get_area_files($question->contextid, 'qtype_brickbuild', self::FILEAREA_AUDIO, $question->id);
        if ($audio = $format->write_files($files)) {
            $output .= "    <questionaudio>\n      {$audio}    </questionaudio>\n";
        }
        $output .= $format->write_combined_feedback($options, $question->id, $question->contextid);
        return $output;
    }
}
