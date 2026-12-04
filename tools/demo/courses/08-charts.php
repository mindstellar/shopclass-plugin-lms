<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

return array(
    'key'         => 'charts',
    'title'       => 'Charts That Tell a Story',
    'category'    => 'Data and spreadsheets',
    'teacher'     => 'Priya Raman',
    'price'       => 29,
    'certificate' => true,
    'summary'     => 'Turn a table into a chart someone understands in five seconds. Choosing, cleaning and labelling, with a one-page report at the end.',
    'about'       => array(
        'Most charts fail because they show the data and not the point. This short course is about deciding the point first and removing everything that does not help it.',
        'We redraw the same six bad charts, one lesson at a time, using a year of sales from a small café.',
        'Any spreadsheet program will do. If you have taken Spreadsheets for Everyday Work, this is the next step.',
    ),
    'learn'       => array(
        'Start from the question the reader is asking',
        'Pick a chart type that fits the comparison',
        'Strip away gridlines, borders and effects',
        'Use colour for one job only',
        'Write a title that states the finding',
        'Lay out an honest one-page report',
    ),
    'closing'     => array(
        'Show the chart to someone for five seconds, hide it and ask what it said.',
        'If you need a legend, try labelling the lines directly first.',
        'Keep the before and after side by side. The difference is the lesson.',
    ),
    'files'       => array(
        'cafe-year.csv' => array(
            'month,coffee,food,other',
            'Jan,4120,1980,310',
            'Feb,3980,2050,280',
            'Mar,4510,2240,330',
            'Apr,4890,2610,350',
            'May,5230,2890,420',
            'Jun,5610,3120,460',
            'Jul,5480,3300,510',
            'Aug,5120,3180,490',
            'Sep,4950,2760,400',
            'Oct,4700,2540,360',
            'Nov,4380,2300,340',
            'Dec,4820,2710,520',
        ),
        'chart-chooser.pdf' => array(
            'Which chart?',
            '',
            'Change over time        line',
            'Compare a few things    bars, sorted',
            'Parts of one whole      one stacked bar, or just the numbers',
            'Two measures together   scatter',
            'One number that matters write the number, large',
        ),
    ),
    'sections'    => array(
        array('Start with the question', 0, array(
            array('Welcome and six bad charts', 3, 'What the course covers and a look at the six charts we will repair.', 'Pick the worst of the six and write down what it is trying to say.', array('preview' => true, 'video' => 'bunny')),
            array('What is the reader asking?', 7, 'A chart answers one question for one reader. Write the question as a sentence before you touch the data.', 'Write the question behind each of the six charts.', array('preview' => true)),
            array('Choosing the chart', 9, 'Time wants a line, a comparison wants sorted bars and a single number wants to be written large. The chooser covers nine cases out of ten.', 'Open cafe-year.csv and choose a chart for three different questions.', array('files' => array('cafe-year.csv', 'chart-chooser.pdf'))),
        )),
        array('Make it clear', 0, array(
            array('Remove what is not data', 8, 'Gridlines, borders, shadows and backgrounds compete with the data for attention. Delete them one by one until something useful goes missing, then put that one back.', 'Strip the default chart down to its lines and axes.'),
            array('Colour with one job', 8, 'Grey for everything, one colour for the thing you are talking about. If colour means two things at once it means nothing.', 'Redraw the monthly chart with only food sales in colour.'),
            array('Titles that state the point', 6, 'Not "Sales by month" but "Food sales rose every month to July". The reader should not have to work out the finding.', 'Rewrite the titles of your three charts as findings.'),
            array('Labels instead of legends', 7, 'A label at the end of a line saves the eye a trip to the legend and back. Label the few points that matter and leave the rest bare.', 'Replace the legend on the line chart with direct labels.'),
        )),
        array('Make it honest', 0, array(
            array('Axes that start at zero', 7, 'A bar\'s length is its meaning, so bar charts start at zero. Lines may start elsewhere if you say so.', 'Find the truncated axis in the sample report and redraw it.'),
            array('Comparing like with like', 8, 'Compare the same month across years, the same price base, the same number of days. An unfair comparison is the commonest way a chart misleads.', 'Fix the chart that compares a full year with a part year.'),
            array('Small multiples', 8, 'Six small charts with the same axes are easier to read than one chart with six lines.', 'Draw coffee, food and other as three small charts in a row.'),
            array('Your one-page report', 12, 'One headline number, two charts and three sentences. Lay it out so the eye goes from the finding to the evidence.', 'Build the café\'s year on one page.'),
            array('quiz', 'Quiz: clear and honest charts', array(
                array('What should you write before making a chart?', array('*The question it answers', 'The legend', 'The file name')),
                array('Bar charts should start at zero.', array('*True', 'False')),
                array('Which chart suits change over time?', array('*A line', 'A pie', 'A single stacked bar')),
                array('What is the job of colour in a chart?', array('*To mark the one thing you are talking about', 'To make every series different', 'To fill the background')),
                array('Which title states a finding?', array('*Food sales rose every month to July', 'Sales by month', 'Chart 3')),
            )),
        )),
    ),
);
