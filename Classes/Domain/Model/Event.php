<?php

declare(strict_types=1);
namespace Sypets\CalendarizeProtectPastEvents\Domain\Model;

use HDNET\Calendarize\Domain\Model\Event as BaseEvent;

class Event extends BaseEvent
{
    protected bool $protected = false;

    public function isProtected(): bool
    {
        return $this->protected;
    }

    public function setProtected(bool $protected): void
    {
        $this->protected = $protected;
    }
}
