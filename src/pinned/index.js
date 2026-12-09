/* @jsxRuntime classic */
/* @jsx createElement */
/**
 * Pinned Posts screen: every category's pins, to reorder or unpin.
 * Same interaction rules as the Order screen: buttons work by keyboard,
 * every change is announced and saved straight away.
 *
 * Each save sends the pins this screen last saw for that category, so the server can
 * refuse it if someone else pinned or unpinned meanwhile, instead of undoing their change.
 */
import {
	createElement,
	createRoot,
	useEffect,
	useRef,
	useState,
} from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';
import { speak } from '@wordpress/a11y';
import { Button, Notice, Spinner } from '@wordpress/components';
import './pinned.css';

const PATH = '/tocp-taxonomy-order-and-category-pins/v1/pins';

function PinnedScreen() {
	const [ groups, setGroups ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ undo, setUndo ] = useState( null ); // { termId, term, post, index, message }
	const [ pending, setPending ] = useState( 0 );
	const [ saveState, setSaveState ] = useState( 'idle' ); // idle | saved | failed
	const rootRef = useRef();
	const focusAfterRender = useRef( null ); // CSS selector to focus.
	const saveQueue = useRef( Promise.resolve() );
	const serverPins = useRef( {} ); // termId => post IDs the server last confirmed.

	const load = () =>
		apiFetch( { path: PATH } )
			.then( ( data ) => {
				serverPins.current = Object.fromEntries(
					data.map( ( g ) => [
						g.term.id,
						g.posts.map( ( p ) => p.id ),
					] )
				);
				setGroups( data );
			} )
			.catch( ( e ) => setError( e.message ) );

	useEffect( () => {
		load();
	}, [] );

	useEffect( () => {
		const selector = focusAfterRender.current;
		if ( ! selector || ! rootRef.current ) {
			return;
		}
		focusAfterRender.current = null;
		rootRef.current.querySelector( selector )?.focus();
	}, [ groups, error, undo ] );

	const save = ( termId, posts ) => {
		const ids = posts.map( ( p ) => p.id );
		setPending( ( n ) => n + 1 );
		saveQueue.current = saveQueue.current
			.then( () =>
				apiFetch( {
					path: PATH,
					method: 'POST',
					data: {
						term: termId,
						posts: ids,
						expected: serverPins.current[ termId ] || [],
					},
				} )
			)
			.then( ( res ) => {
				serverPins.current[ termId ] = res.pins;
				setSaveState( 'saved' );
				setError( '' );
			} )
			.catch( ( e ) => {
				setSaveState( 'failed' );
				setUndo( null );
				setError( e.message );
				speak( e.message, 'assertive' );
				focusAfterRender.current = '.tocp-pinned__notice';
				return load();
			} )
			.finally( () => setPending( ( n ) => n - 1 ) );
	};

	const update = ( groupIndex, posts ) => {
		const termId = groups[ groupIndex ].term.id;
		const next = [ ...groups ];
		next[ groupIndex ] = { ...next[ groupIndex ], posts };
		setGroups( next.filter( ( g ) => g.posts.length ) );
		save( termId, posts );
	};

	const move = ( groupIndex, from, to, action ) => {
		const posts = [ ...groups[ groupIndex ].posts ];
		if ( to < 0 || to >= posts.length ) {
			return;
		}
		const [ moved ] = posts.splice( from, 1 );
		posts.splice( to, 0, moved );
		const other = action === 'up' ? 'down' : 'up';
		focusAfterRender.current = `[data-post="${ moved.id }"] [data-action="${ action }"]:not(:disabled), [data-post="${ moved.id }"] [data-action="${ other }"]:not(:disabled)`;
		setUndo( null );
		speak(
			sprintf(
				/* translators: 1: item name, 2: new position, 3: number of items. */
				__(
					'%1$s moved to position %2$d of %3$d.',
					'tocp-taxonomy-order-and-category-pins'
				),
				moved.title,
				to + 1,
				posts.length
			)
		);
		update( groupIndex, posts );
	};

	const unpin = ( groupIndex, index ) => {
		const group = groups[ groupIndex ];
		const post = group.posts[ index ];
		const posts = group.posts.filter( ( _, i ) => i !== index );
		const message = sprintf(
			/* translators: 1: post title, 2: category name. */
			__(
				'%1$s unpinned from %2$s.',
				'tocp-taxonomy-order-and-category-pins'
			),
			post.title,
			group.term.name
		);
		// Keep focus nearby: the next pin in this category, else the Undo button.
		const neighbour = posts[ index ] || posts[ index - 1 ];
		focusAfterRender.current = neighbour
			? `[data-post="${ neighbour.id }"] [data-action="unpin"]:not(:disabled)`
			: '.tocp-pinned__undo button';
		setUndo( {
			termId: group.term.id,
			term: group.term,
			post,
			index,
			message,
		} );
		speak( message );
		update( groupIndex, posts );
	};

	const undoUnpin = () => {
		const { termId, term, post, index } = undo;
		const groupIndex = groups.findIndex( ( g ) => g.term.id === termId );
		const posts =
			groupIndex === -1 ? [] : [ ...groups[ groupIndex ].posts ];
		posts.splice( Math.min( index, posts.length ), 0, post );
		setUndo( null );
		focusAfterRender.current = `[data-post="${ post.id }"] [data-action="unpin"]`;
		speak(
			sprintf(
				/* translators: 1: post title, 2: category name. */
				__(
					'%1$s pinned to %2$s again.',
					'tocp-taxonomy-order-and-category-pins'
				),
				post.title,
				term.name
			)
		);
		const next = [ ...groups ];
		if ( groupIndex === -1 ) {
			next.push( { term, posts } );
		} else {
			next[ groupIndex ] = { ...next[ groupIndex ], posts };
		}
		setGroups( next );
		save( termId, posts );
	};

	if ( ! groups && ! error ) {
		return (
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
	}

	let status = '';
	if ( pending > 0 ) {
		status = __( 'Saving…', 'tocp-taxonomy-order-and-category-pins' );
	} else if ( saveState === 'saved' ) {
		status = __(
			'All changes saved.',
			'tocp-taxonomy-order-and-category-pins'
		);
	} else if ( saveState === 'failed' ) {
		status = __(
			'Your last change was not saved.',
			'tocp-taxonomy-order-and-category-pins'
		);
	}

	const noteFor = ( post ) => {
		if ( ! post.status || post.status === 'publish' ) {
			return '';
		}
		return post.status === 'private'
			? __(
					'Private: only shown to people who can read it',
					'tocp-taxonomy-order-and-category-pins'
				)
			: __(
					'Not published, so not shown',
					'tocp-taxonomy-order-and-category-pins'
				);
	};

	return (
		<div className="tocp-pinned" ref={ rootRef }>
			{ error && (
				<div className="tocp-pinned__notice" tabIndex="-1">
					<Notice status="error" onRemove={ () => setError( '' ) }>
						{ error }
					</Notice>
				</div>
			) }
			{ undo && (
				<div className="tocp-pinned__undo">
					<Notice
						status="info"
						onRemove={ () => setUndo( null ) }
						actions={ [
							{
								label: __(
									'Undo',
									'tocp-taxonomy-order-and-category-pins'
								),
								onClick: undoUnpin,
							},
						] }
					>
						{ undo.message }
					</Notice>
				</div>
			) }
			{ groups && groups.length === 0 && (
				<p>
					{ __(
						'Nothing is pinned yet. Open a post and use “Pin to top” in its sidebar.',
						'tocp-taxonomy-order-and-category-pins'
					) }
				</p>
			) }
			{ groups &&
				groups.map( ( group, g ) => (
					<section
						key={ group.term.id }
						className="tocp-pinned__group"
					>
						<h2>{ group.term.name }</h2>
						<ol className="tocp-pinned__list">
							{ group.posts.map( ( post, i ) => (
								<li key={ post.id } data-post={ post.id }>
									<span className="tocp-pinned__name">
										{ post.link ? (
											<a href={ post.link }>
												{ post.title }
											</a>
										) : (
											post.title
										) }
										{ noteFor( post ) && (
											<span className="tocp-pinned__note">
												{ noteFor( post ) }
											</span>
										) }
									</span>
									<span className="tocp-pinned__actions">
										{ group.posts.length > 1 && (
											<Button
												variant="secondary"
												size="compact"
												data-action="up"
												disabled={ i === 0 }
												onClick={ () =>
													move( g, i, i - 1, 'up' )
												}
												aria-label={ sprintf(
													/* translators: %s: item name. */
													__(
														'Move %s up',
														'tocp-taxonomy-order-and-category-pins'
													),
													post.title
												) }
											>
												{ __(
													'Up',
													'tocp-taxonomy-order-and-category-pins'
												) }
											</Button>
										) }
										{ group.posts.length > 1 && (
											<Button
												variant="secondary"
												size="compact"
												data-action="down"
												disabled={
													i === group.posts.length - 1
												}
												onClick={ () =>
													move( g, i, i + 1, 'down' )
												}
												aria-label={ sprintf(
													/* translators: %s: item name. */
													__(
														'Move %s down',
														'tocp-taxonomy-order-and-category-pins'
													),
													post.title
												) }
											>
												{ __(
													'Down',
													'tocp-taxonomy-order-and-category-pins'
												) }
											</Button>
										) }
										<Button
											variant="tertiary"
											size="compact"
											isDestructive
											data-action="unpin"
											disabled={ ! post.canEdit }
											onClick={ () => unpin( g, i ) }
											aria-label={ sprintf(
												/* translators: 1: post title, 2: category name. */
												__(
													'Unpin %1$s from %2$s',
													'tocp-taxonomy-order-and-category-pins'
												),
												post.title,
												group.term.name
											) }
										>
											{ __(
												'Unpin',
												'tocp-taxonomy-order-and-category-pins'
											) }
										</Button>
									</span>
								</li>
							) ) }
						</ol>
					</section>
				) ) }
			{ status && <p className="tocp-pinned__status">{ status }</p> }
		</div>
	);
}

const root = document.getElementById( 'tocp-pinned-root' );
if ( root ) {
	createRoot( root ).render( <PinnedScreen /> );
}
