<?php

declare(strict_types=1);

namespace Efabrica\PHPStanLatte\Tests\Compiler\Compiler;

use Efabrica\PHPStanLatte\Compiler\Compiler\Latte3Compiler;
use Latte\Compiler\TemplateGenerator;
use PHPStan\Testing\PHPStanTestCase;
use function class_exists;
use function preg_match;

final class Latte3CompilerTest extends PHPStanTestCase
{
    public function testClassCommentWithoutSnippets(): void
    {
        if (!class_exists(TemplateGenerator::class)) {
            $this->markTestSkipped('Latte 3 is not installed.');
        }

        $phpContent = (new Latte3Compiler())->compile('Hello {$name}', null, 'context */ comment');

        $this->assertSame(1, preg_match('/^final class (\w+) /m', $phpContent, $matches));
        $this->assertStringContainsString(" * @property {$matches[1]}_global \$global\n", $phpContent);
        $this->assertStringContainsString(" * context * / comment\n", $phpContent);
    }
}
