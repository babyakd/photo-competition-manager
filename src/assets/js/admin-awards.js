/**
 * Awards page: give an award with a click on an image or in its preview.
 *
 * The server works out what each click does to the other images' awards and
 * returns them all, and the page shows that. Clicks are saved one at a time, so
 * each is worked out from the awards the one before it left.
 *
 * @package PhotoCompetitionManager
 */

document.addEventListener( 'DOMContentLoaded', function () {
	const app = document.querySelector( '.photo-comp-awards-app' );
	if ( ! app ) {
		return;
	}

	const SHORTCUTS = { g: 'gold', s: 'silver', b: 'bronze', h: 'honourable' };

	const summary = app.querySelector( '.photo-comp-awards-summary' );
	const preview = app.querySelector( '.photo-comp-awards-preview' );
	const chooser = app.querySelector( '.photo-comp-awards-chooser' );
	const images = Array.from( app.querySelectorAll( 'button.photo-comp-awards-open' ) );

	// Clicks to save, the first of them being saved now. A click is { entry, award }, { holder, remove } or { undo }.
	let clicks = [];
	let previewed = 0;

	function awardButton( within, award ) {
		return within.querySelector( '[data-award="' + award + '"]' );
	}

	/**
	 * Do something to each image's award buttons, on the shortlist and in the preview.
	 *
	 * @param {Function} callback Given a button, its image's ID and its award.
	 */
	function eachAwardButton( callback ) {
		app.querySelectorAll( '[data-entry]' ).forEach( function ( image ) {
			image.querySelectorAll( '[data-award]' ).forEach( function ( button ) {
				callback( button, image.dataset.entry, button.dataset.award );
			} );
		} );
	}

	/**
	 * The award each image holds, as the page shows them: the server's last answer.
	 *
	 * @return {Object} Image ID => award.
	 */
	function heldAwards() {
		const held = {};
		eachAwardButton( function ( button, entry, award ) {
			if ( 'true' === button.getAttribute( 'aria-pressed' ) ) {
				held[ entry ] = award;
			}
		} );
		return held;
	}

	function showSaving() {
		eachAwardButton( function ( button, entry, award ) {
			button.classList.toggle( 'is-saving', clicks.some( function ( click ) {
				return click.entry === entry && click.award === award;
			} ) );
		} );
	}

	function showAwards( awards ) {
		eachAwardButton( function ( button, entry, award ) {
			button.setAttribute( 'aria-pressed', String( awards[ entry ] === award ) );
		} );
	}

	function showError( message ) {
		app.querySelectorAll( '.photo-comp-awards-error' ).forEach( function ( error ) {
			error.textContent = message;
		} );
	}

	/**
	 * Show the awards the server returned.
	 *
	 * @param {Object} state What Awards_Controller::state() returns.
	 */
	function showState( state ) {
		const hadFocus = summary.contains( document.activeElement );
		summary.innerHTML = state.summary;
		if ( hadFocus ) {
			( summary.querySelector( '[data-undo]:not([disabled])' ) || summary ).focus( { preventScroll: true } );
		}

		showAwards( state.awards );
		app.querySelectorAll( '[data-award]' ).forEach( function ( button ) {
			button.disabled = state.locked;
		} );
		app.querySelector( '[role="status"]' ).textContent = state.status;

		const tab = document.querySelector( '.photo-comp-awards-groups [aria-current="page"]' );
		tab.textContent = state.progress;
		tab.classList.toggle( 'is-ready', state.ready );
	}

	/**
	 * What to ask the server for a click, worked out from the awards as they are now.
	 *
	 * @param {Object} click The click.
	 * @return {Object} Fields to post.
	 */
	function requestFor( click ) {
		if ( click.undo ) {
			return { change: 'undo' };
		}
		if ( click.remove ) {
			return { change: 'remove', award: click.remove, entry_id: click.holder };
		}
		if ( heldAwards()[ click.entry ] === click.award ) {
			return { change: 'remove', award: click.award, entry_id: click.entry };
		}

		const fields = { change: 'give', award: click.award, entry_id: click.entry };
		if ( click.replaces ) {
			fields.replaced_id = click.replaces;
		}
		return fields;
	}

	function saveNext() {
		showSaving();
		if ( ! clicks.length ) {
			return;
		}

		const fields = requestFor( clicks[ 0 ] );
		const honourables = summary.querySelectorAll( '[data-slot^="honourable"][data-holder]' );
		if ( 'give' === fields.change && 'honourable' === fields.award && ! fields.replaced_id && honourables.length > 1 ) {
			askWhichToReplace( honourables );
			return;
		}

		fetch( app.dataset.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			// Leaving the page doesn't cancel the save.
			keepalive: true,
			body: new URLSearchParams( Object.assign( {
				action: app.dataset.action,
				nonce: app.dataset.nonce,
				competition_id: app.dataset.competitionId,
				category: app.dataset.category,
				grade: app.dataset.grade,
			}, fields ) ),
		} )
			.then( function ( response ) {
				return response.json();
			} )
			.catch( function () {
				return null;
			} )
			.then( function ( response ) {
				const data = ( response && response.data ) || {};
				const saved = !! response && true === response.success;

				if ( data.summary ) {
					showState( data );
				}
				showError( saved ? '' : data.message || app.dataset.failed );

				// The clicks behind a failed one were made expecting it to work.
				clicks = saved ? clicks.slice( 1 ) : [];
				saveNext();
			} );
	}

	function add( click ) {
		// The second click of a double click. The same click after a different one is meant.
		const last = clicks[ clicks.length - 1 ];
		if ( last && [ 'entry', 'award', 'holder', 'remove', 'undo' ].every( ( key ) => last[ key ] === click[ key ] ) ) {
			return;
		}

		clicks.push( click );
		if ( 1 === clicks.length ) {
			saveNext();
		} else {
			showSaving();
		}
	}

	/**
	 * Ask which Honourable Mention the click being saved replaces.
	 *
	 * @param {NodeList} honourables The two slots.
	 */
	function askWhichToReplace( honourables ) {
		chooser.querySelector( '.photo-comp-awards-chooser-images' ).replaceChildren(
			...Array.from( honourables ).map( function ( slot ) {
				const button = document.createElement( 'button' );
				button.type = 'button';
				button.className = 'button';
				button.dataset.replaces = slot.dataset.holder;
				slot.querySelectorAll( 'img, .photo-comp-awards-slot-number' ).forEach( ( part ) => button.append( part.cloneNode( true ) ) );
				return button;
			} )
		);
		chooser.showModal();
	}

	chooser.addEventListener( 'click', function ( e ) {
		const choice = e.target.closest( '[data-replaces]' );
		if ( choice ) {
			clicks[ 0 ].replaces = choice.dataset.replaces;
			chooser.close();
		}
	} );

	// Also fires when the browser closes it, with Escape. Without an answer the click is dropped.
	chooser.addEventListener( 'close', function () {
		if ( ! clicks[ 0 ].replaces ) {
			clicks.shift();
		}
		saveNext();
	} );

	function showImage( index ) {
		const image = images[ index ];
		if ( ! image ) {
			return;
		}

		const awards = heldAwards();
		const picture = document.createElement( 'img' );
		const title = Array.from( image.querySelectorAll( '.photo-comp-awards-meta span' ) ).map( ( part ) => part.textContent ).join( ' · ' );
		previewed = index;
		picture.src = image.dataset.full;
		picture.alt = title;
		preview.dataset.entry = image.closest( '[data-entry]' ).dataset.entry;
		preview.querySelector( '.photo-comp-awards-preview-title' ).textContent = title;
		preview.querySelector( '.photo-comp-awards-preview-stage' ).replaceChildren( picture );
		// aria-disabled, as disabling a button drops the focus it may have.
		preview.querySelectorAll( '[data-step]' ).forEach( function ( button ) {
			button.setAttribute( 'aria-disabled', String( ! images[ index + Number( button.dataset.step ) ] ) );
		} );
		showAwards( awards );
		showSaving();

		if ( images[ index + 1 ] ) {
			new Image().src = images[ index + 1 ].dataset.full;
		}
	}

	// Also fires when the browser closes it, with Escape.
	preview.addEventListener( 'close', function () {
		delete preview.dataset.entry;
		images[ previewed ].focus();
	} );

	app.addEventListener( 'click', function ( e ) {
		const button = e.target.closest( 'button' );
		if ( ! button ) {
			return;
		}

		if ( button.dataset.award ) {
			add( { entry: button.closest( '[data-entry]' ).dataset.entry, award: button.dataset.award } );
		} else if ( 'remove' in button.dataset ) {
			add( { holder: button.closest( '[data-holder]' ).dataset.holder, remove: button.dataset.remove } );
		} else if ( 'undo' in button.dataset ) {
			add( { undo: true } );
		} else if ( 'close' in button.dataset ) {
			button.closest( 'dialog' ).close();
		} else if ( button.dataset.step ) {
			showImage( previewed + Number( button.dataset.step ) );
		} else if ( images.includes( button ) ) {
			showImage( images.indexOf( button ) );
			preview.showModal();
			preview.focus();
		}
	} );

	app.addEventListener( 'keydown', function ( e ) {
		const image = e.target.closest( '[data-entry]' );
		if ( ! image || e.altKey || e.ctrlKey || e.metaKey ) {
			return;
		}

		const step = { ArrowLeft: -1, ArrowRight: 1 }[ e.key ];
		const award = SHORTCUTS[ e.key.toLowerCase() ];
		if ( step && image === preview ) {
			e.preventDefault();
			showImage( previewed + step );
		} else if ( award && ! e.repeat ) {
			e.preventDefault();
			// A disabled button ignores this, so nothing changes once the awards are locked.
			awardButton( image, award ).click();
		}
	} );
} );
