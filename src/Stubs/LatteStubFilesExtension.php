<?php

declare(strict_types=1);

namespace Efabrica\PHPStanLatte\Stubs;

use Efabrica\PHPStanLatte\Compiler\LatteVersion;
use PHPStan\PhpDoc\StubFilesExtension;

/**
 * Adds stubs that depend on version of Latte
 */
final class LatteStubFilesExtension implements StubFilesExtension
{
    public function getFiles(): array
    {
        return [
            // filter slice accepts iterators since Latte 3.1
            __DIR__ . '/../../stubs/Latte/Essential/' . (LatteVersion::isAtLeast(3, 1) ? 'Filters31.stub' : 'Filters.stub'),
        ];
    }
}
