<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

return array(
    'key'         => 'spanish-a1',
    'title'       => 'Spanish for Travellers (A1)',
    'category'    => 'Languages',
    'teacher'     => 'Lucía Herrera',
    'price'       => 0,
    'certificate' => true,
    'summary'     => 'The Spanish you need for a week away: greetings, directions, food, shopping and asking for help. No grammar tables, just phrases you will say out loud.',
    'about'       => array(
        'This is a course for people with a trip booked and no Spanish. Each lesson gives you a handful of phrases, shows where the stress falls and has you say them before you move on.',
        'We follow one traveller through four days in Madrid: the airport, the hotel, a restaurant, a pharmacy. You learn the lines for each place in the order you will need them.',
        'It is free. Sign in, enrol with one click and start with the first lesson.',
    ),
    'learn'       => array(
        'Greet people and be polite from the first minute',
        'Ask the way and understand the answer',
        'Buy tickets and check in to a hotel',
        'Read a menu, order and pay',
        'Ask prices, sizes and colours in a shop',
        'Explain a problem and ask for help',
    ),
    'closing'     => array(
        'Say each phrase out loud three times before the next lesson. Reading it is not the same.',
        'Write today\'s phrases on a card and keep it in your pocket this week.',
        'Do not worry about the accent yet. Being understood comes first.',
    ),
    'files'       => array(
        'travel-phrases.pdf' => array(
            'Spanish for Travellers: the pocket list',
            '',
            'Hola / Buenos dias / Buenas tardes      Hello / Good morning / Good afternoon',
            'Por favor / Gracias / De nada           Please / Thank you / You are welcome',
            'Perdon / Lo siento                      Excuse me / I am sorry',
            'Donde esta...?                          Where is...?',
            'Cuanto cuesta?                          How much is it?',
            'La cuenta, por favor                    The bill, please',
            'No entiendo. Mas despacio, por favor    I do not understand. Slower, please',
        ),
        'menu-words.txt' => array(
            'Menu words',
            '',
            'entrantes - starters',
            'plato principal - main course',
            'postre - dessert',
            'pollo - chicken, ternera - beef, pescado - fish',
            'sin gluten - without gluten',
            'soy alergico a... - I am allergic to...',
        ),
    ),
    'sections'    => array(
        array('First words', 0, array(
            array('Welcome and how to practise', 3, 'How the course works and why you will be asked to speak in every lesson. Ten minutes a day beats an hour on Sunday.', 'Say "Hola, buenos días" out loud, twice, right now.', array('preview' => true, 'video' => 'bunny')),
            array('Sounds and the alphabet', 8, 'Spanish is said the way it is written, which makes it kinder than English. Five vowel sounds, a rolled r and the letter ñ are most of what you need.', 'Spell your first name out loud using the Spanish letter names.', array('preview' => true)),
            array('Hello, goodbye and thank you', 7, 'Buenos días until lunch, buenas tardes until dark, buenas noches after. Gracias and de nada will be the two words you use most.', 'Greet three imaginary people: at 9 in the morning, 4 in the afternoon and 10 at night.', array('files' => array('travel-phrases.pdf'))),
            array('Numbers 1 to 100', 9, 'Prices, platforms and room numbers all need numbers. Learn 1 to 15 by heart and the rest follow a pattern.', 'Read these prices aloud: 4, 12, 27, 45, 99.'),
            array('Please, sorry and excuse me', 6, 'Por favor goes at the end of almost anything. Perdón gets attention, lo siento says you are sorry.', 'Ask for a coffee and a glass of water, politely.'),
        )),
        array('Getting around', 0, array(
            array('Where is…?', 8, '¿Dónde está…? plus a place is the most useful question on a trip. The answer will usually come with a pointed hand, which helps.', 'Ask where the station, the toilet and the pharmacy are.'),
            array('Buying a ticket', 8, 'Un billete para Toledo, por favor. One way is ida, return is ida y vuelta.', 'Buy two return tickets to Segovia for tomorrow.'),
            array('Left, right, straight on', 7, 'A la izquierda, a la derecha, todo recto. Listen for the first of these words and ignore the rest.', 'Give directions from your front door to the nearest shop.'),
            array('Taxis and buses', 7, 'Tell a driver where you are going and ask how much it will be before you set off. On a bus, ask which stop is yours.', 'Tell a taxi driver to take you to the airport and ask the price.'),
            array('Checking in at a hotel', 9, 'Tengo una reserva a nombre de… is the line that opens the conversation. Then come the passport, the key and the breakfast time.', 'Check in under your own name and ask what time breakfast is.'),
            array('quiz', 'Quiz: getting around', array(
                array('How do you say "Where is the station?"', array('*¿Dónde está la estación?', '¿Cuánto cuesta la estación?', '¿Qué hora es la estación?')),
                array('"A la derecha" means "to the left".', array('True', '*False')),
                array('What is a return ticket?', array('Un billete de ida', '*Un billete de ida y vuelta', 'Una reserva')),
                array('Which greeting do you use at 10 in the morning?', array('*Buenos días', 'Buenas noches', 'Buenas tardes')),
                array('"Todo recto" means…', array('*Straight on', 'Turn round', 'Stop here')),
            )),
        )),
        array('Eating and drinking', 0, array(
            array('Reading a menu', 8, 'Most menus have the same four parts. Learn twenty food words and you can read nearly all of them.', 'Open menu-words.txt and pick a starter, a main course and a dessert.', array('files' => array('menu-words.txt'))),
            array('Ordering food', 9, 'Para mí… and then the dish is all you need. Para compartir means to share.', 'Order for two people, with one dish to share.'),
            array('Ordering drinks', 6, 'Una caña is a small beer, un tinto a glass of red, agua con gas is sparkling water. Coffee has its own small vocabulary.', 'Order a white coffee and a sparkling water.'),
            array('Asking for the bill', 5, 'La cuenta, por favor. You will usually have to ask; bringing it unasked is thought rude.', 'Ask for the bill and whether you can pay by card.'),
            array('Allergies and special requests', 7, 'Soy alérgico a… or sin… before the thing you cannot eat. Say it early and say it twice.', 'Tell a waiter you cannot eat nuts and ask what is safe.'),
        )),
        array('Shopping and help', 0, array(
            array('How much is it?', 6, '¿Cuánto cuesta? for one thing, ¿cuánto cuestan? for several. Listen for the number, then the word euros.', 'Ask the price of a postcard and of three stamps.'),
            array('Sizes and colours', 8, 'Más grande, más pequeño and a short list of colours cover most clothes shopping.', 'Ask for the same shirt in a larger size and in blue.'),
            array('At the pharmacy', 8, 'Me duele… plus the part that hurts. Pharmacists in Spain can advise on small things without a doctor.', 'Say that your head hurts and ask for something for it.'),
            array('When something goes wrong', 9, 'He perdido… means I have lost. Necesito ayuda means I need help. Keep both ready.', 'Explain that you have lost your phone and ask where the police station is.'),
            array('A day in Madrid: putting it together', 12, 'One long role play that uses a line from every lesson, from the hotel desk in the morning to the bill at night.', 'Go through the whole day out loud without looking at your notes.'),
            array('quiz', 'Quiz: food, shops and help', array(
                array('How do you ask for the bill?', array('*La cuenta, por favor', 'El menú, por favor', 'Una mesa, por favor')),
                array('"Sin gluten" means…', array('*Without gluten', 'With gluten', 'More gluten')),
                array('Which of these ask a price?', array('*¿Cuánto cuesta?', '*¿Cuánto cuestan?', '¿Dónde está?')),
                array('"He perdido mi pasaporte" means "I have found my passport".', array('True', '*False')),
                array('What would you say at a pharmacy with a headache?', array('*Me duele la cabeza', 'Tengo una reserva', 'Todo recto')),
            )),
        )),
    ),
);
