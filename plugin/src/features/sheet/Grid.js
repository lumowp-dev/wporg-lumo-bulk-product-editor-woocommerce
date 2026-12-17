import { useState, useRef, useEffect, useCallback } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { useSchema, reason } from '../../store';
import { editable, applicable, display, parseInput, copyText, TYPE_BADGE } from './cells';
import { InlineInput, PopoverEditor } from './CellEditor';
import { num } from '../../utils/format';
import { clipboardText, clipboardRows } from '../../utils/sheet-transfer';

const INLINE_TYPES = [ 'text', 'price', 'number', 'int' ];
const CLEARABLE_TYPES = [ ...INLINE_TYPES, 'html' ];
const CHECK_W = 44;

/**
 * Virtualized spreadsheet grid.
 *
 * @param {Object} props Props.
 * @return {JSX.Element} Grid.
 */
export default function Grid( props ) {
	const { rows, columns, widths, frozen, dirty, errors, onChange, onToggle, expanded, density, sort, onSort, onResize, onLoadMore, more, loading, selectedIds, onSelectIds, onUndo } = props;
	const schema = useSchema();
	useEffect( () => {
		const needed = {};
		columns.filter( ( col ) => col.type === 'terms' && col.taxonomy ).forEach( ( col ) => {
			needed[ col.taxonomy ] = [ ...( needed[ col.taxonomy ] || [] ), ...rows.flatMap( ( row ) => {
				const value = dirty[ row.id ] && col.key in dirty[ row.id ] ? dirty[ row.id ][ col.key ] : row.values?.[ col.key ];
				return ( Array.isArray( value ) ? value : [ value ] ).filter( ( id ) => typeof id === 'number' );
			} ) ];
		} );
		Object.entries( needed ).forEach( ( [ taxonomy, ids ] ) => schema.resolveTerms( taxonomy, ids ) );
	}, [ rows, dirty, columns.map( ( col ) => col.key ).join( ',' ), schema.resolveTerms ] );
	const rowH = density === 'compact' ? 36 : 44;
	const headH = 42;
	const box = useRef();
	const [ scrollTop, setScrollTop ] = useState( 0 );
	const [ viewH, setViewH ] = useState( 600 );
	const [ viewW, setViewW ] = useState( 0 );
	const [ active, setActive ] = useState( { r: 0, c: 0 } );
	const [ sel, setSel ] = useState( { r0: 0, c0: 0, r1: 0, c1: 0 } );
	const [ editing, setEditing ] = useState( null );
	const dragging = useRef( false );
	const focusGrid = useCallback( () => {
		// Native copy can follow a stale document selection instead of the focused grid.
		window.getSelection()?.removeAllRanges();
		box.current?.focus( { preventScroll: true } );
	}, [] );

	useEffect( () => {
		const el = box.current;
		if ( ! el ) {
			return undefined;
		}
		const measure = () => { setViewH( el.clientHeight ); setViewW( el.clientWidth ); };
		measure();
		const observer = typeof ResizeObserver !== 'undefined' ? new ResizeObserver( measure ) : null;
		observer?.observe( el );
		window.addEventListener( 'resize', measure );
		return () => { observer?.disconnect(); window.removeEventListener( 'resize', measure ); };
	}, [] );

	const value = useCallback( ( row, key ) => ( dirty[ row.id ] && key in dirty[ row.id ] ? dirty[ row.id ][ key ] : row.values?.[ key ] ), [ dirty ] );
	const width = ( col ) => widths[ col.key ] || col.width || 140;
	const offsets = [];
	let acc = CHECK_W;
	columns.forEach( ( c, i ) => {
		offsets[ i ] = acc;
		acc += width( c );
	} );
	const total = acc;
	let frozenCount = 0;
	let frozenWidth = CHECK_W;
	while ( frozenCount < Math.min( frozen, columns.length ) ) {
		const next = frozenWidth + width( columns[ frozenCount ] );
		if ( viewW && next > viewW - Math.min( 160, viewW / 2 ) ) break;
		frozenWidth = next;
		frozenCount++;
	}

	const first = Math.max( 0, Math.floor( scrollTop / rowH ) - 6 );
	const last = Math.min( rows.length, Math.ceil( ( scrollTop + viewH ) / rowH ) + 6 );

	const onScroll = ( e ) => {
		setScrollTop( e.currentTarget.scrollTop );
		if ( more && ! loading && e.currentTarget.scrollTop + e.currentTarget.clientHeight > rows.length * rowH - rowH * 10 ) {
			onLoadMore();
		}
	};

	const ensureVisible = ( r ) => {
		const el = box.current;
		if ( ! el ) {
			return;
		}
		const top = r * rowH;
		if ( top < el.scrollTop ) {
			el.scrollTop = top;
		} else if ( top + rowH + headH > el.scrollTop + el.clientHeight ) {
			el.scrollTop = top + rowH + headH - el.clientHeight;
		}
	};

	const move = ( dr, dc, extend ) => {
		const r = Math.max( 0, Math.min( rows.length - 1, active.r + dr ) );
		const c = Math.max( 0, Math.min( columns.length - 1, active.c + dc ) );
		setActive( { r, c } );
		setSel( extend ? { ...sel, r1: r, c1: c } : { r0: r, c0: c, r1: r, c1: c } );
		ensureVisible( r );
	};

	const range = () => ( {
		r0: Math.min( sel.r0, sel.r1 ),
		r1: Math.max( sel.r0, sel.r1 ),
		c0: Math.min( sel.c0, sel.c1 ),
		c1: Math.max( sel.c0, sel.c1 ),
	} );

	const inSel = ( r, c ) => {
		const g = range();
		return r >= g.r0 && r <= g.r1 && c >= g.c0 && c <= g.c1;
	};

	// Commit a value; when several rows are selected in this column, apply to all of them (bind editing).
	const commit = ( r, c, raw, typed = true ) => {
		const col = columns[ c ];
		const parsed = typed && INLINE_TYPES.includes( col.type ) ? parseInput( col, raw, schema ) : { ok: true, value: raw };
		if ( ! parsed.ok ) {
			onChange( [ { id: rows[ r ].id, key: col.key, value: raw, invalid: true } ] );
			return;
		}
		const g = range();
		const targets = g.r1 > g.r0 && c >= g.c0 && c <= g.c1 && r >= g.r0 && r <= g.r1 ? rows.slice( g.r0, g.r1 + 1 ) : [ rows[ r ] ];
		onChange( targets.filter( ( row ) => editable( col, row ) ).map( ( row ) => ( { id: row.id, key: col.key, value: parsed.value } ) ) );
	};

	const startEdit = ( r, c, initial ) => {
		const col = columns[ c ];
		const row = rows[ r ];
		if ( ! col || ! row || ! editable( col, row ) ) {
			return;
		}
		if ( col.type === 'bool' && initial === undefined ) {
			commit( r, c, ! value( row, col.key ), false );
			return;
		}
		const inline = INLINE_TYPES.includes( col.type );
		setEditing( { r, c, popover: ! inline, initial: initial !== undefined ? initial : String( value( row, col.key ) ?? '' ) } );
	};

	const nativeTextTarget = ( target ) => !! target.closest?.( 'input,textarea,select,button,[contenteditable]:not([contenteditable="false"])' );
	const clearSelection = () => {
		const g = range();
		const list = [];
		for ( let r = g.r0; r <= Math.min( g.r1, rows.length - 1 ); r++ ) {
			const row = rows[ r ];
			for ( let c = g.c0; c <= Math.min( g.c1, columns.length - 1 ); c++ ) {
				const col = columns[ c ];
				if ( ! editable( col, row ) ) {
					continue;
				}
				if ( col.type === 'terms' && col.source === 'attribute' ) {
					if ( value( row, col.key )?.length ) list.push( { id: row.id, key: col.key, value: [] } );
				} else if ( CLEARABLE_TYPES.includes( col.type ) ) {
					list.push( { id: row.id, key: col.key, value: '' } );
				}
			}
		}
		if ( list.length ) onChange( list );
	};

	const onKeyDown = ( e ) => {
		if ( editing || nativeTextTarget( e.target ) ) {
			return;
		}
		const ctrl = e.ctrlKey || e.metaKey;
		const rtl = document.documentElement.dir === 'rtl' || !! box.current?.closest( '[dir="rtl"]' );
		const map = { ArrowUp: [ -1, 0 ], ArrowDown: [ 1, 0 ], ArrowLeft: [ 0, rtl ? 1 : -1 ], ArrowRight: [ 0, rtl ? -1 : 1 ] };
		if ( map[ e.key ] ) {
			e.preventDefault();
			move( map[ e.key ][ 0 ], map[ e.key ][ 1 ], e.shiftKey );
		} else if ( e.key === 'Tab' ) {
			e.preventDefault();
			move( 0, e.shiftKey ? -1 : 1, false );
		} else if ( e.key === 'Enter' || e.key === 'F2' ) {
			e.preventDefault();
			startEdit( active.r, active.c );
		} else if ( e.key === ' ' && columns[ active.c ]?.type === 'bool' ) {
			e.preventDefault();
			startEdit( active.r, active.c );
		} else if ( e.key === 'Delete' || e.key === 'Backspace' ) {
			e.preventDefault();
			clearSelection();
		} else if ( ctrl && e.key.toLowerCase() === 'd' ) {
			e.preventDefault();
			const g = range();
			const list = [];
			for ( let c = g.c0; c <= g.c1; c++ ) {
				const col = columns[ c ];
				const top = value( rows[ g.r0 ], col.key );
				for ( let r = g.r0 + 1; r <= g.r1; r++ ) {
					if ( editable( col, rows[ r ] ) ) {
						list.push( { id: rows[ r ].id, key: col.key, value: top } );
					}
				}
			}
			onChange( list );
		} else if ( ctrl && e.key.toLowerCase() === 'z' ) {
			e.preventDefault();
			onUndo();
		} else if ( ! ctrl && e.key.length === 1 && INLINE_TYPES.includes( columns[ active.c ]?.type ) ) {
			e.preventDefault();
			startEdit( active.r, active.c, e.key );
		}
	};

	const writeClipboard = ( e, cut = false ) => {
		if ( editing || nativeTextTarget( e.target ) || ! e.clipboardData || ! rows.length || ! columns.length ) return;
		const g = range();
		const lines = [];
		for ( let r = Math.max( 0, g.r0 ); r <= Math.min( g.r1, rows.length - 1 ); r++ ) {
			const row = rows[ r ];
			const cells = [];
			for ( let c = Math.max( 0, g.c0 ); c <= Math.min( g.c1, columns.length - 1 ); c++ ) {
				const col = columns[ c ];
				const current = value( row, col.key );
				if ( cut && col.type === 'terms' && col.source === 'attribute' && editable( col, row ) && Array.isArray( current ) ) {
					const terms = schema.taxonomies?.[ col.taxonomy ] || [];
					// An unresolved ID cannot be pasted back as the original term.
					if ( current.some( ( id ) => typeof id === 'number' && ! terms.some( ( term ) => term.id === id ) ) ) return;
				}
				cells.push( copyText( col, row, current, schema ) );
			}
			if ( cells.length ) lines.push( cells );
		}
		if ( ! lines.length ) return;
		e.clipboardData.setData( 'text/plain', clipboardText( lines ) );
		e.preventDefault();
		if ( cut ) clearSelection();
	};
	const onCopy = ( e ) => writeClipboard( e );
	const onCut = ( e ) => writeClipboard( e, true );

	const onPaste = ( e ) => {
		if ( editing || nativeTextTarget( e.target ) ) {
			return;
		}
		const text = e.clipboardData?.getData( 'text/plain' );
		if ( text === undefined || ( text === '' && ! Array.from( e.clipboardData?.types || [] ).includes( 'text/plain' ) ) ) {
			return;
		}
		e.preventDefault();
		const lines = clipboardRows( text );
		const list = [];
		const g = range();
		const single = lines.length === 1 && lines[ 0 ].length === 1;
		const rowsTo = single ? g.r1 - g.r0 + 1 : lines.length;
		for ( let i = 0; i < rowsTo; i++ ) {
			const line = single ? lines[ 0 ] : lines[ i ];
			const row = rows[ g.r0 + i ];
			if ( ! row ) {
				break;
			}
			line.forEach( ( cell, j ) => {
				const col = columns[ g.c0 + j ];
				if ( col && editable( col, row ) ) {
					const p = parseInput( col, cell, schema );
					list.push( { id: row.id, key: col.key, value: p.value, invalid: ! p.ok } );
				}
			} );
		}
		onChange( list );
	};
	const clipboardHandlers = useRef();
	clipboardHandlers.current = { copy: onCopy, cut: onCut, paste: onPaste };
	useEffect( () => {
		const forward = ( event ) => {
			const grid = box.current;
			const pageTarget = event.target === document || event.target === document.body || event.target === document.documentElement;
			// Firefox can target the page body when a non-editable grid owns focus.
			if ( pageTarget && grid && document.activeElement === grid && ! event.defaultPrevented ) clipboardHandlers.current[ event.type ]( event );
		};
		document.addEventListener( 'copy', forward );
		document.addEventListener( 'cut', forward );
		document.addEventListener( 'paste', forward );
		return () => {
			document.removeEventListener( 'copy', forward );
			document.removeEventListener( 'cut', forward );
			document.removeEventListener( 'paste', forward );
		};
	}, [] );

	const allChecked = rows.length > 0 && rows.every( ( r ) => selectedIds.includes( r.id ) );
	const cellElement = ( r, c ) => box.current?.querySelector( `[aria-rowindex="${ r + 2 }"] [data-colindex="${ c }"]` );

	return (
		<div className="lbe-grid-box" ref={ box } onScroll={ onScroll } tabIndex={ 0 } role="grid" aria-rowcount={ rows.length + 1 } aria-colcount={ columns.length + 1 } onFocus={ ( e ) => { if ( e.target === e.currentTarget ) focusGrid(); } } onKeyDown={ onKeyDown } onCopy={ onCopy } onCut={ onCut } onPaste={ onPaste } onMouseUp={ () => ( dragging.current = false ) }>
			<div className="lbe-grid" style={ { width: total, height: headH + rows.length * rowH } }>
				<div className="lbe-grid-head" role="row" style={ { height: headH } }>
					<div className="lbe-gh lbe-gcheck lbe-frozen" style={ { width: CHECK_W, insetInlineStart: 0 } }>
						<input type="checkbox" checked={ allChecked } onChange={ () => onSelectIds( allChecked ? [] : rows.map( ( r ) => r.id ) ) } aria-label={ __( 'Select all rows', 'lumo-bulk-product-editor-woocommerce' ) } />
					</div>
					{ columns.map( ( col, c ) => (
						<div key={ col.key } role="columnheader" className={ `lbe-gh${ c < frozenCount ? ' lbe-frozen' : '' }${ c === frozenCount - 1 ? ' lbe-frozen-last' : '' }` } style={ { width: width( col ), insetInlineStart: c < frozenCount ? offsets[ c ] : undefined } } title={ col.help || col.label }>
							<button type="button" className="lbe-gh-btn" disabled={ ! col.sortable } onClick={ () => onSort( col.key ) }>
								{ col.label }
								{ sort.key === col.key && <span className={ `dashicons dashicons-arrow-${ sort.dir === 'desc' ? 'down' : 'up' }` } aria-hidden="true" /> }
								{ col.read_only && <span className="dashicons dashicons-lock lbe-gh-lock" aria-label={ __( 'Read-only', 'lumo-bulk-product-editor-woocommerce' ) } /> }
							</button>
							<span className="lbe-gh-resize" role="separator" aria-orientation="vertical" onMouseDown={ ( e ) => {
								e.preventDefault();
								const start = e.clientX;
								const w0 = width( col );
								const rtl = !! box.current?.closest( '[dir="rtl"]' );
								const mm = ( ev ) => onResize( col.key, Math.max( 60, w0 + ( rtl ? start - ev.clientX : ev.clientX - start ) ) );
								const mu = () => {
									window.removeEventListener( 'mousemove', mm );
									window.removeEventListener( 'mouseup', mu );
								};
								window.addEventListener( 'mousemove', mm );
								window.addEventListener( 'mouseup', mu );
							} } />
						</div>
					) ) }
				</div>
				{ rows.slice( first, last ).map( ( row, i ) => {
					const r = first + i;
					const isVar = row.type === 'variation';
					return (
						<div key={ row.id } role="row" aria-rowindex={ r + 2 } className={ `lbe-grow${ isVar ? ' is-variation' : '' }${ selectedIds.includes( row.id ) ? ' is-selected' : '' }` } style={ { top: headH + r * rowH, height: rowH } }>
							<div className="lbe-gc lbe-gcheck lbe-frozen" style={ { width: CHECK_W, insetInlineStart: 0 } }>
								<input type="checkbox" checked={ selectedIds.includes( row.id ) } onChange={ () => onSelectIds( selectedIds.includes( row.id ) ? selectedIds.filter( ( x ) => x !== row.id ) : [ ...selectedIds, row.id ] ) } aria-label={ sprintf( __( 'Select %s', 'lumo-bulk-product-editor-woocommerce' ), row.title ) } />
							</div>
							{ columns.map( ( col, c ) => {
								const v = value( row, col.key );
								const isDirty = dirty[ row.id ] && col.key in dirty[ row.id ];
								const err = errors[ row.id ]?.[ col.key ];
								const can = editable( col, row );
								const na = ! applicable( col, row );
								const cls = [ 'lbe-gc', c < frozenCount && 'lbe-frozen', c === frozenCount - 1 && 'lbe-frozen-last', active.r === r && active.c === c && 'is-active', inSel( r, c ) && 'is-sel', isDirty && 'is-dirty', err && 'is-error', ! can && 'is-ro', na && 'is-na', `lbe-t-${ col.type }` ].filter( Boolean ).join( ' ' );
								const isEditing = editing && editing.r === r && editing.c === c;
								return (
									<div key={ col.key } role="gridcell" data-colindex={ c } aria-readonly={ ! can } className={ cls } style={ { width: width( col ), insetInlineStart: c < frozenCount ? offsets[ c ] : undefined } } title={ err ? reason( schema, err ) : undefined }
										onMouseDown={ ( e ) => {
											if ( e.button !== 0 || isEditing ) {
												return;
											}
											if ( ! nativeTextTarget( e.target ) ) { e.preventDefault(); focusGrid(); }
											dragging.current = true;
											setActive( { r, c } );
											setSel( e.shiftKey ? { ...sel, r1: r, c1: c } : { r0: r, c0: c, r1: r, c1: c } );
										} }
										onMouseEnter={ () => dragging.current && setSel( ( s ) => ( { ...s, r1: r, c1: c } ) ) }
										onDoubleClick={ () => startEdit( r, c ) }
									>
										{ isEditing && ! editing.popover ? (
											<InlineInput col={ col } initial={ editing.initial } onCancel={ () => { setEditing( null ); focusGrid(); } } onCommit={ ( val, dir ) => {
												setEditing( null );
												if ( val !== String( v ?? '' ) ) {
													commit( r, c, val );
												}
												focusGrid();
												if ( dir ) {
													move( dir === 'down' ? 1 : dir === 'up' ? -1 : 0, dir === 'right' ? 1 : dir === 'left' ? -1 : 0, false );
												}
											} } />
										) : col.key === 'image' ? (
											row.thumb ? <img src={ row.thumb } alt="" className="lbe-thumb" loading="lazy" /> : <span className="lbe-thumb lbe-thumb--empty dashicons dashicons-format-image" aria-hidden="true" />
										) : col.key === 'name' ? (
											<span className="lbe-name-cell">
												{ row.type === 'variable' && (
													<button type="button" className="lbe-tree-toggle" aria-expanded={ !! expanded[ row.id ] } aria-label={ expanded[ row.id ] ? __( 'Hide variations', 'lumo-bulk-product-editor-woocommerce' ) : __( 'Show variations', 'lumo-bulk-product-editor-woocommerce' ) } onClick={ ( e ) => { e.stopPropagation(); onToggle( row ); } }>
														<span className={ `dashicons dashicons-arrow-${ expanded[ row.id ] ? 'down' : 'right' }-alt2` } />
													</button>
												) }
												{ display( col, row, v, schema )
													? <span className="lbe-name-text" title={ display( col, row, v, schema ) }>{ display( col, row, v, schema ) }</span>
													/* translators: %d: product ID. */
													: <span className="lbe-name-text lbe-muted">{ sprintf( __( '(no name) #%d', 'lumo-bulk-product-editor-woocommerce' ), row.id ) }</span> }
												{ row.type === 'variable' && <span className="lbe-count-pill">{ num( row.children ) }</span> }
											</span>
										) : col.key === 'type' ? (
											<span className={ `lbe-type-badge lbe-type-${ row.type }` }>{ TYPE_BADGE()[ row.type ] || row.type }</span>
										) : col.type === 'bool' ? (
											<span className={ `lbe-bool${ v ? ' is-on' : '' }` } aria-label={ v ? __( 'Yes', 'lumo-bulk-product-editor-woocommerce' ) : __( 'No', 'lumo-bulk-product-editor-woocommerce' ) } />
										) : (
											<span className="lbe-cell-text">{ na ? '' : display( col, row, v, schema ) }</span>
										) }
									</div>
								);
							} ) }
						</div>
					);
				} ) }
			</div>
			{ editing && editing.popover && rows[ editing.r ] && (
				<PopoverEditor
					key={ `${ editing.r }:${ editing.c }` }
					col={ columns[ editing.c ] }
					value={ value( rows[ editing.r ], columns[ editing.c ].key ) }
					getAnchor={ () => cellElement( editing.r, editing.c ) }
					onCancel={ () => { setEditing( null ); focusGrid(); } }
					onCommit={ ( val ) => { const e = editing; setEditing( null ); commit( e.r, e.c, val, false ); focusGrid(); } }
				/>
			) }
		</div>
	);
}
