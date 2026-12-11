<?php
/**
 * Admin screen: settings (validity, booking URL) + the "sync services" list.
 *
 * @package GiftVouchersForAmelia
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GVFA_Admin {

	/** @var GVFA_Sync */
	private $sync;

	/** @var string Hook suffix of the settings page (for asset loading). */
	private $page_hook = '';

	public function __construct( GVFA_Sync $sync ) {
		$this->sync = $sync;
	}

	public function register_hooks() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_post_gvfa_save_settings', array( $this, 'handle_save_settings' ) );
		add_action( 'admin_post_gvfa_sync', array( $this, 'handle_sync' ) );
		add_action( 'admin_post_gvfa_preview_voucher', array( $this, 'handle_preview' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Media library + colour picker, on the settings page only.
	 *
	 * @param string $hook Current admin page hook suffix.
	 */
	public function enqueue_assets( $hook ) {
		if ( ! $this->page_hook || $hook !== $this->page_hook ) {
			return;
		}

		wp_enqueue_media();
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'wp-color-picker' );

		$i18n = array(
			'title'  => __( 'Voucher background', 'gift-vouchers-for-amelia' ),
			'button' => __( 'Use this image', 'gift-vouchers-for-amelia' ),
		);

		wp_add_inline_script(
			'wp-color-picker',
			'jQuery(function($){'
			. 'var i18n=' . wp_json_encode( $i18n ) . ',frame;'
			. '$(".gvfa-color").wpColorPicker();'
			. '$("#gvfa_bg_choose").on("click",function(e){e.preventDefault();'
			. 'if(!frame){frame=wp.media({title:i18n.title,button:{text:i18n.button},library:{type:["image/jpeg","image/png","image/webp"]},multiple:false});'
			. 'frame.on("select",function(){var a=frame.state().get("selection").first().toJSON(),u=(a.sizes&&a.sizes.medium)?a.sizes.medium.url:a.url;'
			. '$("#gvfa_bg_id").val(a.id);$("#gvfa_bg_preview").attr("src",u);$("#gvfa_bg_remove").show();});}'
			. 'frame.open();});'
			. '$("#gvfa_bg_remove").on("click",function(e){e.preventDefault();var p=$("#gvfa_bg_preview");'
			. '$("#gvfa_bg_id").val("0");p.attr("src",p.data("default"));$(this).hide();});'
			. '});'
		);
	}

	public function add_menu() {
		$this->page_hook = (string) add_submenu_page(
			'woocommerce',
			__( 'Gift Vouchers', 'gift-vouchers-for-amelia' ),
			__( 'Gift Vouchers', 'gift-vouchers-for-amelia' ),
			'manage_woocommerce',
			'gvfa-vouchers',
			array( $this, 'render_page' )
		);
	}

	public function handle_save_settings() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Access denied.', 'gift-vouchers-for-amelia' ) );
		}

		check_admin_referer( 'gvfa_save_settings' );

		$settings = array(
			'validity_months' => max( 1, absint( wp_unslash( $_POST['validity_months'] ?? 6 ) ) ),
			'no_expiry'       => isset( $_POST['no_expiry'] ) ? 1 : 0,
			'booking_url'     => esc_url_raw( wp_unslash( $_POST['booking_url'] ?? '' ) ),
			'voucher_attach'  => isset( $_POST['voucher_attach'] ) ? 1 : 0,
			'voucher_message' => sanitize_textarea_field( wp_unslash( $_POST['voucher_message'] ?? '' ) ),
			'voucher_contact' => sanitize_textarea_field( wp_unslash( $_POST['voucher_contact'] ?? '' ) ),
		);

		$bg_id  = absint( wp_unslash( $_POST['voucher_bg_id'] ?? 0 ) );
		$align  = sanitize_key( wp_unslash( $_POST['voucher_align'] ?? '' ) );
		$main   = sanitize_hex_color( wp_unslash( $_POST['voucher_color_main'] ?? '' ) );
		$accent = sanitize_hex_color( wp_unslash( $_POST['voucher_color_accent'] ?? '' ) );

		$settings['voucher_bg_id']        = $bg_id && wp_attachment_is_image( $bg_id ) ? $bg_id : 0;
		$settings['voucher_align']        = isset( GVFA_Voucher_Image::ZONES[ $align ] ) ? $align : 'right';
		$settings['voucher_color_main']   = $main ? $main : GVFA_Voucher_Image::DEFAULT_MAIN;
		$settings['voucher_color_accent'] = $accent ? $accent : GVFA_Voucher_Image::DEFAULT_ACCENT;

		update_option( GVFA_Plugin::OPTION_KEY, $settings );

		$this->redirect_back( array( 'gvfa_notice' => 'saved' ) );
	}

	public function handle_sync() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Access denied.', 'gift-vouchers-for-amelia' ) );
		}

		check_admin_referer( 'gvfa_sync' );

		$checked = isset( $_POST['gvfa_services'] ) && is_array( $_POST['gvfa_services'] )
			? array_map( 'intval', wp_unslash( $_POST['gvfa_services'] ) )
			: array();

		$checked_events = isset( $_POST['gvfa_events'] ) && is_array( $_POST['gvfa_events'] )
			? array_map( 'intval', wp_unslash( $_POST['gvfa_events'] ) )
			: array();

		$result = $this->sync->sync_selected( $checked, $checked_events );

		set_transient( 'gvfa_sync_result_' . get_current_user_id(), $result, 60 );

		$this->redirect_back( array( 'gvfa_notice' => 'synced' ) );
	}

	/**
	 * @param array $args Query args to add to the settings page URL.
	 */
	private function redirect_back( $args ) {
		$url = add_query_arg(
			array_merge( array( 'page' => 'gvfa-vouchers' ), $args ),
			admin_url( 'admin.php' )
		);

		wp_safe_redirect( $url );
		exit;
	}

	public function render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Access denied.', 'gift-vouchers-for-amelia' ) );
		}

		$settings    = GVFA_Plugin::get_settings();
		$notice      = isset( $_GET['gvfa_notice'] ) ? sanitize_key( wp_unslash( $_GET['gvfa_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only notice flag.
		$page_id     = (int) get_option( GVFA_Plugin::PAGE_OPTION, 0 );
		$page_link   = $page_id ? get_permalink( $page_id ) : '';
		$amelia_ok   = GVFA_Plugin::amelia_active();
		$nb_products = $this->sync->count_voucher_products();

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Gift Vouchers', 'gift-vouchers-for-amelia' ) . '</h1>';

		if ( 'saved' === $notice ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'gift-vouchers-for-amelia' ) . '</p></div>';
		}

		if ( 'synced' === $notice ) {
			$result = get_transient( 'gvfa_sync_result_' . get_current_user_id() );
			delete_transient( 'gvfa_sync_result_' . get_current_user_id() );

			if ( is_array( $result ) ) {
				$msg = sprintf(
					/* translators: 1: created count, 2: updated count, 3: drafted count, 4: total services and events. */
					__( 'Sync complete: <strong>%1$d</strong> created, <strong>%2$d</strong> updated, <strong>%3$d</strong> set to draft (out of %4$d services and events).', 'gift-vouchers-for-amelia' ),
					(int) $result['created'],
					(int) $result['updated'],
					(int) ( $result['drafted'] ?? 0 ),
					(int) $result['total']
				);
				echo '<div class="notice notice-success is-dismissible"><p>' . wp_kses_post( $msg ) . '</p></div>';

				if ( ! empty( $result['errors'] ) ) {
					echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html( implode( ' ', $result['errors'] ) ) . '</p></div>';
				}
			}
		}

		if ( ! empty( $settings['no_expiry'] ) && ! empty( $settings['voucher_attach'] ) ) {
			$hardcoded = GVFA_Voucher_Image::hardcoded_expiry_lines( $settings['voucher_message'] );

			if ( $hardcoded ) {
				echo '<div class="notice notice-warning"><p>'
					. esc_html__( 'Vouchers are set to never expire, but the voucher message still mentions a validity period typed by hand. These lines will be printed on the voucher:', 'gift-vouchers-for-amelia' )
					. '</p><ul style="list-style:disc;margin-left:2em;">';
				foreach ( $hardcoded as $line ) {
					echo '<li><em>' . esc_html( $line ) . '</em></li>';
				}
				echo '</ul><p>'
					. esc_html__( 'Remove them from the voucher message, or replace the duration with {months} so they are left out automatically.', 'gift-vouchers-for-amelia' )
					. '</p></div>';
			}
		}

		if ( ! $amelia_ok ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'The Amelia tables were not found. The plugin will not be able to generate coupons.', 'gift-vouchers-for-amelia' ) . '</p></div>';
		}

		// --- Settings form ---
		echo '<h2>' . esc_html__( 'Settings', 'gift-vouchers-for-amelia' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'gvfa_save_settings' );
		echo '<input type="hidden" name="action" value="gvfa_save_settings">';
		echo '<table class="form-table"><tbody>';

		echo '<tr><th scope="row"><label for="gvfa_validity">' . esc_html__( 'Validity duration (months)', 'gift-vouchers-for-amelia' ) . '</label></th>';
		echo '<td><input name="validity_months" id="gvfa_validity" type="number" min="1" step="1" value="' . esc_attr( (string) $settings['validity_months'] ) . '" class="small-text"> '
			. '<p class="description">' . esc_html__( 'How long a voucher stays valid after purchase (default: 6 months).', 'gift-vouchers-for-amelia' ) . '</p>'
			. '<p><label><input type="checkbox" name="no_expiry" id="gvfa_no_expiry" value="1" ' . checked( ! empty( $settings['no_expiry'] ), true, false ) . '> '
			. esc_html__( 'Vouchers never expire', 'gift-vouchers-for-amelia' ) . '</label></p>'
			. '<p class="description">' . esc_html__( 'No expiry date is set on the Amelia coupon, and none is shown in the emails or on the voucher. Some laws require it (e.g. Ontario). Only applies to vouchers generated from now on.', 'gift-vouchers-for-amelia' ) . '</p>'
			. '<script>(function(){var c=document.getElementById("gvfa_no_expiry"),m=document.getElementById("gvfa_validity");function t(){m.readOnly=c.checked;}c.addEventListener("change",t);t();})();</script>'
			. '</td></tr>';

		echo '<tr><th scope="row"><label for="gvfa_booking">' . esc_html__( 'Booking page', 'gift-vouchers-for-amelia' ) . '</label></th>';
		echo '<td><input name="booking_url" id="gvfa_booking" type="url" value="' . esc_attr( $settings['booking_url'] ) . '" class="regular-text"> '
			. '<p class="description">' . esc_html__( 'Link included in the email so the customer can book and enter their code.', 'gift-vouchers-for-amelia' ) . '</p></td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Printable voucher', 'gift-vouchers-for-amelia' ) . '</th>';
		echo '<td><label><input type="checkbox" name="voucher_attach" value="1" ' . checked( ! empty( $settings['voucher_attach'] ), true, false ) . '> '
			. esc_html__( 'Attach a printable gift voucher (image) to the buyer email.', 'gift-vouchers-for-amelia' ) . '</label></td></tr>';

		echo '<tr><th scope="row"><label for="gvfa_voucher_message">' . esc_html__( 'Voucher message', 'gift-vouchers-for-amelia' ) . '</label></th>';
		echo '<td><textarea name="voucher_message" id="gvfa_voucher_message" rows="6" class="large-text">' . esc_textarea( $settings['voucher_message'] ) . '</textarea>'
			. '<p class="description">' . esc_html__( 'Text printed on the voucher. Use {months} for the validity duration and {expiry} for the expiry date. When vouchers never expire, paragraphs containing these placeholders are left out.', 'gift-vouchers-for-amelia' ) . '</p></td></tr>';

		echo '<tr><th scope="row"><label for="gvfa_voucher_contact">' . esc_html__( 'Voucher footer / contact', 'gift-vouchers-for-amelia' ) . '</label></th>';
		echo '<td><textarea name="voucher_contact" id="gvfa_voucher_contact" rows="2" class="large-text">' . esc_textarea( $settings['voucher_contact'] ) . '</textarea></td></tr>';

		$this->render_branding_rows( $settings );

		echo '</tbody></table>';
		submit_button( __( 'Save settings', 'gift-vouchers-for-amelia' ) );
		echo '</form>';

		echo '<hr>';

		// --- Sync ---
		echo '<h2>' . esc_html__( 'Services and events to offer as gift vouchers', 'gift-vouchers-for-amelia' ) . '</h2>';
		echo '<p>' . wp_kses_post(
			__( 'Tick the services and events you want to sell as gift vouchers. A virtual WooCommerce product (name + price) is created and published for each checked item, in the "Gift Vouchers" category. <strong>Unchecking</strong> an already-published item moves its product back to <strong>draft</strong> (removed from the shop but kept — re-checking republishes it).', 'gift-vouchers-for-amelia' )
		) . '</p>';
		echo '<p>' . esc_html__( 'Published gift voucher products:', 'gift-vouchers-for-amelia' ) . ' <strong>' . (int) $nb_products . '</strong></p>';

		$services = $this->sync->get_services();
		$events   = $this->sync->get_events();

		if ( ! $services && ! $events ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'No visible Amelia service or upcoming event found.', 'gift-vouchers-for-amelia' ) . '</p></div>';
		} else {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'gvfa_sync' );
			echo '<input type="hidden" name="action" value="gvfa_sync">';

			echo '<h3>' . esc_html__( 'Services', 'gift-vouchers-for-amelia' ) . '</h3>';

			if ( $services ) {
				$this->render_entity_table( 'gvfa_services', $services, __( 'Service', 'gift-vouchers-for-amelia' ) );
			} else {
				echo '<p>' . esc_html__( 'No visible Amelia service found.', 'gift-vouchers-for-amelia' ) . '</p>';
			}

			echo '<h3>' . esc_html__( 'Events', 'gift-vouchers-for-amelia' ) . '</h3>';
			echo '<p class="description">' . esc_html__( 'Upcoming events only. An event voucher is worth one place (at its price, or the cheapest ticket with custom pricing) and is valid on every date of a recurring event. Products of events that are over are set to draft on the next save.', 'gift-vouchers-for-amelia' ) . '</p>';

			if ( $events ) {
				$this->render_entity_table( 'gvfa_events', $events, __( 'Event', 'gift-vouchers-for-amelia' ), true );
			} else {
				echo '<p>' . esc_html__( 'No upcoming Amelia event found.', 'gift-vouchers-for-amelia' ) . '</p>';
			}

			submit_button( __( 'Save selection', 'gift-vouchers-for-amelia' ) );
			echo '</form>';

			// Master checkbox toggles (one per table).
			echo '<script>document.querySelectorAll(".gvfa-check-all").forEach(function(a){'
				. 'a.addEventListener("change",function(){a.closest("table").querySelectorAll("tbody input[type=checkbox]").forEach(function(c){c.checked=a.checked;});});});</script>';
		}

		if ( $page_link ) {
			echo '<hr><p>' . esc_html__( 'Public page:', 'gift-vouchers-for-amelia' ) . ' <a href="' . esc_url( $page_link ) . '" target="_blank">' . esc_html( $page_link ) . '</a></p>';
		}

		echo '</div>';
	}

	/**
	 * Printable voucher branding: background, text position, colours.
	 *
	 * @param array $settings Current settings.
	 */
	private function render_branding_rows( $settings ) {
		$default_url = plugin_dir_url( __DIR__ ) . 'assets/voucher-bg.jpg'; // Plugin root URL (this file is in includes/).
		$bg_id       = (int) $settings['voucher_bg_id'];
		$bg_url      = $bg_id ? wp_get_attachment_image_url( $bg_id, 'medium' ) : '';

		echo '<tr><th scope="row">' . esc_html__( 'Voucher background', 'gift-vouchers-for-amelia' ) . '</th><td>'
			. '<p><img id="gvfa_bg_preview" src="' . esc_url( $bg_url ? $bg_url : $default_url ) . '" data-default="' . esc_url( $default_url ) . '" alt="" style="max-width:300px;height:auto;border:1px solid #dcdcde;"></p>'
			. '<input type="hidden" name="voucher_bg_id" id="gvfa_bg_id" value="' . esc_attr( (string) $bg_id ) . '">'
			. '<p><button type="button" class="button" id="gvfa_bg_choose">' . esc_html__( 'Choose an image', 'gift-vouchers-for-amelia' ) . '</button> '
			. '<button type="button" class="button-link button-link-delete" id="gvfa_bg_remove"' . ( $bg_id ? '' : ' style="display:none;"' ) . '>' . esc_html__( 'Use the default background', 'gift-vouchers-for-amelia' ) . '</button></p>'
			. '<p class="description">' . esc_html__( 'Your branded design (JPEG, PNG or WebP), landscape, ideally 1500 × 1060 px or larger. Include your logo and title in the image, and leave a clear area for the text: the service name, the gift code, the message and the footer are printed from about 45% of the height downwards.', 'gift-vouchers-for-amelia' ) . '</p>'
			. '</td></tr>';

		$positions = array(
			'right'  => __( 'Right (default design)', 'gift-vouchers-for-amelia' ),
			'center' => __( 'Centre', 'gift-vouchers-for-amelia' ),
			'left'   => __( 'Left', 'gift-vouchers-for-amelia' ),
		);

		echo '<tr><th scope="row"><label for="gvfa_voucher_align">' . esc_html__( 'Text position', 'gift-vouchers-for-amelia' ) . '</label></th><td>'
			. '<select name="voucher_align" id="gvfa_voucher_align">';
		foreach ( $positions as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '" ' . selected( $settings['voucher_align'], $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select><p class="description">' . esc_html__( 'Which part of the image the text is centred in.', 'gift-vouchers-for-amelia' ) . '</p></td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Text colours', 'gift-vouchers-for-amelia' ) . '</th><td>'
			. '<p><label>' . esc_html__( 'Main (service name, code)', 'gift-vouchers-for-amelia' ) . '<br>'
			. '<input type="text" name="voucher_color_main" class="gvfa-color" value="' . esc_attr( $settings['voucher_color_main'] ) . '" data-default-color="' . esc_attr( GVFA_Voucher_Image::DEFAULT_MAIN ) . '"></label></p>'
			. '<p><label>' . esc_html__( 'Accent (labels, message, footer, code frame)', 'gift-vouchers-for-amelia' ) . '<br>'
			. '<input type="text" name="voucher_color_accent" class="gvfa-color" value="' . esc_attr( $settings['voucher_color_accent'] ) . '" data-default-color="' . esc_attr( GVFA_Voucher_Image::DEFAULT_ACCENT ) . '"></label></p>'
			. '</td></tr>';

		$preview = wp_nonce_url( admin_url( 'admin-post.php?action=gvfa_preview_voucher' ), 'gvfa_preview_voucher' );

		echo '<tr><th scope="row">' . esc_html__( 'Preview', 'gift-vouchers-for-amelia' ) . '</th><td>'
			. '<a class="button" href="' . esc_url( $preview ) . '" target="_blank" rel="noopener">' . esc_html__( 'Preview the voucher', 'gift-vouchers-for-amelia' ) . '</a>'
			. '<p class="description">' . esc_html__( 'Shows a sample voucher with the saved settings. Save your changes first.', 'gift-vouchers-for-amelia' ) . '</p>'
			. '</td></tr>';
	}

	/**
	 * Stream a sample voucher image built with the saved settings.
	 */
	public function handle_preview() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Access denied.', 'gift-vouchers-for-amelia' ) );
		}

		check_admin_referer( 'gvfa_preview_voucher' );

		$months = GVFA_Plugin::validity_months(); // 0 = never expires.
		$file   = ( new GVFA_Voucher_Image() )->generate(
			array(
				'prestation'      => __( 'Sample service', 'gift-vouchers-for-amelia' ),
				'code'            => 'GIFT-ABCD-1234',
				'months'          => $months,
				'expires_display' => $months ? wp_date( 'd/m/Y', strtotime( "+{$months} months" ) ) : '',
			)
		);

		if ( ! $file ) {
			wp_die( esc_html__( 'The voucher could not be generated. The PHP GD extension (with FreeType) is required, and the background must be a valid JPEG, PNG or WebP image.', 'gift-vouchers-for-amelia' ) );
		}

		nocache_headers();
		header( 'Content-Type: image/jpeg' );
		header( 'Content-Length: ' . filesize( $file ) );
		readfile( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streaming a generated image to the browser.
		wp_delete_file( $file );
		exit;
	}

	/**
	 * Checkbox table of services or events.
	 *
	 * @param string   $field     POST array name (gvfa_services / gvfa_events).
	 * @param object[] $items     Rows from GVFA_Sync::get_services() / get_events().
	 * @param string   $label     Name column header.
	 * @param bool     $show_date Whether to add the "Next date" column.
	 */
	private function render_entity_table( $field, $items, $label, $show_date = false ) {
		echo '<table class="wp-list-table widefat fixed striped" style="max-width:760px;margin-top:10px;">';
		echo '<thead><tr>'
			. '<td class="check-column" style="width:2.2em;"><input type="checkbox" class="gvfa-check-all"></td>'
			. '<th>' . esc_html( $label ) . '</th>'
			. ( $show_date ? '<th style="width:150px;">' . esc_html__( 'Next date', 'gift-vouchers-for-amelia' ) . '</th>' : '' )
			. '<th style="width:120px;">' . esc_html__( 'Price', 'gift-vouchers-for-amelia' ) . '</th>'
			. '<th style="width:140px;">' . esc_html__( 'Current status', 'gift-vouchers-for-amelia' ) . '</th>'
			. '</tr></thead><tbody>';

		foreach ( $items as $s ) {
			switch ( $s->status ) {
				case 'publish':
					$state = '<span style="color:#008a20;">● ' . esc_html__( 'Published', 'gift-vouchers-for-amelia' ) . '</span>';
					break;
				case 'draft':
					$state = '<span style="color:#996800;">● ' . esc_html__( 'Draft', 'gift-vouchers-for-amelia' ) . '</span>';
					break;
				case '':
					$state = '<span style="color:#787c82;">— ' . esc_html__( 'Not created', 'gift-vouchers-for-amelia' ) . '</span>';
					break;
				default:
					$state = esc_html( $s->status );
			}

			// Amelia stores event dates in UTC.
			$date = $show_date && ! empty( $s->next_date )
				? '<td>' . esc_html( wp_date( get_option( 'date_format' ), strtotime( $s->next_date . ' UTC' ) ) ) . '</td>'
				: ( $show_date ? '<td>—</td>' : '' );

			printf(
				'<tr>'
				. '<th scope="row" class="check-column"><input type="checkbox" name="%1$s[]" value="%2$d" %3$s></th>'
				. '<td><label>%4$s</label></td>'
				. '%5$s'
				. '<td>%6$s</td>'
				. '<td>%7$s</td>'
				. '</tr>',
				esc_attr( $field ),
				(int) $s->id,
				checked( $s->is_synced, true, false ),
				esc_html( $s->name ),
				$date, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
				wp_kses_post( wc_price( (float) $s->price ) ),
				wp_kses_post( $state )
			);
		}

		echo '</tbody></table>';
	}
}
