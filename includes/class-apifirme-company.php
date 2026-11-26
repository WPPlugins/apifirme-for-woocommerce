<?php
/**
 * A company as the checkout needs it.
 *
 * @package Apifirme_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Turns apifirme's answer about a company into billing fields.
 */
final class Apifirme_Company {

	/**
	 * The billing fields for a company, from `GET /rest/v1/companies/{cui}`.
	 *
	 * Only what the checkout shows leaves the server: the rest of the answer
	 * stays here.
	 *
	 * @param array $company The decoded answer.
	 * @return array<string,mixed>
	 */
	public static function billing( array $company ): array {
		$cui = isset( $company['cui'] ) ? (int) $company['cui'] : 0;
		$vat = ! empty( $company['scp_tva'] );

		return array(
			'cui'         => $cui,
			// As it is written on an invoice: with RO where the company is
			// registered for VAT.
			'cui_display' => ( $vat ? 'RO' : '' ) . $cui,
			'company'     => self::text( $company['denumire'] ?? '' ),
			'nr_reg_com'  => self::text( $company['nr_reg_com'] ?? '' ),
			'address_1'   => self::street( $company ),
			'city'        => self::text( $company['localitate'] ?? '' ),
			'state'       => self::text( $company['judet'] ?? '' ),
			'postcode'    => self::text( $company['cod_postal'] ?? '' ),
			'country'     => 'RO',
			'vat'         => $vat,
			'inactive'    => ! empty( $company['status_inactiv'] ),
			'struck_off'  => 'RADIERE' === ( $company['stare'] ?? '' ),
		);
	}

	/**
	 * The street line of the company's address.
	 *
	 * The registered office comes in parts; where the company's address is
	 * that office (nearly always), the line is made of them. Where the fiscal
	 * domicile is elsewhere, the address comes as one text and is used whole.
	 *
	 * @param array $company The decoded answer.
	 */
	private static function street( array $company ): string {
		$office = isset( $company['sediu_social'] ) && is_array( $company['sediu_social'] ) ? $company['sediu_social'] : array();
		$same   = self::text( $office['localitate'] ?? '' ) === self::text( $company['localitate'] ?? '' )
			&& self::text( $office['judet'] ?? '' ) === self::text( $company['judet'] ?? '' );
		$street = self::text( $office['strada'] ?? '' );

		if ( $same && '' !== $street ) {
			$number  = self::text( $office['numar'] ?? '' );
			$details = self::text( $office['detalii'] ?? '' );
			$line    = $street . ( '' !== $number ? ' nr. ' . $number : '' );

			return '' !== $details ? $line . ', ' . $details : $line;
		}

		return self::text( $company['adresa_completa'] ?? '' );
	}

	/**
	 * A value as a single line of text.
	 *
	 * @param mixed $value What the answer holds.
	 */
	private static function text( $value ): string {
		return is_scalar( $value ) ? trim( preg_replace( '/\s+/u', ' ', (string) $value ) ?? '' ) : '';
	}
}
