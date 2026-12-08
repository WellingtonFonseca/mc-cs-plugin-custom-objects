---
name: custom-objects-clone-structure
title: Clone a Custom Object structure to another instance
description: Copy the object and its fields (no items) from a source Mautic instance to a target instance. Always do this before cloning items.
---
# Clone a Custom Object structure to another instance

## When to use
You must have the same Custom Object (object + fields, NO items) on a second instance (e.g. source 8080, target 8081). Needed before `custom-objects-clone-items`.

## You need
- An MCP connection to the SOURCE and one to the TARGET instance (each with its own credentials). Tool names below exist on both.
- The object alias (list with `custom_objects_list` on the source).

## Steps
1. SOURCE `custom_objects_list` (no params). Confirm the alias exists.
2. SOURCE `custom_objects_get_definition` `{"alias": "<alias>"}`. Keep the whole `definition` JSON untouched.
3. TARGET `custom_objects_apply_definition` `{"definition": <json from step 2>, "dryRun": true}` (dryRun is the default). Read the report: it says whether the object will be created or which fields will be added.
4. If the report is as expected, apply with the confirmation key (recipe `confirm-simulation`): show the report and `confirmation.key`, wait for the user's "<key> sim", then `confirm_action` `{"key": "<key>", "decision": "sim"}`; never re-call the tool with `"dryRun": false`.

Descriptions: each field of the definition carries `description`. A NEW field without one is listed in `missingDescription`; a real apply is refused as a whole until you pass `"descriptions": {"<fieldAlias>": "<text>"}` for all of them (ask the user what the field means; never invent). An existing field only gets its description when the target has none (`descriptionCopied`); a different one is kept (`descriptionKept`).

Notes: apply is add-only. It creates the object when the alias is new, or adds only the fields that are missing. It never changes or deletes an existing object or field, so running it twice is safe.

## Verify
TARGET `custom_objects_get_definition` `{"alias": "<alias>"}` and compare its fields (alias, type, required, options) with the source one from step 2. Run step 3 again: the report must say nothing is left to create.

## On error
- Permission error: the credentials of that instance cannot create Custom Objects; stop and tell the user.
- Alias exists on the target with different field types or options: apply does NOT fix it (add-only). Do not delete anything on your own. To change an existing field use recipe `custom-objects-edit-safely`, after asking the user.
- Unknown alias on source: re-check with `custom_objects_list`.
- A parent/child (relationship) object: clone the object it points to first, then this one.
- Never call `custom_objects_delete_object` or `custom_objects_delete_field` as part of this recipe.
