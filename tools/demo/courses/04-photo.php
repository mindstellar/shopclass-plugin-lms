<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

return array(
    'key'         => 'photo',
    'title'       => 'Photography Basics: Light and Composition',
    'category'    => 'Photography',
    'teacher'     => 'Ana Lindqvist',
    'price'       => 45,
    'certificate' => true,
    'summary'     => 'Take pictures you want to keep, with the camera or phone you already own. How light works, three settings that matter and where to stand.',
    'about'       => array(
        'A better camera does not make better pictures; noticing light does. This course teaches you to see it first and reach for the settings second.',
        'Each lesson ends with a short walk: ten pictures of one thing, taken one way. You will finish with a set of ten you are happy to show.',
        'It works with any camera that lets you change the exposure, and most lessons work with a phone.',
    ),
    'learn'       => array(
        'Hold steady and focus where you mean to',
        'Balance aperture, shutter speed and ISO',
        'Read the direction and quality of light',
        'Compose with thirds, lines and layers',
        'Take a portrait by a window',
        'Choose your best ten and say why',
    ),
    'closing'     => array(
        'Take the ten pictures before you start the next lesson. Looking is not the same as doing.',
        'Leave the pictures on the card for a day, then choose with fresh eyes.',
        'If a picture fails, write down one reason. That note is worth more than the picture.',
    ),
    'files'       => array(
        'exposure-card.pdf' => array(
            'Exposure on one card',
            '',
            'Aperture   small number = more light, soft background',
            'Shutter    slow = more light, moving things blur',
            'ISO        high = more light, more grain',
            '',
            'Change one, and one of the others must move the other way.',
            'Start with: f/5.6, 1/250, ISO 200 on a bright day.',
        ),
        'ten-picture-walks.txt' => array(
            'Ten-picture walks',
            '',
            '1. One subject, ten distances.',
            '2. Only shadows.',
            '3. Only things lit from the side.',
            '4. Frames inside frames: doors, windows, arches.',
            '5. The hour before sunset, facing the sun and with it behind you.',
        ),
    ),
    'sections'    => array(
        array('Your camera', 0, array(
            array('Welcome and what you need', 3, 'What the course covers, what to bring and why a phone is fine for the first half.', 'Find the exposure setting on your camera or phone.', array('preview' => true, 'video' => 'steel')),
            array('Holding the camera steady', 6, 'Most blurry pictures are camera shake, not focus. Elbows in, breathe out, squeeze the button.', 'Take the same picture standing loose and standing braced, and compare.', array('preview' => true)),
            array('Focus: where to point', 8, 'The camera focuses where it guesses; you can tell it where. For a person, it is the nearer eye.', 'Take three pictures of a cup with the focus on the rim, the handle and the table behind.'),
            array('Exposure in one picture', 9, 'Exposure is how much light reaches the sensor. Three settings control it, and each one changes how the picture looks.', 'Take one scene too dark, too bright and right.', array('files' => array('exposure-card.pdf'))),
        )),
        array('Light', 0, array(
            array('Aperture', 9, 'A wide aperture lets in more light and blurs the background. A narrow one keeps near and far sharp.', 'Photograph one object at your widest and narrowest aperture.'),
            array('Shutter speed', 9, 'A fast shutter freezes movement and a slow one lets it smear. Below about 1/60 you need a steady hand or a wall to lean on.', 'Photograph running water fast and slow.'),
            array('ISO', 7, 'ISO brightens the picture when aperture and shutter cannot give more. The cost is grain, so raise it last.', 'Take the same indoor picture at ISO 200 and ISO 6400.'),
            array('Reading light outdoors', 10, 'Notice where the light comes from and how hard its shadows are. Cloud is a giant softbox; noon sun is a bare bulb.', 'Photograph one face lit from the front, the side and behind.'),
            array('quiz', 'Quiz: exposure', array(
                array('Which setting blurs the background?', array('*A wide aperture', 'A high ISO', 'A fast shutter')),
                array('A fast shutter speed freezes movement.', array('*True', 'False')),
                array('What is the cost of a high ISO?', array('*Grain', 'A blurred background', 'A slower camera')),
                array('Which settings control exposure?', array('*Aperture', '*Shutter speed', '*ISO', 'Zoom')),
            )),
        )),
        array('Composition', 0, array(
            array('Rule of thirds', 7, 'Put the subject a third of the way in, not in the middle. It is a starting point, not a law.', 'Take five pictures with the subject on a third and five with it centred.'),
            array('Leading lines', 7, 'Roads, fences and shadows pull the eye through a picture. Let them lead to the subject, not out of the frame.', 'Find three lines that point at something and photograph each.'),
            array('Framing and layers', 8, 'Something near, something in the middle and something far gives a flat picture depth. A doorway or a branch makes a frame inside the frame.', 'Photograph a street with a clear foreground, middle and background.'),
            array('Getting closer', 6, 'If the picture is not good enough, you are probably not close enough. Fill the frame with the thing you care about.', 'Photograph one object from three steps, one step and arm\'s length.', array('files' => array('ten-picture-walks.txt'))),
        )),
        array('Practice', 0, array(
            array('Window light portraits', 11, 'A window with no direct sun is the best free portrait light there is. Turn the person until the light crosses their face.', 'Take a portrait at 45 degrees to a window, then with a white sheet on the dark side.'),
            array('Golden hour walk', 10, 'For an hour after sunrise and before sunset the light is low, warm and soft. Almost anything looks good in it.', 'Go out in the last hour of light and take your ten pictures.'),
            array('Choosing your best ten', 8, 'Editing down is half of photography. Throw out the nearly-good ones first; they are the hardest to let go.', 'Cut this course\'s pictures down to ten and put them in order.'),
            array('Where to go next', 3, 'What to practise, when a new lens is worth it and how A Calm Lightroom Workflow picks up from here.', 'Write down the one kind of picture you want to get better at.'),
            array('quiz', 'Quiz: light and composition', array(
                array('Where does the rule of thirds place the subject?', array('*A third of the way in', 'Dead centre', 'In a corner')),
                array('Cloudy light gives soft shadows.', array('*True', 'False')),
                array('What is golden hour?', array('*The hour after sunrise and before sunset', 'Noon', 'Any hour with a flash')),
                array('For a portrait, where should the focus be?', array('*On the nearer eye', 'On the background', 'On the hands')),
            )),
        )),
    ),
);
