<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/*
 * The school: its topics, teachers, home page and settings. Photos are named without their folder;
 * the seed uses one only when the file is in the photos folder.
 */
return array(
    'school'     => 'Fernhill Academy (demo)',
    'signed_by'  => 'Helen Marsh',
    'signer'     => 'Director, Fernhill Academy (demo)',
    'notice'     => 'Demo site. Fernhill Academy, its teachers, courses, prices and reviews are examples.',
    'footer'     => 'Short, practical courses taught by six teachers. A demo school.',
    'categories' => array('Data and spreadsheets', 'Design', 'Photography', 'Languages', 'Business', 'Web development'),
    'hero'       => array(
        'title'     => 'Practical courses, taught by people who *do the work.*',
        'text'      => 'Spreadsheets, Spanish, photography, design and more. Short lessons, practice files and a certificate when you finish.',
        'image'     => 'hero.jpg',
        'image_alt' => 'A woman at a table at home, working on a laptop',
    ),
    'featured'      => array('spreadsheets', 'brand', 'spanish-a1', 'photo'),
    'featured_text' => 'Four courses students start with most often.',
    'teachers_text' => 'Six people who do this work for a living and teach it in plain words.',
    'teachers'   => array(
        array(
            'name'  => 'Priya Raman',
            'line'  => 'Spreadsheets and data',
            'about' => 'Priya has built budgets and reports for small businesses for twelve years. She teaches the way she wishes she had been taught: one idea at a time, with a real sheet open.',
            'photo' => 't-priya.jpg',
        ),
        array(
            'name'  => 'Tomás Ortega',
            'line'  => 'SQL and web development',
            'about' => 'Tomás has worked as a developer and data analyst for fifteen years. He believes anyone who can write a shopping list can write a query, and sets out to prove it.',
            'photo' => 't-tomas.jpg',
        ),
        array(
            'name'  => 'Ana Lindqvist',
            'line'  => 'Photography',
            'about' => 'Ana photographs people and places for magazines. Her lessons are short walks with one thing to notice, because that is how she learned.',
            'photo' => 't-ana.jpg',
        ),
        array(
            'name'  => 'Lucía Herrera',
            'line'  => 'Spanish',
            'about' => 'Lucía has taught Spanish to adults in Madrid and online for ten years. Her students speak in the first lesson and are not corrected until the second.',
            'photo' => 't-lucia.jpg',
        ),
        array(
            'name'  => 'David Mensah',
            'line'  => 'Bookkeeping and speaking',
            'about' => 'David ran a shop for nine years before he began to train other owners. He teaches the two things he found hardest: the books, and standing up to talk.',
            'photo' => 't-david.jpg',
        ),
        array(
            'name'  => 'Mei Lin Chen',
            'line'  => 'Design',
            'about' => 'Mei Lin designs identities for small businesses. She teaches design as a set of decisions anyone can make, with reasons you can say out loud.',
            'photo' => 't-mei.jpg',
        ),
    ),
);
