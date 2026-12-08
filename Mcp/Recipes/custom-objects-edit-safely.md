---
name: custom-objects-edit-safely
title: Edit a Custom Object or field safely (dryRun, check, apply)
description: Change the name/description of an object or the label, required flag, default, options or type of a field on one instance, checking a dry run before saving.
---
# Edit a Custom Object or field safely

## When to use
Change an EXISTING object (nameSingular, namePlural, description) or one of its fields (label, required, defaultValue, options, type). To add a new object or field use `custom_objects_apply_definition`; to remove a field use `custom_objects_delete_field` (destructive; not covered here). The glossary description of a field is not changed by `custom_objects_edit_definition`: use `fields_set_description`.

## Steps
1. `custom_objects_get_definition` `{"alias": "<alias>"}`. See the current definition and the field aliases.
2. DRY RUN: `custom_objects_edit_definition` `{"alias": "<alias>", "field": "<field alias, omit to edit the object>", "changes": {...}, "dryRun": true}`.
   - Object: `changes` holds `nameSingular`, `namePlural`, `description`.
   - Field: `changes` holds `label`, `required`, `defaultValue`, `options` (the FULL new list of `{label, value, order}`; select, multiselect, radio_group, checkbox_group only) and `type` (only changes that lose no data).
3. CHECK the answer: `changes` shows `{from, to}` per property: it must be exactly what you intended and nothing else. `affectedItems` is how many items would lose data: it must be 0, or the user must have agreed to it.
4. APPLY with the confirmation key (recipe `confirm-simulation`): show the report and `confirmation.key`, wait for the user's "<key> sim", then `confirm_action` `{"key": "<key>", "decision": "sim"}`; never re-call the tool with `"dryRun": false`. If `affectedItems` > 0 and the user agreed to the data loss, repeat the DRY RUN with `"confirmDataLoss": true` and apply the key of that new report.

## Verify
`custom_objects_get_definition` again: the changed properties show the new values. The apply answer has `changed: true`.

## On error
- Refused with a reason (type change that loses data, option removed that items use): do not force it. Show the reason and `affectedItems` to the user and ask. Only then use `confirmDataLoss`.
- `changes` empty / `changed: false`: nothing differs from the current definition; nothing to do.
- Alias changes are not possible (the alias never changes).
- Permission error: stop and tell the user.
- To edit the same object on another instance, repeat the whole recipe there (dry run first); do not assume both instances match.
