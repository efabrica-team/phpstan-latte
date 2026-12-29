<?php

declare(strict_types=1);

namespace Efabrica\PHPStanLatte\LatteTemplateResolver;

use Efabrica\PHPStanLatte\Analyser\AnalysedTemplatesRegistry;
use Efabrica\PHPStanLatte\Collector\CollectedData\CollectedResolvedNode;
use Efabrica\PHPStanLatte\LatteContext\LatteContext;
use Efabrica\PHPStanLatte\LatteContext\LatteContextHelper;
use Efabrica\PHPStanLatte\Template\Template;
use Efabrica\PHPStanLatte\Template\TemplateContext;
use PHPStan\Reflection\ReflectionProvider;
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
 * Resolves all templates in analysed paths which declare their variables with {templateType Some\ClassName}.
 * It does not depend on the place where the template is rendered.
 */
final class TemplateTypeTemplateResolver implements CustomLatteTemplateResolverInterface
{
    private const PARAM_TEMPLATE = 'template';

    private const PARAM_TEMPLATE_TYPE = 'templateType';

    private const PARAM_LINE = 'line';

    private AnalysedTemplatesRegistry $analysedTemplatesRegistry;

    private ReflectionProvider $reflectionProvider;

    private bool $featureAnalyseTemplatesWithTemplateType;

    public function __construct(
        AnalysedTemplatesRegistry $analysedTemplatesRegistry,
        ReflectionProvider $reflectionProvider,
        bool $featureAnalyseTemplatesWithTemplateType
    ) {
        $this->analysedTemplatesRegistry = $analysedTemplatesRegistry;
        $this->reflectionProvider = $reflectionProvider;
        $this->featureAnalyseTemplatesWithTemplateType = $featureAnalyseTemplatesWithTemplateType;
    }

    public function collect(): array
    {
        if (!$this->featureAnalyseTemplatesWithTemplateType) {
            return [];
        }

        $resolvedNodes = [];
        foreach ($this->analysedTemplatesRegistry->getExistingTemplates() as $templatePath) {
            // comments are blanked, not removed, to keep line numbers
            $content = preg_replace_callback('/{\*.*?\*}/s', static function (array $match): string {
                return str_repeat("\n", substr_count($match[0], "\n"));
            }, file_get_contents($templatePath) ?: '') ?? '';

            if (preg_match('/{templateType\s+(?<type>[^\s}]+)\s*}/', $content, $match, PREG_OFFSET_CAPTURE) !== 1) {
                continue;
            }

            $resolvedNodes[] = new CollectedResolvedNode(self::class, __FILE__, [
                self::PARAM_TEMPLATE => $templatePath,
                self::PARAM_TEMPLATE_TYPE => ltrim($match['type'][0], '\\'),
                self::PARAM_LINE => (string)(substr_count(substr($content, 0, $match[0][1]), "\n") + 1),
            ]);
        }
        return $resolvedNodes;
    }

    public function resolve(CollectedResolvedNode $resolvedNode, LatteContext $latteContext): LatteTemplateResolverResult
    {
        $result = new LatteTemplateResolverResult();
        $templatePath = $resolvedNode->getParam(self::PARAM_TEMPLATE);
        $templateType = $resolvedNode->getParam(self::PARAM_TEMPLATE_TYPE);

        if (!$this->reflectionProvider->hasClass($templateType)) {
            $result->addErrorFromBuilder(RuleErrorBuilder::message('Class ' . $templateType . ' used in {templateType} does not exist.')
                ->identifier('latte.templateTypeNotFound')
                ->file($templatePath)
                ->line((int)$resolvedNode->getParam(self::PARAM_LINE)));
            return $result;
        }

        $variables = LatteContextHelper::variablesFromTemplateType($this->reflectionProvider->getClass($templateType));
        $result->addTemplate(new Template($templatePath, null, null, new TemplateContext($variables)));
        return $result;
    }
}
