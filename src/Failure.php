<?php
/**
 * A passkey that failed verification.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys;

use RuntimeException;

/**
 * Thrown by every check, carrying the Reason it failed for.
 *
 * The exception message is for a developer's log and may name the detail
 * that failed; show a person `$failure->reason->message()` instead.
 *
 * @since 1.0.0
 */
final class Failure extends RuntimeException {

	/**
	 * The most of a detail that is kept.
	 *
	 * @since 1.0.0
	 */
	public const int MAX_DETAIL = 200;

	/**
	 * Make one.
	 *
	 * @since 1.0.0
	 *
	 * @param Reason $reason Which check failed.
	 * @param string $detail For the log. It may quote what was posted, and a
	 *                       log is read by people and programs: printable
	 *                       ASCII only, and cut short.
	 */
	public function __construct( public readonly Reason $reason, string $detail = '' ) {
		$detail = substr( (string) preg_replace( '/[^\x20-\x7E]/', '?', $detail ), 0, self::MAX_DETAIL );

		parent::__construct( '' === $detail ? $reason->value : $reason->value . ': ' . $detail );
	}

	/**
	 * Throw unless a check holds.
	 *
	 * @since 1.0.0
	 *
	 * @param bool   $holds  The check.
	 * @param Reason $reason Why it failed.
	 * @param string $detail For the log.
	 *
	 * @return void
	 *
	 * @throws self When it does not hold.
	 */
	public static function unless( bool $holds, Reason $reason, string $detail = '' ): void {
		if ( ! $holds ) {
			throw new self( $reason, $detail ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a Failure is logged and answered with a fixed sentence, never printed.
		}
	}
}
