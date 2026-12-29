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
        $this->analyse([__DIR__ . '/Fixtures/MailSender.php'], [
            ['Dumped type: string', 5, 'mail.latte'],
            ['Dumped type: string|null', 6, 'mail.latte'],
            ['Dumped type: int', 7, 'mail.latte'],
            ['Undefined variable: $static', 8, 'mail.latte'],
            ['Undefined variable: $protected', 8, 'mail.latte'],
            ['Undefined variable: $undefined', 9, 'mail.latte'],
            ['Undefined variable: $url', 2, '@layout.latte'],
            ['Class Some\UnknownClass used in {templateType} does not exist.', 3, 'unknown.latte'],
        ]);
    }
}
