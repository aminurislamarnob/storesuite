---
name: storesuite-dashboard-menu
description: Add, move, or debug StoreSuite frontend dashboard sidebar items and submenus, including permissions, endpoints, labels, icons, and active states.
---

# StoreSuite Dashboard Menu

Read the relevant parts of [the menu reference](../../../.claude/skills/dashboard-menu/SKILL.md) and use the current `includes/DashboardMenu.php` as the source for entry shape and active state.

- Trace each changed item through `get_dashboard_menus()`, `get_active_menu()`, and the dashboard route. Build URLs with `storesuite_get_navigation_url()` so configured slugs work.
- Give endpoint-based submenus their endpoint key. Keep the Analytics `?report=` selection behavior when editing report links.
- Use translated labels and the existing icon conventions. Match visibility permissions to the route and controller access checks.
- Verify the link target and selected state on the list and related forms. For changed permissions, verify the menu and direct access with both allowed and disallowed roles.
