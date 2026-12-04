<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

return array(
    'key'         => 'spanish-a2',
    'title'       => 'Conversational Spanish (A2)',
    'category'    => 'Languages',
    'teacher'     => 'Lucía Herrera',
    'price'       => 45,
    'certificate' => true,
    'summary'     => 'Move from phrases to conversation. Talk about yesterday, tomorrow and what you think, and keep going when you do not know a word.',
    'about'       => array(
        'After the first hundred phrases comes the hard part: saying something nobody taught you. This course gives you the three tenses and the small words that hold a conversation together.',
        'Each section ends with a ten-minute conversation to have with a friend, a tutor or the recording.',
        'You should know the basics first. Spanish for Travellers (A1) is free and covers them. A new section opens each week.',
    ),
    'learn'       => array(
        'Talk about your day and what you like',
        'Tell a short story in the past',
        'Say what used to happen and what will',
        'Invite, accept and refuse politely',
        'Give an opinion and disagree kindly',
        'Keep a conversation going for ten minutes',
    ),
    'closing'     => array(
        'Say it wrong and keep going. Stopping to fix every mistake is how conversations die.',
        'Record yourself answering the lesson\'s question and listen once.',
        'Find one person to practise with this week, even for five minutes.',
    ),
    'files'       => array(
        'past-tense-table.pdf' => array(
            'The preterite in one table',
            '',
            '          hablar     comer     vivir',
            'yo        hable      comi      vivi',
            'tu        hablaste   comiste   viviste',
            'el/ella   hablo      comio     vivio',
            'nosotros  hablamos   comimos   vivimos',
            'ellos     hablaron   comieron  vivieron',
            '',
            'Irregular: fui (I went / was), hice (I did), tuve (I had), estuve (I was)',
        ),
        'conversation-cards.txt' => array(
            'Conversation cards',
            '',
            'Que hiciste el fin de semana?  - What did you do at the weekend?',
            'Que te gusta hacer?            - What do you like doing?',
            'Que vas a hacer manana?        - What are you going to do tomorrow?',
            'Que opinas de...?              - What do you think of...?',
            'Puedes repetir, por favor?     - Can you repeat that, please?',
        ),
    ),
    'sections'    => array(
        array('Catching up', 0, array(
            array('Welcome and how to practise speaking', 3, 'How the course works, what you should already know and how to use the conversation at the end of each section.', 'Introduce yourself aloud for one minute without notes.', array('preview' => true, 'video' => 'dream')),
            array('What A1 left you with', 7, 'A quick tour of the present tense, questions and the phrases you already have. Nothing new, just dusted off.', 'Answer five questions about yourself in full sentences.', array('preview' => true)),
            array('Talking about your day', 9, 'Reflexive verbs carry the daily routine: me levanto, me ducho, me acuesto. Add a time and you have a sentence.', 'Describe a normal Tuesday from waking to sleeping.', array('files' => array('conversation-cards.txt'))),
            array('Likes and dislikes', 8, 'Me gusta is built backwards from English: the thing pleases me. Me encanta and no me gusta nada give you a full range.', 'Say three things you love, three you like and three you cannot stand.'),
            array('Making plans', 8, '¿Quedamos…? is how friends arrange to meet. A day, a time and a place complete the plan.', 'Arrange to meet someone for coffee on Saturday.'),
            array('quiz', 'Quiz: catching up', array(
                array('"Me levanto a las siete" means…', array('*I get up at seven', 'I go to bed at seven', 'I eat at seven')),
                array('In "me gusta el café", what is the subject?', array('*El café', 'Me', 'Gusta')),
                array('"¿Quedamos el sábado?" suggests meeting on Saturday.', array('*True', 'False')),
                array('Which is stronger than "me gusta"?', array('*Me encanta', 'No me gusta', 'Me da igual')),
            )),
        )),
        array('The past', 0, array(
            array('Yesterday: the preterite', 11, 'The preterite is for things that happened once and finished. Three sets of endings cover the regular verbs.', 'Say five things you did yesterday.', array('files' => array('past-tense-table.pdf'))),
            array('Irregular pasts you need', 10, 'Fui, hice, tuve, estuve, dije. A handful of irregular verbs do most of the talking, so learn them as words, not as rules.', 'Tell someone where you went and what you did last summer.'),
            array('Used to: the imperfect', 10, 'The imperfect is for how things were and what you used to do. Its endings are the kindest in Spanish.', 'Describe the house you lived in as a child.'),
            array('Telling a short story', 11, 'The imperfect sets the scene and the preterite says what happened. "It was raining when the bus arrived" uses one of each.', 'Tell a two-minute story about a journey that went wrong.'),
            array('Last weekend', 8, 'A full conversation about the weekend, with the questions people really ask.', 'Ask and answer the weekend questions with a partner or the recording.'),
        )),
        array('Out and about', 7, array(
            array('On the phone', 8, 'No faces, no hands, only words. A few set phrases open and close a call and buy you time in between.', 'Phone a restaurant, in role play, and book a table for four.'),
            array('Invitations', 8, '¿Te apetece…? invites, me encantaría accepts and lo siento, no puedo refuses without offence.', 'Invite someone to dinner, and refuse an invitation kindly.'),
            array('Giving opinions politely', 9, 'Creo que, me parece que, para mí. Starting with one of these turns a flat statement into a conversation.', 'Give your opinion of three films in two sentences each.'),
            array('Agreeing and disagreeing', 8, 'Estoy de acuerdo, and the softer no estoy tan seguro. Disagreeing well keeps people talking.', 'Disagree with three statements without saying "no".'),
            array('At a friend\'s house', 9, 'Arriving, complimenting, offering help, leaving. The small rituals that make a guest welcome.', 'Role play arriving at a dinner and leaving at the end.'),
            array('quiz', 'Quiz: the past and opinions', array(
                array('Which tense is for something that happened once and finished?', array('*The preterite', 'The imperfect', 'The present')),
                array('"Fui" can mean both "I went" and "I was".', array('*True', 'False')),
                array('Which phrases introduce an opinion?', array('*Creo que', '*Me parece que', 'Quedamos')),
                array('"Vivía en Sevilla" means…', array('*I used to live in Seville', 'I will live in Seville', 'I have never lived in Seville')),
                array('How do you refuse an invitation kindly?', array('*Lo siento, no puedo', 'Me encantaría', 'Todo recto')),
            )),
        )),
        array('The future', 14, array(
            array('Going to', 8, 'Voy a plus a verb is the everyday future. If you learn only one future, learn this one.', 'Say five things you are going to do this week.'),
            array('Will', 8, 'The simple future adds endings to the whole verb. It is for predictions and promises more than for plans.', 'Make three predictions about next year.'),
            array('Plans and promises', 8, 'Te prometo que, seguro que, a lo mejor. Small words that say how sure you are.', 'Promise three things and say three things that might happen.'),
            array('Making arrangements', 9, 'Dates, times, places and what happens if it rains. A full arrangement from first idea to "see you there".', 'Arrange a day trip with a friend, start to finish.'),
        )),
        array('Keeping it going', 21, array(
            array('Filler words', 6, 'Pues, bueno, a ver, o sea. Fillers buy time and make you sound less like a textbook.', 'Answer three questions, starting each with a filler.'),
            array('Asking people to slow down', 6, 'Más despacio, por favor, and ¿cómo se dice…? are not failures. They are how you stay in the conversation.', 'Practise interrupting politely to ask for a word.'),
            array('A ten-minute conversation', 14, 'Past, present and future in one long talk, with the cards if you need them.', 'Hold the ten-minute conversation and note where you got stuck.'),
            array('Where to go next', 3, 'What B1 adds, how to find a conversation partner and how to get your certificate.', 'Book your first real conversation.'),
            array('quiz', 'Quiz: future and conversation', array(
                array('"Voy a estudiar" means…', array('*I am going to study', 'I studied', 'I used to study')),
                array('Which words are fillers?', array('*Pues', '*Bueno', 'Gracias')),
                array('"Más despacio, por favor" asks someone to speak more slowly.', array('*True', 'False')),
                array('"A lo mejor" means…', array('*Maybe', 'Certainly', 'Never')),
            )),
        )),
    ),
);
