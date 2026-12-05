<?php

declare(strict_types=1);

namespace IndianOpinion\TranslateSidecar\Tests\Unit;

use IndianOpinion\TranslateSidecar\Cli\Command;
use PHPUnit\Framework\TestCase;

/**
 * Checks each subcommand's "## OPTIONS" block the way WP-CLI reads it.
 *
 * WP-CLI builds a command's synopsis from the lines of its "## OPTIONS"
 * block that are directly followed by a ":" line (WP_CLI\DocParser), and parses each
 * token with WP_CLI\SynopsisParser. A flag is only valid as an optional
 * part, "[--yes]". A bare "--yes" parses as an unknown token, and WP-CLI
 * then refuses to run the command at all (issue #8, found on WP-CLI 3.0.1).
 * A required value, "--lang=<xx>", is valid.
 */
final class CliSynopsisTest extends TestCase
{
    /** The token shapes WP_CLI\SynopsisParser accepts, optional or not. */
    private const VALID = [
        '/^<[a-z][a-z0-9_-]*>(?:\.\.\.)?$/',
        '/^\[<[a-z][a-z0-9_-]*>(?:\.\.\.)?\]$/',
        '/^--[a-z][a-z0-9-]*=<[a-z][a-z0-9_-]*>$/',
        '/^\[--[a-z][a-z0-9-]*(?:\[?=<[a-z][a-z0-9_-]*>\]?)?\]$/',
    ];

    /**
     * Synopsis tokens per public subcommand method.
     *
     * @return array<string, list<string>>
     */
    private static function synopses(): array
    {
        $out = [];
        foreach ((new \ReflectionClass(Command::class))->getMethods() as $method) {
            if (!$method->isPublic() || $method->isStatic() || str_starts_with($method->getName(), '__')) {
                continue;
            }
            $doc = str_replace("\r\n", "\n", (string) $method->getDocComment());
            $doc = (string) preg_replace('|^[\t ]*/?\*+/? ?|m', '', $doc);
            $tokens = [];
            if (preg_match('/^## OPTIONS\n(.*?)(?=^##|^@|\z)/ms', $doc, $m) === 1) {
                // WP_CLI\DocParser::get_synopsis(): each line directly
                // followed by a line that starts with ":". Continuation lines
                // of a description are not part of the synopsis.
                preg_match_all('/(.+?)[\r\n]+:/', $m[1], $parts);
                foreach ($parts[1] as $line) {
                    array_push($tokens, ...preg_split('/\s+/', trim($line)));
                }
            }
            $out[$method->getName()] = $tokens;
        }

        return $out;
    }

    public function testEveryOptionsLineIsASynopsisPartWpCliAccepts(): void
    {
        $checked = 0;
        foreach (self::synopses() as $method => $tokens) {
            foreach ($tokens as $token) {
                $checked++;
                self::assertDoesNotMatchRegularExpression('/^--[a-z][a-z0-9-]*$/', $token, sprintf('%s: a bare flag "%s" makes WP-CLI refuse the command; write "[%s]".', $method, $token, $token));
                $ok = false;
                foreach (self::VALID as $shape) {
                    $ok = $ok || preg_match($shape, $token) === 1;
                }
                self::assertTrue($ok, sprintf('%s: "%s" is not a synopsis part WP-CLI accepts.', $method, $token));
            }
        }
        self::assertGreaterThan(10, $checked);
    }

    /**
     * Each "--name" in a README example is in that command's synopsis, so
     * WP-CLI does not reject a documented invocation as an unknown parameter.
     */
    public function testReadmeExamplesUseOnlyDocumentedFlags(): void
    {
        $synopses = self::synopses();
        $names = [];
        foreach ((new \ReflectionClass(Command::class))->getMethods() as $method) {
            $doc = (string) $method->getDocComment();
            $name = preg_match('/@subcommand\s+([a-z0-9_-]+)/', $doc, $m) === 1 ? $m[1] : $method->getName();
            $names[$name] = $method->getName();
        }
        $readme = (string) file_get_contents(dirname(__DIR__, 2) . '/README.md');
        preg_match_all('/^wp translate-sidecar ([a-z][a-z0-9_-]*)(.*)$/m', $readme, $lines, PREG_SET_ORDER);
        self::assertNotSame([], $lines);
        foreach ($lines as [$line, $command, $rest]) {
            self::assertArrayHasKey($command, $names, $line);
            preg_match_all('/--([a-z][a-z0-9-]*)/', $rest, $flags);
            $synopsis = implode(' ', $synopses[$names[$command]]);
            foreach ($flags[1] as $flag) {
                self::assertMatchesRegularExpression('/(?<![a-z-])--' . preg_quote($flag, '/') . '(?![a-z-])/', $synopsis, sprintf('README "%s" uses --%s, which the synopsis of %s does not declare.', $line, $flag, $command));
            }
        }
    }
}
