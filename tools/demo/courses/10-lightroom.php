<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

return array(
    'key'         => 'lightroom',
    'title'       => 'A Calm Lightroom Workflow',
    'category'    => 'Photography',
    'teacher'     => 'Ana Lindqvist',
    'price'       => 39,
    'certificate' => true,
    'summary'     => 'From a full memory card to finished pictures in an evening. Import, choose, develop and export in the same order every time.',
    'about'       => array(
        'Editing feels endless when every picture is a fresh decision. A workflow makes most decisions once, so that your attention goes to the few pictures that deserve it.',
        'We take one afternoon\'s shoot, about three hundred frames, from card to a finished set of twenty.',
        'The course uses Lightroom Classic. The ideas carry over to other editors; the buttons do not.',
    ),
    'learn'       => array(
        'Keep folders and catalogues you can find things in',
        'Cull three hundred frames in twenty minutes',
        'Develop in a fixed order, from light to colour',
        'Sync settings across a whole shoot',
        'Export for screens and for print',
        'Back up so that one failure loses nothing',
    ),
    'closing'     => array(
        'Do the steps in the same order every time, even when it feels slow.',
        'Step away for five minutes before you export. Tired eyes over-edit.',
        'If a slider is past halfway, ask what you are trying to fix.',
    ),
    'files'       => array(
        'workflow-checklist.txt' => array(
            'The evening workflow',
            '',
            '1. Import to a dated folder with your preset.',
            '2. First pass: reject the failures.',
            '3. Second pass: pick the keepers.',
            '4. Develop one keeper per scene.',
            '5. Sync to the rest of the scene.',
            '6. Export, then back up.',
        ),
        'export-settings.pdf' => array(
            'Export settings',
            '',
            'For screens   JPEG, sRGB, 2400 px long edge, quality 80',
            'For print     JPEG or TIFF, full size, 300 ppi, quality 100',
            'Sharpening    Screen, standard / Matte or glossy paper, standard',
            'File naming   date-shoot-number, for example 2026-05-14-harbour-012',
        ),
    ),
    'sections'    => array(
        array('Import', 0, array(
            array('Welcome and the afternoon shoot', 3, 'What the workflow is, why order matters and the set of pictures we will use.', 'Find a recent shoot of your own with at least a hundred frames.', array('preview' => true, 'video' => 'steel')),
            array('Folders and catalogues', 8, 'One catalogue, folders by date and a short name for each shoot. You should be able to find any picture in three clicks.', 'Set up this year\'s folder and move one shoot into it.', array('preview' => true, 'files' => array('workflow-checklist.txt'))),
            array('Import presets', 7, 'An import preset renames files, adds your name and applies a gentle starting look. You set it once.', 'Make an import preset and bring in the practice shoot with it.'),
            array('Culling fast', 10, 'Go through once to reject the failures, once more to pick the keepers. One key for each, and no zooming on the first pass.', 'Cull the practice shoot to thirty picks in fifteen minutes.'),
        )),
        array('Develop', 0, array(
            array('White balance and exposure first', 9, 'Get the colour of the light and the overall brightness right before anything else. Every later step depends on them.', 'Correct white balance and exposure on your first five picks.'),
            array('Tone curve, gently', 8, 'A small S-curve adds depth. Pull highlights down and lift shadows only as far as the picture still looks like light.', 'Add a curve to one picture and compare it with the original.'),
            array('Colour with HSL', 9, 'Change one colour at a time: calm an over-bright green, deepen a sky. Skin tones are the test of whether you went too far.', 'Tame the greens in the park pictures without touching the faces.'),
            array('Crop and straighten', 6, 'Level the horizon, then crop to remove what distracts. Keep the original shape unless you have a reason.', 'Straighten and crop three pictures.'),
            array('Local adjustments', 10, 'A brush or a gradient changes one part of the picture. Use them to guide the eye, not to rescue a failed frame.', 'Darken a bright sky with a gradient and brighten one face with a brush.'),
        )),
        array('Finish', 0, array(
            array('Sync across a shoot', 7, 'Develop one picture per scene and copy its settings to the others taken in the same light.', 'Sync your best edit to the rest of its scene and fix the two that need it.'),
            array('Your own presets', 7, 'Save the settings you reach for every time as a preset. A preset is a starting point, never a finish.', 'Save one preset from this shoot and try it on an older one.'),
            array('Export settings', 7, 'Screens and printers want different sizes and sharpening. Two saved export presets cover both.', 'Make the two export presets from export-settings.pdf.', array('files' => array('export-settings.pdf'))),
            array('Backups', 7, 'Three copies, on two kinds of storage, one of them somewhere else. Test that you can get a picture back.', 'Restore one picture from your backup.'),
            array('Where to go next', 3, 'What to practise, when to learn masks in depth and how to get your certificate.', 'Run the whole workflow on a new shoot and time it.'),
            array('quiz', 'Quiz: the workflow', array(
                array('What do you correct first in Develop?', array('*White balance and exposure', 'Sharpening', 'Vignette')),
                array('The first culling pass is for rejecting failures.', array('*True', 'False')),
                array('What does Sync do?', array('*Copies settings to other pictures', 'Uploads pictures', 'Deletes rejects')),
                array('A sound backup has how many copies?', array('*Three', 'One', 'Two on the same disk')),
                array('Which settings suit a picture for screens?', array('*sRGB', '*About 2400 px on the long edge', '300 ppi TIFF')),
            )),
        )),
    ),
);
