<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

return array(
    'key'         => 'brand',
    'title'       => 'Brand Identity Fundamentals',
    'category'    => 'Design',
    'teacher'     => 'Mei Lin Chen',
    'price'       => 69,
    'certificate' => true,
    'summary'     => 'Build a small, complete identity: a position, a voice, a logo, colours, type and a one-page guide someone else can follow.',
    'about'       => array(
        'A brand is what people expect from you. A logo is only the part of it that fits on a sticker. This course works from the expectation down to the files.',
        'You will make an identity for one made-up business, a neighbourhood bakery, and can run the same steps on your own project beside it.',
        'No drawing skill is needed. You need paper, a pen and any design tool you are comfortable in.',
    ),
    'learn'       => array(
        'Write a one-sentence position for a business',
        'Set a tone of voice with examples',
        'Sketch and refine a wordmark and a symbol',
        'Choose a palette that passes contrast checks',
        'Pair two typefaces and set their sizes',
        'Hand over a one-page guideline and tidy files',
    ),
    'closing'     => array(
        'Pin today\'s work on a wall. Tomorrow you will see at once what does not belong.',
        'Show it to one person who is not a designer and listen to the first thing they say.',
        'Keep every sketch. The rejected ones explain the chosen one.',
    ),
    'files'       => array(
        'positioning-worksheet.txt' => array(
            'Positioning in one sentence',
            '',
            'For ______ (who it is for)',
            'who ______ (what they need),',
            '______ (the name) is a ______ (what kind of thing)',
            'that ______ (the one thing it does better).',
            '',
            'Read it aloud. If you would not say it to a customer, write it again.',
        ),
        'guideline-template.pdf' => array(
            'One-page brand guideline',
            '',
            '1. Who we are, in one sentence',
            '2. Logo: the main version, the small version, clear space',
            '3. Colours: three, with their codes and what each is for',
            '4. Type: one for headings, one for text, with sizes',
            '5. Voice: three words, with a do and a do not for each',
            '6. One example laid out correctly',
        ),
    ),
    'sections'    => array(
        array('What a brand is', 0, array(
            array('Welcome and the bakery brief', 4, 'What we will make, in what order, and the brief for the bakery we use as our example.', 'Read the brief and underline the three words that matter most.', array('preview' => true, 'video' => 'laundromat')),
            array('Brand versus logo', 7, 'People recognise a business by many small things that agree with each other. The logo is one of them and rarely the most important.', 'Name a shop you like and list five things about it that are not its logo.', array('preview' => true)),
            array('Who it is for', 9, 'An identity for everyone is an identity for no one. Describe one real customer and design for that person.', 'Write six lines about the bakery\'s most regular customer.'),
            array('One-sentence positioning', 10, 'Who it is for, what they need and the one thing you do better. Everything later is checked against this sentence.', 'Fill in the worksheet for the bakery.', array('files' => array('positioning-worksheet.txt'))),
        )),
        array('Voice and name', 0, array(
            array('Tone of voice', 9, 'Three words describe how the brand speaks, and each needs an example to mean anything. "Warm" is empty until you show a warm sentence.', 'Pick three words and write a do and a do not for each.'),
            array('Naming', 10, 'A good name is easy to say, easy to spell and free to use. Make a long list before you fall for one.', 'Write thirty names for the bakery in ten minutes, then cross out twenty-five.'),
            array('Taglines', 7, 'A tagline says what the name cannot. If the name already explains the business, you may not need one.', 'Write five taglines and read each aloud after the name.'),
            array('Words to avoid', 6, 'Every field has words so worn they mean nothing: artisan, passion, solutions. A short ban list sharpens everything else.', 'List ten words the bakery will never use.'),
            array('quiz', 'Quiz: position and voice', array(
                array('What is a brand?', array('*What people expect from a business', 'Only its logo', 'Its price list')),
                array('A positioning sentence says who the business is for.', array('*True', 'False')),
                array('What makes a tone-of-voice word useful?', array('*An example of it in a sentence', 'Printing it larger', 'Translating it')),
                array('A good name is…', array('*Easy to say', '*Easy to spell', '*Free to use', 'As long as possible')),
            )),
        )),
        array('The logo', 0, array(
            array('Sketching by hand', 10, 'Paper is faster than any software and does not let you fuss with colour too early. Aim for quantity; quality comes from choosing.', 'Fill two pages with small sketches without lifting your judgement.'),
            array('Wordmarks', 10, 'A wordmark is the name set in type with one or two deliberate changes. Most small businesses need nothing more.', 'Set the bakery name in five typefaces and adjust the spacing of the best one.'),
            array('Symbols', 10, 'A symbol earns its place when the name is long or the space is tiny. It should work in one colour and one centimetre.', 'Draw three symbols for the bakery using only circles and straight lines.'),
            array('Testing at small sizes', 7, 'Shrink it to the size of a browser tab icon and print it in black. What survives is your logo.', 'Print your logo at 16, 32 and 64 pixels and mark what breaks.'),
        )),
        array('Colour and type', 0, array(
            array('Choosing a palette', 10, 'One main colour, one for text and one accent is enough. Pick them from the world the business lives in, not from a trend list.', 'Build a three-colour palette from a photograph of bread.'),
            array('Contrast and accessibility', 8, 'Text must be readable by people with tired eyes on bad screens. A contrast checker gives you a number; 4.5 to 1 is the floor for body text.', 'Check every pair in your palette and fix the ones that fail.'),
            array('Picking typefaces', 9, 'Choose for the longest text first, because that is where a bad choice hurts. Look at the numbers and the lower-case a and g.', 'Set one paragraph in four typefaces and choose with your eyes half closed.'),
            array('Pairing type', 8, 'Two typefaces should differ clearly or not at all. A heading face and a text face, with set sizes, is a complete system.', 'Pair a heading face with your text face and set three sizes.'),
        )),
        array('The system', 0, array(
            array('Layout grids', 9, 'A grid is a few invisible lines everything hangs from. It is why two pages made by different people look related.', 'Draw a four-column grid and lay out the bakery\'s menu on it.'),
            array('Imagery', 8, 'Photographs and illustrations carry more of the brand than the logo does. Decide on light, colour and distance, and write it down.', 'Collect six pictures that fit and three that do not, and say why.'),
            array('The one-page guideline', 12, 'A guideline nobody reads protects nothing. One page with the logo, colours, type, voice and one correct example gets used.', 'Fill in the template for the bakery.', array('files' => array('guideline-template.pdf'))),
            array('Handing over files', 6, 'Name files so a stranger can find the right one: logo, version, colour, format. Send vector and PNG, light and dark.', 'Export and name the bakery\'s logo set.'),
            array('quiz', 'Quiz: logo, colour and system', array(
                array('What is the lowest contrast ratio for body text?', array('*4.5 to 1', '2 to 1', '1 to 1')),
                array('A logo should still work in one colour.', array('*True', 'False')),
                array('Why keep a guideline to one page?', array('*So that people use it', 'To save paper', 'Because fonts are large')),
                array('Which files belong in a logo hand-over?', array('*A vector version', '*A PNG version', '*A version for dark backgrounds', 'Your sketches')),
            )),
        )),
    ),
);
