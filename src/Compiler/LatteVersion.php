<?php

declare(strict_types=1);

namespace Efabrica\PHPStanLatte\Compiler;

use Latte\Engine;

final class LatteVersion
{
    public static function isLatte3(): bool
    {
        return Engine::VERSION_ID >= 30000 && Engine::VERSION_ID < 40000;
    }

    public static function isAtLeast(int $major, int $minor): bool
    {
        return Engine::VERSION_ID >= $major * 10000 + $minor * 100;
    }
}
