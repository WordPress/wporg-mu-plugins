/**
 * Playwright configuration for the end-to-end tests, extending the one bundled with @wordpress/scripts.
 */

// The tests site counts as production, where the user sessions plugin needs a table wp-env doesn't have.
process.env.WP_BASE_URL ??= 'http://localhost:8888';

const { defineConfig } = require( '@playwright/test' );
const baseConfig = require( '@wordpress/scripts/config/playwright.config.js' );

module.exports = defineConfig( {
	...baseConfig,
	testDir: './e2e',
	use: {
		...baseConfig.use,
		// Test with animations by default, as most visitors see them; tests opt into reduced motion.
		contextOptions: { ...baseConfig.use.contextOptions, reducedMotion: 'no-preference' },
	},
} );
