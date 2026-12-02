---
name: storesuite-design
description: Build or restyle StoreSuite server-rendered dashboard pages and shared components, including forms, tables, toolbars, modals, dark mode, and responsive layouts.
---

# StoreSuite Dashboard Design

Read the relevant component sections in [the design reference](../../../.claude/skills/storesuite-design/SKILL.md). Its shell and component patterns apply to PHP-rendered pages. The React dashboard home and Analytics reports use WooCommerce components.

- Reuse the dashboard shell, header and title templates. Follow existing cards, buttons, field controls, list tables, filters and modal patterns. Use `--storesuite-*` tokens so light and dark themes work.
- Add responsive rules to the matching existing breakpoint in `assets/frontend/responsive.css`. Keep list-table row classes and `data-title` cell labels used by the mobile layout.
- Associate labels with inputs and toggles with their controlled elements. Give decorative SVGs `aria-hidden="true"` and `focusable="false"`.
- Verify the affected UI at desktop, tablet and phone widths, including dark mode and keyboard interaction where relevant.
