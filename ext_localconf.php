<?php

defined('TYPO3') or die();

$GLOBALS['TYPO3_CONF_VARS']['SYS']['Objects'][\HDNET\Calendarize\Domain\Model\Event::class] = [
    'className' => \Sypets\CalendarizeProtectPastEvents\Domain\Model\Event::class,
];
