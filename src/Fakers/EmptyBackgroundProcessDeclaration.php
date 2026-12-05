<?php
namespace Apie\Faker\Fakers;

use Apie\Core\BackgroundProcess\BackgroundProcessDeclaration;

/**
 * Used by the faker datalayer when the original background process declaration can not be found.
 */
final class EmptyBackgroundProcessDeclaration implements BackgroundProcessDeclaration
{
    public static function retrieveDeclaration(int $version): array
    {
        return [];
    }

    public function getCurrentVersion(): int
    {
        return 1;
    }

    public static function getMaxRetries(int $version): int
    {
        return 1;
    }
}
