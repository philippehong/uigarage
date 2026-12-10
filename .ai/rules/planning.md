<!-- rule-meta
description: How AI should plan and explain its approach before writing code
alwaysApply: true
-->

# Planning Rules

When asked to plan, architect, or think through a task:

## Explain Like You're Mentoring
- Assume the reader is a junior developer who is learning the codebase and the stack.
- Don't just list steps — explain **why** each step is necessary and what problem it solves.
- If there's a design decision (e.g. "use a form request instead of inline validation"), explain the tradeoff and why this approach was chosen.
- If a Laravel or React pattern is being used (e.g. service class, policy, custom hook), briefly explain what that pattern is and when you'd typically use it.

## Plan Structure
Always structure your plan as:

1. **Context** — What's the current state? What problem are we solving?
2. **Approach** — What's the high-level strategy? Why this approach over alternatives?
3. **Step-by-step breakdown** — Each step should include:
   - What we're doing
   - Why we're doing it
   - Which file(s) are affected
   - Any gotchas or things to watch out for
4. **Dependencies & side effects** — What else might be affected by this change? Are there migrations, config changes, or cache clears needed?

## Tone
- Be direct and clear. No filler.
- Use real examples from the codebase where possible.
- Flag risks or edge cases explicitly — don't bury them.

## Explanation
- Explain what the code line means in plain english.
