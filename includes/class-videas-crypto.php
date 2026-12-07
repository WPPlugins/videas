<?php
/**
 * Chiffrement au repos de la clé d'accès Videas.
 *
 * La clé n'est jamais stockée en clair : on utilise le chiffrement symétrique
 * authentifié de libsodium (présent par défaut en PHP >= 7.2), avec une clé
 * dérivée des secrets de wp-config.php (AUTH_KEY / SECURE_AUTH_KEY). Ainsi la
 * clé chiffrée d'un site n'est pas déchiffrable sur un autre.
 *
 * @package Videas
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Utilitaire de chiffrement/déchiffrement.
 */
class Videas_Crypto {

	/**
	 * Dérive une clé de 32 octets à partir des secrets WordPress.
	 *
	 * @return string Clé binaire de SODIUM_CRYPTO_SECRETBOX_KEYBYTES octets.
	 */
	private static function key() {
		$material = wp_salt( 'auth' ) . wp_salt( 'secure_auth' );
		// hash brut 32 octets adapté à secretbox.
		return substr( hash( 'sha256', $material, true ), 0, SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}

	/**
	 * Chiffre une valeur.
	 *
	 * @param string $plaintext Texte en clair.
	 * @return string Chaîne base64 (nonce || ciphertext), vide si $plaintext vide.
	 */
	public static function encrypt( $plaintext ) {
		if ( '' === (string) $plaintext ) {
			return '';
		}
		$nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = sodium_crypto_secretbox( $plaintext, $nonce, self::key() );
		return base64_encode( $nonce . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- stockage binaire, pas de l'obfuscation.
	}

	/**
	 * Déchiffre une valeur produite par encrypt().
	 *
	 * @param string $encoded Chaîne base64 (nonce || ciphertext).
	 * @return string Texte en clair, ou chaîne vide si invalide.
	 */
	public static function decrypt( $encoded ) {
		if ( '' === (string) $encoded ) {
			return '';
		}
		$raw = base64_decode( $encoded, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- décodage binaire.
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		$nonce  = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$plain  = sodium_crypto_secretbox_open( $cipher, $nonce, self::key() );
		return ( false === $plain ) ? '' : $plain;
	}
}
