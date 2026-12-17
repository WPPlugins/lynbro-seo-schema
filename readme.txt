=== Lynbro SEO Schema ===
Contributors: lynbro
Tags: seo, schema, breadcrumbs, opengraph, sitemap
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.7.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Titles, meta, OpenGraph, breadcrumbs, sitemap and a full schema.org graph. Imports from Yoast, Rank Math, AIOSEO, SEOPress and TSF.

== Description ==

A complete SEO plugin with nothing held back. No Pro tier, no locked settings, no
counters that stop working on the five thousandth view. Everything below runs on
your server, for as long as you keep the plugin.

= What it does =

* **Titles and descriptions** — a template per content type and per taxonomy, plus an override on any single post, page or term. Variables like `%%title%%`, `%%sitename%%`, `%%excerpt%%` and `%%primary_category%%` work the way you expect.
* **Indexing rules** — decide what stays out of search results per post type, per taxonomy, per archive. The list is built from your own site, so the post types your theme and page builder invented are all there.
* **Archives you can switch off entirely** — author, date, post format and attachment pages can be redirected away rather than merely hidden.
* **Breadcrumbs** — as a shortcode, as a template function, and as `BreadcrumbList` structured data.
* **OpenGraph and X cards** — correct previews when a page is shared, with per-page overrides and a site-wide fallback image.
* **Canonical URLs** — including paged archives, with a per-page override.
* **sitemap.xml** — an index plus one file per thousand URLs, so it stays fast on a large catalogue.
* **A full schema.org graph** — `Organization` (or `Person`) with logo, address, VAT/CVR identifier, opening hours and social profiles; `WebSite`, `WebPage`, `BreadcrumbList`, `Article` and `FAQPage` (built from the questions visible on the page), all linked to one another rather than repeated.
* **Webmaster verification** — Google Search Console, Bing, Yandex, Meta (Facebook) domain verification and Pinterest. Paste the code or the whole meta tag; the Google HTML file and `BingSiteAuth.xml` are answered from the settings, so nothing has to be uploaded.
* **llms.txt** — an optional plain-text summary of your site for assistants that read rather than crawl. Off until you switch it on.

= Moving from Yoast SEO =

The Import tab does it in the order a careful person would: it counts what is
there, takes a snapshot, shows you the first five rows as "before → after",
imports two posts so you can check them, then does the rest in batches. It can be
run twice safely, it never overwrites anything you typed yourself, and it can be
undone in one click. Your Yoast data is only ever read — never changed, never
deleted.

Titles, descriptions, focus keyphrases, canonicals, social overrides, per-page
indexing choices (including "index anyway"), primary categories, title templates,
indexing rules, social profiles and the default share image all come across.

The same screen moves you over from **Rank Math, All in One SEO, SEOPress and The SEO
Framework**: per-page titles and descriptions (their template variables become ours),
focus keyword, canonical, social title, description and image, noindex and nofollow,
and the SEO titles and noindex of categories and tags. Same drill: real rows first,
two posts, then the rest, nothing written over your own values, one-click Undo.

= The optional assistant =

There is an assistant that looks at the site and lists what is missing — an
unnamed publisher, a missing logo, archives that duplicate the blog, page-builder
post types that should not be in Google — with the reason next to each line. That
part is local and free.

It can also write meta descriptions for pages that have none, using the AI
provider you connect yourself under **Settings → Connectors** (WordPress 7.0 or
newer: OpenAI, Google, Anthropic or another provider plugin). That part is off
until you switch it on, the plugin stores no AI key, and nothing is written until
you tick a box. Everything the assistant applies can be undone in one click.

= What it deliberately does not do =

No content analysis and no traffic lights — writing well is not something a plugin
can grade. No rank tracking. No redirect manager. If you need those, other plugins
do them properly.

== Installation ==

1. Install from **Plugins → Add New**, or upload to `/wp-content/plugins/`.
2. Activate. While another SEO plugin is active, this one deliberately writes nothing to the front end, so the two never emit duplicate tags.
3. Open **Lynbro → SEO → Import** and bring your settings across.
4. Check a few pages, then deactivate the old plugin. The front end switches over the moment it is gone.

== Frequently Asked Questions ==

= Does it work on a multilingual site? =

Yes, with Polylang and WPML. Per-page titles and descriptions are written per translation as usual; the site-wide texts (title templates, site name and description, organisation name) appear in Polylang under Languages → Translations and in WPML under String Translation, so each language gets its own. The language links (hreflang) are printed by Polylang or WPML, not twice.

= I used the plugin when it was called Lynbro SEO. How do I move? =

Deactivate the old Lynbro SEO, then install and activate Lynbro SEO Schema: it reads the same settings and the same per-page titles and descriptions, so nothing has to be entered again. Remove the old `wp-content/plugins/lynbro-seo` folder with your host's file manager, FTP or SSH. If someone clicks Delete on the old plugin anyway, Lynbro SEO Schema puts the settings back from its backup.

= Can I run it alongside Yoast or Rank Math while I migrate? =
Yes, and that is the intended path. As long as another SEO plugin is active, this
one only shows its admin screens; it writes no tags, no canonical and no sitemap.

= What happens to my Yoast data? =
Nothing. The import reads it and writes its own copies under its own keys. If you
change your mind, reactivate Yoast and everything is exactly where it was.

= Where is my sitemap? =
At `/sitemap.xml`, as an index of per-type files. If it 404s right after
activation, visit **Settings → Permalinks** once to flush the rewrite rules.

= Does it send anything anywhere? =
Only in these three cases, all listed under External Services below:

1. You switch on the assistant and press *Write drafts for these pages* — the
   pages go to the AI provider you connected under Settings → Connectors.
2. You switch on IndexNow — the address of a page you publish or update goes to
   IndexNow.
3. An administrator opens Lynbro → Our plugins — that screen asks WordPress.org
   which Lynbro plugins are listed, at most once a day.

The assistant and IndexNow are off by default.

= How do I verify the site in Google Search Console? =
Open **Lynbro → SEO → Settings → Webmaster verification** and paste either the
code or the whole `<meta name="google-site-verification" ...>` tag. For the HTML
file method, enter the file name Google gave you (for example
`google1234abcd.html`); the plugin answers it at the root of the site, with or
without pretty permalinks, as long as your web server passes unknown paths to
WordPress.

= Will it work with a page builder? =
Yes. The indexing screen lists whatever post types are registered on your site,
including the ones Elementor and other builders create.

== Screenshots ==

1. The overview: what is set, what is missing, and whether the plugin is currently in charge.
2. Indexing rules, built from the post types and taxonomies this site actually has.
3. The Yoast import, one careful step at a time.
4. The assistant: every proposal with the reason next to it.

== External Services ==

This plugin sends requests outside your site only in the three cases below: the
optional assistant and IndexNow (both off by default), and the Lynbro → Our
plugins screen.

**The AI provider you connect (WordPress AI Client)** — used only when *AI
assistant* is switched on in **Lynbro → SEO → Assistant** and you have connected
an AI provider under **Settings → Connectors** (WordPress 7.0 or newer). When you
press *Write drafts for these pages*, the plugin hands the title, URL and up to
1200 characters of the body text of the pages you are drafting descriptions for,
plus your site name and locale, to WordPress core's AI Client, which sends it from
your server to the provider you chose (for example OpenAI, Google or Anthropic)
with the key you entered there. The plugin stores no AI key and talks to no
provider itself. Nothing is sent when the switch is off, and no data is ever sent
to Lynbro. Requests are billed to your own account with that provider, under its
terms and privacy policy — for example OpenAI
(https://openai.com/policies/row-terms-of-use/, https://openai.com/policies/row-privacy-policy/),
Google (https://ai.google.dev/gemini-api/terms, https://policies.google.com/privacy)
or Anthropic (https://www.anthropic.com/legal/commercial-terms, https://www.anthropic.com/legal/privacy).

**IndexNow** (https://api.indexnow.org) — used only when *Send new and updated
pages to IndexNow* is switched on in **Lynbro → SEO → Indexing**, and only on a
public site whose environment type is production. When a page is published or
updated, the plugin sends that page's address, your site's host name and the
site's IndexNow key (a random string, also served at /<key>.txt) to IndexNow,
which shares it with the participating search engines (Bing, Yandex, Seznam,
Naver and others). No visitor data is sent. Nothing is sent when the switch is off.

Terms: https://www.indexnow.org/terms
Privacy policy (IndexNow is run by Microsoft Bing): https://privacy.microsoft.com/privacystatement

**WordPress.org plugin directory (the shared Lynbro "Our plugins" screen).**
Apart from the above, one request goes to WordPress.org, from every Lynbro plugin
alike: when an administrator who may install plugins opens Lynbro → Our plugins,
the screen asks the WordPress.org Plugin Directory API
(https://api.wordpress.org/plugins/info/1.2/) which Lynbro plugins are listed,
through WordPress core's own `plugins_api()` — the same call the Plugins → Add New
screen makes.

* **What is sent:** the query (plugins by the author "lynbro"), plus what WordPress
  core adds to every request to WordPress.org: your WordPress version, the admin
  language and, in the User-Agent, your site address. Nothing about your visitors,
  users or content.
* **When:** only on that screen, at most once a day (the answer is cached for a day;
  after a failed request, an hour). No other screen and no visitor request triggers it.
* Installing a suggested plugin uses WordPress core's own installer, which downloads
  the plugin from downloads.wordpress.org — only when you click "Install now".
* WordPress.org [Terms of Service](https://wordpress.org/about/terms-of-service/) ·
  [Privacy Policy](https://wordpress.org/about/privacy/)

== Privacy ==

The plugin stores its settings and your per-page overrides in your own database.
It sets no cookies, records no visitor data and sends no telemetry. Uninstalling
removes its settings; your per-page titles and descriptions are left alone,
because they are your writing.

== Changelog ==

= 1.7.0 =
* The assistant now writes descriptions through the WordPress AI Client: connect an AI provider once under Settings → Connectors (WordPress 7.0 or newer) and the assistant uses it. The plugin no longer stores an OpenAI key or model, and the key saved by earlier versions is removed from the settings on update. On WordPress older than 7.0 the assistant explains what it needs; everything else works as before.
* Readme: the FAQ "Does it send anything anywhere?" lists all three cases, including the WordPress.org request of the Our plugins screen.

= 1.6.14 =
* XML sitemap dates: lastmod was written from the GMT column but stamped with the site's time zone, so every page looked one hour (two in summer) older than it is. It is now a correct UTC time (+00:00). The front page, which had no lastmod at all, now carries the date of the static front page, or of the newest post when the home page shows the blog.

= 1.6.13 =
* A site title or tagline with "&", quotes or "<" no longer reaches machine output as HTML entities. WordPress stores both escaped, so with no name of your own set, "Lindberg & Partners" came out as `Lindberg &amp; Partners` in the JSON-LD WebSite and Organization names, the Service node, llms.txt and the AI description prompt. The value is now decoded before it is encoded for its real destination (JSON, Markdown, HTML attribute). %%sitename%% and %%sitedesc%% in templates use the same helper.

= 1.6.12 =
* og:locale:alternate now lists only the languages the page really exists in, the same set as its hreflang links. An untranslated post, or the front page of a one-language blog whose other language roots redirect to it, no longer claims Danish and Ukrainian versions it does not have.

= 1.6.11 =
* llms-full.txt (and the page summaries in llms.txt): words from separate elements no longer run together. Animated headings with one line per span ("hvor du" + "mister kunder" read "dumister"), label/value cards, a price unit in <small> ("249per month"), tag chips (<b>Python</b><b>FastAPI</b>), a highlight badge before a name and a line break in a heading now keep a space. Inline formatting (bold, code, links) inside a word or before punctuation is left as it was.

= 1.6.10 =
* A language whose root address only redirects (Lynbro Translate 0.2.13: a blog kept in one language, /da/ → /) keeps its pages in the per-language sitemap but no longer lists that root, nor an empty chunk for it; llms.txt leaves the root link out too. Before, blog.best-choice.dk/sitemap-post-1-da.xml listed /da/, which is noindex.

= 1.6.9 =
* A package price's data-price-dkk is also read from an element inside the price (the direction kit puts it on an inner span).

= 1.6.8 =
* HowTo from the steps visible on the page: the first `<ol class="is-style-steps">` with at least three steps (name = the nearest heading above it, step name = its bold lead). Filter `lynbro_seo_howto_steps`.
* Service: on the front page of a site in a network and on any page with a `#pakker` section, provided by the site's organisation, with the packages as an offer catalogue. Prices are read in the page language (1.995 / 1,995 / 1 995; fra / from / від; ekskl. moms / excl. VAT; pr. md. / per month), or from a data-price-dkk attribute when the markup has one. A price is described only when the card shows it as final (a card marked "Prisforslag" is listed without a price). Filter `lynbro_seo_service_node` (return null to leave it out).

= 1.6.7 =
* Fix: on a multilingual site the sitemap index no longer lists an empty chunk. A language whose only page is its front page (already listed at the top of the first chunk) got an empty page sitemap, which Search Console counts as an error.

= 1.6.6 =
* Fix: og:locale and the page's inLanguage follow a per-page language when one is set (the Lynbro Page Lang helper: post meta `_lynbro_page_lang` or its `lynbro_page_lang` filter), so a Danish page on an English site no longer says en_US. New filter `lynbro_seo_page_locale`.

= 1.6.5 =
* New filter `lynbro_seo_default_image( $url, $context, $lang )`: the sharing image when nothing else gives one (no image on the page, no featured image, no default on the settings screen). A theme can return its own card per site and language; its address then follows the host it is served from.

= 1.6.4 =
* Fix: with "Lead over Yoast" on, Yoast's own sitemap addresses (sitemap_index.xml, page-sitemap.xml …) were still answered by Yoast; they now redirect to this plugin's sitemap.xml.
* Fix: og:locale is always in the language_TERRITORY form (uk becomes uk_UA), and the site's other languages are listed as og:locale:alternate when a multilingual plugin reports them.
* Fix: with Polylang, the sitemap listed only the default language when Polylang does not report its languages to this plugin; every language is listed now.
* Fix: a translated static front page (for example /uk/home/) uses its own address as canonical, not the main front page.

= 1.6.3 =
* The AI assistant's default model is gpt-6-luna; a model chosen in the settings stays as it is.

= 1.6.2 =
* Multisite: network activation no longer rebuilds each site's rewrite rules in a context where only network-active plugins are loaded (a site with Polylang lost its language routes until the rules were flushed again). The stored rules are cleared instead and WordPress rebuilds them on the site's next request with all its plugins.

= 1.6.1 =
* A default sharing image per language (`default_og_langs`, e.g. `wp lynbro-seo set default_og_langs '{"da":"…","en":"…","uk":"…"}'`): a page without its own image is shared with the card in the visitor's language; the single default image stays the fallback.

= 1.6.0 =
* Multisite: network defaults. `wp lynbro-seo network-set org_name "…"` (and org_cvr, org_url, org_logo, social …) once for the network; every site without its own value uses it, a site's own value wins. Settings are re-read after switch_to_blog; network activation and new sites get their routes.
* New setting "Company website" (org_url): on a site that belongs to a larger company site, the Organization node, its logo and every reference to the publisher point at that one entity (https://company.dk/#organization) instead of describing a new company on every site.
* Lead over Yoast on one site: on a network where Yoast SEO is active for every site, the new "Lynbro SEO leads on this site" (Indexing tab, or `wp lynbro-seo set lead_over_yoast 1`) makes Lynbro write the title, meta, schema and sitemap there and silences Yoast's front end on that site only. Yoast's data and other sites are untouched.
* Sitemap per language on a multilingual site (Lynbro Translate): /sitemap.xml lists sitemap-page-1-da.xml, sitemap-page-1-en.xml …, and every URL carries its xhtml:link hreflang alternates with x-default. Each language's front page is listed once.
* llms.txt lists the pages per language, and the new /llms-full.txt (on by default once llms.txt is on) carries their text as Markdown: headings, lists, FAQ questions; no forms or scripts; capped at 20 000 characters a page and 1.5 MB in all. robots.txt points at both.
* WP-CLI: `wp lynbro-seo set|get|network-set|network-get|import-yoast [--dry-run|--pilot=n|--rollback]|status`.
* Fixed: the <title> is escaped (core prints what pre_get_document_title returns as it is): "Fliser & klinker" is sent as &amp;, as Yoast did. Fixed: the posts page is titled with its own title ("Blog - Site") instead of the site name. Fixed: FAQPage also on pages that insert a pattern or a reusable block by reference (<!-- wp:pattern … /-->): the references are rendered before the questions are read.

= 1.5.0 =
* New name and folder: Lynbro SEO Schema (`lynbro-seo-schema`), the name it will have in the WordPress.org directory. Settings, per-page titles and descriptions, shortcodes and hooks are unchanged — the plugin reads the same data as before.
* Import from Rank Math, All in One SEO, SEOPress and The SEO Framework (Tools → SEO → Import), next to the Yoast import: SEO titles and descriptions with their template variables renamed to ours, focus keyword, canonical URL, social title, description and image, noindex and nofollow, and the titles, descriptions and noindex of categories and tags. Five real rows are shown as "now → after import" first; then two posts, then the rest. Nothing is written over a value typed in this plugin's own box, the other plugin's data is never touched, and one Undo puts every post and term back.
* A post or page without a title (or a post type without a title field) gets its first words as the title instead of the bare site name, so such pages no longer share one title. Custom post types, their archives and taxonomies were checked on WP 7.1.
* No extra database query on the front end: until the settings were first saved, the empty settings row was looked up on every page view. Measured on a test site (WP 7.1.4, Twenty Twenty-Five, 120 page views): 26.0 queries per page with the plugin, 26.0 without it.
* Sitemap: categories, tags and public custom taxonomies get their own sitemaps (empty terms and terms marked noindex are left out), every post lists its featured image (Google image sitemap), and the index carries the last change of each post type so crawlers can skip what did not move.
* Multilingual sites: with Polylang or WPML the site title template, page-type templates, site name and description, organisation name and the llms.txt introduction can be translated per language (Languages → Translations in Polylang, String Translation in WPML). Works when the language comes from the URL and when it comes from the content.
* IndexNow (off by default, Lynbro → SEO → Indexing): a published or updated page is sent to IndexNow a few seconds after saving, so Bing, Yandex, Seznam and Naver can pick it up without waiting for a crawl. The key file is served by the plugin; staging and non-public sites never send anything. Disclosed under External Services.
* Sitemap keeps working right after another SEO plugin is switched off: that plugin's deactivation saved the permalink rules without ours, and /sitemap.xml redirected to the core sitemap until Permalinks were saved again. The routes are now put back on the next request.
* Sites still carrying settings from the August 2026 version (company name, type, phone, e-mail and CVR saved under their old names) show them in the schema again; nothing has to be re-entered.
* No plugin name or version in the page source any more: the `<!-- Lynbro SEO x.y -->` comment around the head block is gone (it told scrapers and vulnerability scanners which plugin and version run the site, and search engines nothing). The `lynbro_seo_signature` filter brings a plain marker back for debugging.
* Moving from the old `lynbro-seo` folder is safe: its uninstall would erase the shared settings, so they now have a backup (not autoloaded) and are put back the moment another plugin's uninstall deletes them, or on the next admin page load. While the old folder is on disk, a warning under it on the Plugins screen and on the SEO screen says to remove it with the file manager, FTP or SSH.

= 1.4.0 =
* Added an `FAQPage` node to the schema graph, built from the questions already visible on the page: every `<details class="lynbro-faq-item">` block (question in `<summary>`) in the post content or the block template, up to 30. Pages without such blocks get no FAQ markup.
* Added the `lynbro_seo_faq_items` filter to adjust the questions and answers.

= 1.3.3 =
* Readme: External Services now names the one WordPress.org request the shared "Our plugins" screen makes — what is sent, when, and the WordPress.org terms and privacy policy.
* The plugin names and descriptions on "Our plugins" and in the suggestions are translatable.
* Links on Lynbro screens use the darker brand green, which meets WCAG AA contrast on the admin background.

= 1.3.2 =
* Shared Lynbro admin 1.1.0: after two weeks of use and a first success (for example settings saved), this plugin's own screen asks once, politely and without stars, whether it is doing its job. Answers are per user: "Maybe later" or "Don't ask again", and only one Lynbro plugin asks in any 30 days.
* A small "Suggested for this site" block under the plugin's main screen lists Lynbro plugins that fit what the site already uses (WooCommerce, forms, a Danish setup …), with the reason. It can be hidden; nothing installs on its own, and the block makes no request of its own.
* Tab labels on Lynbro screens meet WCAG AA contrast.
* Lynbro admin screens now read the plugin's bundled translations (languages/) when WordPress has no language pack for it, so a Danish admin sees Danish instead of English.

= 1.3.1 =
* Code style: WordPress Coding Standards (WordPress-Extra) report 0 errors; formatting only. No change in behaviour.

= 1.3.0 =
* Verification has its own screen (SEO → Verification) in the menu.
* Any other console: extra verification meta tags and root files (.html/.txt), cleaned to name + code.

= 1.2.0 =
* Added webmaster verification for Google, Bing, Yandex, Meta (Facebook) and Pinterest. Each field takes the bare code or the whole pasted meta tag.
* Added the Google HTML verification file and `BingSiteAuth.xml`, answered at the site root from the settings.
* The Yoast import now brings the Google, Bing, Yandex and Pinterest verification codes across.

= 1.1.0 =
* Added `Organization` and `Person` to the schema graph, with logo, alternate name, VAT/CVR identifier, address, coordinates and opening hours, all under one linked identity.
* Added the `lynbro_seo_schema_graph` filter so other plugins can contribute schema nodes.
* Added a step-by-step import from Yoast SEO with snapshot, dry run, pilot, batched run, verification and undo.
* Added indexing rules per post type, taxonomy and archive, built from the live site, plus archives that can be switched off entirely.
* Added title and description templates per content type, with Yoast-compatible `%%variables%%`.
* Added breadcrumbs as a shortcode and a template function.
* Added an optional `llms.txt`.
* Added an optional assistant that proposes fixes with reasons and can undo them.
* The sitemap is now an index of per-type files, so it stays fast on large sites.
* The plugin now stays silent on the front end while another SEO plugin is active.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.7.0 =
The assistant now uses the AI provider connected under Settings → Connectors (WordPress 7.0+); the OpenAI key stored by earlier versions is removed.

= 1.2.0 =
Adds webmaster verification: meta tags for five services and the Google and Bing verification files.

= 1.1.0 =
Adds the Organization schema node, a full Yoast import and per-type indexing rules.
