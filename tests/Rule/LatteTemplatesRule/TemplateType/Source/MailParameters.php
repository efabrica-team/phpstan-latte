<?php

declare(strict_types=1);

namespace Efabrica\PHPStanLatte\Tests\Rule\LatteTemplatesRule\TemplateType\Source;

final class MailParameters extends LayoutParameters
{
    /**
     * @param list<int> $numbers
     */
    public function __construct(string $locale, public readonly string $url, public readonly ?string $name, public readonly array $numbers)
    {
        parent::__construct($locale);
    }
}
