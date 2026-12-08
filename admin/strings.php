<?php
/**
 * Translated strings of the admin app (the app itself never translates).
 *
 * @package PostMetaEAC_RotiStudio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	// Frame.
	'pluginName'                      => __( 'Post Meta Editor and Cleaner', 'post-meta-eac-rotistudio' ),
	'menuLabel'                       => __( 'Post Meta EAC sections', 'post-meta-eac-rotistudio' ),
	'footerLink'                      => __( 'rotistudio.com', 'post-meta-eac-rotistudio' ),
	'requestFailed'                   => __( 'The request failed. Reload the page and try again.', 'post-meta-eac-rotistudio' ),
	'buttonCancel'                    => __( 'Cancel', 'post-meta-eac-rotistudio' ),

	// Settings.
	'settingsTitle'                   => __( 'Settings', 'post-meta-eac-rotistudio' ),
	'sectionProcessing'               => __( 'Processing', 'post-meta-eac-rotistudio' ),
	'labelProcessSpeed'               => __( 'Process speed', 'post-meta-eac-rotistudio' ),
	'helpProcessSpeed'                => __( 'If you experience errors or timeouts, decrease this value and try again. Set high values only if you know what you are doing.', 'post-meta-eac-rotistudio' ),
	/* translators: %s: number of posts. */
	'optionPostsPerBatch'             => __( '%s posts per batch', 'post-meta-eac-rotistudio' ),
	'labelItemsPerPage'               => __( 'Items per page', 'post-meta-eac-rotistudio' ),
	'helpItemsPerPage'                => __( 'Specify how many meta keys to display per page. Avoid very high values unless your server is powerful.', 'post-meta-eac-rotistudio' ),
	/* translators: 1: minimum, 2: maximum. */
	'errorItemsPerPage'               => __( 'Enter a whole number from %1$s to %2$s.', 'post-meta-eac-rotistudio' ),
	'sectionUninstall'                => __( 'Uninstall', 'post-meta-eac-rotistudio' ),
	'sectionDisplay'                  => __( 'Display', 'post-meta-eac-rotistudio' ),
	'labelFullWidth'                  => __( 'Full width', 'post-meta-eac-rotistudio' ),
	'toggleFullWidth'                 => __( 'Use the full width of the screen', 'post-meta-eac-rotistudio' ),
	'helpFullWidth'                   => __( 'When this is off, the plugin page is at most 1240 pixels wide.', 'post-meta-eac-rotistudio' ),
	'keepDataDialogTitle'             => __( 'Delete the data with the plugin?', 'post-meta-eac-rotistudio' ),
	'keepDataDialogText'              => __( 'When this is off, deleting the plugin also deletes its settings, the cached post meta index and its capability. When it is on, they are kept, and they are back when the plugin is installed again. Post meta rows in the database are never deleted.', 'post-meta-eac-rotistudio' ),
	'keepDataConfirm'                 => __( 'Yes, delete the data', 'post-meta-eac-rotistudio' ),
	'labelPluginData'                 => __( 'Plugin data', 'post-meta-eac-rotistudio' ),
	'labelKeepData'                   => __( 'Keep settings and data when the plugin is deleted', 'post-meta-eac-rotistudio' ),
	'helpKeepData'                    => __( 'Turn it off to remove everything the plugin stored when you delete it.', 'post-meta-eac-rotistudio' ),
	'noteRemoveData'                  => __( 'Deleting the plugin (not deactivating it) will remove its settings, the cached post meta index and its capability. Post meta rows in the database (wp_postmeta) are never deleted.', 'post-meta-eac-rotistudio' ),
	'buttonSaveSettings'              => __( 'Save settings', 'post-meta-eac-rotistudio' ),
	'savingSettings'                  => __( 'Saving…', 'post-meta-eac-rotistudio' ),
	'settingsSaved'                   => __( 'Settings saved.', 'post-meta-eac-rotistudio' ),
	'sectionIndex'                    => __( 'Post meta table index', 'post-meta-eac-rotistudio' ),
	'helpIndex'                       => __( 'Clears the cached overview so the Post meta table tab returns to the first-launch state. You will need to click Read data again before the table and tools appear. On large sites that scan can take several minutes.', 'post-meta-eac-rotistudio' ),
	'buttonClearIndex'                => __( 'Clear index and require re-read', 'post-meta-eac-rotistudio' ),
	'buttonClearingIndex'             => __( 'Clearing…', 'post-meta-eac-rotistudio' ),
	'dialogClearIndexTitle'           => __( 'Clear the post meta table index?', 'post-meta-eac-rotistudio' ),
	'dialogClearIndexText'            => __( 'The Post meta table tab returns to the Read data screen. Reading the data again can take several minutes on large sites. No post meta is deleted.', 'post-meta-eac-rotistudio' ),
	'indexCleared'                    => __( 'Index cleared. Read the data again on the Post meta table tab.', 'post-meta-eac-rotistudio' ),

	// Help.
	'helpTitle'                       => __( 'Frequently asked questions', 'post-meta-eac-rotistudio' ),
	'supportOfficial'                 => __( 'Official support', 'post-meta-eac-rotistudio' ),
	'morePlugins'                     => __( 'More plugins', 'post-meta-eac-rotistudio' ),
	'faqBackupQ'                      => __( 'Do I need to create a backup before using this plugin?', 'post-meta-eac-rotistudio' ),
	'faqBackupA1'                     => __( 'Yes - always create a full database backup before deleting any post meta data. Deletions are permanent and cannot be undone without a backup.', 'post-meta-eac-rotistudio' ),
	'faqBackupA2'                     => __( 'You can create a backup using a backup plugin (e.g. UpdraftPlus, All-in-One WP Migration) or directly from phpMyAdmin by exporting your database.', 'post-meta-eac-rotistudio' ),
	'faqUndoQ'                        => __( 'Can a deletion be undone?', 'post-meta-eac-rotistudio' ),
	'faqUndoA'                        => __( 'No. Deletions are irreversible and can only be restored from a database backup.', 'post-meta-eac-rotistudio' ),
	'faqSlowQ'                        => __( 'The operation is very slow or seems to be stuck - what should I do?', 'post-meta-eac-rotistudio' ),
	'faqSlowA1'                       => __( 'The plugin processes posts in batches. If the operation is slow or appears to hang, reduce the batch size on the Settings tab.', 'post-meta-eac-rotistudio' ),
	'faqSlowA2'                       => __( 'Lower the "Process speed" value (e.g. from 50 to 10–20). This reduces the number of posts processed per request, which lowers the load on your server.', 'post-meta-eac-rotistudio' ),
	'faqDeleteQ'                      => __( 'What is the difference between "Delete (key + value)" and "Delete (value only)"?', 'post-meta-eac-rotistudio' ),
	'faqDeleteKeyTerm'                => __( 'Delete (key + value):', 'post-meta-eac-rotistudio' ),
	'faqDeleteKeyText'                => __( 'Permanently removes the meta key and all its values from every post. The key will no longer appear in the table.', 'post-meta-eac-rotistudio' ),
	'faqDeleteValueTerm'              => __( 'Delete (value only):', 'post-meta-eac-rotistudio' ),
	'faqDeleteValueText'              => __( 'Clears the stored value but keeps the meta key in the database. Each existing meta row is cleared individually, so posts storing multiple values under the same key keep their row count. The key remains visible in the table with a count of 0.', 'post-meta-eac-rotistudio' ),
	'faqCountQ'                       => __( 'What does the "Count" column show?', 'post-meta-eac-rotistudio' ),
	'faqCountA'                       => __( 'The Count column shows the number of posts that have a non-empty value stored for the given meta key. Posts that have the key but an empty value are not counted.', 'post-meta-eac-rotistudio' ),
	'faqScopeQ'                       => __( 'Which posts are affected by the operations?', 'post-meta-eac-rotistudio' ),
	'faqScopeA'                       => __( 'All post types are processed, including revisions. Trashed and auto-draft posts, and orphaned meta rows without an existing post, are excluded from both the table and the operations.', 'post-meta-eac-rotistudio' ),
	'faqEditQ'                        => __( 'What are the Edit actions (Overwrite, Search and replace)?', 'post-meta-eac-rotistudio' ),
	'faqOverwriteTerm'                => __( 'Overwrite', 'post-meta-eac-rotistudio' ),
	'faqOverwriteText'                => __( 'Replaces the full post meta field content for all posts with the new value you enter. Use this when you want to set the same value everywhere.', 'post-meta-eac-rotistudio' ),
	'faqReplaceValueTerm'             => __( 'Search and replace (only value)', 'post-meta-eac-rotistudio' ),
	'faqReplaceValueText'             => __( 'Finds and replaces text only in the stored values. Array keys (names) in serialized data remain unchanged. Works on both plain text and serialized arrays.', 'post-meta-eac-rotistudio' ),
	'faqReplaceKeyTerm'               => __( 'Search and replace (name and value)', 'post-meta-eac-rotistudio' ),
	'faqReplaceKeyText'               => __( 'Finds and replaces text in both values and array keys within serialized data. Use this when you need to rename keys (e.g. pa_color to pa_color2) in addition to values.', 'post-meta-eac-rotistudio' ),
	'faqSkippedText'                  => __( 'For safety, some rows are skipped and left untouched: values containing PHP objects, serialized data that cannot be read, and rows where a key rename would overwrite another existing key. The status message shows how many rows were skipped.', 'post-meta-eac-rotistudio' ),
	'faqAccessQ'                      => __( 'Who can use the plugin?', 'post-meta-eac-rotistudio' ),
	'faqAccessA'                      => __( 'By default, users with the manage_post_meta_cleanup capability (administrators receive it on plugin activation). Since the plugin exposes and edits post meta of every post type, sites with custom roles can tighten this via the rspmeac_capability filter. Overwrite and search and replace also need the unfiltered_html capability, because the new values can reach the front end unescaped: on a multisite network only super admins can run them.', 'post-meta-eac-rotistudio' ),

	// Help: WP-CLI.
	'cliTitle'                        => __( 'WP-CLI commands', 'post-meta-eac-rotistudio' ),
	'cliIntro'                        => __( 'The same operations are available from the command line with WP-CLI. The commands use the same engine and locks as this screen, so a command and the browser never change one meta key at the same time.', 'post-meta-eac-rotistudio' ),
	'cliAccess'                       => __( 'The commands do not check a WordPress user or capability: anyone with shell access to the server can run them.', 'post-meta-eac-rotistudio' ),
	'cliStatus'                       => __( 'Shows whether the index exists and how many meta keys it has.', 'post-meta-eac-rotistudio' ),
	'cliRead'                         => __( 'Reads the index, like the Read data button. Needed once before list.', 'post-meta-eac-rotistudio' ),
	'cliReset'                        => __( 'Clears the index, like the Clear index and require re-read button on the Settings tab. No post meta is deleted; list needs a new read afterwards.', 'post-meta-eac-rotistudio' ),
	'cliList'                         => __( 'Lists meta keys with counts, sizes and sources. Options: --search, --search-in, --source, --post-type, --orderby, --order, --per-page, --page, --fields, --format.', 'post-meta-eac-rotistudio' ),
	'cliDelete'                       => __( 'Deletes one or more meta keys; with --value-only it clears only the values.', 'post-meta-eac-rotistudio' ),
	'cliOverwrite'                    => __( 'Overwrites the value of a meta key on every post that has it.', 'post-meta-eac-rotistudio' ),
	'cliReplace'                      => __( 'Searches and replaces text in the values (serialized data included); with --keys it also renames array keys.', 'post-meta-eac-rotistudio' ),
	'cliRefresh'                      => __( 'Reads the given meta keys again and updates them in the index.', 'post-meta-eac-rotistudio' ),
	'cliUnlock'                       => __( 'Stops the operation that holds a meta key, whoever started it (it stops at its next batch).', 'post-meta-eac-rotistudio' ),
	'cliSettingsList'                 => __( 'Lists the settings with their values and allowed values.', 'post-meta-eac-rotistudio' ),
	'cliSettingsGet'                  => __( 'Prints the value of one setting: process_speed, items_per_page, fluid_width or keep_data.', 'post-meta-eac-rotistudio' ),
	'cliSettingsSet'                  => __( 'Changes one setting. A value that is not allowed stops the command and nothing is saved.', 'post-meta-eac-rotistudio' ),
	'cliSafety'                       => __( 'delete, overwrite and replace ask for confirmation (skip it with --yes) and cannot be undone. Run them with --dry-run first: it shows how many rows would change, with examples, and writes nothing. --batch-size sets the posts per batch (1 to 5000; default: the Process speed setting).', 'post-meta-eac-rotistudio' ),
	'cliExamples'                     => __( 'Examples', 'post-meta-eac-rotistudio' ),
	'cliMore'                         => __( 'Run wp help postmeta-eac followed by a command name to see all its options. On a multisite network, choose the site with --url.', 'post-meta-eac-rotistudio' ),
	// Post meta table: frame and empty state.
	'tableTitle'                      => __( 'Post meta table', 'post-meta-eac-rotistudio' ),
	'backupNotice'                    => __( 'Always make a backup before modifying or deleting data!', 'post-meta-eac-rotistudio' ),
	'backupDismissLabel'              => __( 'Close the backup reminder', 'post-meta-eac-rotistudio' ),
	'backupModalTitle'                => __( 'Make a backup first', 'post-meta-eac-rotistudio' ),
	'backupModalText'                 => __( 'Changes made with this plugin cannot be undone. Before every delete, overwrite or search and replace, make a full database backup, so you can restore the data if something goes wrong.', 'post-meta-eac-rotistudio' ),
	'backupAcknowledge'               => __( 'I will make a backup', 'post-meta-eac-rotistudio' ),
	'dialogCloseLabel'                => __( 'Close', 'post-meta-eac-rotistudio' ),
	'emptyNotLoaded'                  => __( 'Post meta data is not loaded yet. On large sites (for example WooCommerce catalogs with many products) reading the index can take several minutes; the table and tools appear after the scan finishes.', 'post-meta-eac-rotistudio' ),
	'buttonReadData'                  => __( 'Read data', 'post-meta-eac-rotistudio' ),
	'buttonRefreshAll'                => __( 'Refresh all data', 'post-meta-eac-rotistudio' ),
	'readingData'                     => __( 'Reading data… Please wait, this may take several minutes on large sites.', 'post-meta-eac-rotistudio' ),
	'rebuildRunning'                  => __( 'Reading the data is already running, or a previous reading was interrupted. Reload the page in a few minutes, or try again in 15 minutes.', 'post-meta-eac-rotistudio' ),
	'operationRunning'                => __( 'Wait until the running operation finishes.', 'post-meta-eac-rotistudio' ),

	// Post meta table: tools, search and columns.
	'labelBulkActions'                => __( 'Bulk actions', 'post-meta-eac-rotistudio' ),
	'bulkActions'                     => __( 'Bulk actions', 'post-meta-eac-rotistudio' ),
	'bulkRefresh'                     => __( 'Refresh data', 'post-meta-eac-rotistudio' ),
	'bulkDelete'                      => __( 'Delete (key + value)', 'post-meta-eac-rotistudio' ),
	'bulkDeleteValue'                 => __( 'Delete (value only)', 'post-meta-eac-rotistudio' ),
	'buttonApply'                     => __( 'Apply', 'post-meta-eac-rotistudio' ),
	'selectAction'                    => __( 'Choose a bulk action first.', 'post-meta-eac-rotistudio' ),
	'searchPanel'                     => __( 'Search', 'post-meta-eac-rotistudio' ),
	'labelSearchIn'                   => __( 'What do you want to search in?', 'post-meta-eac-rotistudio' ),
	'searchInAll'                     => __( 'All', 'post-meta-eac-rotistudio' ),
	'searchInMetaKey'                 => __( 'Meta key', 'post-meta-eac-rotistudio' ),
	'searchInPostType'                => __( 'Post type', 'post-meta-eac-rotistudio' ),
	'searchInFieldContent'            => __( 'Field content', 'post-meta-eac-rotistudio' ),
	'labelSearchKey'                  => __( 'Meta key', 'post-meta-eac-rotistudio' ),
	'helpSearchKey'                   => __( 'Start typing and pick a key from the list; leave empty to search all keys.', 'post-meta-eac-rotistudio' ),
	'labelSearchSource'               => __( 'Source', 'post-meta-eac-rotistudio' ),
	'labelSearchTerm'                 => __( 'Search term', 'post-meta-eac-rotistudio' ),
	'buttonSearch'                    => __( 'Search', 'post-meta-eac-rotistudio' ),
	'optionAll'                       => __( 'All', 'post-meta-eac-rotistudio' ),
	'optionNoValue'                   => __( 'No value', 'post-meta-eac-rotistudio' ),
	'columnMetaKey'                   => __( 'Meta key', 'post-meta-eac-rotistudio' ),
	'columnSource'                    => __( 'Source', 'post-meta-eac-rotistudio' ),
	'columnPostType'                  => __( 'Post type', 'post-meta-eac-rotistudio' ),
	'columnCount'                     => __( 'Count', 'post-meta-eac-rotistudio' ),
	'columnSize'                      => __( 'Size', 'post-meta-eac-rotistudio' ),
	'columnActions'                   => __( 'Actions', 'post-meta-eac-rotistudio' ),
	'columnSample'                    => __( 'Field content', 'post-meta-eac-rotistudio' ),
	/* translators: %s: column name. */
	'filterColumn'                    => __( 'Filter %s', 'post-meta-eac-rotistudio' ),
	/* translators: %s: column name. */
	'filterColumnActive'              => __( 'Filter %s (active)', 'post-meta-eac-rotistudio' ),
	'labelKeyContains'                => __( 'Meta key contains', 'post-meta-eac-rotistudio' ),
	'labelPostTypeContains'           => __( 'Post type contains', 'post-meta-eac-rotistudio' ),
	'helpFilterMinLength'             => __( 'Type at least 2 characters.', 'post-meta-eac-rotistudio' ),
	'selectAllLabel'                  => __( 'Select all meta keys on this page', 'post-meta-eac-rotistudio' ),
	/* translators: %s: meta key. */
	'selectRowLabel'                  => __( 'Select %s', 'post-meta-eac-rotistudio' ),
	'tableNoMatch'                    => __( 'No meta key matches the search and filters. Change or reset them.', 'post-meta-eac-rotistudio' ),
	'tableLoading'                    => __( 'Loading…', 'post-meta-eac-rotistudio' ),
	'paginationLabel'                 => __( 'Pages of the post meta table', 'post-meta-eac-rotistudio' ),
	'paginationPrevious'              => __( 'Previous', 'post-meta-eac-rotistudio' ),
	'paginationNext'                  => __( 'Next', 'post-meta-eac-rotistudio' ),
	/* translators: %s: page number. */
	'pageNumber'                      => __( 'Page %s', 'post-meta-eac-rotistudio' ),
	'jumpLabel'                       => __( 'Go to page', 'post-meta-eac-rotistudio' ),
	'jumpButton'                      => __( 'Go', 'post-meta-eac-rotistudio' ),
	/* translators: %s: number of meta keys (one). */
	'itemsOne'                        => __( '%s item', 'post-meta-eac-rotistudio' ),
	/* translators: %s: number of meta keys (more than one, or none). */
	'itemsMany'                       => __( '%s items', 'post-meta-eac-rotistudio' ),
	/* translators: %s: number of selected meta keys. */
	'selectedCount'                   => __( 'Selected: %s', 'post-meta-eac-rotistudio' ),

	// Post meta table: row actions and inline edit.
	/* translators: %s: action name, for example Overwrite. */
	'actionNeedsUnfilteredHtml'       => __( '%s - needs the unfiltered_html capability (on multisite: super admins only)', 'post-meta-eac-rotistudio' ),
	'warningReplaceContainsSearch'    => __( 'The replacement contains the search text: running this replace again would change the values again (for example example.com to www.www.example.com). Run it only once.', 'post-meta-eac-rotistudio' ),
	'releaseKey'                      => __( 'Stop the other operation', 'post-meta-eac-rotistudio' ),
	'keyReleased'                     => __( 'The other operation stops after its current batch. Start yours again.', 'post-meta-eac-rotistudio' ),
	'actionOverwrite'                 => __( 'Overwrite', 'post-meta-eac-rotistudio' ),
	'actionSearchReplace'             => __( 'Search and replace', 'post-meta-eac-rotistudio' ),
	'actionDelete'                    => __( 'Delete (key + value)', 'post-meta-eac-rotistudio' ),
	'actionDeleteValue'               => __( 'Delete (value only)', 'post-meta-eac-rotistudio' ),
	'actionRefresh'                   => __( 'Refresh data', 'post-meta-eac-rotistudio' ),
	/* translators: %s: meta key. */
	'labelNewValue'                   => __( 'New value of %s', 'post-meta-eac-rotistudio' ),
	'helpNewValue'                    => __( 'Continue shows a preview first: every value of this meta key in every post is replaced with this text (trashed and auto-draft posts are left out). Nothing changes until you confirm it.', 'post-meta-eac-rotistudio' ),
	'labelSearchFor'                  => __( 'Search for', 'post-meta-eac-rotistudio' ),
	'labelReplaceWith'                => __( 'Replace with', 'post-meta-eac-rotistudio' ),
	'labelReplaceKeys'                => __( 'Also replace in names (array keys)', 'post-meta-eac-rotistudio' ),
	'helpReplaceKeys'                 => __( 'Renames array keys in serialized data too, for example pa_color to pa_color2.', 'post-meta-eac-rotistudio' ),
	'errorSearchEmpty'                => __( 'Enter the text to search for.', 'post-meta-eac-rotistudio' ),
	'buttonContinue'                  => __( 'Continue', 'post-meta-eac-rotistudio' ),

	// Post meta table: confirmation and preview.
	'confirmDelete'                   => __( 'Are you sure you want to delete this meta key and all its values for all posts? Trashed and auto-draft posts are not affected.', 'post-meta-eac-rotistudio' ),
	'confirmDeleteValue'              => __( 'Are you sure you want to clear the values of this meta key for all posts? The key itself will remain. Trashed and auto-draft posts are not affected.', 'post-meta-eac-rotistudio' ),
	'confirmOverwrite'                => __( 'Are you sure you want to overwrite and replace the full post meta field content? Trashed and auto-draft posts are not affected.', 'post-meta-eac-rotistudio' ),
	'confirmSearchReplaceValue'       => __( 'Are you sure you want to perform search and replace on all values (values only) for this meta key? Trashed and auto-draft posts are not affected.', 'post-meta-eac-rotistudio' ),
	'confirmSearchReplaceValueAndKey' => __( 'Are you sure you want to perform search and replace on all values and keys (name and value) for this meta key? Trashed and auto-draft posts are not affected.', 'post-meta-eac-rotistudio' ),
	/* translators: %s: number of selected meta keys. */
	'confirmBulk'                     => __( 'Are you sure you want to perform this action on %s selected meta keys?', 'post-meta-eac-rotistudio' ),
	/* translators: %s: meta key. */
	'dialogTitleKey'                  => __( 'Meta key: %s', 'post-meta-eac-rotistudio' ),
	'dialogTitleBulk'                 => __( 'Bulk action', 'post-meta-eac-rotistudio' ),
	'previewChecking'                 => __( 'Checking what would change…', 'post-meta-eac-rotistudio' ),
	/* translators: %s: number of posts. */
	'previewPosts'                    => __( 'Posts with this meta key: %s', 'post-meta-eac-rotistudio' ),
	/* translators: 1: number of rows that would change, 2: number of posts checked so far. */
	'previewFirstBatch'               => __( 'In the first %2$s posts: %1$s rows would change.', 'post-meta-eac-rotistudio' ),
	/* translators: %s: number of rows. */
	'previewAllChanged'               => __( 'Rows that would change: %s', 'post-meta-eac-rotistudio' ),
	/* translators: %s: number of rows. */
	'previewSkipped'                  => __( 'Rows that would be left untouched (objects, unreadable data, key conflicts): %s', 'post-meta-eac-rotistudio' ),
	'previewExamples'                 => __( 'Examples (before and after)', 'post-meta-eac-rotistudio' ),
	/* translators: %s: post ID. */
	'previewPost'                     => __( 'Post %s', 'post-meta-eac-rotistudio' ),
	'previewDeleted'                  => __( '(deleted)', 'post-meta-eac-rotistudio' ),
	'previewEmpty'                    => __( '(empty)', 'post-meta-eac-rotistudio' ),
	'previewCheckAll'                 => __( 'Check all rows', 'post-meta-eac-rotistudio' ),
	'previewChecked'                  => __( 'All rows checked.', 'post-meta-eac-rotistudio' ),
	'previewNothing'                  => __( 'Nothing would change.', 'post-meta-eac-rotistudio' ),
	/* translators: %s: number of further meta keys. */
	'moreKeys'                        => __( 'And %s more.', 'post-meta-eac-rotistudio' ),
	/* translators: 1: number of selected meta keys, 2: number of items, for example "Selected: 3 · 49 items". */
	'selectedAndTotal'                => __( 'Selected: %1$s · %2$s', 'post-meta-eac-rotistudio' ),
	/* translators: 1: action name, 2: meta key. */
	'operationStarted'                => __( 'Started: %1$s, %2$s', 'post-meta-eac-rotistudio' ),
	/* translators: %s: number of posts. */
	'bulkPosts'                       => __( 'Posts affected: %s', 'post-meta-eac-rotistudio' ),

	// Post meta table: running operations.
	'stopAfterBatch'                  => __( 'Stop after this batch', 'post-meta-eac-rotistudio' ),
	'stopping'                        => __( 'Stopping…', 'post-meta-eac-rotistudio' ),
	/* translators: 1: percentage, 2: completed items, 3: total items. */
	'progressValue'                   => __( '%1$s%% (%2$s / %3$s)', 'post-meta-eac-rotistudio' ),
	/* translators: 1: action name, 2: meta key. */
	'progressLabel'                   => __( '%1$s: %2$s', 'post-meta-eac-rotistudio' ),
	'done'                            => __( 'Done!', 'post-meta-eac-rotistudio' ),
	/* translators: %s: number of skipped rows. */
	'doneSkipped'                     => __( 'Done! Skipped rows: %s (objects, unreadable serialized data and key conflicts are left untouched).', 'post-meta-eac-rotistudio' ),
	'stopped'                         => __( 'Stopped. The rows processed so far keep their changes.', 'post-meta-eac-rotistudio' ),
	'retrying'                        => __( 'Connection problem, retrying…', 'post-meta-eac-rotistudio' ),
	'busyWaiting'                     => __( 'This meta key is busy with another batch. Waiting…', 'post-meta-eac-rotistudio' ),
	'busyGiveUp'                      => __( 'Another batch is still running on this meta key. Please wait a few minutes, refresh the page and try again.', 'post-meta-eac-rotistudio' ),
	/* translators: %s: comma-separated list of post IDs. */
	'failedPosts'                     => __( 'Some items could not be updated (post IDs: %s). The operation has been stopped, no further batches will run.', 'post-meta-eac-rotistudio' ),
	'leaveWarning'                    => __( 'An operation is running. Leaving the page stops it after the current batch.', 'post-meta-eac-rotistudio' ),
	'rowsRefreshed'                   => __( 'Data refreshed.', 'post-meta-eac-rotistudio' ),
);
