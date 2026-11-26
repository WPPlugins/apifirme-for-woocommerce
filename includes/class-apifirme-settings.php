<?php
/**
 * The plugin's settings, under WooCommerce > Settings > Advanced > apifirme.
 *
 * @package Apifirme_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * The API key and what the checkout asks for.
 */
final class Apifirme_Settings {

	public const OPTION_ENABLED  = 'apifirme_wc_enabled';
	public const OPTION_REQUIRED = 'apifirme_wc_company_required';

	/**
	 * Hooks the section into WooCommerce's settings.
	 */
	public static function init(): void {
		add_filter( 'woocommerce_get_sections_advanced', array( __CLASS__, 'section' ) );
		add_filter( 'woocommerce_get_settings_advanced', array( __CLASS__, 'fields' ), 10, 2 );
		add_action( 'woocommerce_admin_field_apifirme_status', array( __CLASS__, 'status' ) );
	}

	/**
	 * Whether the checkout offers "cumpăr pe firmă".
	 */
	public static function enabled(): bool {
		return 'yes' === get_option( self::OPTION_ENABLED, 'yes' ) && '' !== Apifirme_Client::api_key();
	}

	/**
	 * Adds the section.
	 *
	 * @param array $sections The sections of the Advanced tab.
	 */
	public static function section( $sections ) {
		$sections['apifirme'] = __( 'apifirme', 'apifirme-for-woocommerce' );
		return $sections;
	}

	/**
	 * The section's fields.
	 *
	 * @param array  $settings The tab's settings.
	 * @param string $section  The section shown.
	 */
	public static function fields( $settings, $section ) {
		if ( 'apifirme' !== $section ) {
			return $settings;
		}

		$from_config = defined( 'APIFIRME_API_KEY' );

		return array(
			array(
				'title' => __( 'apifirme: cumpărături pe firmă', 'apifirme-for-woocommerce' ),
				'type'  => 'title',
				'desc'  => sprintf(
					/* translators: %s: link to apifirme.dev */
					__( 'La casă, clientul care cumpără pe firmă scrie CUI-ul, iar denumirea, numărul din registrul comerțului și adresa se completează din datele oficiale. Ai nevoie de o cheie API de la %s (planul gratuit are 100 de cereri pe lună; un CUI cerut a doua oară în aceeași zi nu costă nimic).', 'apifirme-for-woocommerce' ),
					'<a href="https://apifirme.dev/cont" target="_blank" rel="noopener">apifirme.dev</a>'
				),
				'id'    => 'apifirme_wc_section',
			),
			array(
				'title'   => __( 'Activ', 'apifirme-for-woocommerce' ),
				'desc'    => __( 'Arată „Cumpăr pe firmă” la casă', 'apifirme-for-woocommerce' ),
				'id'      => self::OPTION_ENABLED,
				'type'    => 'checkbox',
				'default' => 'yes',
			),
			array(
				'title'             => __( 'Cheia API', 'apifirme-for-woocommerce' ),
				'desc'              => $from_config
					? __( 'Cheia este luată din constanta APIFIRME_API_KEY din wp-config.php.', 'apifirme-for-woocommerce' )
					: __( 'Începe cu af_live_. Rămâne pe server: nu ajunge în pagina casei.', 'apifirme-for-woocommerce' ),
				'id'                => Apifirme_Client::OPTION_KEY,
				'type'              => 'password',
				'default'           => '',
				'autoload'          => false,
				'custom_attributes' => $from_config ? array( 'disabled' => 'disabled' ) : array( 'autocomplete' => 'off' ),
			),
			array(
				'title'   => __( 'Denumirea firmei', 'apifirme-for-woocommerce' ),
				'desc'    => __( 'Cere și numărul din registrul comerțului când se cumpără pe firmă', 'apifirme-for-woocommerce' ),
				'id'      => self::OPTION_REQUIRED,
				'type'    => 'checkbox',
				'default' => 'no',
			),
			array(
				'type' => 'apifirme_status',
				'id'   => 'apifirme_wc_status',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'apifirme_wc_section',
			),
		);
	}

	/**
	 * What is left of the month's requests, as the last answer said.
	 */
	public static function status(): void {
		$quota = get_option( Apifirme_Client::OPTION_QUOTA );

		echo '<tr valign="top"><th scope="row" class="titledesc">' . esc_html__( 'Cereri rămase luna aceasta', 'apifirme-for-woocommerce' ) . '</th><td class="forminp">';

		if ( is_array( $quota ) && isset( $quota['left'], $quota['at'] ) ) {
			printf(
				/* translators: 1: number of requests, 2: date and time */
				esc_html__( '%1$s (la ultima cerere, %2$s)', 'apifirme-for-woocommerce' ),
				'<strong>' . esc_html( number_format_i18n( (int) $quota['left'] ) ) . '</strong>',
				esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $quota['at'] ) )
			);

			if ( (int) $quota['left'] < 20 ) {
				echo ' <a href="https://apifirme.dev/preturi" target="_blank" rel="noopener">' . esc_html__( 'Planuri cu mai multe cereri', 'apifirme-for-woocommerce' ) . '</a>';
			}
		} else {
			esc_html_e( 'Se va vedea după prima căutare.', 'apifirme-for-woocommerce' );
		}

		echo '</td></tr>';
	}
}
