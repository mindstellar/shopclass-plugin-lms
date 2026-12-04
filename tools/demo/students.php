<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/*
 * The demo students, what each one is enrolled in and the reviews they wrote.
 * A seat is: course key, days since enrolling, entries done in outline order ('all' for every one),
 * then options: 'admin' (added on the Students screen), 'fail' (one failed try at the next quiz),
 * 'refund' (the order is refunded afterwards).
 */
return array(
    'students' => array(
        'jordan' => array('Jordan Ellis', array(
            array('spreadsheets', 7, 8),
            array('spanish-a1', 20, 18),
            array('sql', 0, 0),
            array('charts', 30, 'all'),
            array('typography', 60, 'all'),
            array('photo', 12, 3, 'refund'),
        )),
        'grace' => array('Grace Turner', array(
            array('spreadsheets', 54, 'all'),
            array('charts', 10, 6),
            array('bookkeeping', 40, 'all'),
        )),
        'marek' => array('Marek Wójcik', array(
            array('spreadsheets', 58, 'all'),
            array('sql', 30, 12),
            array('html', 45, 'all'),
        )),
        'hannah' => array('Hannah Lee', array(
            array('photo', 9, 3, 'refund'),
            array('spanish-a1', 6, 5),
            array('speaking', 25, 'all'),
        )),
        'samuel' => array('Samuel Okoro', array(
            array('spreadsheets', 10, 10, 'admin', 'fail'),
            array('bookkeeping', 5, 4),
        )),
        'ines' => array('Inés Navarro', array(
            array('spreadsheets', 16, 15),
            array('spanish-a2', 9, 9),
            array('brand', 50, 'all'),
        )),
        'aiko' => array('Aiko Tanaka', array(
            array('brand', 12, 11),
            array('typography', 35, 'all'),
            array('lightroom', 28, 'all'),
            array('photo', 44, 'all'),
        )),
        'ben' => array('Ben Carter', array(
            array('sql', 1, 0),
            array('html', 3, 3),
        )),
        'fatima' => array('Fatima Rahman', array(
            array('charts', 26, 'all'),
            array('speaking', 8, 5),
            array('lightroom', 6, 4),
            array('spanish-a1', 33, 'all'),
            array('spanish-a2', 70, 'all'),
        )),
        'luca' => array('Luca Bianchi', array()),
    ),
    // student, course, stars, title, text
    'reviews'  => array(
        array('grace', 'spreadsheets', 5, 'Saved me an hour a week', 'I run the rota for a small café and used to fight the sheet every Monday. The lookup lessons alone saved me an hour a week. Priya explains why, not just which button.'),
        array('marek', 'spreadsheets', 5, 'Worth doing the quizzes', 'Clear, unhurried and the practice files match the lessons exactly. The quizzes are short but they caught the bits I thought I understood.'),
        array('ines', 'spreadsheets', 4, 'Pivot tables at last', 'Very good for a beginner. I would have liked one more lesson on charts, but the pivot table lesson was the clearest I have seen.'),
        array('fatima', 'spanish-a1', 5, 'I ordered dinner in Spanish', 'Two weeks before a trip to Valencia I knew nothing. I ordered every meal in Spanish and was understood. The restaurant lessons are exactly what you need.'),
        array('jordan', 'spanish-a1', 5, 'Short and useful', 'Ten minutes a day on the train. The phrases come in the order you need them, and nothing is wasted.'),
        array('hannah', 'spanish-a1', 4, 'Counting by lesson three', 'A friendly start. I am only a few lessons in, but I can already greet people and count without looking.'),
        array('marek', 'sql', 5, 'Finally makes sense', 'I had copied queries for years without understanding them. The join lessons made it click. I now answer my own questions at work.'),
        array('aiko', 'photo', 5, 'I see light differently now', 'The walks are the best part. Ten pictures of one thing taught me more than a year of reading about cameras.'),
        array('ines', 'brand', 5, 'Practical from the first lesson', 'I rebranded my own studio while following the bakery example. The one-page guideline is pinned above my desk.'),
        array('aiko', 'brand', 5, 'Decisions, with reasons', 'Half way through and already my proposals to clients are clearer. Every step comes with a reason I can repeat.'),
        array('marek', 'html', 4, 'A real page at the end', 'It is free and better than courses I have paid for. I would have liked a little more on forms.'),
        array('ben', 'html', 5, 'Great first lessons', 'I am three lessons in and already have a page in my browser that I wrote myself.'),
        array('grace', 'bookkeeping', 4, 'Twenty minutes on a Friday', 'The weekly routine is realistic. I do the café\'s book on Friday afternoon now and the month end is no longer a fright.'),
        array('fatima', 'charts', 5, 'My reports got shorter', 'I removed half the ink from my monthly report and my manager finally read it. The lesson on titles is worth the price.'),
        array('jordan', 'charts', 5, 'Short and sharp', 'A weekend course that changed how I present numbers. The before and after pairs make every point obvious.'),
        array('hannah', 'speaking', 5, 'I stopped reading my slides', 'The pause exercise felt silly and worked. I gave a team update with one card in my hand and nobody noticed I was nervous.'),
        array('aiko', 'lightroom', 4, 'Calm is the right word', 'I used to edit until midnight. With the checklist a shoot takes me an evening. More on masks would be welcome.'),
        array('fatima', 'lightroom', 5, 'Clear from the start', 'Only a few lessons in, and my folders are already tidy for the first time in years.'),
        array('aiko', 'typography', 5, 'Ten rules I use daily', 'I am not a designer and my documents now look as if one helped. The rule sheet is taped to my monitor.'),
        array('jordan', 'typography', 4, 'Small course, big difference', 'Quick to finish and useful at once. I would have liked an example with slides as well as a report.'),
        array('fatima', 'spanish-a2', 5, 'From phrases to talking', 'The past tense lessons got me telling stories instead of pointing at things. The ten-minute conversations are hard and worth it.'),
    ),
);
