/**
 * End-to-end tests for the global header.
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

test.describe( 'Global header on a phone', () => {
	let headerPage;

	test.use( { storageState: {}, viewport: { width: 390, height: 844 } } );

	test.beforeAll( async ( { requestUtils } ) => {
		headerPage = await requestUtils.createPage( {
			title: 'Global header',
			content: '<!-- wp:wporg/global-header /-->',
			status: 'publish',
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/pages/${ headerPage.id }`,
			params: { force: true },
		} );
	} );

	for ( const reducedMotion of [ 'reduce', 'no-preference' ] ) {
		for ( const { overlay, openLabel, closeLabel } of [
			{ overlay: 'navigation', openLabel: 'Open menu', closeLabel: 'Close menu' },
			{ overlay: 'search', openLabel: 'Open Search', closeLabel: 'Close Search' },
		] ) {
			test( `closes the ${ overlay } overlay when reduced motion is "${ reducedMotion }"`, async ( {
				page,
			} ) => {
				await page.emulateMedia( { reducedMotion } );
				await page.goto( headerPage.link );

				const container = page.locator( `nav.global-header__${ overlay }` );
				await container.getByRole( 'button', { name: openLabel } ).click();

				const closeButton = container.getByRole( 'button', { name: closeLabel } );
				await expect( closeButton ).toBeInViewport();
				await closeButton.click();
				await expect( closeButton ).toBeHidden();
			} );
		}
	}
} );
