<?php

declare(strict_types=1);

namespace Efabrica\PHPStanLatte\Tests\Compiler\Compiler;

use Efabrica\PHPStanLatte\Compiler\Compiler\Latte3Compiler;
use Efabrica\PHPStanLatte\Compiler\LatteVersion;
use Latte\Engine;
use Latte\Feature;
use PHPStan\Testing\PHPStanTestCase;
use function preg_match;
use function strrev;

final class Latte3CompilerTest extends PHPStanTestCase
{
    public function testClassCommentWithoutSnippets(): void
    {
        $phpContent = (new Latte3Compiler())->compile('Hello {$name}', null, 'context */ comment');

        $this->assertSame(1, preg_match('/^final class (\w+) /m', $phpContent, $matches));
        $this->assertStringContainsString(" * @property {$matches[1]}_global \$global\n", $phpContent);
        $this->assertStringContainsString(" * context * / comment\n", $phpContent);
    }

    public function testCallablesExtractedFromClosures(): void
    {
        $anonymous = static function (string $value): string {
            return $value;
        };
        $private = $this->privateFilter(...);

        $engine = new Engine();
        $engine->addFilter('publicMethod', $this->publicFilter(...));
        $engine->addFilter('function', strrev(...));
        $engine->addFilter('privateMethod', $private);
        $engine->addFilter('anonymous', $anonymous);
        $engine->addFunction('publicMethod', $this->publicFilter(...));
        $compiler = new Latte3Compiler($engine);

        $filters = $compiler->getFilters();
        $this->assertSame([self::class, 'publicFilter'], $filters['publicMethod']);
        $this->assertSame('strrev', $filters['function']);
        $this->assertSame($private, $filters['privateMethod']);
        $this->assertSame($anonymous, $filters['anonymous']);
        $this->assertSame([self::class, 'publicFilter'], $compiler->getFunctions()['publicMethod']);
    }

    public function testFeaturesAddingCodeAreTurnedOff(): void
    {
        if (!LatteVersion::isAtLeast(3, 1)) {
            $this->markTestSkipped('Latte 3.1 is required');
        }
        $engine = new Engine();
        $engine->setFeature(Feature::MigrationWarnings);
        $engine->setFeature(Feature::ScopedLoopVariables);
        $phpContent = (new Latte3Compiler($engine))->compile('{foreach $items as $item}<p class={$item}></p>{/foreach}', null);

        $this->assertStringNotContainsString('unset($item)', $phpContent);
        $this->assertStringContainsString('formatListAttribute(\' class\', $item)', $phpContent);
    }

    public function publicFilter(string $value): string
    {
        return $value;
    }

    private function privateFilter(string $value): string
    {
        return $value;
    }
}
