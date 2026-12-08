const config = require( '@wordpress/scripts/config/webpack.config' );

// Preserve functional Unicode tables as escapes in distributable JavaScript.
for ( const entry of Array.isArray( config ) ? config : [ config ] ) {
	for ( const minimizer of entry.optimization?.minimizer || [] ) {
		if ( minimizer.constructor.name === 'TerserPlugin' ) {
			const options = minimizer.options.minimizer.options;
			options.format = { ...options.output, ...options.format, ascii_only: true };
			delete options.output;
		}
	}
}

module.exports = config;
