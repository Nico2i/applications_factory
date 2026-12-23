<?php

namespace App\Doctrine;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Type;

/**
 * Chiffre les secrets (mots de passe de bases, secrets OIDC) avant leur écriture en base.
 */
final class EncryptedStringType extends Type
{
    public const NAME = 'encrypted_string';

    private static string $key = '';

    public static function setKey(#[\SensitiveParameter] string $base64Key): void
    {
        self::$key = $base64Key;
    }

    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return $platform->getClobTypeDeclarationSQL($column);
    }

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value || '' === $value) {
            return null;
        }

        $nonce = random_bytes(\SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return base64_encode($nonce.sodium_crypto_secretbox((string) $value, $nonce, self::key()));
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value || '' === $value) {
            return null;
        }

        $raw = base64_decode(\is_resource($value) ? stream_get_contents($value) : (string) $value, true);
        $plain = false === $raw || \strlen($raw) <= \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ? false : sodium_crypto_secretbox_open(
            substr($raw, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($raw, 0, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            self::key(),
        );

        if (false === $plain) {
            throw new \RuntimeException('Secret illisible : APP_ENCRYPTION_KEY a probablement changé depuis son enregistrement.');
        }

        return $plain;
    }

    private static function key(): string
    {
        $key = base64_decode(self::$key, true);
        if (false === $key || \SODIUM_CRYPTO_SECRETBOX_KEYBYTES !== \strlen($key)) {
            throw new \RuntimeException('APP_ENCRYPTION_KEY doit contenir 32 octets encodés en base64. Lancez « php bin/console app:generate-key ».');
        }

        return $key;
    }
}
