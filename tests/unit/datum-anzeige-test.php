<?php
/**
 * Datumsanzeige in der Zeitzone der Website (Plan 9.3, „Zeitzonen").
 *
 * @package lsg-bestenliste
 */

use PHPUnit\Framework\TestCase;

class Datum_Anzeige_Test extends TestCase {

	/**
	 * Eigener Prozess: die Nachbauten der WordPress-Funktionen dürfen die
	 * übrigen Tests nicht erreichen, die ohne WordPress laufen sollen.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_tag_und_jahr_in_ortszeit() {
		date_default_timezone_set( 'UTC' ); // Wie WordPress es tut.
		eval(
			'function wp_timezone() { return new DateTimeZone( "Europe/Berlin" ); }
			function wp_date( $f, $ts ) { return ( new DateTimeImmutable( "@" . $ts ) )->setTimezone( wp_timezone() )->format( $f ); }
			function date_i18n( $f, $ts ) { return gmdate( $f, $ts ); }'
		);

		// Bestand: 00:00 Ortszeit, Sommer- und Winterzeit.
		$this->assertSame( '29.05.2025', lsg_bl_format_date( 1748469600 ) );
		$this->assertSame( '2025-05-29', lsg_bl_format_date_iso( 1748469600 ) );
		$this->assertSame( '15.12.2013', lsg_bl_format_date( 1387062000 ) );

		// Neujahrslauf: bleibt im neuen Jahr und in dessen Jahresgrenzen.
		$neujahr = lsg_bl_jahr_grenzen( 2026 )[0];
		$this->assertSame( '01.01.2026', lsg_bl_format_date( $neujahr ) );
		$this->assertSame( 2026, lsg_bl_year_from_timestamp( $neujahr ) );

		// Formular hin und zurück: Öffnen und Speichern verschiebt nichts.
		foreach ( array( '2025-05-29', '2026-01-01', '2026-03-29', '2026-10-25' ) as $tag ) {
			$this->assertSame( $tag, lsg_bl_format_date_iso( lsg_bl_datum_zu_timestamp( $tag ) ) );
		}

		$this->assertSame( '', lsg_bl_format_date( 0 ) );
		$this->assertSame( '', lsg_bl_format_date_iso( 0 ) );
		$this->assertSame( 0, lsg_bl_year_from_timestamp( 0 ) );
	}
}
