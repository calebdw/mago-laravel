<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Composer\Autoload\ClassLoader;
use Symfony\Component\Finder\Finder;

use function file_get_contents;
use function is_file;
use function preg_match;
use function realpath;
use function str_starts_with;
use function strtr;
use function substr;

/**
 * Finds the files of the project, without those of its dependencies.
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

    /**
     * Finds the files that Composer always loads, which is where helper functions are.
     *
     * @param string $pattern What the file has to contain.
     *
     * @return list<string>
     */
    public static function findLoaded(string $pattern): array
    {
        $files = [];
        foreach (ClassLoader::getRegisteredLoaders() as $vendor => $_) {
            $list = $vendor . '/composer/autoload_files.php';
            /** @var array<string, string> $loaded */
            $loaded = is_file($list) ? (require $list) : [];
            foreach ($loaded as $file) {
                $path = realpath($file);
                if (
                    $path !== false
                    && !str_starts_with($path, $vendor . '/')
                    && preg_match($pattern, (string) file_get_contents($path)) === 1
                ) {
                    $files[] = $path;
                }
            }
        }

        return $files;
    }
}
