---
name: custom-objects-clone-items
title: Clone Custom Object items to another instance
description: Copy the items of a Custom Object from a source instance to a target instance in batches of up to 100, structure first, with the decision about contact links.
---
# Clone Custom Object items to another instance

## When to use
Copy the items (name + field values) of one Custom Object from a source instance (e.g. 8080) to a target (e.g. 8081).

## You need
- MCP connections to SOURCE and TARGET.
- The object alias.
- Contacts are NOT the same on both instances (ids differ). Ask the user, before step 6, what to do with contact links (see "Contact links").

## Steps
1. STRUCTURE FIRST. Follow recipe `custom-objects-clone-structure` for this alias until TARGET `custom_objects_get_definition` shows all fields. Never save items into an object whose fields are not there.
2. SOURCE `custom_objects_search_items` `{"alias": "<alias>", "limit": 100, "offset": 0}`. Note `total`. No `filters` = all items. Page with `offset` 0, 100, 200 ... until `offset >= total`.
3. For each page build the batch: for every source item `{"name": <name>, "attributes": <attributes>}`. Do NOT send the source `id` (ids of the target are new). Keep a list `sourceId -> position in batch`.
4. TARGET `custom_objects_save_items` `{"alias": "<alias>", "mode": "create", "items": [<up to 100>], "dryRun": true}` (dryRun is the default). It checks permissions and name only; it does NOT validate the values in `attributes`, so a dryRun that passes can still fail on the real save.
5. Apply with the confirmation key (recipe `confirm-simulation`): show the report and `confirmation.key`, wait for the user's "<key> sim", then `confirm_action` `{"key": "<key>", "decision": "sim"}`; never re-call the tool with `"dryRun": false`. Max 100 items per call; all-or-nothing per call: if one entry fails nothing of that batch is saved. Only when `status` is `applied`, read `result.items[].id`: it gives the new target id of each item, in the same order as sent. Record `sourceId -> targetId`. Then repeat from step 2 with the next page, until all pages are done.
6. Contact links (only if the user wants them, see below): run it ONCE, after all pages, over all items copied.

Use `mode: "create"` for a first copy. To re-run safely without duplicates there is no cross-instance key: first TARGET `custom_objects_search_items` with `filters` on a unique field to see what already exists, and skip or use `mode: "update"` with the target `id`.

## Contact links
Links point to contact ids that belong to the source. Options (ask the user which):
1. Do not copy links (default, safest). Items only.
2. Copy links by matching contacts: for each source item call SOURCE `custom_objects_item_contacts` `{"itemId": <sourceId>, "limit": 100, "offset": 0}` (page with `offset` until `total`). It gives id, firstname, lastname, email. On TARGET find the same contact by email (`search_contacts` on the target) and, only when exactly one match exists, TARGET `custom_objects_link_item` `{"itemId": <targetId>, "entityType": "contact", "entityId": <targetContactId>, "dryRun": true}`. Do not ask one confirmation key per link or per page: build the whole link plan first (item, contact, dryRun result), show it to the user and ask ONCE how to proceed: a key per link (recipe `confirm-simulation`, `confirm_action` for each) or an explicit OK to skip the confirmation for the links (then call `custom_objects_link_item` with `"dryRun": false`). Skip contacts with no match or more than one; report them to the user.
Links between items are not copied: no tool reads item-to-item links.
Never link by raw source contact id.

## Verify
- TARGET `custom_objects_search_items` `{"alias": "<alias>", "limit": 1}`: `total` must equal the SOURCE `total` (plus items that were already there).
- Spot check 2-3 items: SOURCE and TARGET `custom_objects_get_item` `{"alias": "<alias>", "itemId": <id>}`: same name and values; `linkedContactCount` equals what you linked.
- Report: copied, skipped, failed, contacts linked / not matched.

## On error
- `save_items` error on a batch: nothing from that batch was saved. Read the message (usually an invalid value, e.g. wrong option for a select field, or a missing required field). Fix those items or ask the user; resend the batch. Do not resend batches that were saved.
- Unknown field/alias: the structure differs; go back to step 1.
- Permission error: stop, tell the user which instance and action.
- Unsure what was already saved: `custom_objects_search_items` on TARGET before retrying, to avoid duplicates.
- Never use `custom_objects_delete_items` to "undo" without the user's explicit OK; use its dryRun first.
