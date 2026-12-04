<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

return array(
    'key'         => 'bookkeeping',
    'title'       => 'Bookkeeping for Small Shops',
    'category'    => 'Business',
    'teacher'     => 'David Mensah',
    'price'       => 49,
    'certificate' => true,
    'summary'     => 'Know what came in, what went out and what is left. A weekly routine for shop owners who would rather be in the shop.',
    'about'       => array(
        'Bookkeeping is not accounting. It is writing down every sale and every cost in the same way, every week, so that the numbers are there when you need them.',
        'The course follows a small gift shop through one year. You set up its book, keep it for a month and close the year.',
        'A spreadsheet is enough. The rules of tax differ by country, so the course teaches the habit and tells you what to ask your accountant.',
    ),
    'learn'       => array(
        'Set up a simple book for sales and costs',
        'Record a week of trading in twenty minutes',
        'Count the till and match the bank',
        'Work out profit for a month',
        'Set money aside for tax as you go',
        'Hand a tidy year to an accountant',
    ),
    'closing'     => array(
        'Do the week\'s entries on the same day each week. A fixed day beats good intentions.',
        'Keep every receipt until the year is closed, in one box, in date order.',
        'If a number surprises you, find out why before you move on.',
    ),
    'files'       => array(
        'weekly-book.csv' => array(
            'date,type,description,amount,paid_by',
            '2026-04-06,sale,Shop takings,412.50,card',
            '2026-04-06,sale,Shop takings,96.00,cash',
            '2026-04-07,cost,Card stock from wholesaler,-180.00,bank',
            '2026-04-08,sale,Shop takings,388.20,card',
            '2026-04-09,cost,Window cleaning,-25.00,cash',
            '2026-04-10,cost,Rent,-650.00,bank',
        ),
        'month-end-checklist.txt' => array(
            'Month-end checklist',
            '',
            '1. Every sale and cost for the month is in the book.',
            '2. The till count matches the cash column.',
            '3. Every bank line is ticked against a book line.',
            '4. Stock is counted and valued at cost.',
            '5. One fifth of profit is moved to the tax account.',
        ),
    ),
    'sections'    => array(
        array('The basics', 0, array(
            array('Welcome and what bookkeeping is', 3, 'What you will be able to do, how long it takes each week and what this course leaves to your accountant.', 'Find last month\'s bank statement and a week of receipts.', array('preview' => true, 'video' => 'spring')),
            array('Money in, money out', 7, 'Every entry is a date, an amount, what it was for and how it was paid. Sales are plus, costs are minus, and nothing else is needed to start.', 'Write down yesterday\'s sales and costs as four-part entries.', array('preview' => true)),
            array('Receipts and invoices', 8, 'A receipt proves a cost; an invoice asks for payment. Number your own invoices in order and never reuse a number.', 'Sort a week of paper into receipts, invoices sent and invoices received.'),
            array('Setting up your book', 9, 'One sheet, five columns, one row per entry. Categories come later; a book you actually keep comes first.', 'Open weekly-book.csv and add this week\'s first three entries.', array('files' => array('weekly-book.csv'))),
        )),
        array('Every week', 0, array(
            array('Recording sales', 8, 'Enter each day\'s takings as one line per way of paying. The card machine and the till give you the totals.', 'Enter a week of takings from the sample reports.'),
            array('Recording costs', 8, 'Enter a cost on the day you paid it, with the supplier\'s name. If there is no receipt, write a note saying why.', 'Enter six costs and file their receipts in date order.'),
            array('Cash and the till', 7, 'Count the till at the same time each day. The count should equal yesterday\'s float plus cash sales minus cash costs.', 'Work out what should be in the till on Friday night.'),
            array('Matching the bank', 10, 'Tick each bank line against a line in your book. What is left unticked is either missing from the book or a mistake.', 'Match the sample statement and find the two lines that do not agree.'),
            array('quiz', 'Quiz: the weekly routine', array(
                array('What are the four parts of an entry?', array('*Date, amount, what for, how paid', 'Name, address, phone, e-mail', 'Open, high, low, close')),
                array('Invoice numbers can be reused the next year.', array('True', '*False')),
                array('An unticked bank line means…', array('*Something is missing or wrong', 'The bank made a profit', 'Nothing at all')),
                array('When is a cost entered?', array('*On the day it was paid', 'At the end of the year', 'When the receipt fades')),
            )),
        )),
        array('Every month', 0, array(
            array('Stock count', 9, 'Count what is on the shelves and value it at what you paid. Stock you bought but have not sold is not yet a cost of this month\'s sales.', 'Value a shelf of twenty items from the sample price list.'),
            array('What you are owed, what you owe', 8, 'Unpaid invoices you sent are money on its way in; unpaid bills are money on its way out. List both with their due dates.', 'List what the shop is owed and owes at the end of April.'),
            array('Profit this month', 10, 'Sales minus the cost of what you sold minus running costs. It is not the same as what is in the bank.', 'Work out April\'s profit and explain the gap to the bank balance.', array('files' => array('month-end-checklist.txt'))),
        )),
        array('The year', 0, array(
            array('Tax set aside', 7, 'Move a fixed share of each month\'s profit to a separate account. The bill is then a transfer, not a shock.', 'Work out what the shop should have set aside by June.'),
            array('Year-end tidy', 9, 'Check that every month is closed, every receipt is filed and the last stock count is done. Then stop editing the year.', 'Run the checklist for the sample year and list what is missing.'),
            array('Working with an accountant', 6, 'Send one tidy file and a short list of questions. An accountant who does not have to sort your receipts costs less.', 'Write the three questions you would ask about your own business.'),
            array('quiz', 'Quiz: month and year', array(
                array('How is stock valued?', array('*At what you paid for it', 'At its selling price', 'At zero')),
                array('Profit is always the same as the bank balance.', array('True', '*False')),
                array('Why set tax aside each month?', array('*So the bill is not a shock', 'Because banks require it', 'To pay less tax')),
                array('What do you send your accountant?', array('*One tidy file', '*A short list of questions', 'A box of unsorted receipts')),
            )),
        )),
    ),
);
