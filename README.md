# Bella Vista Hotel & Events Place (PHP + MySQL + Docker)

## Start
1. Install Docker Desktop. 2. A ready-to-use `.env` is included (copy of `.env.example`) — **change the passwords**.
3. In this folder run: `docker compose up -d --build`
4. Website: http://localhost:8080  ·  Admin: http://localhost:8080/admin/login.php (user `admin`, password = `ADMIN_PASSWORD` in `.env`)
5. MySQL Workbench: host 127.0.0.1, port 3307, user/password from `.env`.

## Real Gmail emails (preview, then send)

## Stop
`docker compose down` (data is kept). To erase the database too: `docker compose down -v`.


## Customer pages
`index` (one continuous home page: hero, our story, event hall, rooms, extras, gallery, FAQ), `rooms` (details modal + unit picker), `events` (one continuous page: hall slider, details, capacity guide, photo gallery and the reservation form at the end; `/events-reserve.php` now just redirects to it), `extras` (quantity modal), `transport`, `gallery`, `about`, `policies`, `contact`, `checkout`, `receipt`, `find-booking`.
The home page now ends with a **Guest reviews** section (`#reviews`, between the gallery and the FAQ; also in the menu and footer).
Clean URLs also work through `.htaccess` (`/rooms`, `/events/reserve`, `/find-booking`, …).
* **Cart drawer** – the CART pill opens a slide-over cart (rooms with unit + dates, extras with quantity steppers, transport, subtotals, 50% downpayment). The cart lives in the PHP session; every price is recalculated on the server from the database (`includes/cart.php`, `api/cart.php`).
* **Checkout** – inline + banner validation, Terms modal, 50%/full payment, GCash/Maya/Bank tabs, reference number, optional proof upload (saved outside the web root in `/var/www/uploads`, viewable only by admins), then a printable receipt with reference `BV-YYMMDD-XXXXX`.
* **Find booking** – needs booking reference **and** email; limited to 10 attempts / 10 minutes per visitor.
* **Support widget** – FAQ pills plus a real two-way live chat with the front desk. Guest messages are saved as `chat_messages.sender='guest'` (right side, dark green); staff replies as `sender='staff'` (left side, "Front desk"). The widget polls `/api/support.php?action=fetch` every 3 s while open (15 s when closed, with a red dot for unread replies). A conversation belongs to the visitor's session (secret token), so guests only ever see their own thread.

## Admin (Staff Portal)
Log in at `/admin/login.php`, then use the menu (top-right) or the clean URLs `/admin/dashboard`, `/admin/reservations`, `/admin/events`, `/admin/transport`, `/admin/extras`, `/admin/messages`, `/admin/rooms`, `/admin/payments`, `/admin/reports`, `/admin/guests`, `/admin/housekeeping`, `/admin/staff`, `/admin/settings`.
* **Reservations / Events** – tabs, search, "New walk-in" / "New event", and a View window with Approve, Reject, Check in (optionally collecting the cash balance), Check out, Cancel and Record payment. Check-in sets the unit to Occupied; check-out sets it to Cleaning and opens a Housekeeping task.
* **Transport** – quote a fee and confirm / decline / cancel each pickup or drop-off. **Extras** – schedule add-ons per guest and edit the price list (turn an extra off to hide it from the website).
* **Messages** – live chat threads (and contact-form messages). Click a guest to slide open the conversation drawer: guest bubbles on the left, front-desk replies on the right, auto-refresh every 3 s, reply, close/reopen, **Email guest**.
* **Slide-over drawers** – Reservations, Events (and event inquiries), Transport, Extras and Messages open details in a right-hand drawer (X, backdrop click or Esc to close) with status actions and an **Email guest** button (`mailto:` pre-filled with the guest's address, booking reference and a greeting).
* **Staff login** – `/admin/login.php` is a split-screen page. Sign in with the staff email (or the username `admin`) and `ADMIN_PASSWORD` from `.env` on first run; the e-mail is the hotel e-mail set in Settings.
* **Rooms** – set each unit Available / Occupied / Cleaning / Maintenance (Maintenance blocks booking), 21-day availability matrix, edit rates and capacity.
* **Reports** – date range, chart, tables and a Print report button. **Settings** – hotel profile, GCash/Maya/bank details, downpayment %, policies text, admin password.
* The portal's extra tables/columns (`settings`, `chat_threads`, `chat_messages`, `rooms.status`, `reservation_extras.status`, …) are in `database/bella_vista_hotel.sql` and are also added automatically to an older database by `includes/schema.php`.
* Times use Asia/Manila (`includes/db.php`).

## Guest ratings & feedback
* **Database** – table `reviews` (`id`, `booking_ref`, `guest_name`, `guest_email`, `experience_type`, `rating` 1-5, `comment`, `status` Pending / Approved / Hidden, `is_featured`, `created_at`). The `CREATE TABLE` and eight approved sample reviews (plus one pending) are at the end of `database/bella_vista_hotel.sql`; `includes/schema.php` (v6) creates the same table on an existing database. Samples are inserted only into an empty table, once, so deleting them in the portal is permanent.
* **Leave a review** – the "Share your experience" button (Home > Guest reviews) and the card under a looked-up booking on **Find booking** (shown for confirmed, checked-in and checked-out bookings, form pre-filled) open one window: 1-5 gold star picker, what you are reviewing (Room Stay, Events Place, Spa & Extras, Transport), name, email (never shown publicly), optional booking reference and the review text (10-1000 characters, no links). It posts to `api/reviews.php`, which checks everything again on the server (CSRF token, field rules, a hidden spam-trap field, 3 reviews per visitor per hour) and saves it as **Pending**. Nothing guests send can approve a review.
* **Public showcase** – the home page shows only **Approved** reviews: average (e.g. `4.9 ★`) and count, then ivory cards with stars, quote, name, date and experience badge. Featured reviews come first, then the newest; six are visible and "Show more reviews" reveals the rest (up to 24). Long reviews have "Read more".
* **Moderation** – Staff Portal > **Reviews** (`/admin/reviews`): Pending / Approved / Featured / Hidden / All tabs, search, average and counts, and a menu badge with the number waiting. **Approve** publishes, **Feature** pins an approved review to the front, **Hide** keeps it but removes it from the website, **Delete** removes it for good (spam). Click a row to open the full text in the side drawer. A "Verified stay" tag appears when the booking reference and email match a real booking.

## Look & feel (v7 theme) and photos
* **Colours / fonts / spacing:** `assets/css/theme.css` (first block = colour variables). It sits on top of `style.css`; the admin portal does not load it.
* **Scroll animations:** `assets/js/motion.js` (reveal-on-scroll, hero title, parallax banners). Everything respects *reduce motion* and only animates `transform`/`opacity`.
* **Which photo goes where:** `includes/photos.php` (room photos per unit such as Room A / FR1, and each page banner). Put a new file in `assets/images/` and change the name there. Old file names (`front.jpg`, `lobby.jpg` ...) were kept, now with the new photos, so the database keeps working.
* Gallery photos are listed at the top of `gallery.php`; home-page gallery strip at the top of `index.php`.

## Latest changes
* **Admin > Rooms > Edit:** name, capacity label, rate, extra-person fee, guests covered, maximum guests, short description (card), full description and features (one per line). The full description and features appear in the room details window on the website. The database upgrades itself (schema v7), no manual SQL needed.
* **Reviews (home page):** Google-style panel (Write a review, big rating, stars, guest-review count, View all reviews) beside the list of guest reviews.
* **Landing blend:** the hero photo warms to olive while green rises from the bottom, then the page continues on forest green and fades to cream.
* **Home gallery:** big portrait cards drift left by themselves, pauses on hover/touch/drag, and the arrows still work.
* **Staff portal:** the menu now slides in from the right. A bell and a red badge on Messages show how many guest chats wait for a reply; a pop-up appears when a new message arrives (checked every 12 seconds).

## Photos, extras and forms (latest)
* **Admin > Rooms > "Photos & slider":** upload several pictures, change one, delete one and reorder the slider of every unit (Room A, FR1, Event Hall ...). The Event Hall slider is managed here too.
* **Admin > Events > "Event photos":** the pictures and captions of "Celebrations we host" on the Events page.
* **Admin > Extras:** "+ Add extra" creates a new service; "Edit" lets you change or delete its picture.
* Uploaded pictures are stored in the uploads folder (Docker volume) and served by `media.php`; the pictures that ship with the site are never deleted.
* **Event Catering Package** is now one fixed rate (default ₱6,000, change it in Admin > Extras).
* **"Other"** in "Type of event" (Events page and admin walk-in form) and in "What are you reviewing?" (review form) shows a box to type it; it is saved as "Other: ...".

## Sign-in, email preview, contact
* **Staff sign-in:** by email. Change the email or the password in Admin > Settings > Admin account (the email change asks for the current password).
* **Email preview (Send email):** the "To" address is editable; tick "Also update this guest's email" to correct it on the booking too.
* **Contact page and footer** show the email, phone and address from Admin > Settings (hotel profile).
* **Reviews** are one scrolling window (no "see more"); the review at the top is in focus.

## Things to customise
* GCash / Maya / bank numbers and the demo QR: `ACCTS` and `initPayment()` in `assets/js/script.js`.
* Prices: Admin > Rooms (room rates) and the `extras` table (add-ons). Transport has no fixed price — the front desk quotes it.

## Not finished / known limits
Real payment gateways (payments are verified manually by the admin, as designed). Transport fees quoted in the portal are recorded on the transfer but are not added to the reservation total. The downpayment % and GCash/Maya/bank values saved in Settings are stored in the `settings` table; the customer checkout page still uses its own 50% / account constants. Emails are not sent automatically.

## Scroll effects
Fade-up reveal, staggered cards, header shadow and active menu link are in the "scroll effects" block of `assets/js/script.js` (classes `rv`, `stagger`) and the "transition effects" block at the end of `assets/css/style.css`. Honors the visitor's reduced-motion setting.


## Update: dark mode, new logo, chat layout, receipt, verified reviews

* **Dark mode** - the moon/sun button in the website nav, the staff portal header and the staff sign-in page. The choice is remembered per browser (`assets/js/theme.js`, `assets/css/dark.css`). The logo shows a **sun by day and a moon with stars in dark mode** (`bv_logo()` in `includes/functions.php`, file `assets/images/logo-mark.svg`).
* **Support chat** - new header with avatar and "start over", stacked topic pills, a pill message box with a round send button (`includes/footer.php`, end of `assets/css/theme.css`).
* **Receipt** - centred card with the reference in a dashed box, status, labelled rows and a PAYMENT block (`render_receipt()` in `includes/ui.php`). Staff can print the same layout from a reservation (Print receipt button, `admin/receipt.php`).
* **Guest reviews** - reference + email verified against `reservations`/`guests`, one review per booking, gibberish refused, profanity saved as *Needs review*, optional photo (JPG/PNG/WEBP, 3 MB) stored in `uploads/reviews/` (served by `media.php`), Verified Guest badge, public admin reply, featured pin, and a 1-5 star filter on the website and in Admin > Reviews. Database changes: `database/reviews_update.sql` (also applied automatically by `includes/schema.php`).

## v14 changes (admin + transport + refunds)
* **Walk-in / New event forms** – every field is required (names, email, contact number, dates, guests); *Create* stays disabled until all are filled and the server checks them again. "If Other" is required only when Other is chosen; event Notes stay optional.
* **Record payment** – the reference number is required (Reservations drawer and Payments page), on the screen and on the server.
* **Transport = fixed rate per terminal** – no more quotes. Guests pick a terminal on `/transport.php`; the rate is added to the cart, total and downpayment. Edit terminals and rates in Staff Portal > Transport > *Terminals & rates* (starter rates: Bus terminal ₱1,500, Port / pier ₱2,000, Airport ₱3,500, **please change them**). Same rate for pickups and drop-offs.
* **Event inquiries** removed from Staff Portal > Events.
* **Notifications** (staff and website) appear in the middle of the screen.
* **Refunds** – table `refunds` (also in `database/bella_vista_hotel.sql` and `v14_update.sql`). A reservation cancelled less than 3 days before check-in is non-refundable: the flow ends with the cancellation email and no refund option is shown (the server also refuses it). Cancelled 3+ days before check-in, the *Issue refund* card appears. The 3 days are counted from the cancellation date (`reservations.cancelled_at`). Rejected reservations can still be refunded.


## v15 changes (revision after defense)
* **Roles.** `admins.role` = `superadmin` or `admin`. Superadmin: Staff, Admin accounts, Reports, all Settings. Admin (front desk): bookings, rooms, housekeeping, payments, reviews, guests, and their own account in Settings. The oldest account became the superadmin on upgrade. Manage logins in **Admin accounts**.
* **E-mail approval.** Changing a sign-in e-mail or password (Settings) only sends a request; it is applied after the one-time link (30 min) sent to the approval e-mail (default `adminbellavista2021@gmail.com`, changeable by the superadmin, also with approval) is approved. Needs `config/mail.php` working.
* **Auto check-in.** A Confirmed booking that is fully paid (and whose security deposit is received) is checked in automatically: right after a payment is saved, and by a sweep on staff page loads (waits for the hotel check-in time on arrival day). Optional cron: `docker compose exec web php /var/www/html/tools/auto-checkin.php`.
* **Pay the balance online.** Find booking shows "Pay your remaining balance online" for Confirmed bookings. The payment waits in Payments / the reservation drawer until staff confirm it.
* **Security deposit.** Amounts in Settings (room stay / Event Hall, refund days). Guests must tick the deposit agreement to book. It is paid with the balance, held, and settled after check-out (deduction + reason + optional photo, or full refund). Housekeeping tasks link to the booking.
* **Reviews.** Comment optional; offensive words, links, e-mails and phone numbers are refused when submitted; no Hide / Delete in the portal (feature + reply only).
* **Housekeeping.** Cleaning (amber) vs Maintenance (red) tasks with symbols and a colour legend; staff roles are a dropdown and the assign list follows the task type; one open task per kind per unit.
* Database changes are in `database/v15_update.sql` (also applied automatically on first load).
