<?php

declare(strict_types=1);

return [
    'forbidden' => 'You do not have permission to change versions.',
    'changes_off' => 'The server of this environment is not accepting changes from the panel right now.',
    'busy' => 'A change is already in progress in this environment. Wait for it to finish.',
    'finished' => 'This change had already finished.',
    'unknown_version' => 'That version does not exist.',
    'already_running' => 'That version is already the one running.',
    'wrong_direction' => 'The running version has changed in the meantime. Check the list again before going on.',
    'no_image' => 'The image of that version is not available.',
    'not_tested' => 'Only a version that runs well in development, or one that was already in production, can go to production.',
    'no_tag' => 'The next number for that version is unknown. Tag it by hand.',
    'tag_changed' => 'That version now gets a different number. Check the list again before going on.',
    'not_claimed' => 'The server did not pick up the change in time. Nothing has been touched.',
    'silent' => 'The server stopped reporting during the change. Check the state of the environment before trying again.',
];
