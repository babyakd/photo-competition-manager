/**
 * Tests for picking images and awards on the Awards page.
 */

require( '../../src/assets/js/admin-awards' );

/**
 * Render a page with two images, Gold given and Silver empty, and record what it posts.
 *
 * @return {Object} Functions to click an award or image, and the posts: [ award, image ].
 */
function renderPage() {
	document.body.innerHTML = `
		<div class="photo-comp-awards"><form method="post">
			<button type="submit" name="award" value="gold" class="photo-comp-awards-slot" data-filled="1">Gold</button>
			<button type="submit" name="award" value="silver" class="photo-comp-awards-slot" data-filled="0">Silver</button>
			<input type="radio" name="entry_id" value="11" />
			<input type="radio" name="entry_id" value="22" />
		</form></div>`;
	document.dispatchEvent( new Event( 'DOMContentLoaded' ) );

	const posts = [];
	const form = document.querySelector( 'form' );
	// This jsdom doesn't say which button submitted the form.
	let submitter = null;
	form.addEventListener( 'click', ( e ) => {
		submitter = e.target.closest( 'button' ) || submitter;
	}, true );
	form.addEventListener( 'submit', ( e ) => {
		// jsdom cannot navigate; record the submission and stop it here.
		e.preventDefault();
		const image = document.querySelector( 'input:checked' );
		posts.push( [ submitter.value, image ? image.value : null ] );
	} );

	return {
		award: ( value ) => document.querySelector( `button[value="${ value }"]` ).click(),
		image: ( value ) => document.querySelector( `input[value="${ value }"]` ).click(),
		posts,
	};
}

describe( 'giving awards', () => {
	it( 'gives an award to the image picked before it', () => {
		const page = renderPage();
		page.image( 22 );
		page.award( 'silver' );
		expect( page.posts ).toEqual( [ [ 'silver', '22' ] ] );
	} );

	it( 'gives an empty award picked first to the next image picked', () => {
		const page = renderPage();
		page.award( 'silver' );
		expect( page.posts ).toEqual( [] );

		page.image( 11 );
		expect( page.posts ).toEqual( [ [ 'silver', '11' ] ] );
	} );

	it( 'empties a filled award when no image is picked', () => {
		const page = renderPage();
		page.award( 'gold' );
		expect( page.posts ).toEqual( [ [ 'gold', null ] ] );
	} );

	it( 'drops a pick clicked a second time', () => {
		const page = renderPage();
		page.image( 11 );
		page.image( 11 );
		page.award( 'gold' );
		expect( page.posts ).toEqual( [ [ 'gold', null ] ] );

		page.award( 'silver' );
		page.award( 'silver' );
		page.image( 11 );
		expect( page.posts ).toHaveLength( 1 );
	} );
} );
