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
