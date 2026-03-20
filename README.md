# Schedule Linkage Action Tags

REDCap external module providing action tags to link form fields with event properties in a record's schedule & calendar.

[https://github.com/lsgs/event-schedule-link-tags/](https://github.com/lsgs/event-schedule-link-tags/)

## Action Tags

The module provides the following action tags:

- `@EVENT-DATE`: on a date field, link the field to the event date in the Schedule & Calendar
- `@EVENT-TIME`: on a datetime or time field, link the field to the event date/time or time in the Schedule & Calendar
- `@EVENT-STATUS`: on a radio/dropdown field with values 0-4, link the field to the event status in the Schedule & Calendar
- `@EVENT-NOTES`: on a notes field, link the field to the event notes in the Calendar

By default the tags will operate within the event context in which the field is present. To link a field to a different event you can specify an event name as an argument for the tag (with or without quotes), for example:

- @EVENT-DATE=baseline_arm_1
- @EVENT-DATE='visit_1_arm_1'

## Schedule Creation

This module does **_NOT_** cause schedules to be generated when first entering data into a field configured with one of the tags. Schedules must still be generated on the "Create Schedule" page (or via the [Auto-Schedule](https://github.com/lsgs/redcap-autoschedule) external module).

## Notes

Action tags are bi-directional:
- Setting a value in a tagged field on a data entry or survey form updates data in the schedule/calendar.
- Setting a value in the schedule/calendar updates form field value(s).
- Multiple fields configured with the same tag _is_ supported. Updating the value in one tagged field will cause the value to also be updated in other tagged fields for the appropriate event.
- Applying these action tags to fields in repeating instruments or in forms in repeating events is **_NOT_ supported**.
- Changes to calendar events or data entry fields propagate only to events where data exists already.
- Calendar event properties will be populate empty tagged fields in data entry and survey forms when empty, e.g. when first creating data in a new event.