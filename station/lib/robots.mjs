/**
 * robots
 *
 * A small robots.txt reader. The station only captures paths a website
 * allows for every crawler ("User-agent: *"), so owners can opt out with
 * the file they already have.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. parseRobots()  - rules of the "*" group (and a "uigarage" group if any)
 * 2. isAllowed()    - longest matching rule wins, Allow wins a tie
 * ---------------------------------------------------------
 *
 * Used by: station/capture.mjs
 * Tests: station/lib/robots.test.mjs
 */

// ──────────────────────────────────────────────
// 1. parseRobots()
// ──────────────────────────────────────────────
// A group is one or more "User-agent" lines followed by rules. A group
// named after us replaces the "*" group, as crawlers are expected to do.
export function parseRobots(text) {
    const groups = [];
    let current = null;
    let lastWasAgent = false;

    for (const rawLine of String(text).split(/\r?\n/)) {
        const line = rawLine.replace(/#.*$/, '').trim();
        const match = line.match(/^([a-z-]+)\s*:\s*(.*)$/i);
        if (!match) {
            continue;
        }

        const field = match[1].toLowerCase();
        const value = match[2].trim();

        if (field === 'user-agent') {
            // Consecutive agent lines share one group.
            if (!lastWasAgent || current === null) {
                current = { agents: [], rules: [] };
                groups.push(current);
            }
            current.agents.push(value.toLowerCase());
            lastWasAgent = true;
            continue;
        }

        lastWasAgent = false;
        if (current && (field === 'allow' || field === 'disallow')) {
            current.rules.push({ allow: field === 'allow', path: value });
        }
    }

    const own = groups.filter((group) => group.agents.includes('uigarage'));
    const chosen =
        own.length > 0
            ? own
            : groups.filter((group) => group.agents.includes('*'));

    return chosen
        .flatMap((group) => group.rules)
        .filter((rule) => rule.path !== '' || rule.allow);
}

// ──────────────────────────────────────────────
// 2. isAllowed()
// ──────────────────────────────────────────────
// Rules support "*" wildcards and a "$" end anchor. An empty Disallow
// means "allow everything", so it was dropped by parseRobots().
export function isAllowed(rules, path) {
    let best = null;

    for (const rule of rules) {
        if (rule.path === '') {
            continue;
        }
        // Only a "$" at the very end is an anchor. Every other special
        // character (a "$" or "." inside the path) is matched literally.
        const anchored = rule.path.endsWith('$');
        const body = anchored ? rule.path.slice(0, -1) : rule.path;
        const escaped = body
            .replace(/[.+?^${}()|[\]\\]/g, '\\$&')
            .replace(/\*/g, '.*');
        const pattern = new RegExp(`^${escaped}${anchored ? '$' : ''}`);

        if (!pattern.test(path)) {
            continue;
        }

        const length = rule.path.length;
        if (
            best === null ||
            length > best.length ||
            (length === best.length && rule.allow)
        ) {
            best = { length, allow: rule.allow };
        }
    }

    return best === null ? true : best.allow;
}
