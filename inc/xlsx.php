<?php
/**
 * Fogli Excel (.xlsx) semplici: una tabella di soli testi. Si aprono con Excel, Numbers, LibreOffice e Fogli Google.
 *
 * @package Starter_Lingue
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const STARTER_LINGUE_CELL = 32000; // Excel non accetta più di 32.767 caratteri per casella.

/**
 * Scrive il file e ne restituisce il percorso (temporaneo), oppure WP_Error.
 *
 * @param array $rows   Righe di testi; la prima è l'intestazione.
 * @param array $widths Larghezza delle colonne; 0 = nascosta.
 * @param int   $edit   Colonna da compilare (da 0): le si dà uno sfondo.
 */
function starter_lingue_xlsx_write( array $rows, array $widths, $edit ) {
	if ( ! class_exists( 'ZipArchive' ) ) {
		return new WP_Error( 'starter_lingue', __( 'Su questo server manca l\'estensione PHP "zip": senza non si possono creare né leggere file Excel.', 'starter-lingue' ) );
	}

	$cols = '';

	foreach ( $widths as $i => $width ) {
		$cols .= sprintf( '<col min="%1$d" max="%1$d" width="%2$d" customWidth="1"%3$s/>', $i + 1, $width ? $width : 5, $width ? '' : ' hidden="1"' );
	}

	$sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>' . $cols . '</cols><sheetData>';

	foreach ( array_values( $rows ) as $r => $row ) {
		$sheet .= '<row r="' . ( $r + 1 ) . '">';

		foreach ( array_values( $row ) as $c => $text ) {
			$style  = 0 === $r ? 1 : ( $c === $edit ? 3 : 2 );
			$text   = preg_replace( '/[^\x{9}\x{A}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string) $text );
			$sheet .= sprintf( '<c r="%s%d" s="%d" t="inlineStr"><is><t xml:space="preserve">%s</t></is></c>', chr( 65 + $c ), $r + 1, $style, htmlspecialchars( $text, ENT_XML1 | ENT_QUOTES, 'UTF-8' ) );
		}

		$sheet .= '</row>';
	}

	$sheet .= '</sheetData></worksheet>';
	$main   = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
	$rel    = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
	$head   = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
	$wrap   = '<alignment vertical="top" wrapText="1"/>';
	$files  = array(
		'[Content_Types].xml'        => $head . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
		'_rels/.rels'                => $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="' . $rel . '/officeDocument" Target="xl/workbook.xml"/></Relationships>',
		'xl/workbook.xml'            => $head . '<workbook xmlns="' . $main . '" xmlns:r="' . $rel . '"><sheets><sheet name="Testi" sheetId="1" r:id="rId1"/></sheets></workbook>',
		'xl/_rels/workbook.xml.rels' => $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="' . $rel . '/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="' . $rel . '/styles" Target="styles.xml"/></Relationships>',
		'xl/styles.xml'              => $head . '<styleSheet xmlns="' . $main . '"><numFmts count="0"/><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFE8EAED"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFFFF9E5"/></patternFill></fill></fills><borders count="2"><border/><border><left/><right/><top/><bottom style="thin"><color rgb="FFDADCE0"/></bottom></border></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="4"><xf/><xf fontId="1" fillId="2" borderId="1" applyFont="1" applyFill="1" applyBorder="1"/><xf numFmtId="49" borderId="1" applyNumberFormat="1" applyBorder="1" applyAlignment="1">' . $wrap . '</xf><xf numFmtId="49" fillId="3" borderId="1" applyNumberFormat="1" applyFill="1" applyBorder="1" applyAlignment="1">' . $wrap . '</xf></cellXfs></styleSheet>',
		'xl/worksheets/sheet1.xml'   => $sheet,
	);

	$path = wp_tempnam( 'starter-lingue' );
	$zip  = new ZipArchive();

	if ( true !== $zip->open( $path, ZipArchive::OVERWRITE ) ) {
		return new WP_Error( 'starter_lingue', __( 'Non riesco a creare il file.', 'starter-lingue' ) );
	}

	foreach ( $files as $name => $content ) {
		$zip->addFromString( $name, $content );
	}

	$zip->close();

	return $path;
}

/* Testo di una casella o di una voce dell'elenco condiviso: può essere a pezzi (grassetto, colori…). */
function starter_lingue_xlsx_text( $node ) {
	$text = '';

	foreach ( $node->xpath( './*[local-name()="t"] | ./*[local-name()="r"]/*[local-name()="t"]' ) as $part ) {
		$text .= (string) $part;
	}

	return str_replace( array( '_x000D_', "\r\n", "\r" ), array( '', "\n", "\n" ), $text );
}

/* Legge il primo foglio: lista di righe, ognuna colonna (da 0) => testo. */
function starter_lingue_xlsx_read( $path ) {
	$bad = new WP_Error( 'starter_lingue', __( 'Non riesco a leggere il file. Deve essere il file Excel (.xlsx) scaricato da qui.', 'starter-lingue' ) );
	$zip = class_exists( 'ZipArchive' ) ? new ZipArchive() : null;

	if ( ! $zip || true !== $zip->open( $path, ZipArchive::RDONLY ) ) {
		return $bad;
	}

	$load = static function ( $name ) use ( $zip ) {
		$stat = $zip->statName( $name );

		if ( ! $stat || $stat['size'] > 80 * MB_IN_BYTES ) {
			return null;
		}

		$content = (string) $zip->getFromName( $name );

		if ( false !== stripos( substr( $content, 0, 2000 ), '<!DOCTYPE' ) ) {
			return null; // Un foglio vero non ce l'ha mai.
		}

		$before = libxml_use_internal_errors( true );
		$xml    = simplexml_load_string( $content, 'SimpleXMLElement', LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE );
		libxml_clear_errors();
		libxml_use_internal_errors( $before );

		return $xml ? $xml : null;
	};

	// Il primo foglio della cartella di lavoro, comunque si chiami il suo file.
	$name  = 'xl/worksheets/sheet1.xml';
	$book  = $load( 'xl/workbook.xml' );
	$rels  = $load( 'xl/_rels/workbook.xml.rels' );
	$first = $book ? $book->xpath( '//*[local-name()="sheet"]' ) : array();

	if ( $first && $rels ) {
		$id = $first[0]->attributes( 'http://schemas.openxmlformats.org/officeDocument/2006/relationships' );

		foreach ( $rels->children() as $item ) {
			if ( (string) $item['Id'] === (string) $id['id'] ) {
				$target = ltrim( (string) $item['Target'], '/' );
				$name   = 0 === strpos( $target, 'xl/' ) ? $target : 'xl/' . $target;
			}
		}
	}

	$sheet = $load( $name );

	if ( ! $sheet ) {
		$zip->close();

		return $bad;
	}

	$shared = array();
	$list   = $load( 'xl/sharedStrings.xml' );

	foreach ( $list ? $list->xpath( '/*/*[local-name()="si"]' ) : array() as $item ) {
		$shared[] = starter_lingue_xlsx_text( $item );
	}

	$zip->close();
	$rows = array();

	foreach ( $sheet->xpath( '//*[local-name()="sheetData"]/*[local-name()="row"]' ) as $row ) {
		$cells = array();
		$next  = 0;

		foreach ( $row->xpath( './*[local-name()="c"]' ) as $cell ) {
			$col = $next;

			if ( preg_match( '/^([A-Z]+)\d+$/', (string) $cell['r'], $m ) ) {
				$col = 0;

				foreach ( str_split( $m[1] ) as $letter ) {
					$col = $col * 26 + ord( $letter ) - 64;
				}
				--$col;
			}

			$next  = $col + 1;
			$type  = (string) $cell['t'];
			$value = $cell->xpath( './*[local-name()="v"]' );
			$value = $value ? (string) $value[0] : '';

			if ( 's' === $type ) {
				$value = isset( $shared[ (int) $value ] ) ? $shared[ (int) $value ] : '';
			} elseif ( 'inlineStr' === $type ) {
				$inline = $cell->xpath( './*[local-name()="is"]' );
				$value  = $inline ? starter_lingue_xlsx_text( $inline[0] ) : '';
			} elseif ( 'e' === $type ) {
				$value = '';
			}

			$cells[ $col ] = str_replace( array( '_x000D_', "\r\n", "\r" ), array( '', "\n", "\n" ), $value );
		}

		$rows[] = $cells;
	}

	return $rows;
}
