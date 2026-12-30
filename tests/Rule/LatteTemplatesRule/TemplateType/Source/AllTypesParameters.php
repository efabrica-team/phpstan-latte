<?php

declare(strict_types=1);

namespace Efabrica\PHPStanLatte\Tests\Rule\LatteTemplatesRule\TemplateType\Source;

use DateTimeImmutable;

/**
 * Intentionally not final, because PHPStan converts only objects of final classes to arrays with known keys
 *
 * @extends ParentParameters<int>
 */
class AllTypesParameters extends ParentParameters
{
    /** @phpstan-var array{id: int, name?: string} */
    public array $arrayShape = ['id' => 1];

    public string $stringOrIntInUnion = 'string';

    /**
     * @param list<int> $listOfInts
     */
    public function __construct(
        public readonly string $string,
        public readonly int $int,
        public readonly bool $bool,
        public readonly ?string $nullableString,
        public readonly int|string $intOrString,
        public readonly DateTimeImmutable $object,
        public readonly array $listOfInts
    ) {
    }
}
