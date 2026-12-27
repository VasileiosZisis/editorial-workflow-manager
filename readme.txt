=== Editorial Workflow Manager ===
Contributors: vzisis
Tags: checklist, editorial workflow, gutenberg, publishing, content workflow
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.2.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Editorial checklist and pre-publish workflow for Gutenberg. Create reusable checklists, automatic checks, and clear publishing readiness.

== Description ==

Editorial Workflow Manager is a WordPress editorial checklist and pre-publish workflow plugin built directly for the Gutenberg block editor.

Create reusable editorial checklist templates, automatically check common publishing requirements, assign different checklists to different post types, and give authors and editors a clear view of what still needs attention before publishing.

It is designed for content teams, editors, agencies, news sites, and multi-author WordPress websites that want a consistent publishing process without a complex workflow or project-management system.

Editorial Workflow Manager does not add anything to your site's front end. Publishing remains advisory by default, with optional Block mode for administrators who require checklist completion.

It gives your team a focused WordPress pre-publish checklist with clear readiness feedback directly inside the editor.

= Database compatibility for manual checklists =

Check your database configuration before upgrading to 2.2.1 if your site uses a database drop-in (`wp-content/db.php`) or replaces WordPress's standard `wpdb` connection. On those configurations, saves through the block editor and standard WordPress post REST endpoints fail for posts, pages, and supported custom post types assigned a template with manual checklist items. This applies in both Advisory and Block mode.

To check for `db.php`, open **Tools → Site Health → Info → Drop-ins**. A Redis object-cache drop-in uses `object-cache.php` and can run with the standard WordPress database connection.

The plugin needs MySQL or MariaDB named locks on the same connection that writes the post. It refuses saves when it cannot verify that connection so a stale editor tab cannot overwrite newer work. Ask your host or database administrator whether your site can use the standard WordPress database connection. If your workflow allows, assign a template containing only automatic checks to the affected content types in **Settings → Editorial Workflow**. This workaround removes manual review from the affected workflow for as long as that template is assigned. After making either change, have editors preserve their unsaved work and reload their open editors.

= Create a repeatable editorial checklist =

Turn your publishing standards into reusable WordPress editorial checklists that appear where authors already write and edit content.

* Create reusable checklist templates.
* Mark items as Required or Optional.
* Add helper text to checklist items.
* Add optional reference links for additional guidance.
* Reorder checklist items.
* Duplicate existing templates to build new workflows faster.
* Assign different checklist templates to different post types.
* Track checklist completion separately for each post.
* Recheck manual items after edits to the title, body, or excerpt.
* Use Required items to determine publishing readiness.
* Keep Optional items as guidance without affecting readiness.

This makes it easier for every author and editor to follow the same pre-publish process instead of relying on memory, documents, or separate task lists.

= Automate common pre-publish checks =

Editorial Workflow Manager can combine manual checklist items with automatic content requirements.

Built-in automatic checks include:

* Featured image present.
* Excerpt present.
* Configurable minimum word count.
* Independently configurable maximum word count.
* Category or tag present.
* Independently configurable minimum and maximum category counts.
* Independently configurable minimum and maximum tag counts.
* Image alternative-text coverage for featured and content images.

Automatic requirements update from the current post content and participate in the same Ready / Incomplete status as manual required items.

Authors can immediately see which requirements are complete and which still need attention.

Existing checklist templates do not enable automatic requirements unless you choose to add them.

If a mapped post type does not support a particular requirement, that rule is ignored instead of being treated as failed.

= See what is ready to publish =

Editorial Workflow Manager provides publishing-readiness feedback throughout the WordPress admin.

* Editorial Checklist sidebar inside Gutenberg.
* Ready / Incomplete status based on evaluated requirements, with an advisory when configured custom checks are unavailable.
* Required-item progress while editing.
* Post Status panel summary.
* Pre-publish guidance reflecting the Advisory or Block publication policy.
* Readiness column in post lists for mapped post types.
* Ready, Incomplete, and Not calculated post-list filters.
* Filter mapped post lists by a failed automatic check or incomplete required manual item.
* Expandable details showing missing required items.
* Recalculate readiness for selected posts.
* Batched recalculation for all mapped posts.
* Editorial Readiness dashboard summary for managers.

On the Dashboard, select a failed requirement count in Editorial Readiness to open the affected posts. Counts use saved results. If the dashboard shows incomplete coverage, use **Recalculate all readiness** on the mapped post list to include older posts.

The default Advisory policy shows a non-blocking pre-publish warning.

Administrators can choose Block per mapped post type to require completion before first publication or scheduling. The server checks saved requirements, and scheduled posts are checked again when due. Draft saving remains available; existing published and private posts remain editable.

= A Gutenberg checklist where your team already works =

The editorial checklist lives directly inside the WordPress block editor.

Authors do not need to switch between WordPress and a separate project-management tool just to verify publishing requirements.

Use the checklist while writing, reviewing, and preparing content for publication.

Editorial Workflow Manager is designed for Gutenberg / the WordPress block editor and does not provide its checklist interface in the Classic Editor.

= Built for content teams and editorial workflows =

Editorial Workflow Manager can be used for many WordPress publishing processes.

**Blogs and content teams**

Create a repeatable pre-publish checklist for SEO review, featured images, categories, links, formatting, fact-checking, and other publishing standards.

**News and editorial sites**

Use editorial checklists for source confirmation, fact-checking, accessibility review, legal review steps, and editor sign-off requirements.

**Multi-author WordPress sites**

Give contributors, authors, and editors a consistent process so important publishing steps are less likely to be missed.

**Agencies**

Create checklists for brand requirements, accessibility checks, content review, client review steps, and delivery standards.

**Different content types**

Assign different checklist templates to different supported post types so each type of content can have its own publishing requirements.

= Start with ready-made checklist templates =

New installations include starter templates that can be used as-is or customized:

* Blog SEO
* News Fact-Check
* Accessibility Review
* Client Approval

Edit, duplicate, reorder, and adapt the templates to match your own editorial process.

= Quick setup for new sites =

A Quickstart wizard helps administrators configure the plugin after installation.

Use it to:

1. Choose the post types where editorial checklists should appear.
2. Assign starter checklist templates.
3. Open the block editor.
4. Follow the one-time editor tour.
5. Start completing checklist requirements.

Quickstart and editor-tour dismissal preferences are stored per user, so one administrator can dismiss onboarding without affecting another user's experience.

= Extend automatic checks with custom rules =

Developers can register site-specific automatic requirements using the plugin's PHP registration API and optional JavaScript evaluator contract.

Custom rules can participate in the same system as the built-in requirements, including:

* Per-template enablement.
* Authoritative server-side evaluation.
* Optional live Gutenberg feedback.
* Readiness aggregation.
* Saved-result refresh.
* Readiness cache invalidation.

Developer documentation is included in `docs/rule-registration-api.md`, together with a standalone sample extension.

= Key features =

* WordPress editorial checklist inside Gutenberg.
* Reusable pre-publish checklist templates.
* Required and Optional checklist items.
* Automatic publishing requirements.
* Featured-image checking.
* Excerpt checking.
* Minimum word-count checking.
* Maximum word-count checking.
* Minimum unique internal-link checking without fetching linked pages.
* Category or tag checking.
* Minimum and maximum category-count checking.
* Minimum and maximum tag-count checking.
* Image alternative-text checking.
* Helper text and reference links.
* Template duplication.
* Local JSON template import/export with validation and preview.
* Different checklists for different post types.
* Per-post checklist progress.
* Ready / Incomplete publishing status.
* Advisory warnings and opt-in publication blocking per post type.
* Readiness status in WordPress post lists.
* Missing-requirement details.
* Readiness filters and recalculation tools.
* Editorial Readiness dashboard.
* Starter editorial checklist templates.
* Quickstart setup wizard.
* Gutenberg editor tour.
* Developer API for custom automatic requirements.
* Accessible keyboard and screen-reader workflows.
* Backward-compatible handling of legacy checklist data.

= Lightweight by design =

Editorial Workflow Manager focuses on one job: helping WordPress teams follow a consistent editorial checklist before publishing.

It does not:

* Add content to your site's front end.
* Replace WordPress publishing with a separate workflow system.
* Require a complex workflow builder.
* Add role-based bypasses or post-level publication exceptions.

Use it when you want a practical Gutenberg pre-publish checklist and clear editorial readiness feedback without adding an enterprise workflow suite.

= Getting started =

1. Install and activate Editorial Workflow Manager.
2. Complete the Quickstart wizard.
3. Choose the post types where editorial checklists should appear.
4. Assign or customize checklist templates.
5. Open a post in the Gutenberg block editor.
6. Complete manual checklist items and automatic requirements.
7. Watch the Ready / Incomplete status update as requirements are completed.
8. Review site-wide readiness from post lists and the Editorial Readiness dashboard.

You can change post-type mappings later under Settings > Editorial Workflow and manage templates from Checklist Templates.

== Screenshots ==

1. Editorial Checklist sidebar in the Gutenberg block editor showing required-item progress and publishing readiness.
2. Checklist Template editor for creating, reordering, and configuring Required and Optional editorial checklist items.
3. Editorial Workflow settings for assigning different checklist templates to different WordPress post types.
4. Non-blocking pre-publish checklist warning showing requirements that still need attention before publishing.
5. WordPress post list with Ready / Incomplete filters, missing-requirement details, and readiness recalculation tools.
6. Editorial Readiness dashboard showing Ready, Incomplete, and Not calculated content across mapped post types.

== Installation ==

1. Install Editorial Workflow Manager from Plugins > Add New, or upload the `editorial-workflow-manager` folder to `/wp-content/plugins/`.
2. Activate the plugin.
3. Default checklist templates are created automatically.
4. On a fresh installation, follow the Quickstart wizard to choose post types and assign starter templates.
5. Open a post in the Gutenberg block editor and follow the one-time Editorial Checklist tour.
6. Customize templates from Checklist Templates and mappings from Settings > Editorial Workflow.

== Frequently Asked Questions ==

= Can I transfer checklist templates between sites? =

Yes. Use Checklist Templates > Import/Export or the Export JSON template row action. Export one template, then upload the JSON file on another site, review the server-side preview, and confirm Create new template. Import always creates a new unmapped copy. It preserves legacy/V2 items, UUIDs, helper text, reference URLs, and built-in/custom-rule enablement. Unavailable custom providers are preserved with a warning and do not contribute to readiness until active.

Existing templates, post checklist state, mappings, and publication policies are not changed. Transfer does not enable Block or install provider code. JSON uploads are limited to 1 MiB or the server limit if lower, previews expire after 15 minutes, and no file is executed or sent to an external service. See docs/template-portability.md for the format and validation details.

= What is an editorial checklist in WordPress? =

An editorial checklist is a repeatable list of publishing requirements that authors and editors can follow before content goes live.

Editorial Workflow Manager places that checklist directly inside the Gutenberg block editor and tracks whether required items are complete.

= Can I create a pre-publish checklist in Gutenberg? =

Yes.

Editorial Workflow Manager adds an editorial checklist directly to the WordPress block editor. You can create reusable templates containing Required and Optional items and assign them to supported post types.

= Can the plugin automatically check publishing requirements? =

Yes.

Checklist templates can include eleven automatic requirements: featured image, excerpt, minimum/maximum words, minimum unique internal links, category or tag presence, minimum/maximum categories, minimum/maximum tags, and image alternative-text coverage.

Minimum internal links is disabled by default, with a suggested minimum of 1. Enable it on a template and enter a whole number from 1 to 100,000. Invalid enabled values preserve the previous rule settings while unrelated valid edits save. Counts include unique literal anchor destinations within the site's home host, normalized port, and base path, including same-site files and images. Relative links resolve against the post permalink. Repeated destinations, fragments, and links to the current post do not count; query differences remain distinct. Other subdomains and sibling sites outside the home path are excluded. Dynamic blocks, synced-pattern references, and shortcodes are not rendered. Linked pages are never fetched or checked for existence. See docs/internal-link-counting.md for URL normalization, markup exclusions, and entity-decoding details.

Category and tag count limits have four independent enable toggles and each counts as one required rule. They are disabled by default, with initial minimums of 1 and maximums of 5. Minimums accept whole numbers from 1 to 100,000; maximums accept 0 to 100,000. Enabled minimum cannot exceed enabled maximum for the same taxonomy, and equality is valid. Invalid submissions preserve that taxonomy's previous pair while other valid edits save.

Counts include distinct, directly assigned terms, not unassigned ancestors or descendants. WordPress's assigned default category counts, including when WordPress assigns it during saving; a zero-category maximum may therefore prevent publication. Unsupported taxonomies are excluded. The live checklist reflects current selections when available, otherwise it shows saved PHP results with save-to-refresh guidance. PHP validates final saved assignments. The existing Category or tag present rule remains unchanged.

Minimum and maximum words have separate enable toggles and each counts as one required rule. Maximum is disabled by default and initially offers a 1,000-word limit. Enabled limits must be whole numbers from 1 to 100,000, and minimum cannot exceed maximum when both are enabled. Invalid submissions preserve the previous word-limit pair while other valid checklist edits are saved. Empty content passes a maximum-only requirement.

Both limits count readable saved content using the same PHP semantics: shortcode tags, HTML tags/comments, and script/style contents are excluded; HTML 4 entities are decoded; Unicode letter/number sequences with internal apostrophes or hyphens are counted. Adjacent HTML elements do not add spaces. The live checklist follows this behavior, which may differ from the editor's native word count; PHP validation remains authoritative.

These checks update from the post content and contribute to the same Ready / Incomplete status as required manual checklist items.

= Can I require a featured image before publishing? =

You can add the Featured Image automatic requirement to a checklist template.

When enabled and applicable, the requirement remains incomplete until the post has a featured image.

The plugin reports this through its readiness system and pre-publish guidance. Administrators can enable Block for the mapped post type to require completion before first publication or scheduling.

= Can I check image alt text before publishing? =

Yes.

Select an Image block and use **Mark as decorative** in the block settings when the image adds no information. This clears its alternative text for that occurrence, including within a gallery. An image with a link or enabled lightbox needs alternative text. On newer WordPress versions, you can convert an older designation using **Use WordPress decorative setting**.

Each unmarked content image, including images in Custom HTML and older galleries, needs a description in its stored ALT attribute. The featured image is checked separately using its Media Library description. The checklist identifies each image that needs attention, and the check scans stored markup. See [W3C guidance on decorative images](https://www.w3.org/WAI/tutorials/images/decorative/).

= Does Editorial Workflow Manager block publishing? =

Yes, when an administrator explicitly enables Block for the post type.

Advisory is the default. Administrators can select Block per mapped post type to require required manual items and enabled, applicable automatic rules before first publication (including private publication) or scheduling. Failed attempts save submitted work without publishing. Existing published and private posts remain editable.

Scheduled posts are rechecked when due. Failed checks return the post to Draft; an authorized user must resolve its requirements and publish or schedule it again. If a Block policy loses its template, an administrator must assign a replacement or select Advisory.

To receive an email when a scheduled post is held, enable **Email alerts for blocked scheduled posts** in **Settings → Editorial Workflow** and enter a dedicated recipient. The email includes the failed requirements or missing-template guidance and a link to the editor. Alerts are off by default. Delivery uses the site's WordPress mail setup.

Core REST, Quick Edit, bulk editing, and standard programmatic saves are guarded. The lower-level wp_publish_post() API receives a defensive rollback, but WordPress writes its status before that hook, so transient visibility and third-party publication side effects cannot be fully prevented. Raw database writes are outside supported enforcement. See docs/publication-policy.md for integration details.

= Can I use different editorial checklists for different post types? =

Yes.

You can assign different checklist templates to different supported post types under Settings > Editorial Workflow.

For example, blog posts can use an SEO-oriented checklist while another content type uses a different editorial process.

= Does it work with custom post types? =

It can be assigned to supported post types through the Editorial Workflow settings.

Automatic requirements that a particular mapped post type cannot support are ignored rather than counted as failures.

= Does it work with Classic Editor? =

No.

The checklist interface is built specifically for Gutenberg / the WordPress block editor.

= Do Optional checklist items affect publishing readiness? =

No.

Only Required items determine whether a post is shown as Ready or Incomplete.

Optional items can provide additional editorial guidance without preventing a post from reaching Ready status.

= How do automatic requirements affect readiness? =

Each enabled and applicable automatic requirement counts as a required item.

Automatic requirements update from the current post content and settings, cannot be manually checked, and appear in readiness summaries, post-list details, filters, recalculation tools, and dashboard totals.

Existing templates do not automatically enable these requirements.

= Can developers add custom automatic requirements? =

Yes.

Version 1.2.0 includes a versioned PHP registration API and an optional JavaScript evaluator contract.

Registered rules can be enabled on individual checklist templates and participate in the same readiness system as built-in automatic requirements.

See `docs/rule-registration-api.md` and the bundled standalone sample extension.

= What does the Quickstart wizard do? =

On fresh installations, Quickstart helps an administrator choose post types, assign starter templates, and open the block editor with the Editorial Checklist sidebar highlighted.

= Can I dismiss Quickstart or the editor tour? =

Yes.

Dismissal is stored per user, so one administrator can skip onboarding without changing another user's onboarding state.

= Can I duplicate an editorial checklist template? =

Yes.

Use the Duplicate row action on the Checklist Templates screen to create an editable copy of an existing template.

= What happens to existing or older checklist data? =

Legacy templates and label-based checked state remain supported.

Templates use an upgraded v2 format with UUID-based item IDs for more stable matching. When a legacy template is edited and saved using the newer editor, it is upgraded automatically.

A compatibility metadata mirror is maintained for legacy support.

== Changelog ==

= 2.2.1 =
* Reject stale editorial saves before they can overwrite a newer post or checklist.
* Keep competing REST saves out while a checklist review or publication is being finalized.
* Add editor recovery controls for copying unsaved work and opening the latest saved version.
* Warn administrators about database configurations that prevent manual checklist saves.

= 2.2.0 =

* Added manual checklist reconfirmation after edits to the title, body, or excerpt.
* Added a Recheck manual items action in the block editor and included stale required checks in readiness and publication validation.
* Preserved existing checkmarks until the next covered edit after upgrading.

= 2.1.0 =

* Added the Failed requirement filter to mapped post lists for failed automatic checks and incomplete required manual items.
* Added linked per-requirement counts and recalculation guidance to the Editorial Readiness dashboard.

= 2.0.0 =

* Added optional email alerts for posts held as drafts during scheduled publication under Block policy.
* Added a dedicated alert recipient setting and prevention of duplicate mail attempts for the same scheduled occurrence.

= 1.9.0 =

* Added unavailable custom-check advisories in the editor, template settings, post lists, and Editorial Readiness dashboard.
* Preserved intentionally cleared template assignments during upgrades and reactivation.

= 1.8.0 =

* Added per-image decorative marking with support for the native Image block control and a fallback for older block editors.
* Updated the image ALT requirement to use each content image’s stored ALT and report decorative images separately. Featured images still use Media Library ALT.
* Refreshed cached readiness for the revised image ALT requirement.

= 1.7.0 =

* Added local JSON template export/import, with strict validation and an accessible server-side preview.
* Preserved legacy and V2 item data, UUIDs, rule settings, and inactive custom-rule enablement in new unmapped copies.
* Added expiring user/site preview storage, atomic confirmation claims, and cleanup of failed or cancelled imports.
* Added portability regression coverage and updated the settings-only feature announcement.

= 1.6.0 =

* Added an optional minimum unique internal-link requirement with matching offline PHP and Gutenberg counting.
* Added accessible configuration validation preserving previous settings on invalid input.
* Integrated internal links with readiness displays, manager tools, and authoritative publication checks.
* Invalidated affected readiness when the site home URL or permalink settings change.
* Updated the dismissible settings-only announcement with internal-link setup guidance.

= 1.5.0 =

* Added independently enabled minimum/maximum category and tag requirements with inclusive thresholds and maximum-zero support.
* Added accessible range validation that preserves the affected taxonomy's previous limits while saving unrelated valid changes.
* Integrated taxonomy counts with live/saved editor results, readiness surfaces, and authoritative publication checks.
* Refreshed readiness after term relationship removals as well as assignments.
* Updated the dismissible settings-only announcement with category/tag-limit setup guidance.

= 1.4.0 =

* Added an independently enabled maximum word-count requirement, including live editor feedback and authoritative publication validation.
* Added enabled-limit validation and range checks that preserve the previous word limits on invalid submissions.
* Aligned the live checklist word counter with existing PHP HTML-stripping and entity-decoding semantics without changing saved-post counting.
* Integrated maximum-word failures with missing requirements, readiness filters, recalculation, and dashboard totals.
* Replaced the settings-only announcement with maximum-word-count setup guidance, dismissible independently by each administrator.

= 1.3.0 =

* Added opt-in Advisory / Block publication policies per mapped post type, defaulting to Advisory.
* Added authoritative first-publication and scheduling checks across Gutenberg, REST, Quick Edit, bulk editing, and standard save APIs.
* Added revalidation of scheduled posts before publication, with failed posts held as drafts.
* Added actionable blocked-publication messages and recovery state while preserving submitted work.
* Added a settings-only publication-policy announcement with persistent dismissal per administrator and site.
* Kept published and private post updates editable and documented lower-level integration limits.

= 1.2.0 =

* Added a versioned PHP and JavaScript API for code-defined automatic requirements.
* Added per-template enablement for registered automatic rules.
* Added authoritative server-side evaluation for custom rules.
* Added optional live Gutenberg evaluation.
* Added saved-result refresh for registered rules.
* Added dependency-aware readiness invalidation.
* Added registry fingerprinting for extension activation, deactivation, and rule-version changes.
* Added developer documentation and a standalone sample rule extension.

= 1.1.0 =

* Added five configurable automatic requirements for featured images, excerpts, minimum word count, category/tag presence, and image alternative text.
* Added live automatic-result status to the Gutenberg checklist sidebar.
* Integrated automatic results with readiness caches, post-list details, filters, recalculation tools, and dashboard totals.
* Kept existing templates unchanged until automatic requirements are explicitly enabled.
* Excluded unsupported automatic rules from readiness evaluation.

= 1.0.0 =

* Added Ready, Incomplete, and Not calculated filters to mapped post lists.
* Added expandable missing-required-item details to the Readiness column.
* Added selected-post and batched all-post readiness recalculation tools.
* Added an Editorial Readiness dashboard summary with links to filtered post lists.

== Upgrade Notice ==

= 2.2.1 =
Fixes conflicting saves from multiple editor tabs. Preserve your edits and reload open editors after updating. Sites with a custom database drop-in should review the database compatibility section before upgrading.

= 2.2.0 =

Existing manual checkmarks stay valid until the next edit to the title, body, or excerpt. Select Recheck manual items in the block editor to review the revised content.

= 2.1.0 =

Use Recalculate all readiness on each mapped post list to include older posts in the new failed requirement counts.

= 2.0.0 =

Optional scheduled publication alerts are off after upgrading. To enable them, enter a dedicated recipient in Settings → Editorial Workflow. Your template assignments and publication policies stay in effect.

= 1.9.0 =

The editor and readiness screens now flag configured custom checks whose provider is unavailable. Ready reflects the requirements that were evaluated. Inactive checks remain excluded from publication enforcement and resume evaluation when their provider registers them again.

= 1.8.0 =

The image ALT rule now checks stored content ALT. Add descriptions to informative images or explicitly mark eligible decorative Image blocks. Review scheduled posts under Block policy if they relied on Media Library ALT for content images.

= 1.7.0 =

Adds basic JSON template import/export under Checklist Templates. Imports create new unmapped copies after preview and confirmation. Existing checklists, mappings, and publication policies are not changed.

= 1.6.0 =

Adds optional minimum unique internal links. Existing and starter templates keep the rule disabled until configured. Counts literal links within this site's home URL without fetching destinations; publication policy remains Advisory unless explicitly configured otherwise.

= 1.5.0 =

Adds optional minimum/maximum category and tag limits. Existing and starter templates keep all four disabled until configured. The existing category-or-tag presence rule remains unchanged; assigned default categories count toward limits.

= 1.4.0 =

Adds an optional maximum word-count requirement alongside the existing minimum. Existing and starter templates keep maximum disabled until configured. Enabled limits must be valid whole numbers; live counts now mirror existing PHP validation.

= 1.3.0 =

Adds optional Block publication policies and scheduled-post revalidation. Existing sites remain Advisory until an administrator opts in. Failed attempts preserve submitted work without publishing; published and private posts remain editable.
