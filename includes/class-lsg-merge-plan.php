<?php
/**
 * Namenswechsel und Dubletten – die Entscheidungen, ohne WordPress
 * (Plan, Abschnitt 14).
 *
 * ⚠ Kein `$wpdb`, kein `esc_*`, kein `__()`. Derselbe Schnitt wie in
 * class-lsg-athlet-form.php: hier wird ausgerechnet, was passieren SOLL, in
 * class-lsg-merge.php wird es geschrieben. Vorschau und Schreibweg benutzen
 * denselben Plan – sonst zeigt die eine etwas anderes, als der andere tut.
 *
 * @package lsg-bestenliste
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Braucht der alte Name eine Zuordnungsregel – und lässt sie sich anlegen?
 *
 * ⚠ Gefragt wird lsg_bl_p3_zuordnen() selbst, nicht eine Nachbildung davon:
 * ob der Import den Sportler unter dem alten Namen findet, weiß nur der Import.
 *
 * Die Lagen:
 *   keine         es gibt keinen alten Namen, der sich vom neuen unterscheidet
 *   neu           Regel fehlt und lässt sich anlegen
 *   vorhanden     eine Regel zeigt schon auf diesen Sportler
 *   unnoetig      der Import findet ihn auch ohne Regel
 *   abgeschaltet  dieselbe Regel gibt es, jemand hat sie abgeschaltet
 *   kollision     der alte Name gehört (auch) zu jemand anderem
 *   unmoeglich    aus diesem Namen lässt sich keine Regel bauen
 *
 * @param string $nachname Alter Nachname.
 * @param string $vorname  Vorname der Regel.
 * @param int    $born     Jahrgang der Regel.
 * @param array  $ziel     Der Sportler, wie er danach dasteht: id, name, firstname, born.
 * @param array  $athleten Alle Sportler dieses Jahrgangs. Der Eintrag des Ziels
 *                         wird durch $ziel ersetzt.
 * @param array  $regeln   Alle Regeln, auch die abgeschalteten.
 * @return array{lage:string,regel:array|null,ids:int[],text:string}
 */
function lsg_bl_regel_plan( $nachname, $vorname, $born, array $ziel, array $athleten, array $regeln ) {
	$ziel_id = (int) $ziel['id'];
	$born    = (int) $born;
	$nach    = lsg_bl_text_normalisieren( $nachname );
	$vor     = lsg_bl_text_normalisieren( $vorname );
	$wer     = trim( (string) $nachname ) . ', ' . trim( (string) $vorname ) . ' (' . $born . ')';

	$antwort = function ( $lage, $text, array $ids = array(), $regel = null ) {
		return array(
			'lage'  => $lage,
			'regel' => $regel,
			'ids'   => $ids,
			'text'  => $text,
		);
	};

	$kandidaten = array( $ziel );
	foreach ( $athleten as $a ) {
		if ( (int) $a['id'] !== $ziel_id ) {
			$kandidaten[] = $a;
		}
	}

	$regel = array(
		'id'          => 0,
		'athletes_id' => $ziel_id,
		'born'        => $born,
		'vorname'     => $vor,
		'nachname'    => $nach,
		'modus'       => 'feld',
		'aktiv'       => 1,
		'notiz'       => 'Früherer Name: ' . trim( (string) $nachname ) . ', ' . trim( (string) $vorname ),
	);

	$grund = ( '' === $nach || '' === $vor )
		? 'Der Name enthält keine Zeichen, die der Import vergleichen kann.'
		: lsg_bl_regel_gueltig( $regel );
	if ( '' === $grund && ( lsg_bl_zeichen( $nach ) > 30 || lsg_bl_zeichen( $vor ) > 30 ) ) {
		$grund = 'Der Name ist in der Schreibweise des Imports länger als 30 Zeichen.';
	}
	if ( '' !== $grund ) {
		return $antwort( 'unmoeglich', sprintf( 'Für „%1$s" lässt sich keine Regel anlegen: %2$s', $wer, $grund ) );
	}

	$p3 = lsg_bl_p3_zuordnen(
		array(
			'nachname' => $nachname,
			'vorname'  => $vorname,
			'jahrgang' => $born,
		),
		$kandidaten,
		$regeln
	);

	if ( (int) $p3['athletes_id'] === $ziel_id ) {
		return $p3['regeln']
			? $antwort( 'vorhanden', sprintf( 'Für „%s" gibt es schon eine passende Regel – es wird keine zweite angelegt.', $wer ), $p3['regeln'] )
			: $antwort( 'unnoetig', sprintf( 'Der Import findet „%s" auch ohne Regel.', $wer ) );
	}

	$abgeschaltet = array();
	$fremd        = array();
	foreach ( $regeln as $r ) {
		if ( (int) $r['athletes_id'] !== $ziel_id ) {
			if ( ! empty( $r['aktiv'] ) && lsg_bl_map_ueberschneidung( $regel, $r ) ) {
				$fremd[] = (int) $r['id'];
			}
		} elseif ( (int) $r['born'] === $born && lsg_bl_regel_trifft( $r, $vor, $nach ) ) {
			// Aktive eigene Regeln hätte P3 oben schon gefunden, es sei denn,
			// eine fremde kommt dazwischen – dann entscheidet die Kollision.
			if ( empty( $r['aktiv'] ) ) {
				$abgeschaltet[] = (int) $r['id'];
			}
		}
	}

	if ( $fremd ) {
		return $antwort(
			'kollision',
			sprintf(
				'Für „%1$s" wird keine Regel angelegt: sie würde mit Regel #%2$s für einen anderen Sportler kollidieren.',
				$wer,
				implode( ', #', $fremd )
			),
			$fremd
		);
	}

	if ( (int) $p3['athletes_id'] > 0 || 'mehrdeutig' === $p3['match_type'] ) {
		return $antwort(
			'kollision',
			(int) $p3['athletes_id'] > 0
				? sprintf( 'Für „%1$s" wird keine Regel angelegt: der Import ordnet diesen Namen dem Sportler #%2$d zu.', $wer, (int) $p3['athletes_id'] )
				: sprintf( 'Für „%s" wird keine Regel angelegt: so heißen schon mehrere andere Sportler.', $wer )
		);
	}

	if ( $abgeschaltet ) {
		return $antwort(
			'abgeschaltet',
			sprintf(
				'Für „%1$s" gibt es schon Regel #%2$s, sie ist aber abgeschaltet. Es wird keine zweite angelegt – einschalten lässt sie sich unter „Zuordnungen".',
				$wer,
				implode( ', #', $abgeschaltet )
			),
			$abgeschaltet
		);
	}

	return $antwort( 'neu', sprintf( '„%s" wird beim Import künftig diesem Sportler zugeordnet.', $wer ), array(), $regel );
}

/**
 * Die Regel beim Umbenennen eines Sportlers (Fall 1).
 *
 * Alter Nachname, aber Vorname und Jahrgang wie nach dem Speichern: wird der
 * Jahrgang im selben Schritt korrigiert, war der alte ein Fehler.
 *
 * @param array $alt      Zeile aus lsg_athlete vor der Änderung.
 * @param array $neu      Geprüfte Formularwerte.
 * @param array $athleten Alle Sportler des neuen Jahrgangs.
 * @param array $regeln   Alle Regeln.
 * @return array Wie lsg_bl_regel_plan().
 */
function lsg_bl_umbenennen_regel_plan( array $alt, array $neu, array $athleten, array $regeln ) {
	if ( lsg_bl_text_normalisieren( $alt['name'] ) === lsg_bl_text_normalisieren( $neu['name'] ) ) {
		return array(
			'lage'  => 'keine',
			'regel' => null,
			'ids'   => array(),
			'text'  => '',
		);
	}
	return lsg_bl_regel_plan( $alt['name'], $neu['firstname'], $neu['born'], $neu, $athleten, $regeln );
}

/**
 * Der Fingerabdruck einer Vorschau.
 *
 * Er reist im Formular mit. Rechnet der Schreibweg etwas anderes aus, hat sich
 * der Bestand seit der Vorschau geändert, und sie wird neu gezeigt.
 *
 * @param array $plan Alles, was die Vorschau zeigt.
 * @return string
 */
function lsg_bl_vorschau_stand( array $plan ) {
	return md5( serialize( $plan ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
}

/**
 * Was beim Zusammenführen zweier Sportler passieren würde (Fall 2).
 *
 * @param array $ziel     Zeile aus lsg_athlete, die bleibt.
 * @param array $quelle   Zeile aus lsg_athlete, die gelöscht wird.
 * @param array $bestand  Je `ziel` und `quelle`: array( 'best' => …, 'win' => … ).
 *                        best: id, jahr, distance, time, town, date, ak.
 *                        win: id, tag (JJJJ-MM-TT), date, town, event, distance, time.
 * @param array $athleten Alle Sportler vom Jahrgang der Quelle.
 * @param array $regeln   Alle Regeln, auch die abgeschalteten.
 * @return array ziel, quelle, warnungen, best_umhaengen, best_loeschen,
 *               win_umhaengen, win_loeschen, map_umhaengen, map_loeschen,
 *               regel, kollisionen.
 */
function lsg_bl_merge_plan( array $ziel, array $quelle, array $bestand, array $athleten, array $regeln ) {
	$ziel_id   = (int) $ziel['id'];
	$quelle_id = (int) $quelle['id'];

	$plan = array(
		'ziel'      => $ziel,
		'quelle'    => $quelle,
		'warnungen' => array(),
	);

	if ( (int) $ziel['born'] !== (int) $quelle['born'] ) {
		$plan['warnungen'][] = sprintf(
			'Der Jahrgang weicht ab: %1$d bleibt, %2$d wird gelöscht. Ist das wirklich dieselbe Person?',
			(int) $ziel['born'],
			(int) $quelle['born']
		);
	}
	if ( strtolower( (string) $ziel['cat'] ) !== strtolower( (string) $quelle['cat'] ) ) {
		$plan['warnungen'][] = 'Das Geschlecht weicht ab. Ist das wirklich dieselbe Person?';
	}

	$plan += lsg_bl_merge_best( $ziel, $quelle_id, $bestand['ziel']['best'], $bestand['quelle']['best'] );
	$plan += lsg_bl_merge_win( $bestand['ziel']['win'], $bestand['quelle']['win'] );

	$map   = lsg_bl_merge_map( $ziel_id, $quelle_id, $regeln );
	$plan += array(
		'map_umhaengen' => $map['map_umhaengen'],
		'map_loeschen'  => $map['map_loeschen'],
	);

	// Ab hier zählt der Stand DANACH: ohne die Quelle, mit umgestellten Regeln.
	$uebrig = array();
	foreach ( $athleten as $a ) {
		if ( (int) $a['id'] !== $quelle_id ) {
			$uebrig[] = $a;
		}
	}
	$plan['regel'] = lsg_bl_regel_plan( $quelle['name'], $quelle['firstname'], $quelle['born'], $ziel, $uebrig, $map['danach'] );

	$eigene = array();
	foreach ( $map['danach'] as $r ) {
		if ( (int) $r['athletes_id'] === $ziel_id ) {
			$eigene[ (int) $r['id'] ] = true;
		}
	}
	$plan['kollisionen'] = array_intersect_key( lsg_bl_map_kollisionen( $map['danach'] ), $eigene );

	return $plan;
}

/**
 * Die Ergebniszeilen: umhängen oder, bei gleicher Distanz im gleichen Jahr,
 * die schlechtere löschen.
 *
 * @param array $ziel       Der bleibende Sportler (born, cat für die Altersklasse).
 * @param int   $quelle_id  athletes_id der Quelle.
 * @param array $von_ziel   Zeilen des Ziels.
 * @param array $von_quelle Zeilen der Quelle.
 * @return array{best_umhaengen:array,best_loeschen:array}
 */
function lsg_bl_merge_best( array $ziel, $quelle_id, array $von_ziel, array $von_quelle ) {
	$gruppen = array();
	// ⚠ Das Ziel zuerst: bei gleicher Leistung bleibt die erste Zeile stehen.
	foreach ( array( (int) $ziel['id'] => $von_ziel, (int) $quelle_id => $von_quelle ) as $besitzer => $zeilen ) {
		foreach ( $zeilen as $z ) {
			$z['athletes_id'] = $besitzer;
			// Ohne Jahr gibt es keinen Konflikt – dann bekommt jede Zeile ihre
			// eigene Gruppe und wird schlicht umgehängt.
			$jahr = (int) $z['jahr'] > 0 ? (string) (int) $z['jahr'] : 'ohne-' . (int) $z['id'];

			$gruppen[ $z['distance'] . '|' . $jahr ][] = $z;
		}
	}

	$out = array(
		'best_umhaengen' => array(),
		'best_loeschen'  => array(),
	);

	foreach ( $gruppen as $zeilen ) {
		if ( ! in_array( (int) $quelle_id, array_column( $zeilen, 'athletes_id' ), true ) ) {
			// Nur Zeilen des Ziels: das Zusammenführen geht sie nichts an.
			continue;
		}

		$beste = null;
		$perf  = null;
		foreach ( $zeilen as $z ) {
			$p = lsg_bl_parse_performance( $z['distance'], $z['time'] );
			if ( null === $beste || lsg_bl_perf_besser( $p, $perf ) ) {
				$beste = $z;
				$perf  = $p;
			}
		}

		foreach ( $zeilen as $z ) {
			if ( (int) $z['id'] !== (int) $beste['id'] ) {
				$z['bleibt']            = (string) $beste['time'];
				$out['best_loeschen'][] = $z;
			}
		}

		if ( (int) $beste['athletes_id'] === (int) $quelle_id ) {
			$ak = lsg_bl_ak_berechnen( (int) $ziel['born'], (int) $beste['jahr'], (string) $ziel['cat'] );

			$beste['ak_neu']         = ( '' !== $ak ) ? $ak : (string) $beste['ak'];
			$out['best_umhaengen'][] = $beste;
		}
	}

	return $out;
}

/**
 * Die Gesamtsiege: alle umhängen, nur denselben Sieg nicht doppelt.
 *
 * Derselbe Sieg heißt gleiches Datum und gleiche Veranstaltung – dieselbe
 * Regel wie lsg_bl_win_dublette() (12.3).
 *
 * @param array $von_ziel   Siege des Ziels.
 * @param array $von_quelle Siege der Quelle.
 * @return array{win_umhaengen:array,win_loeschen:array}
 */
function lsg_bl_merge_win( array $von_ziel, array $von_quelle ) {
	$schluessel = function ( array $w ) {
		$event = lsg_bl_kleinschreiben( $w['event'] );
		return ( '' === $event || '' === (string) $w['tag'] ) ? '' : $w['tag'] . '|' . $event;
	};

	$da = array();
	foreach ( $von_ziel as $w ) {
		$da[ $schluessel( $w ) ] = true;
	}
	// Ohne Datum oder Veranstaltung lässt sich nicht sagen, ob es derselbe ist.
	unset( $da[''] );

	$out = array(
		'win_umhaengen' => array(),
		'win_loeschen'  => array(),
	);
	foreach ( $von_quelle as $w ) {
		$k = $schluessel( $w );

		$out[ isset( $da[ $k ] ) ? 'win_loeschen' : 'win_umhaengen' ][] = $w;
	}
	return $out;
}

/**
 * Die Zuordnungsregeln der Quelle auf das Ziel umstellen.
 *
 * Gibt es dieselbe Regel danach zweimal, bleibt eine – und zwar die aktive.
 *
 * @param int   $ziel_id   athletes_id des Ziels.
 * @param int   $quelle_id athletes_id der Quelle.
 * @param array $regeln    Alle Regeln.
 * @return array{map_umhaengen:array,map_loeschen:array,danach:array}
 */
function lsg_bl_merge_map( $ziel_id, $quelle_id, array $regeln ) {
	$schluessel = function ( array $r ) {
		return implode( '|', array( (int) $r['born'], $r['vorname'], $r['nachname'], $r['modus'] ) );
	};

	$fremde = array();
	$ziel   = array();
	$quelle = array();
	foreach ( $regeln as $r ) {
		if ( (int) $r['athletes_id'] === (int) $quelle_id ) {
			$quelle[] = $r;
		} elseif ( (int) $r['athletes_id'] === (int) $ziel_id ) {
			$ziel[] = $r;
		} else {
			$fremde[] = $r;
		}
	}

	$loeschen = array();
	$bleiben  = array();
	foreach ( $quelle as $r ) {
		$bleibt = true;
		foreach ( array_merge( $ziel, $bleiben ) as $vorhanden ) {
			if ( $schluessel( $vorhanden ) !== $schluessel( $r ) || isset( $loeschen[ (int) $vorhanden['id'] ] ) ) {
				continue;
			}
			if ( empty( $vorhanden['aktiv'] ) && ! empty( $r['aktiv'] ) ) {
				$loeschen[ (int) $vorhanden['id'] ] = $vorhanden;
			} else {
				$loeschen[ (int) $r['id'] ] = $r;
				$bleibt                     = false;
				break;
			}
		}
		if ( $bleibt ) {
			$bleiben[] = $r;
		}
	}

	$umhaengen = array();
	$danach    = $fremde;
	foreach ( array_merge( $ziel, $bleiben ) as $r ) {
		if ( isset( $loeschen[ (int) $r['id'] ] ) ) {
			continue;
		}
		if ( (int) $r['athletes_id'] === (int) $quelle_id ) {
			$umhaengen[]      = $r;
			$r['athletes_id'] = (int) $ziel_id;
		}
		$danach[] = $r;
	}

	return array(
		'map_umhaengen' => $umhaengen,
		'map_loeschen'  => array_values( $loeschen ),
		'danach'        => $danach,
	);
}

/**
 * Eine Zuordnungsregel als lesbarer Satzteil – für Vorschau und Log.
 *
 * @param array $r nachname, vorname, born, modus.
 * @return string
 */
function lsg_bl_regel_text( array $r ) {
	return sprintf(
		'Nachname „%1$s", Vorname „%2$s", Jahrgang %3$d%4$s%5$s',
		'' !== (string) $r['nachname'] ? $r['nachname'] : 'beliebig',
		'' !== (string) $r['vorname'] ? $r['vorname'] : 'beliebig',
		(int) $r['born'],
		'egal' === $r['modus'] ? ', egal welches Feld' : '',
		empty( $r['aktiv'] ) ? ', abgeschaltet' : ''
	);
}
