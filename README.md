# calendarize_protect_past_events

Important: This will only protect events in the table tx_calendarize_domain_model_event,
not other tables.

## What is this extension for?

It should be possible to hide or delete (clean up) expired calendarize events without
hiding or deleting events that are still displayed by the calendarize plugin `calendarize_past` (Past).

This extension used the new field tx_calendarize_domain_model_event.protected in
lochmueller/calendarize version > 15.1.0 and sets this to true if the event is used in a plugin of type "Past"
(calendarize_past).

It will then be possible to use the cli command calendarize:cleanup to hide / delete all events without the
protected field.

## Usage

Run the following two commands one after the other:

    php vendor/bin/typo3 calendarize_protect_past_events:setprotected
    php vendor/bin/typo3  calendarize:cleanup

*   **calendarize_protect_past_events:setprotected:** this will set the field tx_calendarize_domain_model_events.protected if they are used in the past plugin
*   **calendarize:cleanup:** this will run the cleanup command, won't cleanup protected events


## Implementation

The implementation works like this:

1. Use field tx_calendarize_domain_model_event.protected
2. Set this field with cli commnd calendarize_protect_past_events:setprotected
3. Perform cleanup with cli command calendarize:cleanup


