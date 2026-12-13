/**
 * Awards page: pick an image then its award, or an empty award then the image.
 *
 * Images are radio buttons and awards are submit buttons, so picking the image
 * first is the form's own behaviour. This adds picking the award first, and
 * dropping a pick by clicking it again.
 *
 * On a keyboard, arrows move between images and Enter chooses one for the
 * award picked first.
 *
 * @package PhotoCompetitionManager
 */

document.addEventListener( 'DOMContentLoaded', function () {
	var form = document.querySelector( '.photo-comp-awards form' );
	if ( ! form ) {
		return;
	}

	var pickedImage = null;
	var pickedAward = null;
	var arrowKeyDown = false;

	function pickAward( award ) {
		if ( pickedAward ) {
			pickedAward.setAttribute( 'aria-pressed', 'false' );
		}
		pickedAward = award;
		if ( award ) {
			award.setAttribute( 'aria-pressed', 'true' );
		}
	}

	form.addEventListener( 'keydown', function ( e ) {
		arrowKeyDown = 0 === e.key.indexOf( 'Arrow' );

		// Enter in a form clicks its first submit button, which is Gold.
		if ( 'Enter' === e.key && 'entry_id' === e.target.name ) {
			e.preventDefault();
			if ( pickedAward && e.target.checked ) {
				pickedAward.click();
			}
		}
	} );

	form.addEventListener( 'keyup', function () {
		arrowKeyDown = false;
	} );

	form.addEventListener( 'click', function ( e ) {
		var award = e.target.closest( '.photo-comp-awards-slot' );

		// An empty award with no image picked waits for one.
		if ( award && '1' !== award.dataset.filled && ! form.querySelector( 'input[name="entry_id"]:checked' ) ) {
			e.preventDefault();
			pickAward( award === pickedAward ? null : award );
			return;
		}

		if ( 'entry_id' !== e.target.name ) {
			return;
		}

		// Arrow keys click every image they pass, so those only pick it: Enter gives it the award.
		if ( pickedAward && ! arrowKeyDown ) {
			pickedAward.click();
			return;
		}

		// A radio button can't be unticked by clicking it, so do it here.
		if ( e.target === pickedImage ) {
			e.target.checked = false;
			pickedImage = null;
		} else {
			pickedImage = e.target;
		}
	} );
} );
