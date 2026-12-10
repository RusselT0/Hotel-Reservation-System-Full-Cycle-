# Bella Vista UI handoff

Recorded November 25, 2026. This handoff covers the approved interface work for Bella Vista Hotel & Events Place. [DESIGN.md](../DESIGN.md) describes the design system. The [project handoff](../BELLA_VISTA_CODEX_HANDOFF.md) provides historical development context.

## Scope

The UI work covers public browsing and booking entry, account screens, the guest reservation dashboard, and the admin overview and reports. PHP changes are limited to templates and a read-only lookup for room types and photos on the guest dashboard. The lookup operates on the current guest's already-selected reservation IDs. The existing booking, availability, payment, cancellation, extension, authentication, and report calculations still handle their respective workflows.

## Account and tracking screens

- [Sign in](../pages/login.php), [tracking](../pages/track_reservation.php), [registration](../pages/register.php), [password reset](../pages/reset_password.php), and [activation](../pages/activate.php) use a shared [compact layout](../assets/css/auth_compact.css). Password reset uses the activation template in reset mode.
- First and last name appear on the same row. Labels remain visible above their fields. Account support links are grouped under **Other account options**.
- Tracking gives **Check status** and **Open receipt** distinct labels. Each button still submits its corresponding tracking action.
- [Account information](../pages/auth_account.php) omits the internal user ID for every role and removes the redundant dashboard link.
- Initial views fit within the tested screen sizes. The layout can scroll when the viewport shrinks, text is zoomed, or extra content is expanded.

## Guest dashboard and receipt

- [Reservation history](../includes/guest_reservation_history.php) defaults to photo cards and can switch to a list. Each entry shows room type, stay dates, status, booking reference, and the next relevant action. Existing room photos are shown by type, with the standard fallback when a photo is unavailable.
- **View receipt** and **Continue payment** open a [dialog on the guest dashboard](../assets/js/guest_dashboard.js). The dialog loads the existing receipt and keeps its form submissions and feedback within that view. Escape and Close return focus to the originating control.
- [booking_created.php](../pages/booking_created.php) remains the receipt route for initial booking confirmation and public tracking. The same route supplies the dashboard dialog and supports direct navigation. Dashboard forms still use the existing navigation path when the dialog script is unavailable.
- Payment, eligible cancellation, and eligible extension actions shown in the receipt use their existing form destinations.

## Homepage and availability

- [The homepage](../index.php) presents rooms and facilities, including the Event Hall, together in one responsive photo grid. Cards show capacity and rates, and the details dialog can preselect the room or facility in the existing availability form.
- The homepage footer groups existing hotel, gallery, accommodation, booking, and tracking links.
- [Availability results](../pages/availability.php) support Grid and List views using the same [view switch](../assets/js/view_switch.js) as the guest dashboard. The selected room or facility filter still determines the result set. Book Now carries the selected room, dates, and guest count to the booking page.
- Room presentation references include [Ace Hotel Kyoto](https://acehotel.com/kyoto/rooms/) and [The Hoxton Portland](https://thehoxton.com/portland/rooms/).

## Admin overview and reports

- The [admin overview](../admin/dashboard.php) links existing metrics to their relevant pages. Walk-in reservations and the cleaning queue are prominent task shortcuts. The sidebar provides the broader navigation.
- [Reports](../admin/reports.php) show **Scheduled room occupancy by night** and **Daily verified transactions** in independent [14-row pages](../assets/js/report_pagination.js). This is client-side pagination of rendered rows, so the full date range still feeds the totals and charts.
- The grouped summaries for reservation statuses, payment methods, and cancellation origins stay on one page. Report charts fit their panels on smaller screens, and wider tables can scroll within their own labeled regions.

## Admin shell, walk-in and motion (November 25, 2026, second pass)

- The [admin sidebar](../includes/admin_sidebar.php) collapses to a 76px icon rail on desktop. **Collapse sidebar** sits at the bottom, labels appear as tooltips, and the choice is remembered in the browser. Clicking a group in the rail expands the sidebar and opens that group. At 900px and below the sidebar becomes a drawer opened from the top bar menu button. Escape, the close button or the backdrop closes it, and focus stays inside while it is open. Without JavaScript the sidebar stays in the page flow. Icons are drawn in [admin_icons.php](../includes/admin_icons.php). The [shell script](../assets/js/admin_shell.js) handles collapse, the drawer and the account menu.
- The duplicate account entry is gone. The top bar name is now an account menu from the shared [admin_account_menu.php](../includes/admin_account_menu.php), with My account, Hotel website and Sign out, on all 12 admin pages. The sidebar's Account section was removed. Walk-in and Add-ons gained the top bar name they were missing, and Walk-in gained the skip link.
- [Walk-in reservation](../admin/walkin.php) is grouped into Guest, Stay, Add-ons and Payment with paired fields. Check-in shows as fixed text for today. A payment summary stays visible beside the form on desktop. The guest hint shows room capacity, and the add-ons area explains when nothing is available. **Use total** copies the estimate into the amount. The transaction reference hides for Cash. Field names and server validation are unchanged. Styles live in [admin_walkin.css](../assets/css/admin_walkin.css).
- Motion: sidebar width, drawer slide, group open/close, account menu, admin content entrance and dialog entrance. A shared [reveal script](../assets/js/bv_reveal.js) fades in homepage room cards, guest reservation cards and admin overview metrics in sequence. All of this is disabled under reduced motion, and content is visible without JavaScript.
- The admin module tabs (for example **Reservation records / Walk-in reservation**) were removed from every admin page. The sidebar groups are now the single way to move between a module's pages. `includes/admin_module_tabs.php` and its styles were deleted.
- Guest dashboard: the welcome block is one display heading, **Welcome back, {first name}**, replacing the stacked label, title and greeting. Housekeeping shares this layout. **Sign out** in the header is an outline button. **View receipt** is a secondary button, and only **Continue payment** keeps the gold primary style. Cancelled, expired and declined stays show muted photos. Cards respond to hover only on devices that support it. On phones the header fits on two rows.
- Receipt: booking references break evenly instead of splitting after `BR-`.
- Password fields on sign in, registration and activation use an eye icon instead of **Show**/**Hide**. The icon changes to a crossed-out eye while the password is visible, and the accessible label still says **Show password** or **Hide password**. The icon is drawn by [login.js](../assets/js/login.js), so the text label remains if the script does not run.
- Housekeeping dashboard: each task card leads with a large room code, followed by the task number, the floor and a colored status pill. Remarks sit in a tinted note. The confirmation checkbox is a full-width tap target above a full-width action button. Group counts read **1 task**/**2 tasks**. **Refresh tasks** is a button, and the empty state shows a check mark with a short note. Task cards fade in as they scroll into view. Only class names and display text changed; forms, fields and task rules are unchanged.
- Verified in Chrome at 1440×900 and 375×812: walk-in totals with add-ons and an extra guest, reference toggling, rail tooltips, the account menu, drawer open and Escape, and the dashboard, reservations, add-ons, reports and housekeeping pages. No console errors. The guest dashboard, list view and receipt dialog were checked with a guest account at both sizes. The housekeeping dashboard was checked with a housekeeping account whose queue was empty. Task cards were previewed in the browser with sample markup only; no database rows were created.

## Typography and motion

[Cormorant Garamond and Source Sans 3](../assets/css/global_style.css) are served locally for public display headings and interface text, respectively. The receipt dialog uses a short CSS entrance animation and honors the device's reduced-motion preference. The view switch and pagination use small standalone scripts.

## Verification

Chrome ran against a temporary PHP and MariaDB instance with synthetic accounts and reservations. The browser checks below were run during implementation.

| Check | Result |
| --- | --- |
| Account screen sizing | All five initial screens fit at 1920×1080, 1280×720, 390×844, 360×640, and 320×568. First and last name shared a row at each size. |
| Homepage and availability | Verified four catalog cards, loaded fonts, room details, both result views, the Book Now destination, and Event Hall availability. The room search used `checkin=2026-11-26&checkout=2026-11-27&facility=1&guests=1`. |
| Guest receipt | Verified room photo loading, Grid and List, two reservation receipts, cancellation returning to the open modal, Escape and focus return, mobile dialog fit, and standalone receipt access. |
| Account roles | Verified the account page for Guest, Admin, and Housekeeping with the user ID hidden. |
| Admin reports | A 26-day fixture displayed 14 rows then 12 in each table. Each pager operated independently. Checked horizontal fit at 768, 390, and 320 CSS pixels. |
| Static checks | PHP lint passed for 112 files. JavaScript syntax passed for four scripts. Git whitespace validation passed. Impeccable reported zero primary findings and 48 design-token advisories on the scanned UI files. |

### Verification limits

Payment and extension submissions were outside the end-to-end browser checks. The responsive results come from emulated Chrome viewports and the test browser ran against a disposable database.

## Requested fixes (November 25, 2026, third pass)

These changes touch booking and approval rules at the user's request. Each one is listed with the files involved.

| # | Request | What changed |
| --- | --- | --- |
| 1 | Age verification | Online booking ([booking.php](../pages/booking.php), [save_pending_booking.php](../actions/save_pending_booking.php)) and [walk-in](../admin/walkin.php) require confirming the guest is at least 18, with ID checked at check-in. The server rejects the request without it. No birthdate is stored. |
| 2 | Accidental checkout | **Check out guest** opens a second dialog with the guest, rooms and scheduled checkout. Only **Yes, check out** submits ([admin_dialogs.js](../assets/js/admin_dialogs.js)). The existing departure checkbox is still required. |
| 3 | Date conflict | [room_availability.php](../includes/room_availability.php) adds `roomBookableInAdvanceSql()`. Online search, the booking page, pending-booking save and Admin approval/cash recording now exclude only rooms that are under maintenance, out of service or booked on overlapping dates. A room that is occupied or being cleaned today can be reserved for later dates. Check-in and walk-ins still require a physically ready room. |
| 4 | Confirm password | Registration and activation confirm fields have their own eye toggle ([login.js](../assets/js/login.js) handles every `.auth-toggle-password`). |
| 5 | Hold expiration | **Simulate hold expiration** is also available when the only payments are rejected (Failed) demo payments ([admin_hold_simulation.php](../includes/admin_hold_simulation.php), `demo_hold_eligible`). The demo flag is read from `payment_evidence.is_Demo`. |
| 6 | Room type picture | The room photo is a large preview that acts as the upload button and shows the chosen file name. A new room type requires a photo on both client and server ([save_room_type.php](../admin/save_room_type.php)). |
| 7 | Approval without files | A GCash/Bank Transfer downpayment cannot be approved without an uploaded receipt. The panel shows **Receipt required**, and the server refuses the request ([admin_reservation_actions.php](../includes/admin_reservation_actions.php)). Cash at reception is unaffected. |
| 8 | Terms and Conditions | The Section V policies are added to the original booking policies rather than replacing them. The booking page keeps its original list word for word and appends the damage, no-smoking and quiet-hours rules. The full terms combine both sets into seven policies: check-in and check-out, downpayment, cancellation (72-hour full refund, less than 3 days non-refundable, hotel-initiated full refund), extra-person fees, damage, no smoking and quiet hours. They are kept in [hotel_terms.php](../includes/hotel_terms.php), and the cancellation days come from `late_cancellation_nonrefundable_days`. They appear on a [terms page](../pages/terms.php) linked in the homepage footer and in a modal ([bv_terms.js](../assets/js/bv_terms.js)) from the booking agreement. Registration and walk-in require agreement. |

Verification: PHP lint and JavaScript syntax checks passed. In the browser, the terms page and modal, the registration checkbox, the confirm-password eye, the booking-page 18+ checkbox, the room type photo picker and the walk-in confirmations were checked as Admin, and the reservation detail loaded with the new hold query. No console errors appeared. These could not be exercised without changing data: the checkout dialog (no guest is checked in), the **Receipt required** panel (pending payments without receipts have past stay dates), the hold simulation after rejection (no active holds), and a not-ready room appearing in search (all rooms are Ready). No test bookings, payments or room types were created.

## Fourth pass: audit, dark mode, richness and motion

Audit: every admin, guest-facing and public page was checked with an in-browser script (alt text, control names, labels, duplicate IDs, headings, tap targets, text contrast, sideways scroll) in both themes. Fixes: pagination links on Reservations and Users now have a 32px tap height; the availability page opened without a search now invites the guest to search instead of calling the server and showing "Unable to load results"; the last hard-coded grey text was below 4.5:1 and now uses the muted-text token.

| Area | Change |
|---|---|
| Dark mode | About 340 hard-coded colours across 24 stylesheets were moved to role tokens, and a dark palette was added. The theme follows the device setting until a visitor picks one with the toggle in the navbar, guest/housekeeping header or admin top bar. The choice is saved in `localStorage` (`bv-theme`). |
| Carousel | Clicking the photo on either side moves to it. Side photos tilt back with a slight blur, on hover brighten, lean in and show a pointer cursor. Touch users can swipe. The arrow buttons now use SVG icons. Keyboard and screen-reader users keep the arrow buttons; the side photos stay hidden from assistive technology. |
| Hero | Larger serif headline, a detail line ("Established 2021 · Boutique hotel & events place", from the existing About copy) and a staged entrance with scroll parallax. On phones the headline is placed below the wrapped navigation. |
| About | A framed photo rising into the hero band, with a gold drop cap. |
| Room cards | A price tag on the photo, a capacity icon, the photo zooming on hover, the card lifting, and a gold underline drawn under the title. |
| Admin | Metric cards are tinted by meaning (pending approval turns amber when above zero, ready rooms green, receipts gold), with icons and count-up numbers. Quick links became icon tiles. Empty tables show an icon. Trend arrows were not added because there is no period-over-period data, and adding it would require new queries. |
| Texture | Paper grain on public and guest pages, plus gold hairline ornaments under landing section headings. |

No PHP data, query or validation logic changed; the edits are markup classes, CSS, presentation JavaScript, and display-only metric keys (`icon`, `tone`) in `admin/dashboard.php`.
