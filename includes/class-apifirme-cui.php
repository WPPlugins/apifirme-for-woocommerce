<?php
/**
 * The CUI (cod unic de identificare) as people type it.
 *
 * @package Apifirme_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads and checks a CUI locally, before anything is sent anywhere.
 */
final class Apifirme_Cui {

	/**
	 * The weights of the check digit, for a number padded to nine digits.
	 */
	private const WEIGHTS = array( 7, 5, 3, 2, 1, 7, 5, 3, 2 );

	/**
	 * Reads what was typed: blanks and an RO prefix are let through.
	 *
	 * @param mixed $raw What the customer typed.
	 * @return array{ok:bool,cui?:int,reason?:string} `reason` is `empty`,
	 *     `personal` (thirteen digits: a personal number, which is never sent
	 *     anywhere) or `invalid`.
	 */
	public static function parse( $raw ): array {
		if ( ! is_string( $raw ) && ! is_int( $raw ) ) {
			return array( 'ok' => false, 'reason' => 'invalid' );
		}

		$text = strtoupper( preg_replace( '/[\s\x{00A0}]+/u', '', (string) $raw ) ?? '' );

		if ( '' === $text ) {
			return array( 'ok' => false, 'reason' => 'empty' );
		}

		if ( 0 === strpos( $text, 'RO' ) ) {
			$text = substr( $text, 2 );
		}

		// A personal identity number (CNP) has thirteen digits. It is not a
		// company's code, and it must not leave the shop.
		if ( preg_match( '/^\d{13}$/', $text ) ) {
			return array( 'ok' => false, 'reason' => 'personal' );
		}

		if ( ! preg_match( '/^[1-9]\d{1,9}$/', $text ) || ! self::valid( (int) $text ) ) {
			return array( 'ok' => false, 'reason' => 'invalid' );
		}

		return array( 'ok' => true, 'cui' => (int) $text );
	}

	/**
	 * Whether the number's last digit is the check digit of the others.
	 *
	 * @param int $cui The number, check digit included.
	 */
	public static function valid( int $cui ): bool {
		if ( $cui < 10 || $cui > 9999999999 ) {
			return false;
		}

		$check  = $cui % 10;
		$digits = str_pad( (string) intdiv( $cui, 10 ), 9, '0', STR_PAD_LEFT );
		$sum    = 0;

		foreach ( self::WEIGHTS as $i => $weight ) {
			$sum += $weight * (int) $digits[ $i ];
		}

		$expected = ( $sum * 10 ) % 11;

		return ( 10 === $expected ? 0 : $expected ) === $check;
	}
}
