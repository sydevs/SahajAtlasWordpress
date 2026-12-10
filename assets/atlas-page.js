/**
 * Tells the stylesheet how far a header the theme takes out of flow hangs over the atlas.
 *
 * ⚠ CSS alone cannot measure this. A theme clears its own fixed or transparent header inside its
 * own page templates, and the Atlas page's templates use none of them (#40). No theme states its
 * header height, which varies by theme, by breakpoint, and when a menu wraps to a second line.
 *
 * This script stays small and has no dependencies. It reads one offset, writes it to a custom
 * property, and repeats that whenever the page resizes or anything above the atlas grows. If this
 * file fails to load, `assets/atlas-page.css` falls back to no offset. The page still works, with
 * the header over the atlas's heading.
 */
( function () {
	var root = document.documentElement
	var publishedOffset = null
	var offset = 0
	var queued = false
	var observing = false

	/**
	 * The out-of-flow bar inside a header that measures nothing, or null.
	 *
	 * ⚠ A header element can stay in flow and take its bar out of it: Astra prints a fixed
	 * `.main-header-bar` inside `header#masthead`, which then has no height (sahajayoga.nl). Only
	 * the first visible box inside can be that bar, so an absolute submenu further down never
	 * stands in for one. Where that box is in flow, or there is none, as in a hidden mobile header,
	 * the answer is null and `coveredTo()` skips the header.
	 *
	 * @param {Element} header A header candidate whose own box has no height.
	 * @return {Element|null}
	 */
	function barInside( header ) {
		var descendants = header.querySelectorAll( '*' )
		var position
		var rect
		var i

		for ( i = 0; i < descendants.length; i++ ) {
			rect = descendants[ i ].getBoundingClientRect()

			// ⚠ 1px, not 0: a `.screen-reader-text` skip link or label is an absolute 1px box
			// that would otherwise be read as the bar.
			if ( rect.height <= 1 || rect.width <= 1 ) {
				continue
			}

			position = window.getComputedStyle( descendants[ i ] ).position

			return position === 'fixed' || position === 'absolute' ? descendants[ i ] : null
		}

		return null
	}

	/**
	 * How far down the page an out-of-flow site header reaches, in document pixels.
	 *
	 * ⚠ This guesses which element is the header, deliberately narrowly: the first `header`,
	 * `#masthead`, `.site-header` or Elementor theme-builder header above the atlas, and only when
	 * that one, or the bar inside it (`barInside()`), is out of flow. Elementor needs its own
	 * selector: a theme-builder header renders in a plain `div`, so none of the other three reach
	 * it, and a transparent Elementor header is one of the cases #40 reports.
	 *
	 * Everything else above the atlas — an in-flow header, the admin bar, a notice, a breadcrumb
	 * strip — pushes the element down, so the element's own box already measures it. An
	 * out-of-flow header measures as nothing there, which is what left the atlas underneath it.
	 *
	 * @param {Element} element The atlas element.
	 * @return {number} The document pixel the header covers down to, or 0 when it covers nothing.
	 */
	function coveredTo( element ) {
		var candidates = document.querySelectorAll( 'header, #masthead, .site-header, [data-elementor-type="header"]' )
		var candidate
		var position
		var rect
		var bottom
		var i

		for ( i = 0; i < candidates.length; i++ ) {
			candidate = candidates[ i ]

			// A header wrapping the whole page is not a header above the atlas. One the widget
			// printed inside the atlas fails the test below instead, which reports a header that
			// the atlas both precedes and contains.
			if ( candidate.contains( element ) ) {
				continue
			}

			if ( ! ( candidate.compareDocumentPosition( element ) & Node.DOCUMENT_POSITION_FOLLOWING ) ) {
				continue
			}

			rect = candidate.getBoundingClientRect()

			// ⚠ Skipped, not decided from. A responsive theme prints its mobile header first and
			// hides it above its breakpoint, so the first candidate is routinely a box with no
			// height — and deciding from that one leaves the visible header below it unmeasured.
			if ( rect.height === 0 ) {
				candidate = barInside( candidate )

				if ( ! candidate ) {
					continue
				}

				rect = candidate.getBoundingClientRect()
			}

			position = window.getComputedStyle( candidate ).position

			// The first header above the atlas decides. A second one is some other theme's idea of
			// a header, and reading it would move the atlas for a strip that never covered it.
			if ( position !== 'fixed' && position !== 'absolute' ) {
				return 0
			}

			// ⚠ A fixed header holds its viewport band at every scroll position, so that band is
			// already its document band. An absolute one scrolls with the page, and `+ scrollY`
			// makes the two comparable — and the answer independent of scroll, which it must be,
			// since nothing re-measures when the page scrolls.
			bottom = Math.round( rect.bottom + ( position === 'fixed' ? 0 : window.scrollY ) )

			/*
			 * ⚠ A band reaching past half the screen is not a bar across the top. A `position:
			 * fixed; bottom: 0` toolbar's band is the bottom of the screen, and clearing it would
			 * push the atlas below the fold for nothing.
			 */
			if ( bottom > Math.round( window.innerHeight / 2 ) ) {
				return 0
			}

			return Math.max( 0, bottom )
		}

		return 0
	}

	function measure() {
		queued = false

		var element = document.querySelector( 'sahaj-atlas' )

		if ( ! element ) {
			return
		}

		var top = Math.max( 0, Math.round( element.getBoundingClientRect().top + window.scrollY ) )
		var covered = coveredTo( element )

		/*
		 * ⚠ Additive, against the element's *current* top, which already carries the offset written
		 * last time. Measuring an in-flow top and adding to that instead double-counts the moment a
		 * parent's own top margin collapses with ours and swallows part of the shift. This form
		 * converges from either side, over the next few frames.
		 *
		 * ⚠ The clamp is what bounds it. A theme whose own CSS beats this margin leaves the element
		 * where it was, and an unclamped sum would then climb by the header's height every frame for
		 * as long as the tab stays open. The offset never needs to exceed the header's bottom edge.
		 */
		offset = Math.max( 0, Math.min( covered, offset + covered - top ) )

		// Writing a value that did not change would re-trigger the observer below. The element's
		// margin changes the document's height.
		if ( offset !== publishedOffset ) {
			publishedOffset = offset
			root.style.setProperty( '--sahaj-atlas-offset', offset + 'px' )

			/*
			 * ⚠ The additive form above walks to its answer over several frames, and this is what
			 * supplies them. Nothing else does: no resize event fires for a margin this script
			 * wrote, and the body observer below is the one thing on this page that is not
			 * guaranteed to be attached. The clamp is what ends the walk.
			 */
			schedule()
		}
	}

	function schedule() {
		if ( queued ) {
			return
		}

		queued = true
		window.requestAnimationFrame( measure )
	}

	/*
	 * A header can grow later: a lazy-loaded logo, a cookie banner, or a menu that wraps. This moves
	 * the atlas down, and no resize event fires for it.
	 *
	 * ⚠ Attach on the first call that finds a body, not once at load. An optimiser plugin that hoists
	 * this file into `<head>` runs it before `document.body` exists, and a missed attach is silent.
	 */
	function start() {
		measure()

		if ( observing || ! window.ResizeObserver || ! document.body ) {
			return
		}

		observing = true
		new window.ResizeObserver( schedule ).observe( document.body )
	}

	start()

	document.addEventListener( 'DOMContentLoaded', start )
	window.addEventListener( 'load', start )
	window.addEventListener( 'resize', schedule )
} )()
