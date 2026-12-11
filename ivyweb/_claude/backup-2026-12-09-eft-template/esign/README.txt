E-Sign (BoldSign) — IvyWeb feature, v1.2  (features/esign)
==========================================================
Folded into IvyWeb 2026-12-08 from the standalone "Ivy E-Sign (BoldSign)"
plugin v1.1. Same table, options and capabilities, so nothing is lost.
Deactivate and delete the standalone plugin after updating IvyWeb — until
then this copy stands down and shows a notice.

PURCHASE AGREEMENTS (works with BoldSign's web app — no API needed)
-------------------------------------------------------------------
1. Sales saves a quote. "Email to customer" on the saved quote sends it with
   the PDF attached (only when they click Send email and confirm).
2. Customer says yes → on the saved quote, sales clicks "Mark accepted",
   picks who signs (Hold List contacts are listed), and can add:
     - a Message to the customer (up to 600 characters, printed on the EFT
       page; editable later on the Agreements screen while it's Ready)
     - a Note for the admin team (not printed)
   "Email the admin team" (ticked by default) emails the agreement PDF to
   the people ticked in Settings → Purchase agreement, plus any other
   addresses listed there. Untick it while testing.
3. E-Sign → Agreements lists it as "Ready to send" (the menu shows a count).
   "Download PDF" saves the agreement to Downloads:
     page 1  the quote titled Purchase Agreement + "Accepted and agreed"
             signature, print name, title, date
     page 2  the EFT form (bank OR card, receipt email, signature)
   "Preview" shows it on screen with the BoldSign steps and a switch to show
   the hidden tags.
4. BoldSign → Create New → Create New Document → upload → add the signer →
   Next → "text tags detected" → Convert → check → Send.
5. Mark it Sent, and Signed when it comes back. The signed copy (with
   payment details) stays in BoldSign — only whoever has the BoldSign login
   sees it.

Hidden tags: every box carries a BoldSign text tag in white Courier text,
e.g. {{text|1||Bank|eft_bank_name____}}. Width comes from the tag's length
(the field ID is padded with underscores), height from its font size. A tag
never runs wider than its box (its font shrinks to fit). Labels are one word
so a space can't split a tag. Because the tag sits inside its box, BoldSign
puts the field wherever the box ends up, even if a long message moves it.
Web-app text tags can't make checkboxes, radio buttons or show/hide rules,
so the payment form is plain boxes: customer fills in the bank OR card side.
BoldSign must have text tags turned on for the account (ask their support).

PDFs are built on the server by dompdf (ivyweb/vendor/dompdf, see
features/quote-builder/includes/quote-pdf.php). If it's missing, Download PDF
falls back to the print page (Save as PDF, Background graphics on).

Capability ivy_esign_agreements = the admin team (all agreements, mark
sent/signed). Sales see agreements for their own quotes.
Stored on the quote: post meta _tfqb_agreement (incl. customer_message,
notified); quote _tfqb_status 'accepted'.
Code: includes/agreement.php (document + tags), views/agreements.php (screen,
Mark accepted, handlers). Quote builder: tfqb_quote_view_actions hook in
builder-form.php, 'accepted' status, $opts on tfqb_render_quote_html().


THE API-BASED SCREENS (need a BoldSign API key)
-----------------------------------------------

Send documents for signature from ivyweb through BoldSign. Replaces Docubee.
  - EFT Authorization: built by ivyweb from Hold List (like the quote builder)
  - Send a Document: saved BoldSign templates, or a one-off PDF
  - History, Templates
All of it works on a normal ivyweb page ([ivy_esign]) and in wp-admin (E-Sign menu).
Customers sign on BoldSign's site from the emailed link (ivyweb is internal).


INSTALL / UPGRADE
-----------------
Part of IvyWeb now — nothing to install. Needs PHP 8.0+ with cURL and mysqli. The first admin page load creates/updates the
wp_ivy_esign_sends table, grants the E-Sign capabilities to administrator/
sysadmin, and the 10-minute status check schedules itself.


SETUP
-----
1. wp-admin → E-Sign → Settings
   - BoldSign API key (BoldSign → API → API Key; sandbox key while testing).
     Or in wp-config.php:  define( 'IVY_BOLDSIGN_API_KEY', '...' );
   - Brand (BoldSign → Branding: logo, colors, sender name).
   - EFT defaults: how many payment methods customers can use (default 3),
     and "each service on exactly one payment method" (on).
   - Test connection.
   Hold List uses the same 'holdlist' entry of IVYWEB_DB_CREDENTIALS in
   wp-config.php as the quote builder — nothing extra to set up.

2. Make a page (e.g. "E-Sign") with the shortcode:
     [ivy_esign]              all screens the user can use, with tabs
     [ivy_esign view="eft"]   just the EFT form
   "Signed" emails link to this page once it's been opened once.

3. Permissions: Users → Access Control → Capabilities
     ivy_esign_send          sales reps — send, see their own History
     ivy_esign_view_all      managers — see everyone's sends
     ivy_esign_view_payment  billing — download signed payment docs (all EFT forms)
     ivy_esign_manage        whoever builds templates
     ivy_esign_agreements    admin team — every purchase agreement, mark sent/signed
   Administrator / sysadmin get all five automatically.


EFT AUTHORIZATION
-----------------
Rep: enter a Hold List ID → Load. Business, billing address, contacts and the
customer's monthly services (from their Trash Flow license) fill in. Adjust,
then Preview PDF or Send for signature.
From a saved quote: "Send EFT authorization" on the quote opens this form with
the quote's customer and monthly services (needs the one-line hook in the
quote builder — see QUOTE BUILDER below).

The form (built fresh for each customer, same look as the Word version):
  Page 1: header, customer details, email for receipts,
          PAYMENT METHOD 1 (required): bank (EFT) or card — choosing one shows
          only that side's fields; all services ticked to start,
          [ ] Add another payment method,
          Agreement + signature, title, print name, date.
  Page 2 (only if more than one method allowed): Payment Methods 2..N, each
          hidden on the signing page until the box above it is ticked. The
          customer ticks which services each method pays for. BoldSign won't
          let them finish unless every service is on exactly one method.

Services list: Trash Flow SaaS, Service contract, TeleRoute, AVS, Route
Optimization, Cloud Access, TrashBilling.com, plus two free-text "Other"
boxes. Change the list with the 'ivy_esign_service_catalog' filter.


SEND A DOCUMENT
---------------
Template: pick it, enter signer(s) (one per role), Send.
Upload:   upload a PDF, place fields in the embedded BoldSign editor, Send.
Templates collecting payment info: E-Sign → Templates → "Mark as payment".


PAYMENT INFO
------------
EFT forms are always "payment"; other sends are if the template is marked or
the box is ticked. For those:
  - Only ivy_esign_view_payment can download the signed PDF. The rep who sent
    it (and managers with only view_all) see status, not the file.
  - No CCs (BoldSign emails the completed PDF to every CC).
  - The sender's "signed" email has no attachment or link to the file.
  - Optional: Settings → "Also email signed payment docs to" a billing-only box.
Nothing is stored on ivyweb — downloads stream from BoldSign each time.
Make sure sales reps can't log into the BoldSign account that owns the API key.


STATUS UPDATES
--------------
No webhook (BoldSign can't reach ivyweb). WP-Cron checks pending documents
every 10 minutes, and History checks a few each time it's opened.


QUOTE BUILDER
-------------
IvyWeb's quote builder (features/quote-builder/includes/builder-form.php,
tfqb_quote_view_html) has one added line after "Start a blank quote":
    do_action('tfqb_quote_view_actions', $id, $rec);
E-Sign uses it to add the "Send EFT authorization" button. Without that line
everything else still works; the button just doesn't appear.


FILES
-----
ivy-esign.php           plugin header, loads everything, activation hooks
includes/api.php        BoldSign REST calls (ported from the Hauler Portal)
includes/store.php      table, capabilities, permission checks
includes/sweep.php      status polling + completion emails
includes/holdlist.php   Hold List lookups (customer, contacts, services)
includes/eft.php        builds the EFT PDF + matching BoldSign fields, sends it
includes/ui.php         shared screen frame, links, styles (front + admin)
includes/frontend.php   [ivy_esign] shortcode
views/*.php             the screens and their form handlers
admin/menu.php          wp-admin menu
assets/eft-header.jpg   Trash Flow header (from the Word form)
vendor/fpdf             FPDF 1.9 (PDF library, permissive license)
