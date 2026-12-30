<?php
/**
 * Namenswechsel und Dubletten (Plan, Abschnitt 14): die Regel für den alten
 * Namen und der Plan für das Zusammenführen zweier Sportler.
 *
 * @package lsg-bestenliste
 */

use PHPUnit\Framework\TestCase;

class Namenswechsel_Test extends TestCase {

	private function sportler( $id, $name, $vorname = 'Eva', $born = 1980, $cat = 'f' ) {
		return array(
			'id'        => $id,
			'name'      => $name,
			'firstname' => $vorname,
			'born'      => $born,
			'cat'       => $cat,
			'active'    => '1',
		);
	}

	private function regel( $id, $athlet, $nachname, $vorname = 'eva', $born = 1980, $aktiv = 1, $modus = 'feld' ) {
		return array(
			'id'          => $id,
			'athletes_id' => $athlet,
			'born'        => $born,
			'vorname'     => $vorname,
			'nachname'    => $nachname,
			'modus'       => $modus,
			'aktiv'       => $aktiv,
			'notiz'       => '',
		);
	}

	private function best( $id, $time, $jahr = 2020, $distanz = '10km', $ak = 'w40' ) {
		return array(
			'id'       => $id,
			'jahr'     => $jahr,
			'distance' => $distanz,
			'time'     => $time,
			'town'     => 'Karlsruhe',
			'date'     => 1,
			'ak'       => $ak,
		);
	}

	private function win( $id, $tag, $event ) {
		return array(
			'id'       => $id,
			'tag'      => $tag,
			'date'     => 1,
			'event'    => $event,
			'town'     => 'Karlsruhe',
			'distance' => '10 km',
			'time'     => '00:40:00',
		);
	}

	private function umbenennen( array $neu, array $regeln = array(), array $weitere = array() ) {
		$alt = $this->sportler( 1, 'Müller' );
		return lsg_bl_umbenennen_regel_plan( $alt, $neu, array_merge( array( $alt ), $weitere ), $regeln );
	}

	private function plan( array $best_ziel = array(), array $best_quelle = array(), array $regeln = array(), array $win_ziel = array(), array $win_quelle = array(), $quelle = null ) {
		$ziel   = $this->sportler( 1, 'Schmidt' );
		$quelle = $quelle ? $quelle : $this->sportler( 2, 'Müller' );
		return lsg_bl_merge_plan(
			$ziel,
			$quelle,
			array(
				'ziel'   => array( 'best' => $best_ziel, 'win' => $win_ziel ),
				'quelle' => array( 'best' => $best_quelle, 'win' => $win_quelle ),
			),
			array( $ziel, $quelle ),
			$regeln
		);
	}

	private function ids( array $zeilen ) {
		return array_map( 'intval', array_column( $zeilen, 'id' ) );
	}

	/* ---- Fall 1: Umbenennen ---- */

	public function test_neue_regel_und_der_import_findet_beide_namen() {
		$neu = $this->sportler( 1, 'Schmidt' );
		$r   = $this->umbenennen( $neu );

		$this->assertSame( 'neu', $r['lage'] );
		$this->assertSame( 'mueller', $r['regel']['nachname'] );
		$this->assertSame( 'eva', $r['regel']['vorname'] );

		$regeln = array( array_merge( $r['regel'], array( 'id' => 9 ) ) );
		foreach ( array( 'Müller', 'MUELLER', 'Schmidt' ) as $name ) {
			$p3 = lsg_bl_p3_zuordnen( array( 'nachname' => $name, 'vorname' => 'Eva', 'jahrgang' => 1980 ), array( $neu ), $regeln );
			$this->assertSame( 1, $p3['athletes_id'], $name );
		}
	}

	public function test_regel_nimmt_vorname_und_jahrgang_nach_dem_speichern() {
		$r = $this->umbenennen( $this->sportler( 1, 'Schmidt', 'Eva-Maria', 1981 ) );
		$this->assertSame( 'eva maria', $r['regel']['vorname'] );
		$this->assertSame( 1981, $r['regel']['born'] );
	}

	public function test_ohne_neuen_nachnamen_oder_nur_andere_schreibweise_keine_regel() {
		foreach ( array( 'Müller', 'MÜLLER', 'Mueller' ) as $name ) {
			$this->assertSame( 'keine', $this->umbenennen( $this->sportler( 1, $name, 'Eva-Maria', 1981 ) )['lage'], $name );
		}
	}

	public function test_vorhandene_regel_wird_nicht_verdoppelt() {
		$r = $this->umbenennen( $this->sportler( 1, 'Schmidt' ), array( $this->regel( 5, 1, 'mueller' ) ) );
		$this->assertSame( 'vorhanden', $r['lage'] );
		$this->assertSame( array( 5 ), $r['ids'] );
		$this->assertNull( $r['regel'] );
	}

	public function test_abgeschaltete_regel_wird_nicht_verdoppelt() {
		$r = $this->umbenennen( $this->sportler( 1, 'Schmidt' ), array( $this->regel( 5, 1, 'mueller', 'eva', 1980, 0 ) ) );
		$this->assertSame( 'abgeschaltet', $r['lage'] );
	}

	public function test_kollision_mit_fremder_regel() {
		// Greift über den Vornamen allein, trifft „Müller, Eva" also auch.
		$r = $this->umbenennen( $this->sportler( 1, 'Schmidt' ), array( $this->regel( 7, 3, '' ) ) );
		$this->assertSame( 'kollision', $r['lage'] );
		$this->assertSame( array( 7 ), $r['ids'] );
		$this->assertNull( $r['regel'] );

		$aus = $this->umbenennen( $this->sportler( 1, 'Schmidt' ), array( $this->regel( 7, 3, '', 'eva', 1980, 0 ) ) );
		$this->assertSame( 'neu', $aus['lage'] );
	}

	/** Eine Regel würde sonst die Ergebnisse des anderen Sportlers abfangen. */
	public function test_kollision_mit_fremdem_sportler() {
		$r = $this->umbenennen( $this->sportler( 1, 'Schmidt' ), array(), array( $this->sportler( 3, 'Mueller' ) ) );
		$this->assertSame( 'kollision', $r['lage'] );
	}

	public function test_zu_langer_name_wird_gemeldet() {
		$alt = $this->sportler( 1, str_repeat( 'ü', 20 ) );
		$r   = lsg_bl_umbenennen_regel_plan( $alt, $this->sportler( 1, 'Schmidt' ), array( $alt ), array() );
		$this->assertSame( 'unmoeglich', $r['lage'] );
	}

	public function test_zwei_regeln_auf_denselben_sportler_sind_eindeutig() {
		$p3 = lsg_bl_p3_zuordnen(
			array( 'nachname' => 'Müller', 'vorname' => 'Eva', 'jahrgang' => 1980 ),
			array( $this->sportler( 1, 'Schmidt' ) ),
			array( $this->regel( 5, 1, 'mueller' ), $this->regel( 6, 1, '' ) )
		);
		$this->assertSame( 1, $p3['athletes_id'] );
		$this->assertSame( array( 5, 6 ), $p3['regeln'] );
	}

	/* ---- Fall 2: Ergebnisse ---- */

	public function test_ohne_konflikt_umhaengen_mit_neuer_altersklasse() {
		$p = $this->plan(
			array( $this->best( 10, '00:40:00', 2019 ), $this->best( 11, '00:20:00', 2020, '5km' ) ),
			array( $this->best( 20, '00:41:00', 2020, '10km', 'w35' ) )
		);
		$this->assertSame( array( 20 ), $this->ids( $p['best_umhaengen'] ) );
		$this->assertSame( 'w40', $p['best_umhaengen'][0]['ak_neu'] );
		$this->assertSame( array(), $p['best_loeschen'] );
	}

	/**
	 * @dataProvider konflikte
	 */
	public function test_konflikt( $distanz, $ziel, $quelle, $umhaengen, $loeschen ) {
		$p = $this->plan( array( $this->best( 10, $ziel, 2020, $distanz ) ), array( $this->best( 20, $quelle, 2020, $distanz ) ) );
		$this->assertSame( $umhaengen, $this->ids( $p['best_umhaengen'] ) );
		$this->assertSame( $loeschen, $this->ids( $p['best_loeschen'] ) );
	}

	public function konflikte() {
		return array(
			'Quelle schneller'        => array( '10km', '00:41:00', '00:40:00', array( 20 ), array( 10 ) ),
			'Ziel schneller'          => array( '10km', '00:40:00', '00:41:00', array(), array( 20 ) ),
			'gleich, Ziel bleibt'     => array( '10km', '00:40:00', '00:40:00', array(), array( 20 ) ),
			'Zeitlauf, Quelle weiter' => array( '24h', '96,723 km', '112,737 km', array( 20 ), array( 10 ) ),
			'Zeitlauf, Ziel weiter'   => array( '6h', '64,160 km', '9,500 km', array(), array( 20 ) ),
			'Zeitlauf gleich'         => array( '12h', '96,723 km', '96,723 km', array(), array( 20 ) ),
		);
	}

	public function test_doppelzeilen_der_quelle_werden_eine() {
		$p = $this->plan( array(), array( $this->best( 20, '00:41:00' ), $this->best( 21, '00:40:00' ) ) );
		$this->assertSame( array( 21 ), $this->ids( $p['best_umhaengen'] ) );
		$this->assertSame( array( 20 ), $this->ids( $p['best_loeschen'] ) );
	}

	public function test_zeilen_ohne_jahr_sind_kein_konflikt() {
		$p = $this->plan( array( $this->best( 10, '00:40:00', 0 ) ), array( $this->best( 20, '00:41:00', 0 ) ) );
		$this->assertSame( array( 20 ), $this->ids( $p['best_umhaengen'] ) );
		$this->assertSame( 'w40', $p['best_umhaengen'][0]['ak_neu'] );
	}

	/* ---- Fall 2: Gesamtsiege ---- */

	public function test_nur_derselbe_sieg_ist_doppelt() {
		$p = $this->plan(
			array(),
			array(),
			array(),
			array( $this->win( 1, '2020-05-01', 'Stadtlauf' ), $this->win( 2, '', '' ) ),
			array(
				$this->win( 3, '2020-05-01', ' STADTLAUF ' ),
				$this->win( 4, '2020-05-02', 'Stadtlauf' ),
				$this->win( 5, '2020-05-01', 'Berglauf' ),
				$this->win( 6, '', '' ),
			)
		);
		$this->assertSame( array( 3 ), $this->ids( $p['win_loeschen'] ) );
		$this->assertSame( array( 4, 5, 6 ), $this->ids( $p['win_umhaengen'] ) );
	}

	/* ---- Fall 2: Regeln ---- */

	public function test_merge_legt_regel_fuer_den_alten_namen_an() {
		$p = $this->plan();
		$this->assertSame( 'neu', $p['regel']['lage'] );
		$this->assertSame( 1, $p['regel']['regel']['athletes_id'] );
		$this->assertSame( 'mueller', $p['regel']['regel']['nachname'] );
	}

	public function test_merge_umgestellte_regel_genuegt() {
		$p = $this->plan( array(), array(), array( $this->regel( 5, 2, 'mueller' ) ) );
		$this->assertSame( array( 5 ), $this->ids( $p['map_umhaengen'] ) );
		$this->assertSame( 'vorhanden', $p['regel']['lage'] );
	}

	public function test_merge_ohne_regel_wenn_der_import_ihn_ohnehin_findet() {
		$p = $this->plan( array(), array(), array(), array(), array(), $this->sportler( 2, 'SCHMIDT' ) );
		$this->assertSame( 'unnoetig', $p['regel']['lage'] );
	}

	public function test_merge_doppelte_regel_bleibt_einmal_und_zwar_die_aktive() {
		$p = $this->plan( array(), array(), array( $this->regel( 5, 1, 'maier' ), $this->regel( 6, 2, 'maier' ) ) );
		$this->assertSame( array( 6 ), $this->ids( $p['map_loeschen'] ) );
		$this->assertSame( array(), $p['map_umhaengen'] );

		$p = $this->plan( array(), array(), array( $this->regel( 5, 1, 'maier', 'eva', 1980, 0 ), $this->regel( 6, 2, 'maier' ) ) );
		$this->assertSame( array( 5 ), $this->ids( $p['map_loeschen'] ) );
		$this->assertSame( array( 6 ), $this->ids( $p['map_umhaengen'] ) );
	}

	public function test_merge_meldet_kollisionen() {
		$p = $this->plan( array(), array(), array( $this->regel( 5, 2, 'mueller' ), $this->regel( 7, 3, '' ) ) );
		$this->assertSame( array( 5 => array( 7 ) ), $p['kollisionen'] );
		$this->assertSame( 'kollision', $p['regel']['lage'] );
	}

	/* ---- Warnungen und Fingerabdruck ---- */

	public function test_warnt_bei_anderem_jahrgang_und_geschlecht() {
		$this->assertSame( array(), $this->plan()['warnungen'] );
		$p = $this->plan( array(), array(), array(), array(), array(), $this->sportler( 2, 'Müller', 'Eva', 1979, 'm' ) );
		$this->assertCount( 2, $p['warnungen'] );
	}

	public function test_fingerabdruck_aendert_sich_mit_dem_bestand() {
		$a = $this->plan( array(), array( $this->best( 20, '00:41:00' ) ) );
		$this->assertSame( lsg_bl_vorschau_stand( $a ), lsg_bl_vorschau_stand( $this->plan( array(), array( $this->best( 20, '00:41:00' ) ) ) ) );
		$this->assertNotSame( lsg_bl_vorschau_stand( $a ), lsg_bl_vorschau_stand( $this->plan( array(), array( $this->best( 20, '00:40:59' ) ) ) ) );
	}
}
