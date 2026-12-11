# ScrapHub

A campus circular marketplace and upcycle network for PUP Sta. Mesa students to trade, sell on a budget, or give away leftover project materials so supplies do not go to waste.

## Features
- **PUP Webmail OTP Verification:** Restricts access to `@iskolarngbayan.pup.edu.ph` student webmail accounts with 6-digit verification codes, resend cooldowns, and guidelines acceptance.
- **Multi-Photo Scrap Posting & Editing:** Upload multiple photos (JPG, PNG, WEBP, GIF) with preview thumbnails, listing types (`For Trade`, `Budget Sell`, `Freebie`), condition tags, preset tags, custom tags, and campus meetup spots.
- **Photo & Edit Guardrails:** Blocks saving posts with zero photos remaining, enforces required fields and conditional offers, and locks editing on completed or admin-hidden posts.
- **Marketplace Filtering & Sorting:** Filter and sort listings by keyword, listing type, meetup spot, program, tags, and price.
- **My Locker, Claims & Star Ratings:** Claim available items, release active claims, mark transactions as completed, submit 1 to 5 star ratings that update seller ratings, and manage posted or claimed items.
- **Moderation & Role View:** Supports Student View and Admin View role switching, soft-hiding posts with a moderation reason, Locker notices for affected owners, and restore or purge actions.
- **JSON & Local File Storage:** Stores data in JSON files (`listings.json`, `reports.json`, `support.json`) and media in `uploads/` without requiring an SQL database.
- **Responsive Layout:** Adapts across desktop and mobile screens, including a landing page (`landing.php`) paired with `uploads/landingpanel.jpg`.

## Files
- `landing.php` - Landing page, PUP webmail sign-in, and 6-digit OTP verification flow
- `otp_helper.php` - OTP generation, PHPMailer sending, expiry, and attempt limits
- `index.php` - Main marketplace feed, filters, posting and edit forms, post details, profile, settings, and My Locker
- `style.css` - Global styling, landing panel layout, cards, modals, and responsive media queries
- `app.js` - Client-side interactions, previews, photo removal checks, and form helpers
- `listings.json` - Stored marketplace listing records
- `reports.json` - Stored listing reports
- `support.json` - Stored support submissions
- `uploads/` - Uploaded item photos and static visual assets (`landingpanel.jpg`, `banner.png`, `logo.png`, `mainbg.png`)
- `README.md` - Setup and project overview

## How to Run Locally
1. Copy the `scraphub` folder into your local PHP server directory (for example, `xampp/htdocs/scraphub`) and ensure `uploads/` and the `.json` files are writable by PHP.
2. Check your PHP upload limits (`upload_max_filesize` and `post_max_size`) so test photos upload without hitting size limits.
3. Start Apache/PHP or open a terminal in `scraphub` and run:
   ```bash
   php -S localhost:8000