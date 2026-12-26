<?php
/**
 * The Store API's exception, for PHPStan only.
 *
 * @package Performant\WholesalePrices
 */

namespace Automattic\WooCommerce\StoreApi\Exceptions;

if ( ! class_exists( RouteException::class ) ) {
	class RouteException extends \Exception {
		public function __construct( string $error_code, string $message, int $http_status_code = 400 ) {
			parent::__construct( $message, $http_status_code );
		}
	}
}
