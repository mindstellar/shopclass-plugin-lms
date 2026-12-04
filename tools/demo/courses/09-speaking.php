<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

return array(
    'key'         => 'speaking',
    'title'       => 'Speaking at Work Without Notes',
    'category'    => 'Business',
    'teacher'     => 'David Mensah',
    'price'       => 35,
    'certificate' => true,
    'summary'     => 'Say one clear thing to a room and be remembered for it. Structure, delivery and questions, for meetings and short talks.',
    'about'       => array(
        'You do not need to become a performer. You need a point, three supports and a way to keep going when your mind goes blank.',
        'Each lesson gives you one technique and a two-minute exercise to record on your phone. Listening back is uncomfortable and it works.',
        'The course suits team updates, client meetings and short talks of up to ten minutes.',
    ),
    'learn'       => array(
        'Reduce a talk to one sentence',
        'Build a three-part outline you can remember',
        'Open without apologising',
        'Use pauses instead of filler words',
        'Recover when you lose your place',
        'Answer hard questions calmly',
    ),
    'closing'     => array(
        'Record the exercise, listen once and note one thing to keep and one to change.',
        'Practise standing up. Your voice is different when you sit.',
        'The second run is always better. Give yourself a second run.',
    ),
    'files'       => array(
        'three-part-outline.txt' => array(
            'Three-part outline',
            '',
            'My point in one sentence: ______',
            '',
            '1. First reason, with one example: ______',
            '2. Second reason, with one number: ______',
            '3. Third reason, with one story: ______',
            '',
            'What I want them to do next: ______',
        ),
    ),
    'sections'    => array(
        array('Before you speak', 0, array(
            array('Welcome and the two-minute exercise', 3, 'How the course works and how to record yourself without fuss.', 'Record two minutes about your job, as you would explain it today.', array('preview' => true, 'video' => 'sintel')),
            array('One point, one audience', 7, 'If you cannot say your point in one sentence, the room will not be able to either. Decide who is listening and what they should do afterwards.', 'Write the one sentence for your next update.', array('preview' => true)),
            array('Three-part outline', 8, 'Three supports are easy to remember, for you and for them. Each needs one piece of evidence and no more.', 'Fill in three-part-outline.txt for a real talk.', array('files' => array('three-part-outline.txt'))),
            array('Opening line', 6, 'Start with the point, a question or a number. Never with an apology or the history of the project.', 'Write three openings and record the best one.'),
        )),
        array('While you speak', 0, array(
            array('Pace and pauses', 7, 'A pause feels long to you and normal to everyone else. It replaces "um" and gives the room time to catch up.', 'Read a paragraph aloud with a full breath at every full stop.'),
            array('Eyes and hands', 6, 'Finish a sentence to one person, then move to another. Hands may do what they like above the waist.', 'Deliver your opening to three objects in the room, one sentence each.'),
            array('Slides as backdrop', 7, 'A slide should be readable in three seconds. If it has your script on it, the room reads instead of listening.', 'Cut one of your slides down to a picture and six words.'),
            array('Handling nerves', 7, 'Nerves are energy with nowhere to go. Slow breathing out, feet flat and a first line known by heart take care of most of it.', 'Do the breathing drill, then record your opening.'),
            array('When you lose your place', 5, 'Stop, breathe, say your point again. Nobody but you knows what was supposed to come next.', 'Practise stopping mid-sentence and restarting from your one-sentence point.'),
        )),
        array('After you speak', 0, array(
            array('Questions', 7, 'Listen to the end, repeat the question in your own words, answer briefly and return to your point.', 'Have a friend ask three questions and answer each in under thirty seconds.'),
            array('The hostile question', 7, 'Answer the question inside the attack and leave the tone alone. "I do not know, and I will find out" is a complete answer.', 'Write the hardest question you could be asked and answer it out loud.'),
            array('Closing and next step', 5, 'End by saying your point once more and what happens next. Then stop talking.', 'Record your last thirty seconds until it ends cleanly.'),
            array('Practice plan', 4, 'Four weeks of small exercises that fit round a working day, and how to get your certificate.', 'Put the first three practice slots in your calendar.'),
            array('quiz', 'Quiz: speaking without notes', array(
                array('How many supports does the outline use?', array('*Three', 'Seven', 'One')),
                array('A good opening is an apology for being nervous.', array('True', '*False')),
                array('What should replace "um"?', array('*A pause', 'A longer word', 'A louder voice')),
                array('What do you do when you lose your place?', array('*Stop, breathe and say your point again', 'Start from the beginning', 'Read the slide')),
                array('"I do not know, and I will find out" is an acceptable answer.', array('*True', 'False')),
            )),
        )),
    ),
);
