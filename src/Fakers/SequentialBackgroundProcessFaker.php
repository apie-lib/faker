<?php
namespace Apie\Faker\Fakers;

use Apie\Core\BackgroundProcess\BackgroundProcessDeclaration;
use Apie\Core\BackgroundProcess\SequentialBackgroundProcess;
use Apie\Core\Lists\ItemHashmap;
use Apie\Faker\Interfaces\ApieClassFaker;
use Faker\Generator;
use ReflectionClass;

/**
 * SequentialBackgroundProcess requires an interface in the constructor, so it can not be faked by reflection.
 *
 * @implements ApieClassFaker<SequentialBackgroundProcess>
 */
class SequentialBackgroundProcessFaker implements ApieClassFaker
{
    public function supports(ReflectionClass $class): bool
    {
        return $class->name === SequentialBackgroundProcess::class;
    }

    public function fakeFor(Generator $generator, ReflectionClass $class): SequentialBackgroundProcess
    {
        return self::createForDeclaration(self::findDeclaration($generator));
    }

    public static function createForDeclaration(BackgroundProcessDeclaration $declaration): SequentialBackgroundProcess
    {
        return new SequentialBackgroundProcess($declaration, new ItemHashmap());
    }

    /**
     * Searches for an already loaded declaration with the same short name. Falls back to an empty declaration.
     */
    public static function findDeclaration(?Generator $generator = null, ?string $shortName = null): BackgroundProcessDeclaration
    {
        $candidates = [];
        foreach (get_declared_classes() as $className) {
            $refl = new ReflectionClass($className);
            if (!$refl->isInstantiable() || !$refl->implementsInterface(BackgroundProcessDeclaration::class)) {
                continue;
            }
            if ($refl->getConstructor()?->getNumberOfRequiredParameters()) {
                continue;
            }
            if ($refl->isAnonymous() || $refl->getNamespaceName() === 'Apie\Faker\Fakers') {
                continue;
            }
            if ($shortName === null || $refl->getShortName() === $shortName) {
                $candidates[] = $refl;
            }
        }
        if ($candidates) {
            $refl = $generator ? $generator->randomElement($candidates) : reset($candidates);
            return $refl->newInstance();
        }

        return new EmptyBackgroundProcessDeclaration();
    }
}
