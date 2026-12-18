<?php
/**
 * Masks secrets in the text stored in, and e-mailed about, an incident.
 *
 * @package Debug_This
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Class Debug_This_Incident_Redactor
 *
 * Error messages and request data can carry passwords, API keys, tokens and e-mail addresses.
 * Everything is masked before it is saved, so the database and the e-mails never hold them. The
 * masking is not reversible. It runs inside a crashing request, so it uses plain PHP only.
 */
class Debug_This_Incident_Redactor {

	/**
	 * Regex fragment matching names that usually hold a secret.
	 *
	 * @var string
	 */
	const SECRET_NAME = '(?:pass(?:word|wd)?|secret|token|api[_-]?key|apikey|auth[_-]?key|secure[_-]?auth|logged[_-]?in|nonce[_-]?key|nonce[_-]?salt|salt|private[_-]?key|access[_-]?key|client[_-]?secret|credential|license[_-]?key)';

	/**
	 * Masks secrets in free text (error messages, request data). Not reversible.
	 *
	 * @param string $text Text to clean.
	 *
	 * @return string
	 */
	public static function redact_text( string $text ): string {
		// Quoted values assigned to secret-looking names: 'DB_PASSWORD', 'x' / "api_key" => "x" / $token = 'x'.
		$text = preg_replace(
			'/(' . self::SECRET_NAME . '[\w-]*[\'"]?\s*(?:,|=>|=|:)\s*)([\'"])(.*?)\2/i',
			'$1$2[REDACTED]$2',
			$text
		) ?? $text;

		// Token formats that are recognisable on their own.
		$text = preg_replace( self::known_token_patterns(), '[REDACTED]', $text ) ?? $text;

		// Authorization headers and cookies.
		$text = preg_replace( '/(Authorization:\s*)\S+(?:\s+\S+)?/i', '$1[REDACTED]', $text ) ?? $text;
		$text = preg_replace( '/((?:Set-)?Cookie:\s*).+/i', '$1[REDACTED]', $text ) ?? $text;

		// WordPress nonces and password-like query arguments.
		$text = preg_replace( '/([?&](?:_wpnonce|nonce|key|token|password|pwd)=)[^&\s]+/i', '$1[REDACTED]', $text ) ?? $text;

		// E-mail addresses.
		$text = preg_replace( '/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/', '[REDACTED-EMAIL]', $text ) ?? $text;

		return $text;
	}

	/**
	 * Patterns of token formats that are recognisable on their own.
	 *
	 * @return string[] Regular expressions.
	 */
	private static function known_token_patterns(): array {
		return [
			'/\bsk-[A-Za-z0-9_\-]{20,}\b/',                 // OpenAI / Anthropic style keys.
			'/\bAKIA[0-9A-Z]{16}\b/',                       // AWS access key id.
			'/\bgh[pousr]_[A-Za-z0-9]{36,}\b/',             // GitHub tokens.
			'/\bxox[baprs]-[A-Za-z0-9\-]{10,}\b/',          // Slack tokens.
			'/\beyJ[A-Za-z0-9_\-]{10,}\.[A-Za-z0-9_\-]{10,}\.[A-Za-z0-9_\-]{10,}\b/', // JWT.
		];
	}
}
