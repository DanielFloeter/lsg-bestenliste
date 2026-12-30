/**
 * Ein Suchfeld vor jedem Sportler-Select.
 *
 * Das Select bleibt im Formular und trägt weiterhin den Wert: abgeschickt wird
 * immer eine athletes_id, nie der getippte Text. Ohne JavaScript steht es
 * unverändert da.
 *
 * ⚠ Wer den Text ändert, hat keinen Sportler mehr gewählt, bis wieder einer
 * passt. Sonst stünde „Mül" im Feld und abgeschickt würde der alte Eintrag.
 */
( function ( $ ) {
	'use strict';

	var texte = window.lsgAthletwahl;
	if ( ! texte || ! $.fn.autocomplete ) {
		return;
	}

	function klein( s ) {
		return s.toLowerCase().replace( /ß/g, 'ss' );
	}

	function ohneAkzente( s ) {
		return s.normalize( 'NFD' ).replace( /[\u0300-\u036f]/g, '' );
	}

	// „Müller" → „mueller", wie beim Import.
	function normal( s ) {
		return ohneAkzente(
			klein( s.normalize( 'NFC' ) ).replace( /ä/g, 'ae' ).replace( /ö/g, 'oe' ).replace( /ü/g, 'ue' )
		);
	}

	function worte( s ) {
		return normal( s ).split( /[\s,()]+/ ).filter( Boolean );
	}

	$( 'select.lsg-bl-athletwahl' ).each( function () {
		var select = this;
		var id     = select.id;

		var eintraege = $( select ).find( 'option' ).filter( function () {
			return '' !== this.value;
		} ).map( function () {
			var label = this.text.trim();
			return {
				id: this.value,
				label: this.hasAttribute( 'data-ehemalig' ) ? label + ' – ' + texte.ehemalig : label,
				// Auch „Muller" soll „Müller" finden.
				suche: normal( label ) + ' ' + ohneAkzente( klein( label ) )
			};
		} ).get().sort( function ( a, b ) {
			return a.label.localeCompare( b.label, 'de' );
		} );

		// Das Label der Formularzeile gehört jetzt zum Suchfeld.
		select.id = id + '-select';
		var $feld = $( '<input type="text" class="regular-text" autocomplete="off">' )
			.attr( { id: id, placeholder: texte.platzhalter } )
			.insertBefore( select );
		var feld = $feld[ 0 ];
		$( select ).hide();

		function treffer( text ) {
			var gesucht = worte( text );
			return eintraege.filter( function ( e ) {
				return gesucht.every( function ( w ) {
					return -1 !== e.suche.indexOf( w );
				} );
			} );
		}

		function setzen( e ) {
			select.value = e ? e.id : '';
			feld.setCustomValidity( e || '' === feld.value.trim() ? '' : texte.waehlen );
		}

		function waehlen( e ) {
			feld.value = e.label;
			setzen( e );
		}

		// Den Text dem Eintrag zuordnen, der genau so heißt.
		function abgleichen() {
			var gleich = eintraege.filter( function ( e ) {
				return e.label === feld.value.trim();
			} );
			setzen( 1 === gleich.length ? gleich[ 0 ] : null );
		}

		function ausSelect() {
			var e = eintraege.filter( function ( x ) {
				return x.id === select.value;
			} )[ 0 ];
			feld.value = e ? e.label : '';
			setzen( e );
		}

		$feld.autocomplete( {
			minLength: 0,
			delay: 0,
			classes: { 'ui-autocomplete': 'lsg-bl-athletsuche-liste' },
			source: function ( anfrage, antwort ) {
				var t = treffer( anfrage.term );
				antwort( t.length ? t : [ { id: '', label: texte.keine, value: anfrage.term } ] );
			},
			focus: function ( event ) {
				// Mit den Pfeiltasten blättern soll den Text nicht überschreiben.
				event.preventDefault();
			},
			select: function ( event, ui ) {
				event.preventDefault();
				if ( ui.item.id ) {
					waehlen( ui.item );
				}
			},
			close: abgleichenWennNoetig
		} );

		function abgleichenWennNoetig() {
			var e = eintraege.filter( function ( x ) {
				return x.id === select.value;
			} )[ 0 ];
			if ( ! e || e.label !== feld.value ) {
				abgleichen();
			}
		}

		$feld.on( 'input change blur', abgleichenWennNoetig );

		// Ein Klick zeigt alle, auch wenn schon jemand gewählt ist.
		$feld.on( 'click', function () {
			feld.select();
			$feld.autocomplete( 'search', '' );
		} );

		// Bleibt genau einer übrig, nimmt ihn die Eingabetaste.
		$feld.on( 'keydown', function ( event ) {
			if ( 'Enter' !== event.key || event.isDefaultPrevented() || select.value || ! feld.value.trim() ) {
				return;
			}
			var t = treffer( feld.value );
			if ( 1 === t.length ) {
				event.preventDefault();
				waehlen( t[ 0 ] );
				$feld.autocomplete( 'close' );
			}
		} );

		// Zurück-Knopf: der Browser stellt das Select wieder her, nicht das Feld.
		window.addEventListener( 'pageshow', ausSelect );
		ausSelect();
	} );
} )( window.jQuery );
