# calendarize_protect_past_events

Important: This will only protected events in the table tx_calendarize_domain_model_event geschützt,
not other tables.

## What is this extension for?

It should be possible to hide or delete (clean up) expired calendarize events without
hiding or deleting events that are still displayed by the calendarize plugin `calendarize_past` (Past).

## Usage

Always run the following two commands one after the other:

    php vendor/bin/typo3 calendarize_protect_past_events:setprotected && php vendor/bin/typo3  calendarize_protect_past_events:cleanup

*   **calendarize_protect_past_events:setprotected:** this will set the field tx_calendarize_domain_model_events.protected if they are used in the past plugin
*   **calendarize_protect_past_events:cleanup:** this will run the cleanup command, but won't cleanup protected events


## Implementation

The implementation works like this:

1. Add field tx_calendarize_domain_model_event.protected
2. Set this field with cli commnd calendarize_protect_past_events:setProtectedForPast
3. Perform cleanup with cli command calendarize_protect_past_events:cleanup


