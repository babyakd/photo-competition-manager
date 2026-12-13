/**
 * Tests for the Voting Controls slideshow.
 */

const IMAGES = [
	{ id: 1, url: '/1.jpg', random_number: 4, score: 17, category: 'Colour', grade: 'Beginner', author: 'Lee Camera Club' },
	{ id: 2, url: '/2.jpg', random_number: 9, score: 0, category: 'Mono', grade: 'Advanced', author: 'Shandon Photo Club' },
];

const PAGE = `
	<input id="replay-slideshow-duration" value="3" />
	<input id="replay-critique-duration" value="0" />
	<button id="scores" class="photo-comp-show-scores" data-competition-id="7" data-duration-input="#replay-slideshow-duration"></button>
	<ul><li class="complete-category-item">
		<button id="replay" class="photo-competition-manager-start-slideshow" data-competition-id="7" data-category="colour" data-duration-input="#replay-slideshow-duration"></button>
		<button id="critique" class="photo-competition-manager-start-slideshow" data-competition-id="7" data-category="colour" data-duration-input="#replay-critique-duration"></button>
	</li></ul>
	<div id="photo-comp-slideshow-modal" style="display: none;">
		<img class="slideshow-current-image" />
		<div class="slideshow-image-info">
			<span class="image-number"></span>
			<div class="slideshow-score-info">
				<span class="slide-category"></span>
				<span class="slide-score"></span>
				<span class="slide-author"></span>
			</div>
		</div>
		<div class="slideshow-progress"><div class="progress-bar"></div></div>
	</div>`;

/** An image that loads as soon as it's given its address. */
class LoadedImage {
	set src( url ) {
		this.complete = true;
		this.onload();
	}
}

const settle = () => jest.advanceTimersByTimeAsync( 0 );
const seconds = ( count ) => jest.advanceTimersByTimeAsync( count * 1000 );
const shown = () => document.querySelector( '.slideshow-current-image' ).getAttribute( 'src' );
const text = ( selector ) => document.querySelector( selector ).textContent;
const press = ( key ) => window.jQuery( document ).trigger( window.jQuery.Event( 'keydown', { key } ) );
const pressEscape = () => press( 'Escape' );
const isPlaying = () => 'none' !== document.getElementById( 'photo-comp-slideshow-modal' ).style.display;

async function play( button, images = IMAGES ) {
	window.jQuery.ajax = ( request ) => request.success( { success: true, data: { images } } );
	document.getElementById( button ).click();
	await settle();
}

beforeEach( async () => {
	jest.resetModules();
	document.body.innerHTML = PAGE;
	window.Image = LoadedImage;
	window.photoCompetitionManagerSlideshow = { ajaxUrl: '/ajax', nonce: 'n' };
	window.alert = jest.fn();
	window.jQuery = require( 'jquery' );
	window.jQuery.fx.off = true;
	jest.useFakeTimers();
	require( '../../src/assets/js/admin-slideshow' );
	await settle();
} );

afterEach( () => {
	window.jQuery( document ).off();
	jest.useRealTimers();
} );

describe( 'the score slideshow', () => {
	it( 'shows each image with its total score, author, category and grade', async () => {
		await play( 'scores' );

		expect( shown() ).toBe( '/1.jpg' );
		expect( text( '.slide-score' ) ).toBe( '17' );
		expect( text( '.slide-author' ) ).toBe( 'Lee Camera Club' );
		expect( text( '.slide-category' ) ).toContain( 'Colour' );
		expect( text( '.slide-category' ) ).toContain( 'Beginner' );

		await seconds( 3 );

		expect( shown() ).toBe( '/2.jpg' );
		expect( text( '.slide-score' ) ).toBe( '0' );
		expect( text( '.slide-author' ) ).toBe( 'Shandon Photo Club' );
	} );

	it( 'names nobody when the slides have no author', async () => {
		await play( 'scores' );
		expect( text( '.slide-author' ) ).toBe( 'Lee Camera Club' );
		pressEscape();

		await play( 'scores', [ { ...IMAGES[ 1 ], author: undefined } ] );

		expect( text( '.slide-author' ) ).toBe( '' );
	} );

	it( 'starts again after the last image until Escape is pressed', async () => {
		await play( 'scores' );
		await seconds( 6 );

		expect( shown() ).toBe( '/1.jpg' );
		expect( isPlaying() ).toBe( true );

		pressEscape();
		await seconds( 3 );

		expect( isPlaying() ).toBe( false );
		expect( shown() ).toBe( '/1.jpg' );
	} );

	it( 'goes back from the first image to the last, for another look after it starts again', async () => {
		await play( 'scores' );

		press( 'ArrowLeft' );
		await settle();

		expect( shown() ).toBe( '/2.jpg' );
	} );

	it( 'stops when Escape only leaves full screen, as browsers keep that key press to themselves', async () => {
		await play( 'scores' );
		expect( isPlaying() ).toBe( true );

		document.dispatchEvent( new Event( 'fullscreenchange' ) );
		await settle();

		expect( isPlaying() ).toBe( false );
	} );

	it( 'says why the scores were refused', async () => {
		window.jQuery.ajax = ( request ) => request.success( { success: false, data: { message: 'Close voting first.' } } );
		document.getElementById( 'scores' ).click();

		expect( window.alert ).toHaveBeenCalledWith( 'Close voting first.' );
	} );
} );

describe( "a category's replay", () => {
	it( 'uses the slideshow duration, shows no score and ends after the last image', async () => {
		await play( 'scores' );
		pressEscape();

		await play( 'replay', IMAGES.map( ( { id, url, random_number } ) => ( { id, url, random_number } ) ) );

		expect( text( '.image-number' ) ).toBe( '#4' );
		expect( document.querySelector( '.slideshow-score-info' ).style.display ).toBe( 'none' );

		await seconds( 3 );
		expect( shown() ).toBe( '/2.jpg' );

		await seconds( 3 );
		expect( isPlaying() ).toBe( false );
	} );

	it( 'waits on each image when its critique duration is 0', async () => {
		await play( 'critique' );
		await seconds( 60 );

		expect( shown() ).toBe( '/1.jpg' );
	} );
} );
