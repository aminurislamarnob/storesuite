---
name: storesuite-analytics
description: Add, change, or debug StoreSuite WooCommerce Analytics reports, charts, filters, data fetching, sidebar report links, and Analytics routing.
---

# StoreSuite Analytics

Use the file map and the relevant section of [the Analytics reference](../../../.claude/skills/analytics/SKILL.md). Verify paths and hooks against the branch.

- Trace the route from `includes/Rewrites.php` and `includes/Analytics/Assets.php` to the React layout and report registry in `src/analytics/`. The frontend reads the `report` query parameter.
- Reuse the WooCommerce report selectors and shared chart, table, filter, and summary components. For data issues, inspect the request arguments, REST permissions, and store configuration before changing how the UI renders results.
- For a new report, add a distinct lazy chunk name and a matching Analytics submenu entry. Preserve localized URLs and support direct navigation, filter changes, and sidebar highlighting.
- Run `npm run build` for React changes and verify the affected report and navigation in an appropriate test environment.
