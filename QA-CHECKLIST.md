# Form Vault - QA checklist (run on a real WP site with Divi or Contact Form 7)

First run `php tests/run.php`. The list below is what it cannot see: a real browser,
real Divi, real GA4, real updates.

Status 2026-07-28: deployed to the first live site - activation, table
self-heal, backend screens, settings, and the full legacy migration are
verified working there (sections 0 and 3). The remaining unchecked items
(live capture, attribution, spam, GA4) are the next site session's one-pass
matrix. On a new client site: staging / behind a fresh backup - never live.

## 0. Launch gates - RESOLVED on the first site (2026-07-28)

- [x] **Divi submit hook**: `et_pb_contact_form_submit` (3 args,
      `field_id => {label, value}`) confirmed against a reference
      implementation (Divi 4 + 5). Final confirmation = the first live
      submission below.
- [x] **Old plugin storage**: premium "Divi Contact Form DB" (`divi_cf_db`,
      `sb_divi_cfd` wrapper meta) mapped exactly and VERIFIED end-to-end -
      3 submissions migrated clean, old plugin retired. wp.org variant
      (`lwp_form_submission`) mapped from source. Unknown variants: adaptive
      mapper + on-screen skip diagnostics + `dfv_legacy_source` pin filter.
- [ ] **Binary IP round-trip**: submit once, check the detail view shows a valid
      IP (VARBINARY via `$wpdb->insert` - likely fine, confirm on the first
      live submission).

## 1. Activation / scaffold

- [ ] Activate on a Divi site: no notices/fatals; `{prefix}dfv_submissions` table created;
      `dfv_settings` / `dfv_version` / `dfv_db_version` options exist.
- [ ] Activate on a site without Divi and without Contact Form 7: "No supported form found", admin works, no fatal.
      With Contact Form 7 only: no notice.
- [ ] Deactivate: data + table survive. Uninstall with purge OFF: data survives.
      Uninstall with purge ON: table + options gone.

## 1b. Update and move of a site from before 2.0.0 (on a COPY of a real site first)

- [ ] Update 1.2.0 to 2.0.0 through the Plugins screen: still active, folder still `divi-form-vault`,
      same number of leads, same settings, GA4 for Contact Form 7 is off.
- [ ] After publishing: the source archive of the tag in `divi-form-vault` (GitHub > Tags > zip) has
      `divi-form-vault.php` at the top and no `form-vault.php`.
- [ ] The next update after 2.0.0 is offered from the repository `divi-form-vault`.
- [ ] Move to the new folder with the steps in README.md: notice shows, no fatal, same number of leads after each step.
- [ ] With "Delete all data on uninstall" ON: deleting the old one keeps all leads.
- [ ] A new install of `form-vault-X.zip` gets its next update from the repository `form-vault`.

## 2. Capture + resilience

- [ ] Submit each Divi contact form on the site: exactly ONE row per submission,
      correct form id/name + page id/url/title, all fields readable.
- [ ] Two forms on one page: both capture with distinct form ids.
- [ ] Break the site's email (e.g. bad SMTP): submission still lands in the vault.
- [ ] Failed Divi validation (required field empty / wrong captcha): NO row stored.

## 2b. Contact Form 7

- [ ] Submit: one row with source `cf7`, all fields, page, UTMs. Detail says the email was sent.
- [ ] Break the email: one row, "Not sent", and the card at the top says "Needs you now".
- [ ] Spam and mistakes in the form: NO row. File field: only the name of the file. Quiz answer: not there.
- [ ] `IHTEST` in a field: row under "Tests", not in Numbers, no GA4 event.
- [ ] GA4 with the switch on: ONE `generate_lead` after the thank-you message, also with a page cache, also after a reload.
- [ ] A site that counts these forms with GTM itself: switch off, no second event.

## 3. Import (on a site with old-plugin data) - VERIFIED 2026-07-28

- [x] Detection + count correct (3 divi_cf_db submissions found).
- [x] Import: rows landed with clean fields + page + timestamp, `source = legacy`, status Read, no attribution.
- [x] Re-run import: 0 new rows (idempotent). Old plugin's data untouched.
- [x] Old plugin retired (removed by the site owner after verification).

Again for 2.0.0, with version 1.9.1 of the old plugin (its enquiries are the post type `divi_cf_db`):

- [ ] The notice names the right number, and nothing is copied before the click.
- [ ] With more than 200 enquiries the page goes on by itself ("Copying: 200 of 655") and ends with "655 of 655".
- [ ] Two or three leads compared with the old plugin: date, fields, page.
- [ ] The old plugin is off after it and still has its enquiries when it is switched on again.
- [ ] Pressed again: "New now: 0", the same number of leads.
- [ ] One copied lead deleted, pressed again: it stays away, and the text says so.
- [ ] Updated from version 1 with an import: the text above the button promises that deleted leads stay away, or warns
      that they can come back when that import left something out.
- [ ] The offer says what to do first when somebody asked to be erased.
- [ ] With enquiries older than "Keep enquiries for": the notice names their number and a date in 30 days.

From "Advanced CF7 DB" (2.2.0):

- [ ] The notice names that plugin and the right number. Nothing is copied before the click.
- [ ] Two or three leads compared with the old plugin AND with their emails: date and time, fields, form, "&" in a text.
      Take one from the first year and one from the last month, because old versions saved the time in another way.
- [ ] A lead with a file: the link on its page downloads the file, also a Chinese name. Logged out, the same link gives
      nothing.
- [ ] That lead deleted: its file is gone from `uploads/advanced-cf7-upload`, all others are there. Settings > Data & Privacy
      has a line with its number.
- [ ] Old enquiries and new ones of the same form stand under one form in the filter.
- [ ] With both old plugins on one site: one click copies both, and the numbers are the sum.

## 4. Attribution

- [ ] Visit `/?utm_source=google&utm_medium=cpc&utm_campaign=qa` -> browse 2 pages -> submit:
      row carries those UTMs + landing page + referrer.
- [ ] Second visit with different UTMs then submit: last-touch shown, first touch
      preserved in detail (`_first_touch`, model = both).
- [ ] Direct visit (no UTMs): row has landing page + referrer, empty UTMs, still captures.
- [ ] Device column: desktop vs phone submission classify correctly.

## 5. Spam

- [ ] Fill the hidden `dfv_hp_website` field (dev tools) and submit: row flagged spam.
- [ ] Paste 3+ URLs in the message: flagged spam.
- [ ] Normal submission: NOT flagged. Mark spam / genuine toggles work (row + bulk).
- [ ] Spam rows excluded from analytics lead figures; visible under the spam filter.

## 6. Backend list + CSV

- [ ] A Divi form is called after its page, a second one on the same page "... 2": list, filter, CSV, "By form".
- [ ] On a phone each row shows the date, the name and "Sent" / "Not sent" before it is opened. No screen scrolls to the side.
- [ ] Kinds, form, time and search together narrow correctly. "Choose dates" shows two dates, "Search" starts it.
- [ ] One enquiry shows all fields, and under "Details" where the visitor came from. Opening it removes "New".
- [ ] "Copy the enquiry" copies the text, also when it is pasted into WhatsApp. Without https the text is shown to copy by hand.
- [ ] "Done": it leaves "Needs you now". "Undo" brings it back. "Mark these N as done" asks first and takes only what the
      search shows.
- [ ] "Choose several": spam, not spam, opened, new, delete (asks first). Number in the menu = New ones without spam and tests.
- [ ] "Download this list for Excel" has exactly the list; opens clean in Excel (names in Chinese, no formula).
- [ ] After an import from the old plugin: an enquiry that was there twice is one line, the detail says "saved twice", and
      the number of rows in the table did not change. Delete one: both rows are gone.
- [ ] With GuardNgin: nothing says "All fine" as long as "Not checked yet" is not 0, except the words "Nothing to do now".

## 7. Numbers

- [ ] The tiles and bars are the same as the numbers in the list for the same filter, each enquiry once.
- [ ] The bars of the last 30 days match the days. A click on a page, form or source opens the list with it.

## 8. GA4

- [ ] With GTM present: submit -> `generate_lead` visible in GA4 DebugView with
      page/form/utm/device params; `lead_source = divi_form_vault` for Divi, `form_vault` for Contact Form 7.
- [ ] With a Measurement ID configured (no GTM): gtag loads, event fires.
- [ ] Reload the thank-you page: NO duplicate event. Spam submission: NO event.
- [ ] Param names match the Request-a-Quote plugin (unified IH schema).

## 9. Data & Privacy tools (Settings > Data & Privacy)

- [ ] Export ALL streams a complete CSV.
- [ ] Delete by id / date range / email each delete exactly the matching rows, after the confirm.
- [ ] "Import from the old plugin" is there as long as the old plugin has enquiries.
- [ ] `wp cron event list | grep dfv` shows one daily `dfv_cleanup`.
- [ ] New site: "Keep enquiries for" says 5 years. Each choice shows how many are older now.
- [ ] Site updated from 1.x with leads older than 5 years: notice on the dashboard with number, date, export and
      setting; `wp cron event run dfv_cleanup` deletes no lead in the first 30 days.
- [ ] "Keep until I delete them": the notice is gone and nothing is deleted.
- [ ] A shorter time: the page and the notice say a date 30 days from now. A longer time: no new date.
- [ ] Erase Personal Data for a user of the website: submissions without that address in a field stay, and the result
      lists them.
- [ ] Tools > Export Personal Data and Erase Personal Data find the leads of one email address, and no others.

## 10. Reusability / polish

- [ ] Both Settings tabs save + persist; defaults sane on a fresh site.
- [ ] Admin screens usable at 375px width. Site front-end unchanged visually.
- [ ] With a page cache (WP Rocket etc): attribution cookie still captured
      (JS runs on cached pages) - and purge the cache after plugin updates.
- [ ] Table upgrade path: bump `DB_VERSION` on a schema change and confirm dbDelta applies it.

## A file in a Divi form (since 2.4.0)
- [ ] GuardNgin is 1.5.17 or newer. The field has the Field ID `fv-file`, and the page shows a button on computer and phone.
- [ ] One form with a PDF and one with a photo from an iPhone: the email has the file, and the page of the enquiry downloads it.
- [ ] A Word file and a file over the limit: a red text under the title, and nothing is kept.
- [ ] The required field left empty: Divi asks for it.
- [ ] The address of a file in `uploads/form-vault-files/` gives 403. Settings > Data & Privacy shows no warning.
- [ ] The cache plugin: the page from the cache takes a file too.
- [ ] The test enquiries deleted: their files are gone.

## A phone number with a country code in a Divi form (since 2.5.0)
- [ ] The field has the Field ID `fv-phone`. The page shows a flag and the country code of the website, on computer and phone.
- [ ] On a real iPhone and a real Android phone: the list is inside the screen also with the keyboard open, and the page does
      not get bigger.
- [ ] Search for a country, choose it, send: the email and the enquiry have the whole number with the country.
- [ ] `0` and `+` at the start: no double code in the email.
- [ ] On Windows the flags are pictures, not letters.
- [ ] With the keyboard only: Tab, Enter, type, arrow, Enter, Escape.
- [ ] The required field left empty: Divi asks for it by its name.
- [ ] With the cache plugin and its late scripts: the button appears at the first touch, and the form sends the country.
