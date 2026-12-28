=== Papyron PDF ===
Tags: pdf, flipbook, document viewer, pdf viewer, library
Requires at least: 6.5
Tested up to: 7.2
Stable tag: 1.2.0
Requires PHP: 8.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Display PDFs as page-turning books, add document search and page links, and organize your publications in a WordPress PDF library.

== Description ==

Product page: https://wpheroes.gr/plugins/papyron-pdf/


Papyron PDF brings your PDF publications into WordPress with a page-turning viewer and organized document libraries. Publish magazines, catalogs, guides, or reports from your Media Library, then add a book or collection to your content with a block or shortcode.

The name nods to papyrus: a writing support made in ancient Egypt and later used for Greek texts, including surviving copies of Homer's Odyssey. Papyron carries that tradition of readable, portable documents into WordPress.

Readers can turn pages, zoom in, search PDF text, and copy a link to a specific page. You choose which controls appear and how your books and collections are presented.

= Present your PDFs as books =

* Page-turning animation with two-page spreads on wider screens and a single-page layout on narrower screens.
* Page controls, mouse dragging, keyboard navigation while the viewer is active, and zoom.
* Optional fullscreen, page thumbnails, print controls, and a link to the PDF file.
* Nested PDF bookmarks and a page number field that works even without bookmarks.
* Clickable web links and internal page links, with an option to disable them per book.
* Text search within PDFs and shareable links to individual pages.

= Build a document library =

* Organize books into hierarchical PDF categories.
* Display collections with cover images, search, sorting, and pagination.
* Add a collection to a post or page, or use its category archive.
* Choose a responsive Grid or a Wood, Glass, or Metal Shelf, plus library colors, columns, and the number of books per page.

= Work in the WordPress editor =

* Add individual books and collections with native Block Editor blocks.
* Insert books and category shortcodes with the Classic Editor picker.
* Use native Papyron PDF Book and Library widgets when Elementor is active; Papyron does not require Elementor.
* Choose an existing Media Library PDF or upload a new one.
* Set viewer defaults globally and enable individual overrides for a book's starting page, height, page fit, and toolbar controls.
* Export and import viewer and library defaults between sites with a review step before applying them.

Papyron PDF uses its own book records and metadata. Its PDF.js viewer scripts are bundled with the plugin.

= Moving from another PDF plugin =

Migration tools support compatible PDF references from Real3D, PDF Embedder, FlowPaper, DearFlip, PDF.js Viewer, Wonder PDF Embed, EmbedPress PDF, and PDF Poster. Review detected books and affected posts, import supported references, and replace mapped shortcodes.

Migration reuses existing PDF URLs; it does not move PDF files to another server. Source records are preserved. The rollback tools retain original post content and check for later edits before restoring it; conflicting posts require manual review.

Back up your database and test a staging copy before replacing shortcodes on a live site.

== Installation ==

1. Upload the Papyron PDF ZIP through Plugins > Add New > Upload Plugin and activate it.
2. Create a book under Papyron PDFs, choose a PDF from the Media Library or upload one, add a title, and optionally choose a featured cover.
3. Insert the book with the Papyron PDF block, Classic Editor picker, or `[papyron_pdf id="123"]` shortcode.
4. Choose global viewer and library defaults under Papyron PDFs > Settings.

For a collection, create a PDF category and use `[papyron_pdf_category id="123"]`. Existing categories inherit the global Grid presentation unless you choose Shelf for a category. A block or shortcode can override both levels, for example `[papyron_pdf_category id="123" layout="shelf" material="glass" per_page="12"]`. Valid shelf materials are `wood`, `glass`, and `metal`.

Migration is separate and optional. On a staging copy, open Papyron PDFs > Migration, review detected sources, import compatible references, check mappings, replace mapped shortcodes, and test the affected content before making equivalent changes on a live site.

Migration imports books as drafts. Review the source access rules and publish only books intended for public access before replacing their shortcodes.

== Frequently Asked Questions ==

= How do I disable links inside a PDF? =

Edit the book, enable the custom PDF links setting, choose Disable links and save. This changes the viewer only. Links in the original file remain intact.

= Why is there no selectable text on a scanned page? =

The viewer uses the text embedded in the PDF. Image-only scans need optical character recognition before readers can select or search their text. The viewer does not add tags or correct the reading order of the source file.

= Can I use PDFs already in my Media Library? =

Yes. Choose an existing PDF when creating a book. Migration reuses the source PDF URL rather than copying the file; keep those URLs available afterwards.

= Does password-protecting a book also protect the PDF file? =

WordPress password protection controls access to the book page and its viewer. Direct access to a PDF or cover image depends on the server that hosts the file. Store confidential files on a host that checks access when serving them.

= Can readers search every PDF? =

Search works with text contained in the PDF. Image-only scans need OCR first. Papyron PDF does not perform OCR.

= Can I link to a particular page? =

Enable the copy-page-link control to copy a link to the current page. Links also work for books embedded in posts or pages.

= How do individual book settings work? =

A book inherits global defaults unless you enable an override. Turning it on reveals its custom value; turning it off restores inheritance. Starting page, viewer height, page fit and toolbar controls can be overridden. Reading direction, toolbar appearance and background color are global.

= Which image is used as a book cover? =

The book's featured image takes priority. If one is missing, Papyron can use an existing linked article image or a WordPress-generated PDF preview. A simple placeholder is shown when no image is available.

= Which migration sources are supported? =

Migration supports Real3D books with valid HTTP(S) PDF URLs and numeric IDs in post content; PDF Embedder `[pdf-embedder]`; FlowPaper `[flipbook]`; DearFlip `[dflip]` and compatible stored book IDs; PDF.js Viewer `[pdfjs-viewer]`; Wonder PDF Embed `[wonderplugin_pdf]` and `[wonder_pdf]`; the EmbedPress PDF shortcode and PDF block; and PDF Poster direct URLs, viewer/selector blocks, and published stored poster IDs. Only references that resolve to a PDF are imported. Draft/private/password-protected containers, protected or watermarked sources, invalid references, and unsupported formats remain unchanged for manual review.

= What does migration not transfer? =

The scanner works with WordPress post content and the verified stored record formats listed above. Builder metadata, widgets, reusable templates, PDF galleries, and generic non-PDF EmbedPress content need separate review. It does not reproduce source viewer appearance, lightboxes, PDF Tools image-page output, passwords, role restrictions, annotations, watermarks, analytics, or every display setting. Protected references are deliberately left unchanged. Test PDFs, access rules, navigation, settings, and content on staging.

= Can I undo shortcode replacements? =

Rollback uses saved original content and edit checks; posts with later edits are skipped for manual review. Keep a database backup and test the workflow on staging.

= Does settings export include books or files? =

No. It includes viewer and library defaults, not book records or uploaded PDFs.

= Can I keep my existing PDF files? =

Yes. Imported books keep their PDF URLs, and books created from WordPress Media Library PDFs use the existing attachment. Check that each URL remains reachable after migration.

== Screenshots ==

1. A sample PDF collection in the Glass Shelf layout on desktop.
2. The same collection at a 390-pixel mobile viewport.
3. A three-page sample PDF in the viewer with the thumbnail sidebar open.
4. The single-page viewer at a 390-pixel mobile viewport.

== Changelog ==

= 1.2.0 =

* Follow HTTP(S) links and internal destinations in a PDF. Turn links off for an individual book in the editor.
* Open Contents to choose a bookmark or enter a page number. Press Escape to return to the toolbar.
* Load distant books as readers approach them and limit canvas size when zooming.
* Improve keyboard focus and text selection, indicate pages without selectable text and preserve the selected page when entering fullscreen.

= 1.1.2 =

* Review migration totals, restricted sources and redirect status by plugin. Download a local JSON report and check the rollback scope.
* Refresh generated covers when replacing a PDF while keeping custom artwork and shared media.
* Update Greek translations for book settings, migration and notices. WordPress manages translation downloads separately.

= 1.1.1 =

* Check PDF identity before migrating Real3D and DearFlip references. Review conflicting mappings before retrying.
* Protect manual and imported 301 redirects from stale editor saves and outdated rollback forms.
* Pause redirects and shortcode replacements for missing or restricted local PDFs. Saved paths resume after repair. Remote PDFs are not fetched during redirect checks.

= 1.1.0 =

* Browse book covers and copy shortcodes from the PDF list.
* Preview the reader while changing files and settings in a dedicated book editor. Existing post content is preserved.
* Import public flipbook permalinks before uninstalling Real3D, DearFlip or PDF Poster. Preview the mappings and leave automatic 301 redirects checked. Rules follow the published book and survive source plugin removal. Roll back imported redirects separately from manual rules and shortcode changes. Embedded articles and direct PDF links are excluded.
* Administrators can redirect old flipbook pages to a published book. Enter one local permalink per line under 301 redirects. Clear the field to remove the rules. Cached permanent redirects may persist in browsers.

= 1.0.6 =

* Update the Stoa illustration and recognize Kirke Image Optimizer in the Stoa overview.

= 1.0.5 =
* Include the full GNU GPL license text and clarify the bundled dependency notices.
* Bundle the upstream Londrina Solid font with its corresponding SIL Open Font License and copyright notice.

= 1.0.4 =
* Point the plugin and documentation to the canonical WP Heroes product page.

= 1.0.3 =
* Use WordPress.org language packs and the public WP Heroes product page.
* Require well-formed authorization fields when saving book and category settings.

= 1.0.2 =
* Use the official WordPress Plugin Directory for plugin information.

= 1.0.1 =
* Enforced access checks for password-protected books, PDFs, and library covers.
* Applied WordPress publishing and category permissions to the editor PDF inserter.
* Imported migrated books as drafts for access review before publication and preserved protected content during shortcode replacement.
* Prepared printing from the loaded PDF and restricted PDF uploads to the expected file type.

= Unreleased — 2026-11-16 development synchronization =
* Reconciled the local STOA settings and private details presentation with approved character designs.
* Updated canonical WP Heroes links and documentation. No public release or live deployment is implied.

= 1.0.0 =
* Added native Papyron PDF Book and Papyron PDF Library widgets for Elementor, with conditional loading and live editor previews.
* Added backward-compatible Grid and Shelf library presentations with Wood, Glass, and Metal materials and global, category, block, and shortcode precedence.
* Improved page turns with a lightweight multi-strip curl, continuous center shading, edge navigation, deterministic rapid navigation, and gesture-scoped selection handling.
* Unified the Papyron icon family and added the dedicated papyrus admin-menu glyph.

= 0.2.8 =
* Added accessible previous and next controls at the viewer edges, synchronized with the toolbar.
* Made cached page turns start promptly, with bounded adjacent-page preloading and deterministic rapid navigation.
* Added pointer-following drag, layered turn lighting, a lightweight single-page transition, and reduced-motion behavior.

= 0.2.7 =
* Added Papyron icon and banner artwork with exact WordPress.org export sizes.
* Added a temporary local View details modal for private installations, using local metadata and assets only.
* Refined the project and Plugin Directory descriptions around the standalone viewer, libraries, and optional migration tools.

= 0.2.6 =
* Replaced compact per-PDF setting chevrons with accessible override switches.
* Revealed each custom value only while its switch is on and kept explicit hidden toolbar buttons distinct from inherited values.
* Added responsive, reduced-motion and no-JavaScript behavior for the new controls.

= 0.2.5 =
* Made background color global-only, matching reading direction and toolbar appearance.
* Ignored existing per-book background colors immediately and removed them when books are saved.
* Stopped importing Real3D background colors into individual books.

= 0.2.4 =
* Collapsed inherited settings in each PDF editor while showing their global values.
* Opened custom settings automatically and kept their controls editable.

= 0.2.3 =
* Added global and per-book controls for the PDF search and copy-page-link buttons.
* Kept older settings exports compatible by defaulting these new controls to visible.

= 0.2.2 =
* Made reading direction and toolbar appearance global-only settings across every PDF.
* Removed the per-book controls for these settings and stopped importing per-book reading direction from Real3D.
* Kept per-book starting page, layout, background and toolbar button choices.

= 0.2.1 =
* Fixed page links that returned 404 because their query parameter conflicted with the PDF post type.
* Redirected previously shared page links and replaced the link button symbol with a clear chain icon.

= 0.2.0 =
* Added native book and category blocks, PDF text search and shareable page links.
* Added previewed migration from PDF Embedder, FlowPaper and DearFlip.
* Added settings export/import with a review step and Greek translations.

= 0.1.37 =
* Localized the viewer, category library, migration screen, and PDF inserter in Greek.
* Added actionable PDF loading errors, retry, selectable text, and accessible page text.

= 0.1.36 =
* Matched category shortcodes to category archive design, colors, responsive columns, search, sorting, and pagination.

= 0.1.35 =
* Added desktop, tablet, and mobile PDF category grid settings with 2–5 columns per row.

= 0.1.34 =
* Replaced the small outline editor button icon with a larger, high-contrast book symbol.

= 0.1.33 =
* Added Greek translations for global and per-book settings, PDF selection, and related messages.

= 0.1.32 =
* Added the WordPress.org contributor account to the Plugin Directory listing.

= 0.1.31 =
* Separated book viewer defaults from PDF category page settings and added category title and accent colors.
* Prepared a clean distribution ZIP and addressed WordPress Plugin Check findings.

= 0.1.30 =
* Added WordPress Plugin Directory metadata, licensing, dependency source information, and automated Plugin Check coverage.

= 0.1.29 =
* Improved the editor PDF picker with existing books and drag-and-drop creation.

== Third-party software ==

This plugin bundles Mozilla PDF.js distribution version 6.4.299 in `assets/pdf.min.js` and `assets/pdf.worker.min.js`. PDF.js is licensed under Apache License 2.0; the full license is included in `assets/PDFJS-LICENSE.txt`. The human-readable upstream source is public at https://github.com/mozilla/pdf.js and the exact distribution version is https://www.npmjs.com/package/pdfjs-dist/v/6.4.299 . The bundled files are copied from `pdfjs-dist/build/pdf.min.mjs` and `pdfjs-dist/build/pdf.worker.min.mjs` without modification.

Papyron PDF's human-readable source code, build scripts, and dependency lockfiles are in the [Papyron PDF source repository](https://github.com/wpheroesgr/papyron-pdf-public). See the [build instructions](https://github.com/wpheroesgr/papyron-pdf-public/blob/main/docs/build.md) to reproduce the bundled assets and create the installation ZIP.
