<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class PVB_Plugin {
	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) self::$instance = new self();
		return self::$instance;
	}

	private function __construct() {
		add_shortcode( 'pet_vet_booking', array( $this, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_menu', array( $this, 'admin_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_assets' ) );
		add_action( 'woocommerce_product_options_general_product_data', array( $this, 'product_extra_fields' ) );
		add_action( 'woocommerce_admin_process_product_object', array( $this, 'save_product_extra_fields' ) );

		add_action( 'wp_ajax_pvb_check_availability', array( $this, 'ajax_check_availability' ) );
		add_action( 'wp_ajax_nopriv_pvb_check_availability', array( $this, 'ajax_check_availability' ) );
		add_action( 'wp_ajax_pvb_get_products', array( $this, 'ajax_get_products' ) );
		add_action( 'wp_ajax_nopriv_pvb_get_products', array( $this, 'ajax_get_products' ) );
		add_action( 'wp_ajax_pvb_submit_booking', array( $this, 'ajax_submit_booking' ) );
		add_action( 'wp_ajax_nopriv_pvb_submit_booking', array( $this, 'ajax_submit_booking' ) );
		add_action( 'wp_ajax_pvb_sticker_studio_preview', array( $this, 'ajax_sticker_studio_preview' ) );

		add_filter( 'woocommerce_get_item_data', array( $this, 'display_cart_item_data' ), 10, 2 );
		add_action( 'woocommerce_cart_calculate_fees', array( $this, 'add_cart_extra_fees' ) );
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'add_order_item_meta' ), 10, 4 );
		add_action( 'woocommerce_checkout_create_order', array( $this, 'add_order_contact_meta' ), 10, 2 );
		add_filter( 'woocommerce_checkout_get_value', array( $this, 'prefill_checkout_values' ), 10, 2 );
	}

	public function assets() {
		wp_register_style( 'pvb-style', PVB_URL . 'assets/pvb.css', array(), PVB_VERSION );
		wp_register_script( 'pvb-script', PVB_URL . 'assets/pvb.js', array(), PVB_VERSION, true );

		wp_localize_script( 'pvb-script', 'PVB', array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'pvb_nonce' ),
			'cartUrl' => function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/cart' ),
		) );
	}

	public function shortcode( $atts ) {
		wp_enqueue_style( 'pvb-style' );
		wp_enqueue_script( 'pvb-script' );
		ob_start();
		include PVB_PATH . 'includes/template-booking.php';
		return ob_get_clean();
	}

	private function verify_nonce() {
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'pvb_nonce' ) ) {
			wp_send_json_error( array( 'message' => 'Invalid nonce' ), 403 );
		}
	}

	public function admin_menu() {
		add_submenu_page(
			'woocommerce',
			'Pet Bookings',
			'Pet Bookings',
			'manage_woocommerce',
			'pvb-bookings',
			array( $this, 'render_admin_bookings_page' )
		);

		add_submenu_page(
			'woocommerce',
			'Pet Booking Settings',
			'Pet Booking Settings',
			'manage_woocommerce',
			'pvb-settings',
			array( $this, 'render_admin_settings_page' )
		);
	}

	public function admin_assets( $hook ) {
		if ( ! in_array( $hook, array( 'woocommerce_page_pvb-bookings', 'woocommerce_page_pvb-settings' ), true ) ) return;
		wp_enqueue_style( 'pvb-admin', PVB_URL . 'assets/pvb-admin.css', array(), PVB_VERSION );
	}

	public function register_settings() {
		register_setting(
			'pvb_settings',
			'pvb_sticker_studio_product_id',
			array(
				'type'              => 'integer',
				'sanitize_callback' => 'absint',
				'default'           => 0,
			)
		);

		add_settings_section(
			'pvb_general_settings',
			'General Settings',
			function () {
				echo '<p>Configure shared settings for the Pet Vet Booking workflow.</p>';
			},
			'pvb-settings'
		);

		add_settings_field(
			'pvb_sticker_studio_product_id',
			'Sticker Studio Product ID',
			array( $this, 'render_sticker_studio_product_id_field' ),
			'pvb-settings',
			'pvb_general_settings'
		);
	}

	public function render_sticker_studio_product_id_field() {
		$product_id = $this->get_sticker_studio_product_id();
		$product    = $product_id ? wc_get_product( $product_id ) : false;
		$preview    = $product ? $this->get_sticker_studio_preview_data( $product ) : null;
		?>
		<div class="pvb-settings-flip" data-nonce="<?php echo esc_attr( wp_create_nonce( 'pvb_nonce' ) ); ?>">
			<div class="pvb-settings-flip-card" data-preview-card>
				<div class="pvb-settings-face pvb-settings-face-front">
					<div class="pvb-settings-eyebrow">Sticker Studio</div>
					<h2>Assign the product behind the experience</h2>
					<p class="pvb-settings-copy">Use a WooCommerce product ID so Sticker Studio always points to the correct product while keeping the admin flow quick and visual.</p>
					<div class="pvb-settings-field-row">
						<label for="pvb-sticker-studio-product-id" class="screen-reader-text">Sticker Studio Product ID</label>
						<input
							id="pvb-sticker-studio-product-id"
							type="number"
							min="0"
							step="1"
							name="pvb_sticker_studio_product_id"
							value="<?php echo esc_attr( $product_id ); ?>"
							class="small-text"
							data-preview-input
						/>
						<button type="button" class="button button-secondary" data-preview-trigger>Live Preview</button>
					</div>
					<p class="description">Enter the WooCommerce product ID that should be used for Sticker Studio.</p>
					<?php if ( $product ) : ?>
						<p class="description">Current product: <strong><?php echo esc_html( $product->get_name() ); ?></strong></p>
					<?php elseif ( $product_id ) : ?>
						<p class="description">No published WooCommerce product was found for ID <?php echo esc_html( $product_id ); ?>.</p>
					<?php endif; ?>
					<div class="pvb-settings-prompt">
						<strong>Enhanced direction</strong>
						<p>Create a polished live preview for the Sticker Studio setting. When the admin clicks Live Preview, the entire settings card should rotate in a smooth 3D flip animation and reveal the selected product preview on the back, including image, title, price, and a short summary.</p>
					</div>
				</div>
				<div class="pvb-settings-face pvb-settings-face-back">
					<div class="pvb-settings-back-head">
						<div>
							<div class="pvb-settings-eyebrow">Live Preview</div>
							<h2>Sticker Studio Product</h2>
						</div>
						<button type="button" class="button-link" data-preview-back>Back</button>
					</div>
					<div class="pvb-preview-shell" data-preview-shell>
						<?php if ( $preview ) : ?>
							<?php $this->render_sticker_studio_preview_markup( $preview ); ?>
						<?php else : ?>
							<div class="pvb-preview-empty" data-preview-empty>
								<p>Enter a valid product ID, then click Live Preview to flip this section and inspect the Sticker Studio product.</p>
							</div>
						<?php endif; ?>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	public function render_admin_settings_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) return;
		?>
		<div class="wrap pvb-admin pvb-admin-settings">
			<div class="pvb-admin-hero">
				<h1>Pet Booking Settings</h1>
				<p>Configure the Sticker Studio product and preview the experience before saving.</p>
			</div>
			<form method="post" action="options.php" class="pvb-settings-form">
				<?php
				settings_fields( 'pvb_settings' );
				do_settings_sections( 'pvb-settings' );
				submit_button( 'Save Settings' );
				?>
			</form>
		</div>
		<script>
			(function(){
				const root = document.querySelector('.pvb-settings-flip');
				if(!root) return;
				const card = root.querySelector('[data-preview-card]');
				const input = root.querySelector('[data-preview-input]');
				const shell = root.querySelector('[data-preview-shell]');
				const trigger = root.querySelector('[data-preview-trigger]');
				const back = root.querySelector('[data-preview-back]');
				const nonce = root.dataset.nonce || '';

				function setLoading(){
					shell.innerHTML = '<div class="pvb-preview-loading"><span></span><span></span><span></span></div>';
				}

				function setError(message){
					shell.innerHTML = '<div class="pvb-preview-empty"><p>' + message + '</p></div>';
				}

				function renderPreview(data){
					const image = data.image ? '<img src="' + data.image + '" alt="">' : '';
					const summary = data.summary ? '<p>' + data.summary + '</p>' : '<p>No product summary available.</p>';
					shell.innerHTML = '' +
						'<article class="pvb-preview-card">' +
							'<div class="pvb-preview-media">' + image + '</div>' +
							'<div class="pvb-preview-content">' +
								'<div class="pvb-preview-badge">WooCommerce Product #' + data.id + '</div>' +
								'<h3>' + data.name + '</h3>' +
								'<div class="pvb-preview-price">' + data.price_html + '</div>' +
								summary +
							'</div>' +
						'</article>';
				}

				function flipToPreview(){
					card.classList.add('is-flipped');
				}

				function flipToFront(){
					card.classList.remove('is-flipped');
				}

				if(trigger){
					trigger.addEventListener('click', function(){
						const productId = parseInt(input.value || '0', 10);
						if(!productId){
							setError('Add a product ID first so the live preview has something real to show.');
							flipToPreview();
							return;
						}

						setLoading();
						fetch(ajaxurl, {
							method: 'POST',
							headers: {'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'},
							body: new URLSearchParams({
								action: 'pvb_sticker_studio_preview',
								nonce: nonce,
								product_id: String(productId)
							})
						})
						.then(function(response){ return response.json(); })
						.then(function(response){
							if(!response.success || !response.data){
								setError((response.data && response.data.message) ? response.data.message : 'Preview could not be loaded.');
								flipToPreview();
								return;
							}
							renderPreview(response.data);
							flipToPreview();
						})
						.catch(function(){
							setError('Preview could not be loaded.');
							flipToPreview();
						});
					});
				}

				if(back){
					back.addEventListener('click', flipToFront);
				}
			})();
		</script>
		<?php
	}

	public function get_sticker_studio_product_id() {
		return absint( get_option( 'pvb_sticker_studio_product_id', 0 ) );
	}

	private function get_sticker_studio_preview_data( $product ) {
		if ( ! $product instanceof WC_Product ) return null;

		return array(
			'id'         => $product->get_id(),
			'name'       => esc_html( $product->get_name() ),
			'price_html' => wp_kses_post( $product->get_price_html() ?: wc_price( (float) $product->get_price() ) ),
			'summary'    => esc_html( wp_trim_words( wp_strip_all_tags( $product->get_short_description() ?: $product->get_description() ), 28 ) ),
			'image'      => esc_url( wp_get_attachment_image_url( $product->get_image_id(), 'large' ) ?: wc_placeholder_img_src() ),
		);
	}

	private function render_sticker_studio_preview_markup( $preview ) {
		?>
		<article class="pvb-preview-card">
			<div class="pvb-preview-media">
				<img src="<?php echo esc_url( $preview['image'] ?? '' ); ?>" alt="">
			</div>
			<div class="pvb-preview-content">
				<div class="pvb-preview-badge">WooCommerce Product #<?php echo esc_html( $preview['id'] ?? '' ); ?></div>
				<h3><?php echo esc_html( $preview['name'] ?? '' ); ?></h3>
				<div class="pvb-preview-price"><?php echo wp_kses_post( $preview['price_html'] ?? '' ); ?></div>
				<p><?php echo esc_html( $preview['summary'] ?? '' ); ?></p>
			</div>
		</article>
		<?php
	}

	public function ajax_sticker_studio_preview() {
		$this->verify_nonce();

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => 'You do not have permission to preview this product.' ), 403 );
		}

		$product_id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
		$product    = $product_id ? wc_get_product( $product_id ) : false;

		if ( ! $product || 'publish' !== $product->get_status() ) {
			wp_send_json_error( array( 'message' => 'No published WooCommerce product was found for that ID.' ) );
		}

		wp_send_json_success( $this->get_sticker_studio_preview_data( $product ) );
	}

	private function get_admin_bookings( $filters = array() ) {
		$bookings = array();
		$search   = strtolower( trim( $filters['search'] ?? '' ) );
		$status   = sanitize_key( $filters['status'] ?? '' );
		$orders   = wc_get_orders( array(
			'limit'   => -1,
			'status'  => array( 'pending', 'processing', 'on-hold', 'completed' ),
			'orderby' => 'date',
			'order'   => 'DESC',
			'return'  => 'objects',
		) );

		foreach ( $orders as $order ) {
			if ( $status && $order->get_status() !== $status ) continue;

			foreach ( $order->get_items() as $item_id => $item ) {
				$check_in = $item->get_meta( 'Check-in' );
				$pet_name = $item->get_meta( 'Pet Name' );
				if ( ! $check_in || ! $pet_name ) continue;

				$check_in_time  = $item->get_meta( 'Check-in Time' );
				$check_out      = $item->get_meta( 'Check-out' );
				$check_out_time = $item->get_meta( 'Check-out Time' );
				$booking = array(
					'order_id'       => $order->get_id(),
					'order_url'      => $order->get_edit_order_url(),
					'status_slug'    => $order->get_status(),
					'status'         => wc_get_order_status_name( $order->get_status() ),
					'customer'       => $order->get_formatted_billing_full_name() ?: 'Guest',
					'email'          => $order->get_billing_email(),
					'phone'          => $order->get_billing_phone(),
					'alt_phone'      => $order->get_meta( '_pvb_customer_alternate_phone' ),
					'emergency_phone'=> $order->get_meta( '_pvb_customer_emergency_phone' ),
					'address'        => $order->get_meta( '_pvb_customer_address' ),
					'vet_name'       => $item->get_meta( 'Vet Name' ),
					'vet_email'      => $item->get_meta( 'Vet Email' ),
					'vet_phone'      => $item->get_meta( 'Vet Phone' ),
					'product'        => $item->get_name(),
					'pet_name'       => $pet_name,
					'species'        => $item->get_meta( 'Species' ),
					'gender'         => $item->get_meta( 'Gender/Status' ),
					'check_in'       => $check_in,
					'check_in_time'  => $check_in_time,
					'check_out'      => $check_out,
					'check_out_time' => $check_out_time,
					'nights'         => $item->get_meta( 'Nights' ),
					'extras'         => $item->get_meta( 'Extras' ),
					'food'           => $item->get_meta( 'Food' ),
					'vaccinations'   => $item->get_meta( 'Vaccinations' ),
					'care_notes'     => $item->get_meta( 'Care Notes' ),
					'timestamp'      => strtotime( $check_in . ' ' . ( $check_in_time ?: '00:00' ) ),
				);

				if ( $search ) {
					$haystack = strtolower( implode( ' ', array(
						$booking['order_id'],
						$booking['customer'],
						$booking['email'],
						$booking['phone'],
						$booking['alt_phone'],
						$booking['emergency_phone'],
						$booking['address'],
						$booking['vet_name'],
						$booking['vet_email'],
						$booking['vet_phone'],
						$booking['product'],
						$booking['pet_name'],
						$booking['species'],
						$booking['care_notes'],
					) ) );
					if ( false === strpos( $haystack, $search ) ) continue;
				}

				$bookings[] = $booking;
			}
		}

		usort( $bookings, function ( $a, $b ) {
			return $a['timestamp'] <=> $b['timestamp'];
		} );

		return $bookings;
	}

	private function admin_booking_time_label( $booking ) {
		$start = $booking['check_in'] . ( $booking['check_in_time'] ? ' ' . $booking['check_in_time'] : '' );
		$end   = $booking['check_out'] . ( $booking['check_out_time'] ? ' ' . $booking['check_out_time'] : '' );
		return trim( $start ) . ' to ' . trim( $end );
	}

	public function render_admin_bookings_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) return;

		$view     = isset( $_GET['pvb_view'] ) ? sanitize_key( wp_unslash( $_GET['pvb_view'] ) ) : 'calendar';
		$month    = isset( $_GET['pvb_month'] ) ? sanitize_text_field( wp_unslash( $_GET['pvb_month'] ) ) : gmdate( 'Y-m' );
		$status   = isset( $_GET['pvb_status'] ) ? sanitize_key( wp_unslash( $_GET['pvb_status'] ) ) : '';
		$search   = isset( $_GET['pvb_search'] ) ? sanitize_text_field( wp_unslash( $_GET['pvb_search'] ) ) : '';
		$bookings = $this->get_admin_bookings( array(
			'status' => $status,
			'search' => $search,
		) );
		$month_bookings = array_filter( $bookings, function ( $booking ) use ( $month ) {
			return 0 === strpos( $booking['check_in'], $month );
		} );
		$total    = count( $bookings );
		$today    = gmdate( 'Y-m-d' );
		$upcoming = count( array_filter( $bookings, function ( $booking ) use ( $today ) {
			return $booking['check_in'] >= $today;
		} ) );
		$month_time = strtotime( $month . '-01' );
		if ( ! $month_time ) $month_time = current_time( 'timestamp' );
		$prev_month = gmdate( 'Y-m', strtotime( '-1 month', $month_time ) );
		$next_month = gmdate( 'Y-m', strtotime( '+1 month', $month_time ) );

		?>
		<div class="wrap pvb-admin">
			<div class="pvb-admin-hero">
				<h1>Pet Bookings</h1>
				<p>Calendar and operations board for every WooCommerce pet booking.</p>
			</div>
			<div class="pvb-admin-stats">
				<div class="pvb-stat"><strong><?php echo esc_html( $total ); ?></strong><span>Total active bookings</span></div>
				<div class="pvb-stat"><strong><?php echo esc_html( $upcoming ); ?></strong><span>Upcoming stays</span></div>
				<div class="pvb-stat"><strong><?php echo esc_html( count( $month_bookings ) ); ?></strong><span><?php echo esc_html( gmdate( 'M Y', strtotime( $month . '-01' ) ) ); ?> bookings</span></div>
			</div>
			<div class="pvb-toolbar">
				<div class="pvb-tabs-admin">
					<a class="<?php echo 'calendar' === $view ? 'active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=pvb-bookings&pvb_view=calendar&pvb_month=' . rawurlencode( $month ) . '&pvb_status=' . rawurlencode( $status ) . '&pvb_search=' . rawurlencode( $search ) ) ); ?>">Calendar</a>
					<a class="<?php echo 'list' === $view ? 'active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=pvb-bookings&pvb_view=list&pvb_month=' . rawurlencode( $month ) . '&pvb_status=' . rawurlencode( $status ) . '&pvb_search=' . rawurlencode( $search ) ) ); ?>">List</a>
				</div>
				<div class="pvb-month-nav">
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=pvb-bookings&pvb_view=' . rawurlencode( $view ) . '&pvb_month=' . rawurlencode( $prev_month ) . '&pvb_status=' . rawurlencode( $status ) . '&pvb_search=' . rawurlencode( $search ) ) ); ?>">Previous</a>
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=pvb-bookings&pvb_view=' . rawurlencode( $view ) . '&pvb_month=' . rawurlencode( $next_month ) . '&pvb_status=' . rawurlencode( $status ) . '&pvb_search=' . rawurlencode( $search ) ) ); ?>">Next</a>
				</div>
			</div>
			<form class="pvb-filterbar" method="get">
					<input type="hidden" name="page" value="pvb-bookings" />
					<input type="hidden" name="pvb_view" value="<?php echo esc_attr( $view ); ?>" />
					<label><span>Month</span><input type="month" name="pvb_month" value="<?php echo esc_attr( $month ); ?>" /></label>
					<label><span>Status</span><select name="pvb_status">
						<option value="">All active</option>
						<?php foreach ( array( 'pending', 'processing', 'on-hold', 'completed' ) as $status_option ) : ?>
							<option value="<?php echo esc_attr( $status_option ); ?>" <?php selected( $status, $status_option ); ?>><?php echo esc_html( wc_get_order_status_name( $status_option ) ); ?></option>
						<?php endforeach; ?>
					</select></label>
					<label><span>Search</span><input type="search" name="pvb_search" value="<?php echo esc_attr( $search ); ?>" placeholder="Pet, customer, phone, order..." /></label>
					<button class="button button-primary">Apply filters</button>
			</form>
			<?php if ( 'list' === $view ) : ?>
				<?php $this->render_admin_list_view( $month_bookings ); ?>
			<?php else : ?>
				<?php $this->render_admin_calendar_view( $month_bookings, $month ); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	private function render_admin_list_view( $bookings ) {
		if ( empty( $bookings ) ) {
			echo '<div class="pvb-empty">No bookings found yet.</div>';
			return;
		}
		echo '<div class="pvb-list-table">';
		echo '<div class="pvb-list-row header"><div>Pet</div><div>Customer</div><div>Stay</div><div>Care</div><div>Order</div></div>';
		foreach ( $bookings as $booking ) {
			echo '<div class="pvb-list-row">';
			echo '<div><strong>' . esc_html( $booking['pet_name'] ) . '</strong><div class="pvb-muted-admin">' . esc_html( trim( $booking['species'] . ' / ' . $booking['gender'], ' /' ) ) . '</div><div class="pvb-muted-admin">' . esc_html( $booking['product'] ) . '</div></div>';
			echo '<div>' . esc_html( $booking['customer'] ) . '<div class="pvb-muted-admin">' . esc_html( $booking['email'] ) . '</div><div class="pvb-muted-admin">' . esc_html( $booking['phone'] ) . '</div><div class="pvb-muted-admin">Emergency: ' . esc_html( $booking['emergency_phone'] ) . '</div><div class="pvb-muted-admin">Vet: ' . esc_html( trim( $booking['vet_name'] . ' / ' . $booking['vet_phone'], ' /' ) ) . '</div></div>';
			echo '<div>' . esc_html( $this->admin_booking_time_label( $booking ) ) . '<div class="pvb-muted-admin">' . esc_html( $booking['nights'] ) . ' night(s)</div></div>';
			echo '<div><div>' . esc_html( $booking['food'] ) . '</div><div class="pvb-muted-admin">' . esc_html( $booking['extras'] ) . '</div><div class="pvb-muted-admin">' . esc_html( $booking['care_notes'] ) . '</div></div>';
			echo '<div><span class="pvb-badge-status">' . esc_html( $booking['status'] ) . '</span><br><a href="' . esc_url( $booking['order_url'] ) . '">Order #' . esc_html( $booking['order_id'] ) . '</a></div>';
			echo '</div>';
		}
		echo '</div>';
	}

	private function render_admin_calendar_view( $bookings, $month ) {
		$month_start = strtotime( $month . '-01' );
		if ( ! $month_start ) $month_start = current_time( 'timestamp' );
		$days_in_month = (int) gmdate( 't', $month_start );
		$first_weekday = (int) gmdate( 'N', $month_start );
		$by_day = array();
		foreach ( $bookings as $booking ) {
			if ( 0 !== strpos( $booking['check_in'], gmdate( 'Y-m', $month_start ) ) ) continue;
			$by_day[ $booking['check_in'] ][] = $booking;
		}

		echo '<div class="pvb-calendar"><div class="pvb-calendar-grid">';
		foreach ( array( 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun' ) as $day_name ) {
			echo '<div class="pvb-cal-head">' . esc_html( $day_name ) . '</div>';
		}
		for ( $blank = 1; $blank < $first_weekday; $blank++ ) {
			echo '<div class="pvb-cal-day"></div>';
		}
		for ( $day = 1; $day <= $days_in_month; $day++ ) {
			$date = gmdate( 'Y-m-', $month_start ) . str_pad( (string) $day, 2, '0', STR_PAD_LEFT );
			echo '<div class="pvb-cal-day"><div class="pvb-cal-date">' . esc_html( $day ) . '</div>';
			foreach ( $by_day[ $date ] ?? array() as $booking ) {
				echo '<a class="pvb-cal-booking" href="' . esc_url( $booking['order_url'] ) . '"><strong>' . esc_html( $booking['pet_name'] ) . '</strong>' . esc_html( trim( $booking['check_in_time'] . ' ' . $booking['product'] ) ) . '</a>';
			}
			echo '</div>';
		}
		if ( empty( $bookings ) ) {
			echo '<div class="pvb-empty pvb-calendar-empty">No bookings for this month.</div>';
		}
		echo '</div></div>';
	}

	public function product_extra_fields() {
		global $product_object;
		if ( ! $product_object instanceof WC_Product ) return;

		$extras = $this->get_product_extras( $product_object->get_id() );
		echo '<div class="options_group">';
		woocommerce_wp_checkbox( array(
			'id'          => '_pvb_is_animal',
			'label'       => 'Animal booking product',
			'description' => 'Enable this product in the Pet Vet Booking animal/service selector. Normal store products should leave this unchecked.',
			'value'       => $product_object->get_meta( '_pvb_is_animal' ),
		) );
		woocommerce_wp_select( array(
			'id'          => '_pvb_animal_type',
			'label'       => 'Animal type',
			'description' => 'Choose Cat or Dog so the booking form can show the correct predefined vaccines.',
			'desc_tip'    => true,
			'value'       => $product_object->get_meta( '_pvb_animal_type' ),
			'options'     => array(
				''    => 'Select animal type',
				'cat' => 'Cat',
				'dog' => 'Dog',
			),
		) );
		echo '<p class="form-field"><label>Pet booking extras</label><span class="wrap">';
		echo '<span class="description">Add optional extras customers can choose per pet. Each extra supports a name, price, and customer-facing details.</span>';
		echo '</span></p>';
		echo '<div class="form-field pvb-extra-repeater-field"><table class="widefat striped" id="pvb-extra-repeater" style="max-width:760px;margin-left:150px;">';
		echo '<thead><tr><th style="width:24%;">Name</th><th style="width:16%;">Price</th><th>Details</th><th style="width:80px;"></th></tr></thead><tbody>';
		if ( empty( $extras ) ) {
			$extras = array( array( 'name' => '', 'price' => '', 'details' => '' ) );
		}
		foreach ( $extras as $extra ) {
			echo '<tr>';
			echo '<td><input type="text" name="_pvb_extra_name[]" value="' . esc_attr( $extra['name'] ?? '' ) . '" placeholder="Grooming" style="width:100%;" /></td>';
			echo '<td><input type="number" name="_pvb_extra_price[]" value="' . esc_attr( $extra['price'] ?? '' ) . '" min="0" step="0.01" placeholder="15" style="width:100%;" /></td>';
			echo '<td><textarea name="_pvb_extra_details[]" rows="2" placeholder="Bath, brush, nail trim..." style="width:100%;">' . esc_textarea( $extra['details'] ?? '' ) . '</textarea></td>';
			echo '<td><button type="button" class="button pvb-remove-extra">Remove</button></td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
		echo '<p style="margin-left:150px;"><button type="button" class="button" id="pvb-add-extra">Add extra</button></p></div>';
		echo '<script>
			jQuery(function($){
				var table = $("#pvb-extra-repeater tbody");
				$("#pvb-add-extra").on("click", function(){
					table.append("<tr><td><input type=\"text\" name=\"_pvb_extra_name[]\" placeholder=\"Grooming\" style=\"width:100%;\" /></td><td><input type=\"number\" name=\"_pvb_extra_price[]\" min=\"0\" step=\"0.01\" placeholder=\"15\" style=\"width:100%;\" /></td><td><textarea name=\"_pvb_extra_details[]\" rows=\"2\" placeholder=\"Bath, brush, nail trim...\" style=\"width:100%;\"></textarea></td><td><button type=\"button\" class=\"button pvb-remove-extra\">Remove</button></td></tr>");
				});
				table.on("click", ".pvb-remove-extra", function(){
					if(table.find("tr").length > 1) $(this).closest("tr").remove();
					else $(this).closest("tr").find("input, textarea").val("");
				});
			});
		</script>';
		woocommerce_wp_text_input( array(
			'id'                => '_pvb_capacity',
			'label'             => 'Pet booking capacity',
			'description'       => 'Maximum pets of this product that can be booked for overlapping dates. Leave blank for unlimited.',
			'desc_tip'          => true,
			'type'              => 'number',
			'value'             => $product_object->get_meta( '_pvb_capacity' ),
			'custom_attributes' => array(
				'min'  => '0',
				'step' => '1',
			),
		) );
		echo '</div>';
	}

	public function save_product_extra_fields( $product ) {
		$names    = isset( $_POST['_pvb_extra_name'] ) ? (array) wp_unslash( $_POST['_pvb_extra_name'] ) : array();
		$prices   = isset( $_POST['_pvb_extra_price'] ) ? (array) wp_unslash( $_POST['_pvb_extra_price'] ) : array();
		$details  = isset( $_POST['_pvb_extra_details'] ) ? (array) wp_unslash( $_POST['_pvb_extra_details'] ) : array();
		$extras   = array();
		$capacity = isset( $_POST['_pvb_capacity'] ) ? wc_clean( wp_unslash( $_POST['_pvb_capacity'] ) ) : '';
		$is_animal = isset( $_POST['_pvb_is_animal'] ) ? 'yes' : 'no';
		$animal_type = isset( $_POST['_pvb_animal_type'] ) ? sanitize_key( wp_unslash( $_POST['_pvb_animal_type'] ) ) : '';
		if ( ! in_array( $animal_type, array( 'cat', 'dog' ), true ) ) {
			$animal_type = '';
		}

		foreach ( $names as $index => $name ) {
			$name = sanitize_text_field( $name );
			if ( '' === $name ) continue;
			$price = isset( $prices[ $index ] ) ? (float) wc_format_decimal( $prices[ $index ] ) : 0.0;
			$extras[] = array(
				'id'      => sanitize_title( $name ),
				'name'    => $name,
				'price'   => max( 0, $price ),
				'details' => sanitize_textarea_field( $details[ $index ] ?? '' ),
			);
		}

		$product->update_meta_data( '_pvb_extras', $extras );
		$product->delete_meta_data( '_pvb_vaccines' );
		$product->update_meta_data( '_pvb_capacity', '' === $capacity ? '' : max( 0, absint( $capacity ) ) );
		$product->update_meta_data( '_pvb_is_animal', $is_animal );
		$product->update_meta_data( '_pvb_animal_type', $animal_type );

		if ( 'yes' === $is_animal && term_exists( 'animal', 'product_cat' ) ) {
			wp_set_object_terms( $product->get_id(), 'animal', 'product_cat', true );
		}
	}

	private function get_product_extras( $product_id ) {
		$extras = array();
		$raw    = get_post_meta( $product_id, '_pvb_extras', true );

		if ( is_array( $raw ) ) {
			foreach ( $raw as $extra ) {
				$name = sanitize_text_field( $extra['name'] ?? '' );
				if ( '' === $name ) continue;
				$extras[] = array(
					'id'      => sanitize_title( $extra['id'] ?? $name ),
					'name'    => $name,
					'price'   => max( 0, (float) ( $extra['price'] ?? 0 ) ),
					'details' => sanitize_textarea_field( $extra['details'] ?? '' ),
				);
			}
			return $extras;
		}

		$lines = preg_split( '/\r\n|\r|\n/', (string) $raw );

		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( '' === $line ) continue;

			$parts = array_map( 'trim', explode( '|', $line, 2 ) );
			$name  = sanitize_text_field( $parts[0] ?? '' );
			$price = isset( $parts[1] ) ? (float) wc_format_decimal( $parts[1] ) : 0.0;
			if ( '' === $name ) continue;

			$extras[] = array(
				'id'      => sanitize_title( $name ),
				'name'    => $name,
				'price'   => max( 0, $price ),
				'details' => '',
			);
		}

		return $extras;
	}

	private function get_product_vaccines( $product_id ) {
		return $this->get_default_product_vaccines( $product_id );
	}

	private function get_default_product_vaccines( $product_id ) {
		$product = wc_get_product( $product_id );
		if ( ! $product ) return array();

		$type = sanitize_key( get_post_meta( $product_id, '_pvb_animal_type', true ) );
		$animal = strtolower( trim( $product->get_attribute( 'species' ) . ' ' . $product->get_name() ) );
		if ( 'cat' === $type || ( ! $type && ( false !== strpos( $animal, 'cat' ) || false !== strpos( $animal, 'feline' ) ) ) ) {
			return array(
				'FVRCP',
				'Rabies',
				'FeLV (Feline Leukemia)',
				'Chlamydia felis',
				'Bordetella',
				'FIP (Feline Infectious Peritonitis)',
			);
		}
		if ( 'dog' === $type || ( ! $type && ( false !== strpos( $animal, 'dog' ) || false !== strpos( $animal, 'canine' ) ) ) ) {
			return array(
				'DHPP / DAPP',
				'Rabies',
				'Bordetella',
				'Leptospirosis',
				'Canine Influenza',
				'Lyme Disease',
				'Parvovirus',
				'Distemper',
				'Coronavirus',
				'Kennel Cough',
			);
		}

		return array();
	}

	private function get_booking_timestamps( $check_in, $check_in_time, $check_out, $check_out_time ) {
		if ( ! $check_in || ! $check_out || ! $check_in_time || ! $check_out_time ) {
			return false;
		}

		$start = strtotime( $check_in . ' ' . $check_in_time );
		$end   = strtotime( $check_out . ' ' . $check_out_time );

		if ( ! $start || ! $end || $end <= $start || $start < current_time( 'timestamp' ) - HOUR_IN_SECONDS ) {
			return false;
		}

		return array( $start, $end );
	}

	private function is_bookable_product( $product_id ) {
		$flag = get_post_meta( $product_id, '_pvb_is_animal', true );
		if ( 'yes' === $flag ) return true;
		if ( 'no' === $flag ) return false;
		return has_term( 'animal', 'product_cat', $product_id ) || has_term( 'animal', 'product_tag', $product_id );
	}

	private function get_product_capacity( $product_id ) {
		$capacity = get_post_meta( $product_id, '_pvb_capacity', true );
		return '' === $capacity ? null : max( 0, absint( $capacity ) );
	}

	private function count_overlapping_bookings( $product_id, $start, $end ) {
		$count  = 0;
		$orders = wc_get_orders( array(
			'limit'  => -1,
			'status' => array( 'pending', 'processing', 'on-hold', 'completed' ),
			'return' => 'objects',
		) );

		foreach ( $orders as $order ) {
			foreach ( $order->get_items() as $item ) {
				if ( (int) $item->get_product_id() !== (int) $product_id ) continue;

				$item_check_in       = $item->get_meta( 'Check-in' );
				$item_check_in_time  = $item->get_meta( 'Check-in Time' ) ?: '00:00';
				$item_check_out      = $item->get_meta( 'Check-out' );
				$item_check_out_time = $item->get_meta( 'Check-out Time' ) ?: '23:59';
				$item_start          = strtotime( $item_check_in . ' ' . $item_check_in_time );
				$item_end            = strtotime( $item_check_out . ' ' . $item_check_out_time );

				if ( $item_start && $item_end && $item_start < $end && $item_end > $start ) {
					$count++;
				}
			}
		}

		return $count;
	}

	private function get_product_availability( $product_id, $start, $end, $requested = 0 ) {
		$product = wc_get_product( $product_id );
		if ( ! $product || 'publish' !== $product->get_status() || ! $this->is_bookable_product( $product_id ) ) {
			return array(
				'available' => false,
				'message'   => 'This animal is not bookable.',
			);
		}

		if ( ! $product->is_in_stock() ) {
			return array(
				'available' => false,
				'message'   => 'This animal is out of stock.',
			);
		}

		$capacity = $this->get_product_capacity( $product_id );
		if ( null === $capacity ) {
			return array(
				'available' => true,
				'capacity'  => null,
				'booked'    => 0,
				'remaining' => null,
			);
		}

		$booked    = $this->count_overlapping_bookings( $product_id, $start, $end );
		$remaining = max( 0, $capacity - $booked );

		return array(
			'available' => $remaining >= max( 1, absint( $requested ) ),
			'capacity'  => $capacity,
			'booked'    => $booked,
			'remaining' => $remaining,
			'message'   => $remaining > 0 ? sprintf( '%d spot(s) left for this time.', $remaining ) : 'Fully booked for this time.',
		);
	}

	private function calculate_nights( $start, $end ) {
		return max( 1, (int) ceil( ( $end - $start ) / DAY_IN_SECONDS ) );
	}

	private function format_extra_label( $extra ) {
		$price = ! empty( $extra['price'] ) ? ' (+' . wp_strip_all_tags( wc_price( $extra['price'] ) ) . ')' : '';
		$details = ! empty( $extra['details'] ) ? ' - ' . $extra['details'] : '';
		return $extra['name'] . $price . $details;
	}

	private function sanitize_contact_details( $data, $fields ) {
		$out = array();
		foreach ( $fields as $field => $type ) {
			$value = $data[ $field ] ?? '';
			if ( 'email' === $type ) {
				$out[ $field ] = sanitize_email( $value );
			} elseif ( 'textarea' === $type ) {
				$out[ $field ] = sanitize_textarea_field( $value );
			} else {
				$out[ $field ] = sanitize_text_field( $value );
			}
		}
		return $out;
	}

	public function ajax_check_availability() {
		$this->verify_nonce();
		$check_in       = isset( $_POST['check_in'] ) ? sanitize_text_field( wp_unslash( $_POST['check_in'] ) ) : '';
		$check_in_time  = isset( $_POST['check_in_time'] ) ? sanitize_text_field( wp_unslash( $_POST['check_in_time'] ) ) : '';
		$check_out      = isset( $_POST['check_out'] ) ? sanitize_text_field( wp_unslash( $_POST['check_out'] ) ) : '';
		$check_out_time = isset( $_POST['check_out_time'] ) ? sanitize_text_field( wp_unslash( $_POST['check_out_time'] ) ) : '';
		$product_ids    = array();
		$requested      = array();
		if ( isset( $_POST['product_ids'] ) ) {
			$decoded = json_decode( wp_unslash( $_POST['product_ids'] ), true );
			if ( is_array( $decoded ) ) {
				$product_ids = array_filter( array_map( 'absint', $decoded ) );
			}
		}
		if ( isset( $_POST['product_quantities'] ) ) {
			$decoded_quantities = json_decode( wp_unslash( $_POST['product_quantities'] ), true );
			if ( is_array( $decoded_quantities ) ) {
				foreach ( $decoded_quantities as $product_id => $quantity ) {
					$requested[ absint( $product_id ) ] = max( 1, absint( $quantity ) );
				}
			}
		}
		$timestamps     = $this->get_booking_timestamps( $check_in, $check_in_time, $check_out, $check_out_time );

		if ( ! $timestamps ) {
			wp_send_json_error( array( 'message' => 'Invalid dates or times' ) );
		}
		if ( empty( $product_ids ) ) {
			wp_send_json_error( array( 'message' => 'Select at least one animal first' ) );
		}

		$product_results = array();
		$blocked_names   = array();
		foreach ( $product_ids as $product_id ) {
			$availability = $this->get_product_availability( $product_id, $timestamps[0], $timestamps[1], $requested[ $product_id ] ?? 1 );
			$product_results[ $product_id ] = $availability;
			if ( empty( $availability['available'] ) ) {
				$product = wc_get_product( $product_id );
				$blocked_names[] = ( $product ? $product->get_name() : 'Selected animal' ) . ': ' . ( $availability['message'] ?? 'Unavailable' );
			}
		}

		if ( $blocked_names ) {
			wp_send_json_error( array(
				'message'  => implode( ' ', $blocked_names ),
				'products' => $product_results,
			) );
		}

		wp_send_json_success( array(
			'available' => true,
			'nights'    => $this->calculate_nights( $timestamps[0], $timestamps[1] ),
			'products'  => $product_results,
		) );
	}

	public function ajax_get_products() {
		$this->verify_nonce();
		$check_in       = isset( $_POST['check_in'] ) ? sanitize_text_field( wp_unslash( $_POST['check_in'] ) ) : '';
		$check_in_time  = isset( $_POST['check_in_time'] ) ? sanitize_text_field( wp_unslash( $_POST['check_in_time'] ) ) : '';
		$check_out      = isset( $_POST['check_out'] ) ? sanitize_text_field( wp_unslash( $_POST['check_out'] ) ) : '';
		$check_out_time = isset( $_POST['check_out_time'] ) ? sanitize_text_field( wp_unslash( $_POST['check_out_time'] ) ) : '';
		$timestamps     = $this->get_booking_timestamps( $check_in, $check_in_time, $check_out, $check_out_time );

		$products = wc_get_products( array(
			'status'   => 'publish',
			'limit'    => 50,
			'orderby'  => 'menu_order',
			'order'    => 'ASC',
			'category' => array( 'animal' ),
		) );

		if ( empty( $products ) ) {
			$products = wc_get_products( array(
				'status' => 'publish',
				'limit'  => 50,
				'tag'    => array( 'animal' ),
			) );
		}

		$checked_products = wc_get_products( array(
			'status'     => 'publish',
			'limit'      => 50,
			'meta_key'   => '_pvb_is_animal',
			'meta_value' => 'yes',
		) );

		$merged = array();
		foreach ( array_merge( $products, $checked_products ) as $product ) {
			$merged[ $product->get_id() ] = $product;
		}
		$products = array_values( $merged );

		$out = array();
		foreach ( $products as $product ) {
			if ( ! $this->is_bookable_product( $product->get_id() ) ) continue;
			$image_id = $product->get_image_id();
			$image    = $image_id ? wp_get_attachment_image_url( $image_id, 'medium' ) : wc_placeholder_img_src();
			$species  = $product->get_attribute( 'species' );

			if ( ! $species ) {
				$species = $product->get_name();
			}
			$availability = $timestamps
				? $this->get_product_availability( $product->get_id(), $timestamps[0], $timestamps[1], 1 )
				: array( 'available' => $product->is_in_stock(), 'message' => $product->is_in_stock() ? '' : 'This animal is out of stock.' );

			$out[] = array(
				'id'          => $product->get_id(),
				'name'        => $product->get_name(),
				'price'       => (float) $product->get_price(),
				'price_html'  => html_entity_decode( wp_strip_all_tags( $product->get_price_html() ), ENT_QUOTES, get_bloginfo( 'charset' ) ),
				'image'       => $image,
				'species'     => $species,
				'extras'      => $this->get_product_extras( $product->get_id() ),
				'vaccines'    => $this->get_product_vaccines( $product->get_id() ),
				'animal_type' => sanitize_key( get_post_meta( $product->get_id(), '_pvb_animal_type', true ) ),
				'availability'=> $availability,
				'description' => wp_strip_all_tags( $product->get_short_description() ?: $product->get_description() ),
			);
		}

		wp_send_json_success( array( 'products' => $out ) );
	}

	public function ajax_submit_booking() {
		$this->verify_nonce();

		$payload_raw = isset( $_POST['payload'] ) ? wp_unslash( $_POST['payload'] ) : '';
		$payload     = json_decode( $payload_raw, true );
		if ( ! is_array( $payload ) ) {
			wp_send_json_error( array( 'message' => 'Invalid payload' ) );
		}

		$check_in       = sanitize_text_field( $payload['check_in'] ?? '' );
		$check_in_time  = sanitize_text_field( $payload['check_in_time'] ?? '' );
		$check_out      = sanitize_text_field( $payload['check_out'] ?? '' );
		$check_out_time = sanitize_text_field( $payload['check_out_time'] ?? '' );
		$pets           = isset( $payload['pets'] ) && is_array( $payload['pets'] ) ? $payload['pets'] : array();
		$vet            = $this->sanitize_contact_details( is_array( $payload['vet'] ?? null ) ? $payload['vet'] : array(), array(
			'name'   => 'text',
			'email'  => 'email',
			'phone'  => 'text',
			'phone2' => 'text',
		) );
		$customer       = $this->sanitize_contact_details( is_array( $payload['customer'] ?? null ) ? $payload['customer'] : array(), array(
			'name'            => 'text',
			'email'           => 'email',
			'phone'           => 'text',
			'alternate_phone' => 'text',
			'emergency_phone' => 'text',
			'address'         => 'textarea',
		) );

		if ( ! $check_in || ! $check_out || ! $check_in_time || ! $check_out_time || empty( $pets ) ) {
			wp_send_json_error( array( 'message' => 'Missing booking details' ) );
		}
		if ( ! $vet['name'] || ! is_email( $vet['email'] ) || ! $vet['phone'] ) {
			wp_send_json_error( array( 'message' => 'Complete vet name, email, and phone' ) );
		}
		if ( ! $customer['name'] || ! is_email( $customer['email'] ) || ! $customer['phone'] || ! $customer['emergency_phone'] || ! $customer['address'] ) {
			wp_send_json_error( array( 'message' => 'Complete customer contact details' ) );
		}

		$timestamps = $this->get_booking_timestamps( $check_in, $check_in_time, $check_out, $check_out_time );
		if ( ! $timestamps ) {
			wp_send_json_error( array( 'message' => 'Check-out must be after check-in' ) );
		}

		$nights = $this->calculate_nights( $timestamps[0], $timestamps[1] );
		$requested_counts = array();
		foreach ( $pets as $pet ) {
			$product_id = (int) ( $pet['product_id'] ?? 0 );
			if ( ! $product_id ) continue;
			$requested_counts[ $product_id ] = ( $requested_counts[ $product_id ] ?? 0 ) + 1;
		}
		foreach ( $requested_counts as $product_id => $requested ) {
			$availability = $this->get_product_availability( $product_id, $timestamps[0], $timestamps[1], $requested );
			if ( empty( $availability['available'] ) ) {
				$product = wc_get_product( $product_id );
				wp_send_json_error( array(
					'message' => sprintf(
						'%s is not available for the selected time. %s',
						$product ? $product->get_name() : 'Selected animal',
						$availability['message'] ?? ''
					),
				) );
			}
		}

		if ( WC()->cart ) WC()->cart->empty_cart();

		$added = 0;
		foreach ( $pets as $pet ) {
			$product_id = (int) ( $pet['product_id'] ?? 0 );
			$product    = $product_id ? wc_get_product( $product_id ) : false;
			if ( ! $product || 'publish' !== $product->get_status() || ! $this->is_bookable_product( $product_id ) ) continue;

			$name       = sanitize_text_field( $pet['name'] ?? '' );
			$species    = sanitize_text_field( $pet['species'] ?? '' );
			$gender     = sanitize_text_field( $pet['gender'] ?? '' );
			$food       = sanitize_text_field( $pet['food_provider'] ?? '' );
			$packed     = ! empty( $pet['food_packed_sealed'] );
			$care_notes = sanitize_textarea_field( $pet['care_notes'] ?? '' );

			if ( ! $name || ! in_array( $gender, array( 'Male', 'Female', 'Spayed', 'Neutered' ), true ) ) {
				wp_send_json_error( array( 'message' => 'Each pet needs a name and gender/status' ) );
			}
			if ( ! in_array( $food, array( 'company', 'owner' ), true ) || ( 'owner' === $food && ! $packed ) ) {
				wp_send_json_error( array( 'message' => 'Each pet needs a valid food option' ) );
			}

			$allowed_by_id = array();
			foreach ( $this->get_product_extras( $product_id ) as $extra ) {
				$allowed_by_id[ $extra['id'] ] = $extra;
			}

			$extras       = array();
			$extras_total = 0.0;
			foreach ( (array) ( $pet['extras'] ?? array() ) as $extra_id ) {
				$extra_id = sanitize_title( $extra_id );
				if ( ! isset( $allowed_by_id[ $extra_id ] ) ) continue;
				$extras[]      = $allowed_by_id[ $extra_id ];
				$extras_total += (float) $allowed_by_id[ $extra_id ]['price'];
			}

			$vaccines = array();
			$allowed_vaccines = $this->get_product_vaccines( $product_id );
			if ( empty( $allowed_vaccines ) ) {
				wp_send_json_error( array( 'message' => 'No vaccine options are configured for ' . $product->get_name() ) );
			}
			foreach ( (array) ( $pet['vaccinations'] ?? array() ) as $v ) {
				$vaccine_name   = sanitize_text_field( $v['name'] ?? '' );
				$vaccine_expiry = sanitize_text_field( $v['expiry'] ?? '' );
				if ( ! $vaccine_name || ! $vaccine_expiry ) {
					wp_send_json_error( array( 'message' => 'Each vaccine needs a name and expiry date' ) );
				}
				if ( ! in_array( $vaccine_name, $allowed_vaccines, true ) ) {
					wp_send_json_error( array( 'message' => 'Select a valid vaccine for ' . $product->get_name() ) );
				}
				$vaccines[] = array( 'name' => $vaccine_name, 'expiry' => $vaccine_expiry );
			}
			if ( empty( $vaccines ) ) {
				wp_send_json_error( array( 'message' => 'Each pet needs vaccination details' ) );
			}

			$cart_item_data = array(
				'pvb_data' => array(
					'pet_name'      => $name,
					'species'       => $species,
					'gender'        => $gender,
					'check_in'      => $check_in,
					'check_in_time' => $check_in_time,
					'check_out'     => $check_out,
					'check_out_time'=> $check_out_time,
					'nights'        => $nights,
					'extras'        => $extras,
					'extras_total'  => $extras_total,
					'food'          => $food,
					'food_sealed'   => $packed,
					'vaccinations'  => $vaccines,
					'vet'           => $vet,
					'customer'      => $customer,
					'care_notes'    => $care_notes,
					'unique_key'    => md5( microtime() . wp_rand() ),
				),
			);

			if ( WC()->cart->add_to_cart( $product_id, $nights, 0, array(), $cart_item_data ) ) {
				$added++;
			}
		}

		if ( ! $added ) {
			wp_send_json_error( array( 'message' => 'No valid pets were added to the booking' ) );
		}

		if ( WC()->session ) {
			WC()->session->set( 'pvb_vet', $vet );
			WC()->session->set( 'pvb_customer', $customer );
		}
		if ( WC()->customer ) {
			$name_parts = preg_split( '/\s+/', trim( $customer['name'] ), 2 );
			WC()->customer->set_billing_first_name( $name_parts[0] ?? '' );
			WC()->customer->set_billing_last_name( $name_parts[1] ?? '' );
			WC()->customer->set_billing_email( $customer['email'] );
			WC()->customer->set_billing_phone( $customer['phone'] );
			WC()->customer->set_billing_address_1( $customer['address'] );
			WC()->customer->save();
		}

		wp_send_json_success( array( 'redirect' => wc_get_checkout_url() ) );
	}

	public function add_cart_extra_fees( $cart ) {
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) return;
		if ( ! $cart || $cart->is_empty() ) return;

		$total = 0.0;
		foreach ( $cart->get_cart() as $cart_item ) {
			if ( ! empty( $cart_item['pvb_data']['extras_total'] ) ) {
				$total += (float) $cart_item['pvb_data']['extras_total'];
			}
		}

		if ( $total > 0 ) {
			$cart->add_fee( 'Pet booking extras', $total, false );
		}
	}

	public function display_cart_item_data( $item_data, $cart_item ) {
		if ( empty( $cart_item['pvb_data'] ) ) return $item_data;
		$d = $cart_item['pvb_data'];

		if ( ! empty( $d['pet_name'] ) ) {
			$item_data[] = array( 'key' => 'Pet', 'value' => $d['pet_name'] . ( ! empty( $d['species'] ) ? " ({$d['species']})" : '' ) );
		}
		if ( ! empty( $d['gender'] ) ) {
			$item_data[] = array( 'key' => 'Gender/Status', 'value' => $d['gender'] );
		}
		if ( ! empty( $d['check_in'] ) && ! empty( $d['check_out'] ) ) {
			$start = $d['check_in'] . ( ! empty( $d['check_in_time'] ) ? ' ' . $d['check_in_time'] : '' );
			$end   = $d['check_out'] . ( ! empty( $d['check_out_time'] ) ? ' ' . $d['check_out_time'] : '' );
			$item_data[] = array( 'key' => 'Stay', 'value' => $start . ' to ' . $end . " ({$d['nights']} nights)" );
		}
		if ( ! empty( $d['extras'] ) ) {
			$item_data[] = array( 'key' => 'Extras', 'value' => implode( ', ', array_map( array( $this, 'format_extra_label' ), $d['extras'] ) ) );
		}
		if ( ! empty( $d['food'] ) ) {
			$food_label = 'owner' === $d['food']
				? 'Owner provided' . ( ! empty( $d['food_sealed'] ) ? ' (packed & sealed)' : '' )
				: 'Company provided';
			$item_data[] = array( 'key' => 'Food', 'value' => $food_label );
		}
		if ( ! empty( $d['vaccinations'] ) ) {
			$lines = array();
			foreach ( $d['vaccinations'] as $v ) {
				if ( ! empty( $v['name'] ) ) $lines[] = $v['name'] . ( ! empty( $v['expiry'] ) ? " (exp {$v['expiry']})" : '' );
			}
			if ( $lines ) $item_data[] = array( 'key' => 'Vaccinations', 'value' => implode( ', ', $lines ) );
		}
		if ( ! empty( $d['care_notes'] ) ) {
			$item_data[] = array( 'key' => 'Care Notes', 'value' => $d['care_notes'] );
		}
		if ( ! empty( $d['vet']['name'] ) ) {
			$vet = $d['vet'];
			$item_data[] = array( 'key' => 'Vet', 'value' => trim( $vet['name'] . ' / ' . ( $vet['email'] ?? '' ) . ' / ' . ( $vet['phone'] ?? '' ), ' /' ) );
		}
		if ( ! empty( $d['customer']['name'] ) ) {
			$customer = $d['customer'];
			$item_data[] = array( 'key' => 'Customer', 'value' => trim( $customer['name'] . ' / ' . ( $customer['email'] ?? '' ) . ' / ' . ( $customer['phone'] ?? '' ), ' /' ) );
		}

		return $item_data;
	}

	public function add_order_item_meta( $item, $cart_item_key, $values, $order ) {
		if ( empty( $values['pvb_data'] ) ) return;
		$d = $values['pvb_data'];

		if ( ! empty( $d['pet_name'] ) ) $item->add_meta_data( 'Pet Name', $d['pet_name'] );
		if ( ! empty( $d['species'] ) ) $item->add_meta_data( 'Species', $d['species'] );
		if ( ! empty( $d['gender'] ) ) $item->add_meta_data( 'Gender/Status', $d['gender'] );
		if ( ! empty( $d['check_in'] ) ) $item->add_meta_data( 'Check-in', $d['check_in'] );
		if ( ! empty( $d['check_in_time'] ) ) $item->add_meta_data( 'Check-in Time', $d['check_in_time'] );
		if ( ! empty( $d['check_out'] ) ) $item->add_meta_data( 'Check-out', $d['check_out'] );
		if ( ! empty( $d['check_out_time'] ) ) $item->add_meta_data( 'Check-out Time', $d['check_out_time'] );
		if ( ! empty( $d['nights'] ) ) $item->add_meta_data( 'Nights', $d['nights'] );
		if ( ! empty( $d['extras'] ) ) $item->add_meta_data( 'Extras', implode( ', ', array_map( array( $this, 'format_extra_label' ), $d['extras'] ) ) );
		if ( ! empty( $d['extras_total'] ) ) $item->add_meta_data( 'Extras Total', wp_strip_all_tags( wc_price( $d['extras_total'] ) ) );
		if ( ! empty( $d['food'] ) ) {
			$item->add_meta_data( 'Food', 'owner' === $d['food']
				? 'Owner provided' . ( ! empty( $d['food_sealed'] ) ? ' (packed & sealed)' : '' )
				: 'Company provided'
			);
		}
		if ( ! empty( $d['vaccinations'] ) ) {
			$lines = array();
			foreach ( $d['vaccinations'] as $v ) {
				if ( ! empty( $v['name'] ) ) $lines[] = $v['name'] . ( ! empty( $v['expiry'] ) ? " (exp {$v['expiry']})" : '' );
			}
			if ( $lines ) $item->add_meta_data( 'Vaccinations', implode( ', ', $lines ) );
		}
		if ( ! empty( $d['care_notes'] ) ) $item->add_meta_data( 'Care Notes', $d['care_notes'] );
		if ( ! empty( $d['vet'] ) && is_array( $d['vet'] ) ) {
			$vet = $d['vet'];
			if ( ! empty( $vet['name'] ) ) $item->add_meta_data( 'Vet Name', $vet['name'] );
			if ( ! empty( $vet['email'] ) ) $item->add_meta_data( 'Vet Email', $vet['email'] );
			if ( ! empty( $vet['phone'] ) ) $item->add_meta_data( 'Vet Phone', $vet['phone'] );
			if ( ! empty( $vet['phone2'] ) ) $item->add_meta_data( 'Vet Phone 2', $vet['phone2'] );
		}
		if ( ! empty( $d['customer'] ) && is_array( $d['customer'] ) ) {
			$customer = $d['customer'];
			if ( ! empty( $customer['name'] ) ) $item->add_meta_data( 'Customer Name', $customer['name'] );
			if ( ! empty( $customer['email'] ) ) $item->add_meta_data( 'Customer Email', $customer['email'] );
			if ( ! empty( $customer['phone'] ) ) $item->add_meta_data( 'Customer Phone', $customer['phone'] );
			if ( ! empty( $customer['alternate_phone'] ) ) $item->add_meta_data( 'Customer Alternate Phone', $customer['alternate_phone'] );
			if ( ! empty( $customer['emergency_phone'] ) ) $item->add_meta_data( 'Customer Emergency Phone', $customer['emergency_phone'] );
			if ( ! empty( $customer['address'] ) ) $item->add_meta_data( 'Customer Address', $customer['address'] );
		}
	}

	public function add_order_contact_meta( $order, $data ) {
		if ( ! WC()->session ) return;

		$vet      = WC()->session->get( 'pvb_vet' );
		$customer = WC()->session->get( 'pvb_customer' );

		if ( is_array( $vet ) ) {
			foreach ( array(
				'_pvb_vet_name'   => 'name',
				'_pvb_vet_email'  => 'email',
				'_pvb_vet_phone'  => 'phone',
				'_pvb_vet_phone2' => 'phone2',
			) as $meta_key => $field ) {
				if ( ! empty( $vet[ $field ] ) ) $order->update_meta_data( $meta_key, $vet[ $field ] );
			}
		}

		if ( is_array( $customer ) ) {
			foreach ( array(
				'_pvb_customer_name'            => 'name',
				'_pvb_customer_email'           => 'email',
				'_pvb_customer_phone'           => 'phone',
				'_pvb_customer_alternate_phone' => 'alternate_phone',
				'_pvb_customer_emergency_phone' => 'emergency_phone',
				'_pvb_customer_address'         => 'address',
			) as $meta_key => $field ) {
				if ( ! empty( $customer[ $field ] ) ) $order->update_meta_data( $meta_key, $customer[ $field ] );
			}
		}
	}

	public function prefill_checkout_values( $value, $input ) {
		if ( ! WC()->session ) return $value;

		$customer = WC()->session->get( 'pvb_customer' );
		if ( ! is_array( $customer ) ) return $value;

		$name_parts = preg_split( '/\s+/', trim( $customer['name'] ?? '' ), 2 );
		$map = array(
			'billing_first_name' => $name_parts[0] ?? '',
			'billing_last_name'  => $name_parts[1] ?? '',
			'billing_email'      => $customer['email'] ?? '',
			'billing_phone'      => $customer['phone'] ?? '',
			'billing_address_1'  => $customer['address'] ?? '',
		);

		return array_key_exists( $input, $map ) && '' !== $map[ $input ] ? $map[ $input ] : $value;
	}
}
