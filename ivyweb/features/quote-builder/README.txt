Trash Flow Quote Builder (WordPress plugin)
============================================

Quote pricing logic ported from the Hauler Portal (includes/portal-quote.php,
portal-quote-html.php, portal-quote-pdf.php). Same catalog, station tiers,
service contract and SaaS /18 math. Reps type in the numbers -- no database
connection.

Install
  Plugins > Add New > Upload Plugin > trashflow-quote-builder.zip > Activate.
  Needs PHP 8.0+.

Shortcode
  [tf_quote_builder]  -- put on any page. Logged-in users who can edit posts
  see the builder; "Generate quote" saves it and shows the quote on the same
  page with Download PDF / Copy to new quote / Start a blank quote.

Admin menu: TF Quotes
  All Quotes   - every generated quote, search by business name or Hold List ID
  New Quote    - same builder as the shortcode
  Settings     - default validity days, PDF logo

Pricing
  Capital: one-time software + service contract shown separately
           (12% of software per year, or 1% per month).
  SaaS:    (software + 12% annual service) / 18 = one monthly price.
           AVS, TeleRoute, Cloud, Route Optimization billed as separate monthly lines.
  Station tiers: station 1 = 100%, 2-8 = 50% each, 9+ = 25% each.
  Prices live in includes/quote-engine.php -> tfqb_catalog(), or override
  with the 'tfqb_catalog' filter.

Other rules
  - Hold List ID is optional. A new quote for the same ID marks earlier
    active ones "Superseded". Quotes past their valid-until date show "Expired".
  - Default validity 90 days, per-quote 1-365.
  - No commission anywhere.

Permissions
  edit_posts to build/view quotes (filter 'tfqb_capability'); manage_options for Settings.

Download PDF and Email to customer (v1.4.0, 2026-12-08)
--------------------------------------------------------
Download PDF builds a real PDF on the server (dompdf, bundled in
ivyweb/vendor/dompdf) and downloads it, e.g.
"Jeff's Junk - Trash Flow Quote TF-261208-67695.pdf". No print dialog.
Same template and stylesheet as the on-screen quote (includes/quote-pdf.php
adapts the CSS: fonts from assets/fonts, no CSS variables, line spacing
matched to the browser). Font metrics are cached in
wp-content/uploads/ivyweb-pdf-cache. If the library is missing or a PDF
fails, the old print page opens instead with a note.

Email to customer (saved quote, includes/quote-email.php): a pop-up with To
(Hold List contacts listed), Cc, Subject, Message, the PDF attached and
"Send a copy to me" (Bcc). Nothing goes out until the rep clicks Send email
and confirms. Each send is logged on the quote (post meta _tfqb_emails) and
the last one shows next to the button. Expired/superseded quotes can't be
emailed. Default subject/message and placeholders: Quote Settings.

Sender (Quote Settings → Emailing quotes → "Send as the salesperson"):
  on  (default) From: and Reply-To: the rep who prepared the quote.
      This only works if the site's mail setup may send as that address:
        - Microsoft 365 SMTP (e.g. WP Mail SMTP signed in to one mailbox):
          that mailbox needs "Send As" permission for each rep, and turn
          off "Force From Email" in the SMTP plugin, or M365 rejects it /
          rewrites it.
        - Own relay: trashflow.com's SPF must include the server, or mail
          lands in spam.
  off From: the site's normal address, shown as "Jeff G (Trash Flow)";
      Reply-To: is still the rep, so replies reach them.
Test by sending a quote to a personal Gmail and checking From and spam.

Proposal package (v1.5.0, 2026-12-10)
-------------------------------------
"Download PDF" and "Email to customer" now give the customer one proposal
PDF instead of the plain quote + separate sell sheets:
  cover ("Prepared for {business}", the rep's message, rep contact)
  → Overview → the quote → "What you're getting" (a feature section per
  quoted module) → "Included with every Trash Flow license" (Cloud,
  Access Control, TrashBilling.com, Offsite Backup with a service contract,
  Tech Support) → "Worth knowing about" (AVS / TeleRoute / Route
  Optimization when they have Routing but not those; Cloud if unticked),
  each marked "Available add-on — not included in this quote".
Add-on quotes: cover, quote, the added modules and relevant add-ons only.
Accounting Link, State Reports, Scale House/Interface get no section
(TipTicket covers Tip Ticket and scales). Free months on the quote drive the
"First N months included" / Cloud "Free for the first N months (D days),
then $X/month" lines. Sections are never split across pages.
"Quote only PDF" on a saved quote downloads just the quote sheet.

Wording: Office → TF Proposal Package (admins only; reps can't change it).
Per section: on/off, title, heading, text, notes, Key Features, icon, and
"Restore the original text". Untick "Send the proposal package" to go back
to the plain quote PDF.

New quotes start with Cloud ticked, and the quote's Cloud line reads
"Free for the first N months (D days), then $X/month".

Files: includes/package-content.php (text from the 2026 Full Packet),
package-rules.php (which sections, tags, notes), package-html.php (layout,
PDF), package-settings.php (admin screen), assets/package/ (SVG artwork
taken from the packet + package.css), assets/fonts/Catamaran-*.ttf (OFL).
Tests: php features/quote-builder/tests/package-test.php
Samples: php features/quote-builder/tests/package-render.php /tmp/pkg

Deals: one workflow from quote to signed (v1.6.0, 2026-12-10)
-------------------------------------------------------------
A saved quote is a deal with one status:
  Quote ready → Emailed → Accepted → Out for signature → Signed
  (closed: Expired, Superseded, Cancelled)
The stage comes from the quote's status, its email log and the agreement
record E-Sign keeps on it — nothing extra is stored (includes/deal.php).

The saved quote shows a step bar and one "next step" box:
  Quote ready  Email to customer (primary) · Mark accepted
  Emailed      Mark accepted (primary) · Email again
  Accepted     rep: "With the admin team"; admin team: send-to with copy
               buttons, Download agreement PDF, the BoldSign steps, Mark sent
  Out for sig. rep: status; admin team: Mark signed
  Signed       done (the rep gets an email; no file, no link to it)
Download PDF and a More menu (Quote only PDF, Copy, Start a blank quote,
agreement PDF/preview, Undo accepted, Cancel agreement, Delete) sit below.

One message per deal: "Message to the customer" under the buttons. It prints
on the proposal cover and the purchase agreement (600 characters max).

One list: My quotes / All quotes has a Stage column and stage chips. The
admin team's queue is "Ready to send". E-Sign → Ready to send (with the
count) opens it. The admin team (ivy_esign_agreements) sees every quote and
can open the quote screens; only admins or the quote's rep can delete it.
Hooks for E-Sign: tfqb_deal_buttons, tfqb_deal_next, tfqb_deal_more,
tfqb_quote_notices. Tests: php features/quote-builder/tests/deal-test.php
