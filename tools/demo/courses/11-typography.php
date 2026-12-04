<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

return array(
    'key'         => 'typography',
    'title'       => 'Typography for Non-Designers',
    'category'    => 'Design',
    'teacher'     => 'Mei Lin Chen',
    'price'       => 29,
    'certificate' => true,
    'summary'     => 'Make reports, slides and letters easier to read. One typeface, sensible sizes, enough space and very little bold.',
    'about'       => array(
        'Typography is not decoration. It is the difference between a page people read and a page people skim and misunderstand.',
        'We take one ugly two-page report and improve it step by step, using only what a word processor can do.',
        'Ten short lessons. You can finish it in a weekend.',
    ),
    'learn'       => array(
        'Choose one typeface and stay with it',
        'Set a comfortable size and line length',
        'Space lines and paragraphs so text breathes',
        'Align text for easy reading',
        'Show emphasis without shouting',
        'Lay out tables of numbers that can be compared',
    ),
    'closing'     => array(
        'Print the page. Problems hide on a screen and show on paper.',
        'Squint at it. What still stands out is what the reader will see first.',
        'When in doubt, add space and remove a style.',
    ),
    'files'       => array(
        'type-rules.pdf' => array(
            'Ten rules that fix most documents',
            '',
            '1. One typeface.',
            '2. Body text at 10 to 12 points.',
            '3. Lines of 50 to 75 characters.',
            '4. Line spacing about 1.4.',
            '5. Space between paragraphs, no indents.',
            '6. Left aligned, ragged right.',
            '7. Bold for the few things that must be found.',
            '8. Three heading sizes at most.',
            '9. Numbers right aligned in tables.',
            '10. Generous margins.',
        ),
    ),
    'sections'    => array(
        array('Reading comes first', 0, array(
            array('Welcome and the ugly report', 3, 'What the course covers and the two-page report we will repair.', 'Print a recent document of your own and mark what is hard to read.', array('preview' => true, 'video' => 'laundromat')),
            array('Choosing one typeface', 8, 'A plain, well-made typeface with a real bold and italic is all a document needs. The ones that came with your computer are fine.', 'Set the report in three typefaces and choose one.', array('preview' => true, 'files' => array('type-rules.pdf'))),
            array('Size and line length', 8, 'Lines of 50 to 75 characters are easiest to read. Change the margins or the size until a line holds about twelve words.', 'Count the characters in a line of the report and adjust it.'),
        )),
        array('Spacing', 0, array(
            array('Line spacing', 7, 'Lines set too tight make the eye skip; too loose and the paragraph falls apart. About 1.4 times the type size suits most text.', 'Set line spacing on the report and compare three values in print.'),
            array('Space between paragraphs', 6, 'A gap of about half a line between paragraphs, or an indent, never both. Headings sit closer to what follows than to what came before.', 'Fix the paragraph and heading spacing on page one.'),
            array('Alignment', 6, 'Left aligned text has even word spaces and a clear starting edge. Justified text in a narrow column leaves rivers of white.', 'Left align the report and look for what improved.'),
        )),
        array('Emphasis', 0, array(
            array('Bold, italic and nothing else', 7, 'Bold finds, italic stresses. Underline, capitals and colour used for emphasis mostly make a page look anxious.', 'Remove every underline and capitalised sentence from the report.'),
            array('Headings that step down', 8, 'Three levels, each clearly smaller than the last, in the same typeface. Size and space do the work.', 'Set three heading styles and apply them through the report.'),
            array('Numbers and tables', 8, 'Right align numbers so the digits line up, drop most of the borders and give the rows room.', 'Rebuild the report\'s budget table.'),
            array('A one-page document makeover', 10, 'The whole method on a new document, from typeface to table, in ten minutes.', 'Make over one page of your own and print before and after.'),
            array('quiz', 'Quiz: readable documents', array(
                array('How many typefaces does a document need?', array('*One', 'Three', 'One for each heading')),
                array('What line length is easiest to read?', array('*50 to 75 characters', '20 to 30 characters', 'As long as the page allows')),
                array('Numbers in a table should be right aligned.', array('*True', 'False')),
                array('Which are good ways to show emphasis?', array('*Bold', '*Italic', 'Underlined capitals')),
                array('Between paragraphs use…', array('*A gap or an indent, never both', 'A gap and an indent', 'A page break')),
            )),
        )),
    ),
);
