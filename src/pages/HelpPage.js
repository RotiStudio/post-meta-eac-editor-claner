/**
 * Help tab: frequently asked questions.
 */

import { Card, FaqList } from '../../kit/js/components';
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
		<Card title={ t( 'helpTitle' ) }>
			<FaqList items={ items } />
		</Card>
	);
}
