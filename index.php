<?php
require_once(__DIR__ . '/../../config.php');
require_login();

$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/flaggedquestions/index.php'));
$PAGE->set_title(get_string('pluginname', 'local_flaggedquestions'));
$PAGE->set_heading(get_string('pluginname', 'local_flaggedquestions'));

global $DB, $USER, $OUTPUT, $PAGE;

// Handle folder creation.
if (($newname = optional_param('newfolder', '', PARAM_TEXT)) && confirm_sesskey()) {
    $record = (object)[
        'userid' => $USER->id,
        'name' => trim($newname),
        'timecreated' => time(),
        'timemodified' => time(),
    ];
    if ($record->name !== '') {
        $DB->insert_record('local_flaggedquestions_folders', $record);
    }
    redirect(new moodle_url('/local/flaggedquestions/index.php'));
}

// Handle delete folder.
if (($deleteid = optional_param('deletefolder', 0, PARAM_INT)) && confirm_sesskey()) {
    if ($folder = $DB->get_record('local_flaggedquestions_folders', ['id' => $deleteid, 'userid' => $USER->id])) {
        $DB->delete_records('local_flaggedquestions_items', ['folderid' => $folder->id]);
        $DB->delete_records('local_flaggedquestions_folders', ['id' => $folder->id]);
    }
    redirect(new moodle_url('/local/flaggedquestions/index.php'));
}

// Handle assignment of a question attempt to a folder.
if (($assignfolder = optional_param('assignid', 0, PARAM_INT)) && confirm_sesskey()) {
    $qaid = required_param('qaid', PARAM_INT);
    if ($assignfolder > 0 && $DB->record_exists('local_flaggedquestions_folders', ['id' => $assignfolder, 'userid' => $USER->id])) {
        if (!$DB->record_exists('local_flaggedquestions_items', ['folderid' => $assignfolder, 'questionattemptid' => $qaid])) {
            $DB->insert_record('local_flaggedquestions_items', (object)[
                'folderid' => $assignfolder,
                'questionattemptid' => $qaid,
                'timecreated' => time(),
            ]);
        }
    }
    redirect(new moodle_url('/local/flaggedquestions/index.php'));
}

// Handle unfile item.
if (($unfileqa = optional_param('unfileqa', 0, PARAM_INT)) && confirm_sesskey()) {
    $DB->delete_records('local_flaggedquestions_items', ['questionattemptid' => $unfileqa]);
    redirect(new moodle_url('/local/flaggedquestions/index.php'));
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('heading', 'local_flaggedquestions'));

// Folders owned by the user.
$folders = $DB->get_records('local_flaggedquestions_folders', ['userid' => $USER->id], 'name ASC');

// Fetch flagged question attempts for this user.
$sql = "SELECT qa.id AS qaid, qa.slot, q.id AS qid, q.name AS qname, 
               q.questiontext, q.questiontextformat, quiza.quiz, quiza.id AS attemptid
        FROM {question_attempts} qa
        JOIN {question} q ON q.id = qa.questionid
        JOIN {quiz_attempts} quiza ON quiza.uniqueid = qa.questionusageid
        WHERE qa.flagged = 1 AND quiza.userid = ?";
$flagged = $DB->get_records_sql($sql, [$USER->id]);

// Map items to folders.
$items = [];
if ($flagged) {
    list($inSql, $inParams) = $DB->get_in_or_equal(array_keys($flagged), SQL_PARAMS_QM);
    $map = $DB->get_records_select('local_flaggedquestions_items', "questionattemptid $inSql", $inParams);
    foreach ($map as $m) {
        $items[$m->questionattemptid] = $m->folderid;
    }
}

// === Folder creation form ===
echo html_writer::start_tag('div', ['class' => 'mb-4']);
echo html_writer::start_tag('form', ['method' => 'post', 'class' => 'form-inline']);
echo html_writer::empty_tag('input', [
    'type' => 'text',
    'name' => 'newfolder',
    'placeholder' => get_string('foldername','local_flaggedquestions'),
    'class' => 'form-control mr-2',
    'required' => 'required'
]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'submit', 'class' => 'btn btn-primary', 'value' => get_string('createfolder','local_flaggedquestions')]);
echo html_writer::end_tag('form');
echo html_writer::end_tag('div');

// === Folder list ===
if ($folders) {
    echo html_writer::tag('h3', get_string('yourfolders', 'local_flaggedquestions'));
    echo html_writer::start_tag('ul', ['class' => 'list-group mb-3']);
    foreach ($folders as $fld) {
        $deleteurl = new moodle_url('/local/flaggedquestions/index.php', ['deletefolder' => $fld->id, 'sesskey' => sesskey()]);
        $name = format_string($fld->name);
        $del = html_writer::link($deleteurl, get_string('deletefolder','local_flaggedquestions'), [
            'onclick' => "return confirm('".get_string('confirmdelete','local_flaggedquestions')."')",
            'class' => 'text-danger ml-2'
        ]);
        echo html_writer::tag('li', $name . ' ' . $del, ['class' => 'list-group-item']);
    }
    echo html_writer::end_tag('ul');
}

// === Filter dropdown ===
$filterfolder = optional_param('filterfolder', 0, PARAM_INT);
if ($folders) {
    echo html_writer::start_tag('form', ['method' => 'get', 'class' => 'mb-4']);
    echo html_writer::select(
        ['0' => get_string('allfolders', 'local_flaggedquestions')] +
        array_map(fn($f) => format_string($f->name), $folders),
        'filterfolder',
        $filterfolder,
        false,
        ['onchange' => 'this.form.submit();', 'class' => 'custom-select']
    );
    echo html_writer::end_tag('form');
}

// === Display flagged questions ===
// === Display flagged questions ===
if ($flagged) {
    echo html_writer::start_tag('div', ['class' => 'row']);
    foreach ($flagged as $f) {
        // Skip if filtered
        $folderid = $items[$f->qaid] ?? 0;
        if ($filterfolder && $folderid != $filterfolder) {
            continue;
        }

        echo html_writer::start_tag('div', ['class' => 'col-12 col-md-6 col-lg-4']); // responsive
        echo html_writer::start_tag('div', ['class' => 'card mb-3 shadow-sm h-100']);

        // Card header: Question + Quiz name if exists
        $quizname = !empty($f->quizname) ? ' (' . format_string($f->quizname) . ')' : '';
        $headertext = format_string($f->qname ?: get_string('question','question') . ' #' . $f->qid) . $quizname;
        echo html_writer::tag('div', $headertext, ['class' => 'card-header font-weight-bold text-truncate']);

        // Build review URL
        $reviewurl = new moodle_url('/mod/quiz/review.php', [
            'attempt' => $f->attemptid,
            'slot'    => $f->slot
        ]);

        // Card body: button-like link
        echo html_writer::start_tag('div', ['class' => 'card-body text-center']);
        echo html_writer::link(
            $reviewurl,
            get_string('viewquestion', 'local_flaggedquestions'),
            [
                'class' => 'btn btn-primary btn-sm',
                'target' => '_blank'
            ]
        );
        echo html_writer::end_tag('div'); // card-body

        // Card footer: folder info + actions
        echo html_writer::start_tag('div', ['class' => 'card-footer small']);
        if ($folderid && isset($folders[$folderid])) {
            $unfileurl = new moodle_url('/local/flaggedquestions/index.php', [
                'unfileqa' => $f->qaid,
                'sesskey' => sesskey()
            ]);
            echo html_writer::tag('span',
                get_string('folder','local_flaggedquestions') . ': ' . format_string($folders[$folderid]->name)
            );
            echo ' | ' . html_writer::link($unfileurl, get_string('unfile','local_flaggedquestions'), ['class' => 'text-danger']);
        } else {
            echo html_writer::tag('span', get_string('inbox','local_flaggedquestions'));
        }

        // Assignment dropdown
        if ($folders) {
            $options = [];
            foreach ($folders as $fld) {
                $options[$fld->id] = format_string($fld->name);
            }
            $select = html_writer::start_tag('form', ['method' => 'post', 'class' => 'form-inline mt-2']);
            $select .= html_writer::select(
                                            $options,
                                            'assignid',
                                            0,
                                            ['' => get_string('choose','local_flaggedquestions')],
                                            ['class' => 'form-control form-control-sm mr-2'] // makes dropdown small & inline
                                        );
            $select .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'qaid', 'value' => $f->qaid]);
            $select .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
            $select .= html_writer::empty_tag('input', [
                'type' => 'submit',
                'class' => 'btn btn-sm btn-secondary',
                'value' => get_string('assign','local_flaggedquestions')
            ]);
            $select .= html_writer::end_tag('form');
            echo $select;
        }

        echo html_writer::end_tag('div'); // card-footer
        echo html_writer::end_tag('div'); // card
        echo html_writer::end_tag('div'); // col
    }
    echo html_writer::end_tag('div'); // row
} else {
    echo html_writer::tag('p', get_string('noflagged','local_flaggedquestions'), ['class' => 'alert alert-info']);
}


echo $OUTPUT->footer();
