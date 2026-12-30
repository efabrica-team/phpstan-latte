<?php

declare(strict_types=1);

namespace Efabrica\PHPStanLatte\Template;

use Efabrica\PHPStanLatte\LatteContext\LatteContextHelper;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\RuleErrorBuilder;
use function file_get_contents;
use function ltrim;
use function preg_match;
use function preg_replace_callback;
use function str_repeat;
use function substr;
use function substr_count;
use const PREG_OFFSET_CAPTURE;

/**
 * Creates template with variables declared by {templateType Some\ClassName}
 */
final class TemplateTypeTemplateFactory
{
    private ReflectionProvider $reflectionProvider;

    public function __construct(ReflectionProvider $reflectionProvider)
    {
        $this->reflectionProvider = $reflectionProvider;
    }

    /**
     * @param array<?IdentifierRuleError> $errors
     * @return Template|null null if template does not contain {templateType} or its class does not exist
     */
    public function create(string $templatePath, array &$errors): ?Template
    {
        // comments are blanked, not removed, to keep line numbers
        $content = preg_replace_callback('/{\*.*?\*}/s', static function (array $match): string {
            return str_repeat("\n", substr_count($match[0], "\n"));
        }, file_get_contents($templatePath) ?: '') ?? '';

        if (preg_match('/{templateType\s+(?<type>[^\s}]+)\s*}/', $content, $match, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }

        $templateType = ltrim($match['type'][0], '\\');
        if (!$this->reflectionProvider->hasClass($templateType)) {
            $errors[] = RuleErrorBuilder::message('Class ' . $templateType . ' used in {templateType} does not exist.')
                ->identifier('latte.templateTypeNotFound')
                ->file($templatePath)
                ->line(substr_count(substr($content, 0, $match[0][1]), "\n") + 1)
                ->build();
            return null;
        }

        $variables = LatteContextHelper::variablesFromTemplateType($templateType);
        return new Template($templatePath, null, null, new TemplateContext($variables));
    }
}
