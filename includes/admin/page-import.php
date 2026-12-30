<?php
/**
 * Admin-Seite „Ergebnis-Import" – der Assistent aus Plan, Abschnitt 6.
 *
 *   Schritt 1   URL eingeben          →  Adapter automatisch erkennen
 *   Schritt 2   Wettbewerb wählen     →  ggf. Ergebnisliste wählen
 *   Schritt 3   Distanz, Datum, Ort   →  Button „Parsen"
 *                                     →  P1 lesen  →  P2 LSG filtern
 *
 * Der Ablauf ist ein Assistent mit *sichtbarem* Zwischenstand: nach jedem
 * Schritt steht auf der Seite, was erkannt bzw. geladen wurde. Kein
 * „Blackbox-Button".
 *
 * ⚠ Progressive Enhancement (Plan 6.9): die drei Schritte funktionieren als
 * normale Formular-Roundtrips über `admin-post.php`. Der Stand des
 * Assistenten steht in der Query, nicht in einer Session – dann funktioniert
 * Browser-Zurück, ein Zwischenstand ist verlinkbar, und ein abgebrochener
 * Import hinterlässt nichts außer einem ablaufenden Transient. Das
 * `static/js/admin-import.js` macht daraus später (M6) einen Ablauf ohne
 * Reload.
 *
 * ⚠ Capability, Nonce und `check_admin_referer()` stehen in JEDEM Handler,
 * nicht nur beim Rendern des Menüs: `add_menu_page()` versteckt den Eintrag,
 * schützt aber keinen Endpunkt.
 *
 * @package lsg-bestenliste
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* -------------------------------------------------------------------------
 * Menü
 * ---------------------------------------------------------------------- */

/**
 * Das Icon des Menüpunkts: eine eigene Läufer-Silhouette (static/icons/menu-icon.svg)
 * statt des generischen Dashicons „chart-line" – das hatte mit „Bestenliste"
 * nur die Assoziation Diagramm gemein, nichts Eigenes.
 *
 * ⚠ Bewusst mit fest eingefaerbtem fill="#fff" (Vorgabe: die Ruhestellung
 * soll weiss sein), NICHT mit fill="black". Ein Base64-SVG mit fill="black"
 * wird von WordPress zwar automatisch passend zum Admin-Farbschema eingefaerbt
 * – aber per JavaScript (wp-admin/js/svg-painter.js), das erst nach dem Laden
 * faerbt. Bis dahin steht das Icon schwarz da, sichtbar als kurzes Aufblitzen
 * bei jedem Seitenaufruf. Mit fester Farbe entfaellt dieser Schritt komplett:
 * das Icon stimmt vom ersten Frame an. Preis dafuer: es passt sich nicht an
 * exotische Admin-Farbschemata an (Ectoplasma, Midnight, ...) – bei der
 * dunklen Standard-Sidebar faellt das nicht auf.
 *
 * Fehlt die Datei (Auslieferung ohne static/), faellt die Funktion auf den
 * alten Dashicon zurueck, statt einen fehlerhaften Menüpunkt zu zeigen.
 *
 * @return string Data-URI oder Dashicon-Klasse.
 */
function lsg_bl_admin_menu_icon() {
	$datei = LSG_BL_PATH . 'static/icons/menu-icon.svg';
	$svg   = is_readable( $datei ) ? file_get_contents( $datei ) : false;

	if ( ! $svg ) {
		return 'dashicons-chart-line';
	}

	return 'data:image/svg+xml;base64,' . base64_encode( $svg );
}

/**
 * Ein Top-Level-Menü, das später die weiteren Pflege-Oberflächen aufnimmt
 * (Import-Log, Zuordnungen, Bestenliste – Plan 6.2).
 *
 * Eingetragen wird nur, was es schon gibt: ein Menüpunkt, der auf eine leere
 * Seite zeigt, ist schlimmer als keiner.
 *
 * @return void
 */
function lsg_bl_admin_menu() {
	$hook = add_menu_page(
		__( 'LSG Bestenliste', 'lsg-bestenliste' ),
		__( 'LSG Bestenliste', 'lsg-bestenliste' ),
		LSG_BL_CAP,
		'lsg-bestenliste',
		'lsg_bl_admin_import_page',
		lsg_bl_admin_menu_icon(),
		58
	);

	add_submenu_page(
		'lsg-bestenliste',
		__( 'Ergebnis-Import', 'lsg-bestenliste' ),
		__( 'Ergebnis-Import', 'lsg-bestenliste' ),
		LSG_BL_CAP,
		'lsg-bestenliste',            // gleicher Slug: kein Doppeleintrag
		'lsg_bl_admin_import_page'
	);

	$hook_log = add_submenu_page(
		'lsg-bestenliste',
		__( 'Import-Log', 'lsg-bestenliste' ),
		__( 'Import-Log', 'lsg-bestenliste' ),
		LSG_BL_CAP,
		'lsg-bestenliste-log',
		'lsg_bl_admin_log_page'
	);

	// Reihenfolge laut Plan 6.2: Ergebnis-Import, Import-Log, Zuordnungen,
	// Bestenliste – alle vier "jetzt". Dahinter die beiden aus Phase 4:
	// "Sportler" (Abschnitt 11, M7) und "Gesamtsiege" (Abschnitt 12, M8).
	$hook_map = add_submenu_page(
		'lsg-bestenliste',
		__( 'Zuordnungen', 'lsg-bestenliste' ),
		__( 'Zuordnungen', 'lsg-bestenliste' ),
		LSG_BL_CAP,
		'lsg-bestenliste-map',
		'lsg_bl_admin_map_page'
	);

	$hook_best = add_submenu_page(
		'lsg-bestenliste',
		__( 'Bestenliste', 'lsg-bestenliste' ),
		__( 'Bestenliste', 'lsg-bestenliste' ),
		LSG_BL_CAP,
		'lsg-bestenliste-best',
		'lsg_bl_admin_best_page'
	);

	$hook_athlet = add_submenu_page(
		'lsg-bestenliste',
		__( 'Sportler', 'lsg-bestenliste' ),
		__( 'Sportler', 'lsg-bestenliste' ),
		LSG_BL_CAP,
		'lsg-bestenliste-athleten',
		'lsg_bl_admin_athlet_page'
	);

	$GLOBALS['lsg_bl_import_hook'] = $hook;
	$GLOBALS['lsg_bl_log_hook']    = $hook_log;
	$GLOBALS['lsg_bl_map_hook']    = $hook_map;
	$GLOBALS['lsg_bl_best_hook']   = $hook_best;
	$hook_win = add_submenu_page(
		'lsg-bestenliste',
		__( 'Gesamtsiege', 'lsg-bestenliste' ),
		__( 'Gesamtsiege', 'lsg-bestenliste' ),
		LSG_BL_CAP,
		'lsg-bestenliste-win',
		'lsg_bl_admin_win_page'
	);

	$GLOBALS['lsg_bl_athlet_hook'] = $hook_athlet;
	$GLOBALS['lsg_bl_win_hook']    = $hook_win;
}
add_action( 'admin_menu', 'lsg_bl_admin_menu' );

/**
 * Assets nur auf dieser Seite laden.
 *
 * @param string $hook Aktueller Admin-Hook.
 * @return void
 */
function lsg_bl_admin_assets( $hook ) {
	$eigene = array_filter(
		array(
			isset( $GLOBALS['lsg_bl_import_hook'] ) ? $GLOBALS['lsg_bl_import_hook'] : '',
			isset( $GLOBALS['lsg_bl_log_hook'] ) ? $GLOBALS['lsg_bl_log_hook'] : '',
			isset( $GLOBALS['lsg_bl_map_hook'] ) ? $GLOBALS['lsg_bl_map_hook'] : '',
			isset( $GLOBALS['lsg_bl_best_hook'] ) ? $GLOBALS['lsg_bl_best_hook'] : '',
			isset( $GLOBALS['lsg_bl_athlet_hook'] ) ? $GLOBALS['lsg_bl_athlet_hook'] : '',
			isset( $GLOBALS['lsg_bl_win_hook'] ) ? $GLOBALS['lsg_bl_win_hook'] : '',
		)
	);
	if ( ! in_array( $hook, $eigene, true ) ) {
		return;
	}

	wp_enqueue_style(
		'lsg-bestenliste-admin',
		LSG_BL_URL . 'static/css/admin.css',
		array(),
		LSG_BL_VERSION
	);

	/*
	 * Das Suchfeld vor jedem Sportler-Select. Als einziges Skript braucht es
	 * jQuery UI: das Autocomplete liegt WordPress ohnehin bei. Auf Seiten ohne
	 * Sportler-Select tut es nichts.
	 */
	wp_enqueue_script(
		'lsg-bestenliste-admin-athletwahl',
		LSG_BL_URL . 'static/js/admin-athletwahl.js',
		array( 'jquery-ui-autocomplete' ),
		LSG_BL_VERSION,
		true
	);
	wp_localize_script(
		'lsg-bestenliste-admin-athletwahl',
		'lsgAthletwahl',
		array(
			'platzhalter' => __( 'Name oder Jahrgang suchen', 'lsg-bestenliste' ),
			'ehemalig'    => __( 'ehemalig', 'lsg-bestenliste' ),
			'keine'       => __( 'Kein Sportler gefunden', 'lsg-bestenliste' ),
			'waehlen'     => __( 'Bitte einen Sportler aus der Liste wählen.', 'lsg-bestenliste' ),
		)
	);

	/*
	 * Die beiden Skripte sind Zugaben, keine Voraussetzungen (Plan 6.9): sie
	 * hängen sich an fertige Formulare, die ohne sie vollständig funktionieren.
	 * Deshalb auch keine Abhängigkeit auf jQuery und kein Build-Schritt – zwei
	 * Dateien in reinem Browser-JavaScript, wie das Frontend-Script.
	 */
	if ( isset( $GLOBALS['lsg_bl_import_hook'] ) && $hook === $GLOBALS['lsg_bl_import_hook'] ) {
		wp_enqueue_script(
			'lsg-bestenliste-admin-import',
			LSG_BL_URL . 'static/js/admin-import.js',
			array(),
			LSG_BL_VERSION,
			true
		);
		wp_localize_script(
			'lsg-bestenliste-admin-import',
			'lsgImportConfig',
			array(
				'restUrl'   => esc_url_raw( rest_url( 'lsg/v1/import/' ) ),
				'nonce'     => wp_create_nonce( 'wp_rest' ),
				'zustaende' => lsg_bl_import_zustaende(),
				'texte'     => array(
					// Dieselben zwei Formulierungen wie im PHP-Rendering der
					// Portalwahl (lsg_bl_import_schritt1()) – dort setzt ein
					// voller Seitenaufbau die Beschriftung der Option
					// „automatisch“ neu, hier tut es dieses Skript nach dem
					// AJAX-Schritt „erkennen“, ohne die Auswahl selbst
					// anzufassen (Plan 6.9: die Portalwahl ist Eingabe des
					// Menschen, sie wird nicht neu gerendert).
					'automatisch'         => __( 'automatisch', 'lsg-bestenliste' ),
					/* translators: %s: Portalname */
					'automatischErkannt'  => __( 'automatisch (erkannt: %s)', 'lsg-bestenliste' ),
					'alleWaehlen'   => __( 'Alle auswählen', 'lsg-bestenliste' ),
					/* translators: %d: Anzahl */
					'uebernehmen1'  => __( '%d Ergebnis übernehmen', 'lsg-bestenliste' ),
					/* translators: %d: Anzahl */
					'uebernehmenN'  => __( '%d Ergebnisse übernehmen', 'lsg-bestenliste' ),
					'alle'          => __( 'Alle', 'lsg-bestenliste' ),
					'keinTreffer'   => __( 'Kein Ergebnis mit diesem Status.', 'lsg-bestenliste' ),
					'netzfehler'    => __( 'Die Anfrage kam nicht durch. Bitte noch einmal versuchen – oder den Knopf benutzen, dann lädt die Seite neu.', 'lsg-bestenliste' ),
				),
			)
		);
	}

	if ( isset( $GLOBALS['lsg_bl_best_hook'] ) && $hook === $GLOBALS['lsg_bl_best_hook'] ) {
		wp_enqueue_script(
			'lsg-bestenliste-admin-best',
			LSG_BL_URL . 'static/js/admin-best.js',
			array(),
			LSG_BL_VERSION,
			true
		);
		wp_localize_script(
			'lsg-bestenliste-admin-best',
			'lsgBestConfig',
			array(
				// Welche Distanz welches Feld verlangt, entscheidet weiterhin
				// lsg_bl_leistung_feld() – hier steht nur, was sie liefert.
				'felder' => lsg_bl_leistung_felder_js(),
			)
		);
	}
}
add_action( 'admin_enqueue_scripts', 'lsg_bl_admin_assets' );

/* -------------------------------------------------------------------------
 * Hilfsfunktionen der Seite
 * ---------------------------------------------------------------------- */

/**
 * URL der Import-Seite mit Zustand in der Query.
 *
 * @param array $args Zusätzliche Query-Parameter. Leere Werte fallen raus.
 * @return string
 */
function lsg_bl_import_url( array $args = array() ) {
	$args = array_filter(
		$args,
		function ( $v ) {
			return '' !== $v && null !== $v;
		}
	);
	$args['page'] = 'lsg-bestenliste';

	// add_query_arg() escaped selbst nichts (WP-Kernverhalten) – ein rohes
	// '#' in der eingegebenen URL (race result: #2_B45FAB) würde sonst als
	// Fragment-Trenner wirken und alles danach (adapter, page, ...) vom
	// Request abschneiden. Deshalb hier selbst kodieren.
	$args = array_map( 'rawurlencode', $args );

	return add_query_arg( $args, admin_url( 'admin.php' ) );
}

/**
 * Eine Meldung für den nächsten Seitenaufruf hinterlegen.
 *
 * Über einen kurzlebigen Transient statt über die URL: Klartext-Meldungen
 * sind lang, und eine Fehlermeldung in der Adresszeile lädt zum Verfälschen
 * ein.
 *
 * @param string $typ  'error' | 'success' | 'warning' | 'info'.
 * @param string $text Klartext.
 * @return void
 */
function lsg_bl_admin_notice_setzen( $typ, $text ) {
	set_transient(
		'lsg_bl_notice_' . get_current_user_id(),
		array(
			'typ'  => $typ,
			'text' => $text,
		),
		2 * MINUTE_IN_SECONDS
	);
}

/**
 * Die hinterlegte Meldung holen und löschen.
 *
 * @return array{typ:string,text:string}|null
 */
function lsg_bl_admin_notice_holen() {
	$key = 'lsg_bl_notice_' . get_current_user_id();
	$n   = get_transient( $key );
	if ( ! is_array( $n ) || empty( $n['text'] ) ) {
		return null;
	}
	delete_transient( $key );
	return $n;
}

/**
 * Eine Notice ausgeben.
 *
 * ⚠ Immer mit `inline`. Ohne diese Klasse holt `wp-admin/js/common.js` jede
 * Notice beim Laden aus ihrem Elternelement heraus und hängt sie direkt hinter
 * die `<h1>` – gedacht als Aufräumen für Plugins, die ihre Meldungen irgendwo
 * ausgeben. Hier hätte es zwei Folgen: der Behälter `#lsg-bl-notices` wäre
 * nach dem Laden leer, und der Weg ohne Reload (M6) tauschte einen leeren
 * Behälter aus, während die alte Meldung daneben stehen bliebe. Optisch ändert
 * `inline` fast nichts – der Behälter steht ohnehin gleich hinter der `<h1>`.
 *
 * @param string $typ  'error' | 'success' | 'warning' | 'info'.
 * @param string $text Klartext (wird escaped).
 * @return void
 */
function lsg_bl_admin_notice( $typ, $text ) {
	printf(
		'<div class="notice notice-%1$s inline"><p>%2$s</p></div>',
		esc_attr( $typ ),
		esc_html( $text )
	);
}

/* -------------------------------------------------------------------------
 * Formular-Handler
 * ---------------------------------------------------------------------- */

/**
 * Der eine Handler für alle drei Schritte.
 *
 * POST → Redirect → GET: der Seitenzustand steht danach vollständig in der
 * Query, und ein Reload wiederholt keinen Abruf.
 *
 * @return void
 */
function lsg_bl_admin_import_post() {
	if ( ! current_user_can( LSG_BL_CAP ) ) {
		wp_die( esc_html__( 'Dafür fehlt dir die Berechtigung.', 'lsg-bestenliste' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'lsg_bl_import' );

	$schritt = isset( $_POST['schritt'] ) ? sanitize_key( wp_unslash( $_POST['schritt'] ) ) : '';

	$args = array(
		'url'     => isset( $_POST['url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['url'] ) ) ) : '',
		'adapter' => isset( $_POST['adapter'] ) ? sanitize_key( wp_unslash( $_POST['adapter'] ) ) : '',
		'contest' => isset( $_POST['contest'] ) ? sanitize_text_field( wp_unslash( $_POST['contest'] ) ) : '',
		'list'    => isset( $_POST['list'] ) ? sanitize_text_field( wp_unslash( $_POST['list'] ) ) : '',
		'distanz' => isset( $_POST['distanz'] ) ? sanitize_text_field( wp_unslash( $_POST['distanz'] ) ) : '',
		'datum'   => isset( $_POST['datum'] ) ? sanitize_text_field( wp_unslash( $_POST['datum'] ) ) : '',
		'ort'     => isset( $_POST['ort'] ) ? sanitize_text_field( wp_unslash( $_POST['ort'] ) ) : '',
	);

	// Textfeld-Fallback: TT.MM.JJJJ, damit die Seite ohne den
	// Datepicker bedienbar bleibt (Plan 6.5.1, 6.9).
	$args['datum'] = lsg_bl_datum_eingabe_lesen( $args['datum'] );

	// Schritt 1 setzt die Auswahl zurück – eine neue URL hat mit dem alten
	// Wettbewerb nichts zu tun.
	if ( 'pruefen' === $schritt ) {
		$args['contest'] = '';
		$args['list']    = '';
		$args['distanz'] = '';
		$args['datum']   = '';
		$args['ort']     = '';
	}

	if ( 'parsen' !== $schritt ) {
		wp_safe_redirect( lsg_bl_import_url( $args ) );
		exit;
	}

	/* ---- Schritt 3: parsen ---- */

	if ( '' === $args['contest'] ) {
		lsg_bl_admin_notice_setzen( 'error', __( 'Bitte zuerst einen Wettbewerb wählen.', 'lsg-bestenliste' ) );
		wp_safe_redirect( lsg_bl_import_url( $args ) );
		exit;
	}

	$adapter_cls = lsg_bl_adapter_waehlen( $args['url'], $args['adapter'] );
	if ( ! $adapter_cls ) {
		lsg_bl_admin_notice_setzen( 'error', __( 'Für diese Adresse gibt es noch keinen Adapter.', 'lsg-bestenliste' ) );
		wp_safe_redirect( lsg_bl_import_url( $args ) );
		exit;
	}

	try {
		$ergebnis = lsg_bl_parsen(
			array(
				'adapter_cls' => $adapter_cls,
				'url'         => $args['url'],
				'contest_id'  => $args['contest'],
				'list_id'     => $args['list'],
				'distanz'     => $args['distanz'],
				'datum'       => $args['datum'],
				'ort'         => $args['ort'],
			)
		);
	} catch ( LSG_BL_Quelle_Exception $e ) {
		lsg_bl_admin_notice_setzen( 'error', $e->getMessage() );
		wp_safe_redirect( lsg_bl_import_url( $args ) );
		exit;
	}

	$args['token'] = $ergebnis['token'];
	wp_safe_redirect( lsg_bl_import_url( $args ) );
	exit;
}
add_action( 'admin_post_lsg_bl_import', 'lsg_bl_admin_import_post' );

/**
 * Die angehakten Zeilen übernehmen.
 *
 * ⚠ Der Client schickt Zeilenindizes, keine Daten. Athlet, Zeit, Distanz,
 * Datum und Status kommen ausschließlich aus dem Parse-Transient, den der
 * Server selbst geschrieben hat – sonst wäre die Route mit einer Capability,
 * die jeder angemeldete Benutzer hat, ein freier Schreibzugriff auf
 * `lsg_best` (Plan 6.10).
 *
 * @return void
 */
function lsg_bl_admin_uebernehmen_post() {
	if ( ! current_user_can( LSG_BL_CAP ) ) {
		wp_die( esc_html__( 'Dafür fehlt dir die Berechtigung.', 'lsg-bestenliste' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'lsg_bl_uebernehmen' );

	$args = array(
		'url'     => isset( $_POST['url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['url'] ) ) ) : '',
		'adapter' => isset( $_POST['adapter'] ) ? sanitize_key( wp_unslash( $_POST['adapter'] ) ) : '',
		'contest' => isset( $_POST['contest'] ) ? sanitize_text_field( wp_unslash( $_POST['contest'] ) ) : '',
		'list'    => isset( $_POST['list'] ) ? sanitize_text_field( wp_unslash( $_POST['list'] ) ) : '',
		'distanz' => isset( $_POST['distanz'] ) ? sanitize_text_field( wp_unslash( $_POST['distanz'] ) ) : '',
		'datum'   => isset( $_POST['datum'] ) ? sanitize_text_field( wp_unslash( $_POST['datum'] ) ) : '',
		'ort'     => isset( $_POST['ort'] ) ? sanitize_text_field( wp_unslash( $_POST['ort'] ) ) : '',
		'token'   => isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '',
	);

	$auswahl = array();
	if ( isset( $_POST['zeilen'] ) && is_array( $_POST['zeilen'] ) ) {
		foreach ( wp_unslash( $_POST['zeilen'] ) as $i ) {
			$auswahl[] = (int) $i;
		}
	}

	try {
		$ergebnis = lsg_bl_uebernehmen( $args['token'], $auswahl );
	} catch ( LSG_BL_Quelle_Exception $e ) {
		lsg_bl_admin_notice_setzen( 'error', $e->getMessage() );
		wp_safe_redirect( lsg_bl_import_url( $args ) );
		exit;
	}

	$teile = array();
	if ( $ergebnis['angelegt'] > 0 ) {
		/* translators: %d: Anzahl */
		$teile[] = sprintf( _n( '%d angelegt', '%d angelegt', $ergebnis['angelegt'], 'lsg-bestenliste' ), $ergebnis['angelegt'] );
	}
	if ( $ergebnis['aktualisiert'] > 0 ) {
		/* translators: %d: Anzahl */
		$teile[] = sprintf( _n( '%d aktualisiert', '%d aktualisiert', $ergebnis['aktualisiert'], 'lsg-bestenliste' ), $ergebnis['aktualisiert'] );
	}
	if ( $ergebnis['uebersprungen'] > 0 ) {
		/* translators: %d: Anzahl */
		$teile[] = sprintf( _n( '%d übersprungen', '%d übersprungen', $ergebnis['uebersprungen'], 'lsg-bestenliste' ), $ergebnis['uebersprungen'] );
	}
	if ( $ergebnis['konflikte'] > 0 ) {
		/* translators: %d: Anzahl */
		$teile[] = sprintf( _n( '%d Konflikt', '%d Konflikte', $ergebnis['konflikte'], 'lsg-bestenliste' ), $ergebnis['konflikte'] );
	}
	if ( $ergebnis['fehler'] > 0 ) {
		/* translators: %d: Anzahl */
		$teile[] = sprintf( _n( '%d Fehler', '%d Fehler', $ergebnis['fehler'], 'lsg-bestenliste' ), $ergebnis['fehler'] );
	}

	$typ = 'success';
	if ( $ergebnis['fehler'] > 0 ) {
		$typ = 'error';
	} elseif ( $ergebnis['konflikte'] > 0 ) {
		$typ = 'warning';
	}

	lsg_bl_admin_notice_setzen(
		$typ,
		$teile
			? implode( ', ', $teile ) . '.'
			: __( 'Es war nichts zu übernehmen.', 'lsg-bestenliste' )
	);

	wp_safe_redirect( lsg_bl_import_url( $args ) );
	exit;
}
add_action( 'admin_post_lsg_bl_uebernehmen', 'lsg_bl_admin_uebernehmen_post' );

/**
 * Datumseingabe lesen: ISO aus `<input type="date">` oder TT.MM.JJJJ aus dem
 * Textfeld-Fallback.
 *
 * ⚠ Ein unvollständiges Datum wird NICHT ergänzt – kein stiller 1. Januar
 * (Plan 6.5.1). Was hier nicht als vollständiges Datum ankommt, kommt als
 * leerer String zurück und hält den Parsen-Button gesperrt.
 *
 * @param string $eingabe Rohwert.
 * @return string 'JJJJ-MM-TT' oder ''.
 */
function lsg_bl_datum_eingabe_lesen( $eingabe ) {
	$eingabe = trim( (string) $eingabe );
	if ( '' === $eingabe ) {
		return '';
	}

	if ( preg_match( '/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $eingabe, $m ) ) {
		if ( checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return sprintf( '%04d-%02d-%02d', (int) $m[1], (int) $m[2], (int) $m[3] );
		}
		return '';
	}

	if ( preg_match( '/^(\d{1,2})\.\s*(\d{1,2})\.\s*(\d{4})$/', $eingabe, $m ) ) {
		if ( checkdate( (int) $m[2], (int) $m[1], (int) $m[3] ) ) {
			return sprintf( '%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1] );
		}
	}

	return '';
}

/**
 * Welcher Adapter ist zuständig – automatisch erkannt oder von Hand gewählt?
 *
 * Die manuelle Übersteuerung ist nötig, wenn ein Portal seine URL-Struktur
 * ändert oder ein neuer Adapter dieselbe Domain bedient (Plan 6.3).
 *
 * @param string $url     Eingegebene URL.
 * @param string $gewaehlt Adapter-Schlüssel oder '' für automatisch.
 * @return string|null Klassenname.
 */
function lsg_bl_adapter_waehlen( $url, $gewaehlt = '' ) {
	if ( '' !== $gewaehlt && 'auto' !== $gewaehlt ) {
		$cls = lsg_bl_adapter_nach_key( $gewaehlt );
		if ( $cls ) {
			return $cls;
		}
	}
	return lsg_bl_adapter_fuer_url( $url );
}

/* -------------------------------------------------------------------------
 * Die Seite
 * ---------------------------------------------------------------------- */

/**
 * Den vollständigen Zustand der Seite aus rohen Eingabewerten berechnen.
 *
 * ⚠ Die EINE Wahrheit für beide Eingänge: die Admin-Seite liest `$_GET`, die
 * REST-Schicht (Plan 6.10) liest die Request-Parameter – gerechnet wird hier,
 * ein Mal. Sonst hätte der Weg ohne Reload eine eigene Vorstellung davon,
 * welche Vorschau noch gilt und welcher Zustand angezeigt gehört, und die
 * beiden Vorstellungen liefen auseinander, sobald eine von beiden gepflegt
 * wird.
 *
 * ⚠ `isset()` auf `distanz`, `datum` und `ort` ist bedeutungstragend: „noch
 * nicht angefasst" wird vorbelegt, „bewusst geleert" nicht. Deshalb nimmt die
 * Funktion das Roh-Array entgegen und nicht neun Einzelparameter – ein
 * Standardwert `''` könnte den Unterschied nicht tragen.
 *
 * Was hier NICHT passiert: die nonce-gesicherten GET-Aktionen (neu laden,
 * Alias setzen, Alias entfernen). Die hängen an Links, nicht am Zustand, und
 * bleiben in der Seite.
 *
 * @param array $roh url, adapter, contest, list, distanz, datum, ort, token,
 *                   filter – jeweils roh und bereits ohne Slashes.
 * @return array{w:array,adapter_cls:?string,erkannt_cls:?string,disc:?array,
 *               vorbelegung:?array,vorschau:?array,zustand:string,
 *               fehler:string,hinweise:array}
 */
function lsg_bl_import_ansicht( array $roh ) {
	$url       = isset( $roh['url'] ) ? esc_url_raw( trim( (string) $roh['url'] ) ) : '';
	$adapter_w = isset( $roh['adapter'] ) ? sanitize_key( (string) $roh['adapter'] ) : '';
	$contest   = isset( $roh['contest'] ) ? sanitize_text_field( (string) $roh['contest'] ) : '';
	$list      = isset( $roh['list'] ) ? sanitize_text_field( (string) $roh['list'] ) : '';
	$distanz   = isset( $roh['distanz'] ) ? sanitize_text_field( (string) $roh['distanz'] ) : '';
	$datum     = isset( $roh['datum'] ) ? sanitize_text_field( (string) $roh['datum'] ) : '';
	$ort       = isset( $roh['ort'] ) ? sanitize_text_field( (string) $roh['ort'] ) : '';
	$token     = isset( $roh['token'] ) ? sanitize_text_field( (string) $roh['token'] ) : '';
	$filter    = isset( $roh['filter'] ) ? sanitize_key( (string) $roh['filter'] ) : '';

	$fehler   = '';
	$disc     = null;
	$vorschau = null;
	$hinweise = array();

	$adapter_cls = ( '' !== $url ) ? lsg_bl_adapter_waehlen( $url, $adapter_w ) : null;
	$erkannt_cls = ( '' !== $url ) ? lsg_bl_adapter_fuer_url( $url ) : null;

	/* ---- Discovery ---- */

	if ( '' !== $url && $adapter_cls ) {
		try {
			$disc = lsg_bl_discovery( $adapter_cls, $url );
		} catch ( LSG_BL_Quelle_Exception $e ) {
			$fehler = $e->getMessage();
		} catch ( Exception $e ) {
			$fehler = __( 'Die Quelle ließ sich nicht auswerten: ', 'lsg-bestenliste' ) . $e->getMessage();
		}
	}

	// Vorauswahl aus der URL, wenn der Mensch noch nichts gewählt hat.
	if ( $disc && '' === $contest && '' !== $disc['contest_id'] ) {
		$contest = $disc['contest_id'];
		if ( '' === $list ) {
			$list = $disc['list_id'];
		}
	}

	/* ---- Vorbelegung der drei Felder ---- */

	$vorbelegung = null;
	if ( $disc && '' !== $contest ) {
		$vorbelegung = lsg_bl_import_vorbelegung( $disc, $contest );

		// Nur vorbelegen, was der Mensch nicht selbst gesetzt hat. Der
		// Unterschied zwischen „noch nicht angefasst" und „bewusst geleert"
		// steht im Roh-Array: fasst jemand das Feld an, ist der Schlüssel da.
		if ( ! isset( $roh['distanz'] ) ) {
			$distanz = $vorbelegung['distanz'];
		}
		if ( ! isset( $roh['datum'] ) ) {
			$datum = $vorbelegung['datum'];
		}
		if ( ! isset( $roh['ort'] ) ) {
			$ort = $vorbelegung['ort'];
		}

		// Eine einzige Liste ist keine Wahl – Wert implizit setzen.
		$listen = lsg_bl_contest_listen( $disc, $contest );
		if ( 1 === count( $listen ) ) {
			$list = $listen[0]['id'];
		} elseif ( $listen && '' === $list ) {
			$list = $listen[0]['id'];
		} elseif ( $listen && ! lsg_bl_contest_liste( $disc, $contest, $list ) ) {
			// Wechsel des Wettbewerbs: alte Auswahl verwerfen, statt einen
			// Geisterwert mitzuschleppen (Plan 6.4).
			$list = $listen[0]['id'];
		}
	}

	/* ---- Vorschau aus dem Transient ---- */

	if ( '' !== $token && $disc ) {
		$daten = lsg_bl_parse_holen( $token );
		if ( ! $daten ) {
			$hinweise[] = array( 'warning', __( 'Die Vorschau ist abgelaufen. Bitte erneut parsen.', 'lsg-bestenliste' ) );
			$token      = '';
		} else {
			$passt = lsg_bl_parse_passt(
				$daten,
				array(
					'adapter'    => $disc['adapter'],
					'event_id'   => $disc['event_id'],
					'contest_id' => $contest,
					'list_id'    => $list,
					'distanz'    => $distanz,
					'datum'      => $datum,
				)
			);
			if ( $passt ) {
				$vorschau = $daten;
				// Der Ort geht in keinen Vergleich ein und darf die Tabelle
				// nicht wegwerfen – er wird einfach nachgeführt.
				$vorschau['ort'] = $ort;
			} else {
				$hinweise[] = array(
					'warning',
					__( 'Datum oder Distanz haben sich geändert – die Vorschau passt nicht mehr dazu und wurde verworfen. Bitte erneut parsen.', 'lsg-bestenliste' ),
				);
				$token = '';
			}
		}
	}

	$zustand = lsg_bl_import_zustand(
		array(
			'url'         => $url,
			'adapter_cls' => $adapter_cls,
			'fehler'      => $fehler,
			'contest_id'  => $contest,
			'distanz'     => $distanz,
			'datum'       => $datum,
			'vorschau'    => $vorschau,
			'uebernommen' => ( $vorschau && ! empty( $vorschau['uebernommen'] ) ) ? $vorschau['uebernommen'] : null,
		)
	);

	return array(
		'w'           => array(
			'url'     => $url,
			'adapter' => $adapter_w,
			'contest' => $contest,
			'list'    => $list,
			'distanz' => $distanz,
			'datum'   => $datum,
			'ort'     => $ort,
			'token'   => $token,
			'filter'  => $filter,
		),
		'adapter_cls' => $adapter_cls,
		'erkannt_cls' => $erkannt_cls,
		'disc'        => $disc,
		'vorbelegung' => $vorbelegung,
		'vorschau'    => $vorschau,
		'zustand'     => $zustand,
		'fehler'      => $fehler,
		'hinweise'    => $hinweise,
	);
}

/**
 * Render-Callback der Seite.
 *
 * @return void
 */
function lsg_bl_admin_import_page() {
	if ( ! current_user_can( LSG_BL_CAP ) ) {
		wp_die( esc_html__( 'Dafür fehlt dir die Berechtigung.', 'lsg-bestenliste' ), '', array( 'response' => 403 ) );
	}

	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	$roh = array();
	foreach ( array( 'url', 'adapter', 'contest', 'list', 'distanz', 'datum', 'ort', 'token', 'filter' ) as $feld ) {
		if ( isset( $_GET[ $feld ] ) ) {
			$roh[ $feld ] = wp_unslash( $_GET[ $feld ] );
		}
	}
	$aktion = isset( $_GET['aktion'] ) ? sanitize_key( wp_unslash( $_GET['aktion'] ) ) : '';
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	$hinweise = array();

	/* ---- nonce-gesicherte GET-Aktionen ---- */

	if ( '' !== $aktion ) {
		$url_roh     = isset( $roh['url'] ) ? esc_url_raw( trim( (string) $roh['url'] ) ) : '';
		$adapter_roh = isset( $roh['adapter'] ) ? sanitize_key( (string) $roh['adapter'] ) : '';
		$token_roh   = isset( $roh['token'] ) ? sanitize_text_field( (string) $roh['token'] ) : '';
		$adapter_cls = ( '' !== $url_roh ) ? lsg_bl_adapter_waehlen( $url_roh, $adapter_roh ) : null;

		if ( 'neu_laden' === $aktion && $adapter_cls ) {
			check_admin_referer( 'lsg_bl_neu_laden' );
			$event_id = method_exists( $adapter_cls, 'event_id_aus_url' )
				? (string) call_user_func( array( $adapter_cls, 'event_id_aus_url' ), $url_roh )
				: '';
			lsg_bl_discovery_verwerfen( $adapter_cls, $event_id );
			lsg_bl_parse_verwerfen( $token_roh );
			$roh['token'] = '';
			$hinweise[]   = array( 'info', __( 'Die Auswahl wird frisch von der Quelle geholt.', 'lsg-bestenliste' ) );
		}

		if ( 'alias_setzen' === $aktion || 'alias_weg' === $aktion ) {
			check_admin_referer( 'alias_setzen' === $aktion ? 'lsg_bl_alias' : 'lsg_bl_alias_weg' );
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$verein = isset( $_GET['verein'] ) ? sanitize_text_field( wp_unslash( $_GET['verein'] ) ) : '';

			// Der Alias gilt nur für diese Vorschau und wird nirgends
			// gespeichert (Plan 6.5.2). Er lebt im Parse-Ergebnis – ohne das
			// gibt es nichts, wofür er gelten könnte.
			$daten = lsg_bl_parse_holen( $token_roh );
			$alt   = ( $daten && isset( $daten['aliasse'] ) ) ? (array) $daten['aliasse'] : array();
			$n     = lsg_bl_verein_normalisieren( $verein );
			$neu   = null;

			if ( ! $daten ) {
				$hinweise[] = array( 'warning', __( 'Die Vorschau ist abgelaufen. Bitte erneut parsen.', 'lsg-bestenliste' ) );
			} elseif ( 'alias_setzen' === $aktion && ( '' === $n || lsg_bl_ohne_verein_marke() === $verein ) ) {
				$hinweise[] = array(
					'error',
					__( 'Eine leere Vereinsangabe lässt sich nicht als Alias aufnehmen – sie würde jede Zeile ohne Verein übernehmen.', 'lsg-bestenliste' ),
				);
			} elseif ( 'alias_setzen' === $aktion && in_array( $n, $alt, true ) ) {
				$hinweise[] = array(
					'info',
					sprintf(
						/* translators: %s: Vereinsschreibweise */
						__( '„%s" zählt in dieser Vorschau schon als LSG Karlsruhe.', 'lsg-bestenliste' ),
						$verein
					),
				);
			} elseif ( 'alias_setzen' === $aktion ) {
				$neu = array_merge( $alt, array( $n ) );
			} elseif ( in_array( $n, $alt, true ) ) {
				$neu = array_values( array_diff( $alt, array( $n ) ) );
			}

			if ( null !== $neu ) {
				// Der Filter hat sich geändert, also gilt die Vorschau nicht
				// mehr. Sie wird gleich neu gerechnet, statt den Menschen ein
				// zweites Mal auf „Parsen" klicken zu lassen.
				try {
					$ergebnis     = lsg_bl_parsen_mit_aliassen(
						$daten,
						$neu,
						isset( $roh['ort'] ) ? sanitize_text_field( (string) $roh['ort'] ) : (string) $daten['ort'],
						$token_roh
					);
					$roh['token'] = $ergebnis['token'];
					$hinweise[]   = array(
						'success',
						sprintf(
							'alias_setzen' === $aktion
								/* translators: %s: Vereinsschreibweise */
								? __( '„%s" zählt in dieser Vorschau als LSG Karlsruhe. Gespeichert wird das nicht – beim nächsten Parsen gilt es nicht mehr.', 'lsg-bestenliste' )
								/* translators: %s: Vereinsschreibweise */
								: __( '„%s" zählt in dieser Vorschau nicht mehr als LSG Karlsruhe.', 'lsg-bestenliste' ),
							$verein
						),
					);
				} catch ( LSG_BL_Quelle_Exception $e ) {
					$hinweise[] = array( 'error', $e->getMessage() );
				}
			}
		}
	}

	$ansicht  = lsg_bl_import_ansicht( $roh );
	$hinweise = array_merge( $hinweise, $ansicht['hinweise'] );

	/* ---- Ausgabe ---- */

	echo '<div class="wrap lsg-bl-import" id="lsg-bl-import">';
	echo '<h1>' . esc_html__( 'Ergebnis-Import', 'lsg-bestenliste' ) . '</h1>';

	echo '<div id="lsg-bl-notices">';
	$notice = lsg_bl_admin_notice_holen();
	if ( $notice ) {
		lsg_bl_admin_notice( $notice['typ'], $notice['text'] );
	}
	foreach ( $hinweise as $h ) {
		lsg_bl_admin_notice( $h[0], $h[1] );
	}
	if ( '' !== $ansicht['fehler'] ) {
		lsg_bl_admin_notice( 'error', $ansicht['fehler'] );
	}
	echo '</div>';

	lsg_bl_import_zustand_anzeigen( $ansicht['zustand'] );

	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" id="lsg-bl-form">';
	echo '<input type="hidden" name="action" value="lsg_bl_import" />';
	wp_nonce_field( 'lsg_bl_import' );

	lsg_bl_import_schritt1( $ansicht['w'], $ansicht['adapter_cls'], $ansicht['erkannt_cls'], $ansicht['disc'] );
	lsg_bl_import_auswahl_block( $ansicht );

	echo '</form>';

	lsg_bl_import_vorschau_block( $ansicht );

	echo '</div>';
}

/**
 * Schritt 2 und 3 in einem austauschbaren Behälter.
 *
 * ⚠ Der Behälter steht auch dann da, wenn es nichts zu zeigen gibt: er ist
 * das Ziel, in das der Weg ohne Reload sein Fragment hängt (M6). Ein
 * Behälter, den es erst nach dem ersten Treffer gibt, wäre beim ersten
 * Treffer noch nicht da.
 *
 * @param array $a Ergebnis von lsg_bl_import_ansicht().
 * @return void
 */
function lsg_bl_import_auswahl_block( array $a ) {
	echo '<div id="lsg-bl-auswahl">';
	if ( $a['disc'] ) {
		lsg_bl_import_schritt2( $a['w'], $a['disc'] );
		lsg_bl_import_schritt3( $a['w'], $a['disc'], $a['vorbelegung'] );
	}
	echo '</div>';
}

/**
 * Die Vorschau in einem austauschbaren Behälter.
 *
 * @param array $a Ergebnis von lsg_bl_import_ansicht().
 * @return void
 */
function lsg_bl_import_vorschau_block( array $a ) {
	echo '<div id="lsg-bl-vorschau">';
	if ( $a['vorschau'] ) {
		lsg_bl_import_vorschau_anzeigen( $a['vorschau'], $a['w'] );
	}
	echo '</div>';
}

/**
 * Den aktuellen Zustand als Zeile über dem Formular zeigen.
 *
 * Ein Zustand, der nicht dargestellt ist, wird später als Bug gemeldet
 * (Plan 6.11).
 *
 * @param string $zustand Schlüssel aus lsg_bl_import_zustaende().
 * @return void
 */
function lsg_bl_import_zustand_anzeigen( $zustand ) {
	$alle = lsg_bl_import_zustaende();
	if ( ! isset( $alle[ $zustand ] ) ) {
		return;
	}
	printf(
		'<p class="lsg-bl-zustand" id="lsg-bl-zustand" data-zustand="%1$s"><span class="lsg-bl-zustand-punkt lsg-bl-zustand-%1$s"></span>%2$s</p>',
		esc_attr( $zustand ),
		esc_html( $alle[ $zustand ] )
	);
}

/**
 * Schritt 1: URL und Adapter.
 *
 * @param array       $w           Formularwerte.
 * @param string|null $adapter_cls Zuständiger Adapter.
 * @param string|null $erkannt_cls Automatisch erkannter Adapter.
 * @param array|null  $disc        Discovery-Daten.
 * @return void
 */
function lsg_bl_import_schritt1( array $w, $adapter_cls, $erkannt_cls, $disc ) {
	echo '<h2>' . esc_html__( '1. Ergebnisliste', 'lsg-bestenliste' ) . '</h2>';
	echo '<table class="form-table" role="presentation"><tbody>';

	echo '<tr><th scope="row"><label for="lsg-bl-url">' . esc_html__( 'Adresse', 'lsg-bestenliste' ) . '</label></th><td>';
	printf(
		'<input type="url" id="lsg-bl-url" name="url" value="%s" class="large-text code" placeholder="%s" />',
		esc_attr( $w['url'] ),
		esc_attr( 'https://my.raceresult.com/375768/#2_B45FAB' )
	);
	echo '<p class="description">'
		. esc_html__( 'Die Adresse der Ergebnisliste, wie sie im Browser steht. Ein angehängtes #2_B45FAB wird mitgelesen und belegt die Auswahl vor.', 'lsg-bestenliste' )
		. '</p>';
	echo '</td></tr>';

	echo '<tr><th scope="row"><label for="lsg-bl-adapter">' . esc_html__( 'Portal', 'lsg-bestenliste' ) . '</label></th><td>';
	echo '<select id="lsg-bl-adapter" name="adapter">';

	$auto_label = $erkannt_cls
		? sprintf(
			/* translators: %s: Portalname */
			__( 'automatisch (erkannt: %s)', 'lsg-bestenliste' ),
			(string) call_user_func( array( $erkannt_cls, 'label' ) )
		)
		: __( 'automatisch', 'lsg-bestenliste' );

	$auto_aktiv = ( '' === $w['adapter'] || 'auto' === $w['adapter'] );
	printf(
		'<option value="auto"%1$s>%2$s</option>',
		$auto_aktiv ? ' selected="selected"' : '',
		esc_html( $auto_label )
	);

	foreach ( lsg_bl_adapter_auswahl() as $key => $label ) {
		printf(
			'<option value="%1$s"%2$s>%3$s</option>',
			esc_attr( $key ),
			selected( $w['adapter'], $key, false ),
			esc_html( $label )
		);
	}
	echo '</select>';
	echo '<p class="description">'
		. esc_html__( 'Nur nötig, wenn ein Portal seine Adressen umgestellt hat.', 'lsg-bestenliste' )
		. '</p>';
	echo '</td></tr>';

	echo '</tbody></table>';

	lsg_bl_import_erkannt_zeile( $w, $adapter_cls, $disc );

	// ⚠ Die drei Schritte sind drei Submit-Knöpfe im EINEN Formular, alle mit
	// name="schritt" und eigenem value. Nur so geht kein Feldwert verloren,
	// wenn jemand erst das Datum tippt und dann „Parsen" drückt – und nur so
	// bleibt die Seite ohne JavaScript vollständig bedienbar (Plan 6.9).
	printf(
		'<p class="submit"><button type="submit" name="schritt" value="pruefen" id="lsg-bl-pruefen" class="button %1$s">%2$s</button><span class="spinner" id="lsg-bl-spinner-pruefen"></span></p>',
		esc_attr( $disc ? 'button-secondary' : 'button-primary' ),
		esc_html__( 'Quelle prüfen', 'lsg-bestenliste' )
	);
}

/**
 * Was die Quelle über sich preisgibt – oder warum sie unbekannt ist.
 *
 * Eigene Funktion mit eigenem Behälter, weil genau dieser Absatz sich ändert,
 * wenn die Adresse geprüft wurde: der Weg ohne Reload (M6) tauscht ihn aus,
 * ohne Schritt 1 anzufassen. Der Rest von Schritt 1 – Adressfeld und
 * Portalwahl – trägt dabei die Eingabe des Menschen und darf gerade NICHT
 * neu gerendert werden.
 *
 * @param array       $w           Formularwerte.
 * @param string|null $adapter_cls Zuständiger Adapter.
 * @param array|null  $disc        Discovery-Daten.
 * @return void
 */
function lsg_bl_import_erkannt_zeile( array $w, $adapter_cls, $disc ) {
	echo '<div id="lsg-bl-erkannt">';

	// Kein Adapter: Klartext plus Auflistung der unterstützten Portale.
	if ( '' !== $w['url'] && ! $adapter_cls ) {
		echo '<div class="notice notice-error inline"><p>'
			. esc_html__( 'Für diese Adresse gibt es noch keinen Adapter.', 'lsg-bestenliste' )
			. ' ' . esc_html__( 'Unterstützt werden derzeit:', 'lsg-bestenliste' )
			. ' ' . esc_html( implode( ', ', lsg_bl_adapter_auswahl() ) )
			. '.</p></div>';
	}

	if ( $disc ) {
		echo '<p class="lsg-bl-erkannt">';
		printf(
			/* translators: 1: Portalname, 2: Veranstaltungsname, 3: Event-ID */
			esc_html__( 'Erkannt: %1$s – %2$s (Nr. %3$s)', 'lsg-bestenliste' ),
			'<strong>' . esc_html( $disc['adapter_label'] ) . '</strong>',
			'<strong>' . esc_html( $disc['event_name'] ? $disc['event_name'] : __( 'ohne Namen', 'lsg-bestenliste' ) ) . '</strong>',
			esc_html( $disc['event_id'] )
		);
		echo ' &middot; <a href="' . esc_url(
			wp_nonce_url(
				lsg_bl_import_url( array_merge( $w, array( 'aktion' => 'neu_laden' ) ) ),
				'lsg_bl_neu_laden'
			)
		) . '">' . esc_html__( 'neu laden', 'lsg-bestenliste' ) . '</a>';
		echo '</p>';
	}

	echo '</div>';
}

/**
 * Schritt 2: Wettbewerb und Ergebnisliste.
 *
 * @param array $w    Formularwerte.
 * @param array $disc Discovery-Daten.
 * @return void
 */
function lsg_bl_import_schritt2( array $w, array $disc ) {
	echo '<h2>' . esc_html__( '2. Wettbewerb', 'lsg-bestenliste' ) . '</h2>';

	if ( ! $disc['contests'] ) {
		lsg_bl_admin_notice( 'error', __( 'Die Quelle nennt keine Wettbewerbe – die Liste ist vielleicht noch nicht veröffentlicht.', 'lsg-bestenliste' ) );
		return;
	}

	echo '<table class="form-table" role="presentation"><tbody>';

	echo '<tr><th scope="row"><label for="lsg-bl-contest">' . esc_html__( 'Wettbewerb', 'lsg-bestenliste' ) . '</label></th><td>';
	echo '<select id="lsg-bl-contest" name="contest">';
	printf( '<option value="">%s</option>', esc_html__( '— bitte wählen —', 'lsg-bestenliste' ) );
	foreach ( $disc['contests'] as $c ) {
		printf(
			'<option value="%1$s"%2$s>%3$s</option>',
			esc_attr( $c['id'] ),
			selected( $w['contest'], $c['id'], false ),
			esc_html( $c['name'] )
		);
	}
	echo '</select>';
	echo '</td></tr>';

	$listen = ( '' !== $w['contest'] ) ? lsg_bl_contest_listen( $disc, $w['contest'] ) : array();

	// Genau eine Liste → Feld ausblenden, Wert implizit setzen. Die Auswahl
	// wird nur eingeblendet, wenn es wirklich etwas zu wählen gibt (Plan 6.4).
	if ( count( $listen ) > 1 ) {
		echo '<tr><th scope="row"><label for="lsg-bl-list">' . esc_html__( 'Ergebnisliste', 'lsg-bestenliste' ) . '</label></th><td>';
		echo '<select id="lsg-bl-list" name="list">';
		foreach ( $listen as $l ) {
			$label = $l['name'];
			if ( $l['gesamtwertung'] ) {
				$label .= ' ' . __( '(Gesamtwertung)', 'lsg-bestenliste' );
			}
			printf(
				'<option value="%1$s"%2$s>%3$s</option>',
				esc_attr( $l['id'] ),
				selected( $w['list'], $l['id'], false ),
				esc_html( $label )
			);
		}
		echo '</select>';
		echo '</td></tr>';
	} elseif ( 1 === count( $listen ) ) {
		printf( '<input type="hidden" name="list" value="%s" />', esc_attr( $listen[0]['id'] ) );
		echo '<tr><th scope="row">' . esc_html__( 'Ergebnisliste', 'lsg-bestenliste' ) . '</th><td><p class="description">'
			. esc_html(
				sprintf(
					/* translators: %s: Listenname */
					__( 'Es gibt nur eine: %s', 'lsg-bestenliste' ),
					$listen[0]['name']
				)
			)
			. '</p></td></tr>';
	}

	echo '</tbody></table>';

	printf(
		'<p class="submit lsg-bl-nur-ohne-js"><button type="submit" name="schritt" value="auswahl" class="button button-secondary">%s</button></p>',
		esc_html__( 'Auswahl übernehmen', 'lsg-bestenliste' )
	);
	echo '<p class="description lsg-bl-nur-ohne-js">'
		. esc_html__( 'Ohne JavaScript aktualisiert dieser Knopf die Listen- und Distanzvorschläge.', 'lsg-bestenliste' )
		. '</p>';
}

/**
 * Schritt 3: Distanz, Datum, Ort – und der Parsen-Button.
 *
 * Beide Felder – Datum und Distanz – stehen immer über der Tabelle, auch wenn
 * die Erkennung erfolgreich war. Sie sind Vorbelegungen, keine
 * Feststellungen. Und sie sind Pflicht (Plan 6.5.1).
 *
 * @param array      $w           Formularwerte.
 * @param array      $disc        Discovery-Daten.
 * @param array|null $vorbelegung Ergebnis von lsg_bl_import_vorbelegung().
 * @return void
 */
function lsg_bl_import_schritt3( array $w, array $disc, $vorbelegung ) {
	if ( '' === $w['contest'] || ! $vorbelegung ) {
		return;
	}

	echo '<h2>' . esc_html__( '3. Distanz, Datum und Ort', 'lsg-bestenliste' ) . '</h2>';

	// Zeitläufe: der Grund steht im Klartext, und der Hinweis führt
	// irgendwohin (Plan 6.5.1).
	if ( $vorbelegung['zeitlauf'] ) {
		echo '<div class="notice notice-error inline"><p>'
			. esc_html__( 'Zeitläufe werden nicht importiert – dort steht eine Strecke, keine Zeit. Bitte unter „Bestenliste" von Hand erfassen.', 'lsg-bestenliste' )
			. '</p></div>';
	}

	echo '<table class="form-table" role="presentation"><tbody>';

	/* ---- Distanz ---- */
	echo '<tr><th scope="row"><label for="lsg-bl-distanz">' . esc_html__( 'Distanz', 'lsg-bestenliste' ) . '</label></th><td>';
	echo '<select id="lsg-bl-distanz" name="distanz">';
	printf( '<option value="">%s</option>', esc_html__( '— bitte wählen —', 'lsg-bestenliste' ) );
	$map = lsg_bl_distance_map();
	foreach ( lsg_bl_import_distanzen() as $code ) {
		printf(
			'<option value="%1$s"%2$s>%3$s</option>',
			esc_attr( $code ),
			selected( $w['distanz'], $code, false ),
			esc_html( isset( $map[ $code ] ) ? $map[ $code ]['label'] : $code )
		);
	}
	echo '</select>';

	if ( '' !== $vorbelegung['distanz'] ) {
		echo '<p class="description">' . esc_html(
			sprintf(
				/* translators: %s: Wettbewerbsname */
				__( 'Vorgeschlagen aus „%s". Das ist eine Vorbelegung, keine Entscheidung – bitte prüfen.', 'lsg-bestenliste' ),
				$vorbelegung['contest_name']
			)
		) . '</p>';
	} elseif ( ! $vorbelegung['zeitlauf'] ) {
		echo '<p class="description">' . esc_html__( 'Für diesen Wettbewerb gibt es keine passende Distanz in der Bestenliste – bitte von Hand wählen.', 'lsg-bestenliste' ) . '</p>';
	}
	echo '</td></tr>';

	/* ---- Datum ---- */
	echo '<tr><th scope="row"><label for="lsg-bl-datum">' . esc_html__( 'Veranstaltungsdatum', 'lsg-bestenliste' ) . '</label></th><td>';
	printf(
		'<input type="date" id="lsg-bl-datum" name="datum" value="%s" placeholder="TT.MM.JJJJ" pattern="\d{4}-\d{2}-\d{2}|\d{1,2}\.\d{1,2}\.\d{4}" />',
		esc_attr( $w['datum'] )
	);

	$quelle_label = lsg_bl_datum_quelle_label( $vorbelegung['datum_quelle'] );
	if ( '' !== $vorbelegung['datum'] && '' !== $quelle_label ) {
		echo ' <span class="lsg-bl-herkunft">' . esc_html( $quelle_label ) . '</span>';
	}

	echo '<p class="description">';
	if ( '' === $vorbelegung['datum'] && '' !== $vorbelegung['datum_hinweis'] ) {
		echo esc_html( $vorbelegung['datum_hinweis'] ) . ' ';
	}
	echo esc_html__( 'Das Datum des Laufs, nicht das der Erfassung. Es bestimmt das Jahr, gegen das verglichen wird. Ohne Datepicker: TT.MM.JJJJ eintippen.', 'lsg-bestenliste' );
	echo '</p>';

	// time(), nicht current_time(): lsg_bl_datum_hinweise() vergleicht gegen
	// einen UTC-Zeitstempel. current_time() waere um den Offset verschoben.
	foreach ( lsg_bl_datum_hinweise( $w['datum'], $disc['event_name'], time() ) as $hinweis ) {
		echo '<p class="lsg-bl-plausibel">⚠ ' . esc_html( $hinweis ) . '</p>';
	}
	echo '</td></tr>';

	/* ---- Ort ---- */
	echo '<tr><th scope="row"><label for="lsg-bl-ort">' . esc_html__( 'Ort', 'lsg-bestenliste' ) . '</label></th><td>';
	printf(
		'<input type="text" id="lsg-bl-ort" name="ort" value="%s" maxlength="30" class="regular-text" />',
		esc_attr( $w['ort'] )
	);
	echo '<p class="description">' . esc_html__( 'Höchstens 30 Zeichen – so lang ist die Spalte in der Bestenliste.', 'lsg-bestenliste' ) . '</p>';
	echo '</td></tr>';

	echo '</tbody></table>';

	printf( '<input type="hidden" name="token" value="%s" />', esc_attr( $w['token'] ) );

	$fehlt   = lsg_bl_import_was_fehlt( $w['distanz'], $w['datum'] );
	$gesperrt = ( '' !== $fehlt ) || $vorbelegung['zeitlauf'];

	if ( '' !== $fehlt ) {
		echo '<p class="lsg-bl-gesperrt">' . esc_html( $fehlt ) . '</p>';
	}

	printf(
		'<p class="submit"><button type="submit" name="schritt" value="parsen" id="lsg-bl-parsen" class="button button-primary"%1$s>%2$s</button><span class="spinner" id="lsg-bl-spinner-parsen"></span></p>',
		$gesperrt ? ' disabled="disabled"' : '',
		esc_html__( 'Parsen', 'lsg-bestenliste' )
	);
	echo '<p class="description">'
		. esc_html__( 'Parsen liest die Ergebnisliste einmal ab und filtert auf LSG Karlsruhe. Geschrieben wird dabei nichts.', 'lsg-bestenliste' )
		. '</p>';
}

/* -------------------------------------------------------------------------
 * Vorschau
 * ---------------------------------------------------------------------- */

/**
 * Die erkannten Gesamtsiege – je einer mit seinem eigenen kleinen Formular
 * (Plan, Abschnitt 13).
 *
 * ⚠ **Der Block steht VOR der Tabelle, nicht darin.** Verschachtelte
 * `<form>`-Elemente gibt es in HTML nicht; der Browser hängt das innere aus,
 * und das Übernahme-Formular wäre kaputt. Eigenes Formular, eigener Handler,
 * eigener Nonce (13.2).
 *
 * ⚠ **Das Angebot hängt nicht an der Übernahme** (13.1). Wer ein kleines
 * Rennen gewinnt, war womöglich langsamer als seine eigene Jahresbestzeit –
 * dann schreibt der Import nach `lsg_best` nichts und der Sieg gehört
 * trotzdem in die Chronik. Der Block erscheint deshalb, sobald die Vorschau
 * da ist, unabhängig vom Status der Zeile.
 *
 * ⚠ Geschickt wird nur der Zeilenindex plus die beiden änderbaren Felder.
 * Athlet, Zeit, Datum und Ort holt der Handler selbst aus dem Parse-Ergebnis –
 * dieselbe Regel wie in 6.10: der Client schickt Indizes, keine Daten.
 *
 * @param array $sieger Die Zeilen mit Platz 1 in der Gesamtwertung, je
 *                      Eintrag `index` und `zeile`.
 * @param array $v      Parse-Ergebnis.
 * @param array $w      Formularwerte.
 * @return void
 */
function lsg_bl_import_siege_anzeigen( array $sieger, array $v, array $w ) {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	$offen_idx     = isset( $_GET['sieg_idx'] ) ? (int) $_GET['sieg_idx'] : -1;
	$offen_event   = isset( $_GET['sieg_event'] ) ? sanitize_text_field( wp_unslash( $_GET['sieg_event'] ) ) : null;
	$offen_distanz = isset( $_GET['sieg_distanz'] ) ? sanitize_text_field( wp_unslash( $_GET['sieg_distanz'] ) ) : null;
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	echo '<div class="notice notice-info inline lsg-bl-siege">';

	printf(
		'<p><strong>%s</strong></p>',
		esc_html(
			sprintf(
				/* translators: %d: Anzahl */
				_n( '%d Gesamtsieg erkannt', '%d Gesamtsiege erkannt', count( $sieger ), 'lsg-bestenliste' ),
				count( $sieger )
			)
		)
	);

	foreach ( $sieger as $s ) {
		$i = (int) $s['index'];
		$z = $s['zeile'];

		$name = trim( $z['nachname'] . ', ' . $z['vorname'], ', ' );

		/* ---- Ohne Zuordnung gibt es nichts vorzubelegen ---- */
		if ( (int) $z['athletes_id'] <= 0 ) {
			printf(
				'<p class="lsg-bl-sieg-offen">%1$s %2$s</p>',
				esc_html(
					sprintf(
						/* translators: %s: Name aus der Quelle */
						__( '%s – noch keinem Sportler zugeordnet.', 'lsg-bestenliste' ),
						$name
					)
				),
				sprintf(
					'<a href="%1$s">%2$s</a>',
					esc_url( lsg_bl_athlet_url( array( 'action' => 'new' ) ) ),
					esc_html__( 'Sportler anlegen', 'lsg-bestenliste' )
				)
			);
			continue;
		}

		$athlet = lsg_bl_athlet( (int) $z['athletes_id'] );
		$label  = $z['athlet_label'] ? $z['athlet_label'] : $name;

		/* ---- Vorbelegung ---- */
		$event   = ( $offen_idx === $i && null !== $offen_event ) ? $offen_event : (string) $v['event_name'];
		$distanz = ( $offen_idx === $i && null !== $offen_distanz )
			? $offen_distanz
			: lsg_bl_distance_label( $w['distanz'] );

		/* ---- Steht der Sieg schon da? (13.2, Prüfung wie 12.3) ---- */
		$da = lsg_bl_win_dublette( (int) $z['athletes_id'], (string) $w['datum'], $event );
		if ( $da ) {
			printf(
				'<p class="lsg-bl-sieg-da">%1$s %2$s</p>',
				esc_html(
					sprintf(
						/* translators: 1: Name, 2: Veranstaltung */
						__( '%1$s steht für „%2$s" bereits in den Gesamtsiegen.', 'lsg-bestenliste' ),
						$label,
						$da['event']
					)
				),
				sprintf(
					'<a href="%1$s">%2$s</a>',
					esc_url( lsg_bl_win_url( array( 'action' => 'edit', 'id' => (int) $da['id'] ) ) ),
					esc_html__( 'ansehen', 'lsg-bestenliste' )
				)
			);
			continue;
		}

		/* ---- Das Formular ---- */
		printf( '<form method="post" action="%s" class="lsg-bl-siegform">', esc_url( admin_url( 'admin-post.php' ) ) );
		wp_nonce_field( 'lsg_bl_win_aus_import' );
		echo '<input type="hidden" name="action" value="lsg_bl_win_aus_import">';
		printf( '<input type="hidden" name="sieg_index" value="%d">', $i );

		// Der Zustand der Import-Seite reist mit, damit der Weg zurück
		// dieselbe Vorschau zeigt (6.9).
		foreach ( array( 'url', 'adapter', 'contest', 'list', 'distanz', 'datum', 'ort', 'token', 'filter' ) as $feld ) {
			printf(
				'<input type="hidden" name="%1$s" value="%2$s">',
				esc_attr( $feld ),
				esc_attr( isset( $w[ $feld ] ) ? $w[ $feld ] : '' )
			);
		}

		printf(
			'<p class="lsg-bl-sieg-kopf">%s</p>',
			esc_html(
				sprintf(
					'%s · %s · %s · %s',
					$label,
					$z['zeit'],
					lsg_bl_format_date( lsg_bl_datum_zu_timestamp( $w['datum'] ) ),
					$w['ort']
				)
			)
		);

		// Nur über den Namen zugeordnet: der Klick unten ist die Bestätigung.
		if ( ! empty( $z['bestaetigen'] ) ) {
			printf(
				'<p class="lsg-bl-sieg-hinweis"><strong>%s</strong></p>',
				esc_html__( 'Nur über den Namen zugeordnet – die Liste nennt keinen Jahrgang. Bitte prüfen, ob es der richtige Sportler ist.', 'lsg-bestenliste' )
			);
		}

		/* Veranstaltung – mit Zeichenzähler (13.2) */
		$lang = lsg_bl_zeichen( $event );

		printf( '<p class="lsg-bl-sieg-feld"><label for="lsg-bl-sieg-event-%1$d">%2$s</label> ', $i, esc_html__( 'Veranstaltung', 'lsg-bestenliste' ) );
		printf(
			'<input type="text" name="sieg_event" id="lsg-bl-sieg-event-%1$d" value="%2$s" class="regular-text" required> ',
			$i,
			esc_attr( $event )
		);
		printf(
			'<span class="lsg-bl-zaehler%1$s">%2$d/40</span></p>',
			$lang > 40 ? ' lsg-bl-zaehler-zuviel' : '',
			(int) $lang
		);

		/*
		 * ⚠ Angemahnt wird VOR dem Klick, nicht danach. Ein Formular, das eine
		 * ungültige Vorbelegung kommentarlos anbietet und erst nach dem
		 * Speichern meckert, ist eine Falle (13.2).
		 */
		if ( $lang > 40 ) {
			printf(
				'<p class="lsg-bl-fehlertext">%s</p>',
				esc_html(
					sprintf(
						/* translators: %d: Anzahl Zeichen */
						_n(
							'Der Name ist um %d Zeichen zu lang – die Spalte fasst 40. Bitte kürzen.',
							'Der Name ist um %d Zeichen zu lang – die Spalte fasst 40. Bitte kürzen.',
							$lang - 40,
							'lsg-bestenliste'
						),
						$lang - 40
					)
				)
			);
		}

		/* Distanz – Freitext mit Vorschlägen (12.1) */
		printf( '<p class="lsg-bl-sieg-feld"><label for="lsg-bl-sieg-distanz-%1$d">%2$s</label> ', $i, esc_html__( 'Distanz', 'lsg-bestenliste' ) );
		printf(
			'<input type="text" name="sieg_distanz" id="lsg-bl-sieg-distanz-%1$d" value="%2$s" maxlength="20" class="regular-text" list="lsg-bl-sieg-distanzen" required>',
			$i,
			esc_attr( $distanz )
		);
		echo '</p>';

		printf(
			'<p><button class="button">%1$s</button> <span class="description">%2$s</span></p>',
			esc_html__( 'Als Gesamtsieg eintragen', 'lsg-bestenliste' ),
			esc_html__( 'Schreibt nach lsg_win. Der Bestzeiten-Import bleibt davon unberührt.', 'lsg-bestenliste' )
		);

		echo '</form>';

		unset( $athlet );
	}

	// Eine Vorschlagsliste für alle Formulare des Blocks.
	lsg_bl_win_datalist( 'lsg-bl-sieg-distanzen', lsg_bl_win_vorschlaege( 'distance' ) );

	echo '</div>';
}

/**
 * Trichter, Warnungen, Tabelle und der Block der nicht übernommenen Vereine.
 *
 * @param array $v Parse-Ergebnis.
 * @param array $w Formularwerte.
 * @return void
 */
function lsg_bl_import_vorschau_anzeigen( array $v, array $w ) {
	echo '<hr />';
	echo '<h2>' . esc_html__( 'Vorschau', 'lsg-bestenliste' ) . '</h2>';

	/* ---- Kopfzeile: was wurde gelesen ---- */
	echo '<p class="lsg-bl-quelle">';
	printf(
		/* translators: 1: Veranstaltung, 2: Wettbewerb, 3: Liste */
		esc_html__( '%1$s · %2$s · %3$s', 'lsg-bestenliste' ),
		'<strong>' . esc_html( $v['event_name'] ) . '</strong>',
		esc_html( $v['contest_name'] ),
		esc_html( $v['list_name'] )
	);
	if ( '' !== $v['zeit_typ'] ) {
		echo ' &middot; ' . esc_html(
			sprintf(
				/* translators: %s: netto oder brutto */
				__( 'Zeiten: %s', 'lsg-bestenliste' ),
				$v['zeit_typ']
			)
		);
	}
	echo ' &middot; <a href="' . esc_url( $v['quelle_url'] ) . '" target="_blank" rel="noreferrer noopener">'
		. esc_html__( 'Quelle ansehen', 'lsg-bestenliste' ) . '</a>';
	echo '</p>';

	/* ---- Der Trichter ---- */
	$stufen = lsg_bl_trichter_stufen( $v['trichter'] );
	echo '<p class="lsg-bl-trichter">';
	$phase = null;
	foreach ( $stufen as $s ) {
		if ( null !== $phase ) {
			// Pfeil zwischen den Phasen, Komma innerhalb einer Phase.
			echo ( $s['phase'] === $phase )
				? '<span class="lsg-bl-komma">,</span> '
				: ' <span class="lsg-bl-pfeil">→</span> ';
		}
		printf(
			'<span class="lsg-bl-stufe lsg-bl-stufe-%1$s"><strong>%2$s</strong> %3$s</span>',
			esc_attr( $s['key'] ),
			esc_html( number_format_i18n( $s['wert'] ) ),
			esc_html( $s['label'] )
		);
		$phase = $s['phase'];
	}
	echo '</p>';

	if ( 0 === (int) $v['trichter']['lsg'] ) {
		lsg_bl_admin_notice(
			'warning',
			__( 'Keine einzige Zeile für LSG Karlsruhe. Wenn das nicht stimmen kann, steht die Schreibweise vielleicht unten unter „nicht übernommene Vereine".', 'lsg-bestenliste' )
		);
	}

	foreach ( (array) $v['warnungen'] as $warnung ) {
		lsg_bl_admin_notice( 'info', $warnung );
	}

	// Gesamtsieg: erkannt und markiert, noch nicht geschrieben (Plan 6.5.5).
	$sieger = array();
	foreach ( $v['zeilen'] as $i => $z ) {
		if ( lsg_bl_ist_gesamtsieg( $z, $v['gesamtwertung'] ) ) {
			$sieger[] = array(
				'index' => (int) $i,
				'zeile' => $z,
			);
		}
	}
	if ( $sieger ) {
		lsg_bl_import_siege_anzeigen( $sieger, $v, $w );
	}

	// Nicht zuordenbare Zeilen: die Zahl steht zusätzlich als eigene Meldung
	// über der Tabelle, damit sie bei vierzig Zeilen nicht untergeht.
	$ohne        = 0;
	$bestaetigen = 0;
	foreach ( $v['zeilen'] as $z ) {
		if ( 0 === (int) $z['athletes_id'] ) {
			++$ohne;
		} elseif ( ! empty( $z['bestaetigen'] ) ) {
			++$bestaetigen;
		}
	}
	if ( $bestaetigen > 0 ) {
		printf(
			'<div class="notice notice-warning inline"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: %d: Anzahl */
					_n(
						'%d Teilnehmer nur über den Namen zugeordnet – die Ergebnisliste nennt keinen Jahrgang und keine verwertbare Altersklasse. Importiert wird nur, wer das Häkchen bekommt.',
						'%d Teilnehmer nur über den Namen zugeordnet – die Ergebnisliste nennt keinen Jahrgang und keine verwertbare Altersklasse. Importiert wird nur, wer das Häkchen bekommt.',
						$bestaetigen,
						'lsg-bestenliste'
					),
					$bestaetigen
				)
			)
		);
	}
	if ( $ohne > 0 ) {
		printf(
			'<div class="notice notice-warning inline"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
			esc_html(
				sprintf(
					/* translators: %d: Anzahl */
					_n(
						'%d Teilnehmer ohne Zuordnung – wird nicht importiert.',
						'%d Teilnehmer ohne Zuordnung – werden nicht importiert.',
						$ohne,
						'lsg-bestenliste'
					),
					$ohne
				)
			),
			esc_url( lsg_bl_import_url( array_merge( $w, array( 'filter' => 'offen' ) ) ) ),
			esc_html__( 'nur diese zeigen', 'lsg-bestenliste' )
		);
	}

	/* ---- Bilanz nach dem Übernehmen ---- */
	if ( ! empty( $v['uebernommen'] ) ) {
		lsg_bl_import_bilanz( $v['uebernommen'] );
	}

	/* ---- Tabelle und Übernahme ---- */
	lsg_bl_import_tabelle( $v, $w );

	/* ---- Nicht übernommene Vereine ---- */
	lsg_bl_import_abgelehnte_vereine( $v, $w );
}

/**
 * Die Bilanz nach dem Übernehmen, mit Link ins Log.
 *
 * @param array $u Resultat von lsg_bl_uebernehmen().
 * @return void
 */
function lsg_bl_import_bilanz( array $u ) {
	$typ = 'success';
	if ( ! empty( $u['fehler'] ) ) {
		$typ = 'error';
	} elseif ( ! empty( $u['konflikte'] ) ) {
		$typ = 'warning';
	}

	$zahlen = array(
		__( 'angelegt', 'lsg-bestenliste' )      => (int) $u['angelegt'],
		__( 'aktualisiert', 'lsg-bestenliste' )  => (int) $u['aktualisiert'],
		__( 'übersprungen', 'lsg-bestenliste' )  => (int) $u['uebersprungen'],
		__( 'Konflikte', 'lsg-bestenliste' )     => (int) $u['konflikte'],
		__( 'Fehler', 'lsg-bestenliste' )        => (int) $u['fehler'],
	);

	$teile = array();
	foreach ( $zahlen as $label => $wert ) {
		if ( 0 === $wert && ! in_array( $label, array( __( 'angelegt', 'lsg-bestenliste' ), __( 'aktualisiert', 'lsg-bestenliste' ) ), true ) ) {
			continue;
		}
		$teile[] = '<strong>' . esc_html( number_format_i18n( $wert ) ) . '</strong> ' . esc_html( $label );
	}

	/*
	 * ⚠ `inline` ist Pflicht. Diese Notice ist von Hand gebaut und hat den
	 * Fix aus M6 nie mitbekommen: ohne die Klasse reisst `wp-admin/js/common.js`
	 * sie beim Laden aus ihrem Behälter und hängt sie hinter die `<h1>` –
	 * hier wäre sie damit über den Trichter gesprungen, statt unter ihm zu
	 * stehen. Siehe lsg_bl_admin_notice().
	 */
	printf(
		'<div class="notice notice-%1$s inline"><p>%2$s',
		esc_attr( $typ ),
		wp_kses_post( implode( ' &middot; ', $teile ) )
	);

	if ( ! empty( $u['run_id'] ) ) {
		printf(
			' &middot; <a href="%1$s">%2$s</a>',
			esc_url(
				add_query_arg(
					array(
						'page' => 'lsg-bestenliste-log',
						'run'  => (int) $u['run_id'],
					),
					admin_url( 'admin.php' )
				)
			),
			esc_html__( 'im Log ansehen', 'lsg-bestenliste' )
		);
	}

	echo '</p></div>';

	if ( ! empty( $u['fehler'] ) ) {
		echo '<div class="notice notice-error"><p>'
			. esc_html__( 'Wegen des Fehlers wurde der ganze Vorgang zurückgerollt – in der Bestenliste steht nichts Halbes. Das Log hält fest, woran es lag.', 'lsg-bestenliste' )
			. '</p></div>';
	}
}

/**
 * Der Statusfilter über der Tabelle.
 *
 * Damit man bei vierzig Zeilen die drei `offen`-Fälle findet (Plan 6.6).
 *
 * ⚠ Ohne JavaScript lädt der Filter die Seite neu und setzt damit die
 * Auswahl auf die Vorbelegung zurück. Das steht auch so daneben – erst
 * filtern, dann anhaken. Mit JavaScript filtert das Skript in der Tabelle,
 * die Haken bleiben stehen, und der Satz wird ausgeblendet
 * (`lsg-bl-nur-ohne-js`).
 *
 * @param array  $v      Parse-Ergebnis.
 * @param array  $w      Formularwerte.
 * @param string $aktiv  Aktiver Filter.
 * @return void
 */
function lsg_bl_import_statusfilter( array $v, array $w, $aktiv ) {
	$zaehler = array();
	foreach ( $v['zeilen'] as $z ) {
		$st = (string) $z['status'];
		if ( ! isset( $zaehler[ $st ] ) ) {
			$zaehler[ $st ] = 0;
		}
		++$zaehler[ $st ];
	}

	if ( count( $zaehler ) < 2 ) {
		return;   // Ein einziger Status ist keine Auswahl.
	}

	$labels = array(
		'neu'        => __( 'neu', 'lsg-bestenliste' ),
		'schneller'  => __( 'schneller', 'lsg-bestenliste' ),
		'langsamer'  => __( 'langsamer', 'lsg-bestenliste' ),
		'gleich'     => __( 'gleich', 'lsg-bestenliste' ),
		'offen'      => __( 'ohne Zuordnung', 'lsg-bestenliste' ),
		'mehrdeutig' => __( 'mehrdeutig', 'lsg-bestenliste' ),
	);

	$teile = array();

	$teile[] = sprintf(
		'<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
		esc_url( lsg_bl_import_url( array_merge( $w, array( 'filter' => '' ) ) ) ),
		( '' === $aktiv ) ? ' class="current"' : '',
		esc_html__( 'Alle', 'lsg-bestenliste' ),
		esc_html( number_format_i18n( count( $v['zeilen'] ) ) )
	);

	foreach ( $labels as $key => $label ) {
		if ( empty( $zaehler[ $key ] ) ) {
			continue;
		}
		$teile[] = sprintf(
			'<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
			esc_url( lsg_bl_import_url( array_merge( $w, array( 'filter' => $key ) ) ) ),
			( $key === $aktiv ) ? ' class="current"' : '',
			esc_html( $label ),
			esc_html( number_format_i18n( $zaehler[ $key ] ) )
		);
	}

	echo '<ul class="subsubsub lsg-bl-statusfilter" id="lsg-bl-statusfilter"><li>'
		. wp_kses_post( implode( ' |</li><li>', $teile ) )
		. '</li></ul><div class="clear"></div>';

	if ( '' !== $aktiv ) {
		echo '<p class="description lsg-bl-nur-ohne-js">'
			. esc_html__( 'Ohne JavaScript setzt ein Filterwechsel die Auswahl auf die Vorbelegung zurück – erst filtern, dann anhaken.', 'lsg-bestenliste' )
			. '</p>';
	}
}

/**
 * Die Übernahme-Tabelle (Plan 6.6).
 *
 * Eine Zeile je Ergebnis, mit Checkbox – außer bei `offen` und `mehrdeutig`:
 * dort steht keine, weil es kein Ziel zum Schreiben gibt. Vorausgewählt sind
 * `neu` und `schneller`; `langsamer` und `gleich` sind leer. Die Vorauswahl
 * ist eine Bequemlichkeit, keine Sperre – jede Zeile bleibt frei wählbar.
 *
 * ⚠ Nicht zugeordnete Teilnehmer stehen MITTEN unter den anderen, nicht in
 * einem abgetrennten Block: gleiche Tabelle, gleiche Reihenfolge, nur ohne
 * Checkbox. Wer die Liste von oben nach unten durchgeht, kann sie nicht
 * übersehen. Die Zeilenzahl der Tabelle entspricht damit immer der LSG-Zahl
 * aus dem Trichter (Plan 6.5.3).
 *
 * ⚠ Die Kopf-Checkbox „Alle" steht nicht hier, sondern wird von
 * `static/js/admin-import.js` nachgerüstet (Plan 6.6): ohne JavaScript hätte
 * sie keine Wirkung, und ein Bedienelement, das nichts tut, ist schlimmer als
 * keines. Die leere Kopfzelle ist ihr Platz.
 *
 * @param array $v Parse-Ergebnis.
 * @param array $w Formularwerte.
 * @return void
 */
function lsg_bl_import_tabelle( array $v, array $w ) {
	if ( ! $v['zeilen'] ) {
		echo '<p>' . esc_html__( 'Nichts zu zeigen.', 'lsg-bestenliste' ) . '</p>';
		return;
	}

	$filter = isset( $w['filter'] ) ? (string) $w['filter'] : '';

	// Nach dem Übernehmen bleibt die Tabelle stehen, aber ohne Checkboxen:
	// jede Zeile bekommt stattdessen ihr Resultat angeheftet (Plan 6.6).
	$fertig     = ! empty( $v['uebernommen'] );
	$resultate  = array();
	if ( $fertig ) {
		foreach ( (array) $v['uebernommen']['ergebnisse'] as $e ) {
			$resultate[ (int) $e['index'] ] = $e;
		}
	}

	lsg_bl_import_statusfilter( $v, $w, $filter );

	if ( ! $fertig ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="lsg-bl-uebernahme">';
		echo '<input type="hidden" name="action" value="lsg_bl_uebernehmen" />';
		wp_nonce_field( 'lsg_bl_uebernehmen' );
		foreach ( array( 'url', 'adapter', 'contest', 'list', 'distanz', 'datum', 'ort', 'token' ) as $feld ) {
			printf(
				'<input type="hidden" name="%1$s" value="%2$s" />',
				esc_attr( $feld ),
				esc_attr( isset( $w[ $feld ] ) ? $w[ $feld ] : '' )
			);
		}
	}

	printf(
		'<table class="wp-list-table widefat fixed striped lsg-bl-vorschau" id="lsg-bl-tabelle" data-serverfilter="%s">',
		esc_attr( $filter )
	);
	echo '<thead><tr>';
	if ( ! $fertig ) {
		echo '<td class="manage-column column-cb check-column"></td>';
	}
	echo '<th scope="col" class="column-primary">' . esc_html__( 'Sportler', 'lsg-bestenliste' ) . '</th>';
	echo '<th scope="col">' . esc_html__( 'Jg', 'lsg-bestenliste' ) . '</th>';
	echo '<th scope="col">' . esc_html__( 'AK', 'lsg-bestenliste' ) . '</th>';
	echo '<th scope="col">' . esc_html__( 'Zeit', 'lsg-bestenliste' ) . '</th>';
	echo '<th scope="col">' . esc_html__( 'Bestand', 'lsg-bestenliste' ) . '</th>';
	echo '<th scope="col">' . esc_html__( 'Status', 'lsg-bestenliste' ) . '</th>';
	if ( $fertig ) {
		echo '<th scope="col">' . esc_html__( 'Resultat', 'lsg-bestenliste' ) . '</th>';
	}
	echo '</tr></thead><tbody>';

	$gewaehlt  = 0;
	$sichtbar  = 0;

	foreach ( $v['zeilen'] as $i => $z ) {
		$status   = (string) $z['status'];
		$waehlbar = lsg_bl_zeile_waehlbar( $status );
		$vorwahl  = lsg_bl_zeile_vorauswahl( $z );

		if ( $vorwahl ) {
			++$gewaehlt;
		}

		if ( '' !== $filter && $status !== $filter ) {
			// Gefilterte Zeilen bleiben als Hidden-Feld im Formular, damit ein
			// Filter die Vorauswahl nicht heimlich abwählt.
			if ( $vorwahl ) {
				printf(
					'<tr class="hidden"><td><input type="hidden" name="zeilen[]" value="%d" /></td></tr>',
					(int) $i
				);
			}
			continue;
		}
		++$sichtbar;

		$name = trim( $z['nachname'] . ', ' . $z['vorname'], ', ' );
		$sieg = lsg_bl_ist_gesamtsieg( $z, $v['gesamtwertung'] );

		printf( '<tr class="lsg-bl-status-%s">', esc_attr( $status ) );

		/* --- Checkbox --- */
		if ( ! $fertig ) {
			echo '<th scope="row" class="check-column">';
			if ( $waehlbar ) {
				// Eine nur über den Namen zugeordnete Zeile bekommt ihr Häkchen,
				// aber nie gesetzt – und „Alle auswählen" lässt sie aus
				// (data-bestaetigen, admin-import.js).
				printf(
					'<input type="checkbox" name="zeilen[]" value="%1$d" id="lsg-bl-z%1$d"%2$s%3$s />',
					(int) $i,
					$vorwahl ? ' checked="checked"' : '',
					! empty( $z['bestaetigen'] ) ? ' data-bestaetigen="1"' : ''
				);
			}
			echo '</th>';
		}

		/* --- Sportler --- */
		echo '<td class="column-primary">';
		if ( $z['athletes_id'] > 0 ) {
			printf(
				'<label for="lsg-bl-z%1$d"><strong>%2$s</strong></label>',
				(int) $i,
				esc_html( $z['athlet_label'] ? $z['athlet_label'] : $name )
			);
			if ( 'exakt' !== $z['match_type'] ) {
				$typen = lsg_bl_match_types();
				echo '<br /><span class="lsg-bl-roh">' . esc_html(
					sprintf(
						/* translators: %s: Art der Zuordnung */
						__( 'zugeordnet %s', 'lsg-bestenliste' ),
						isset( $typen[ $z['match_type'] ] ) ? $typen[ $z['match_type'] ] : $z['match_type']
					)
				) . '</span>';
			}
		} else {
			echo '<strong>' . esc_html( $name ) . '</strong>';
		}

		// Rohdaten der Quelle – bei einer nicht zuordenbaren Person ist genau
		// das die einzige Information, die überhaupt noch da ist.
		$roh = array();
		if ( '' !== trim( (string) $z['teilnehmer'] )
			&& lsg_bl_text_normalisieren( $z['teilnehmer'] ) !== lsg_bl_text_normalisieren( $name )
		) {
			$roh[] = sprintf( __( 'roh: „%s"', 'lsg-bestenliste' ), $z['teilnehmer'] );
		}
		if ( 0 === (int) $z['athletes_id'] ) {
			if ( '' !== trim( (string) $z['startnummer'] ) ) {
				$roh[] = sprintf( __( 'Stnr %s', 'lsg-bestenliste' ), $z['startnummer'] );
			}
			if ( '' !== trim( (string) $z['platz'] ) ) {
				$roh[] = sprintf( __( 'Platz %s', 'lsg-bestenliste' ), $z['platz'] );
			}
			if ( '' !== trim( (string) $z['verein'] ) ) {
				$roh[] = (string) $z['verein'];
			}
		}
		if ( $roh ) {
			echo '<br /><span class="lsg-bl-roh">' . esc_html( implode( ' · ', $roh ) ) . '</span>';
		}
		echo '</td>';

		/* --- Jahrgang --- */
		//
		// ⚠ Steht hier ein Band statt einer Zahl, hat die Quelle keinen
		// Jahrgang genannt und P3 hat mit der Altersklasse gearbeitet. Das
		// muss man der Zelle ansehen, sonst liest sich ein Schluss wie eine
		// Angabe.
		if ( ! empty( $z['jahrgang'] ) ) {
			echo '<td>' . lsg_bl_cell( $z['jahrgang'] ) . '</td>';
		} elseif ( ! empty( $z['jahrgang_aus_ak'] ) ) {
			echo '<td>' . esc_html( $z['jahrgang_band'] )
				. '<br /><span class="lsg-bl-roh">' . esc_html(
					sprintf(
						/* translators: %s: Klassen-Code der Quelle */
						__( 'aus AK %s', 'lsg-bestenliste' ),
						$z['quelle_klasse']
					)
				) . '</span></td>';
		} else {
			echo '<td>' . lsg_bl_cell( '' ) . '</td>';
		}

		/* --- Altersklasse --- */
		echo '<td>' . lsg_bl_cell( $z['ak'] );
		if ( ! empty( $z['ak_fehlt'] ) ) {
			echo '<br /><span class="lsg-bl-warnzeile" title="' . esc_attr(
				sprintf(
					/* translators: %s: AK-Code */
					__( 'Die Altersklasse %s fehlt in lsg_ak – bis sie ergänzt ist, lässt sich im Frontend nicht danach filtern.', 'lsg-bestenliste' ),
					$z['ak']
				)
			) . '">' . esc_html__( 'fehlt im Filter', 'lsg-bestenliste' ) . '</span>';
		}
		echo '</td>';

		/* --- Zeit --- */
		echo '<td><strong>' . lsg_bl_cell( $z['zeit'] ) . '</strong>';
		if ( preg_match( '/[.,]\d/', (string) $z['roh_zeit'] ) ) {
			echo '<br /><span class="lsg-bl-roh">' . esc_html(
				sprintf(
					/* translators: %s: Originalzeit der Quelle */
					__( 'Quelle: %s', 'lsg-bestenliste' ),
					$z['roh_zeit']
				)
			) . '</span>';
		}
		if ( $sieg ) {
			echo ' <span class="lsg-bl-sieg" title="' . esc_attr__( 'Gesamtsieg', 'lsg-bestenliste' ) . '">🏆</span>';
		}
		echo '</td>';

		/* --- Bestand --- */
		echo '<td>' . lsg_bl_cell( $z['time_alt'] ) . '</td>';

		/* --- Status im Klartext --- */
		echo '<td>' . esc_html( lsg_bl_status_text( $z ) );

		if ( ! empty( $z['geschlecht_abweichung'] ) ) {
			echo '<br /><span class="lsg-bl-warnzeile">'
				. esc_html__( '⚠ Die Quelle nennt ein anderes Geschlecht als der zugeordnete Sportler – bitte prüfen.', 'lsg-bestenliste' )
				. '</span>';
		}

		if ( ! empty( $z['ak_abweichung'] ) ) {
			echo '<br /><span class="lsg-bl-warnzeile">' . esc_html(
				sprintf(
					/* translators: 1: Klassen-Code der Quelle, 2: Jahrgangsband dieser Klasse, 3: Jahrgang laut Quelle */
					__( '⚠ Jahrgang und Altersklasse der Quelle passen nicht zueinander: %1$s wäre Jahrgang %2$s, genannt ist %3$s – bitte prüfen.', 'lsg-bestenliste' ),
					$z['quelle_klasse'],
					$z['ak_abweichung'],
					$z['jahrgang']
				)
			) . '</span>';
		}

		// Ähnliche Athleten: reine Lesehilfe, kein Auswahlfeld.
		if ( ! empty( $z['aehnliche'] ) ) {
			$teile = array();
			foreach ( $z['aehnliche'] as $a ) {
				$teile[] = trim( $a['name'] . ', ' . $a['firstname'], ', ' ) . ' (' . (int) $a['born'] . ')';
			}
			echo '<br /><span class="lsg-bl-roh">' . esc_html(
				sprintf(
					/* translators: %s: Liste ähnlicher Namen */
					__( 'ähnlich in der Sportlerliste: %s', 'lsg-bestenliste' ),
					implode( ' · ', $teile )
				)
			) . '</span>';
		}
		echo '</td>';

		/* --- Resultat --- */
		if ( $fertig ) {
			$r        = isset( $resultate[ $i ] ) ? $resultate[ $i ] : null;
			$aktionen = lsg_bl_log_aktionen();
			echo '<td>';
			if ( $r ) {
				$label = isset( $aktionen[ $r['aktion'] ] ) ? $aktionen[ $r['aktion'] ] : $r['aktion'];
				printf(
					'<span class="lsg-bl-resultat lsg-bl-resultat-%1$s">%2$s</span>',
					esc_attr( $r['aktion'] ),
					esc_html( $label )
				);
				if ( '' !== $r['meldung'] ) {
					echo '<br /><span class="lsg-bl-roh">' . esc_html( $r['meldung'] ) . '</span>';
				}
			} else {
				echo '&#8211;';
			}
			echo '</td>';
		}

		echo '</tr>';
	}

	echo '</tbody></table>';

	if ( '' !== $filter && 0 === $sichtbar ) {
		echo '<p>' . esc_html__( 'Kein Ergebnis mit diesem Status.', 'lsg-bestenliste' ) . '</p>';
	}

	if ( $fertig ) {
		echo '<p class="description">'
			. esc_html__( 'Dieser Vorgang ist abgeschlossen. Für einen weiteren Import bitte erneut parsen – dieselbe Liste ein zweites Mal übernommen ändert nichts.', 'lsg-bestenliste' )
			. '</p>';
		return;
	}

	/* ---- Der Knopf ---- */
	printf(
		'<p class="submit"><button type="submit" id="lsg-bl-uebernehmen" class="button button-primary"%1$s>%2$s</button><span class="spinner" id="lsg-bl-spinner-uebernehmen"></span></p>',
		( 0 === $gewaehlt ) ? ' disabled="disabled"' : '',
		esc_html(
			sprintf(
				/* translators: %d: Anzahl */
				_n( '%d Ergebnis übernehmen', '%d Ergebnisse übernehmen', $gewaehlt, 'lsg-bestenliste' ),
				$gewaehlt
			)
		)
	);
	echo '<p class="description">'
		. esc_html__( 'Angelegt wird nur, was angehakt ist. Eine langsamere Zeit überschreibt den Bestand auch dann nicht, wenn sie angehakt ist – dafür gibt es die Seite „Bestenliste".', 'lsg-bestenliste' )
		. '</p>';

	echo '</form>';
}

/**
 * Der aufklappbare Block „nicht übernommene Vereine".
 *
 * Die Sicherung gegen stille Fehler: steht dort ein `LSG Ka.`, sieht man den
 * verpassten Treffer sofort, statt ihn nie zu bemerken. Aus dem Block heraus
 * lässt sich eine Schreibweise per Klick als Vereins-Alias aufnehmen
 * (Plan 6.5.2).
 *
 * @param array $v Parse-Ergebnis.
 * @param array $w Formularwerte.
 * @return void
 */
function lsg_bl_import_abgelehnte_vereine( array $v, array $w ) {
	$abgelehnt = isset( $v['abgelehnt'] ) ? (array) $v['abgelehnt'] : array();
	$nahe      = isset( $v['nahe'] ) ? (array) $v['nahe'] : array();

	echo '<details class="lsg-bl-abgelehnt"' . ( $nahe ? ' open' : '' ) . '>';
	printf(
		'<summary>%s</summary>',
		esc_html(
			sprintf(
				/* translators: 1: Anzahl Schreibweisen, 2: Anzahl Zeilen */
				__( 'Nicht übernommene Vereine: %1$d Schreibweisen, %2$d Zeilen', 'lsg-bestenliste' ),
				count( $abgelehnt ),
				array_sum( $abgelehnt )
			)
		)
	);

	if ( $nahe ) {
		echo '<div class="notice notice-warning inline"><p>'
			. esc_html__( 'Diese Schreibweisen enthalten „LSG" oder „Karlsruhe", treffen den Filter aber nicht – hier ist am ehesten eine verpasste Schreibweise zu finden. Falls eine davon doch der Verein ist: als Alias aufnehmen.', 'lsg-bestenliste' )
			. '</p></div>';
	}

	if ( ! $abgelehnt ) {
		echo '<p>' . esc_html__( 'Alle gelesenen Zeilen gehören zum Verein.', 'lsg-bestenliste' ) . '</p>';
		echo '</details>';
		return;
	}

	/*
	 * Zwei Listen, ein Zweck.
	 *
	 * Der Block soll eine VERPASSTE Schreibweise auffindbar machen. Eine
	 * Aktion braucht deshalb nur, was danach aussieht – alles mit `LSG` oder
	 * `Karlsruhe` im Namen. Die übrigen 300 Vereine einer Großveranstaltung
	 * sind nie eine Schreibweise der LSG Karlsruhe; sie bleiben vollständig
	 * sichtbar, aber als kompakte Liste.
	 *
	 * Das ist kein Schönheitsgrund: mit einem nonce-gesicherten Link je Zeile
	 * wog die Seite bei 310 Vereinen 137 kB, fast alles davon Links, die
	 * niemand anklickt.
	 */
	$mit_aktion = array();
	$rest       = array();
	foreach ( $abgelehnt as $verein => $anzahl ) {
		// „(kein Verein)" steht mit in der oberen Tabelle, obwohl es dort
		// keine Aktion gibt: es ist der einzige Eintrag, der kein Verein ist,
		// und unter 300 Vereinsnamen wäre er nicht mehr zu finden. Genau
		// diese Zeilen darf man aber nicht übersehen – dort kann ein
		// Mitglied stecken, das ohne Verein gemeldet war (Plan 6.5.2).
		if ( in_array( $verein, $nahe, true ) || lsg_bl_ohne_verein_marke() === $verein ) {
			$mit_aktion[ $verein ] = $anzahl;
		} else {
			$rest[ $verein ] = $anzahl;
		}
	}

	if ( $mit_aktion ) {
		// „(kein Verein)" ist nicht „nah dran" – die Zeilenklasse bekommt nur,
		// was wirklich nach einer verpassten Schreibweise aussieht.
		echo '<table class="wp-list-table widefat striped"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Verein laut Quelle', 'lsg-bestenliste' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Zeilen', 'lsg-bestenliste' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Aktion', 'lsg-bestenliste' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $mit_aktion as $verein => $anzahl ) {
			echo '<tr' . ( in_array( $verein, $nahe, true ) ? ' class="lsg-bl-nah"' : '' ) . '>';
			echo '<td>' . esc_html( $verein ) . '</td>';
			echo '<td>' . esc_html( number_format_i18n( $anzahl ) ) . '</td>';
			echo '<td>';

			if ( lsg_bl_ohne_verein_marke() === $verein ) {
				echo '<span class="description">' . esc_html__( 'Ohne Verein – nicht als Alias möglich.', 'lsg-bestenliste' ) . '</span>';
			} else {
				// Ein nonce-gesicherter Link, kein Formular je Zeile – derselbe
				// Weg wie beim Entfernen eines Alias ein paar Zeilen weiter.
				printf(
					'<a href="%1$s">%2$s</a>',
					esc_url(
						wp_nonce_url(
							lsg_bl_import_url(
								array_merge(
									$w,
									array(
										'aktion' => 'alias_setzen',
										'verein' => $verein,
									)
								)
							),
							'lsg_bl_alias'
						)
					),
					esc_html__( 'als LSG Karlsruhe zählen', 'lsg-bestenliste' )
				);
			}

			echo '</td></tr>';
		}

		echo '</tbody></table>';
	}

	if ( $rest ) {
		echo '<p class="lsg-bl-restliste"><strong>';
		echo esc_html(
			sprintf(
				/* translators: %d: Anzahl */
				_n(
					'%d weiterer Verein – ohne „LSG" oder „Karlsruhe" im Namen, also keine Schreibweise des eigenen Vereins:',
					'%d weitere Vereine – ohne „LSG" oder „Karlsruhe" im Namen, also keine Schreibweise des eigenen Vereins:',
					count( $rest ),
					'lsg-bestenliste'
				),
				count( $rest )
			)
		);
		echo '</strong><br />';

		$teile = array();
		foreach ( $rest as $verein => $anzahl ) {
			$teile[] = esc_html( $verein ) . ' <span class="lsg-bl-anzahl">(' . esc_html( number_format_i18n( $anzahl ) ) . ')</span>';
		}
		echo wp_kses_post( implode( ' &middot; ', $teile ) );
		echo '</p>';
	}

	// Die Aliasse dieser Vorschau zeigen und zurücknehmbar machen.
	$aliasse = isset( $v['aliasse'] ) ? (array) $v['aliasse'] : array();
	if ( $aliasse ) {
		echo '<p class="lsg-bl-aliasliste"><strong>' . esc_html__( 'In dieser Vorschau zusätzlich als LSG Karlsruhe gezählt:', 'lsg-bestenliste' ) . '</strong> ';
		$teile = array();
		foreach ( $aliasse as $a ) {
			$teile[] = '<code>' . esc_html( $a ) . '</code> <a href="' . esc_url(
				wp_nonce_url(
					lsg_bl_import_url( array_merge( $w, array( 'aktion' => 'alias_weg', 'verein' => $a ) ) ),
					'lsg_bl_alias_weg'
				)
			) . '" aria-label="' . esc_attr__( 'Alias entfernen', 'lsg-bestenliste' ) . '">&times;</a>';
		}
		echo wp_kses_post( implode( ', ', $teile ) );
		echo '</p>';
	}

	echo '</details>';
}

/**
 * Einen erkannten Gesamtsieg eintragen (Plan, Abschnitt 13.3).
 *
 * ⚠ Der Request bringt einen Zeilenindex mit, keine Daten. Athlet, Zeit,
 * Datum und Ort holt dieser Handler selbst aus dem Parse-Ergebnis – dieselbe
 * Regel wie in 6.10. Änderbar sind ausschliesslich Veranstaltung und Distanz,
 * und die haben einen Grund (13.1).
 *
 * ⚠ Eigener `lsg_import_run`, `adapter = 'manuell'`. Die Werte stammen aus dem
 * Import, die Entscheidung von einem Menschen – und das Log beantwortet die
 * Frage „wer hat das eingetragen" (13.3).
 *
 * @return void
 */
function lsg_bl_admin_win_aus_import_post() {
	if ( ! current_user_can( LSG_BL_CAP ) ) {
		wp_die( esc_html__( 'Dafür fehlt dir die Berechtigung.', 'lsg-bestenliste' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'lsg_bl_win_aus_import' );

	$zustand = array();
	foreach ( array( 'url', 'adapter', 'contest', 'list', 'distanz', 'datum', 'ort', 'token', 'filter' ) as $feld ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$zustand[ $feld ] = isset( $_POST[ $feld ] ) ? sanitize_text_field( wp_unslash( $_POST[ $feld ] ) ) : '';
	}

	$index   = isset( $_POST['sieg_index'] ) ? (int) $_POST['sieg_index'] : -1;
	$event   = isset( $_POST['sieg_event'] ) ? sanitize_text_field( wp_unslash( $_POST['sieg_event'] ) ) : '';
	$distanz = isset( $_POST['sieg_distanz'] ) ? sanitize_text_field( wp_unslash( $_POST['sieg_distanz'] ) ) : '';

	/* Zurück ins Formular, mit dem, was eingetippt wurde. */
	$zurueck_mit_eingabe = array_merge(
		$zustand,
		array(
			'sieg_idx'     => $index,
			'sieg_event'   => $event,
			'sieg_distanz' => $distanz,
		)
	);

	$daten = lsg_bl_parse_holen( $zustand['token'] );
	if ( ! $daten || ! isset( $daten['zeilen'][ $index ] ) ) {
		lsg_bl_admin_notice_setzen(
			'error',
			__( 'Die Vorschau ist abgelaufen. Bitte erneut parsen – der Gesamtsieg lässt sich auch unter „Gesamtsiege" von Hand eintragen.', 'lsg-bestenliste' )
		);
		wp_safe_redirect( lsg_bl_import_url( $zustand ) );
		exit;
	}

	$z = $daten['zeilen'][ $index ];

	/*
	 * ⚠ Auch die Erkennung wird noch einmal geprüft. Ein Index aus einem
	 * POST ist eine Behauptung; ohne diese Zeile liesse sich jede beliebige
	 * Zeile als Gesamtsieg eintragen.
	 */
	if ( ! lsg_bl_ist_gesamtsieg( $z, ! empty( $daten['gesamtwertung'] ) ) ) {
		lsg_bl_admin_notice_setzen( 'error', __( 'Diese Zeile ist kein Gesamtsieg.', 'lsg-bestenliste' ) );
		wp_safe_redirect( lsg_bl_import_url( $zustand ) );
		exit;
	}

	$athlet = ( (int) $z['athletes_id'] > 0 ) ? lsg_bl_athlet( (int) $z['athletes_id'] ) : null;
	if ( ! $athlet ) {
		lsg_bl_admin_notice_setzen(
			'error',
			__( 'Diese Zeile ist keinem Sportler zugeordnet – erst zuordnen, dann eintragen.', 'lsg-bestenliste' )
		);
		wp_safe_redirect( lsg_bl_import_url( $zustand ) );
		exit;
	}

	$eingabe = array(
		'id'      => 0,
		'datum'   => (string) $zustand['datum'],
		'ort'     => (string) $zustand['ort'],
		'event'   => $event,
		'distanz' => $distanz,
		'athlet'  => (int) $z['athletes_id'],
		'zeit'    => (string) $z['zeit'],
	);

	$jahr_max = (int) gmdate( 'Y', time() ) + 1;
	$p        = lsg_bl_win_formular_pruefen( $eingabe, $jahr_max );

	if ( ! $p['ok'] ) {
		lsg_bl_admin_notice_setzen( 'error', implode( ' ', $p['fehler'] ) );
		wp_safe_redirect( lsg_bl_import_url( $zurueck_mit_eingabe ) );
		exit;
	}

	$ergebnis = lsg_bl_win_speichern( $p['werte'], __( 'aus dem Import übernommen', 'lsg-bestenliste' ) );

	if ( 'error' === $ergebnis['typ'] ) {
		lsg_bl_admin_notice_setzen( 'error', $ergebnis['text'] );
		wp_safe_redirect( lsg_bl_import_url( $zurueck_mit_eingabe ) );
		exit;
	}

	lsg_bl_admin_notice_setzen(
		'success',
		sprintf(
			/* translators: 1: Name, 2: Veranstaltung */
			__( 'Gesamtsieg eingetragen: %1$s, %2$s. Der Bestzeiten-Import ist davon unberührt.', 'lsg-bestenliste' ),
			lsg_bl_athlet_label( $athlet ),
			$p['werte']['event']
		)
	);

	wp_safe_redirect( lsg_bl_import_url( $zustand ) );
	exit;
}
add_action( 'admin_post_lsg_bl_win_aus_import', 'lsg_bl_admin_win_aus_import_post' );
