=== Read With Care — Content Warnings ===
Contributors: ichi-nya
Tags: content warning, age gate, sensitive content, teaser
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.2.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Show a public teaser and an 18+ content warning on selected posts and pages. Readers can leave or confirm their age to continue.

== Description ==

Read With Care lets editors tell readers what to expect before they open an article. Choose a warning for a post or page and write a teaser that anyone can read. The title stays visible. Until the reader confirms, the server sends the teaser and warning form in place of the full article.

Readers can leave using the exit button or confirm that they are 18 or older to read the article at the same address. The form works with cookies enabled and JavaScript turned off. Reader messages and starter templates follow the WordPress site language. The editor interface follows the user’s WordPress profile language. English and Russian are included. Custom warning text and teasers are shown as written.

* Start with a template for adult content, strong language or sensitive material, or create your own. Each template has a heading, message, two action labels and an exit destination on your site.
* Remember a confirmation for one article or for all articles that share a warning. Choose how long it lasts and whether readers need to confirm again when a warning changes.
* Preview the article before and after confirmation. Standard archives and feeds use the public teaser. The WordPress REST API returns a public representation to readers who have yet to confirm.

== Installation ==

1. In Plugins > Add Plugin, choose Upload Plugin, select the Read With Care ZIP file, install it and activate it.
2. Open the Warnings menu. Review the three starter templates or add your own.
3. Edit a post or page. In the Read With Care panel, choose a warning, enter the public teaser, and save.
4. Read With Care needs its form cookie only on pages that require a reader confirmation. Read With Care alone asks for age or content confirmation and grants no analytics or marketing permission. With a compatible version of Bisclet active, a single form records the cookie choices and the confirmations required for the requested page. Available cookie categories are preselected on the first visit. Visitors can clear optional categories before submitting. Readers can continue with essential cookies alone, including with JavaScript disabled. Public pages, archives and REST responses send private, no-store cache headers. Disable shared page caching at your host and CDN for these responses and purge previously cached pages. Open the article in two independent browser sessions and confirm in one. The other session should still show the teaser.

== Frequently Asked Questions ==

= How do I subscribe when the site entry notice is enabled? =

After accepting the entry notice, copy the site's RSS or Atom link into your feed reader. The address contains a private token for that browser's consent and works without cookies. It expires with that consent. Withdrawing consent stops future downloads through that address, including in an external reader. Accept again to obtain a new address. Verified crawlers enabled in the settings use the ordinary feed URL. Passwords and individual post warnings still apply to feed entries.

= How do I choose which crawlers can pass the entry screen? =

In the warning settings, select “Allow verified crawlers through the site entry screen”. The default list ships with the plugin and follows its updates. Select “Edit list” to keep your own rules, one name or mask per line. Select “Restore default list” to use the bundled rules again. Save changes to apply either choice. For example, `Googlebot*` matches Googlebot and its variants. To add another operator, enter a rule such as `ExampleBot* | crawler.example.org`. The plugin verifies the request IP with reverse and forward DNS. An empty list grants no crawler access. Turning the checkbox off and back on preserves your list. Individual content warnings and WordPress passwords still apply.

= Can I keep Breeze and Varnish enabled? =

Yes. The site entry screen can reuse its public HTML across readers. WordPress checks consent on each request and inserts the current browser's form token and return URL before sending the response. This also works without JavaScript. The built-in template uses the WordPress transient cache. A theme can opt in for its own template and an internal cache adapter can serve the shared banner from Varnish.

Keep Breeze Cache System enabled. With the standard Breeze 2.6.6 configuration, disable File Optimization > Cache Full Page HTML for a site-wide entry notice, or configure the upstream caches to pass all personalized page requests to WordPress. Purge older HTML copies in Breeze and Varnish when changing the rules. The full article, per-article warning forms and pages with a WordPress password still require the current reader's access checks.

= How do I add the consent withdrawal button to my footer? =

To show a button for resetting the site-wide age confirmation, enable the site entry screen in the Read With Care settings first.

* **Block theme:** Open Appearance > Editor and edit the Footer template part. In the block inserter, search for `Read With Care` and choose “Отозвать согласие” (Withdraw consent). Move or copy the block to the desired position and save the footer.
* **Widget area:** In Appearance > Widgets, add a Shortcode block to the footer widget area. Paste `[read_with_care_withdraw]` and save.

With Bisclet, the block or shortcode opens the shared settings. Readers can change cookie categories or reset their site entry there. The button uses the theme’s button styles. Readers see it after they give consent in that browser. Selecting it withdraws that consent and brings back the entry screen the next time they open a page that requires it. To test it, accept the entry notice, scroll to the footer and select the button.

See screenshots 3–5 for both placement options and the button on the live page.

= How does the age check work? =

Readers declare that they are at least 18 by submitting the form. The built-in method does not request a date of birth, identity document or user account. It does not contact an external age verification provider.

= What do the cookies store? =

Three first-party cookies bind the form to the browser session, remember accepted warnings and store the age declaration result. By default, confirmation applies to one article for the current session, for up to 12 hours. The administrator can set a duration from 1 to 720 hours.

= Can I protect a direct link to an uploaded file? =

Anyone with a direct file URL can still download it. Read With Care filters standard WordPress views and supplies indexing instructions for crawlers. If you serve a physical robots.txt file or host media on a separate domain, copy the appropriate rules from the plugin's diagnostics screen.

= What happens when I deactivate Read With Care? =

WordPress resumes serving the articles under its usual visibility rules. Read With Care keeps the saved warnings, teasers and settings on deactivation.

== Screenshots ==

1. A sensitive-content warning offers a prominent exit and a separate action to confirm and read.
2. On a narrow screen, the exit button appears above the confirmation action.
3. The footer template editor shows the Read With Care block when you search for “Отозвать согласие” (Withdraw consent).
4. The Shortcode block contains `[read_with_care_withdraw]` in the footer editor.
5. After consent, a visitor sees the withdrawal button in the Twenty Twenty-Five footer.

== Changelog ==

= 0.2.2 =
* Added an optional site entry notice, editable banner and data policy, and a footer withdrawal block and shortcode. Per-article warnings are checked separately.
* Cache the shared banner and fill in each browser’s form after checking consent. Added Breeze diagnostics and cache purging.
* Upgrades from 0.1.7 keep the existing warning assignments and settings. Readers confirm their permissions again.

= 0.2.0 =
* Read With Care now uses its own plugin filename, warning type, metadata, settings and integration hooks. Readers with previous confirmations must confirm once more after this update.

= 0.1.7 =
* Reader cookies now use the read_with_care_ prefix. The next visit migrates existing confirmations with their original deadlines and removes the old cookies.

= 0.1.6 =
* Added English and Russian for reader messages, editor screens and starter templates. Updated Read With Care naming and preserved existing warning assignments and confirmations.

= 0.1.5 =
* Reader forms now verify a WordPress nonce and a browser-bound token. Providers receive only declared fields. Request headers and cookies are validated when read. Media filtering uses the WordPress template buffer or a scoped fallback on legacy and streaming sites.

= 0.1.4 =
* Preserved WordPress search column and exclusion settings, corrected shared-image diagnostics, and tightened confirmation form handling. Documented site-wide cache behavior.

= 0.1.3 =
* Added sitemap and verified crawler settings for themes that integrate with Read With Care. Individual post warnings and WordPress passwords still apply.

= 0.1.2 =
* Made the exit button the primary action on the warning screen.

= 0.1.1 =
* Improved media index consistency, public collection filtering, cache handling and form validation. Added diagnostics and a media index rebuild action.

= 0.1.0 =
* Added warning templates, public teasers, per-article confirmation and restricted media indexing.
