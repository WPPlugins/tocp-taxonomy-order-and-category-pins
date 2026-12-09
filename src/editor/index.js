/* @jsxRuntime classic */
/* @jsx createElement */
/**
 * Block editor additions:
 * - "Pin to top" panel in the post sidebar, saved with the post (REST field tocp_pinned_in).
 * - "Pinned posts first" toggle on the Query Loop block (query.tocpPins).
 */
import { createElement, Fragment } from '@wordpress/element';
import { registerPlugin } from '@wordpress/plugins';
import { useDispatch, useSelect } from '@wordpress/data';
import { addFilter } from '@wordpress/hooks';
import { createHigherOrderComponent } from '@wordpress/compose';
import { InspectorControls } from '@wordpress/block-editor';
import {
	CheckboxControl,
	PanelBody,
	Spinner,
	ToggleControl,
} from '@wordpress/components';
import { decodeEntities } from '@wordpress/html-entities';
import { __, sprintf } from '@wordpress/i18n';

// PluginDocumentSettingPanel moved from edit-post to editor in WordPress 6.6.
const DocumentPanel =
	window.wp?.editor?.PluginDocumentSettingPanel ||
	window.wp?.editPost?.PluginDocumentSettingPanel;

function PinPanel() {
	const { postType, categories, pinnedIn, terms } = useSelect( ( select ) => {
		const editor = select( 'core/editor' );
		const ids = editor.getEditedPostAttribute( 'categories' ) || [];
		return {
			postType: editor.getCurrentPostType(),
			categories: ids,
			pinnedIn: editor.getEditedPostAttribute( 'tocp_pinned_in' ),
			terms: ids.length
				? select( 'core' ).getEntityRecords( 'taxonomy', 'category', {
						include: ids,
						per_page: -1,
						context: 'view',
					} )
				: [],
		};
	}, [] );
	const { editPost } = useDispatch( 'core/editor' );

	if ( postType !== 'post' || ! Array.isArray( pinnedIn ) ) {
		return null;
	}

	const toggle = ( termId, on ) =>
		editPost( {
			tocp_pinned_in: on
				? [ ...pinnedIn, termId ]
				: pinnedIn.filter( ( id ) => id !== termId ),
		} );

	let body;
	if ( ! categories.length ) {
		body = (
			<p>
				{ __(
					'Add this post to a category to pin it there.',
					'tocp-taxonomy-order-and-category-pins'
				) }
			</p>
		);
	} else if ( ! terms ) {
		body = (
			<div role="status">
				<Spinner />
				<span className="screen-reader-text">
					{ __(
						'Loading…',
						'tocp-taxonomy-order-and-category-pins'
					) }
				</span>
			</div>
		);
	} else {
		body = (
			<fieldset>
				<legend className="screen-reader-text">
					{ __(
						'Pin to top',
						'tocp-taxonomy-order-and-category-pins'
					) }
				</legend>
				{ terms.map( ( term ) => (
					<CheckboxControl
						key={ term.id }
						__nextHasNoMarginBottom
						label={ sprintf(
							/* translators: %s: category name. */
							__(
								'Pin to top of %s',
								'tocp-taxonomy-order-and-category-pins'
							),
							decodeEntities( term.name )
						) }
						checked={ pinnedIn.includes( term.id ) }
						onChange={ ( on ) => toggle( term.id, on ) }
					/>
				) ) }
			</fieldset>
		);
	}

	return (
		<DocumentPanel
			name="tocp-pins"
			title={ __(
				'Pin to top',
				'tocp-taxonomy-order-and-category-pins'
			) }
		>
			{ body }
			<p className="components-base-control__help">
				{ __(
					'Pinned posts sit above newer posts on the category page. Takes effect when you save the post.',
					'tocp-taxonomy-order-and-category-pins'
				) }
			</p>
		</DocumentPanel>
	);
}

if ( DocumentPanel && window.tocpEditor?.canPin ) {
	registerPlugin( 'tocp-pins', { render: PinPanel } );
}

const withPinToggle = createHigherOrderComponent(
	( BlockEdit ) => ( props ) => {
		if ( props.name !== 'core/query' ) {
			return <BlockEdit { ...props } />;
		}
		const query = props.attributes.query || {};
		return (
			<Fragment>
				<BlockEdit { ...props } />
				{ ! query.inherit && (
					<InspectorControls>
						<PanelBody
							title={ __(
								'Pinned posts',
								'tocp-taxonomy-order-and-category-pins'
							) }
						>
							<ToggleControl
								__nextHasNoMarginBottom
								label={ __(
									'Pinned posts first',
									'tocp-taxonomy-order-and-category-pins'
								) }
								help={ __(
									'When this loop is filtered by a category, that category’s pinned posts lead it. With several categories, the first one’s pins are used. Pins show on the site, not in this preview.',
									'tocp-taxonomy-order-and-category-pins'
								) }
								checked={ !! query.tocpPins }
								onChange={ ( on ) =>
									props.setAttributes( {
										query: { ...query, tocpPins: on },
									} )
								}
							/>
						</PanelBody>
					</InspectorControls>
				) }
			</Fragment>
		);
	},
	'tocpWithPinToggle'
);

addFilter(
	'editor.BlockEdit',
	'tocp-taxonomy-order-and-category-pins/query-pins',
	withPinToggle
);
