export default function initAwards() {
	const lightbox = document.querySelector( '[data-award-lightbox]' );
	if ( ! lightbox || typeof lightbox.showModal !== 'function' ) {
		return;
	}

	const bigImage = lightbox.querySelector( '[data-lightbox-image]' );
	const bigCaption = lightbox.querySelector( '[data-lightbox-caption]' );
	const status = lightbox.querySelector( '[data-lightbox-status]' );
	const prev = lightbox.querySelector( '[data-lightbox-prev]' );
	const next = lightbox.querySelector( '[data-lightbox-next]' );
	let links = [];
	let index = 0;
	let opener = null;

	function fill() {
		const link = links[ index ];
		const thumb = link.querySelector( 'img' );
		bigImage.src = link.href;
		bigImage.alt = thumb?.alt ?? '';
		bigCaption.textContent = link.dataset.label ?? '';
		if ( status && links.length > 1 ) {
			status.textContent = ( lightbox.dataset.status ?? '' )
				.replace( '%1$d', String( index + 1 ) )
				.replace( '%2$d', String( links.length ) )
				.replace( '%3$s', link.dataset.label ?? '' );
		}
	}

	function go( step ) {
		index = ( index + step + links.length ) % links.length;
		fill();
	}

	document.querySelectorAll( '[data-award]' ).forEach( ( group ) => {
		const groupLinks = [ ...group.querySelectorAll( '[data-award-open]' ) ];
		groupLinks.forEach( ( link, i ) => {
			link.addEventListener( 'click', ( event ) => {
				if ( event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ) {
					return;
				}
				event.preventDefault();
				links = groupLinks;
				index = i;
				opener = link;
				prev.hidden = links.length < 2;
				next.hidden = links.length < 2;
				fill();
				lightbox.showModal();
			} );
		} );
	} );

	prev.addEventListener( 'click', () => go( -1 ) );
	next.addEventListener( 'click', () => go( 1 ) );
	lightbox.addEventListener( 'keydown', ( event ) => {
		if ( links.length > 1 && ( event.key === 'ArrowLeft' || event.key === 'ArrowRight' ) ) {
			event.preventDefault();
			go( event.key === 'ArrowRight' ? 1 : -1 );
		}
	} );
	lightbox.addEventListener( 'click', ( event ) => {
		if ( event.target === lightbox ) {
			lightbox.close();
		}
	} );
	lightbox.addEventListener( 'close', () => {
		bigImage.removeAttribute( 'src' );
		opener?.focus();
	} );
}
