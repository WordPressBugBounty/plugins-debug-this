<?php
/**
 * Minimal, dependency-free PDF writer used by the Site Info report.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Builds a plain-text, multi-page A4 PDF (a title, headings and label/value rows).
 *
 * Why hand-written: the plugin ships without third-party libraries, so nothing external runs on
 * the server. Why Courier: it is monospaced (every glyph is 0.6 em wide), so lines can be wrapped
 * exactly with wordwrap() and no font-metrics table is needed.
 *
 * Usage: add_title(), add_heading() and add_row() in order, then render() returns the PDF bytes.
 */
class Debug_This_Pdf_Report {

	/**
	 * A4 page size in PDF points.
	 */
	const PAGE_WIDTH  = 595;
	const PAGE_HEIGHT = 842;

	/**
	 * Margin on every side, in points.
	 */
	const MARGIN = 50;

	/**
	 * Font sizes (points) of the title, headings, body text and footer.
	 */
	const SIZE_TITLE   = 16;
	const SIZE_HEADING = 12;
	const SIZE_BODY    = 9;
	const SIZE_FOOTER  = 8;

	/**
	 * Vertical distance between two text lines, in points.
	 */
	const LINE_HEIGHT = 12;

	/**
	 * Width of one Courier glyph, as a fraction of the font size.
	 */
	const GLYPH_RATIO = 0.6;

	/**
	 * Characters reserved for the label column of a row.
	 */
	const LABEL_CHARS = 24;

	/**
	 * Laid-out pages. Each page is a list of `[ x, y, font, size, text ]` text operations.
	 *
	 * @var array<int,array<int,array{0:float,1:float,2:string,3:int,4:string}>>
	 */
	private $pages = [ [] ];

	/**
	 * Current baseline position, measured from the bottom of the page.
	 *
	 * @var float
	 */
	private $y;

	/**
	 * Sets the cursor to the top of the first page.
	 */
	public function __construct() {
		$this->y = self::PAGE_HEIGHT - self::MARGIN;
	}

	/**
	 * Adds the document title, optionally followed by smaller subtitle lines.
	 *
	 * @param string   $title     Main title.
	 * @param string[] $subtitles Extra lines printed under the title (site name, date...).
	 * @return void
	 */
	public function add_title( string $title, array $subtitles = [] ): void {
		$this->add_lines( $title, 'F2', self::SIZE_TITLE, self::MARGIN, self::chars_per_line( self::SIZE_TITLE, 0 ), self::SIZE_TITLE + 6 );

		foreach ( $subtitles as $subtitle ) {
			$this->add_lines( (string) $subtitle, 'F1', self::SIZE_BODY, self::MARGIN, self::chars_per_line( self::SIZE_BODY, 0 ) );
		}
	}

	/**
	 * Adds a section heading, moving to a new page first when it would be stranded at the bottom.
	 *
	 * @param string $heading Section title.
	 * @return void
	 */
	public function add_heading( string $heading ): void {
		// Leave room for the heading plus at least two rows, so a heading never ends a page alone.
		$this->y -= self::LINE_HEIGHT;
		$this->ensure_space( self::LINE_HEIGHT * 4 );

		$this->add_lines( $heading, 'F2', self::SIZE_HEADING, self::MARGIN, self::chars_per_line( self::SIZE_HEADING, 0 ), self::LINE_HEIGHT + 4 );
	}

	/**
	 * Adds a `label  value` row. Long values wrap in their own column; arrays print one item per line.
	 *
	 * @param string          $label Row label.
	 * @param string|string[] $value Row value, or a list of values.
	 * @return void
	 */
	public function add_row( string $label, $value ): void {
		// Normalise the value to a list of printable lines (non-scalars are dropped, not printed as "Array").
		$items = is_array( $value ) ? $value : [ $value ];
		$parts = [];

		foreach ( $items as $item ) {
			if ( ! is_scalar( $item ) ) {
				continue;
			}

			$parts[] = self::wrap( (string) $item, self::chars_per_line( self::SIZE_BODY, self::LABEL_CHARS + 2 ) );
		}

		// Merge once after the loop; merging inside it would re-copy the growing array on every pass.
		$value_lines = array_merge( [], ...$parts );

		$label_lines = self::wrap( $label, self::LABEL_CHARS );
		$row_lines   = max( count( $label_lines ), count( $value_lines ), 1 );

		// Keep short rows together on a page; a very long list may still split across pages below.
		$this->ensure_space( self::LINE_HEIGHT * min( $row_lines, 3 ) );

		$value_x = self::MARGIN + ( ( self::LABEL_CHARS + 2 ) * self::SIZE_BODY * self::GLYPH_RATIO );

		for ( $i = 0; $i < $row_lines; $i++ ) {
			// A very long list continues on the next page instead of running off the bottom.
			$this->ensure_space( self::LINE_HEIGHT );

			if ( isset( $label_lines[ $i ] ) ) {
				$this->put( self::MARGIN, 'F2', self::SIZE_BODY, $label_lines[ $i ] );
			}

			if ( isset( $value_lines[ $i ] ) ) {
				$this->put( $value_x, 'F1', self::SIZE_BODY, $value_lines[ $i ] );
			}

			$this->y -= self::LINE_HEIGHT;
		}
	}

	/**
	 * Serialises the document to PDF bytes.
	 *
	 * Object layout: 1 catalog, 2 page tree, 3 regular font, 4 bold font, then one page object and
	 * one content-stream object per page.
	 *
	 * @return string The PDF file contents.
	 */
	public function render(): string {
		$total   = count( $this->pages );
		$kids    = [];
		$objects = [];

		$objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>';
		$objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Courier-Bold /Encoding /WinAnsiEncoding >>';

		foreach ( $this->pages as $index => $operations ) {
			$page_id    = 5 + ( $index * 2 );
			$content_id = $page_id + 1;
			$kids[]     = $page_id . ' 0 R';

			// The footer is added here (not while laying out) because only now is the page count known.
			// Kept as plain ASCII (not translated) so it needs no encoding conversion.
			$footer       = sprintf( 'Page %1$d of %2$d', $index + 1, $total );
			$operations[] = [ self::MARGIN, self::MARGIN / 2, 'F1', self::SIZE_FOOTER, $footer ];

			$stream = '';
			foreach ( $operations as $operation ) {
				$stream .= sprintf(
					"BT /%s %d Tf %.2f %.2f Td (%s) Tj ET\n",
					$operation[2],
					$operation[3],
					$operation[0],
					$operation[1],
					self::escape( $operation[4] )
				);
			}

			$objects[ $content_id ] = '<< /Length ' . strlen( $stream ) . " >>\nstream\n" . $stream . 'endstream';
			$objects[ $page_id ]    = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . self::PAGE_WIDTH . ' ' . self::PAGE_HEIGHT . '] '
				. '/Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ' . $content_id . ' 0 R >>';
		}

		$objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
		$objects[2] = '<< /Type /Pages /Kids [' . implode( ' ', $kids ) . '] /Count ' . $total . ' >>';
		ksort( $objects );

		// Write each object and remember its byte offset: the xref table must point at them exactly.
		$pdf     = "%PDF-1.4\n";
		$offsets = [];

		foreach ( $objects as $id => $body ) {
			$offsets[ $id ] = strlen( $pdf );
			$pdf           .= $id . " 0 obj\n" . $body . "\nendobj\n";
		}

		$xref_offset = strlen( $pdf );
		$pdf        .= "xref\n0 " . ( count( $objects ) + 1 ) . "\n0000000000 65535 f \n";

		foreach ( $offsets as $offset ) {
			// Each entry is exactly 20 bytes, as the PDF spec requires.
			$pdf .= sprintf( "%010d 00000 n \n", $offset );
		}

		$pdf .= 'trailer << /Size ' . ( count( $objects ) + 1 ) . ' /Root 1 0 R >>' . "\nstartxref\n" . $xref_offset . "\n%%EOF\n";

		return $pdf;
	}

	/**
	 * Wraps and prints a block of text starting at the cursor.
	 *
	 * @param string $text   Text to print.
	 * @param string $font   Font resource name (F1 regular, F2 bold).
	 * @param int    $size   Font size in points.
	 * @param float  $x      Left position in points.
	 * @param int    $chars  Maximum characters per line.
	 * @param int    $height Distance between lines in points.
	 * @return void
	 */
	private function add_lines( string $text, string $font, int $size, float $x, int $chars, int $height = self::LINE_HEIGHT ): void {
		foreach ( self::wrap( $text, $chars ) as $line ) {
			$this->ensure_space( $height );
			$this->put( $x, $font, $size, $line );
			$this->y -= $height;
		}
	}

	/**
	 * Starts a new page when fewer than $needed points remain above the bottom margin.
	 *
	 * @param float $needed Space required, in points.
	 * @return void
	 */
	private function ensure_space( float $needed ): void {
		// The extra half margin is kept free for the footer.
		if ( $this->y - $needed < self::MARGIN ) {
			$this->pages[] = [];
			$this->y       = self::PAGE_HEIGHT - self::MARGIN;
		}
	}

	/**
	 * Records one text operation on the current page.
	 *
	 * @param float  $x    Left position in points.
	 * @param string $font Font resource name.
	 * @param int    $size Font size in points.
	 * @param string $text Already encoded and wrapped text.
	 * @return void
	 */
	private function put( float $x, string $font, int $size, string $text ): void {
		$this->pages[ count( $this->pages ) - 1 ][] = [ $x, $this->y, $font, $size, $text ];
	}

	/**
	 * Converts text to the single-byte encoding the PDF fonts use and wraps it to a width.
	 *
	 * Converting first means one byte is one glyph, so wordwrap() widths are exact. Characters
	 * Windows-1252 cannot show become "?".
	 *
	 * @param string $text  Raw UTF-8 text.
	 * @param int    $chars Maximum characters per line.
	 * @return string[] Wrapped lines (at least one).
	 */
	private static function wrap( string $text, int $chars ): array {
		// Tabs, newlines and other control characters would break the layout: collapse them to spaces.
		$text = trim( (string) preg_replace( '/[\x00-\x1F\x7F]+/', ' ', $text ) );

		if ( function_exists( 'mb_convert_encoding' ) ) {
			$text = mb_convert_encoding( $text, 'Windows-1252', 'UTF-8' );
		} else {
			// Without mbstring only plain ASCII is safe.
			$text = (string) preg_replace( '/[^\x20-\x7E]/', '?', $text );
		}

		// cut = true splits words longer than the line (long URLs, paths) instead of overflowing.
		return explode( "\n", wordwrap( $text, max( 1, $chars ), "\n", true ) );
	}

	/**
	 * Escapes text for a PDF literal string: backslash and parentheses are special.
	 *
	 * @param string $text Text to escape.
	 * @return string
	 */
	private static function escape( string $text ): string {
		return str_replace( [ '\\', '(', ')' ], [ '\\\\', '\\(', '\\)' ], $text );
	}

	/**
	 * How many Courier characters fit on a line.
	 *
	 * @param int $size     Font size in points.
	 * @param int $indented Characters already used on the left (the label column).
	 * @return int
	 */
	private static function chars_per_line( int $size, int $indented ): int {
		$usable = self::PAGE_WIDTH - ( 2 * self::MARGIN );

		return (int) floor( $usable / ( $size * self::GLYPH_RATIO ) ) - $indented;
	}
}
