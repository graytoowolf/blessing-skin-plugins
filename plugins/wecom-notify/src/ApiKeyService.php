<?php

namespace WeCom\Notify;

use Illuminate\Support\Facades\Crypt;

/**
 * Storage and verification for the plugin's single API key.
 *
 * The key is stored symmetrically encrypted (Crypt::encryptString,
 * same treatment as the corpsecret) so it can be revealed again in
 * the admin panel — the key is meant to be used by several external
 * programs, and losing it must not force a rotation. Verification
 * still uses a constant-time comparison against the decrypted value.
 *
 * Legacy data (written by v1.0.0, which stored the plaintext under
 * the misleading `api_key_hash` key) is transparently re-encrypted
 * on first read.
 */
class ApiKeyService
{
    /** Encrypted storage key (v1.1+). */
    public const CIPHER_KEY = 'wecom-notify.api_key_cipher';

    /** Legacy plaintext storage key (v1.0.0); kept only for migration reads. */
    public const LEGACY_KEY = 'wecom-notify.api_key_hash';

    public const MASK_KEY = 'wecom-notify.api_key_mask';

    /** Generates and persists a fresh 256-bit key. Returns the plaintext. */
    public function generate(): string
    {
        $key = bin2hex(random_bytes(32)); // 64 hex chars, 256-bit

        $this->persist($key);

        return $key;
    }

    /** Persists the key encrypted, plus its display mask. */
    protected function persist(string $key): void
    {
        option([
            self::CIPHER_KEY => Crypt::encryptString($key),
            self::MASK_KEY => substr($key, 0, 4).'****'.substr($key, -4),
        ]);
    }

    /**
     * The stored key in plaintext, or null when none is configured.
     *
     * Also migrates the legacy v1.0.0 plaintext storage (if any) to
     * the encrypted form, and cleans it up afterwards.
     */
    public function plaintext(): ?string
    {
        $cipher = option(self::CIPHER_KEY, null, true);
        if (is_string($cipher) && $cipher !== '') {
            try {
                $key = Crypt::decryptString($cipher);
            } catch (\Throwable) {
                return null; // APP_KEY changed or corrupted data
            }

            return $key !== '' ? $key : null;
        }

        // Legacy migration: v1.0.0 stored the raw key under api_key_hash.
        $legacy = option(self::LEGACY_KEY, null, true);
        if (is_string($legacy) && $legacy !== '' && ctype_xdigit($legacy) && strlen($legacy) === 64) {
            $this->persist($legacy);
            option([self::LEGACY_KEY => '']);

            return $legacy;
        }

        return null;
    }

    /** Constant-time verification of a submitted key. */
    public function verify(string $key): bool
    {
        $stored = $this->plaintext();

        return $stored !== null && hash_equals($stored, $key);
    }

    /** Mask for display, e.g. `a1b2****c3d4`. */
    public function mask(): string
    {
        return (string) option(self::MASK_KEY, '');
    }

    /** Whether any key is configured (encrypted or legacy). */
    public function hasKey(): bool
    {
        return $this->plaintext() !== null;
    }
}
