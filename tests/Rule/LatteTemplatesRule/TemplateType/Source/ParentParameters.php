<?php

declare(strict_types=1);

namespace Efabrica\PHPStanLatte\Tests\Rule\LatteTemplatesRule\TemplateType\Source;

/**
 * @template T
 */
abstract class ParentParameters
{
    public static string $staticProperty = 'static';

    public string $inheritedString = 'inherited';

    /** @var list<T> */
    public array $inheritedGenericList = [];

    protected string $protectedProperty = 'protected';
}
