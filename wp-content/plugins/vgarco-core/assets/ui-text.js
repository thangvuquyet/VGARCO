( () => {
	const root = document.querySelector( '.vg-ui-text' );
	if ( ! root ) {
		return;
	}
	const search = root.querySelector( '[data-vg-ui-search]' );
	const onlyChanged = root.querySelector( '[data-vg-ui-changed]' );
	const count = root.querySelector( '[data-vg-ui-count]' );
	const groups = [ ...root.querySelectorAll( '[data-vg-ui-group]' ) ];
	const fold = ( s ) => s.normalize( 'NFD' ).replace( /[̀-ͯ]/g, '' ).replace( /đ/g, 'd' ).replace( /Đ/g, 'D' ).toLowerCase();

	const fieldOf = ( row ) => row.querySelector( 'input[type="text"], textarea' );
	const isChanged = ( row ) => {
		const field = fieldOf( row );
		return field.value.trim() !== field.dataset.vgUiDefault;
	};

	const apply = () => {
		const query = fold( search.value.trim() );
		const filtering = query !== '' || onlyChanged.checked;
		let shown = 0;
		for ( const group of groups ) {
			let groupShown = 0;
			for ( const row of group.querySelectorAll( '[data-vg-ui-row]' ) ) {
				const field = fieldOf( row );
				const text = fold( row.querySelector( 'th' ).textContent + ' ' + field.value );
				const visible = ( query === '' || text.includes( query ) ) && ( ! onlyChanged.checked || isChanged( row ) );
				row.hidden = ! visible;
				groupShown += visible ? 1 : 0;
			}
			group.hidden = groupShown === 0;
			if ( filtering ) {
				group.open = groupShown > 0;
			}
			shown += groupShown;
		}
		count.textContent = filtering ? `Đang hiện ${ shown } chữ` : '';
	};

	search.addEventListener( 'input', apply );
	onlyChanged.addEventListener( 'change', apply );

	root.addEventListener( 'click', ( event ) => {
		const button = event.target.closest( '[data-vg-ui-reset]' );
		if ( ! button ) {
			return;
		}
		const field = fieldOf( button.closest( '[data-vg-ui-row]' ) );
		field.value = field.dataset.vgUiDefault;
		field.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		field.focus();
	} );

	root.addEventListener( 'input', ( event ) => {
		const row = event.target.closest( '[data-vg-ui-row]' );
		if ( row ) {
			row.toggleAttribute( 'data-vg-ui-edited', isChanged( row ) );
		}
	} );

	for ( const row of root.querySelectorAll( '.vg-ui-error' ) ) {
		row.closest( '[data-vg-ui-group]' ).open = true;
	}
} )();
