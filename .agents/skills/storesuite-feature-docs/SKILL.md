---
name: storesuite-feature-docs
description: Write or update StoreSuite end-user dashboard guides and capture screenshots for the Markdown documentation under docs/plugin-docs.
---

# StoreSuite Feature Documentation

1. Find the guide in `docs/plugin-docs/` and use its structure and neighboring guides as the writing reference. Routes live in `includes/Rewrites.php` and admin settings navigation in `src/Components/Layout.js`.
2. Verify labels and behavior in the running StoreSuite dashboard using an available browser tool. Use the intended local or test site, and reusable fixtures for actions that change data. If access is unavailable, report which screens are unverified.
3. Capture the screens needed to explain the workflow. Save PNGs in the guide's `screenshots/` directory and keep existing filenames. Choose unused names for new images, using descriptive filenames where branches could collide.
4. Update the guide in `docs/plugin-docs/<feature>/<feature>.md`. Write for store owners and shop managers. Bold visible controls, place screenshots near the steps they illustrate, and link new guides from `docs/plugin-docs/README.md`.
5. Verify every changed image link resolves and describe any gaps in live verification. Use the [shared writing and coverage guidance](../../../.claude/skills/write-feature-docs/SKILL.md#house-style) for additional examples.
