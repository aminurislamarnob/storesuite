# Edit history is its own module

Edit history keeps the old and new value of each field an inline or bulk edit changed, so that the edit can be undone. It is a module of its own (`modules/edit-history/`) with its own tables, page and permission, and is not merged into the Activity log. The Activity log belongs to the Employee Manager module, which a store without staff never switches on, yet such a store still wants to undo a wrong edit. The Activity log also holds no values: it answers "who did what", and one entry cannot be reversed from it.

## Consequences

- One inline edit can appear in both places when both modules are on: as an entry with values in Edit history, and as a "product updated" line in the Activity log.
- Core does not know about the module. It fires `storesuite_before_dashboard_edit` and `storesuite_after_dashboard_edit` around an edit, and the module compares the records between the two.
