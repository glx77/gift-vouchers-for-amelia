<?php
/**
 * Renders a printable gift-voucher image (JPEG) over the bundled background,
 * using GD. Returns a file path suitable for an email attachment.
 *
 * @package GiftVouchersForAmelia
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GVFA_Voucher_Image {

	/** @var int Reference background width the layout ratios were designed for. */
	const REF_W = 1489;

	/** @var int Reference background height. */
	const REF_H = 1056;

	/** Default text colours (match the bundled gold background). */
	const DEFAULT_MAIN   = '#372d19';
	const DEFAULT_ACCENT = '#a88026';

	/**
	 * Text area per alignment setting: horizontal centre and max width, as
	 * ratios of the image width. "right" fits the bundled background (the
	 * bow takes the left side).
	 *
	 * @var array<string,array{0:float,1:float}>
	 */
	const ZONES = array(
		'left'   => array( 0.3854, 0.571 ),
		'center' => array( 0.5, 0.8 ),
		'right'  => array( 0.6146, 0.571 ),
	);

	/**
	 * Generate the voucher image for one code.
	 *
	 * @param array $data { prestation:string, code:string, months:int (0 = never expires), expires_display:string }
	 * @return string|null Absolute file path of the JPEG, or null on failure.
	 */
	public function generate( $data ) {
		if ( ! function_exists( 'imagettftext' ) || ! function_exists( 'getimagesize' ) ) {
			return null; // GD (with FreeType) unavailable.
		}

		$assets = dirname( __DIR__ ) . '/assets/';
		$bg     = apply_filters( 'gvfa_voucher_background', self::background_file() );

		if ( ! is_string( $bg ) || ! is_file( $bg ) ) {
			return null;
		}

		$img = $this->load_image( $bg );

		if ( ! $img ) {
			return null;
		}

		$w = imagesx( $img );
		$h = imagesy( $img );
		$k = $h / self::REF_H; // uniform scale factor from the reference layout.

		// Text colours from the settings. The code box is a pale tint of the
		// accent colour; the code itself stays dark enough to read on it.
		$main_rgb   = self::hex_to_rgb( (string) GVFA_Plugin::get_setting( 'voucher_color_main' ), self::DEFAULT_MAIN );
		$accent_rgb = self::hex_to_rgb( (string) GVFA_Plugin::get_setting( 'voucher_color_accent' ), self::DEFAULT_ACCENT );
		$box_rgb    = array_map(
			function ( $c ) {
				return (int) round( 255 - ( 255 - $c ) * 0.12 );
			},
			$accent_rgb
		);
		$code_rgb   = self::luminance( $main_rgb ) > 0.6 ? array( 34, 34, 34 ) : $main_rgb;

		$dark  = imagecolorallocate( $img, $main_rgb[0], $main_rgb[1], $main_rgb[2] );
		$gold  = imagecolorallocate( $img, $accent_rgb[0], $accent_rgb[1], $accent_rgb[2] );
		$boxbg = imagecolorallocate( $img, $box_rgb[0], $box_rgb[1], $box_rgb[2] );
		$codec = imagecolorallocate( $img, $code_rgb[0], $code_rgb[1], $code_rgb[2] );

		// The bundled background has no baked-in title: draw it, translated.
		// A custom background carries its own title.
		if ( self::default_background() === $bg ) {
			$this->draw_title( $img, $w, $h, $k, $accent_rgb );
		}

		$fb = $assets . 'fonts/Poppins-Bold.ttf';
		$fs = $assets . 'fonts/Poppins-SemiBold.ttf';
		$fm = $assets . 'fonts/Poppins-Medium.ttf';

		$align = (string) GVFA_Plugin::get_setting( 'voucher_align' );
		$zone  = self::ZONES[ $align ] ?? self::ZONES['right'];
		$cx    = (int) ( $w * $zone[0] );
		$maxw  = (int) ( $w * $zone[1] );

		$months = max( 0, (int) ( $data['months'] ?? 6 ) );
		$expiry = isset( $data['expires_display'] ) ? (string) $data['expires_display'] : '';

		// --- Prestation + code ---
		/* translators: %s: service or event name, printed on the voucher. */
		$title = sprintf( __( 'Service: %s', 'gift-vouchers-for-amelia' ), $data['prestation'] );
		$this->center( $img, $fb, $this->fit( $fb, 24 * $k, $title, $maxw ), (int) ( $h * 0.445 ), $cx, $dark, $title );
		$this->center( $img, $fm, 17 * $k, (int) ( $h * 0.496 ), $cx, $gold, $this->spaced( __( 'GIFT CODE', 'gift-vouchers-for-amelia' ) ) );

		$code = (string) $data['code'];
		$cw   = $this->text_w( $fb, 30 * $k, $code );
		$pad  = (int) ( 30 * $k );
		imagefilledrectangle( $img, (int) ( $cx - $cw / 2 - $pad ), (int) ( $h * 0.519 ), (int) ( $cx + $cw / 2 + $pad ), (int) ( $h * 0.568 ), $boxbg );
		imagerectangle( $img, (int) ( $cx - $cw / 2 - $pad ), (int) ( $h * 0.519 ), (int) ( $cx + $cw / 2 + $pad ), (int) ( $h * 0.568 ), $gold );
		$this->center( $img, $fb, 30 * $k, (int) ( $h * 0.555 ), $cx, $codec, $code );

		// --- Message (from settings, {months}/{expiry} placeholders) ---
		$message = (string) GVFA_Plugin::get_setting( 'voucher_message' );

		// Never expires: drop the paragraphs that talk about validity, so
		// the voucher shows no duration or date.
		if ( 0 === $months ) {
			$message = self::strip_expiry_paragraphs( $message );
		}

		$message = strtr(
			$message,
			array(
				'{months}' => (string) $months,
				'{expiry}' => $expiry,
			)
		);

		$y  = (int) ( $h * 0.625 );
		$lh = (int) ( 32 * $k );

		foreach ( preg_split( '/\r\n|\r|\n/', $message ) as $paragraph ) {
			$paragraph = trim( $paragraph );

			if ( '' === $paragraph ) {
				$y += (int) ( 12 * $k );
				continue;
			}

			$y = $this->block( $img, $fs, 20 * $k, $y, $cx, $gold, $paragraph, $maxw, $lh ) + (int) ( 12 * $k );
		}

		// --- Contact block below a divider ---
		$contact = trim( (string) GVFA_Plugin::get_setting( 'voucher_contact' ) );

		if ( '' !== $contact ) {
			$y += (int) ( 6 * $k );
			imagefilledrectangle( $img, (int) ( $cx - 200 * $k ), $y, (int) ( $cx + 200 * $k ), (int) ( $y + 2 ), $gold );
			$y += (int) ( 40 * $k );

			foreach ( preg_split( '/\r\n|\r|\n/', $contact ) as $line ) {
				$line = trim( $line );
				if ( '' === $line ) {
					continue;
				}
				$this->center( $img, $fm, 20 * $k, $y, $cx, $gold, $line );
				$y += (int) ( 36 * $k );
			}
		}

		// --- Write to a temp file in uploads ---
		$upload = wp_upload_dir();

		if ( ! empty( $upload['error'] ) ) {
			imagedestroy( $img );
			return null;
		}

		$dir = trailingslashit( $upload['basedir'] ) . 'gvfa-vouchers';
		wp_mkdir_p( $dir );

		$file = trailingslashit( $dir ) . 'bon-' . sanitize_file_name( $code ) . '.jpg';

		$ok = imagejpeg( $img, $file, 92 );
		imagedestroy( $img );

		return $ok ? $file : null;
	}

	/**
	 * Remove every paragraph (line) mentioning {months} or {expiry}.
	 *
	 * @param string $message Voucher message from the settings.
	 * @return string
	 */
	public static function strip_expiry_paragraphs( $message ) {
		$kept = array();

		foreach ( preg_split( '/\r\n|\r|\n/', $message ) as $line ) {
			if ( false === strpos( $line, '{months}' ) && false === strpos( $line, '{expiry}' ) ) {
				$kept[] = $line;
			}
		}

		// Collapse the blank lines left behind by a removed paragraph.
		return trim( (string) preg_replace( '/\n{3,}/', "\n\n", implode( "\n", $kept ) ) );
	}

	/**
	 * Lines that still talk about validity once the placeholder paragraphs are
	 * removed, i.e. a duration or date typed by hand ("Valable 3 mois…").
	 * Those would stay on a voucher that never expires.
	 *
	 * @param string $message Voucher message from the settings.
	 * @return string[]
	 */
	public static function hardcoded_expiry_lines( $message ) {
		$found = array();

		foreach ( preg_split( '/\r\n|\r|\n/', self::strip_expiry_paragraphs( $message ) ) as $line ) {
			$line = trim( $line );

			// FR + EN: valable, validité, valid, expire, expiry, expiration.
			if ( '' !== $line && preg_match( '/valab|validit|\bvalid\b|expir/iu', $line ) ) {
				$found[] = $line;
			}
		}

		return $found;
	}

	/**
	 * @return string Absolute path of the bundled background (no title on it).
	 */
	public static function default_background() {
		return dirname( __DIR__ ) . '/assets/voucher-bg.jpg';
	}

	/**
	 * Draw the translated title ("Gift Voucher" / "Bon Cadeau") in the top
	 * right area of the bundled background, in a script font with a soft
	 * shadow, on two staggered lines when it has several words.
	 *
	 * @param \GdImage $img        Image.
	 * @param int      $w          Image width.
	 * @param int      $h          Image height.
	 * @param float    $k          Scale factor from the reference layout.
	 * @param int[]    $accent_rgb Title colour.
	 */
	private function draw_title( $img, $w, $h, $k, $accent_rgb ) {
		$font  = dirname( __DIR__ ) . '/assets/fonts/GreatVibes-Regular.ttf';
		$words = preg_split( '/\s+/u', trim( __( 'Gift Voucher', 'gift-vouchers-for-amelia' ) ) );

		if ( ! $words || '' === $words[0] ) {
			return;
		}

		$shadow_rgb = array_map(
			function ( $c ) {
				return (int) round( 255 - ( 255 - $c ) * 0.35 );
			},
			$accent_rgb
		);
		$color      = imagecolorallocate( $img, $accent_rgb[0], $accent_rgb[1], $accent_rgb[2] );
		$shadow     = imagecolorallocate( $img, $shadow_rgb[0], $shadow_rgb[1], $shadow_rgb[2] );
		$offset     = (int) max( 2, 6 * $k );

		// Lines: { text, centre x, baseline y, font size, clear area min x,
		// max x } as ratios of the image size. The clear area sits between
		// the diagonal ribbon (further right near the top) and the leaves.
		if ( count( $words ) > 1 ) {
			$half  = (int) ceil( count( $words ) / 2 );
			$lines = array(
				array( implode( ' ', array_slice( $words, 0, $half ) ), 0.562, 0.227, 160 * $k, 0.46, 0.82 ),
				array( implode( ' ', array_slice( $words, $half ) ), 0.729, 0.374, 115 * $k, 0.40, 0.92 ),
			);
		} else {
			$lines = array( array( $words[0], 0.62, 0.30, 150 * $k, 0.43, 0.81 ) );
		}

		foreach ( $lines as $line ) {
			list( $text, $x_ratio, $y_ratio, $size, $min_ratio, $max_ratio ) = $line;

			$min   = $w * $min_ratio;
			$max   = $w * $max_ratio;
			$width = $this->text_w( $font, $size, $text );

			// Shrink to fit the clear area, then slide inside it.
			if ( $width > $max - $min && $width > 0 ) {
				$size  = $size * ( $max - $min ) / $width;
				$width = $this->text_w( $font, $size, $text );
			}

			$cx = (int) min( max( $w * $x_ratio, $min + $width / 2 ), $max - $width / 2 );
			$y  = (int) ( $h * $y_ratio );
			$this->center( $img, $font, $size, $y + $offset, $cx + $offset, $shadow, $text );
			$this->center( $img, $font, $size, $y, $cx, $color, $text );
		}
	}

	/**
	 * Background image: the one chosen in the settings, or the bundled one.
	 *
	 * @return string Absolute file path.
	 */
	public static function background_file() {
		$default = self::default_background();
		$id      = (int) GVFA_Plugin::get_setting( 'voucher_bg_id' );

		if ( $id && wp_attachment_is_image( $id ) ) {
			$file = get_attached_file( $id );

			if ( $file && is_file( $file ) ) {
				return $file;
			}
		}

		return $default;
	}

	/**
	 * @param string $hex      Colour like #a88026.
	 * @param string $fallback Used when $hex is invalid.
	 * @return int[] RGB triplet.
	 */
	private static function hex_to_rgb( $hex, $fallback ) {
		if ( ! preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $hex ) ) {
			$hex = $fallback;
		}

		$hex = ltrim( $hex, '#' );

		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}

		return array_map( 'hexdec', str_split( $hex, 2 ) );
	}

	/**
	 * Relative luminance, 0 (black) to 1 (white).
	 *
	 * @param int[] $rgb RGB triplet.
	 * @return float
	 */
	private static function luminance( $rgb ) {
		return ( 0.2126 * $rgb[0] + 0.7152 * $rgb[1] + 0.0722 * $rgb[2] ) / 255;
	}

	/**
	 * Load a JPEG, PNG or WebP background into a GD image.
	 *
	 * @param string $path Image path.
	 * @return \GdImage|null
	 */
	private function load_image( $path ) {
		$info = getimagesize( $path );

		if ( ! $info ) {
			return null;
		}

		// phpcs:disable WordPress.PHP.NoSilencedErrors.Discouraged -- graceful fallback on a corrupt image.
		switch ( $info[2] ) {
			case IMAGETYPE_JPEG:
				$img = @imagecreatefromjpeg( $path );
				break;
			case IMAGETYPE_PNG:
				$img = @imagecreatefrompng( $path );
				break;
			case IMAGETYPE_WEBP:
				$img = function_exists( 'imagecreatefromwebp' ) ? @imagecreatefromwebp( $path ) : false;
				break;
			default:
				return null;
		}
		// phpcs:enable WordPress.PHP.NoSilencedErrors.Discouraged

		if ( ! $img ) {
			return null;
		}

		// The voucher is saved as JPEG: flatten any transparency onto white
		// (it would otherwise turn black).
		if ( IMAGETYPE_JPEG !== $info[2] ) {
			$w    = imagesx( $img );
			$h    = imagesy( $img );
			$flat = imagecreatetruecolor( $w, $h );
			imagefill( $flat, 0, 0, imagecolorallocate( $flat, 255, 255, 255 ) );
			imagecopy( $flat, $img, 0, 0, 0, 0, $w, $h );
			imagedestroy( $img );
			$img = $flat;
		}

		return $img;
	}

	/**
	 * @param string $font Font file.
	 * @param float  $size Font size.
	 * @param string $text Text.
	 * @return int Text width in pixels.
	 */
	private function text_w( $font, $size, $text ) {
		$box = imagettfbbox( $size, 0, $font, $text );
		return (int) ( $box[2] - $box[0] );
	}

	/**
	 * Font size that keeps $text on one line within $max px (shrinks only,
	 * down to 60% of the requested size).
	 *
	 * @param string $font Font file.
	 * @param float  $size Requested font size.
	 * @param string $text Text.
	 * @param int    $max  Available width in pixels.
	 * @return float
	 */
	private function fit( $font, $size, $text, $max ) {
		$width = $this->text_w( $font, $size, $text );

		if ( $width <= $max || $width <= 0 ) {
			return $size;
		}

		return max( $size * 0.6, $size * $max / $width );
	}

	/**
	 * Letter-spaced label: "GIFT CODE" -> "G I F T   C O D E".
	 *
	 * @param string $label Label.
	 * @return string
	 */
	private function spaced( $label ) {
		$words = preg_split( '/\s+/u', trim( $label ) );

		foreach ( $words as $i => $word ) {
			$words[ $i ] = implode( ' ', (array) preg_split( '//u', $word, -1, PREG_SPLIT_NO_EMPTY ) );
		}

		return implode( '   ', $words );
	}

	/**
	 * Draw a single line centered on $cx.
	 */
	private function center( $img, $font, $size, $y, $cx, $color, $text ) {
		imagettftext( $img, $size, 0, (int) ( $cx - $this->text_w( $font, $size, $text ) / 2 ), (int) $y, $color, $font, $text );
	}

	/**
	 * Word-wrap $text to $max px and draw it centered; returns the new Y.
	 */
	private function block( $img, $font, $size, $y, $cx, $color, $text, $max, $lh ) {
		$line  = '';
		$lines = array();

		foreach ( explode( ' ', $text ) as $word ) {
			$try = '' === $line ? $word : $line . ' ' . $word;
			if ( $this->text_w( $font, $size, $try ) > $max && '' !== $line ) {
				$lines[] = $line;
				$line    = $word;
			} else {
				$line = $try;
			}
		}

		if ( '' !== $line ) {
			$lines[] = $line;
		}

		foreach ( $lines as $ln ) {
			$this->center( $img, $font, $size, $y, $cx, $color, $ln );
			$y += $lh;
		}

		return (int) $y;
	}
}
