# Publication policy

Administrators select Advisory or Block per post type in Settings → Editorial Workflow. Advisory is the default on both fresh installs and upgrades. Block requires a valid mapped checklist template when first enabled. If that template is later removed, the policy stays active and publication is held until an administrator fixes the mapping or chooses Advisory.

## What is checked

Block gates a non-public post entering Publish, Private, or Scheduled. Existing published/private posts remain editable. Required manual items and enabled, applicable built-in and registered rules must pass. Optional items and `not_applicable` results are excluded. A valid template with no applicable requirements permits publication. Unavailable rule providers remain excluded under the 1.2.0 API contract. The editor and admin readiness views show an advisory for enabled custom checks whose provider is unavailable. Ready reflects the applicable requirements that were evaluated. Active evaluator errors fail safely.

The gate recalculates current requirements without trusting readiness cache metadata. It saves submitted content, terms, featured media, and checklist metadata under a non-public status, evaluates that saved state, and promotes it only on success. Drafts and autosaves remain available. Live editor feedback is provisional; PHP is authoritative.

## Manual checks after content changes

Manual checkmarks apply to the title, stored body markup, and excerpt that the editor reviewed. The comparison normalizes line endings and ignores formatting in block delimiters, including an explicit default of `dropCap: false` on Paragraph blocks. Changing a featured image, assigning terms, or changing the post status alone leaves the manual review current. Returning to the reviewed content restores its checkmarks until the editor saves a fresh checklist. Posts checked before 2.2.0 keep their checkmarks until the next change to a tracked field.

When checkmarks need rechecking, use **Recheck manual items** in Gutenberg, tick the relevant items again, and save. Stale required marks count as incomplete in readiness and Block publication checks. Optional marks are included in the fresh checklist and have no effect on publication. Revisions and autosaves that only create a revision leave the parent’s review alone. An autosave that updates the parent draft can make its current review stale.

## Failed attempts and recovery

When requirements block publication, the submitted work is saved without publishing. Draft and Pending statuses are retained. New posts and failed scheduled posts are held as Draft. Dates are preserved. Core REST returns HTTP 409 with code `ediworman_publication_blocked`, an actionable message, and `post_id`, `post_status`, and `missing_required` data. Resolve the requirements and try publication again.

### Concurrent editorial saves

The editor sends the server's `save_base` token with saves to an existing post that has a mapped manual checklist. This token identifies the saved title, body, excerpt, publication status and dates, review state, and manual template definitions. The review's `base` still identifies the previous review record, and `version` identifies the content covered by the submitted review. An active review for an existing post needs all three. New posts have no previous saved-state token. For mapped manual checklists, REST clients update marks through `ediworman_manual_review`. Unchanged legacy metadata in an ordinary save is accepted, and existing records keep their checklist state.

The editor keeps local edits when it detects a stale token. Use **Copy unsaved work** and **Reload latest saved version**, then reconcile the edits and recheck the checklist. A successful autosave that updates the parent can advance the editor's token. A revision-only autosave leaves the parent's token unchanged.

| REST code | HTTP | Expected persistence |
| --- | --- | --- |
| `ediworman_review_conflict` | 409 | The controller did not write the submitted post or review. |
| `ediworman_save_in_progress` | 409 | Another guarded request owns the post. The competing request did not write it. |
| `ediworman_review_not_saved` | 422 | WordPress saved the content but could not confirm the requested review, for example after sanitizing markup. Block keeps an attempted first publication on hold. |
| `ediworman_publication_blocked` | 409 | WordPress saved the post without publishing it. |
| `ediworman_save_unavailable` | 503 | The response's `post_write` says whether the controller was prevented from starting or whether the outcome is uncertain. |

The guard uses immediate MySQL or MariaDB named locks on WordPress's standard database connection, scoped to the site and post. The claim spans supported core REST writes, review persistence, and publication finalization. A live connection does not lose its claim to a timer. If another worker owns the claim, the request fails immediately. The owning connection releases the lock on cleanup or disconnect. Tokenless ordinary REST clients still serialize with guarded saves and can update the latest state after the claim is free. Parent-capable autosaves share the claim. Autosaves for other authors and posts already outside draft statuses normally write only a revision.

Sites with a database drop-in (`wp-content/db.php`) or a replacement `wpdb` class receive HTTP 503 for guarded saves in both Advisory and Block mode. Ask your host or database administrator whether you can restore the standard WordPress database connection. If your editorial policy allows, assign an automatic-only template to affected content types. Manual review is unavailable on those types while the automatic-only template is assigned. After either change, have editors preserve their unsaved work and reload any open editors.

Administrators see a warning in Editorial Workflow settings. When manual checklists are affected, they also see it on the Dashboard and affected editing screens. The warning clears when you restore the standard database connection. The Dashboard and editing-screen warnings also clear once their affected content types use automatic-only templates.

If WordPress reconnects during a database operation, it may retry a write before the next ownership check. In that case the editor may receive an uncertain save result. Non-REST writers, including classic saves, revision restores, cron, and direct database writes, are outside this lock. The server still checks final stored content before accepting a review and uses saved readiness to gate publication.

Scheduled posts are checked both when scheduling and when their publication is due. If requirements change and fail at that time, the post becomes Draft and its publication event is cleared. Resolving requirements does not automatically publish it: an authorized user must publish or schedule it again.

The latest failure marker is `_ediworman_publication_blocked`, containing only its reason, scheduled-hold flag, and timestamp. This is recovery state, not an audit history. Editor/list explanations are recomputed and resolved markers are removed lazily. Uninstall removes the marker and existing settings on each site.

## Email alerts for blocked scheduled posts

In **Settings → Editorial Workflow**, a site administrator can enable alerts and choose one dedicated recipient for the site. Alerts default to off on fresh installations and upgrades. The chosen recipient should be able to open the post editor and resolve the problem.

When Block holds a due scheduled post as a draft, the plugin attempts one plain-text email for that scheduled occurrence through WordPress mail. It includes the site and post title, the failed requirements or missing-template guidance, and a link to the WordPress editor. The email leaves out the draft body. The editor link requires sign-in and normal edit permissions.

A later scheduled occurrence can trigger another alert. Mail transport failures leave the draft and its recovery notice available. Manual publication failures and posts that fail before they can be scheduled are handled in the editor.

## Supported integrations and limits

Gutenberg, the core REST posts controller, Quick Edit, bulk editing, and `wp_insert_post()`/`wp_update_post()` are guarded. Programmatic save functions can still return a post ID when publication is held; integrations must inspect `get_post_status()` before claiming success. Saves with after-insert hooks disabled use the ordinary insert-hook fallback. REST saves defer promotion until metadata and additional fields have completed successfully.

Holding then promoting a post invokes save hooks more than once. Integrations should make save callbacks idempotent and respond to actual public status transitions when publishing side effects are intended. Publication callbacks run only after the gate passes on guarded paths.

WordPress's lower-level `wp_publish_post()` directly writes the public status before its first transition hook. The plugin adds a defensive rollback on that path, but cannot prevent transient visibility or guarantee that third-party publication callbacks will not run. Use the guarded save APIs for integrations that need reliable pre-publication enforcement. Raw SQL status changes and plugins that remove or override enforcement hooks are outside this contract.

Administrators can fix the template or return a post type to Advisory. Publication and alert delivery have no automatic retries. The plugin sends alerts through the site's WordPress mail transport only when an administrator enables them.
