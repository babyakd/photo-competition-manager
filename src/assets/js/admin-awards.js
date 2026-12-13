/**
 * Awards page: pick an image then its award, or an empty award then the image.
 *
 * Images are radio buttons and awards are submit buttons, so picking the image
 * first is the form's own behaviour. This adds picking the award first, and
 * dropping a pick by clicking it again.
 *
 * @package PhotoCompetitionManager
 */

document.addEventListener( 'DOMContentLoaded', function () {
	var competition = document.getElementById( 'photo-comp-awards-competition' );
	if ( competition ) {
		competition.addEventListener( 'change', function () {
			if ( competition.value ) {
				window.location.href = competition.value;
			}
		} );
	}

	var form = document.querySelector( '.photo-comp-awards form' );
	if ( ! form ) {
		return;
	}

	var pickedImage = null;
	var pickedAward = null;

	function pickAward( award ) {
		if ( pickedAward ) {
			pickedAward.setAttribute( 'aria-pressed', 'false' );
		}
		pickedAward = award;
		if ( award ) {
			award.setAttribute( 'aria-pressed', 'true' );
		}
	}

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

		if ( pickedAward ) {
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
