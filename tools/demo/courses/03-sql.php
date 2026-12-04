<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

return array(
    'key'         => 'sql',
    'title'       => 'Data Analysis with SQL: First Steps',
    'category'    => 'Data and spreadsheets',
    'teacher'     => 'Tomás Ortega',
    'price'       => 59,
    'certificate' => true,
    'summary'     => 'Ask a database your own questions. SELECT, filters, summaries and joins, taught on one small shop database you can run on your laptop.',
    'about'       => array(
        'If you have ever waited three days for someone to "pull the numbers", this course is for you. SQL is the language every database speaks, and the part an analyst needs fits in a few weeks.',
        'We use one database throughout: a bike shop with customers, orders and products. Every lesson ends with a question you answer yourself.',
        'You need no programming background. A section opens each week, so there is time to practise before the next one.',
    ),
    'learn'       => array(
        'Read a table and choose the columns you need',
        'Filter rows with WHERE, LIKE, IN and BETWEEN',
        'Count, sum and average with GROUP BY',
        'Join two and three tables without losing rows',
        'Break a hard question into steps with CTEs',
        'Check an answer before you send it to anyone',
    ),
    'closing'     => array(
        'Type the queries yourself. Copy and paste teaches your clipboard, not you.',
        'If a query returns nothing, remove one condition at a time until rows come back.',
        'Keep your queries in one file with a comment above each. You will want them again.',
    ),
    'files'       => array(
        'bikeshop-orders.csv' => array(
            'order_id,customer_id,product,qty,total,ordered_on',
            '1001,17,City bike,1,420.00,2026-01-04',
            '1002,23,Helmet,2,78.00,2026-01-04',
            '1003,17,Lock,1,35.00,2026-01-09',
            '1004,31,Road bike,1,980.00,2026-01-12',
            '1005,23,Lights set,1,29.00,2026-01-15',
            '1006,44,City bike,1,420.00,2026-02-02',
            '1007,31,Helmet,1,39.00,2026-02-07',
            '1008,52,Kids bike,1,210.00,2026-02-11',
        ),
        'sql-cheatsheet.pdf' => array(
            'The order of a query',
            '',
            'SELECT   the columns you want',
            'FROM     the table they live in',
            'JOIN     another table, ON the column they share',
            'WHERE    which rows to keep',
            'GROUP BY what to summarise by',
            'HAVING   which groups to keep',
            'ORDER BY how to sort the answer',
            'LIMIT    how many rows to show',
        ),
    ),
    'sections'    => array(
        array('Tables and questions', 0, array(
            array('Welcome and setting up', 4, 'What SQL is for, what you will be able to do at the end and how to load the practice database in two minutes.', 'Load the bike shop database and count its tables.', array('preview' => true, 'video' => 'sintel')),
            array('What a database is', 8, 'A database is a set of tables, and a table is rows and columns with a name. Each row is one thing; each column is one fact about it.', 'Open the customers table and say what one row stands for.'),
            array('Your first SELECT', 9, 'SELECT asks for columns, FROM names the table. That is a complete question, and the database answers with rows.', 'Show every row of the products table.', array('preview' => true, 'files' => array('sql-cheatsheet.pdf'))),
            array('Choosing columns', 7, 'Ask only for the columns you need. The answer is easier to read and the habit matters when tables have two hundred of them.', 'List the name and price of every product, and nothing else.'),
            array('Sorting with ORDER BY', 8, 'Rows come back in no promised order unless you ask for one. ORDER BY sorts by one column, then another.', 'List products from the most expensive to the cheapest.'),
            array('quiz', 'Quiz: first queries', array(
                array('Which word names the table in a query?', array('*FROM', 'SELECT', 'ORDER BY')),
                array('A query without ORDER BY returns rows in a promised order.', array('True', '*False')),
                array('What does one row of a customers table stand for?', array('*One customer', 'One column', 'One database')),
                array('Which query lists only product names?', array('*SELECT name FROM products', 'SELECT * FROM name', 'FROM products SELECT *')),
            )),
        )),
        array('Filtering', 0, array(
            array('WHERE basics', 9, 'WHERE keeps the rows that pass a test. Equal, not equal, greater and less than cover most first questions.', 'Find every order worth more than 400.'),
            array('AND, OR and brackets', 9, 'AND narrows, OR widens, and brackets decide which happens first. Most wrong answers at this stage are a missing bracket.', 'Find helmets or locks ordered in January.'),
            array('Text matches with LIKE', 7, 'LIKE compares text against a pattern, where a percent sign stands for anything. It is how you find every product with "bike" in its name.', 'List products whose name ends in "bike".'),
            array('Lists and ranges: IN and BETWEEN', 8, 'IN checks against a short list, BETWEEN against a range with both ends included. Both read better than a chain of ORs.', 'Find orders from customers 17, 23 and 31 placed in the first half of January.'),
            array('Missing values: NULL', 8, 'NULL means unknown, and unknown is not equal to anything, not even itself. IS NULL is the only test that finds it.', 'Find customers with no phone number on file.'),
            array('LIMIT and paging', 6, 'LIMIT shows the first few rows of an answer. With ORDER BY it gives you a top ten.', 'Show the five most recent orders.', array('files' => array('bikeshop-orders.csv'))),
        )),
        array('Summaries', 7, array(
            array('COUNT, SUM and AVG', 9, 'Aggregate functions turn many rows into one number. COUNT counts rows, SUM adds a column, AVG averages it.', 'How many orders are there, and what are they worth in total?'),
            array('GROUP BY', 12, 'GROUP BY makes one row per group and runs the aggregate inside each. It is the step from a list to a report.', 'Show total sales per product.'),
            array('HAVING', 8, 'WHERE filters rows before grouping; HAVING filters the groups after. You need it to ask for products that sold more than five times.', 'List customers with more than one order.'),
            array('Dates and months', 10, 'Dates can be compared, subtracted and cut down to a month. Grouping by month is the most common report there is.', 'Show total sales for each month of the year.'),
            array('Rounding and labels', 6, 'ROUND tidies an answer and AS gives a column a name a person can read. Small things that make a result ready to share.', 'Show the average order value to two decimals, labelled "average order".'),
            array('CASE: buckets', 10, 'CASE sorts values into named groups, such as small, medium and large orders. It works anywhere a column does.', 'Count orders under 100, from 100 to 500 and over 500.'),
            array('quiz', 'Quiz: filters and summaries', array(
                array('Which test finds missing values?', array('*IS NULL', '= NULL', 'LIKE NULL')),
                array('HAVING filters groups after GROUP BY.', array('*True', 'False')),
                array('Which of these are aggregate functions?', array('*COUNT', '*SUM', '*AVG', 'WHERE')),
                array('What does the percent sign mean in LIKE \'%bike\'?', array('*Any text before "bike"', 'Exactly one letter', 'A discount')),
                array('BETWEEN 1 AND 5 includes 1 and 5.', array('*True', 'False')),
            )),
        )),
        array('Joining tables', 14, array(
            array('Why data lives in several tables', 7, 'A customer\'s name is stored once, not on every order. Tables point at each other with ids, and a join follows the pointer.', 'Find the column that links orders to customers.'),
            array('INNER JOIN', 12, 'An inner join pairs each row with its match in another table and drops rows that have none. ON says which columns must agree.', 'List each order with the name of the customer who placed it.'),
            array('LEFT JOIN and missing matches', 11, 'A left join keeps every row of the first table, matched or not. It is how you find customers who never ordered.', 'List customers with no orders at all.'),
            array('Joining three tables', 11, 'A second join is the first one again. Read from the table you start at and add one hop at a time.', 'Show customer name, product name and quantity for every order line.'),
            array('Aliases that keep queries readable', 6, 'A short alias for each table saves typing and makes clear which table a column comes from.', 'Rewrite your three-table query with aliases.'),
            array('Finding duplicates', 8, 'GROUP BY with HAVING COUNT(*) > 1 finds anything stored twice. Run it before you trust a total.', 'Check whether any e-mail address belongs to two customers.'),
        )),
        array('Real questions', 21, array(
            array('Subqueries', 10, 'A query can sit inside another, as a list to check against or a table to read from. Start with the inner one and make sure it is right alone.', 'Find customers whose biggest order is above the average order.'),
            array('Common table expressions', 11, 'WITH gives a query a name so the next query can use it. Long questions become short named steps you can test one by one.', 'Rewrite the last query as two named steps.'),
            array('Top customers this quarter', 14, 'A real request from start to finish: who spent the most since April, how many orders they placed and what they bought most.', 'Produce the top five customers table.'),
            array('Checking your answer', 8, 'Count the rows before and after each join, total a column two ways and look at five rows by eye. Wrong numbers travel fast.', 'Find the mistake in the report from the last lesson.'),
            array('Where to go next', 3, 'Window functions, indexes and how to keep practising with your own data. Plus how to get your certificate.', 'Write one question about your own work that SQL could answer.'),
            array('quiz', 'Quiz: joins and real questions', array(
                array('Which join keeps customers who never ordered?', array('*LEFT JOIN from customers', 'INNER JOIN', 'No join can')),
                array('What does ON do in a join?', array('*Says which columns must match', 'Sorts the result', 'Limits the rows')),
                array('A CTE starts with which word?', array('*WITH', 'CASE', 'HAVING')),
                array('How can you find duplicates?', array('*GROUP BY with HAVING COUNT(*) > 1', 'ORDER BY twice', 'SELECT * twice')),
                array('You should count rows before and after a join.', array('*True', 'False')),
            )),
        )),
    ),
);
