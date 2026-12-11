# Feature Specification: Review screen redo and section cut editor

**Feature Branch**: `feature/section-cut-editor`

**Created**: 2026-12-11

**Status**: Draft

**Input**: Philippe (2026-12-11): "How do I resize a screenshot that was not well sectioned?" The answer was that he can't yet. He asked for the cut editor now, before the style guide (spec 006): "before". The proposal he agreed to: the full page shows with a line at each cut; drag a line to move a cut, and it snaps to the nearest gap between blocks; click to add a cut, or delete one to merge two sections; save re-crops the sections from the full page with no recapture; the fixes feed `review:lessons` so automatic cutting gets better.

## Context

A section is a position on the page's full-page master image: one box per device, in CSS px (spec 001). The station guesses the boxes from the DOM, then snaps the lines into blank space (PR #34). When a guess is wrong, the editor today can only reject the section with a reason, or send the whole page back for a new screenshot ("Reject and retake"). Both are slow for a cut that is 40 px off, or two sections that should be one.

Because sections are only positions, fixing a cut needs no new screenshot: the review screen already previews every section by cropping the master with CSS, and publishing cuts the public images from the master. Changing the boxes is enough.

## Clarifications

### Session 2026-12-11

Philippe was away, so these use the recommended defaults. Each is easy to change.

- Q: Which pages can have their cuts edited? → A: Pages in review only. Approved and published pages already have images built from their cuts, so the editor unpublishes first (the same rule as rejecting a section on a live page, `sectionsAreLocked()`).
- Q: Do edits on one device change the other devices? → A: No. Each device has its own cuts, and the editor works on the device tab that is open. Moving, adding or removing a line changes that device only. A section removed on desktop by a merge keeps its tablet and mobile boxes, and is deleted only when it has no box left on any device.
- Q: When two sections merge, which one is kept? → A: The upper one, with its type, name, styles, keywords and rejection state. The lower one's box is folded into it.
- Q: What does a new section from a split get? → A: The same section type as the section it was cut from, no name, no keywords and no description. Its type is marked "AI unsure" so the editor checks it.
- Q: How does snapping find the gaps? → A: In the browser, from the master image's pixels, with the same rule the station uses (a band of at least 6 rows of one flat colour). A line dropped within 24 CSS px of a band snaps to the colour edge inside it, or to its middle. Holding Alt (Option) turns snapping off. No new server work or stored data.
- Q: What is the smallest section? → A: 20 CSS px tall. A line cannot be dragged closer than that to its neighbours.
- Q: Can the very top and bottom of the page be moved? → A: No, only lines between sections. Content above the first section or below the last stays out, as today.
- Q: Are tag edits lost when cuts are saved? → A: No. Unsaved tag edits in the form are kept for every section that still exists.
- Q: How do cut fixes reach `review:lessons`? → A: Every saved change is logged (move, split, merge) with the device, the pixels moved and the section's first heading. `review:lessons` adds a "Cut fixes" part to its report. Teaching the station to apply them automatically is a follow-up for the capture thread, like the existing heading lessons.
- Q: Philippe's second message widened the scope. What changes on the review screen? → A: The screenshot sits on the left, large and sticky, with the cut editor on it. Section cards on the right keep only the section type and the optional custom name. The section Styles, Keywords and Description fields are removed from review: style belongs to the website, and the DOM data already holds the text.
- Q: Are section descriptions deleted? → A: No data is deleted. The field leaves the review screen only. Descriptions written from the data (PR #28) keep working.
- Q: What happens to keywords? → A: The manual field goes. Keywords the station sends are approved automatically, with no editor step. Search over the words of every page is spec 006 story 3 (text search from the DOM), so no keyword is typed by hand.
- Q: Is the custom section name kept? → A: Yes, as one optional field, because public pages show it when set. It can go later if Philippe never uses it.
- Q: How is a section rejected now? → A: A "Reject section" button on each section card opens a short reason box. A rejected card shows the reason and a "Restore" button. The on/off toggle is gone. "Reject and retake" stays next to it.
- Q: Can the whole page still be rejected? → A: No more page-level Reject button: Philippe wants rejection on a specific section only. "Reject and retake" still sends a broken page back to the station.
- Q: What is in the sticky bar? → A: A bar fixed at the bottom of the screen: "Approve and next" (saves, approves, opens the next page in the queue), "Save", and "Next page" (opens the next page without approving). The next page is the next one in the review queue order (oldest first), wrapping to the start; when the queue is empty it goes back to the list.
- Q: Is a release flag needed? → A: No. The editor is an admin tool for Admins and Editors, already behind the Filament panel's role check. No customer sees it.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Move a cut (Priority: P1)

An editor reviews the Stripe home page. The line between the hero and the logo strip sits 40 px too high, so the hero is cut through its buttons. They click "Edit cuts", drag the line down, and it snaps into the white space under the buttons. They click "Save cuts". The section previews below update at once.

**Why this priority**: Off-by-some-pixels cuts are the most common mistake, and today they cost a full recapture.

**Independent Test**: A page in review with two sections on desktop. Save a new line position through the editor; both boxes change on desktop only, and the form keeps unsaved tag edits.

**Acceptance Scenarios**:

1. **Given** a page in review, **When** the editor clicks "Edit cuts", **Then** the master shows a line between every pair of neighbouring sections on the open device, with each section numbered.
2. **Given** edit mode, **When** the editor drags a line, **Then** it follows the pointer, snaps to the nearest blank band within 24 CSS px, and stops 20 CSS px before a neighbouring line.
3. **Given** edit mode, **When** the editor holds Alt while dragging, **Then** the line does not snap.
4. **Given** a moved line, **When** the editor clicks "Save cuts", **Then** the section above ends and the section below starts at the new line, other devices are unchanged, and the previews in the section cards show the new crops.
5. **Given** a focused line, **When** the editor presses the arrow keys, **Then** it moves by 1 CSS px (10 with Shift).
6. **Given** edit mode with changes, **When** the editor clicks "Cancel", **Then** nothing is saved and the lines go back.

---

### User Story 2 - Split a section (Priority: P1)

The station put a pricing table and the FAQ under it in one section. The editor clicks on the gap between them. A new line appears there and the section becomes two. After saving, the new section has a card in the form, typed like the original and marked "AI unsure".

**Why this priority**: Missed cuts hide a whole section from the library.

**Independent Test**: Split one section in two through the editor; a new section exists on that device only, with the source's type, flagged unsure, and positions and slugs follow the page order.

**Acceptance Scenarios**:

1. **Given** edit mode, **When** the editor moves the pointer over the image, **Then** a guide line shows where a click would cut (snapped).
2. **Given** edit mode, **When** the editor clicks inside a section at least 20 CSS px from its edges, **Then** a new line splits it.
3. **Given** a saved split, **When** the form reloads, **Then** the new section has its own card, the source's section type with an "AI unsure" hint, and no name, keywords or description.
4. **Given** a saved split, **Then** section positions and slugs follow the order of the page from top to bottom.

---

### User Story 3 - Merge two sections (Priority: P1)

The station cut a title strip away from the feature grid it belongs to. The editor clicks the remove button on the line between them. The two become one, keeping the upper section's tags.

**Independent Test**: Remove a line through the editor; the lower section's desktop box is folded into the upper one; the lower section is deleted when it has no box left, or keeps its other devices.

**Acceptance Scenarios**:

1. **Given** edit mode, **When** the editor clicks a line's remove button (or presses Delete on a focused line), **Then** the line disappears and the two sections show as one.
2. **Given** a saved merge, **Then** the upper section spans both, with its own type, name, styles, keywords and rejection state.
3. **Given** a saved merge and the lower section has no other device box, **Then** it is deleted. If it has, it stays with those boxes only.

---

### User Story 4 - Cut fixes teach the station (Priority: P2)

Philippe runs `php artisan review:lessons`. Next to type corrections and rejections, the report lists cut fixes: how many moves, splits and merges, by site and page, with the heading of the section involved, so the rules in `station/lib/sections.mjs` can be improved.

**Independent Test**: After saving one move, one split and one merge, the lessons file has a "Cut fixes" part with three lines and the totals.

**Acceptance Scenarios**:

1. **Given** saved cut changes, **Then** each change is logged with the page, device, action, editor, the section's heading and the box before and after.
2. **Given** logged changes, **When** `review:lessons` runs, **Then** the file has a "Cut fixes" part with totals per action and one line per change, newest first, at most 200 lines.

### User Story 5 - A faster review screen (Priority: P1)

Philippe opens a page in review. The screenshot fills the left side and stays in view while he scrolls the section cards on the right. Each card shows the crop and the section type, which he changes in place. A bar at the bottom always shows "Approve and next". One click approves the page and opens the next page in the queue.

**Independent Test**: The review screen shows no section style, keyword, description or reject toggle fields; "Approve and next" approves and redirects to the next page in review; "Next page" redirects without approving.

**Acceptance Scenarios**:

1. **Given** a page in review, **When** the screen opens, **Then** the screenshot with the cut editor is on the left and stays in view, and the section cards are on the right.
2. **Given** a section card, **Then** it shows the crop, the section type and the custom name only.
3. **Given** the sticky bar, **When** the editor clicks "Approve and next", **Then** the form is saved, the page is approved and the next page in review opens. With no other page in review, the list opens.
4. **Given** the sticky bar, **When** the editor clicks "Next page", **Then** the next page in review opens and nothing is approved.
5. **Given** a page in review, **Then** there is no page-level Reject button.

---

### User Story 6 - Reject one section with a button (Priority: P1)

**Acceptance Scenarios**:

1. **Given** a section card on a page in review, **When** the editor clicks "Reject section" and types a reason, **Then** the section is hidden with that reason, at once, without a Save.
2. **Given** a rejected section, **Then** its card shows the reason and a "Restore" button, which shows it again and clears the reason.
3. **Given** an approved or published page, **Then** neither button shows (unpublish first, as today).

---

### User Story 7 - Keywords without typing (Priority: P2)

**Acceptance Scenarios**:

1. **Given** the station sends keywords for a section, **When** the result is saved, **Then** every keyword is attached as approved, and none waits for an editor.

### Edge Cases

- A page that leaves review while the editor is open (approved in another tab): saving fails with a clear message and changes nothing.
- A section id that is not on this page, or has no box on this device: rejected, nothing saved.
- Lines out of order, overlapping sections, a section under 20 CSS px, or a line outside the image: rejected, nothing saved.
- A merged-away section that is not inside any kept section: rejected.
- A hidden (rejected) section takes part like any other; merging keeps the upper one's state.
- The master image cannot be read for snapping (very tall page, decode error): editing still works without snapping.
- A device with one section has no lines; the editor can still split it.

## Requirements *(mandatory)*

### Functional Requirements

- **FR-001**: The review screen MUST offer "Edit cuts" on the master preview for pages in review only.
- **FR-002**: Edit mode MUST show one draggable line between each pair of neighbouring sections on the open device, a number per section, a remove button per line, and a guide line under the pointer.
- **FR-003**: Lines MUST snap to blank bands of the master within 24 CSS px, unless Alt is held, and MUST keep every section at least 20 CSS px tall.
- **FR-004**: Clicking inside a section MUST split it at that point; removing a line MUST merge the two sections, keeping the upper one.
- **FR-005**: Lines MUST be keyboard operable: focusable, arrows move them, Delete removes them.
- **FR-006**: Saving MUST validate on the server: page in review, sections of this page with a box on this device, lines inside the image, in order, no overlap, minimum height, every removed section inside a kept one. Any failure saves nothing.
- **FR-007**: Saving MUST change only the open device's boxes, keep each box's x and width, create split sections (source's type, flagged unsure), fold merged sections into the upper one, delete sections left with no box, then renumber positions and slugs in page order, all in one transaction.
- **FR-008**: Saving MUST keep unsaved form edits for sections that still exist, and the section previews MUST show the new crops without a reload.
- **FR-009**: Every saved change MUST be logged (page, device, action, editor, section heading, box before and after).
- **FR-010**: `review:lessons` MUST add a "Cut fixes" part built from the log.
- **FR-011**: The review screen MUST show the screenshot in a sticky left column and the section cards in the right column on wide screens, stacked on narrow ones.
- **FR-012**: Section cards MUST show only the crop, the section type and the custom name, plus Reject section or Restore, and Reject and retake.
- **FR-013**: Rejecting and restoring a section MUST save at once, need a reason to reject, and stay unavailable on approved and published pages.
- **FR-014**: The review screen MUST have a sticky bar with "Approve and next", "Save" and "Next page", and no page-level Reject.
- **FR-015**: Keywords sent by the station MUST be attached as approved keywords when the result is written.

### Key Entities

- **Section cut edit**: one logged change to a cut. Page, device, action (move, split, merge), editor, section id at the time, heading, box before, box after, time.

## Success Criteria *(mandatory)*

- **SC-001**: Fixing a wrong cut takes under 30 seconds and no recapture.
- **SC-002**: No saved edit ever leaves overlapping, out-of-image or under-20 px sections (server validation tests).
- **SC-003**: Tag edits made before saving cuts are never lost (test).
- **SC-004**: Every cut change shows up in `review:lessons`.

## Assumptions

- Masters are served to editors from `review.master` on the same origin, so the browser can read their pixels for snapping.
- The station's snapping rule (`station/lib/snap.mjs`) is the reference; the browser copy uses the same thresholds.
- Publishing already cuts section images from the master with the stored boxes, so no change is needed there.
