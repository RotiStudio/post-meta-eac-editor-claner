/**
 * Help tab: frequently asked questions, the WP-CLI commands and the support links.
 */

import { Button } from '@wordpress/components';
import { ButtonRow, FaqLayout } from '../../kit/js/components';
import { t } from '../strings';

/**
 * A term and its explanation, as in the answers that compare options.
 *
 * @param {Object} props
 * @param {string} props.term Term.
 * @param {string} props.text Explanation.
 * @return {Element} Paragraph.
 */
function Term( { term, text } ) {
	return (
		<p>
			<strong>{ term }</strong> { text }
		</p>
	);
}

/**
 * The WP-CLI commands and their purpose (the syntax is code, not translated).
 */
const CLI_COMMANDS = [
	[ 'wp postmeta-eac status', 'cliStatus' ],
	[ 'wp postmeta-eac read', 'cliRead' ],
	[ 'wp postmeta-eac reset [--yes]', 'cliReset' ],
	[ 'wp postmeta-eac list', 'cliList' ],
	[ 'wp postmeta-eac delete <meta-key>... [--value-only]', 'cliDelete' ],
	[ 'wp postmeta-eac overwrite <meta-key> --value=<value>', 'cliOverwrite' ],
	[
		'wp postmeta-eac replace <meta-key> --search=<text> --replace=<text> [--keys]',
		'cliReplace',
	],
	[ 'wp postmeta-eac refresh <meta-key>...', 'cliRefresh' ],
	[ 'wp postmeta-eac unlock <meta-key> [--yes]', 'cliUnlock' ],
	[ 'wp postmeta-eac settings list', 'cliSettingsList' ],
	[ 'wp postmeta-eac settings get <name>', 'cliSettingsGet' ],
	[ 'wp postmeta-eac settings set <name> <value>', 'cliSettingsSet' ],
];

/**
 * Example command lines.
 */
const CLI_EXAMPLES = [
	'wp postmeta-eac read',
	'wp postmeta-eac list --orderby=size --order=desc --per-page=10',
	'wp postmeta-eac delete _old_plugin_key --dry-run',
	'wp postmeta-eac delete _old_plugin_key --yes',
	'wp postmeta-eac replace _menu_item_url --search=http://old.test --replace=https://new.test --dry-run',
	'wp postmeta-eac settings set process_speed 100',
];

/**
 * A translated sentence with its command options (--name) and the help command shown as code, so they do not
 * break at the hyphens.
 *
 * @param {Object} props
 * @param {string} props.text Translated text.
 * @return {Element} Paragraph content.
 */
function CliText( { text } ) {
	return text
		.split( /(--[a-z][a-z-]*|wp help postmeta-eac)/ )
		.map( ( part, index ) =>
			index % 2 ? (
				<code key={ index } className="rspmeac-cli__flag">
					{ part }
				</code>
			) : (
				part
			)
		);
}

/**
 * Short WP-CLI guide under the questions.
 *
 * @return {Element} Section.
 */
function CliGuide() {
	return (
		<section className="rspmeac-cli" aria-labelledby="rspmeac-cli-title">
			<h3 id="rspmeac-cli-title" className="rspmeac-cli__title">
				{ t( 'cliTitle' ) }
			</h3>
			<p>{ t( 'cliIntro' ) }</p>
			<p>{ t( 'cliAccess' ) }</p>
			<dl className="rspmeac-cli__commands">
				{ CLI_COMMANDS.map( ( [ command, key ] ) => (
					<div key={ key }>
						<dt>
							<code>
								{ command.split( ' ' ).map( ( word, index ) => (
									<span
										key={ index }
										className="rspmeac-cli__word"
									>
										{ index ? ' ' : '' }
										{ word }
									</span>
								) ) }
							</code>
						</dt>
						<dd>
							<CliText text={ t( key ) } />
						</dd>
					</div>
				) ) }
			</dl>
			<p>
				<CliText text={ t( 'cliSafety' ) } />
			</p>
			<h4 className="rspmeac-cli__subtitle">{ t( 'cliExamples' ) }</h4>
			<pre className="rspmeac-cli__code">
				<code>{ CLI_EXAMPLES.join( '\n' ) }</code>
			</pre>
			<p>
				<CliText text={ t( 'cliMore' ) } />
			</p>
		</section>
	);
}

/**
 * The Help tab.
 *
 * @return {Element} Page.
 */
export default function HelpPage() {
	const items = [
		{
			question: t( 'faqBackupQ' ),
			answer: (
				<>
					<p>{ t( 'faqBackupA1' ) }</p>
					<p>{ t( 'faqBackupA2' ) }</p>
				</>
			),
		},
		{ question: t( 'faqUndoQ' ), answer: <p>{ t( 'faqUndoA' ) }</p> },
		{
			question: t( 'faqSlowQ' ),
			answer: (
				<>
					<p>{ t( 'faqSlowA1' ) }</p>
					<p>{ t( 'faqSlowA2' ) }</p>
				</>
			),
		},
		{
			question: t( 'faqDeleteQ' ),
			answer: (
				<>
					<Term
						term={ t( 'faqDeleteKeyTerm' ) }
						text={ t( 'faqDeleteKeyText' ) }
					/>
					<Term
						term={ t( 'faqDeleteValueTerm' ) }
						text={ t( 'faqDeleteValueText' ) }
					/>
				</>
			),
		},
		{ question: t( 'faqCountQ' ), answer: <p>{ t( 'faqCountA' ) }</p> },
		{ question: t( 'faqScopeQ' ), answer: <p>{ t( 'faqScopeA' ) }</p> },
		{
			question: t( 'faqEditQ' ),
			answer: (
				<>
					<Term
						term={ t( 'faqOverwriteTerm' ) }
						text={ t( 'faqOverwriteText' ) }
					/>
					<Term
						term={ t( 'faqReplaceValueTerm' ) }
						text={ t( 'faqReplaceValueText' ) }
					/>
					<Term
						term={ t( 'faqReplaceKeyTerm' ) }
						text={ t( 'faqReplaceKeyText' ) }
					/>
					<p>{ t( 'faqSkippedText' ) }</p>
				</>
			),
		},
		{ question: t( 'faqAccessQ' ), answer: <p>{ t( 'faqAccessA' ) }</p> },
	];

	return (
		<FaqLayout
			title={ t( 'helpTitle' ) }
			items={ items }
			footer={
				<>
					<CliGuide />
					{ /* The kit's SupportLinks with a fixed "More plugins" link instead of the
					plugin forum (to be replaced when RS Sitekit supports it). */ }
					<ButtonRow>
						<Button
							variant="primary"
							href="https://app.rotistudio.com/"
							target="_blank"
							__next40pxDefaultSize
						>
							{ t( 'supportOfficial' ) }
						</Button>
						<Button
							variant="tertiary"
							href="https://wordpress.org/plugins/search/rotistudio/"
							target="_blank"
							__next40pxDefaultSize
						>
							{ t( 'morePlugins' ) }
						</Button>
					</ButtonRow>
				</>
			}
		/>
	);
}
