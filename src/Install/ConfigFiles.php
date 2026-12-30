<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Install;

use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The two small files CBX needs in the application's `config/` folder: `routes/cbx.yaml` and `packages/cbx.yaml`.
 *
 * Symfony Flex writes them from the bundle's recipe where the application knows an address of the recipe.
 * Where it does not, `cbx:host:install` writes them from the same recipe, which is in
 * the bundle's folder `recipe/`. Nothing that is there is ever changed.
 */
class ConfigFiles
{
    /** Below the application's config folder, and below `config/` of the recipe */
    public const FILES = ['routes/cbx.yaml', 'packages/cbx.yaml'];

    /** Other forms the application may have written the same file in */
    public const FORMS = ['yaml', 'yml', 'php', 'xml'];

    /**
     * @param string      $configDir  The application's config folder
     * @param string|null $recipesDir The folder with one recipe per version; null: the bundle's own
     */
    public function __construct(protected string $configDir, protected ?string $recipesDir = null, protected Filesystem $files = new Filesystem())
    {
    }

    /**
     * Writes each of the two files that the application does not have, in any form.
     *
     * @return list<string> What was written, as paths below the config folder; empty when both were there
     */
    public function writeMissing(): array
    {
        $written = [];

        foreach (static::FILES as $file) {
            if ($this->has($file)) {
                continue;
            }

            $this->files->copy($this->getRecipeDir() . '/config/' . $file, \rtrim($this->configDir, '/') . '/' . $file);
            $written[] = $file;
        }

        return $written;
    }

    /**
     * @param string $file One of FILES
     * @return bool Whether the application has the file, as YAML or in another form Symfony reads
     */
    public function has(string $file): bool
    {
        $base = \rtrim($this->configDir, '/') . '/' . \preg_replace('/\.[a-z]+$/', '', $file);

        foreach (static::FORMS as $form) {
            if (\is_file($base . '.' . $form)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return string The folder of the newest recipe: recipe/4.2
     */
    public function getRecipeDir(): string
    {
        $base = \rtrim($this->recipesDir ?? \dirname(__DIR__, 2) . '/recipe', '/');
        $versions = \array_filter(\is_dir($base) ? (\scandir($base) ?: []) : [], static fn (string $name): bool => \is_file($base . '/' . $name . '/manifest.json'));

        if ($versions === []) {
            throw new RuntimeException('The bundle has no recipe in ' . $base . '.');
        }

        \usort($versions, static fn (string $one, string $other): int => \version_compare($one, $other));

        return $base . '/' . $versions[\count($versions) - 1];
    }
}
