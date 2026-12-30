<?php
/**
 * Seite „Sportler", Aktion „Mit Dublette zusammenführen" (Plan, Abschnitt 14).
 *
 * Auswahl und Vorschau sind GET und schreiben nichts; geschrieben wird erst im
 * POST-Handler, und nur, wenn der Bestand noch der aus der Vorschau ist.
 *
 * @package lsg-bestenliste
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Zusammenführen nach Bestätigung.
 *
 * @return void
 */
function lsg_bl_admin_athlet_merge_post() {
	if ( ! current_user_can( LSG_BL_CAP ) ) {
		wp_die( esc_html__( 'Dafür fehlt dir die Berechtigung.', 'lsg-bestenliste' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'lsg_bl_athlet_merge' );

	$id       = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
	$dublette = isset( $_POST['dublette'] ) ? (int) $_POST['dublette'] : 0;
	$stand    = isset( $_POST['stand'] ) ? sanitize_key( wp_unslash( $_POST['stand'] ) ) : '';
	$regel    = ! empty( $_POST['regel'] );

	$res = lsg_bl_merge_ausfuehren( $id, $dublette, $stand, $regel );

	if ( 'ok' === $res['status'] ) {
		$plan = $res['plan'];
		$text = sprintf(
			/* translators: 1: gelöschter Sportler, 2: bleibender Sportler, 3: umgehängte, 4: gelöschte Einträge */
			__( '%1$s mit %2$s zusammengeführt: %3$d Einträge umgehängt, %4$d gelöscht. Einzelheiten stehen im Import-Log.', 'lsg-bestenliste' ),
			lsg_bl_athlet_label( $plan['quelle'] ),
			lsg_bl_athlet_label( $plan['ziel'] ),
			count( $plan['best_umhaengen'] ) + count( $plan['win_umhaengen'] ) + count( $plan['map_umhaengen'] ),
			count( $plan['best_loeschen'] ) + count( $plan['win_loeschen'] ) + count( $plan['map_loeschen'] )
		);
		if ( $regel && 'neu' === $plan['regel']['lage'] ) {
			$text .= ' ' . __( 'Regel für den alten Namen angelegt.', 'lsg-bestenliste' );
		}
		lsg_bl_admin_notice_setzen( 'success', $text );
		wp_safe_redirect( lsg_bl_athlet_url( array( 'action' => 'edit', 'id' => $id ) ) );
		exit;
	}

	if ( 'veraltet' === $res['status'] ) {
		lsg_bl_admin_notice_setzen( 'warning', __( 'Nichts geschrieben: der Bestand hat sich seit der Vorschau geändert. Bitte noch einmal ansehen.', 'lsg-bestenliste' ) );
	} else {
		lsg_bl_admin_notice_setzen(
			'error',
			/* translators: %s: Fehlertext */
			sprintf( __( 'Nicht zusammengeführt: %s', 'lsg-bestenliste' ), $res['fehler'] )
		);
	}

	wp_safe_redirect(
		lsg_bl_athlet_url(
			array(
				'action'    => 'merge',
				'id'        => $id,
				'dublette'  => $dublette,
				'ohneregel' => ( ! empty( $_POST['regelda'] ) && ! $regel ) ? '1' : '',
			)
		)
	);
	exit;
}
add_action( 'admin_post_lsg_bl_athlet_merge', 'lsg_bl_admin_athlet_merge_post' );

/**
 * Auswahl der Dublette oder, wenn sie gewählt ist, die Vorschau.
 *
 * @return void
 */
function lsg_bl_athlet_merge_anzeigen() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	$id         = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0;
	$dublette   = isset( $_GET['dublette'] ) ? (int) $_GET['dublette'] : 0;
	$ohne_regel = ! empty( $_GET['ohneregel'] );
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	printf( '<h1>%s</h1>', esc_html__( 'Mit Dublette zusammenführen', 'lsg-bestenliste' ) );

	$ziel = $id > 0 ? lsg_bl_athlet( $id ) : null;
	if ( ! $ziel ) {
		lsg_bl_admin_notice( 'error', __( 'Diesen Sportler gibt es nicht (mehr).', 'lsg-bestenliste' ) );
		printf(
			'<p><a class="button" href="%1$s">%2$s</a></p>',
			esc_url( lsg_bl_athlet_url() ),
			esc_html__( 'Zurück zur Liste', 'lsg-bestenliste' )
		);
		return;
	}

	$plan = null;
	if ( $dublette > 0 ) {
		$plan = lsg_bl_merge_laden( $id, $dublette );
		if ( ! $plan ) {
			lsg_bl_admin_notice(
				'error',
				$id === $dublette
					? __( 'Ein Sportler lässt sich nicht mit sich selbst zusammenführen.', 'lsg-bestenliste' )
					: __( 'Den ausgewählten Sportler gibt es nicht (mehr).', 'lsg-bestenliste' )
			);
		}
	}

	if ( $plan ) {
		lsg_bl_athlet_merge_vorschau( $plan, ! $ohne_regel );
	} else {
		lsg_bl_athlet_merge_auswahl( $ziel );
	}
}

/**
 * Schritt 1: die Dublette auswählen.
 *
 * @param array $ziel Der geöffnete Sportler.
 * @return void
 */
function lsg_bl_athlet_merge_auswahl( array $ziel ) {
	printf(
		'<p>%s</p>',
		esc_html(
			sprintf(
				/* translators: %s: Name, Vorname (Jahrgang) */
				__( '%s bleibt. Welcher Eintrag gehört zu derselben Person und ist überzählig? Geschrieben wird erst nach der Vorschau; dort lässt sich die Richtung auch tauschen.', 'lsg-bestenliste' ),
				lsg_bl_athlet_label( $ziel )
			)
		)
	);

	printf( '<form method="get" action="%s">', esc_url( admin_url( 'admin.php' ) ) );
	echo '<input type="hidden" name="page" value="lsg-bestenliste-athleten">';
	echo '<input type="hidden" name="action" value="merge">';
	printf( '<input type="hidden" name="id" value="%d">', (int) $ziel['id'] );

	printf( '<p><label for="lsg-bl-dublette">%s</label> ', esc_html__( 'Überzähliger Sportler', 'lsg-bestenliste' ) );
	lsg_bl_athleten_select( 0, 'dublette', 'lsg-bl-dublette', (int) $ziel['id'] );
	echo '</p>';

	printf(
		'<p><button class="button button-primary">%1$s</button> <a class="button" href="%2$s">%3$s</a></p>',
		esc_html__( 'Vorschau anzeigen', 'lsg-bestenliste' ),
		esc_url( lsg_bl_athlet_url( array( 'action' => 'edit', 'id' => (int) $ziel['id'] ) ) ),
		esc_html__( 'Abbrechen', 'lsg-bestenliste' )
	);
	echo '</form>';
}

/**
 * Schritt 2: die Vorschau.
 *
 * @param array $plan     Ergebnis von lsg_bl_merge_plan().
 * @param bool  $vorhaken Haken bei der neuen Regel setzen?
 * @return void
 */
function lsg_bl_athlet_merge_vorschau( array $plan, $vorhaken ) {
	$ziel   = $plan['ziel'];
	$quelle = $plan['quelle'];

	printf( '<p>%s</p>', esc_html__( 'Noch ist nichts geschrieben.', 'lsg-bestenliste' ) );

	foreach ( $plan['warnungen'] as $w ) {
		lsg_bl_admin_notice( 'warning', $w );
	}

	/* ---- Die beiden nebeneinander ---- */
	$geschlecht = function ( array $a ) {
		return 'f' === strtolower( (string) $a['cat'] ) ? __( 'weiblich', 'lsg-bestenliste' ) : __( 'männlich', 'lsg-bestenliste' );
	};
	$status = function ( array $a ) {
		return '1' === (string) $a['active'] ? __( 'aktiv', 'lsg-bestenliste' ) : __( 'ehemalig', 'lsg-bestenliste' );
	};

	lsg_bl_merge_tabelle(
		'',
		array( '', __( 'bleibt', 'lsg-bestenliste' ), __( 'wird gelöscht', 'lsg-bestenliste' ) ),
		array(
			array( __( 'Nummer', 'lsg-bestenliste' ), '#' . (int) $ziel['id'], '#' . (int) $quelle['id'] ),
			array( __( 'Nachname', 'lsg-bestenliste' ), $ziel['name'], $quelle['name'] ),
			array( __( 'Vorname', 'lsg-bestenliste' ), $ziel['firstname'], $quelle['firstname'] ),
			array( __( 'Jahrgang', 'lsg-bestenliste' ), (int) $ziel['born'], (int) $quelle['born'] ),
			array( __( 'Geschlecht', 'lsg-bestenliste' ), $geschlecht( $ziel ), $geschlecht( $quelle ) ),
			array( __( 'Status', 'lsg-bestenliste' ), $status( $ziel ), $status( $quelle ) ),
		)
	);
	printf(
		'<p><a class="button" href="%1$s">%2$s</a></p>',
		esc_url(
			lsg_bl_athlet_url(
				array(
					'action'   => 'merge',
					'id'       => (int) $quelle['id'],
					'dublette' => (int) $ziel['id'],
				)
			)
		),
		esc_html__( 'Richtung tauschen', 'lsg-bestenliste' )
	);

	/* ---- Ergebnisse ---- */
	$zeilen = array();
	foreach ( $plan['best_umhaengen'] as $r ) {
		$zeilen[] = array(
			lsg_bl_format_date( $r['date'] ),
			lsg_bl_distance_label( $r['distance'] ),
			$r['time'],
			$r['town'],
			$r['ak'] === $r['ak_neu'] ? $r['ak'] : $r['ak'] . ' → ' . $r['ak_neu'],
		);
	}
	$kopf = array(
		__( 'Datum', 'lsg-bestenliste' ),
		__( 'Distanz', 'lsg-bestenliste' ),
		__( 'Leistung', 'lsg-bestenliste' ),
		__( 'Ort', 'lsg-bestenliste' ),
		__( 'Altersklasse', 'lsg-bestenliste' ),
	);
	/* translators: %d: Anzahl */
	lsg_bl_merge_tabelle( sprintf( __( 'Ergebnisse, die umgehängt werden (%d)', 'lsg-bestenliste' ), count( $zeilen ) ), $kopf, $zeilen );

	$zeilen = array();
	foreach ( $plan['best_loeschen'] as $r ) {
		$zeilen[] = array(
			lsg_bl_format_date( $r['date'] ),
			lsg_bl_distance_label( $r['distance'] ),
			$r['time'],
			$r['town'],
			$r['ak'],
			'#' . (int) $r['athletes_id'],
			$r['bleibt'],
		);
	}
	lsg_bl_merge_tabelle(
		/* translators: %d: Anzahl */
		sprintf( __( 'Konflikte: Ergebnisse, die gelöscht werden (%d)', 'lsg-bestenliste' ), count( $zeilen ) ),
		array_merge( $kopf, array( __( 'steht bei', 'lsg-bestenliste' ), __( 'es bleibt', 'lsg-bestenliste' ) ) ),
		$zeilen,
		__( 'Pro Distanz und Jahr bleibt nur die beste Leistung.', 'lsg-bestenliste' )
	);

	/* ---- Gesamtsiege ---- */
	$kopf = array(
		__( 'Datum', 'lsg-bestenliste' ),
		__( 'Veranstaltung', 'lsg-bestenliste' ),
		__( 'Ort', 'lsg-bestenliste' ),
		__( 'Distanz', 'lsg-bestenliste' ),
		__( 'Zeit', 'lsg-bestenliste' ),
	);
	$titel = array(
		/* translators: %d: Anzahl */
		'win_umhaengen' => __( 'Gesamtsiege, die umgehängt werden (%d)', 'lsg-bestenliste' ),
		/* translators: %d: Anzahl */
		'win_loeschen'  => __( 'Gesamtsiege, die doppelt sind und gelöscht werden (%d)', 'lsg-bestenliste' ),
	);
	foreach ( $titel as $was => $text ) {
		$zeilen = array();
		foreach ( $plan[ $was ] as $r ) {
			$zeilen[] = array( lsg_bl_format_date( $r['date'] ), $r['event'], $r['town'], $r['distance'], $r['time'] );
		}
		lsg_bl_merge_tabelle( sprintf( $text, count( $zeilen ) ), $kopf, $zeilen );
	}

	/* ---- Zuordnungsregeln ---- */
	$titel = array(
		/* translators: %d: Anzahl */
		'map_umhaengen' => __( 'Zuordnungsregeln, die umgestellt werden (%d)', 'lsg-bestenliste' ),
		/* translators: %d: Anzahl */
		'map_loeschen'  => __( 'Zuordnungsregeln, die doppelt sind und gelöscht werden (%d)', 'lsg-bestenliste' ),
	);
	foreach ( $titel as $was => $text ) {
		$zeilen = array();
		foreach ( $plan[ $was ] as $r ) {
			$zeilen[] = array( '#' . (int) $r['id'], lsg_bl_regel_text( $r ) );
		}
		lsg_bl_merge_tabelle(
			sprintf( $text, count( $zeilen ) ),
			array( __( 'Nummer', 'lsg-bestenliste' ), __( 'Regel', 'lsg-bestenliste' ) ),
			$zeilen
		);
	}
	foreach ( $plan['kollisionen'] as $regel_id => $andere ) {
		lsg_bl_admin_notice(
			'warning',
			sprintf(
				/* translators: 1: id der Regel, 2: Liste der IDs */
				__( 'Regel #%1$d kollidiert mit #%2$s für einen anderen Sportler. Beim Import bleiben solche Zeilen unzugeordnet – bitte unter „Zuordnungen" eine der Regeln abschalten.', 'lsg-bestenliste' ),
				(int) $regel_id,
				implode( ', #', $andere )
			)
		);
	}

	/* ---- Bestätigen ---- */
	printf( '<form method="post" action="%s">', esc_url( admin_url( 'admin-post.php' ) ) );
	wp_nonce_field( 'lsg_bl_athlet_merge' );
	echo '<input type="hidden" name="action" value="lsg_bl_athlet_merge">';
	printf( '<input type="hidden" name="id" value="%d">', (int) $ziel['id'] );
	printf( '<input type="hidden" name="dublette" value="%d">', (int) $quelle['id'] );
	printf( '<input type="hidden" name="stand" value="%s">', esc_attr( lsg_bl_vorschau_stand( $plan ) ) );

	lsg_bl_athlet_regel_block( $plan['regel'], $vorhaken );

	printf(
		'<p class="lsg-bl-loeschen-hinweis">%s</p>',
		esc_html(
			sprintf(
				/* translators: 1: Name, Vorname (Jahrgang), 2: id */
				__( '%1$s (#%2$d) wird danach gelöscht. Rückgängig geht das hier nicht; alle gelöschten Datensätze stehen vollständig im Import-Log.', 'lsg-bestenliste' ),
				lsg_bl_athlet_label( $quelle ),
				(int) $quelle['id']
			)
		)
	);
	printf(
		'<p><button class="button button-primary">%1$s</button> <a class="button" href="%2$s">%3$s</a> <a class="button" href="%4$s">%5$s</a></p>',
		esc_html__( 'Zusammenführen', 'lsg-bestenliste' ),
		esc_url( lsg_bl_athlet_url( array( 'action' => 'merge', 'id' => (int) $ziel['id'] ) ) ),
		esc_html__( 'Andere Dublette wählen', 'lsg-bestenliste' ),
		esc_url( lsg_bl_athlet_url( array( 'action' => 'edit', 'id' => (int) $ziel['id'] ) ) ),
		esc_html__( 'Abbrechen', 'lsg-bestenliste' )
	);
	echo '</form>';
}

/**
 * Eine Tabelle der Vorschau. Ohne Zeilen erscheint nichts.
 *
 * @param string   $titel   Überschrift, darf leer sein.
 * @param string[] $kopf    Spaltenköpfe.
 * @param array[]  $zeilen  Zellen je Zeile, Klartext.
 * @param string   $hinweis Satz unter der Überschrift.
 * @return void
 */
function lsg_bl_merge_tabelle( $titel, array $kopf, array $zeilen, $hinweis = '' ) {
	if ( ! $zeilen ) {
		return;
	}
	if ( '' !== $titel ) {
		printf( '<h2>%s</h2>', esc_html( $titel ) );
	}
	if ( '' !== $hinweis ) {
		printf( '<p class="description">%s</p>', esc_html( $hinweis ) );
	}

	echo '<table class="widefat striped lsg-bl-aktabelle lsg-bl-mergetabelle"><thead><tr>';
	foreach ( $kopf as $k ) {
		printf( '<th>%s</th>', esc_html( $k ) );
	}
	echo '</tr></thead><tbody>';
	foreach ( $zeilen as $z ) {
		echo '<tr>';
		foreach ( $z as $zelle ) {
			printf( '<td>%s</td>', esc_html( (string) $zelle ) );
		}
		echo '</tr>';
	}
	echo '</tbody></table>';
}
