---
name: uigarage-design-research
description: Look up real website pages and sections on UI Garage (through its MCP server) before designing or building any web page, landing page or UI section, then build from those references. Use when asked to design, build, redesign or improve a page, hero, pricing table, footer, navbar or any other website section.
---

# UI Garage design research

UI Garage is a library of real website pages, captured from live sites and cut into sections (navbar, hero, pricing table, FAQ, footer...). Each page is tagged by page type, industry, style and font, and each section has its measured layout, colours, type and text.

Use it to ground design work in what real, well-made sites do, instead of guessing.

## When to use

Before you design or build any web page or UI section. Also when the user asks "how do other sites do X", or wants ideas for a section.

## Steps

1. **Understand the brief.** Note the page type (pricing, home, about...), the section types needed, the industry and the style the user wants. Ask one short question only if the page type is unclear.
2. **Search.** Call `search_pages` with the page type, the industry or style when known, and a few words from the brief. Start narrow. If fewer than 3 results come back, drop the industry, then the style.
3. **Pick 2 or 3 references.** Prefer pages from the user's industry and pages whose section list matches what you need to build. Tell the user which ones you picked and why, with their UI Garage links.
4. **Read the sections you need.** Call `get_page` on each pick. For each section you will build, call `get_section` with the right device (`desktop` by default, `mobile` for phone layouts). Look at the image and read the layout tree, spacing, colours and text.
5. **Match the user's own style.** If the user's project has a design system (tokens, Tailwind config, DESIGN.md), use it. Otherwise, call `get_style_guide` on the best reference for a starting type scale, spacing and radius.
6. **Build.** Write the section in the user's stack. Take structure, hierarchy, spacing rhythm and interaction ideas from the references. Use the user's own brand, words and images.
7. **Cite.** List the UI Garage pages you used, with links, in your reply.

## Rules

- Screenshots belong to the websites shown. Never copy logos, photos, illustrations, brand names or exact copy into the user's product. Rebuild the idea, not the brand.
- Mix ideas from more than one reference so the result is the user's own.
- Image links from the tools expire after 24 hours. Call the tool again for a fresh link.
- If a tool says MCP needs UI Garage Pro, tell the user once and point to {{APP_URL}}/pricing. Do not retry.

## Tools

See [reference.md](reference.md) for each tool's inputs and what it returns.
