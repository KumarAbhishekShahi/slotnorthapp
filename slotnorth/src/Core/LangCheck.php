<?php

declare(strict_types=1);

namespace SlotNorth\Core;

/** The build check behind cli.php lang:check. Any problem fails the build. */
final class LangCheck
{
    /**
     * @param array<string, string> $english
     * @param array<string, string> $french
     * @return list<string> problems, each naming the key
     */
    public static function compare(array $english, array $french): array
    {
        $problems = [];
        foreach (array_diff_key($english, $french) as $key => $unused) {
            $problems[] = "French is missing: {$key}";
        }
        foreach (array_diff_key($french, $english) as $key => $unused) {
            $problems[] = "English is missing: {$key}";
        }
        foreach (array_intersect_key($english, $french) as $key => $text) {
            if (trim($text) === '' || trim($french[$key]) === '') {
                $problems[] = "Empty text: {$key}";
            }
            if (self::placeholders($text) !== self::placeholders($french[$key])) {
                $problems[] = "Placeholders differ: {$key}";
            }
        }

        return $problems;
    }

    /**
     * Finds keys used in the code that no language file defines.
     *
     * @param array<string, string> $english
     * @param list<string> $directories
     * @return list<string>
     */
    public static function unknownKeys(array $english, array $directories): array
    {
        $problems = [];
        foreach ($directories as $directory) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                preg_match_all('/->t\((?:\$request,)?\s*\'([^\']+)\'(\s*\.)?/', (string) file_get_contents($file->getPathname()), $found);
                foreach ($found[1] as $index => $key) {
                    // A key built from a fixed start, such as 'role.' . $role, needs at least one match.
                    $known = $found[2][$index] === ''
                        ? isset($english[$key])
                        : array_filter(array_keys($english), static fn (string $name) => str_starts_with($name, $key)) !== [];
                    if (!$known) {
                        $problems[] = "Used in {$file->getFilename()} but not defined: {$key}";
                    }
                }
            }
        }

        return array_values(array_unique($problems));
    }

    /** @return list<string> */
    private static function placeholders(string $text): array
    {
        preg_match_all('/\{([a-z_]+)\}/', $text, $found);
        $names = array_unique($found[1]);
        sort($names);

        return $names;
    }
}
