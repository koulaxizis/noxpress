/*
 * Home Sections — click-to-load player for [hs_video] and for any button
 * with data-hs-embed (1.5.0).
 *
 * The page holds a button; a click swaps it for the iframe, so the player
 * (YouTube, Vimeo, Spotify …) loads only after the visitor asks for it.
 *  - [hs_video] / page markup: <button class="glk-yt" data-src="…"
 *    data-kind="yt|spotify" data-title="…">: the button becomes a div with
 *    the same classes, holding the iframe.
 *  - Any button: <button type="button" data-hs-embed="https://…"
 *    data-kind="video|audio|spotify" data-title="…" data-target="parent">:
 *    without data-target the button is replaced as above; with
 *    data-target="parent" its parent box is emptied and holds the iframe
 *    (padding and background cleared), so a box with a note and a button
 *    becomes the player.
 * Inline onclick handlers are not needed (and an editor or a tool that
 * saves the page without unfiltered_html drops them anyway).
 *
 * The URL must be https and its host in the allowlist (window.HMS_YT_CFG
 * .hosts, PHP filter hms_embed_hosts), because page markup is written by
 * editors and tools: no javascript:, no other site in a frame.
 *
 * One delegated listener; window.HMS_YT guards against a second copy. A
 * button that a page script of its own has already replaced (it listens
 * on the button, so it runs first) is no longer in the document and is
 * skipped.
 */
( function () {
	if ( window.HMS_YT ) {
		return;
	}
	window.HMS_YT = true;

	var cfg   = window.HMS_YT_CFG || {};
	var cls   = typeof cfg.button === 'string' && cfg.button ? cfg.button : 'glk-yt';
	var hosts = Array.isArray( cfg.hosts ) ? cfg.hosts : [ 'www.youtube-nocookie.com', 'www.youtube.com', 'player.vimeo.com', 'open.spotify.com' ];
	var AUDIO = 'autoplay; clipboard-write; encrypted-media; fullscreen; picture-in-picture';
	var VIDEO = 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; fullscreen';

	function button( n ) {
		while ( n && n !== document ) {
			if ( n.nodeType === 1 && n.tagName === 'BUTTON' && ( n.hasAttribute( 'data-hs-embed' ) || ( n.classList.contains( cls ) && n.hasAttribute( 'data-src' ) ) ) ) {
				return n;
			}
			n = n.parentNode;
		}
		return null;
	}

	function allowed( src ) {
		var a = document.createElement( 'a' );
		a.href = src;
		if ( a.protocol !== 'https:' || ! /^https:\/\//i.test( src ) ) {
			return false;
		}
		return hosts.indexOf( a.hostname.toLowerCase() ) !== -1;
	}

	document.addEventListener( 'click', function ( e ) {
		var b = button( e.target );
		if ( ! b || ! b.parentNode || ! document.documentElement.contains( b ) ) {
			return;
		}
		var embed = b.hasAttribute( 'data-hs-embed' );
		var src   = ( embed ? b.getAttribute( 'data-hs-embed' ) : b.getAttribute( 'data-src' ) ) || '';
		if ( ! allowed( src ) ) {
			return;
		}
		e.preventDefault();
		var kind  = ( b.getAttribute( 'data-kind' ) || '' ).toLowerCase();
		var sp    = kind === 'spotify';
		var audio = sp || kind === 'audio';
		var f     = document.createElement( 'iframe' );
		f.src   = src;
		f.title = b.getAttribute( 'data-title' ) || b.getAttribute( 'aria-label' ) || '';
		f.allow = audio ? AUDIO : VIDEO;
		f.allowFullscreen = true;
		f.setAttribute( 'referrerpolicy', 'strict-origin-when-cross-origin' );

		if ( embed && b.getAttribute( 'data-target' ) === 'parent' ) {
			var box = b.parentNode;
			while ( box.firstChild ) {
				box.removeChild( box.firstChild );
			}
			box.style.padding    = '0';
			box.style.background = 'transparent';
			box.classList.add( 'hs-embed-on' );
			box.appendChild( f );
			return;
		}
		var w = document.createElement( 'div' );
		w.className = b.className + ( sp && ! embed ? ' ' + cls + '--spotify' : '' );
		if ( embed ) {
			w.classList.add( 'hs-embed-on' );
		}
		w.appendChild( f );
		b.parentNode.replaceChild( w, b );
	} );
}() );
