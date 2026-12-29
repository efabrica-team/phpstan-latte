<?php

declare(strict_types=1);

namespace Efabrica\PHPStanLatte\Tests\Rule\LatteTemplatesRule\TemplateType;

use Efabrica\PHPStanLatte\Tests\Rule\LatteTemplatesRule\LatteTemplatesRuleTest;

final class LatteTemplatesRuleForTemplateTypeTest extends LatteTemplatesRuleTest
{
    protected static function additionalConfigFiles(): array
    {
        return [
            __DIR__ . '/../../../../rules.neon',
            __DIR__ . '/../../../config.neon',
            __DIR__ . '/config.neon',
        ];
    }

    public function testTemplateType(): void
    {
        $this->analyse([__DIR__ . '/Fixtures/TemplateTypeControl.php', __DIR__ . '/Fixtures/Presenter/TemplateTypePresenter.php'], [
            ['Dumped type: 1', 2, 'control.latte'],
            ['Dumped type: \'value\'', 2, 'includedInControl.latte'],
            ['Undefined variable: $undefined', 2, 'aDynamic.latte'],
            ['Undefined variable: $undefined', 1, 'intersectionParameters.latte'],
            ['Unexpected end, expecting {/if} (on line 3 at column 1)', 3, 'broken.latte'],
            ['Dumped type: 1', 2, 'default.latte'],
            ['Dumped type: list<int>', 2, 'generic.latte'],
            ['Dumped type: \'mail\'', 2, 'includedInMail.latte'],
            ['Variable $locale might not be defined.', 1, 'unionParameters.latte'],
            ['Variable $items might not be defined.', 2, 'unionParameters.latte'],
            ['Dumped type: int', 2, 'unionParameters.latte'],
            ['Dumped type: string', 1, 'objectParameters.latte'],
            ['Undefined variable: $protected', 2, 'objectParameters.latte'],
            ['Dumped type: string', 5, 'mail.latte'],
            ['Dumped type: string|null', 6, 'mail.latte'],
            ['Dumped type: int', 7, 'mail.latte'],
            ['Undefined variable: $static', 8, 'mail.latte'],
            ['Undefined variable: $protected', 8, 'mail.latte'],
            ['Undefined variable: $undefined', 9, 'mail.latte'],
            ['Dumped type: array{id: int, name?: string}', 10, 'mail.latte'],
            ['Undefined variable: $url', 2, '@mailLayout.latte'],
            ['Class Some\UnknownClass used in {templateType} does not exist.', 3, 'unknown.latte'],
        ]);
    }
}
