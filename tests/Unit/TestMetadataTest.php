<?php

declare(strict_types=1);

namespace IndianOpinion\TranslateSidecar\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * PHPUnit 12 reads test metadata from attributes only. A doc-comment tag
 * such as "@dataProvider" is ignored there, and the test then runs with no
 * arguments and fails with an ArgumentCountError. This keeps the suite on
 * attributes, which PHPUnit 10 and 11 read too.
 */
final class TestMetadataTest extends TestCase
{
    private const TAGS = 'after|afterClass|backupGlobals|backupStaticAttributes|before|beforeClass|covers|coversClass|coversDefaultClass|coversFunction|coversNothing|dataProvider|depends|doesNotPerformAssertions|group|large|medium|preserveGlobalState|requires|runInSeparateProcess|runTestsInSeparateProcesses|small|test|testdox|testWith|ticket|uses';

    public function testNoDocCommentMetadataInTests(): void
    {
        $found = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__), \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }
            foreach (token_get_all((string) file_get_contents($file->getPathname())) as $token) {
                if (is_array($token) && $token[0] === T_DOC_COMMENT && preg_match('/^\s*\*\s*@(' . self::TAGS . ')\b/m', $token[1], $m) === 1) {
                    $found[] = $file->getFilename() . ':' . $token[2] . ' @' . $m[1];
                }
            }
        }
        self::assertSame([], $found, 'Use the PHPUnit\Framework\Attributes attribute instead.');
    }
}
