<?php
/**
 * Zwei Sportler zusammenführen – Laden und Schreiben (Plan, Abschnitt 14).
 *
 * ⚠ Was geschrieben wird, entscheidet lsg_bl_merge_plan() in
 * class-lsg-merge-plan.php. Diese Datei holt den Bestand und führt aus.
 *
 * @package lsg-bestenliste
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Alle Gesamtsiege eines Sportlers, mit dem angezeigten Kalendertag.
 *
 * Der Tag kommt aus lsg_bl_format_date_iso() – derselben Funktion, mit der
 * auch lsg_bl_win_dublette() vergleicht (12.3).
 *
 * @param int $athletes_id lsg_athlete.id.
 * @return array<int,array>
 */
function lsg_bl_athlet_win_alle( $athletes_id ) {
	global $wpdb;

	$t = lsg_bl_table( 'lsg_win' );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.NotPrepared
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT id, `date`, town, event, distance, time, athletes_id
			   FROM {$t} WHERE athletes_id = %d ORDER BY `date` DESC, id ASC",
			(int) $athletes_id
		),
		ARRAY_A
	);

	$out = array();
	foreach ( (array) $rows as $r ) {
		$r['tag'] = lsg_bl_format_date_iso( (int) $r['date'] );
		$out[]    = $r;
	}
	return $out;
}

/**
 * Den Plan aus dem aktuellen Bestand rechnen.
 *
 * @param int $ziel_id   athletes_id, die bleibt.
 * @param int $quelle_id athletes_id, die gelöscht wird.
 * @return array|null Ergebnis von lsg_bl_merge_plan(), oder null, wenn es
 *                    einen der beiden nicht gibt oder beide derselbe sind.
 */
function lsg_bl_merge_laden( $ziel_id, $quelle_id ) {
	$ziel   = lsg_bl_athlet( $ziel_id );
	$quelle = lsg_bl_athlet( $quelle_id );
	if ( ! $ziel || ! $quelle || (int) $ziel['id'] === (int) $quelle['id'] ) {
		return null;
	}

	return lsg_bl_merge_plan(
		$ziel,
		$quelle,
		array(
			'ziel'   => array(
				'best' => lsg_bl_athlet_best_alle( $ziel_id ),
				'win'  => lsg_bl_athlet_win_alle( $ziel_id ),
			),
			'quelle' => array(
				'best' => lsg_bl_athlet_best_alle( $quelle_id ),
				'win'  => lsg_bl_athlet_win_alle( $quelle_id ),
			),
		),
		lsg_bl_athleten_nach_jahrgang( array( (int) $quelle['born'] ) ),
		lsg_bl_map_alle()
	);
}

/**
 * Zusammenführen, in einer Transaktion.
 *
 * ⚠ Die sperrenden Abfragen stehen VOR dem ersten gewöhnlichen SELECT. InnoDB
 * legt den Lesestand einer Transaktion beim ersten SELECT fest; andersherum
 * würde der Plan aus einem Stand gerechnet, den ein Import gerade überholt.
 *
 * ⚠ Reihenfolge: protokollieren, Konflikte löschen, umhängen, Sportler zuletzt.
 * Ohne InnoDB gibt es kein Zurückrollen – dann bleibt nach einem Abbruch ein
 * Stand, den ein zweiter Durchlauf zu Ende bringt.
 *
 * @param int    $ziel_id       athletes_id, die bleibt.
 * @param int    $quelle_id     athletes_id, die gelöscht wird.
 * @param string $stand         Fingerabdruck der bestätigten Vorschau.
 * @param bool   $regel_anlegen Haken „Regel anlegen".
 * @return array{status:string,plan:array|null,fehler:string} status ok|veraltet|fehler.
 */
function lsg_bl_merge_ausfuehren( $ziel_id, $quelle_id, $stand, $regel_anlegen ) {
	global $wpdb;

	$ziel_id   = (int) $ziel_id;
	$quelle_id = (int) $quelle_id;
	$plan      = null;

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( 'START TRANSACTION' );

	try {
		$sperren = array(
			'lsg_athlete'     => 'id',
			'lsg_best'        => 'athletes_id',
			'lsg_win'         => 'athletes_id',
			'lsg_athlete_map' => 'athletes_id',
		);
		foreach ( $sperren as $name => $spalte ) {
			$t = lsg_bl_table( $name );
			if ( 'lsg_athlete_map' === $name && ! lsg_bl_tabelle_da( $t ) ) {
				continue;
			}
			lsg_bl_merge_pruefen(
				$wpdb->query( $wpdb->prepare( "SELECT id FROM {$t} WHERE {$spalte} IN (%d, %d) FOR UPDATE", $ziel_id, $quelle_id ) )
			);
		}

		$plan = lsg_bl_merge_laden( $ziel_id, $quelle_id );
		if ( ! $plan || ! hash_equals( lsg_bl_vorschau_stand( $plan ), (string) $stand ) ) {
			$wpdb->query( 'ROLLBACK' );
			return array(
				'status' => 'veraltet',
				'plan'   => $plan,
				'fehler' => '',
			);
		}

		$regel = ( $regel_anlegen && 'neu' === $plan['regel']['lage'] ) ? $plan['regel']['regel'] : null;

		/* ---- Zuerst das Protokoll, vollständig oder gar nicht ---- */
		$zeilen = lsg_bl_merge_log_zeilen( $plan, $regel );
		$run_id = lsg_bl_log_manuell(
			array(
				'datum'      => '',
				'jahr'       => 0,
				'distanz'    => '',
				'ort'        => '',
				'event_name' => __( 'Sportler zusammengeführt', 'lsg-bestenliste' ),
			),
			array(
				'angelegt'     => $regel ? 1 : 0,
				'aktualisiert' => count( $plan['best_umhaengen'] ) + count( $plan['win_umhaengen'] ) + count( $plan['map_umhaengen'] ),
				'geloescht'    => count( $plan['best_loeschen'] ) + count( $plan['win_loeschen'] ) + count( $plan['map_loeschen'] ) + 1,
			),
			$zeilen
		);
		$t_log       = lsg_bl_table( 'lsg_import_log' );
		$geschrieben = $run_id > 0
			? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t_log} WHERE run_id = %d", $run_id ) )
			: 0;
		if ( count( $zeilen ) !== $geschrieben ) {
			throw new RuntimeException( __( 'Das Protokoll ließ sich nicht vollständig schreiben.', 'lsg-bestenliste' ) );
		}

		/* ---- Löschen, was nicht bleibt ---- */
		foreach ( array(
			'lsg_best'        => $plan['best_loeschen'],
			'lsg_win'         => $plan['win_loeschen'],
			'lsg_athlete_map' => $plan['map_loeschen'],
		) as $name => $liste ) {
			foreach ( $liste as $r ) {
				lsg_bl_merge_pruefen( $wpdb->delete( lsg_bl_table( $name ), array( 'id' => (int) $r['id'] ), array( '%d' ) ) );
			}
		}

		/* ---- Umhängen ---- */
		foreach ( array(
			'lsg_best'        => $plan['best_umhaengen'],
			'lsg_win'         => $plan['win_umhaengen'],
			'lsg_athlete_map' => $plan['map_umhaengen'],
		) as $name => $liste ) {
			foreach ( $liste as $r ) {
				$daten   = array( 'athletes_id' => $ziel_id );
				$formate = array( '%d' );
				if ( isset( $r['ak_neu'] ) ) {
					$daten['ak'] = (string) $r['ak_neu'];
					$formate[]   = '%s';
				}
				lsg_bl_merge_pruefen( $wpdb->update( lsg_bl_table( $name ), $daten, array( 'id' => (int) $r['id'] ), $formate, array( '%d' ) ) );
			}
		}

		if ( $regel ) {
			$res = lsg_bl_map_speichern( $regel );
			if ( ! $res['ok'] ) {
				throw new RuntimeException( $res['fehler'] );
			}
		}

		/* ---- Der Sportler, aber nur, wenn nichts mehr an ihm hängt ---- */
		$ref = lsg_bl_athlet_referenzen( $quelle_id );
		if ( $ref['gesamt'] > 0 ) {
			throw new RuntimeException( __( 'Am überzähligen Sportler hängen noch Einträge.', 'lsg-bestenliste' ) );
		}
		$res = lsg_bl_athlet_loeschen( $quelle_id );
		if ( ! $res['ok'] ) {
			throw new RuntimeException( $res['fehler'] ? $res['fehler'] : __( 'Der überzählige Sportler ließ sich nicht löschen.', 'lsg-bestenliste' ) );
		}

		lsg_bl_merge_pruefen( $wpdb->query( 'COMMIT' ) );
	} catch ( Exception $e ) {
		$wpdb->query( 'ROLLBACK' );
		return array(
			'status' => 'fehler',
			'plan'   => $plan,
			'fehler' => $e->getMessage(),
		);
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	return array(
		'status' => 'ok',
		'plan'   => $plan,
		'fehler' => '',
	);
}

/**
 * Ein Schreibergebnis von $wpdb prüfen.
 *
 * @param int|bool $ergebnis Rückgabe von $wpdb.
 * @return void
 * @throws RuntimeException Wenn die Datenbank abgelehnt hat.
 */
function lsg_bl_merge_pruefen( $ergebnis ) {
	global $wpdb;

	if ( false === $ergebnis ) {
		throw new RuntimeException( $wpdb->last_error ? $wpdb->last_error : __( 'Die Datenbank hat den Schreibvorgang abgelehnt.', 'lsg-bestenliste' ) );
	}
}

/**
 * Die Log-Zeilen eines Zusammenführens: je betroffener Zeile eine.
 *
 * ⚠ Bei gelöschten Zeilen steht der ganze Datensatz in der Meldung – von dort
 * lässt er sich neu eintippen.
 *
 * @param array      $plan  Ergebnis von lsg_bl_merge_plan().
 * @param array|null $regel Die Regel, die angelegt wird, oder null.
 * @return array<int,array>
 */
function lsg_bl_merge_log_zeilen( array $plan, $regel ) {
	$ziel   = $plan['ziel'];
	$quelle = $plan['quelle'];
	$weg    = sprintf( '#%d → #%d', (int) $quelle['id'], (int) $ziel['id'] );

	$zeile = function ( array $athlet, $aktion, $meldung, array $r = array() ) {
		$z = lsg_bl_log_manuell_zeile(
			array(
				'athletes_id' => (int) $athlet['id'],
				'name'        => (string) $athlet['name'],
				'firstname'   => (string) $athlet['firstname'],
				'born'        => (int) $athlet['born'],
				'ak'          => isset( $r['ak'] ) ? (string) $r['ak'] : '',
				'time'        => isset( $r['time'] ) ? (string) $r['time'] : '',
			),
			$aktion,
			'',
			mb_substr( $meldung, 0, 255 ),
			isset( $r['best_id'] ) ? (int) $r['best_id'] : 0,
			''
		);
		$z['distance'] = isset( $r['distance'] ) ? (string) $r['distance'] : '';
		return $z;
	};

	$out = array();

	foreach ( $plan['best_umhaengen'] as $r ) {
		$out[] = $zeile(
			$ziel,
			'best_umhaengen',
			sprintf( '%s, %s, %s, AK %s → %s', $weg, lsg_bl_format_date( $r['date'] ), $r['town'], $r['ak'], $r['ak_neu'] ),
			array_merge( $r, array( 'best_id' => $r['id'], 'ak' => $r['ak_neu'] ) )
		);
	}
	foreach ( $plan['best_loeschen'] as $r ) {
		$out[] = $zeile(
			(int) $r['athletes_id'] === (int) $ziel['id'] ? $ziel : $quelle,
			'delete',
			sprintf( '%s, %s, %s, %s, AK %s – es bleibt %s', $r['distance'], $r['time'], $r['town'], lsg_bl_format_date( $r['date'] ), $r['ak'], $r['bleibt'] ),
			array_merge( $r, array( 'best_id' => $r['id'] ) )
		);
	}
	foreach ( array( 'win_umhaengen', 'win_loeschen' ) as $was ) {
		foreach ( $plan[ $was ] as $r ) {
			$umhaengen = ( 'win_umhaengen' === $was );
			$out[]     = $zeile(
				$umhaengen ? $ziel : $quelle,
				$umhaengen ? 'win_umhaengen' : 'win_delete',
				sprintf(
					'%s%s, %s, %s, %s, %s',
					$umhaengen ? $weg . ', ' : '',
					$r['event'],
					$r['town'],
					lsg_bl_format_date( $r['date'] ),
					$r['distance'],
					$r['time']
				),
				$r
			);
		}
	}
	foreach ( $plan['map_umhaengen'] as $r ) {
		$out[] = lsg_bl_log_regel_zeile( 'regel_umhaengen', $ziel, (int) $ziel['id'], $r, $weg );
	}
	foreach ( $plan['map_loeschen'] as $r ) {
		$wem   = (int) $r['athletes_id'] === (int) $ziel['id'] ? $ziel : $quelle;
		$out[] = lsg_bl_log_regel_zeile( 'regel_delete', $wem, (int) $wem['id'], $r );
	}
	if ( $regel ) {
		$out[] = lsg_bl_log_regel_zeile( 'regel_insert', $ziel, (int) $ziel['id'], $regel );
	}

	$out[] = $zeile(
		$quelle,
		'athlet_delete',
		sprintf(
			'%s, %s, zusammengeführt mit %s (#%d)',
			'f' === strtolower( (string) $quelle['cat'] ) ? 'weiblich' : 'männlich',
			'1' === (string) $quelle['active'] ? 'aktiv' : 'ehemalig',
			lsg_bl_athlet_label( $ziel ),
			(int) $ziel['id']
		)
	);

	return $out;
}

/**
 * Eine Log-Zeile über eine Zuordnungsregel.
 *
 * @param string $aktion      regel_insert | regel_umhaengen | regel_delete.
 * @param array  $athlet      name, firstname, born des Sportlers.
 * @param int    $athletes_id lsg_athlete.id.
 * @param array  $regel       Die Regel; id 0, wenn sie noch keine hat.
 * @param string $zusatz      Vorangestellter Text.
 * @return array
 */
function lsg_bl_log_regel_zeile( $aktion, array $athlet, $athletes_id, array $regel, $zusatz = '' ) {
	$meldung = ( (int) $regel['id'] > 0 ? 'Regel #' . (int) $regel['id'] . ': ' : '' ) . lsg_bl_regel_text( $regel );
	if ( '' !== $zusatz ) {
		$meldung = $zusatz . ', ' . $meldung;
	}
	// Beim Löschen gehört die Notiz dazu – sonst wäre sie weg.
	if ( 'regel_delete' === $aktion && '' !== (string) $regel['notiz'] ) {
		$meldung .= ', Notiz: ' . $regel['notiz'];
	}

	return lsg_bl_log_manuell_zeile(
		array(
			'athletes_id' => (int) $athletes_id,
			'name'        => (string) $athlet['name'],
			'firstname'   => (string) $athlet['firstname'],
			'born'        => (int) $athlet['born'],
			'ak'          => '',
			'time'        => '',
		),
		$aktion,
		'',
		mb_substr( $meldung, 0, 255 ),
		0,
		''
	);
}
