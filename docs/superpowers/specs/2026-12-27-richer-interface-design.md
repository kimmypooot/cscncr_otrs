# Richer interface: design

**Date:** 2026-12-27. **Status:** approved by the user, calm style. **Branch:** `richer-interface`.

## Why

Participants and staff should always know what is happening: when a page is empty, when it is loading, and when they click. The approved look (`2026-12-26-new-look-design.md`) stays.

## What people see

1. **Empty states.** One shared design, in seal blue with the sun rays from the sidebar. Three types:
    - Nothing yet: what will appear here, and the next step as a button if this person can take it.
    - No match: a Clear filters button.
    - All done: a green check.
2. **Skeletons.** Shapes that match the real rows, cards and charts, shown only when a wait is noticeable. Lists show them while a filter or page change loads.
3. **Buttons and uploads.** Every save button shows a spinner without changing size. Uploads show a progress bar.
4. **Page loading.** The bar at the top is flag yellow and seal blue, not grey.
5. **Effects.** Cards that can be clicked lift slightly on hover, new content fades in, Home numbers count up, and a check draws itself after registering or checking in.
6. **Error pages.** Not found, No access and Something went wrong use the same design.

## Rules

- Every effect takes less than a third of a second, and is off for people who set their device to reduce motion.
- Waiting is announced to screen readers. Decoration is hidden from them.
- Works in light and dark, and on phones.
- The final number is always in the page for screen readers, not the counting.
- No new packages. What pages do, and what the server sends them, stays the same.

## Approaches

- **A. Improve the shared pieces once, then apply them page by page. Chosen.**
- **B. Restyle each page separately.** The pages would drift apart.
- **C. Add an animation library.** Heavier on phones, for effects CSS already does.

## Order

1. Shared pieces and staff pages.
2. Participant and public pages.
3. Effects and error pages.

## Not included

The lively style: confetti, moving backgrounds, bouncing. Also printed pages, certificates, emails, and the offline scanner's own screens beyond what the shared pieces change.
