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
            // public properties of the class are used as variables
            ['Dumped type: string', 3, 'allTypes.latte'],
            ['Dumped type: int', 4, 'allTypes.latte'],
            ['Dumped type: bool', 5, 'allTypes.latte'],
            ['Dumped type: string|null', 6, 'allTypes.latte'],
            ['Dumped type: int|string', 7, 'allTypes.latte'],
            ['Dumped type: DateTimeImmutable', 8, 'allTypes.latte'],
            ['Dumped type: list<int>', 9, 'allTypes.latte'],
            ['Dumped type: array{id: int, name?: string}', 10, 'allTypes.latte'],
            ['Dumped type: string', 11, 'allTypes.latte'],
            ['Dumped type: list<int>', 12, 'allTypes.latte'],
            ['Undefined variable: $staticProperty', 13, 'allTypes.latte'],
            ['Undefined variable: $protectedProperty', 14, 'allTypes.latte'],
            ['Undefined variable: $undefinedVariable', 15, 'allTypes.latte'],
            ['Class Some\NonExistingClass used in {templateType} does not exist.', 3, 'nonExistingClass.latte'],

            // templates found by resolvers, their layouts and included templates are not analysed again separately
            ['Dumped type: \'value\'', 3, 'includedInAllTypes.latte'],
            ['Dumped type: 1', 3, 'renderedByControl.latte'],
            ['Dumped type: 1', 2, 'default.latte'],

            // middle.latte is analysed only as a part of parent.latte, but the template which it includes by default is not lost
            ['Dumped type: \'includedByParent.latte\'', 2, 'includedByParent.latte'],
            ['Dumped type: \'includedByDefault.latte\'', 3, 'includedByDefault.latte'],

            // object passed as template parameters
            ['Dumped type: int|string', 2, 'objectParameters.latte'],
            ['Variable $onlyInIntParameters might not be defined.', 3, 'objectParameters.latte'],
            ['Undefined variable: $protectedProperty', 4, 'objectParameters.latte'],
        ]);
    }
}
