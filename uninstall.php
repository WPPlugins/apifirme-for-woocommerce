<?php
/**
 * Removes what the plugin keeps in the options when it is deleted. Orders
 * keep the CUI and the register number they were placed with.
 *
 * @package Apifirme_WooCommerce
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'apifirme_wc_api_key' );
delete_option( 'apifirme_wc_enabled' );
delete_option( 'apifirme_wc_company_required' );
delete_option( 'apifirme_wc_quota_remaining' );
