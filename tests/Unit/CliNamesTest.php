<?php

declare(strict_types=1);

namespace IndianOpinion\TranslateSidecar\Tests\Unit;

use IndianOpinion\TranslateSidecar\Cli\Command;
use PHPUnit\Framework\TestCase;

/**
 * Checks the WP-CLI subcommand names against every place that tells an
 * operator what to type.
 *
 * WP-CLI registers each public, non-static method of a command class whose
 * name does not start with "__". The subcommand name is the method name as
 * written, unless the docblock carries an "@subcommand" tag; an "@alias" tag
 * adds one more name that resolves to the same method. The helpers below
 * apply that rule (WP_CLI\Dispatcher\CommandFactory and WP_CLI\DocParser)
 * to the class by reflection, so no WP-CLI install is needed.
 */
final class CliNamesTest extends TestCase
{
    private const ROOT = 'translate-sidecar';

    /**
     * @return array<string, string> subcommand name => method name
     */
    private static function registered(): array
    {
        $names = [];
        foreach ((new \ReflectionClass(Command::class))->getMethods() as $method) {
            if (!$method->isPublic() || $method->isStatic() || str_starts_with($method->getName(), '__')) {
                continue;
            }
            $name = self::tag($method, 'subcommand');
            $names[$name !== '' ? $name : $method->getName()] = $method->getName();
        }

        return $names;
    }

    /**
     * @return array<string, string> alias => subcommand name
     */
    private static function aliases(): array
    {
        $aliases = [];
        foreach (self::registered() as $name => $method) {
            $alias = self::tag(new \ReflectionMethod(Command::class, $method), 'alias');
            if ($alias !== '') {
                $aliases[$alias] = $name;
            }
        }

        return $aliases;
    }

    /** Same decoration stripping and tag pattern as WP_CLI\DocParser. */
    private static function tag(\ReflectionMethod $method, string $tag): string
    {
        $doc = str_replace("\r\n", "\n", (string) $method->getDocComment());
        $doc = (string) preg_replace('|^/\*\*[\r\n]+|', '', $doc);
        $doc = (string) preg_replace('|\n[\t ]*\*/$|', '', $doc);
        $doc = (string) preg_replace('|^[\t ]*\* ?|m', '', $doc);

        return preg_match('|^@' . $tag . '\s+([a-z-_0-9]+)|m', $doc, $m) === 1 ? $m[1] : '';
    }

    /**
     * Every "wp translate-sidecar <name>" in the given text.
     *
     * @return list<string>
     */
    private static function mentioned(string $text): array
    {
        preg_match_all('/\bwp ' . preg_quote(self::ROOT, '/') . ' ([a-z][a-z0-9_-]*)/', $text, $m);

        return array_values(array_unique($m[1]));
    }

    private static function path(string $relative): string
    {
        return dirname(__DIR__, 2) . '/' . $relative;
    }

    public function testReadmeListsEveryRegisteredCommandAndNothingElse(): void
    {
        $readme = (string) file_get_contents(self::path('README.md'));
        self::assertMatchesRegularExpression('/^## WP-CLI$/m', $readme);
        $section = (string) preg_replace('/^.*?^## WP-CLI$(.*?)^## .*$/ms', '$1', $readme);
        $documented = self::mentioned($section);
        sort($documented);
        $registered = array_keys(self::registered());
        sort($registered);
        self::assertSame($registered, $documented);
    }

    public function testEveryCommandNamedInDocsAndMessagesIsRegistered(): void
    {
        $files = ['README.md', 'readme.txt', 'docs/PRD.md', 'docs/ARCHITECTURE.md'];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::path('src'), \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
                $files[] = substr($file->getPathname(), strlen(self::path('')));
            }
        }
        $registered = self::registered();
        $seen = 0;
        foreach ($files as $relative) {
            if (!is_file(self::path($relative))) {
                continue;
            }
            foreach (self::mentioned((string) file_get_contents(self::path($relative))) as $name) {
                $seen++;
                self::assertArrayHasKey($name, $registered, sprintf('%s tells operators to run "wp %s %s", which WP-CLI does not register.', $relative, self::ROOT, $name));
            }
        }
        self::assertGreaterThan(0, $seen);
    }

    public function testHyphenatedNamesAreCanonical(): void
    {
        $registered = self::registered();
        self::assertSame('verify_schema', $registered['verify-schema'] ?? null);
        self::assertSame('purge_language', $registered['purge-language'] ?? null);
        self::assertArrayNotHasKey('verify_schema', $registered);
        self::assertArrayNotHasKey('purge_language', $registered);
    }

    public function testUnderscoreNamesFrom010StillResolve(): void
    {
        $aliases = self::aliases();
        self::assertSame('verify-schema', $aliases['verify_schema'] ?? null);
        self::assertSame('purge-language', $aliases['purge_language'] ?? null);
    }
}
