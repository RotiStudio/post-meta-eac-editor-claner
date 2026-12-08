<!-- Generated from readme.txt by ~/rotistudio-wp/bin/readme-md. Edit readme.txt, not this file. -->

![Post Meta Editor and Cleaner by RotiStudio](.wordpress-org/banner-1544x500.png)

# Post Meta Editor and Cleaner by RotiStudio

> Post Meta bulk editor to delete unused data, overwrite values, run search and replace, and clean your database directly from the admin panel.

| | |
|---|---|
| Contributors | rtomo, rotistudio |
| Tags | post meta, cleanup, database, optimization, editor |
| Requires at least | 6.6 |
| Tested up to | 7.2 |
| Requires PHP | 7.4 |
| Stable tag | 2.0.1 |
| License | GPLv2 or later |
| License URI | [https://www.gnu.org/licenses/gpl-2.0.html](https://www.gnu.org/licenses/gpl-2.0.html) |
| Donate link | [https://rotistudio.com/contact/](https://rotistudio.com/contact/) |

[Plugin page on wordpress.org](https://wordpress.org/plugins/post-meta-eac-rotistudio/)

## Description

Post Meta bulk editor to delete unused data, overwrite values, run search and replace, and clean your database directly from the admin panel.

Hungarian: [Magyar nyelvű bővítmény leírás](https://rotistudio.hu/bovitmenyek/post-meta-szerkeszto-es-tisztito/)

### Why use this plugin?

Over time, WordPress sites accumulate post meta data from plugins, themes, and page builders. When you switch or remove plugins, their meta often stays in the database - bloating tables, slowing queries, and making backups larger. Post Meta Editor and Cleaner gives you direct control over this data.

### Key benefits

* **Database optimization** - Remove orphaned meta from deleted plugins to reduce database size and improve performance.
* **Source identification** - See which plugin or theme created each meta key. The built-in source map recognizes 50+ popular plugins (WooCommerce, Yoast, Rank Math, Elementor, Jetpack, WPML, and many more).
* **Table search, filters and sorting** - Advanced search across meta key, post type and field content (including serialized fragments); column filters for Meta Key, Source and Post Type; sort by Meta Key, Source, Count or Size.
* **Bulk delete** - Delete more meta keys at once. Adjust process speed to avoid timeouts on large sites.
* **Search and replace** - Update URLs, domain names, or text across all posts. Works with serialized data, including double-serialized values - both array values and array keys can be updated. Values containing PHP objects are skipped for safety.
* **Flexible deletion** - Delete the entire meta key and its values, or clear values only while keeping the key structure.
* **Safe editing** - Overwrite meta values in bulk, or perform targeted search-and-replace. Every destructive action shows a preview first (how many rows would change, with before and after examples). Batches are resumable after connection errors, can be stopped after the current batch, concurrent operations on the same meta key are blocked server-side, and any database error stops the operation with a clear message. Ideal for migrations, domain changes, or fixing incorrect product data.
* **Large-site friendly** - On catalogs with many products the overview is not scanned automatically. You start with Read data when ready; progress shows percentage and item counts; selected rows can be refreshed without rebuilding the whole index.

### What you can do

* Browse the post meta overview with search, column filters and sortable columns (including Size in MB).
* Clean up after removing plugins or themes.
* Migrate a site and update old URLs in meta fields.
* Fix WooCommerce product attributes, SEO meta, or custom fields in bulk.
* Identify and remove unused or duplicate meta keys.
* Reduce `wp_postmeta` table size for faster backups and queries.

### WP-CLI

The same operations are available from the command line with [WP-CLI](https://wp-cli.org/), using the same engine and locks as the admin screen:

* `wp postmeta-eac status` - state of the post meta index.
* `wp postmeta-eac read` - read the index (needed once before `list`).
* `wp postmeta-eac reset` - clear the index (no post meta is deleted).
* `wp postmeta-eac list` - meta keys with counts, sizes and sources; search, filters, sorting and the usual `--format` options.
* `wp postmeta-eac delete <meta-key>... [--value-only]` - delete meta keys, or only their values.
* `wp postmeta-eac overwrite <meta-key> --value=<value>` - overwrite the values of a meta key.
* `wp postmeta-eac replace <meta-key> --search=<text> --replace=<text> [--keys]` - search and replace in values (serialized data included).
* `wp postmeta-eac refresh <meta-key>...` - update meta keys in the index.
* `wp postmeta-eac unlock <meta-key>` - stop the operation that holds a meta key, whoever started it.
* `wp postmeta-eac settings list`, `settings get <name>`, `settings set <name> <value>` - show and change the plugin settings (process_speed, items_per_page, fluid_width, keep_data).

The destructive commands ask for confirmation (skip it with `--yes`), take `--dry-run` to see what would change without writing anything, and `--batch-size` (1 to 5000 posts). Run `wp help postmeta-eac <command>` for every option.

### Important

Before making any changes, create a backup, as modifications and deletions can only be restored from a backup.

### More

Do you have other plugins? Yes, check my plugins website: [rotistudio.com](https://rotistudio.com/plugins/)
Where can we learn more about your work? Check my personal website there: [rottenbacher.hu](https://rottenbacher.hu/)

## Screenshots

1. The Post meta table: every meta key with its source plugin, post types, count, size and a sample value.

   ![The Post meta table: every meta key with its source plugin, post types, count, size and a sample value.](.wordpress-org/screenshot-1.png)

2. Read data: the index is read only when you ask for it.

   ![Read data: the index is read only when you ask for it.](.wordpress-org/screenshot-2.png)

3. Settings tab: process speed, items per page, full width and the uninstall choice.

   ![Settings tab: process speed, items per page, full width and the uninstall choice.](.wordpress-org/screenshot-3.png)

4. Help tab with the frequently asked questions and the WP-CLI guide.

   ![Help tab with the frequently asked questions and the WP-CLI guide.](.wordpress-org/screenshot-4.png)

5. Dry-run preview before a search and replace: how many rows would change, with before and after examples.

   ![Dry-run preview before a search and replace: how many rows would change, with before and after examples.](.wordpress-org/screenshot-5.png)

## Installation

1. Upload the plugin folder to your `/wp-content/plugins/` directory.
2. Activate the plugin through the 'Plugins' menu in WordPress.
3. Go to Dashboard / Tools / Post Meta EAC

## Frequently Asked Questions

### How can I use it?

Install and activate the plugin, then navigate to the Post Meta EAC menu in your WordPress admin.

### Do I need to create a backup before using this plugin?

Yes - always create a full database backup before deleting any post meta data. Deletions are permanent and cannot be undone without a backup.

### The operation is slow or seems to be stuck - what should I do?

The plugin processes posts in batches. If the operation is slow or appears to hang, reduce the batch size on the Settings tab. Lower the "Process speed" value (e.g. from 50 to 10–20). This reduces the number of posts processed per request, which lowers the load on your server.

### Why does the Post Meta table not load automatically?

On large sites the full overview scan can take several minutes. The Post meta table tab opens immediately and shows a Read data button so you start the scan when you are ready. Use Refresh all data to rebuild the full index, or the bulk Refresh data action for selected rows only. The Settings tab also has Clear index and require re-read to return to that first-launch state.

### What happens to my data when I delete the plugin?

By default the settings are kept, so a reinstall finds them; only temporary data (the cached index, search results, locks) is removed. Turn off "Keep settings and data when the plugin is deleted" on the Settings tab to remove everything the plugin stored. Post meta rows in the database are never deleted by uninstalling.

### Which posts are affected by the operations?

All post types are processed, including revisions. Trashed and auto-draft posts, and orphaned meta rows without an existing post, are excluded from both the table and the operations.

### Who can use the plugin?

By default, users with the `manage_post_meta_cleanup` capability (administrators receive it on plugin activation; when the site owner moves it to another role, updates keep that choice). Since the plugin exposes and edits post meta of every post type, sites with custom roles can tighten this via the `rspmeac_capability` filter. Overwrite and search and replace also need the `unfiltered_html` capability, because the new values can reach the front end unescaped: on a multisite network only super admins can run them. The WP-CLI commands are meant for people with shell access to the server and do not check a WordPress user or capability.

## Changelog

### 2.0.1

* Security: overwrite and search and replace need the `unfiltered_html` capability (on multisite: super admins only).
* Security: a retried last batch (lost response) or a batch that stopped midway never applies a search and replace twice; the confirmation warns when the replacement contains the search text.
* Security: meta keys are matched exactly: operations no longer touch keys that differ only in letter case, accents or trailing spaces, and such keys are listed separately.
* Security: updates no longer give the plugin capability back to administrators when the site owner moved it to another role.
* Security: searches in stored values are sent in the request body (not in server logs), run one at a time and keep one cache entry per user; meta keys longer than 255 characters are rejected.
* Security: a site administrator can stop an operation that another user keeps running on a meta key (also `wp postmeta-eac unlock`); WP-CLI output replaces control characters from stored data.

### 2.0.0

* New: the admin screen is rebuilt as one page with tabs (Post meta table, Settings, Help) in the RotiStudio admin design (RS Sitekit 0.3.3). The old separate Settings and Help pages are removed.
* New: every destructive action is confirmed in a dialog with a dry-run preview: how many rows would change or be skipped, with before and after examples, and an optional check of all rows.
* New: a running operation can be stopped after the current batch; the meta key is free again at once.
* New: the table loads page by page without reloading the screen; sorting, column filters, searching and paging keep working for thousands of meta keys, and the meta key search field suggests keys while you type.
* New: the backup reminder can be closed per user after a confirmation.
* Compatibility: tested with WordPress 7.2.
* New: on WordPress 7.2 and later the admin screen uses WordPress's new admin icons (Overwrite: comment edit icon, Delete value: brush); earlier versions keep the Dashicons. The pager's Previous and Next are arrow buttons.
* New: "Full width" setting: the plugin page can use the whole width of the screen.
* New: "Keep settings and data when the plugin is deleted" setting (on by default). The old "Delete plugin data" checkbox is migrated automatically. Temporary data is always removed on uninstall.
* Improvement: the plugin logic moved into a service layer with REST routes for the admin screen (rspmeac/v1). The routes accept only the logged-in admin screen (session cookie and nonce); application passwords and token logins are refused.
* Improvement: searches in stored values are no longer written into the browser address bar or history.
* Improvement: deleting or overwriting very large meta values no longer loads them into PHP memory; search and replace batches are limited by size and skip values above 10 MB.
* Improvement: long batches renew their lock, operation checkpoints are always read fresh, and two operations finishing at the same time can no longer lose an update of the cached index.
* Fix: unusable values (for example invalid UTF-8) are rejected instead of blanking the stored data.
* Fix: a settings value sent as an array no longer sets the batch size to 1.
* New: WP-CLI commands (`wp postmeta-eac`): status, read, reset, list, delete, overwrite, replace, refresh and settings, with confirmation, `--dry-run` and a progress bar.
* Developer: public API `RSPMEAC_API` (version 1), the `rspmeac_loaded`, `rspmeac_overview_rebuilt` and `rspmeac_operation_batch_completed` actions, and the `rspmeac_meta_sources` and `rspmeac_admin_menu_items` filters.

### 1.4.0

* Improvement: AJAX endpoints use action-specific nonces (process, refresh, count) instead of one shared nonce.
* Improvement: operation locks store the owning user ID - another admin cannot continue or hijack an in-flight checkpoint via a guessed operation ID.
* Improvement: same operation ID with altered parameters (fingerprint mismatch) is rejected instead of rewriting the checkpoint.
* Improvement: Settings API options require the plugin capability (`manage_post_meta_cleanup`), matching the admin UI.
* Improvement: meta keys and values strip null bytes and invalid UTF-8 before prepared SQL / meta API use; operation IDs require a minimum length.
* Improvement: bulk refresh and count requests are capped at 500 meta keys per request.
* Improvement: direct file access guard on `meta-sources.php`.
* Improvement: capability grant extracted to `rspmeac_add_capabilities()` for activation and upgrade sync.
* Compatibility: tested with WordPress 7.1.

### 1.3.0

* Improvement: first visit to the Post Meta table no longer runs the expensive overview scan automatically - a Read data button starts it when you are ready (better UX on large WooCommerce sites).
* Improvement: Settings action to clear the cached index and return to the Read data screen (same as first launch).
* Improvement: unified progress display for bulk and row actions - Processing: X% (completed / total), updated after each batch from Process speed.
* Improvement: Refresh all data rebuilds the full overview; bulk Refresh data updates only the selected rows (counts, size, source, sample) without a full page rebuild.
* Improvement: Edit and Delete merged into one Actions column (icon toggles).
* Improvement: Size column (MB); Meta Key, Source, Count and Size are sortable (ASC/DESC). Default order remains Meta Key ascending.
* Improvement: column filters for Meta Key (text search), Source and Post Type (select).
* Improvement: advanced Search panel - search in meta key, post type and field content (including serialized fragments), with optional meta key / source narrowing.
* Improvement: language files updated - regenerate or update your .mo translation files (e.g. via Poedit) so new UI strings appear in your language.
* Performance: overview rebuild uses one grouped SQL scan (counts + sizes) with a rebuild lock; sources are resolved once into the cache; TTL extended; after operations only the affected key is refreshed in the cache.
* Performance: sample values for the current page use LIMIT 1 per key and are truncated in SQL (no heavy GROUP BY / full LONGTEXT loads).
* Performance: batch processing uses keyset pagination (post ID cursor) and prefetches affected meta rows in one query per batch.
* Fix: search & replace no longer corrupts double-serialized meta values - nested serialized strings are unserialized, processed and re-serialized layer by layer, so the stored byte-length prefixes stay valid.
* Fix: search & replace on names and values aborts the row when a key rename would overwrite another existing key (including numeric-string key casts), instead of silently losing data.
* Fix: embedded serialized data is unserialized with object instantiation disabled (allowed_classes false) and a nesting depth limit, so crafted payloads cannot trigger object wakeup code or endless recursion; rows containing objects or unreadable serialized data are skipped and reported.
* Fix: every database write is verified - failed updates or deletes stop the operation with the affected post IDs instead of reporting a false success.
* Fix: "Delete (value only)" clears each meta row individually by meta ID, so posts storing multiple values under the same key keep their row count instead of collapsing into a single row.
* Fix: a per-meta-key server-side lock rejects concurrent operations started from another tab or by another admin.
* Fix: interrupted operations are safe to retry - the server stores a checkpoint per operation, failed requests are retried automatically and already processed rows are never replayed (no more double replacements).
* Fix: the Count column counts posts (distinct), not meta rows, matching the Help page description.
* Fix: the sample value shown in the table now excludes trashed, auto-draft and orphaned meta rows, consistently with the counts.
* Fix: the admin page no longer fatals when the PHP mbstring extension is missing.
* Fix: meta keys named like "null", "true" or JSON literals no longer break the row actions (verbatim data attribute reads).
* Improvement: settings are registered via the WordPress Settings API; plugin options are stored without autoload.
* Improvement: dedicated `manage_post_meta_cleanup` capability (granted to administrators on activation); customizable via the `rspmeac_capability` filter.
* Improvement: uninstall also removes the cached overview transient and leftover operation lock records, with multisite support.
* Improvement: unified pagination rendering without duplicated element IDs; UI texts clarify that trashed and auto-draft posts are not affected.

### 1.2.0

* Fix: meta rows stored on post revisions (e.g. Elementor data) could not be deleted or edited - operations now use the low-level metadata API instead of the post meta wrappers, so they target the exact rows shown in the table.
* Fix: "Delete (value only)" could run in an endless loop when the number of affected posts exceeded the batch size.
* Fix: posts holding multiple rows for the same meta key no longer collapse into a single value during search & replace - rows are updated individually by meta ID.
* Fix: batch processing uses deterministic ordering (ORDER BY post ID), so no posts are skipped or processed twice.
* Fix: values containing backslashes are no longer corrupted on save; meta keys and values with HTML or percent-encoded characters are now matched correctly.
* Improvement: the batch continuation offset is now calculated server-side.
* Performance: the meta overview table is cached in a transient (auto-invalidated after every operation) and a "Refresh data" button was added.
* Performance: deterministic sample value query compatible with ONLY_FULL_GROUP_BY SQL mode.
* Improvement: unified process speed default (50), canonical admin URLs under Tools, removed dead code.

### 1.1.0

* Minor code fix.
* WordPress 7.0 compatibility check
* PHP 8.5 compatibility check

### 1.0.0

* Initial release.

## Upgrade Notice

### 2.0.1

Security fixes: search and replace is never applied twice on a retry, overwrite and search and replace need the unfiltered_html capability, and meta keys are matched exactly. Update recommended.

### 2.0.0

New admin screen with a preview before every destructive action and a stop button for running operations. Your settings are kept; the uninstall setting becomes "Keep settings and data" (on by default).

### 1.4.0

Hardening for AJAX nonces, operation locks, and Settings capability checks. Tested with WordPress 7.1. Update recommended.

### 1.3.0

Important data-safety fixes plus large-site UX: double-serialized values are no longer corrupted by search & replace, interrupted operations are safe to retry, and the overview scan starts only when you click Read data. Update strongly recommended.

### 1.2.0

Important bug fixes: deleting meta stored on post revisions now works, endless loop in "Delete (value only)" fixed, safer search & replace on multi-value meta keys. Update recommended.

### 1.1.0

* Minor code fix.
* WordPress 7.0 compatibility check
* PHP 8.5 compatibility check

### 1.0.0

Initial release.

## Support

- RotiStudio.com/support - Official
- WordPress.org Plugin Support forum
