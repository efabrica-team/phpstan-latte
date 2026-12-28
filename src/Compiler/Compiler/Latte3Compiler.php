<?php

declare(strict_types=1);

namespace Efabrica\PHPStanLatte\Compiler\Compiler;

use Latte\Compiler\TemplateGenerator;
use Latte\Engine;
use Latte\Essential\RawPhpExtension;
use Latte\Extension;
use Nette\Bridges\ApplicationLatte\UIExtension;
use Nette\Bridges\FormsLatte\FormsExtension;
use function array_keys;
use function array_map;
use function array_merge;
use function class_exists;
use function get_class;
use function implode;
use function is_array;
use function is_object;
use function md5;
use function preg_replace;
use function str_replace;

final class Latte3Compiler extends AbstractCompiler
{
    /**
     * @param array<string, string|array{string, string}> $filters
     * @param Extension[] $extensions
     */
    public function __construct(
        ?Engine $engine = null,
        bool $strictMode = false,
        array $filters = [],
        array $functions = [],
        array $extensions = []
    ) {
        parent::__construct($engine, $strictMode, $filters, $functions);
        $this->installExtensions($extensions);
    }

    public function getCacheKey(): string
    {
        $extensions = $this->engine->getExtensions();
        if (!is_array($extensions)) {
            $extensions = [];
        }
        return md5(
            implode('', array_keys($this->getFilters())) .
            implode('', array_keys($this->getFunctions())) .
            implode('', array_map(function ($extension) {
                return is_object($extension) ? get_class($extension) : null;
            }, $extensions))
        );
    }

    public function getFilters(): array
    {
        /** @var array<string, callable> $engineFilters */
        $engineFilters = $this->engine->getFilters();
        return array_merge($engineFilters, $this->filters);
    }

    public function getFunctions(): array
    {
        /** @var array<string, callable> $engineFunctions */
        $engineFunctions = $this->engine->getFunctions();
        return array_merge($engineFunctions, $this->functions);
    }

    protected function createDefaultEngine(): Engine
    {
        $engine = new Engine();
        if (class_exists(RawPhpExtension::class)) {
            $engine->addExtension(new RawPhpExtension());
        }
        if (class_exists(UIExtension::class)) {
            $engine->addExtension(new UIExtension(null));
        }
        if (class_exists(FormsExtension::class)) {
            $engine->addExtension(new FormsExtension());
        }
        return $engine;
    }

    public function compile(string $templateContent, ?string $actualClass, string $context = ''): string
    {
        $templateNode = $this->engine->parse($templateContent);
        $this->engine->applyPasses($templateNode);
        $className = $this->generateClassName();
        $templateGenerator = new TemplateGenerator();
        /** @var string $phpContent */
        $phpContent = $templateGenerator->generate($templateNode, $className, null, $this->strictMode);
        $classComment = str_replace('*/', '* /', $this->generateClassComment($className, $context));
        $phpContent = preg_replace(
            '/^final class ' . $className . '\b/m',
            "/**{$classComment} */\nfinal class {$className}",
            $phpContent,
            1
        ) ?: '';
        $phpContent = $this->fixLines($phpContent);
        $phpContent = $this->addTypes($phpContent, $className, $actualClass);
        return $phpContent;
    }

    /**
     * @param Extension[] $extensions
     */
    private function installExtensions(array $extensions): void
    {
        foreach ($extensions as $extension) {
            $this->engine->addExtension($extension);
        }
    }

    private function fixLines(string $phpContent): string
    {
        // fix lines after $component->render()
        $pattern = '/\$ʟ_tmp = \$this->global->uiControl->getComponent(.*?)\$ʟ_tmp->render\((.*?)\) (?<line>(.*?)\/\*(.*?)line (?<number>\d+)(.*?)\*\/);/s';
        $phpContent = preg_replace($pattern, '${3}' . "\n\t\t" . '$ʟ_tmp = $this->global->uiControl->getComponent${1}$ʟ_tmp->render(${2});', $phpContent) ?: '';

        // fix lines at the end of lines
        $pattern = '/(.*?) (?<line>\/\*(.*?)line (?<number>\d+)(.*?)\*\/)/';
        return preg_replace($pattern, '${2}${1}', $phpContent) ?: '';
    }
}
