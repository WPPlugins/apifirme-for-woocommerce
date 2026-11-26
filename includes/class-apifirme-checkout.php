<?php
/**
 * "Cumpăr pe firmă" at the checkout.
 *
 * @package Apifirme_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * The checkout's fields, the lookup behind them, and what is kept with the
 * order.
 */
final class Apifirme_Checkout {

	private const NONCE  = 'apifirme_wc_lookup';
	private const ACTION = 'apifirme_wc_lookup';

	/**
	 * How many lookups one address may make in ten minutes: the lookup is
	 * open to visitors, and each new CUI costs the shop a request.
	 */
	private const PER_VISITOR = 12;

	/**
	 * Hooks everything in.
	 */
	public static function init(): void {
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'lookup' ) );
		add_action( 'wp_ajax_nopriv_' . self::ACTION, array( __CLASS__, 'lookup' ) );

		if ( ! Apifirme_Settings::enabled() ) {
			return;
		}

		add_filter( 'woocommerce_billing_fields', array( __CLASS__, 'fields' ), 20 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'validate' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'woocommerce_admin_order_data_after_billing_address', array( __CLASS__, 'show_in_admin' ) );
		add_filter( 'woocommerce_order_formatted_billing_address', array( __CLASS__, 'in_address' ), 10, 2 );
		add_filter( 'woocommerce_formatted_address_replacements', array( __CLASS__, 'replacements' ), 10, 2 );
		add_filter( 'woocommerce_localisation_address_formats', array( __CLASS__, 'formats' ) );
	}

	/**
	 * The fields added to the billing address: the choice, the CUI, the
	 * trade register number.
	 *
	 * @param array $fields The billing fields.
	 */
	public static function fields( $fields ) {
		$fields['billing_apifirme_company'] = array(
			'type'     => 'checkbox',
			'label'    => __( 'Cumpăr pe firmă', 'apifirme-for-woocommerce' ),
			'required' => false,
			'class'    => array( 'form-row-wide', 'apifirme-company-toggle' ),
			'priority' => 24,
		);

		$fields['billing_apifirme_cui'] = array(
			'type'        => 'text',
			'label'       => __( 'CUI', 'apifirme-for-woocommerce' ),
			'placeholder' => 'RO13548146',
			'required'    => false,
			'class'       => array( 'form-row-first', 'apifirme-company-field' ),
			'priority'    => 25,
			'maxlength'   => 14,
		);

		$fields['billing_apifirme_reg'] = array(
			'type'     => 'text',
			'label'    => __( 'Nr. registrul comerțului', 'apifirme-for-woocommerce' ),
			'required' => false,
			'class'    => array( 'form-row-last', 'apifirme-company-field' ),
			'priority' => 26,
		);

		// The company's name follows the CUI that fills it. A shop that hides
		// WooCommerce's company field (its default in newer versions) gets it
		// back here: whoever buys as a company has to be named.
		if ( ! isset( $fields['billing_company'] ) ) {
			$fields['billing_company'] = array(
				'type'         => 'text',
				'label'        => __( 'Denumirea firmei', 'apifirme-for-woocommerce' ),
				'required'     => false,
				'class'        => array( 'form-row-wide' ),
				'autocomplete' => 'organization',
			);
		}

		$fields['billing_company']['priority'] = 27;
		$fields['billing_company']['class']    = array_merge( (array) ( $fields['billing_company']['class'] ?? array() ), array( 'apifirme-company-field' ) );

		return $fields;
	}

	/**
	 * The script and its texts, on the checkout only.
	 */
	public static function assets(): void {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return;
		}

		wp_enqueue_script( 'apifirme-wc-checkout', plugins_url( 'assets/checkout.js', APIFIRME_WC_FILE ), array(), APIFIRME_WC_VERSION, true );
		wp_enqueue_style( 'apifirme-wc-checkout', plugins_url( 'assets/checkout.css', APIFIRME_WC_FILE ), array(), APIFIRME_WC_VERSION );

		wp_localize_script(
			'apifirme-wc-checkout',
			'apifirmeWc',
			array(
				'url'    => admin_url( 'admin-ajax.php' ),
				'action' => self::ACTION,
				'nonce'  => wp_create_nonce( self::NONCE ),
				'texts'  => array(
					'searching'  => __( 'Căutăm firma…', 'apifirme-for-woocommerce' ),
					'found'      => __( 'Datele firmei au fost completate. Verifică-le.', 'apifirme-for-woocommerce' ),
					'vat'        => __( 'plătitoare de TVA', 'apifirme-for-woocommerce' ),
					'no_vat'     => __( 'neplătitoare de TVA', 'apifirme-for-woocommerce' ),
					'inactive'   => __( 'Atenție: firma este declarată inactivă fiscal.', 'apifirme-for-woocommerce' ),
					'struck_off' => __( 'Atenție: firma este radiată.', 'apifirme-for-woocommerce' ),
					'not_found'  => __( 'Nu am găsit o firmă cu acest CUI. Completează datele de mână.', 'apifirme-for-woocommerce' ),
					'invalid'    => __( 'Acesta nu este un CUI valid.', 'apifirme-for-woocommerce' ),
					'personal'   => __( 'Acesta pare un cod numeric personal, nu un CUI. Nu l-am trimis nicăieri.', 'apifirme-for-woocommerce' ),
					'busy'       => __( 'Datele firmei nu pot fi aduse acum. Completează-le de mână.', 'apifirme-for-woocommerce' ),
				),
			)
		);
	}

	/**
	 * The lookup the checkout's script asks for. Answers JSON.
	 */
	public static function lookup(): void {
		if ( ! check_ajax_referer( self::NONCE, 'nonce', false ) ) {
			wp_send_json( array( 'status' => 'busy' ), 403 );
		}

		// Checked here before anything leaves the shop: what is no CUI costs
		// nothing, and a personal number goes nowhere.
		$read = Apifirme_Cui::parse( isset( $_POST['cui'] ) ? wp_unslash( $_POST['cui'] ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- parsed, never stored or echoed.

		if ( ! $read['ok'] ) {
			wp_send_json( array( 'status' => 'personal' === $read['reason'] ? 'personal' : 'invalid' ) );
		}

		if ( ! Apifirme_Settings::enabled() || ! self::allowed() ) {
			wp_send_json( array( 'status' => 'busy' ) );
		}

		wp_send_json( Apifirme_Client::lookup( $read['cui'] ) );
	}

	/**
	 * Whether this visitor may look another company up now.
	 */
	private static function allowed(): bool {
		$address = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$name    = 'apifirme_wc_v_' . md5( $address );
		$made    = (int) get_transient( $name );

		if ( $made >= self::PER_VISITOR ) {
			return false;
		}

		set_transient( $name, $made + 1, 10 * MINUTE_IN_SECONDS );

		return true;
	}

	/**
	 * Whoever buys as a company gives a CUI that is one.
	 *
	 * @param array    $data   The posted checkout data.
	 * @param WP_Error $errors Where the checkout's errors go.
	 */
	public static function validate( $data, $errors ): void {
		if ( empty( $data['billing_apifirme_company'] ) ) {
			return;
		}

		$read = Apifirme_Cui::parse( $data['billing_apifirme_cui'] ?? '' );

		if ( ! $read['ok'] ) {
			$errors->add(
				'apifirme_cui',
				'personal' === $read['reason']
					? __( 'La CUI ai scris un cod numeric personal. Scrie codul firmei.', 'apifirme-for-woocommerce' )
					: __( 'Scrie un CUI valid pentru firma pe care cumperi.', 'apifirme-for-woocommerce' )
			);
		}

		if ( '' === trim( (string) ( $data['billing_company'] ?? '' ) ) ) {
			$errors->add( 'apifirme_company', __( 'Scrie denumirea firmei.', 'apifirme-for-woocommerce' ) );
		}

		if ( 'yes' === get_option( Apifirme_Settings::OPTION_REQUIRED, 'no' ) && '' === trim( (string) ( $data['billing_apifirme_reg'] ?? '' ) ) ) {
			$errors->add( 'apifirme_reg', __( 'Scrie numărul din registrul comerțului.', 'apifirme-for-woocommerce' ) );
		}
	}

	/**
	 * Keeps the CUI and the register number with the order.
	 *
	 * @param WC_Order $order The order being made.
	 * @param array    $data  The posted checkout data.
	 */
	public static function save( $order, $data ): void {
		if ( empty( $data['billing_apifirme_company'] ) ) {
			return;
		}

		$typed = strtoupper( preg_replace( '/\s+/', '', (string) ( $data['billing_apifirme_cui'] ?? '' ) ) );
		$read  = Apifirme_Cui::parse( $typed );

		if ( $read['ok'] ) {
			// As the customer wrote it: with RO where they put it.
			$order->update_meta_data( '_billing_apifirme_cui', ( 0 === strpos( $typed, 'RO' ) ? 'RO' : '' ) . $read['cui'] );
		}

		$order->update_meta_data( '_billing_apifirme_reg', sanitize_text_field( (string) ( $data['billing_apifirme_reg'] ?? '' ) ) );
	}

	/**
	 * The two values under the billing address, on the order's page.
	 *
	 * @param WC_Order $order The order shown.
	 */
	public static function show_in_admin( $order ): void {
		$cui = $order->get_meta( '_billing_apifirme_cui' );
		$reg = $order->get_meta( '_billing_apifirme_reg' );

		if ( $cui ) {
			echo '<p><strong>' . esc_html__( 'CUI', 'apifirme-for-woocommerce' ) . ':</strong> ' . esc_html( $cui ) . '</p>';
		}

		if ( $reg ) {
			echo '<p><strong>' . esc_html__( 'Nr. registrul comerțului', 'apifirme-for-woocommerce' ) . ':</strong> ' . esc_html( $reg ) . '</p>';
		}
	}

	/**
	 * The two values as parts of the order's billing address, so that the
	 * e-mails and the invoice plugins that print it have them.
	 *
	 * @param array    $address The address' parts.
	 * @param WC_Order $order   The order.
	 */
	public static function in_address( $address, $order ) {
		if ( is_array( $address ) ) {
			$address['apifirme_cui'] = (string) $order->get_meta( '_billing_apifirme_cui' );
			$address['apifirme_reg'] = (string) $order->get_meta( '_billing_apifirme_reg' );
		}

		return $address;
	}

	/**
	 * What the placeholders of the address format stand for.
	 *
	 * @param array $replacements The placeholders and their values.
	 * @param array $args         The address' parts.
	 */
	public static function replacements( $replacements, $args ) {
		$cui = isset( $args['apifirme_cui'] ) ? (string) $args['apifirme_cui'] : '';
		$reg = isset( $args['apifirme_reg'] ) ? (string) $args['apifirme_reg'] : '';

		$replacements['{apifirme_cui}'] = '' !== $cui ? 'CUI: ' . $cui : '';
		$replacements['{apifirme_reg}'] = '' !== $reg ? 'Nr. reg. com.: ' . $reg : '';

		return $replacements;
	}

	/**
	 * Romania's address format, with the two values after the company.
	 *
	 * @param array $formats The formats by country.
	 */
	public static function formats( $formats ) {
		$base          = isset( $formats['RO'] ) ? $formats['RO'] : ( $formats['default'] ?? "{name}\n{company}\n{address_1}\n{address_2}\n{city}\n{state}\n{postcode}\n{country}" );
		$formats['RO'] = false !== strpos( $base, '{company}' )
			? str_replace( '{company}', "{company}\n{apifirme_cui}\n{apifirme_reg}", $base )
			: $base . "\n{apifirme_cui}\n{apifirme_reg}";

		return $formats;
	}
}
