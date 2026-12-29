<?php

declare(strict_types=1);

namespace Efabrica\PHPStanLatte\Tests\Rule\LatteTemplatesRule\TemplateType\Source;

/**
 * @template T
 */
abstract class GenericParameters
{
    /** @var list<T> */
    public array $items = [];
}
