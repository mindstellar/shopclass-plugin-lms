<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

return array(
    'key'         => 'html',
    'title'       => 'HTML and CSS from Zero',
    'category'    => 'Web development',
    'teacher'     => 'Tomás Ortega',
    'price'       => 0,
    'certificate' => false,
    'summary'     => 'Write a real web page by hand and put it online. Structure with HTML, style with CSS, and a layout that works on a phone.',
    'about'       => array(
        'Every website, however large, arrives in your browser as HTML and CSS. Learning to write them by hand is the fastest way to understand everything built on top.',
        'You will build one page, a small site for a walking club, and improve it in every lesson until it is something you would show people.',
        'All you need is a text editor and a browser. The course is free.',
    ),
    'learn'       => array(
        'Write a valid HTML page from an empty file',
        'Mark up text, links, images, lists and forms',
        'Style with selectors, colour, type and spacing',
        'Lay out a page with flexbox and grid',
        'Make it work on a phone first',
        'Check accessibility and publish it',
    ),
    'closing'     => array(
        'Save, switch to the browser, reload. Do that after every line until it is a habit.',
        'When something breaks, look for the tag you forgot to close.',
        'Keep each lesson\'s file. Seeing your first page again in a month is the best motivation.',
    ),
    'files'       => array(
        'first-page-checklist.txt' => array(
            'First page checklist',
            '',
            '1. The file name ends in .html and has no spaces.',
            '2. The first line is the doctype.',
            '3. The html tag says which language the page is in.',
            '4. The head has a charset, a viewport line and a title.',
            '5. The body has one h1.',
            '6. Every tag you opened is closed.',
        ),
        'css-cheatsheet.pdf' => array(
            'CSS you will use every day',
            '',
            'color, background        text and fill colour',
            'font-family, font-size   which type and how big',
            'margin                   space outside the box',
            'padding                  space inside the box',
            'display: flex            children in a row or column',
            'display: grid            children in rows and columns',
            'gap                      space between children',
        ),
    ),
    'sections'    => array(
        array('A page from nothing', 0, array(
            array('Welcome and your tools', 3, 'What you will build and the two programs you need: a text editor and a browser.', 'Install an editor and make an empty folder for the course.', array('preview' => true, 'video' => 'dream')),
            array('Your first HTML file', 8, 'A web page is a text file whose name ends in .html. Tags in angle brackets tell the browser what each piece of text is.', 'Write index.html with a heading and one paragraph, then tick off first-page-checklist.txt.', array('preview' => true, 'files' => array('first-page-checklist.txt'))),
            array('Headings and paragraphs', 7, 'One h1 says what the page is about, h2 to h4 divide it and p holds the text. Choose a tag for what the text is, not how it looks.', 'Add three sections to the club page, each with a heading and a paragraph.'),
            array('Links', 7, 'A link is an a tag with an href. Links to your own pages are short; links to other sites start with https.', 'Link the club page to a map and to a second page about routes.'),
            array('Images', 8, 'An img tag needs a file and an alt text that says what it shows. Width and height stop the page jumping while it loads.', 'Add a photo of a hill with a useful alt text.'),
            array('quiz', 'Quiz: first HTML', array(
                array('How many h1 headings should a page have?', array('*One', 'As many as you like', 'None')),
                array('What does the alt text of an image do?', array('*Says what the image shows', 'Sets its size', 'Makes it load faster')),
                array('A web page is a text file.', array('*True', 'False')),
                array('Which attribute holds a link\'s address?', array('*href', 'alt', 'src')),
            )),
        )),
        array('Structure', 0, array(
            array('Lists', 6, 'ul for a list where order does not matter, ol where it does. Menus are lists of links.', 'Turn the club\'s kit list into a ul and the route steps into an ol.'),
            array('Sections and landmarks', 8, 'header, nav, main and footer tell browsers and screen readers what each part of the page is for.', 'Wrap the club page in the four landmarks.'),
            array('Tables for data', 8, 'A table is for data with rows and columns, such as a walk timetable. It is never for layout.', 'Make a table of the next four walks: date, route, distance.'),
            array('Forms: inputs and labels', 10, 'Every input needs a label joined to it. The type of an input decides which keyboard a phone shows.', 'Build a sign-up form with name, e-mail and a choice of walk.'),
            array('Checking your page', 6, 'A validator reads your HTML and lists the mistakes. Fix them from the top; one missing tag causes many errors.', 'Validate your page and get the list down to zero.'),
        )),
        array('Style', 0, array(
            array('Your first style sheet', 8, 'CSS lives in its own file, linked from the head. A rule names what to style and how.', 'Make style.css, link it and change the page background.', array('files' => array('css-cheatsheet.pdf'))),
            array('Selectors', 9, 'A selector picks elements by tag, by class or by where they sit. Classes are the ones you will use most.', 'Give the walk cards a class and style only them.'),
            array('Colour and fonts', 9, 'Set colours once as variables and use them everywhere. A system font stack loads instantly and looks at home on every device.', 'Define four colour variables and use them for text, background, links and rules.'),
            array('The box model', 10, 'Every element is a box: content, padding, border, margin. Most layout puzzles are a box that is bigger than you thought.', 'Give a card padding, a border and a margin, and inspect it in the browser tools.'),
            array('Spacing that feels right', 8, 'Pick a small scale of spaces and stick to it. More space between groups than inside them tells the eye what belongs together.', 'Replace every spacing value on the page with one of five steps.'),
            array('quiz', 'Quiz: CSS basics', array(
                array('Which part of the box is outside the border?', array('*Margin', 'Padding', 'Content')),
                array('A class selector starts with…', array('*A dot', 'A hash', 'A dollar sign')),
                array('CSS is best kept in its own file.', array('*True', 'False')),
                array('Why use colour variables?', array('*One change updates the whole page', 'They load faster than colours', 'Browsers need them')),
            )),
        )),
        array('Layout', 0, array(
            array('Flexbox in one direction', 11, 'Flexbox lines children up in a row or a column and shares out the space between them. It is the tool for bars, rows and centring.', 'Put the logo and menu in one row with the menu pushed to the right.'),
            array('Grid for pages', 12, 'Grid places children in rows and columns at once. One line can make cards wrap to as many columns as fit.', 'Lay the walk cards out in a grid that goes from one to three columns.'),
            array('A navigation bar', 9, 'A nav is a list of links laid out with flexbox, with a clear mark on the page you are on.', 'Build the club\'s navigation and mark the current page.'),
            array('Cards', 8, 'A card groups a picture, a title and a line of text. Make the whole card one link so it is easy to tap.', 'Turn each walk into a card with a photo.'),
            array('Small screens first', 10, 'Write the phone layout first and add columns as the screen grows. It is less CSS and fewer surprises.', 'Check the page at 360 pixels wide and fix anything that scrolls sideways.'),
        )),
        array('Finishing', 0, array(
            array('Dark mode with variables', 8, 'Because the colours are variables, dark mode is a second set of values inside one media query.', 'Add a dark colour set and test it with your system setting.'),
            array('Accessibility checks', 9, 'Use the page with the keyboard only, check contrast and read it with a screen reader for two minutes. Most problems show up at once.', 'Tab through the page and fix the first thing you cannot reach.'),
            array('Publishing your page', 8, 'A static page can be hosted free in several places. You upload a folder and get an address.', 'Put the club site online and send the link to one person.'),
            array('Where to go next', 3, 'What to build next, when to learn JavaScript and where to find good reference pages.', 'Pick a real page you use and sketch its layout as boxes.'),
            array('quiz', 'Quiz: layout and finishing', array(
                array('Which layout tool places children in rows and columns at once?', array('*Grid', 'Flexbox', 'Tables')),
                array('"Small screens first" means writing the phone layout first.', array('*True', 'False')),
                array('How is dark mode added when colours are variables?', array('*A second set of values', 'A second HTML file', 'A darker screen')),
                array('Which checks find accessibility problems quickly?', array('*Using only the keyboard', '*Checking contrast', 'Making the text smaller')),
            )),
        )),
    ),
);
