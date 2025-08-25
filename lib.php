<?php
function local_flaggedquestions_extend_navigation(global_navigation $nav) {
    global $PAGE, $USER;

    if (isloggedin() && !isguestuser()) {
        $node = navigation_node::create(
            get_string('myflaggedquestions', 'local_flaggedquestions'),
            new moodle_url('/local/flaggedquestions/index.php'),
            navigation_node::TYPE_CUSTOM,
            null,
            'flaggedquestions',
            new pix_icon('i/star', '')
        );
        $nav->add_node($node);
    }
}
