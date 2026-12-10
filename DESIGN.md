---
name: Bella Vista Hotel & Events Place
description: Warm, understated hospitality for guests and clear, efficient hotel operations for staff.
colors:
  primary: "#353E2B"
  secondary: "#A18C64"
  cream: "#F2EFE7"
  white: "#FFFFFF"
  text: "#252B23"
  admin-background: "#F7F7F2"
  border: "#E4E6DF"
  action-gold: "#795F2D"
  action-gold-hover: "#625338"
  muted-text: "#525C50"
  control-border: "#767F70"
  status-success: "#27613C"
  status-success-bg: "#E8F2E9"
  status-warning: "#795F2D"
  status-warning-bg: "#FFF1D5"
  status-error: "#9F2929"
  status-error-bg: "#FBE9E7"
  status-info: "#24557A"
  status-info-bg: "#E7F0F7"
typography:
  body:
    fontFamily: "Source Sans 3, Arial, sans-serif"
    fontSize: "1rem"
    fontWeight: 400
    lineHeight: 1.6
  display:
    fontFamily: "Cormorant Garamond, Georgia, serif"
    fontSize: "2rem"
    fontWeight: 600
    lineHeight: 1.1
rounded:
  control: "8px"
  panel: "12px"
spacing:
  sm: "8px"
  md: "16px"
  lg: "24px"
  xl: "32px"
components:
  dashboard-panel:
    backgroundColor: "{colors.white}"
    rounded: "{rounded.panel}"
  primary-action:
    backgroundColor: "{colors.primary}"
    textColor: "{colors.white}"
    rounded: "{rounded.control}"
---

# Bella Vista design system

## Overview

**Status:** design foundation and source-code audit, 24 November 2026. The YAML records existing shared brand colors and the component/spacing direction derived from the current CSS. Phase 2 shared contrast, focus, typography, control sizing, dialogs and status treatments are implemented; Phase 3 landing, gallery and room catalog refinement is implemented; other page-specific refinement and interactive accessibility verification remain. Read BELLA_VISTA_CODEX_HANDOFF.md for business rules and milestones.

The experience should feel like a welcoming boutique hotel with a natural olive, cream and muted gold identity. Real hotel photography provides warmth and character. Use the shared public navbar markup and common responsive styles on the landing, availability, booking and receipt pages. The home navbar overlays the hero, and inner pages use a solid olive sticky navbar with the same logo, links and spacing. Preserve the original open landing navigation and hero text directly over the photograph; do not introduce a hero box or collapse the five navigation destinations into a menu. Use restrained text shadows for readability and verify contrast on the actual photograph. Preserve the existing logo, brand, PHP pages, CSS separation and server-validated workflows. The public site invites discovery and booking; guest pages explain reservation and money clearly; admin and housekeeping prioritize fast, predictable operations.

Use Impeccable for design review and accessible refinement, and Ponytail for simple, maintainable implementation. Preserve Bella Vista's approved original design. Do not use Awesome Design MD.

### Initial audit (source-level)

| Priority | Observed evidence | Improvement |
|---|---|---|
| Critical | Receipt primary button uses white on #A78C51; contrast 3.22:1. Global gold #A18C64 on white is 3.26:1. | Use green or an accessible darker gold for text-bearing actions. |
| Critical | Muted #747B70 is used on white (4.37:1) and admin #F7F7F2 (4.06:1). | Darken supporting text; verify every state. |
| High | Several form styles remove native outlines (availability_form.css, booking.css, booking_created.css, login.css); some provide replacement focus styles. | Verify visible focus on every control, including input errors and dark panels. |
| High | Guest revision polling reloads clean pages and defers on dirty forms/dialogs. | Preserve scroll and keyboard focus; announce updates politely and provide an explicit refresh option. |
| High | Gallery has labeled controls and keyboard input; room cards and charts use JS. | Verify hidden slides are not focusable, provide accessible names and readable chart data. |
| Medium | Shared colors exist in global_style.css, but receipt, login, dashboard and other styles define overlapping tokens. | Consolidate shared semantic roles incrementally without a framework or broad CSS rewrite. |
| Medium | Admin sidebar, module tabs and reservation modal tabs already exist. | Preserve grouping, standardize sizing, test narrow screens, focus return and active states. |

This is an initial static audit, not a WCAG conformance certification. Rendered mobile, keyboard, screen-reader and performance checks remain to be performed.

## Colors

Preserve olive for headers, navigation and primary actions, cream for public backgrounds, white for content and existing muted gold as a decorative accent. Dark readable text dominates. The global primary on white achieves 11.20:1 and on cream 9.75:1.

Implemented accessible semantic tokens for Phase 2:

| Role | Target | Usage |
|---|---|---|
| Primary action | #353E2B with #FFFFFF | Book, submit, approve |
| Accessible gold | #795F2D | Gold text or white-text secondary emphasis (6.02:1 on white) |
| Muted text | #525C50 | Supporting copy (6.50:1 on admin background) |
| Control border | #767F70 | Text inputs on white surfaces (4.17:1) |
| Error | #9F2929 | Error text and destructive actions |
| Success | #27613C | Verified and completed indicators |
| Warning | #795F2D | Pending payment, approaching deadline |
| Info | #24557A | Informational notices |

Use explicit text with status colors. A cancellation, unpaid balance or room readiness state must be understandable in grayscale. Check all foreground/background pairs, including focus, hover, disabled and banners on photographs. Require 4.5:1 for normal text, 3:1 for large text and applicable control boundaries/icons. Light decorative borders can remain where they are unnecessary for identifying controls.

### Theme roles and dark mode

Colors are applied through role tokens in [global_style.css](assets/css/global_style.css), never raw hex in page styles: `--primary` (olive fill), `--ink-strong` (heading and emphasis text), `--on-primary` (text on olive and on photographs), `--surface`, `--surface-muted`, `--surface-tint`, `--cream` (page), `--chrome` (navigation, sidebar and footer bands), `--gold-ink` (gold text), `--action-gold` (gold fills), `--focus-ring`, `--hairline-gold`, plus the status pairs.

Dark mode is a warm olive charcoal, an evening version of the cream stationery: page #13160F, surface #1C2118, text #E4E1D6, headings #F2EFE7, gold text #D9BD87, focus ring #D9BD87. `includes/theme_head.php` sets `html[data-theme]` before first paint from the saved choice or the device setting, and every header carries the sun/moon toggle (`includes/theme_toggle.php`). Light remains the no-JavaScript default.

## Typography

Use locally hosted Source Sans 3 for body and interface text and Cormorant Garamond for public display headings. Use Arial and Georgia as fallbacks. Use rem-based sizes; body 16px equivalent, labels and table content 14–16px, supporting text at least 14px where practical. Public display headings may be 32–48px (fluid), page titles 26–34px, section headings 20–24px. Use medium or semibold headings with normal sentence case, reserved uppercase for short brand lettering. Line heights 1.5–1.6 body and 1.2–1.35 headings. Allow text zoom and wrapping of booking codes, long names and Philippine peso totals. Align numeric amounts consistently.

## Layout

Use the existing public container (90% width, max 1100px), comfortable imagery and clear booking entry point. Target spacing rhythm 4, 8, 12, 16, 24, 32 and 48px. Preserve the 248px admin sidebar and max 1440px workspace on desktop where appropriate. At narrow sizes, stack panels and provide an accessible collapsible navigation. Forms use a single column on mobile, with paired fields on the same row when their labels and inputs fit. Tables may scroll in a labeled region when two-dimensional data requires it; the full page must not horizontally scroll at 320 CSS px. Keep important actions visible without sticky layers obscuring focus. Check 320, 390, 768, 1024 and 1440px, 200% text zoom and 400% browser zoom/reflow.

Page direction:
- Landing: real hero photograph, readable booking search, a shared photo grid for rooms and facilities with visible rate and capacity, original layered photo gallery, contact information.
- Availability and booking: clear dates and guests, room image/amenities, cost breakdown, review/terms and payment steps with purposeful hierarchy.
- Receipt and guest dashboard: reservation reference, status, deadlines and actionable next step; distinguish confirmed and proposed extension totals. Preserve access for guests without accounts.
- Admin: grouped sidebar, quick metrics, searchable reservation lists, compact tables, existing reservation detail tabs, report charts beside equivalent data.
- Housekeeping: prominent room number, floor, task status and next action; easy mobile operation.

## Elevation & Depth

Use flat white surfaces against cream or neutral backgrounds with gentle borders. Reserve a restrained shadow for overlays and important floating surfaces. Dialogs need an obvious scrim and a clear close action. Limit decorative effects on operational pages. On photography, use a localized treatment behind text when contrast is otherwise insufficient.

### Motion

Expressive but calm, with an exponential ease-out (`--ease-out-expo`) and a soft spring for dialogs (`--ease-spring`). One authored moment per surface: the landing hero headline sharpens from blur while the photo settles, then the lede, detail line and search follow; the photo drifts with scroll (CSS scroll timeline, where supported). Cards rise with a slight blur and their photos wipe open; admin metrics count up; pages cross-fade with the navigation held still (cross-document View Transitions); switching theme spreads from the toggle in a circle. Everything has a reduced-motion fallback that shows the final state.

### Stationery details

A faint paper grain covers public and guest pages (not admin). Section headings on the landing and terms pages use a gold hairline ornament (`.bv-ornament`). The about section has a framed photo with an offset gold hairline and a gold drop cap.

## Shapes

Use a modest 8px control radius and 12px card/dialog radius. Use pills sparingly for compact status labels, with descriptive text. Keep input borders distinct and icons consistent. Avoid excessive nesting of cards or oversized rounded containers.

## Components

- **Buttons and links:** one primary action per task area, secondary outline or text links, accessible destructive confirmation. Comfortable 44x44px touch target where practical; WCAG 2.2 minimum 24x24 CSS px or applicable spacing exceptions. Visible keyboard focus with a 2–3px outline and adequate contrast; use a light ring on dark backgrounds.
- **Forms:** persistent associated labels, required indication in text, fieldset/legend for grouped options, suitable input types and autocomplete; hints and errors linked with aria-describedby. Use existing feedback dialogs for application messages, identify the invalid field and return focus to it after dismissal. Keep server validation authoritative.
- **Dialogs:** native dialog with accessible title, meaningful opening focus, Tab within modal, Escape or visible Close and focus restoration. Confirm potentially irreversible actions. Use scrollable content and responsive action placement.
- **Tabs and disclosures:** preserve reservation groupings; expose selected/expanded state and support keyboard navigation. Use native details/summary for histories where suitable.
- **Images:** informative alt text for room photographs, empty alt for purely decorative images; preserve actual images and provide fallback. Preview upload with persistent label. No misleading descriptions.
- **Status and chart components:** textual badge and optional icon; show exact data table or summary for every chart. Announce meaningful asynchronous changes using polite status regions. Avoid repetitive countdown announcements.
- **Navigation:** landmarks, one meaningful main heading, sequential heading structure, skip link, current-page indication, descriptive labels and predictable order.

### Interactive JavaScript roadmap

Reuse current scripts and native browser controls. Implement in the relevant page phase.

| Priority | Interaction | Behavior and accessibility |
|---|---|---|
| 1 | Accessible dialogs, tabs and mobile navigation | Keyboard open/close, Escape, focus return, state attributes, no unreachable controls. |
| 2 | Booking progress and price preview | Indicate current step and compute preview from existing pricing data; announce meaningful balance changes; retain server calculation and confirmation. |
| 2 | Gallery and room details | Manual previous/next, current slide, optional restrained transitions; pause any future autoplay and keep keyboard access. |
| 2 | Live reservation updates | Preserve existing polling, announce update once, keep user's form, focus and scroll; provide refresh control. |
| 3 | Admin filters and disclosures | Responsive filtering or search with result count, clear filters, collapse history; honor existing server filters and pagination. |
| 3 | Report chart interaction | Tooltips, date filtering and accessible data equivalent; maintain server report totals. |
| 3 | Image upload preview | Existing preview with file type/size guidance, useful accessible status and fallback. |

Animation should clarify a state change: short 120–200ms opacity or transform transitions, and disable nonessential motion and smooth scrolling under prefers-reduced-motion. Use no new JS framework. Avoid hover-only interactions, drag-only controls, decorative parallax and autoplay as defaults.

## Do's and Don'ts

Accessibility baseline: target WCAG 2.2 AA. The supplied course reference, [IT 312 - WCAG.pptx.pdf](https://chatgpt.com/library?file_id=libfile_8c5f96a1ed4c8191b0ac8c58a95cf82c&account_id=personal), pp. 13–32, covers contrast, text sizing, non-color indicators, focus, labels, alternatives, keyboard traps and POUR. Use the four principles throughout: perceivable (contrast and alternatives), operable (keyboard, time, focus), understandable (clear language/errors), robust (semantic HTML and accessible names/roles/states). For detailed criteria use [W3C WCAG 2.2](https://www.w3.org/TR/WCAG22/). Preserve server-side booking, payment, refund, room availability, authentication and housekeeping rules. Timed holds/deadlines must explain expiration and provide recovery where business rules allow; assess timing exceptions explicitly.

### Implementation sequence

1. Approve this design document and accessibility baseline.
2. Shared semantic colors, typography/spacing, focus, form controls, buttons, dialogs and navigation. Shared components implemented; page-specific layouts and manual accessibility checks remain.
3. Landing, gallery and room catalog. Implemented with always-visible responsive navigation, unobstructed photo-backed hero, screen-reader gallery count, a shared grid for rooms and facilities and the layered photo gallery, accessible validation and reduced-motion-aware interactions.
4. Availability, booking, payment and receipt journeys (registered and anonymous). Implemented loading/arrival motion, availability filters with catalog-derived price/capacity limits, all configured floors, collapsible amenities, apply/clear and live result count, section navigation, collapsible add-on selection with retained quantities and live add-on/deposit estimate, local receipt preview, submission feedback, expandable reservation details and accessible update notices; preserve existing designs and server validation.
5. Guest dashboard photo cards and list, dashboard receipt dialog, compact tracking and account screens.
6. Admin dashboard with shortcuts to existing workflows and independent pagination for the daily occupancy and verified transactions tables.
7. Housekeeping mobile/tablet workflow.
8. Cross-device accessibility, regression and final polish.

For each phase: inspect actual rendered pages, make targeted CSS/HTML/JS edits, test the affected workflows and update the handoff. Do not advance to the next phase without user approval.

### Acceptance checks per phase

- Measure actual contrast in normal, hover, focus and error states, including image-backed text.
- Keyboard-only: Tab, Shift+Tab, Enter, Space, arrows where appropriate, Escape, visible focus and return from dialogs.
- Screen-reader smoke test (e.g., NVDA): headings/landmarks, labels, error message, tabs, dynamic updates and chart data.
- Mobile, zoom, wrapping and reduced-motion tests; no overlapping controls.
- Verify unchanged calculations/availability, guest access, payment evidence, extension approval, refund, staff actions and reports as applicable.
- Use browser accessibility checks plus manual verification. Automated scores alone do not establish WCAG compliance.
