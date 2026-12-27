/**
 * Narrows the settings screen's language boxes to the ones matching what the admin types.
 *
 * Without this script the filter field stays hidden and the box still scrolls, so nothing is lost.
 * A box a filter hides keeps its tick, and is still saved.
 */
( function () {
	var field = document.getElementById( 'sahaj-atlas-locales-filter' )
	var box = document.getElementById( 'sahaj-atlas-locales' )
	var none = document.getElementById( 'sahaj-atlas-locales-none' )

	if ( ! field || ! box || ! none ) {
		return
	}

	var rows = box.getElementsByTagName( 'li' )

	field.parentNode.hidden = false

	field.addEventListener( 'input', function () {
		var query = field.value.trim().toLowerCase()
		var shown = 0

		for ( var i = 0; i < rows.length; i++ ) {
			var match = rows[ i ].textContent.toLowerCase().indexOf( query ) !== -1
			rows[ i ].hidden = ! match
			shown += match ? 1 : 0
		}

		none.hidden = shown > 0
	} )

	// ⚠ Enter in a search field submits the form, which would save the settings mid-search.
	field.addEventListener( 'keydown', function ( event ) {
		if ( event.key === 'Enter' ) {
			event.preventDefault()
		}
	} )
} )()
