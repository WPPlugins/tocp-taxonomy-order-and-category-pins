/* @jsxRuntime classic */
/* @jsx createElement */
/**
 * Order screen: reorder one parent's children at a time.
 *
 * Every move works with the mouse (drag) and the keyboard (Up / Down / Top / Bottom
 * buttons), is announced to screen readers, and saves straight away.
 *
 * Rows are memoized and their handlers are stable, so a move re-renders only the
 * rows that changed; a level can hold thousands of terms.
 */
import {
	createElement,
	createRoot,
	memo,
	useCallback,
	useEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import { __, _n, sprintf } from '@wordpress/i18n';
import { speak } from '@wordpress/a11y';
import { Button, Notice, Spinner } from '@wordpress/components';
import './order.css';

const PATH = '/tocp-taxonomy-order-and-category-pins/v1/terms';

const moveItem = ( list, from, to ) => {
	const next = [ ...list ];
	const [ moved ] = next.splice( from, 1 );
	next.splice( to, 0, moved );
	return next;
};

const announce = ( term, index, total ) =>
	speak(
		sprintf(
			/* translators: 1: item name, 2: new position, 3: number of items. */
			__(
				'%1$s moved to position %2$d of %3$d.',
				'tocp-taxonomy-order-and-category-pins'
			),
			term.name,
			index + 1,
			total
		)
	);

// Buttons to try focusing after a move, in order, when the one pressed is now disabled.
const FOCUS_FALLBACK = [ 'up', 'down', 'top', 'bottom' ];

const MoveButton = ( { action, label, text, disabled, onClick } ) => (
	<Button
		variant="secondary"
		size="compact"
		data-action={ action }
		disabled={ disabled }
		onClick={ onClick }
		aria-label={ label }
	>
		{ text }
	</Button>
);

const Row = memo( function OrderRow( {
	term,
	isFirst,
	isLast,
	isDragging,
	actions,
} ) {
	return (
		<li
			data-id={ term.id }
			className={
				'tocp-order__item' + ( isDragging ? ' is-dragging' : '' )
			}
			draggable
			onDragStart={ ( e ) => actions.dragStart( e, term.id ) }
			onDragOver={ ( e ) => actions.dragOver( e, term.id ) }
			onDrop={ ( e ) => e.preventDefault() }
			onDragEnd={ actions.dragEnd }
		>
			<span className="tocp-order__handle" aria-hidden="true">
				⠿
			</span>
			<span className="tocp-order__name">{ term.name }</span>
			<span className="tocp-order__count">
				{ sprintf(
					/* translators: %d: number of posts. */
					_n(
						'%d post',
						'%d posts',
						term.count,
						'tocp-taxonomy-order-and-category-pins'
					),
					term.count
				) }
			</span>
			<span className="tocp-order__inside">
				{ term.hasChildren && (
					<Button
						variant="link"
						onClick={ () => actions.open( term.id ) }
						aria-label={ sprintf(
							/* translators: %s: term name. */
							__(
								'Order inside %s',
								'tocp-taxonomy-order-and-category-pins'
							),
							term.name
						) }
					>
						{ __(
							'Order inside',
							'tocp-taxonomy-order-and-category-pins'
						) }
					</Button>
				) }
			</span>
			<span className="tocp-order__actions">
				<MoveButton
					action="up"
					disabled={ isFirst }
					onClick={ () => actions.moveBy( term.id, -1, 'up' ) }
					label={ sprintf(
						/* translators: %s: item name. */
						__(
							'Move %s up',
							'tocp-taxonomy-order-and-category-pins'
						),
						term.name
					) }
					text={ __( 'Up', 'tocp-taxonomy-order-and-category-pins' ) }
				/>
				<MoveButton
					action="down"
					disabled={ isLast }
					onClick={ () => actions.moveBy( term.id, 1, 'down' ) }
					label={ sprintf(
						/* translators: %s: item name. */
						__(
							'Move %s down',
							'tocp-taxonomy-order-and-category-pins'
						),
						term.name
					) }
					text={ __(
						'Down',
						'tocp-taxonomy-order-and-category-pins'
					) }
				/>
				<MoveButton
					action="top"
					disabled={ isFirst }
					onClick={ () => actions.moveTo( term.id, 'top' ) }
					label={ sprintf(
						/* translators: %s: item name. */
						__(
							'Move %s to top',
							'tocp-taxonomy-order-and-category-pins'
						),
						term.name
					) }
					text={ __(
						'Top',
						'tocp-taxonomy-order-and-category-pins'
					) }
				/>
				<MoveButton
					action="bottom"
					disabled={ isLast }
					onClick={ () => actions.moveTo( term.id, 'bottom' ) }
					label={ sprintf(
						/* translators: %s: item name. */
						__(
							'Move %s to bottom',
							'tocp-taxonomy-order-and-category-pins'
						),
						term.name
					) }
					text={ __(
						'Bottom',
						'tocp-taxonomy-order-and-category-pins'
					) }
				/>
			</span>
		</li>
	);
} );

function OrderScreen( { taxonomy, hierarchical, labels } ) {
	const [ parent, setParent ] = useState( 0 );
	const [ items, setItems ] = useState( [] );
	const [ ancestors, setAncestors ] = useState( [] );
	const [ loading, setLoading ] = useState( true );
	const [ pending, setPending ] = useState( 0 );
	const [ saveState, setSaveState ] = useState( 'idle' ); // idle | saved | failed
	const [ error, setError ] = useState( '' );
	const [ dragId, setDragId ] = useState( null );

	const listRef = useRef();
	const headingRef = useRef();
	const noticeRef = useRef();
	const focusAfterRender = useRef( null ); // { id, action } of the button to refocus.
	const focusHeading = useRef( false );
	const focusNotice = useRef( false );
	const saveQueue = useRef( Promise.resolve() );
	const dragStartItems = useRef( null );

	// The stable handlers below read the latest state from here.
	const latest = useRef();
	latest.current = { items, parent, dragId };

	const load = useCallback(
		( parentId ) => {
			setLoading( true );
			return apiFetch( {
				path: addQueryArgs( PATH, { taxonomy, parent: parentId } ),
			} )
				.then( ( data ) => {
					setItems( data.items );
					setAncestors( data.ancestors );
					setParent( parentId );
				} )
				.catch( ( e ) => setError( e.message ) )
				.finally( () => setLoading( false ) );
		},
		[ taxonomy ]
	);

	useEffect( () => {
		load( 0 );
	}, [ load ] );

	// After a keyboard move, keep focus on the moved item. If the button pressed is now
	// disabled (top or bottom of the list), use the next one that isn't.
	useEffect( () => {
		const target = focusAfterRender.current;
		if ( ! target || ! listRef.current ) {
			return;
		}
		focusAfterRender.current = null;
		const row = listRef.current.querySelector(
			`[data-id="${ target.id }"]`
		);
		for ( const action of [ target.action, ...FOCUS_FALLBACK ] ) {
			const button = row?.querySelector(
				`[data-action="${ action }"]:not(:disabled)`
			);
			if ( button ) {
				button.focus();
				return;
			}
		}
	}, [ items ] );

	// After opening a different level, move focus to its heading; after a failed save
	// has reloaded the list, move focus to the error.
	useEffect( () => {
		if ( loading ) {
			return;
		}
		if ( focusNotice.current ) {
			focusNotice.current = false;
			noticeRef.current?.focus();
		} else if ( focusHeading.current ) {
			focusHeading.current = false;
			headingRef.current?.focus();
		}
	}, [ loading ] );

	const actions = useMemo( () => {
		const save = ( next ) => {
			const order = next.map( ( term ) => term.id );
			const parentId = latest.current.parent;
			setPending( ( n ) => n + 1 );
			setError( '' );
			// Saves run one after another, so the last move always wins.
			saveQueue.current = saveQueue.current
				.then( () =>
					apiFetch( {
						path: PATH + '/order',
						method: 'POST',
						data: { taxonomy, parent: parentId, order },
					} )
				)
				.then( () => setSaveState( 'saved' ) )
				.catch( ( e ) => {
					setSaveState( 'failed' );
					setError( e.message );
					speak( e.message, 'assertive' );
					focusNotice.current = true;
					return load( parentId );
				} )
				.finally( () => setPending( ( n ) => n - 1 ) );
		};

		const commit = ( next, id, to, action ) => {
			focusAfterRender.current = action ? { id, action } : null;
			setItems( next );
			announce( next[ to ], to, next.length );
			save( next );
		};

		return {
			moveBy( id, delta, action ) {
				const list = latest.current.items;
				const from = list.findIndex( ( t ) => t.id === id );
				const to = from + delta;
				if ( from === -1 || to < 0 || to >= list.length ) {
					return;
				}
				commit( moveItem( list, from, to ), id, to, action );
			},
			moveTo( id, where ) {
				const list = latest.current.items;
				const from = list.findIndex( ( t ) => t.id === id );
				const to = where === 'top' ? 0 : list.length - 1;
				if ( from === -1 || from === to ) {
					return;
				}
				commit( moveItem( list, from, to ), id, to, where );
			},
			open( parentId ) {
				focusHeading.current = true;
				setError( '' );
				load( parentId );
			},
			// Drag and drop: reorder live while dragging, save once on drop.
			dragStart( event, id ) {
				event.dataTransfer.effectAllowed = 'move';
				event.dataTransfer.setData( 'text/plain', String( id ) );
				dragStartItems.current = latest.current.items;
				setDragId( id );
			},
			dragOver( event, overId ) {
				event.preventDefault();
				const list = latest.current.items;
				const from = list.findIndex(
					( t ) => t.id === latest.current.dragId
				);
				const to = list.findIndex( ( t ) => t.id === overId );
				if ( from === -1 || to === -1 || from === to ) {
					return;
				}
				setItems( moveItem( list, from, to ) );
			},
			dragEnd( event ) {
				const { items: list, dragId: id } = latest.current;
				const start = dragStartItems.current || list;
				setDragId( null );
				// Esc, or a drop outside the list: put everything back, save nothing.
				if ( event?.dataTransfer?.dropEffect === 'none' ) {
					setItems( start );
					return;
				}
				const index = list.findIndex( ( t ) => t.id === id );
				const unchanged =
					start.map( ( t ) => t.id ).join() ===
					list.map( ( t ) => t.id ).join();
				if ( index === -1 || unchanged ) {
					return;
				}
				announce( list[ index ], index, list.length );
				save( list );
			},
		};
	}, [ taxonomy, load ] );

	const current = ancestors[ ancestors.length - 1 ];
	let heading = labels.name;
	if ( hierarchical ) {
		heading = current
			? sprintf(
					/* translators: %s: parent term name. */
					__( 'Inside %s', 'tocp-taxonomy-order-and-category-pins' ),
					current.name
				)
			: __( 'Top level', 'tocp-taxonomy-order-and-category-pins' );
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

	return (
		<div className="tocp-order">
			{ hierarchical && ancestors.length > 0 && (
				<nav
					className="tocp-order__crumbs"
					aria-label={ __(
						'Breadcrumb',
						'tocp-taxonomy-order-and-category-pins'
					) }
				>
					<ol>
						<li>
							<Button
								variant="link"
								onClick={ () => actions.open( 0 ) }
							>
								{ __(
									'Top level',
									'tocp-taxonomy-order-and-category-pins'
								) }
							</Button>
						</li>
						{ ancestors.map( ( term, i ) => (
							<li key={ term.id }>
								{ i === ancestors.length - 1 ? (
									<span aria-current="page">
										{ term.name }
									</span>
								) : (
									<Button
										variant="link"
										onClick={ () =>
											actions.open( term.id )
										}
									>
										{ term.name }
									</Button>
								) }
							</li>
						) ) }
					</ol>
				</nav>
			) }

			<h2 ref={ headingRef } tabIndex="-1">
				{ heading }
			</h2>
			<p className="description">
				{ __(
					'Drag a row, or use its buttons. Changes save automatically.',
					'tocp-taxonomy-order-and-category-pins'
				) }
			</p>

			{ error && (
				<div
					ref={ noticeRef }
					tabIndex="-1"
					className="tocp-order__notice"
				>
					<Notice status="error" onRemove={ () => setError( '' ) }>
						{ error }
					</Notice>
				</div>
			) }

			{ loading && (
				<div role="status" className="tocp-order__loading">
					<Spinner />
					<span className="screen-reader-text">
						{ __(
							'Loading…',
							'tocp-taxonomy-order-and-category-pins'
						) }
					</span>
				</div>
			) }
			{ ! loading && items.length === 0 && <p>{ labels.notFound }</p> }
			{ items.length > 0 && ( ! loading || pending > 0 || error ) && (
				<ol className="tocp-order__list" ref={ listRef }>
					{ items.map( ( term, i ) => (
						<Row
							key={ term.id }
							term={ term }
							isFirst={ i === 0 }
							isLast={ i === items.length - 1 }
							isDragging={ dragId === term.id }
							actions={ actions }
						/>
					) ) }
				</ol>
			) }

			{ status && <p className="tocp-order__status">{ status }</p> }
		</div>
	);
}

const root = document.getElementById( 'tocp-order-root' );
if ( root ) {
	createRoot( root ).render(
		<OrderScreen { ...JSON.parse( root.dataset.config ) } />
	);
}
