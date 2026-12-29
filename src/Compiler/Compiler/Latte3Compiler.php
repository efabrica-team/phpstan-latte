<?php

declare(strict_types=1);

namespace Efabrica\PHPStanLatte\Compiler\Compiler;

use Closure;
use Efabrica\PHPStanLatte\Compiler\LatteVersion;
use Latte\Engine;
use Latte\Essential\RawPhpExtension;
use Latte\Extension;
use Latte\Feature;
use Nette\Bridges\ApplicationLatte\UIExtension;
use Nette\Bridges\FormsLatte\FormsExtension;
use ReflectionFunction;
use function array_keys;
use function array_map;
use function array_merge;
use function class_exists;
use function implode;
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
        return md5(
            implode('', array_keys($this->getFilters())) .
            implode('', array_keys($this->getFunctions())) .
            implode('', array_map('get_class', $this->engine->getExtensions()))
        );
    }

    public function getFilters(): array
    {
        /** @var array<string, callable> $engineFilters */
        $engineFilters = $this->engine->getFilters();
        return array_merge(array_map([$this, 'extractCallableFromClosure'], $engineFilters), $this->filters);
    }

    public function getFunctions(): array
    {
        /** @var array<string, callable> $engineFunctions */
        $engineFunctions = $this->engine->getFunctions();
        return array_merge(array_map([$this, 'extractCallableFromClosure'], $engineFunctions), $this->functions);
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
        $this->engine->setStrictTypes($this->strictMode);
        if (LatteVersion::isAtLeast(3, 1)) {
            $this->engine->setFeature(Feature::MigrationWarnings, false);
            $this->engine->setFeature(Feature::ScopedLoopVariables, false);
        }
        $phpContent = $this->engine->generate($templateNode, $className);
        $phpContent = str_replace($this->engine->getTemplateClass($className), $className, $phpContent);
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
     * Extracts function or public method from closures like `strlen(...)` or `$object->method(...)`, because closure itself has no PHPDoc types and no name for error messages
     *
     * @return callable|string|array{string, string}
     */
    private function extractCallableFromClosure(callable $callable): callable|string|array
    {
        if (!$callable instanceof Closure) {
            return $callable;
        }
        $reflection = new ReflectionFunction($callable);
        if ($reflection->isAnonymous()) {
            return $callable;
        }
        $name = $reflection->getName();
        $class = $reflection->getClosureScopeClass();
        if ($class === null) {
            return $name;
        }
        if ($class->isAnonymous() || !$class->hasMethod($name) || !$class->getMethod($name)->isPublic()) {
            return $callable;
        }
        return [$class->getName(), $name];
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
        $pattern = '/\$ʟ_tmp = \$this->global->uiControl->getComponent(.*?)\$ʟ_tmp->render\((.*?)\) (?<line>(.*?)\/\*(.*?)(line|pos) (?<number>\d+)(.*?)\*\/);/s';
        $phpContent = preg_replace($pattern, '${3}' . "\n\t\t" . '$ʟ_tmp = $this->global->uiControl->getComponent${1}$ʟ_tmp->render(${2});', $phpContent) ?: '';

        // fix lines at the end of lines
        $pattern = '/(.*?) (?<line>\/\*(.*?)(line|pos) (?<number>\d+)(.*?)\*\/)/';
        return preg_replace($pattern, '${2}${1}', $phpContent) ?: '';
    }
}
