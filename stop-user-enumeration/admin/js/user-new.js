/**
 * Stop User Enumeration: warn on user-new.php when the username is easy to guess.
 * Data comes from wp_localize_script as stopUserEnumerationUserNew { obvious: [], message: '' }.
 */
( function () {
	'use strict';

	var data = window.stopUserEnumerationUserNew;
	var login = document.getElementById( 'user_login' );
	var email = document.getElementById( 'email' );
	if ( ! data || ! login ) {
		return;
	}

	function normalise( value ) {
		return String( value || '' ).normalize( 'NFD' ).replace( /[\u0300-\u036f]/g, '' ).toLowerCase().replace( /[^a-z0-9]+/g, '-' ).replace( /^-+|-+$/g, '' );
	}

	function localPart( value ) {
		var local = String( value || '' ).split( '@' )[ 0 ];
		return local.split( '+' )[ 0 ];
	}

	var warning = document.createElement( 'p' );
	warning.className = 'description';
	warning.style.color = '#b32d2e';
	warning.setAttribute( 'role', 'status' );
	warning.hidden = true;
	warning.textContent = data.message;
	login.parentNode.appendChild( warning );

	function check() {
		var value = normalise( login.value );
		var list = data.obvious.slice();
		if ( email && email.value.indexOf( '@' ) > 0 ) {
			list.push( normalise( localPart( email.value ) ) );
		}
		warning.hidden = '' === value || -1 === list.indexOf( value );
	}

	login.addEventListener( 'input', check );
	if ( email ) {
		email.addEventListener( 'input', check );
	}
	check();
}() );
