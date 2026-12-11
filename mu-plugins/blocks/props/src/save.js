/**
 * WordPress dependencies
 */
import { RichText, useBlockProps } from '@wordpress/block-editor';

export default function save( { attributes } ) {
	const { content, align } = attributes;

	if ( ! content ) {
		return null;
	}

	const className = align ? `has-text-align-${ align }` : '';

	return (
		<p { ...useBlockProps.save( { className } ) }>
			<RichText.Content value={ content } />
		</p>
	);
}
