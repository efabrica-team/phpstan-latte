<?php

declare(strict_types=1);

namespace Efabrica\PHPStanLatte\Resolver\LayoutResolver;

use Efabrica\PHPStanLatte\Analyser\AnalysedTemplatesRegistry;
use function dirname;
use function file_get_contents;
use function in_array;
use function is_file;
use function preg_match;
use function preg_replace;
use function realpath;
use function str_contains;
use function trim;
use const DIRECTORY_SEPARATOR;

final class LayoutPathResolver
{
    private AnalysedTemplatesRegistry $analysedTemplatesRegistry;

    private bool $featureAnalyseLayoutFiles;

    public function __construct(AnalysedTemplatesRegistry $analysedTemplatesRegistry, bool $featureAnalyseLayoutFiles)
    {
        $this->analysedTemplatesRegistry = $analysedTemplatesRegistry;
        $this->featureAnalyseLayoutFiles = $featureAnalyseLayoutFiles;
    }

    public function resolve(?string $templatePath): ?string
    {
        if (!$this->featureAnalyseLayoutFiles) {
            return null;
        }

        return $this->find($templatePath);
    }

    /**
     * Finds layout independently of feature flag analyseLayoutFiles
     */
    public function find(?string $templatePath, bool $findAutomaticLayout = true): ?string
    {
        if ($templatePath === null || !is_file($templatePath) || $this->analysedTemplatesRegistry->isExcludedFromAnalysing($templatePath)) {
            return null;
        }

        $templateContent = file_get_contents($templatePath) ?: '';
        $templateContent = preg_replace('/{\*.*?\*}/s', '', $templateContent) ?: '';
        preg_match('/{(layout|extends)\s+(?<layout_name>.*?)}/s', $templateContent, $match);

        if (isset($match['layout_name'])) {
            $layoutName = trim($match['layout_name'], " \t\r\n\"'");
            // keywords and dynamic expressions
            if (in_array($layoutName, ['none', 'auto'], true) || str_contains($layoutName, '$')) {
                return null;
            }
            return dirname($templatePath) . DIRECTORY_SEPARATOR . $layoutName;
        }

        if (!$findAutomaticLayout) {
            return null;
        }

        $layoutFilePath = realpath(dirname($templatePath) . DIRECTORY_SEPARATOR . '@layout.latte') ?: null;
        if ($layoutFilePath !== null) {
            return $layoutFilePath;
        }

        $layoutFilePath = realpath(dirname($templatePath) . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '@layout.latte') ?: null;
        return $layoutFilePath;
    }
}
