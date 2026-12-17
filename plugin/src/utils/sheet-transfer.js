/** Serialize clipboard cells without losing embedded separators or newlines. */
export function clipboardCell( value, separators = '\t' ) {
	const text = String( value ?? '' );
	return /["\r\n]/.test( text ) || [ ...separators ].some( ( separator ) => text.includes( separator ) )
		? '"' + text.replace( /"/g, '""' ) + '"' : text;
}

/** Serialize a rectangular selection as tab-separated clipboard text. */
export function clipboardText( rows ) {
	return rows.map( ( row ) => {
		const line = row.map( ( cell ) => clipboardCell( cell ) ).join( '\t' );
		return line === '' && row.length === 1 ? '""' : line;
	} ).join( '\n' );
}

/** Parse spreadsheet text, retaining quoted multiline cells and empty columns. */
export function clipboardRows( input, separators = '\t' ) {
	const text = String( input ?? '' ).replace( /\r\n?/g, '\n' );
	const rows = [];
	let row = [];
	let cell = '';
	let quoted = false;
	let fieldStart = 0;
	let endedRow = false;
	for ( let i = 0; i < text.length; i++ ) {
		const character = text[ i ];
		endedRow = false;
		if ( quoted ) {
			if ( character === '"' && text[ i + 1 ] === '"' ) { cell += '"'; i++; }
			else if ( character === '"' && ( i + 1 === text.length || text[ i + 1 ] === '\n' || separators.includes( text[ i + 1 ] ) ) ) quoted = false;
			else if ( character === '"' ) { quoted = false; cell = text.slice( fieldStart, i + 1 ); }
			else cell += character;
		} else if ( character === '"' && i === fieldStart ) {
			quoted = true;
		} else if ( separators.includes( character ) || character === '\n' ) {
			row.push( cell );
			cell = '';
			fieldStart = i + 1;
			if ( character === '\n' ) { rows.push( row ); row = []; endedRow = true; }
		} else cell += character;
	}
	// An unfinished quotation is literal input; retain its original bytes in one cell.
	if ( quoted ) cell = text.slice( fieldStart );
	if ( ! endedRow || ! rows.length ) { row.push( cell ); rows.push( row ); }
	return rows;
}
