<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'calendarize_protect_past_events',
    'description' => 'Make it possible to exclude displayed past events from cleanup',
    'category' => 'module',
    'author' => 'Sybille Peters',
    'author_email' => 'sypets@gmx.de',
    'author_company' => '',
    'state' => 'stable',
    'version' => '0.0.1-dev',
    'constraints' => [
        'depends' => [
            'typo3' => '13.4.40-13.4.99',
            'calendarize' => '15.1.1-15.9.99'
        ],
        'conflicts' => [],
        'suggests' => [

        ],
    ],
];
