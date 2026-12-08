// Keep the quick category control on the existing filter model. Complex saved
// expressions stay in the advanced editor without being flattened or rewritten.
export function categoryState( filter = {} ) {
	const rules = filter.rules || [];
	const categories = rules.filter( ( rule ) => rule.field === 'categories' );
	const hasNestedCategory = ( items ) => items.some( ( rule ) => rule.field === 'categories' || ( rule.group && hasNestedCategory( rule.group.rules || [] ) ) );
	const supported = ( ! rules.length || ( filter.match || 'all' ) === 'all' ) && ! rules.some( ( rule ) => rule.group && hasNestedCategory( rule.group.rules || [] ) ) && categories.length <= 1 && categories.every( ( rule ) => rule.op === 'in' );
	const index = supported ? rules.findIndex( ( rule ) => rule.field === 'categories' ) : -1;
	return { supported, index, rule: index < 0 ? null : rules[ index ], advanced: rules.filter( ( rule, i ) => i !== index ).length > 0 };
}

export function setCategories( filter, value, children = true ) {
	const state = categoryState( filter );
	if ( ! state.supported ) {
		return filter;
	}
	const rules = [ ...( filter.rules || [] ) ];
	if ( ! value.length ) {
		if ( state.index >= 0 ) rules.splice( state.index, 1 );
	} else {
		const rule = { ...state.rule, field: 'categories', op: 'in', value, children };
		if ( state.index < 0 ) rules.unshift( rule );
		else rules[ state.index ] = rule;
	}
	return { ...filter, match: 'all', rules };
}
