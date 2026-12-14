<?php
/**
 * File CSV di Esporta / Importa: una tabella di soli testi, che si apre con Excel, Numbers, LibreOffice, Fogli Google o un editor di testo.
 *
 * Separatore ";" (quello di Excel in italiano) e UTF-8 con BOM, altrimenti Excel sbaglia gli accenti. In lettura va bene anche "," o tabulazione:
 * ogni programma salva il suo.
 *
 * @package Starter_Lingue
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const STARTER_LINGUE_CELL = 32000; // Excel non accetta più di 32.767 caratteri per casella.

/* Contenuto del file. Un testo che comincia con = + - @ per Excel è una formula: un apostrofo davanti lo lascia testo (si toglie in lettura). */
function starter_lingue_csv_write( array $rows ) {
	$out = "\xEF\xBB\xBF";

	foreach ( $rows as $row ) {
		$cells = array();

		foreach ( $row as $text ) {
			$text    = preg_match( '/^\'*[=+\-@]/', (string) $text ) ? "'" . $text : (string) $text;
			$cells[] = '"' . str_replace( '"', '""', $text ) . '"';
		}

		$out .= implode( ';', $cells ) . "\r\n";
	}

	return $out;
}

/* Legge il file: lista di righe, ognuna lista di testi; oppure WP_Error. */
function starter_lingue_csv_read( $path ) {
	$content = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions

	if ( 0 === strpos( $content, "PK\x03\x04" ) ) {
		return new WP_Error( 'starter_lingue', __( 'Questo è un file Excel: salvalo come "CSV UTF-8" e ricaricalo.', 'starter-lingue' ) );
	}

	if ( "\xFF\xFE" === substr( $content, 0, 2 ) ) {
		$content = mb_convert_encoding( substr( $content, 2 ), 'UTF-8', 'UTF-16LE' ); // "Testo Unicode" di Excel.
	}

	$content = preg_replace( '/^\xEF\xBB\xBF/', '', $content );

	// Salvato senza UTF-8: accenti e alfabeti diversi sono già rovinati, meglio fermarsi che importarli così.
	if ( ! preg_match( '//u', $content ) || ( false !== strpos( strtok( $content, "\n" ), 'starter-lingue:' ) && false === strpos( strtok( $content, "\n" ), '✓' ) ) ) {
		return new WP_Error( 'starter_lingue', __( 'Il file è stato salvato senza gli accenti giusti: salvalo come "CSV UTF-8" e ricaricalo.', 'starter-lingue' ) );
	}

	$content = str_replace( array( "\r\n", "\r" ), "\n", $content );
	$first   = strtok( $content, "\n" );
	$count   = array(
		';'  => substr_count( $first, ';' ),
		','  => substr_count( $first, ',' ),
		"\t" => substr_count( $first, "\t" ),
	);
	arsort( $count );
	$split = preg_quote( (string) key( $count ), '/' );
	$rows  = array();
	$row   = array();

	$content = rtrim( $content, "\n" );

	// Non fgetcsv(): secondo le impostazioni del server perde le lettere accentate a inizio casella.
	preg_match_all( '/(?:"([^"]*+(?:""[^"]*+)*+)"|([^' . $split . '\n]*+))(' . $split . '|\n|$)/', $content, $cells, PREG_SET_ORDER );

	foreach ( $cells as $cell ) {
		$text  = '' !== $cell[1] ? str_replace( '""', '"', $cell[1] ) : $cell[2];
		$row[] = preg_replace( '/^\'(?=\'*[=+\-@])/', '', $text );

		if ( "\n" === $cell[3] || '' === $cell[3] ) {
			$rows[] = $row;
			$row    = array();
		}

		if ( '' === $cell[3] ) {
			break; // Fine del file.
		}
	}

	return $rows;
}
