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
	'pluginName'            => __( 'Post Meta Editor and Cleaner', 'post-meta-eac-rotistudio' ),
	'menuLabel'             => __( 'Post Meta EAC pages', 'post-meta-eac-rotistudio' ),
	'footerLink'            => __( 'rotistudio.com', 'post-meta-eac-rotistudio' ),
	'requestFailed'         => __( 'The request failed. Reload the page and try again.', 'post-meta-eac-rotistudio' ),
	'buttonCancel'          => __( 'Cancel', 'post-meta-eac-rotistudio' ),

	// Settings.
	'settingsTitle'         => __( 'Settings', 'post-meta-eac-rotistudio' ),
	'sectionProcessing'     => __( 'Processing', 'post-meta-eac-rotistudio' ),
	'labelProcessSpeed'     => __( 'Process speed', 'post-meta-eac-rotistudio' ),
	'helpProcessSpeed'      => __( 'If you experience errors or timeouts, decrease this value and try again. Only set to high values if you know what you are doing.', 'post-meta-eac-rotistudio' ),
	/* translators: %s: number of posts. */
	'optionPostsPerBatch'   => __( '%s posts per batch', 'post-meta-eac-rotistudio' ),
	'labelItemsPerPage'     => __( 'Items per page', 'post-meta-eac-rotistudio' ),
	'helpItemsPerPage'      => __( 'Specify how many meta keys to display per page. Not recommended to set too high, only on powerful servers.', 'post-meta-eac-rotistudio' ),
	/* translators: 1: minimum, 2: maximum. */
	'errorItemsPerPage'     => __( 'Enter a whole number from %1$s to %2$s.', 'post-meta-eac-rotistudio' ),
	'sectionUninstall'      => __( 'Uninstall', 'post-meta-eac-rotistudio' ),
	'labelPluginData'       => __( 'Plugin data', 'post-meta-eac-rotistudio' ),
	'labelDeleteData'       => __( 'Delete plugin data when this plugin is removed from the Plugins list.', 'post-meta-eac-rotistudio' ),
	'noteDeleteData'        => __( 'This only applies when you delete the plugin (not when you deactivate it). Checked: removes plugin settings from the options table, the cached post meta overview index (transients), and leftover operation lock records. It does not delete post meta rows from the database (wp_postmeta).', 'post-meta-eac-rotistudio' ),
	'buttonSaveSettings'    => __( 'Save settings', 'post-meta-eac-rotistudio' ),
	'savingSettings'        => __( 'Saving…', 'post-meta-eac-rotistudio' ),
	'settingsSaved'         => __( 'Settings saved.', 'post-meta-eac-rotistudio' ),
	'sectionIndex'          => __( 'Post meta table index', 'post-meta-eac-rotistudio' ),
	'helpIndex'             => __( 'Clears the cached overview so the Post Meta table tab returns to the first-launch state. You will need to click Read data again before the table and tools appear. On large sites that scan can take several minutes.', 'post-meta-eac-rotistudio' ),
	'buttonClearIndex'      => __( 'Clear index and require re-read', 'post-meta-eac-rotistudio' ),
	'dialogClearIndexTitle' => __( 'Clear the post meta table index?', 'post-meta-eac-rotistudio' ),
	'dialogClearIndexText'  => __( 'The Post Meta table tab returns to the Read data screen. Reading the data again can take several minutes on large sites. No post meta is deleted.', 'post-meta-eac-rotistudio' ),
	'indexCleared'          => __( 'Index cleared. Read the data again on the Post Meta table tab.', 'post-meta-eac-rotistudio' ),

	// Help.
	'helpTitle'             => __( 'Frequently asked questions', 'post-meta-eac-rotistudio' ),
	'faqBackupQ'            => __( 'Do I need to create a backup before using this plugin?', 'post-meta-eac-rotistudio' ),
	'faqBackupA1'           => __( 'Yes - always create a full database backup before deleting any post meta data. Deletions are permanent and cannot be undone without a backup.', 'post-meta-eac-rotistudio' ),
	'faqBackupA2'           => __( 'You can create a backup using a backup plugin (e.g. UpdraftPlus, All-in-One WP Migration) or directly from phpMyAdmin by exporting your database.', 'post-meta-eac-rotistudio' ),
	'faqUndoQ'              => __( 'Can a deletion be undone?', 'post-meta-eac-rotistudio' ),
	'faqUndoA'              => __( 'No. Deletions are irreversible and can only be restored from a database backup.', 'post-meta-eac-rotistudio' ),
	'faqSlowQ'              => __( 'The operation is very slow or seems to be stuck - what should I do?', 'post-meta-eac-rotistudio' ),
	'faqSlowA1'             => __( 'The plugin processes posts in batches. If the operation is slow or appears to hang, reduce the batch size on the Settings tab.', 'post-meta-eac-rotistudio' ),
	'faqSlowA2'             => __( 'Lower the "Process speed" value (e.g. from 50 to 10–20). This reduces the number of posts processed per request, which lowers the load on your server.', 'post-meta-eac-rotistudio' ),
	'faqDeleteQ'            => __( 'What is the difference between "Delete (key + value)" and "Delete (value only)"?', 'post-meta-eac-rotistudio' ),
	'faqDeleteKeyTerm'      => __( 'Delete (key + value):', 'post-meta-eac-rotistudio' ),
	'faqDeleteKeyText'      => __( 'Permanently removes the meta key and all its values from every post. The key will no longer appear in the table.', 'post-meta-eac-rotistudio' ),
	'faqDeleteValueTerm'    => __( 'Delete (value only):', 'post-meta-eac-rotistudio' ),
	'faqDeleteValueText'    => __( 'Clears the stored value but keeps the meta key in the database. Each existing meta row is cleared individually, so posts storing multiple values under the same key keep their row count. The key remains visible in the table with a count of 0.', 'post-meta-eac-rotistudio' ),
	'faqCountQ'             => __( 'What does the "Count" column show?', 'post-meta-eac-rotistudio' ),
	'faqCountA'             => __( 'The Count column shows the number of posts that have a non-empty value stored for the given meta key. Posts that have the key but an empty value are not counted.', 'post-meta-eac-rotistudio' ),
	'faqScopeQ'             => __( 'Which posts are affected by the operations?', 'post-meta-eac-rotistudio' ),
	'faqScopeA'             => __( 'All post types are processed, including revisions. Trashed and auto-draft posts, and orphaned meta rows without an existing post, are excluded from both the table and the operations.', 'post-meta-eac-rotistudio' ),
	'faqEditQ'              => __( 'What are the Edit actions (Overwrite, Search and replace)?', 'post-meta-eac-rotistudio' ),
	'faqOverwriteTerm'      => __( 'Overwrite', 'post-meta-eac-rotistudio' ),
	'faqOverwriteText'      => __( 'Replaces the full post meta field content for all posts with the new value you enter. Use this when you want to set the same value everywhere.', 'post-meta-eac-rotistudio' ),
	'faqReplaceValueTerm'   => __( 'Search and replace (only value)', 'post-meta-eac-rotistudio' ),
	'faqReplaceValueText'   => __( 'Finds and replaces text only in the stored values. Array keys (names) in serialized data remain unchanged. Works on both plain text and serialized arrays.', 'post-meta-eac-rotistudio' ),
	'faqReplaceKeyTerm'     => __( 'Search and replace (name and value)', 'post-meta-eac-rotistudio' ),
	'faqReplaceKeyText'     => __( 'Finds and replaces text in both values and array keys within serialized data. Use this when you need to rename keys (e.g. pa_color to pa_color2) in addition to values.', 'post-meta-eac-rotistudio' ),
	'faqSkippedText'        => __( 'For safety, some rows are skipped and left untouched: values containing PHP objects, serialized data that cannot be read, and rows where a key rename would overwrite another existing key. The status message shows how many rows were skipped.', 'post-meta-eac-rotistudio' ),
	'faqAccessQ'            => __( 'Who can use the plugin?', 'post-meta-eac-rotistudio' ),
	'faqAccessA'            => __( 'By default, users with the manage_post_meta_cleanup capability (administrators receive it on plugin activation). Since the plugin exposes and edits post meta of every post type, sites with custom roles can tighten this via the rspmeac_capability filter.', 'post-meta-eac-rotistudio' ),
);
