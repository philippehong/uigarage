# Install the UI Garage skill

The skill tells your coding agent to look up real examples on UI Garage before it builds UI. It needs the UI Garage MCP server, which comes with UI Garage Pro. Connect the server first (see your MCP setup page on UI Garage).

## Claude Code

Unzip into your skills folder, so the files sit in `uigarage-design-research/`:

- For every project: `~/.claude/skills/uigarage-design-research/`
- For one project: `.claude/skills/uigarage-design-research/` in that project

Claude Code picks it up on its next start. Ask "build a pricing section" and it will search UI Garage first.

## Cursor

Copy `SKILL.md` into `.cursor/rules/uigarage-design-research.mdc` in your project, keep the `description` line, and set the rule to "Agent requested".

## Codex

Unzip into `~/.codex/skills/uigarage-design-research/`, or paste the body of `SKILL.md` into your project's `AGENTS.md`.
