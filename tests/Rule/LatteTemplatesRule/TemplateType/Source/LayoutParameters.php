<?php

declare(strict_types=1);

namespace Efabrica\PHPStanLatte\Tests\Rule\LatteTemplatesRule\TemplateType\Source;

class LayoutParameters
{
    public static string $static = 'static';

    protected string $protected = 'protected';

    /** @phpstan-var array{id: int, name?: string} */
    public array $user = ['id' => 1];

    public function __construct(public readonly string $locale)
    {
    }
}
