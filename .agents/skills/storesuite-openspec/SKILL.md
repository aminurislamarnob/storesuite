---
name: storesuite-openspec
description: Explore, propose, apply, or archive an explicitly requested OpenSpec change for StoreSuite using the OpenSpec CLI and its artifact graph.
---

# OpenSpec in StoreSuite

Check that `openspec` is available for CLI operations and whether the checkout has an OpenSpec project. Confirm the change name if multiple active changes fit the request. Use the CLI's status and help output for the installed version.

- **Explore**. Read the code and existing artifacts, identify the decisions and evidence, and record proposal material if requested. [Existing exploration guidance](../../../.claude/skills/openspec-explore/SKILL.md).
- **Propose**. Run `openspec new change "<name>"`, then `openspec status --change "<name>" --json`. Generate each ready artifact using `openspec instructions <artifact-id> --change "<name>" --json`. Recheck status as dependencies are satisfied. [Existing proposal guidance](../../../.claude/skills/openspec-propose/SKILL.md).
- **Apply**. Read `openspec instructions apply --change "<name>" --json` and its context files. Implement tasks within scope, mark each complete after verification, and report any remaining work. [Existing implementation guidance](../../../.claude/skills/openspec-apply-change/SKILL.md).
- **Archive**. Check artifact and task completion and determine whether delta specs are already reflected in the main specs. Resolve any incomplete work or unclear spec sync decision before archiving. Verify the archived change and report its location. [Existing archive guidance](../../../.claude/skills/openspec-archive-change/SKILL.md).
