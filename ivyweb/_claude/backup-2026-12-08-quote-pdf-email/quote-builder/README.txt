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
