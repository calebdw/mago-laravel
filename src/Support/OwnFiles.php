<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Composer\Autoload\ClassLoader;
use Symfony\Component\Finder\Finder;

use function realpath;
use function str_starts_with;
use function strtr;
use function substr;

/**
 * Finds the classes of the project, without those of its dependencies.
 */
final class OwnFiles
{
    /**
     * @param string $pattern What the file has to contain.
     *
     * @return array<string, string> The path of each class.
     */
    public static function find(string $pattern): array
    {
        $files = [];
        foreach (ClassLoader::getRegisteredLoaders() as $vendor => $loader) {
            foreach ($loader->getPrefixesPsr4() as $namespace => $directories) {
                foreach ($directories as $directory) {
                    // A package of the project itself is only a link in `vendor`.
                    $path = realpath($directory);
                    if ($path === false || str_starts_with($path, $vendor . '/')) {
                        continue;
                    }

                    $finder = (new Finder())
                        ->files()
                        ->name('/^[A-Z]\w*\.php$/')
                        ->contains($pattern)
                        ->in($path);
                    foreach ($finder as $file) {
                        $name = substr($file->getRelativePathname(), offset: 0, length: -4);
                        $files[$namespace . strtr($name, from: '/', to: '\\')] = $file->getPathname();
                    }
                }
            }
        }

        return $files;
    }
}
