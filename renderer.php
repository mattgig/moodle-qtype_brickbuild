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
 * Brickbuild question renderer class.
 *
 * @package    qtype_brickbuild
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use qtype_brickbuild\bricks;
use qtype_brickbuild\ldrawcolours;
use qtype_brickbuild\model;
use qtype_brickbuild\model3d;
use qtype_brickbuild\render3d;

/**
 * Generates the output for brickbuild questions.
 *
 * Models are drawn on the server as SVG: one symbol for each brick type, and
 * a <use> of it for each brick. The same drawing is used for the picture when
 * it is drawn from the answer, for the student's model, and for the answer in
 * review. The tray beside the canvas has a button for each brick type.
 *
 * @package    qtype_brickbuild
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_brickbuild_renderer extends qtype_with_combined_feedback_renderer {
    /** Height of the baseplate under the canvas, in SVG units. */
    const BASEPLATE_HEIGHT = 14;

    /** Most stages drawn for a step-by-step model. */
    const MAX_STAGES = 20;

    /** Radius of the correct / incorrect marks in review. */
    const MARK_RADIUS = 11;

    /** Seconds after marking during which the model counts as just marked, so confetti is thrown. */
    const JUST_MARKED_WINDOW = 30;

    /** Most dots shown, with extra help, for the bricks left in the tray; beyond that only the number. */
    const MAX_DOTS = 10;

    /** @var array decoded 3D part geometry, by question id and typeno. */
    protected $geometry3d = [];

    #[\Override]
    public function formulation_and_controls(question_attempt $qa, question_display_options $options) {
        /** @var qtype_brickbuild_question $question */
        $question = $qa->get_question();
        if ($question->is_3d()) {
            return $this->formulation_and_controls3d($qa, $options);
        }
        $response = $qa->get_last_qt_data();
        $model = $question->get_model($response);
        $idprefix = $qa->get_outer_question_div_unique_id() . '-bb';
        $showcorrectness = $options->readonly && $options->correctness && !$question->is_free();

        $marks = $showcorrectness ? $question->get_model($response)->match_with_offset(
            $question->get_answer(),
            $question->positionmode == qtype_brickbuild_question::POSITION_ANYWHERE,
            (bool) $question->gravity
        ) : null;

        // Faint bricks drawn on the canvas: the guide, and the next brick when a hint shows it.
        $outlines = [];
        if ($question->guide == qtype_brickbuild_question::GUIDE_OUTLINE && !$showcorrectness) {
            foreach ($question->get_answer()->get_bricks() as $brick) {
                $outlines[] = [$brick, 'brickbuild-guide'];
            }
        }
        $locked = [];
        $hint = ($options->readonly || $question->is_free()) ? null : $this->get_try_hint($qa);
        if ($hint) {
            [$right, $next] = $this->get_hint_bricks($qa);
            if ($hint->shownext && $next) {
                $outlines[] = [$next, 'brickbuild-next'];
            }
            if ($hint->lockcorrect) {
                $locked = $right;
            }
        }
        $canvaslabel = $model->count()
            ? get_string('canvaslabel', 'qtype_brickbuild', $question->summarise_response($response))
            : get_string('canvasempty', 'qtype_brickbuild');
        $canvas = $this->get_model_context(
            $question,
            $model,
            $idprefix . '-canvas',
            $canvaslabel,
            (bool) $question->showgrid,
            $marks,
            $outlines
        );
        if (!$options->readonly) {
            // The canvas the builder works on.
            $canvas['region'] = 'canvas';
        }

        $picture = $this->get_picture($qa);
        $drawnpicture = null;
        if (!$picture && !$question->is_free()) {
            $drawnpicture = $this->get_model_context(
                $question,
                $question->get_answer(),
                $idprefix . '-picture',
                $this->get_imagealt($question),
                false
            );
        }

        $context = [
            'id' => $idprefix,
            'questiontext' => $question->format_questiontext($qa),
            'readonly' => $options->readonly,
            'pictureurl' => $picture ? $picture->out(false) : '',
            'imagealt' => $this->get_imagealt($question),
            'drawnpicture' => $drawnpicture,
            'canvas' => $canvas,
            'tray' => $options->readonly ? [] : $this->get_tray($question, $model, $idprefix . '-canvas'),
            'fieldname' => $qa->get_qt_field_name(qtype_brickbuild_question::FIELD),
            'value' => $model->to_string(),
            'config' => json_encode($this->get_config($question, $idprefix . '-canvas') + ['locked' => $locked]),
            'audiourl' => $this->get_audio_url($qa),
            'summary' => $showcorrectness ? ($question->summarise_response($response) ?? '') : '',
            'extrahelp' => (bool) $question->extrahelp,
            'canvaswidth' => (int) $question->canvaswidth,
        ];
        $output = $this->render_from_template('qtype_brickbuild/question', $context);
        if (!$options->readonly) {
            $this->page->requires->js_call_amd('qtype_brickbuild/builder', 'init', [$idprefix]);
        }

        if ($this->get_audio_url($qa)) {
            $this->page->requires->js_call_amd('qtype_brickbuild/audio', 'init', [$idprefix]);
        }
        if (
            $showcorrectness && $qa->get_state() == question_state::$gradedright
                && $qa->get_last_step()->get_timecreated() >= time() - self::JUST_MARKED_WINDOW
        ) {
            $this->throw_confetti($question);
            if ($question->extrahelp) {
                $this->page->requires->js_call_amd('qtype_brickbuild/sound', 'play', ['right']);
            }
        }

        if ($qa->get_state() == question_state::$invalid) {
            $output .= html_writer::div($question->get_validation_error($response)
                . $this->brick_counter($model->count(), $question->get_answer()->count()), 'validationerror');
        }
        return $output;
    }

    /**
     * Rendered output for a 3D brickbuild question.
     *
     * @param question_attempt $qa
     * @param question_display_options $options
     * @return string HTML
     */
    protected function formulation_and_controls3d(question_attempt $qa, question_display_options $options): string {
        /** @var qtype_brickbuild_question $question */
        $question = $qa->get_question();
        $response = $qa->get_last_qt_data();
        $model = $question->get_model3d($response);
        $idprefix = $qa->get_outer_question_div_unique_id() . '-bb3';
        $showcorrectness = $options->readonly && $options->correctness && !$question->is_free();
        $types = $this->get_types3d($question);

        $matches = null;
        if ($showcorrectness) {
            [$matches] = $model->match_with_offset(
                $question->get_answer3d(),
                $question->positionmode == qtype_brickbuild_question::POSITION_ANYWHERE,
                (bool) $question->gravity,
                $question->bricks3
            );
        }
        $picture = $this->get_picture($qa);
        $pictureurl = $picture ? $picture->out(false) : '';
        if (!$picture && !$question->is_free()) {
            $answer = $question->get_answer3d();
            if ($answer->count() && $types) {
                $pictureurl = $this->get_answer_picture($question, $qa, $types, $answer);
            }
        }
        $canvaslabel = $model->count()
            ? get_string('canvaslabel', 'qtype_brickbuild', $question->summarise_response($response))
            : get_string('canvasempty', 'qtype_brickbuild');
        $review = '';
        $reviewviewer = false;
        $reviewid = '';
        $reviewconfig = '';
        if ($options->readonly) {
            $review = render3d::render(
                $model,
                $types,
                [(int) $question->platewidth, (int) $question->platedepth],
                $matches,
                $canvaslabel
            );
            if ($types) {
                $reviewviewer = true;
                $reviewid = $idprefix . '-review';
                $rconfig = $this->get_config3d($question, $qa, [], null);
                $rconfig['readonly'] = true;
                $rconfig['model'] = $model->to_string();
                $rconfig['guide'] = [];
                $rconfig['locked'] = [];
                $rconfig['hint'] = null;
                $rconfig['showgrid'] = false;
                $rconfig['marks'] = null;
                if ($showcorrectness && $matches !== null) {
                    $markslist = [];
                    for ($i = 0; $i < $model->count(); $i++) {
                        $markslist[] = isset($matches[$i]);
                    }
                    $rconfig['marks'] = $markslist;
                }
                $reviewconfig = json_encode($rconfig, JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}';
            }
        }
        $locked = [];
        $hint = null;
        if (!$options->readonly) {
            $tryhint = $this->get_try_hint($qa);
            if ($tryhint) {
                [$right, $next] = $this->get_hint_bricks3($qa);
                if ($tryhint->shownext && $next) {
                    $hint = $next;
                }
                if ($tryhint->lockcorrect) {
                    $locked = $right;
                }
            }
        }
        $config = $this->get_config3d($question, $qa, $locked, $hint);
        $steps = '';
        if (!$options->readonly && $types) {
            $steps = $this->render_steps3d($question, $qa, $types, $idprefix . '-steps');
        }
        $context = [
            'id' => $idprefix,
            'questiontext' => $question->format_questiontext($qa),
            'readonly' => $options->readonly,
            'freebuild' => $question->is_free(),
            'pictureurl' => $pictureurl,
            'imagealt' => $this->get_imagealt($question),
            'review' => $review,
            'reviewviewer' => $reviewviewer,
            'reviewid' => $reviewid,
            'reviewconfig' => $reviewconfig,
            'fieldname' => $qa->get_qt_field_name($question->field_name()),
            'value' => $model->to_string(),
            'config' => json_encode($config, JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}',
            'audiourl' => $this->get_audio_url($qa),
            'summary' => $showcorrectness ? ($question->summarise_response($response) ?? '') : '',
            'extrahelp' => (bool) $question->extrahelp,
            'tray' => $this->get_tray3d($question, $model),
            'label' => $canvaslabel,
            'canvascaption' => get_string('canvascaption', 'qtype_brickbuild'),
            'picturecaption' => get_string('picturecaption', 'qtype_brickbuild'),
            'steps' => $steps,
        ];
        $output = $this->render_from_template('qtype_brickbuild/question3d', $context);
        if (!$options->readonly && $types) {
            $this->page->requires->js_call_amd('qtype_brickbuild/builder3d', 'init', [$idprefix]);
        }
        if ($reviewviewer) {
            $this->page->requires->js_call_amd('qtype_brickbuild/builder3d', 'initViewer', [$reviewid]);
        }
        if ($this->get_audio_url($qa)) {
            $this->page->requires->js_call_amd('qtype_brickbuild/audio', 'init', [$idprefix]);
        }
        if (
            $showcorrectness && $qa->get_state() == question_state::$gradedright
                && $qa->get_last_step()->get_timecreated() >= time() - self::JUST_MARKED_WINDOW
        ) {
            $this->throw_confetti($question);
            if ($question->extrahelp) {
                $this->page->requires->js_call_amd('qtype_brickbuild/sound', 'play', ['right']);
            }
        }
        if ($qa->get_state() == question_state::$invalid) {
            $total = $question->is_free() ? 0 : $question->get_answer3d()->count();
            $output .= html_writer::div($question->get_validation_error($response)
                . $this->brick_counter($model->count(), $total), 'validationerror');
        }
        return $output;
    }

    /**
     * 3D brick types with their geometry attached.
     *
     * @param qtype_brickbuild_question $question
     * @return \stdClass[] typeno => type.
     */
    protected function get_types3d(qtype_brickbuild_question $question): array {
        $types = [];
        foreach ($question->bricks3 as $typeno => $type) {
            $copy = clone $type;
            $copy->geometry = $this->get_geometry3d($question, $typeno);
            $copy->colourhex = ldrawcolours::get($type->colour)['hex'];
            $types[$typeno] = $copy;
        }
        return $types;
    }

    /**
     * Geometry JSON for one 3D brick type, from the question files.
     *
     * @param qtype_brickbuild_question $question
     * @param int $typeno
     * @return array|null
     */
    protected function get_geometry3d(qtype_brickbuild_question $question, int $typeno): ?array {
        $key = $question->id . ':' . $typeno;
        if (array_key_exists($key, $this->geometry3d)) {
            return $this->geometry3d[$key];
        }
        $files = get_file_storage()->get_area_files(
            $question->contextid,
            'qtype_brickbuild',
            qtype_brickbuild::FILEAREA_GEOMETRY,
            $question->id,
            'id',
            false
        );
        $geometry = null;
        foreach ($files as $file) {
            if ($file->get_filename() === "part-{$typeno}.json") {
                $geometry = json_decode($file->get_content(), true);
                break;
            }
        }
        $this->geometry3d[$key] = $geometry;
        return $geometry;
    }

    /**
     * URL of a question's stored 3D part geometry.
     *
     * @param qtype_brickbuild_question $question
     * @param question_attempt $qa
     * @param int $typeno
     * @return string
     */
    protected function get_geometry_url(qtype_brickbuild_question $question, question_attempt $qa, int $typeno): string {
        return moodle_url::make_pluginfile_url(
            $question->contextid,
            'qtype_brickbuild',
            qtype_brickbuild::FILEAREA_GEOMETRY,
            $qa->get_usage_id() . '/' . $qa->get_slot() . '/' . $question->id,
            '/',
            "part-{$typeno}.json"
        )->out(false);
    }

    /**
     * Configuration for the 3D builder JavaScript.
     *
     * @param qtype_brickbuild_question $question
     * @param question_attempt $qa
     * @param string[] $locked locked brick strings.
     * @param array|null $hint next hint brick.
     * @return array
     */
    protected function get_config3d(
        qtype_brickbuild_question $question,
        question_attempt $qa,
        array $locked,
        ?array $hint
    ): array {
        $configtypes = [];
        foreach ($question->bricks3 as $typeno => $type) {
            $colour = ldrawcolours::get($type->colour);
            $configtypes[] = [
                'typeno' => (int) $typeno,
                'partnumber' => $type->partnumber,
                'name' => $type->name,
                'label' => $colour['name'] . ' ' . $type->name,
                'colour' => $type->colour,
                'colorhex' => $colour['hex'],
                'quantity' => (int) $type->quantity,
                'width' => (int) $type->width,
                'depth' => (int) $type->depth,
                'height' => (int) $type->height,
                'period' => (int) $type->period,
                'connectors' => \qtype_brickbuild\connectors::ports_for_type($type),
                'geometryurl' => $this->get_geometry_url($question, $qa, (int) $typeno),
            ];
        }
        $guide = [];
        if (
            $question->guide == qtype_brickbuild_question::GUIDE_OUTLINE
                && !$question->is_free()
        ) {
            $guide = $question->get_answer3d()->get_bricks();
        }
        return [
            'platewidth' => (int) $question->platewidth,
            'platedepth' => (int) $question->platedepth,
            'maxheight' => (int) $question->maxheight,
            'gravity' => (bool) $question->gravity,
            'showgrid' => (bool) $question->showgrid,
            'positionmode' => (int) $question->positionmode,
            'gradingmode' => (int) $question->gradingmode,
            'freebuild' => $question->is_free(),
            'extrahelp' => (bool) $question->extrahelp,
            'types' => $configtypes,
            'locked' => $locked,
            'hint' => $hint,
            'guide' => $guide,
        ];
    }

    /**
     * Tray data for the no-JS fallback of a 3D question.
     *
     * @param qtype_brickbuild_question $question
     * @param model3d $model
     * @return array
     */
    protected function get_tray3d(qtype_brickbuild_question $question, model3d $model): array {
        $used = $model->count_by_type();
        $tray = [];
        foreach ($question->bricks3 as $typeno => $type) {
            $colour = ldrawcolours::get($type->colour);
            $label = $colour['name'] . ' ' . $type->name;
            if ((int) $type->quantity === 0) {
                $leftlabel = get_string('unlimited', 'qtype_brickbuild');
            } else {
                $leftlabel = (string) max(0, (int) $type->quantity - ($used[$typeno] ?? 0));
            }
            $tray[] = [
                'typeno' => (int) $typeno,
                'label' => $label,
                'leftlabel' => $leftlabel,
            ];
        }
        return $tray;
    }

    /**
     * Matched bricks and next missing brick for 3D hints.
     *
     * @param question_attempt $qa
     * @return array [right bricks as model strings, next brick or null]
     */
    protected function get_hint_bricks3(question_attempt $qa): array {
        /** @var qtype_brickbuild_question $question */
        $question = $qa->get_question();
        $value = null;
        $checked = false;
        for ($i = $qa->get_num_steps() - 1; $i >= 0; $i--) {
            $step = $qa->get_step($i);
            $checked = $checked || $step->has_behaviour_var('submit');
            if ($checked && $step->has_qt_var(qtype_brickbuild_question::FIELD_3D)) {
                $value = $step->get_qt_var(qtype_brickbuild_question::FIELD_3D);
                break;
            }
        }
        $model = $question->get_model3d([qtype_brickbuild_question::FIELD_3D => (string) $value]);
        [$matches, $dx, $dy, $dz] = $model->match_with_offset(
            $question->get_answer3d(),
            $question->positionmode == qtype_brickbuild_question::POSITION_ANYWHERE,
            (bool) $question->gravity,
            $question->bricks3
        );
        $right = [];
        $bricks = $model->get_bricks();
        foreach (array_keys($matches) as $i) {
            $brick = $bricks[$i];
            $text = "{$brick['type']}:{$brick['x']},{$brick['y']},{$brick['z']},{$brick['o']}";
            $a = (int) ($brick['a'] ?? 0);
            if ($brick['dx'] || $brick['dy'] || $brick['dz'] || $a) {
                $text .= ",{$brick['dx']},{$brick['dy']},{$brick['dz']},0";
                if ($a) {
                    $text .= ",{$a}";
                }
            }
            $right[] = $text;
        }
        $next = null;
        $found = array_flip($matches);
        foreach ($question->get_answer3d()->get_bricks() as $i => $brick) {
            if (!isset($found[$i])) {
                $next = [
                    'type' => $brick['type'],
                    'x' => $brick['x'] - $dx,
                    'y' => $brick['y'] - $dy,
                    'z' => $brick['z'] - $dz,
                    'o' => $brick['o'],
                    'dx' => $brick['dx'],
                    'dy' => $brick['dy'],
                    'dz' => $brick['dz'],
                    'a' => $brick['a'] ?? 0,
                ];
                break;
            }
        }
        return [$right, $next];
    }

    /**
     * A row of brick outlines, one for each brick of the answer, filled for each brick
     * placed: "2 of 3" for children who cannot read the words beside it.
     *
     * @param int $placed
     * @param int $total
     * @return string HTML, empty when there is nothing to count.
     */
    protected function brick_counter(int $placed, int $total): string {
        if (!$total || $total > 30) {
            return '';
        }
        $bricks = '';
        for ($i = 0; $i < $total; $i++) {
            $bricks .= html_writer::span('', 'brickbuild-counter-brick' . ($i < $placed ? ' brickbuild-counter-filled' : ''));
        }
        return html_writer::div($bricks, 'brickbuild-counter', ['aria-hidden' => 'true']);
    }

    /**
     * The hint that applies to the try the student is on now, after Try again.
     *
     * The interactive behaviour shows a hint while it waits for Try again; its
     * picture options (lock the right bricks, show the next brick) then help
     * with the next try.
     *
     * @param question_attempt $qa
     * @return \qtype_brickbuild\hint|null
     */
    protected function get_try_hint(question_attempt $qa): ?\qtype_brickbuild\hint {
        $behaviour = $qa->get_behaviour();
        if (
            !($behaviour instanceof qbehaviour_interactive) || $behaviour->is_try_again_state()
                || !$qa->get_state()->is_active()
        ) {
            return null;
        }
        $triesleft = $qa->get_last_behaviour_var('_triesleft');
        $question = $qa->get_question();
        $used = count($question->hints) + 1 - (int) $triesleft;
        if ($triesleft === null || $used < 1) {
            return null;
        }
        $hint = $question->get_hint($used - 1, $qa);
        return $hint instanceof \qtype_brickbuild\hint ? $hint : null;
    }

    /**
     * What the last Check found: the bricks that were right, and the next brick
     * of the answer that was missing (the lowest), where it goes.
     *
     * @param question_attempt $qa
     * @return array [list of "type:col,row" for the right bricks, the next brick or null].
     */
    protected function get_hint_bricks(question_attempt $qa): array {
        /** @var qtype_brickbuild_question $question */
        $question = $qa->get_question();
        // The model as it was when Check was last pressed.
        $value = null;
        $checked = false;
        for ($i = $qa->get_num_steps() - 1; $i >= 0; $i--) {
            $step = $qa->get_step($i);
            $checked = $checked || $step->has_behaviour_var('submit');
            if ($checked && $step->has_qt_var(qtype_brickbuild_question::FIELD)) {
                $value = $step->get_qt_var(qtype_brickbuild_question::FIELD);
                break;
            }
        }
        $model = $question->get_model([qtype_brickbuild_question::FIELD => (string) $value]);
        [$matches, $dcol, $drow] = $model->match_with_offset(
            $question->get_answer(),
            $question->positionmode == qtype_brickbuild_question::POSITION_ANYWHERE,
            (bool) $question->gravity
        );
        $right = [];
        foreach (array_keys($matches) as $i) {
            $brick = $model->get_bricks()[$i];
            $right[] = "{$brick['type']}:{$brick['col']},{$brick['row']}";
        }
        $next = null;
        $found = array_flip($matches);
        foreach ($question->get_answer()->get_bricks() as $i => $brick) {
            if (!isset($found[$i])) {
                $next = ['type' => $brick['type'], 'col' => $brick['col'] - $dcol, 'row' => $brick['row'] - $drow];
                break;
            }
        }
        return [$right, $next];
    }

    /**
     * Throw the question's confetti for a model that was just marked right,
     * if it has some and local_confetti, which throws it, is installed.
     *
     * @param qtype_brickbuild_question $question
     */
    protected function throw_confetti(qtype_brickbuild_question $question): void {
        if (($question->confetti ?? '') === '' || !qtype_brickbuild::confetti_available()) {
            return;
        }
        \local_confetti\api::throw_confetti($question->confetti, $question->confettitext ?? '', $this->page);
    }

    /**
     * The description of the picture, filtered, so it can hold multilang text.
     *
     * Not escaped: the templates escape it.
     *
     * @param qtype_brickbuild_question $question
     * @return string
     */
    protected function get_imagealt(qtype_brickbuild_question $question): string {
        $context = $question->contextid ? context::instance_by_id($question->contextid, IGNORE_MISSING) : null;
        return format_string($question->imagealt ?? '', true, [
            'context' => $context ?: context_system::instance(),
            'escape' => false,
        ]);
    }

    /**
     * The URL of the question audio, if the question has any.
     *
     * @param question_attempt $qa
     * @return string the URL, or empty.
     */
    protected function get_audio_url(question_attempt $qa): string {
        $question = $qa->get_question();
        $files = get_file_storage()->get_area_files(
            $question->contextid,
            'qtype_brickbuild',
            qtype_brickbuild::FILEAREA_AUDIO,
            $question->id,
            'id',
            false
        );
        $file = reset($files);
        if (!$file) {
            return '';
        }
        return moodle_url::make_pluginfile_url(
            $question->contextid,
            'qtype_brickbuild',
            qtype_brickbuild::FILEAREA_AUDIO,
            $qa->get_usage_id() . '/' . $qa->get_slot() . '/' . $question->id,
            $file->get_filepath(),
            $file->get_filename()
        )->out(false);
    }

    /**
     * The template context for drawing a model.
     *
     * @param qtype_brickbuild_question $question
     * @param model $model
     * @param string $id the id of the SVG, also the prefix of its symbol ids.
     * @param string $label what the drawing shows, for screen readers.
     * @param bool $showgrid whether to draw grid lines.
     * @param array|null $marks [matches, columns moved, rows moved] from model::match_with_offset()
     *      to mark each brick correct or not and outline missing bricks, or null for no marks.
     * @param array $outlines [brick, class] for faint bricks drawn under the model: the guide, and
     *      the next brick when a hint shows it. Bricks that would be off the canvas are left out.
     * @return array for the qtype_brickbuild/model template.
     */
    public function get_model_context(
        qtype_brickbuild_question $question,
        model $model,
        string $id,
        string $label,
        bool $showgrid,
        ?array $marks = null,
        array $outlines = []
    ): array {
        $cw = bricks::CELL_WIDTH;
        $ch = bricks::CELL_HEIGHT;
        $width = $question->canvaswidth * $cw;
        $height = $question->canvasheight * $ch;
        $top = bricks::STUD_HEIGHT;
        $n = [bricks::class, 'format_number'];

        $symbols = [];
        foreach ($question->bricks as $typeno => $type) {
            $symbols[] = bricks::get_symbol($type, "{$id}-type{$typeno}");
        }

        $bricks = [];
        foreach ($model->get_bricks() as $i => $brick) {
            $type = $question->bricks[$brick['type']];
            $x = $brick['col'] * $cw;
            $y = $top + ($question->canvasheight - $brick['row'] - $type->height) * $ch;
            $item = [
                'index' => $i,
                'typeno' => $brick['type'],
                'col' => $brick['col'],
                'row' => $brick['row'],
                'x' => $n($x),
                'y' => $n($y),
                'symbol' => "{$id}-type{$brick['type']}",
                'label' => get_string('brickat', 'qtype_brickbuild', (object) [
                    'brick' => bricks::get_label($type),
                    'col' => $brick['col'] + 1,
                    'row' => $brick['row'] + 1,
                ]),
            ];
            if ($marks !== null) {
                $correct = isset($marks[0][$i]);
                $item['mark'] = [
                    'correct' => $correct,
                    'incorrect' => !$correct,
                    'cx' => $n($type->width * $cw / 2),
                    'cy' => $n($type->height * $ch / 2),
                    'r' => self::MARK_RADIUS,
                ];
            }
            $bricks[] = $item;
        }

        $missing = [];
        if ($marks !== null) {
            [$matches, $dcol, $drow] = $marks;
            $found = array_flip($matches);
            foreach ($question->get_answer()->get_bricks() as $i => $brick) {
                $type = $question->bricks[$brick['type']];
                $col = $brick['col'] - $dcol;
                $row = $brick['row'] - $drow;
                if (
                    isset($found[$i]) || $col < 0 || $row < 0 || $col + $type->width > $question->canvaswidth
                        || $row + $type->height > $question->canvasheight
                ) {
                    continue;
                }
                $missing[] = [
                    'x' => $n($col * $cw + 2),
                    'y' => $n($top + ($question->canvasheight - $row - $type->height) * $ch + 2),
                    'width' => $n($type->width * $cw - 4),
                    'height' => $n($type->height * $ch - 4),
                ];
            }
        }

        $faint = [];
        foreach ($outlines as [$brick, $class]) {
            $type = $question->bricks[$brick['type']] ?? null;
            if (
                !$type || $brick['col'] < 0 || $brick['row'] < 0 || $brick['col'] + $type->width > $question->canvaswidth
                    || $brick['row'] + $type->height > $question->canvasheight
            ) {
                continue;
            }
            $faint[] = [
                'class' => $class,
                'symbol' => "{$id}-type{$brick['type']}",
                'x' => $n($brick['col'] * $cw),
                'y' => $n($top + ($question->canvasheight - $brick['row'] - $type->height) * $ch),
                'width' => $n($type->width * $cw),
                'height' => $n($type->height * $ch),
            ];
        }

        $grid = '';
        if ($showgrid) {
            for ($c = 1; $c < $question->canvaswidth; $c++) {
                $grid .= 'M' . ($c * $cw) . ",{$top}V" . ($top + $height);
            }
            for ($r = 1; $r < $question->canvasheight; $r++) {
                $grid .= "M0," . ($top + $r * $ch) . "H{$width}";
            }
        }

        $baseplatestuds = '';
        for ($c = 0; $c < $question->canvaswidth; $c++) {
            $baseplatestuds .= bricks::stud_path($c * $cw, $top + $height);
        }

        $totalheight = $top + $height + self::BASEPLATE_HEIGHT;
        return [
            'id' => $id,
            'label' => $label,
            'viewbox' => "0 0 {$width} {$totalheight}",
            'aspectratio' => "{$width} / {$totalheight}",
            'width' => $width,
            'top' => $top,
            'height' => $height,
            'baseplatey' => $top + $height,
            'baseplateheight' => self::BASEPLATE_HEIGHT,
            'baseplatestuds' => $baseplatestuds,
            'grid' => $grid,
            'symbols' => $symbols,
            'bricks' => $bricks,
            'missing' => $missing,
            'outlines' => $faint,
            'hasmarks' => $marks !== null,
        ];
    }

    /**
     * The template context for drawing one brick type on its own.
     *
     * @param stdClass $type the brick type.
     * @return array for the qtype_brickbuild/swatch template.
     */
    public function get_swatch_context(stdClass $type): array {
        $n = [bricks::class, 'format_number'];
        $width = $type->width * bricks::CELL_WIDTH;
        $height = $type->height * bricks::CELL_HEIGHT;
        return [
            'label' => bricks::get_label($type),
            'viewbox' => '-2 ' . $n(-bricks::STUD_HEIGHT - 2) . ' ' . $n($width + 4) . ' ' . $n($height + bricks::STUD_HEIGHT + 4),
            'width' => $n(($width + 4) / 2),
            'brick' => bricks::get_symbol($type, ''),
        ];
    }

    /**
     * The tray: a button for each brick type, with how many are left.
     *
     * @param qtype_brickbuild_question $question
     * @param model $model the student's model, which uses up bricks.
     * @param string $symbolprefix the id of the SVG holding the brick symbols.
     * @return array[] for the qtype_brickbuild/question template.
     */
    public function get_tray(qtype_brickbuild_question $question, model $model, string $symbolprefix): array {
        $used = $model->count_by_type();
        $n = [bricks::class, 'format_number'];
        $tray = [];
        foreach ($question->bricks as $typeno => $type) {
            $label = bricks::get_label($type);
            $item = [
                'typeno' => $typeno,
                'symbol' => "{$symbolprefix}-type{$typeno}",
                'viewbox' => '-2 ' . $n(-bricks::STUD_HEIGHT - 2) . ' ' . $n($type->width * bricks::CELL_WIDTH + 4) . ' '
                    . $n($type->height * bricks::CELL_HEIGHT + bricks::STUD_HEIGHT + 4),
                'svgwidth' => $n(($type->width * bricks::CELL_WIDTH + 4) / 2),
                'unlimited' => $type->quantity == 0,
            ];
            if ($type->quantity == 0) {
                $item['label'] = get_string('traybrickunlimited', 'qtype_brickbuild', $label);
            } else {
                $item['left'] = max(0, $type->quantity - ($used[$typeno] ?? 0));
                $item['label'] = get_string('traybrick', 'qtype_brickbuild', (object) ['brick' => $label, 'left' => $item['left']]);
                $item['noneleft'] = $item['left'] === 0;
                // With extra help, dots a child can count beside the number, when there are few enough.
                if ($question->extrahelp && $item['left'] <= self::MAX_DOTS) {
                    $item['dots'] = array_fill(0, $item['left'], ['dot' => true]);
                }
            }
            $tray[] = $item;
        }
        return $tray;
    }

    /**
     * What the builder JavaScript needs to know about the question.
     *
     * @param qtype_brickbuild_question $question
     * @param string $symbolprefix the id of the SVG holding the brick symbols.
     * @return array
     */
    public function get_config(qtype_brickbuild_question $question, string $symbolprefix): array {
        $types = [];
        foreach ($question->bricks as $typeno => $type) {
            $types[] = [
                'typeno' => $typeno,
                'width' => $type->width,
                'height' => $type->height,
                'quantity' => $type->quantity,
                'label' => bricks::get_label($type),
                // Each is [column, row] from the brick's bottom left, from its shape.
                'cells' => bricks::get_cells($type),
                'studs' => bricks::get_studs($type),
                'feet' => bricks::get_feet($type),
                'symbol' => "{$symbolprefix}-type{$typeno}",
            ];
        }
        return [
            'canvaswidth' => (int) $question->canvaswidth,
            'canvasheight' => (int) $question->canvasheight,
            'extrahelp' => (bool) $question->extrahelp,
            'gravity' => (bool) $question->gravity,
            'cellwidth' => bricks::CELL_WIDTH,
            'cellheight' => bricks::CELL_HEIGHT,
            'top' => bricks::STUD_HEIGHT,
            'types' => $types,
        ];
    }

    /**
     * The pre-rendered answer picture for a 3D question.
     *
     * @param qtype_brickbuild_question $question
     * @param question_attempt $qa
     * @param \stdClass[] $types with geometry
     * @param model3d $answer
     * @return string URL or data URI, or empty if rendering failed.
     */
    protected function get_answer_picture(
        qtype_brickbuild_question $question,
        question_attempt $qa,
        array $types,
        model3d $answer
    ): string {
        $files = get_file_storage()->get_area_files(
            $question->contextid,
            'qtype_brickbuild',
            qtype_brickbuild::FILEAREA_ANSWER,
            $question->id,
            'id',
            false
        );
        foreach ($files as $file) {
            if ($file->get_filename() === 'answer.png') {
                return moodle_url::make_pluginfile_url(
                    $question->contextid,
                    'qtype_brickbuild',
                    qtype_brickbuild::FILEAREA_ANSWER,
                    $qa->get_usage_id() . '/' . $qa->get_slot() . '/' . $question->id,
                    '/',
                    'answer.png'
                )->out(false);
            }
        }
        $png = render3d::render_png(
            $answer,
            $types,
            [(int) $question->platewidth, (int) $question->platedepth]
        );
        if ($png === null) {
            return '';
        }
        return 'data:image/png;base64,' . base64_encode($png);
    }

    /**
     * The URL of the uploaded picture, if the question uses one.
     *
     * @param question_attempt $qa
     * @return moodle_url|null
     */
    protected function get_picture(question_attempt $qa): ?moodle_url {
        $question = $qa->get_question();
        if ($question->imagesource != qtype_brickbuild_question::IMAGE_UPLOADED) {
            return null;
        }
        $files = get_file_storage()->get_area_files(
            $question->contextid,
            'qtype_brickbuild',
            qtype_brickbuild::FILEAREA_IMAGE,
            $question->id,
            'id',
            false
        );
        $file = reset($files);
        if (!$file) {
            return null;
        }
        return moodle_url::make_pluginfile_url(
            $question->contextid,
            'qtype_brickbuild',
            qtype_brickbuild::FILEAREA_IMAGE,
            $qa->get_usage_id() . '/' . $qa->get_slot() . '/' . $question->id,
            $file->get_filepath(),
            $file->get_filename()
        );
    }

    #[\Override]
    protected function num_parts_correct(question_attempt $qa) {
        [$right] = $qa->get_question()->get_num_parts_right($qa->get_last_qt_data());
        return get_string('numpartscorrect', 'qtype_brickbuild', $right);
    }

    #[\Override]
    public function specific_feedback(question_attempt $qa) {
        return $this->combined_feedback($qa);
    }

    #[\Override]
    public function correct_response(question_attempt $qa) {
        /** @var qtype_brickbuild_question $question */
        $question = $qa->get_question();
        if ($question->is_free()) {
            return '';
        }
        if ($question->is_3d()) {
            if ($question->is_free()) {
                return '';
            }
            $types = $this->get_types3d($question);
            $steps = $this->render_steps3d(
                $question,
                $qa,
                $types,
                $qa->get_outer_question_div_unique_id() . '-bb3-answer-steps'
            );
            if ($steps !== '') {
                return html_writer::div(get_string('correctanswer', 'qtype_brickbuild'), 'brickbuild-correct-label')
                    . $steps
                    . $this->review_status_list($question, $qa);
            }
            $answer = $question->get_answer3d();
            $svg = render3d::render(
                $answer,
                $types,
                [(int) $question->platewidth, (int) $question->platedepth],
                null,
                $this->get_imagealt($question)
            );
            $fallback = html_writer::div($svg, 'brickbuild-correct-model');
            if ($types) {
                $id = $qa->get_outer_question_div_unique_id() . '-bb3-answer';
                $config = $this->get_config3d($question, $qa, [], null);
                $config['readonly'] = true;
                $config['model'] = $answer->to_string();
                $config['guide'] = [];
                $config['locked'] = [];
                $config['hint'] = null;
                $config['showgrid'] = false;
                $config['marks'] = null;
                $configjson = json_encode($config, JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}';
                $this->page->requires->js_call_amd('qtype_brickbuild/builder3d', 'initViewer', [$id]);
                $viewer = html_writer::div(
                    html_writer::tag('canvas', '', [
                        'data-region' => 'view',
                        'class' => 'brickbuild3d-canvas',
                    ])
                    . html_writer::div($fallback, '', ['data-region' => 'fallback']),
                    'brickbuild3d-picture-viewer brickbuild3d-review-viewer',
                    [
                        'id' => $id,
                        'data-config' => $configjson,
                        'role' => 'img',
                        'aria-label' => $this->get_imagealt($question),
                    ]
                );
                return html_writer::div(get_string('correctanswer', 'qtype_brickbuild'), 'brickbuild-correct-label')
                    . $viewer
                    . $this->review_status_list($question, $qa);
            }
            return html_writer::div(get_string('correctanswer', 'qtype_brickbuild'), 'brickbuild-correct-label')
                . $fallback
                . $this->review_status_list($question, $qa);
        }
        $context = $this->get_model_context(
            $question,
            $question->get_answer(),
            $qa->get_outer_question_div_unique_id() . '-bb-answer',
            $this->get_imagealt($question),
            false
        );
        return html_writer::div(get_string('correctanswer', 'qtype_brickbuild'), 'brickbuild-correct-label')
            . html_writer::div($this->render_from_template('qtype_brickbuild/model', $context), 'brickbuild-correct-model')
            . $this->review_status_list($question, $qa);
    }

    /**
     * The step-by-step stages of the answer as 3D views, with a navigator.
     *
     * The stages are drawn by the JavaScript viewer, like the review views.
     *
     * @param qtype_brickbuild_question $question
     * @param question_attempt $qa
     * @param \stdClass[] $types 3D brick types with geometry
     * @param string $id element id for the navigator
     * @return string HTML, or empty if the answer has no steps.
     */
    protected function render_steps3d(
        qtype_brickbuild_question $question,
        question_attempt $qa,
        array $types,
        string $id
    ): string {
        $stages = $question->get_answer3d()->stages();
        $total = count($stages);
        if ($total < 1 || $total > self::MAX_STAGES || !$types) {
            return '';
        }
        $baseplate = [(int) $question->platewidth, (int) $question->platedepth];
        $models = [];
        $labels = [];
        $alts = [];
        foreach ($stages as $i => $stage) {
            $current = $i + 1;
            $models[] = $stage->to_string();
            $labels[] = get_string('stepcount', 'qtype_brickbuild', (object) [
                'current' => $current,
                'total' => $total,
            ]);
            $alts[] = get_string('stepimagealt', 'qtype_brickbuild', (object) [
                'current' => $current,
                'total' => $total,
                'count' => $stage->count(),
            ]);
        }
        $config = $this->get_config3d($question, $qa, [], null);
        $config['readonly'] = true;
        $config['guide'] = [];
        $config['locked'] = [];
        $config['hint'] = null;
        $config['showgrid'] = false;
        $config['marks'] = null;
        $config['model'] = $models[0];
        $config['models'] = $models;
        $config['labels'] = $labels;
        $config['alts'] = $alts;
        $configjson = json_encode($config, JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}';
        $fallback = html_writer::div(
            render3d::render($stages[0], $types, $baseplate, null, $alts[0]),
            'brickbuild-correct-model'
        );
        $viewer = html_writer::div(
            html_writer::tag('canvas', '', ['data-region' => 'view', 'class' => 'brickbuild3d-canvas'])
            . html_writer::div($fallback, '', ['data-region' => 'fallback']),
            'brickbuild3d-picture-viewer brickbuild3d-steps-viewer',
            [
                'id' => $id . '-view',
                'data-region' => 'step-viewer',
                'data-config' => $configjson,
                'role' => 'img',
                'aria-label' => $alts[0],
            ]
        );
        $nav = '';
        if ($total > 1) {
            $range = html_writer::empty_tag('input', [
                'type' => 'range',
                'class' => 'brickbuild3d-steps-range',
                'min' => 1,
                'max' => $total,
                'step' => 1,
                'value' => 1,
                'data-region' => 'step-range',
                'aria-label' => get_string('stepsslider', 'qtype_brickbuild'),
            ]);
            $prev = html_writer::tag('button', get_string('stepsprevious', 'qtype_brickbuild'), [
                'type' => 'button',
                'class' => 'btn btn-secondary',
                'data-action' => 'prev',
                'disabled' => 'disabled',
            ]);
            $next = html_writer::tag('button', get_string('stepsnext', 'qtype_brickbuild'), [
                'type' => 'button',
                'class' => 'btn btn-secondary',
                'data-action' => 'next',
            ]);
            $nav = $range . html_writer::div($prev . $next, 'brickbuild3d-steps-buttons');
        }
        $heading = html_writer::tag('strong', get_string('stepbystep', 'qtype_brickbuild'))
            . ' ' . html_writer::span(
                $labels[0],
                'brickbuild3d-steps-count',
                ['data-region' => 'step-count', 'role' => 'status']
            );
        $html = html_writer::div(
            html_writer::div($heading, 'brickbuild3d-steps-head')
                . $viewer
                . $nav,
            'brickbuild3d-steps',
            ['id' => $id, 'data-region' => 'steps']
        );
        $this->page->requires->js_call_amd('qtype_brickbuild/steps', 'init', [$id]);
        return $html;
    }

    /**
     * Text list of the answer's bricks, saying which the response placed correctly.
     *
     * @param qtype_brickbuild_question $question
     * @param question_attempt $qa
     * @return string HTML
     */
    protected function review_status_list(qtype_brickbuild_question $question, question_attempt $qa): string {
        $response = $qa->get_last_qt_data();
        $items = [];
        if ($question->is_3d()) {
            $answer = $question->get_answer3d();
            [$matches] = $question->get_model3d($response)->match_with_offset(
                $answer,
                $question->positionmode == qtype_brickbuild_question::POSITION_ANYWHERE,
                (bool) $question->gravity,
                $question->bricks3
            );
            $placed = array_flip($matches);
            foreach ($answer->get_bricks() as $i => $brick) {
                $type = $question->bricks3[$brick['type']] ?? null;
                if (!$type) {
                    continue;
                }
                $name = (string) ($type->name ?? '');
                $label = ldrawcolours::get($type->colour)['name'] . ' ' . strtolower($name);
                $items[] = $this->review_status_item(trim($label), isset($placed[$i]));
            }
        } else {
            $answer = $question->get_answer();
            [$matches] = $question->get_model($response)->match_with_offset(
                $answer,
                $question->positionmode == qtype_brickbuild_question::POSITION_ANYWHERE,
                (bool) $question->gravity
            );
            $placed = array_flip($matches);
            foreach ($answer->get_bricks() as $i => $brick) {
                $type = $question->bricks[$brick['type']] ?? null;
                if (!$type) {
                    continue;
                }
                $items[] = $this->review_status_item(bricks::get_label($type), isset($placed[$i]));
            }
        }
        if (!$items) {
            return '';
        }
        return html_writer::tag('ul', implode('', $items), ['class' => 'brickbuild-review-list']);
    }

    /**
     * One item of the review status list.
     *
     * @param string $label brick description
     * @param bool $correct whether it was placed correctly
     * @return string HTML
     */
    protected function review_status_item(string $label, bool $correct): string {
        return html_writer::tag(
            'li',
            get_string($correct ? 'reviewcorrect' : 'reviewwrong', 'qtype_brickbuild', $label),
            ['class' => 'brickbuild-review-item ' . ($correct ? 'brickbuild-review-correct' : 'brickbuild-review-wrong')]
        );
    }
}
