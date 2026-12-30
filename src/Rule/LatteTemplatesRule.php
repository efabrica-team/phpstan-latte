<?php

declare(strict_types=1);

namespace Efabrica\PHPStanLatte\Rule;

use Efabrica\PHPStanLatte\Analyser\AnalysedTemplatesRegistry;
use Efabrica\PHPStanLatte\Analyser\FileAnalyserFactory;
use Efabrica\PHPStanLatte\Analyser\LatteContextAnalyser;
use Efabrica\PHPStanLatte\Collector\Finder\ResolvedNodeFinder;
use Efabrica\PHPStanLatte\Compiler\Helper\TemplateContextHelper;
use Efabrica\PHPStanLatte\Compiler\LatteToPhpCompiler;
use Efabrica\PHPStanLatte\Error\ErrorBuilder;
use Efabrica\PHPStanLatte\Exception\ParseException;
use Efabrica\PHPStanLatte\LatteContext\CollectedData\CollectedTemplateRender;
use Efabrica\PHPStanLatte\LatteContext\Collector\TemplateRenderCollector;
use Efabrica\PHPStanLatte\LatteContext\LatteContextFactory;
use Efabrica\PHPStanLatte\LatteTemplateResolver\LatteTemplateResolverInterface;
use Efabrica\PHPStanLatte\Resolver\LayoutResolver\LayoutPathResolver;
use Efabrica\PHPStanLatte\Temp\TempDirResolver;
use Efabrica\PHPStanLatte\Template\Template;
use Efabrica\PHPStanLatte\Template\TemplateTypeTemplateFactory;
use Latte\CompileException;
use Nette\Utils\FileSystem;
use PhpParser\Node;
use PHPStan\Analyser\Error;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Registry as CollectorsRegistry;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Registry as RuleRegistry;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\ShouldNotHappenException;
use PHPStan\Type\ObjectType;
use Throwable;
use function array_filter;
use function array_key_exists;
use function array_keys;
use function array_merge;
use function array_pop;
use function array_values;
use function count;
use function dirname;
use function get_class;
use function is_dir;
use function is_file;
use function is_string;
use function json_decode;
use function pathinfo;
use function realpath;
use function shell_exec;
use function str_replace;
use function strlen;
use function strpos;
use function substr;
use const DIRECTORY_SEPARATOR;
use const PATHINFO_BASENAME;

/**
 * @implements Rule<CollectedDataNode>
 */
final class LatteTemplatesRule implements Rule
{
    /** @var LatteTemplateResolverInterface[] */
    private array $latteTemplateResolvers;

    private LatteToPhpCompiler $latteToPhpCompiler;

    private FileAnalyserFactory $fileAnalyserFactory;

    private AnalysedTemplatesRegistry $analysedTemplatesRegistry;

    private RuleRegistry $rulesRegistry;

    private ErrorBuilder $errorBuilder;

    private LatteContextAnalyser $latteContextAnalyser;

    private LatteContextAnalyser $latteIncludeAnalyser;

    private LatteContextFactory $latteContextFactory;

    private TemplateContextHelper $templateContextHelper;

    private TempDirResolver $tempDirResolver;

    private TemplateTypeTemplateFactory $templateTypeTemplateFactory;

    private LayoutPathResolver $layoutPathResolver;

    private ?string $phpstanCommand;

    private bool $featureAnalyseTemplatesWithTemplateType;

    /**
     * @param LatteTemplateResolverInterface[] $latteTemplateResolvers
     * @param TemplateRenderCollector[] $templateRenderCollectors
     */
    public function __construct(
        array $latteTemplateResolvers,
        LatteToPhpCompiler $latteToPhpCompiler,
        FileAnalyserFactory $fileAnalyserFactory,
        AnalysedTemplatesRegistry $analysedTemplatesRegistry,
        RuleRegistry $rulesRegistry,
        ErrorBuilder $errorBuilder,
        LatteContextAnalyser $latteContextAnalyser,
        LatteContextFactory $latteContextFactory,
        array $templateRenderCollectors,
        TemplateContextHelper $templateContextHelper,
        TempDirResolver $tempDirResolver,
        TemplateTypeTemplateFactory $templateTypeTemplateFactory,
        LayoutPathResolver $layoutPathResolver,
        ?string $phpstanCommand,
        bool $featureAnalyseTemplatesWithTemplateType
    ) {
        $this->latteTemplateResolvers = $latteTemplateResolvers;
        $this->latteToPhpCompiler = $latteToPhpCompiler;
        $this->fileAnalyserFactory = $fileAnalyserFactory;
        $this->analysedTemplatesRegistry = $analysedTemplatesRegistry;
        $this->rulesRegistry = $rulesRegistry;
        $this->errorBuilder = $errorBuilder;
        $this->latteContextAnalyser = $latteContextAnalyser;
        $this->latteIncludeAnalyser = $latteContextAnalyser->withCollectors($templateRenderCollectors);
        $this->latteContextFactory = $latteContextFactory;
        $this->templateContextHelper = $templateContextHelper;
        $this->tempDirResolver = $tempDirResolver;
        $this->templateTypeTemplateFactory = $templateTypeTemplateFactory;
        $this->layoutPathResolver = $layoutPathResolver;
        $this->phpstanCommand = $phpstanCommand;
        $this->featureAnalyseTemplatesWithTemplateType = $featureAnalyseTemplatesWithTemplateType;
    }

    public function getNodeType(): string
    {
        return CollectedDataNode::class;
    }

    /**
     * @param CollectedDataNode $collectedDataNode
     */
    public function processNode(Node $collectedDataNode, Scope $scope): array
    {
        $resolvedNodeFinder = new ResolvedNodeFinder($collectedDataNode, $this->latteTemplateResolvers);

        $analysedFiles = $resolvedNodeFinder->getAnalysedFiles();
        $latteContextData = $this->latteContextAnalyser->analyseFiles($analysedFiles);
        $latteContext = $this->latteContextFactory->create($latteContextData);

        $errors = array_merge($latteContextData->getErrors(), $latteContextData->getCollectedErrors());
        $templates = [];
        foreach ($this->latteTemplateResolvers as $latteTemplateResolver) {
            foreach ($resolvedNodeFinder->find(get_class($latteTemplateResolver)) as $collectedResolvedNode) {
                $result = $latteTemplateResolver->resolve($collectedResolvedNode, $latteContext);
                $errors = array_merge($errors, $result->getErrors());
                $templates = array_merge($templates, $result->getTemplates());
            }
        }

        $visitedPaths = [];
        $compiledTemplates = $this->compileTemplates($templates, $errors, $visitedPaths);
        if ($this->featureAnalyseTemplatesWithTemplateType) {
            $compiledTemplates = array_merge($compiledTemplates, $this->compileTemplatesWithTemplateType($visitedPaths + $this->findLayoutPaths($templates), $errors));
        }
        $errors = array_merge(array_filter($errors), $this->analyseTemplates($compiledTemplates));

        if (count($errors) > 1000) {
            $errors[] = RuleErrorBuilder::message('Too many errors in latte.')
                ->identifier('latte.tooManyErrors')
                ->build();
        }

        foreach ($this->analysedTemplatesRegistry->getReportedUnanalysedTemplates() as $templatePath) {
            $errors[] = RuleErrorBuilder::message('Latte template ' . pathinfo($templatePath, PATHINFO_BASENAME) . ' was not analysed.')
                ->identifier('latte.unanalysedTemplate')
                ->file($templatePath)
                ->tip('Please make sure your template path is correct. If you use some non-standard way of resolving your templates, read our extension guide https://github.com/efabrica-team/phpstan-latte/blob/main/docs/extension.md#template-resolvers')
                ->build();
        }

        return $this->errorBuilder->buildRuleErrors($errors);
    }

    /**
     * Compiles templates with {templateType} which were neither found by resolvers nor included in other templates
     *
     * @param array<string, true> $visitedPaths
     * @param array<?IdentifierRuleError> $errors
     * @return array<string, Template> path of compiled template => Template
     * @throws ShouldNotHappenException
     */
    private function compileTemplatesWithTemplateType(array $visitedPaths, array &$errors): array
    {
        $results = [];
        foreach ($this->analysedTemplatesRegistry->getUnanalysedTemplates() as $templatePath) {
            $templateKey = realpath($templatePath) ?: $templatePath;
            if (isset($visitedPaths[$templateKey])) {
                continue;
            }
            $template = $this->templateTypeTemplateFactory->create($templatePath, $errors);
            if ($template === null) {
                continue;
            }
            $templateErrors = [];
            $templateVisitedPaths = [];
            $compiledTemplates = $this->compileTemplates([$template], $templateErrors, $templateVisitedPaths);
            $results[$templateKey] = ['compiledTemplates' => $compiledTemplates, 'errors' => $templateErrors, 'visitedPaths' => $templateVisitedPaths];
        }

        // templates included in other templates are analysed only there, because they can use variables of the parent template
        $rootResults = $results;
        foreach (array_keys($results) as $templateKey) {
            foreach ($rootResults as $parentKey => $parentResult) {
                if ($parentKey !== $templateKey && isset($parentResult['visitedPaths'][$templateKey])) {
                    unset($rootResults[$templateKey]);
                    break;
                }
            }
        }

        // template can be included only with variables of a template which was removed above
        $rootVisitedPaths = [];
        foreach ($rootResults as $rootResult) {
            $rootVisitedPaths += $rootResult['visitedPaths'];
        }
        foreach ($results as $templateKey => $result) {
            if (!isset($rootVisitedPaths[$templateKey])) {
                $rootResults[$templateKey] = $result;
                $rootVisitedPaths += $result['visitedPaths'];
            }
        }

        $compiledTemplates = [];
        foreach ($rootResults as $result) {
            $compiledTemplates = array_merge($compiledTemplates, $result['compiledTemplates']);
            $errors = array_merge($errors, $result['errors']);
        }
        return $compiledTemplates;
    }

    /**
     * Layouts need context of the presenter or control, so they can not be analysed separately even if analyseLayoutFiles is turned off
     *
     * @param Template[] $templates
     * @return array<string, true>
     */
    private function findLayoutPaths(array $templates): array
    {
        $layoutPaths = [];
        $queue = [];
        foreach ($templates as $template) {
            $layoutPath = $this->layoutPathResolver->find($template->getPath(), false);
            if ($layoutPath !== null) {
                $queue[] = $layoutPath;
            } elseif ($template->getActualClass() !== null && (new ObjectType('Nette\Application\UI\Presenter'))->isSuperTypeOf(new ObjectType($template->getActualClass()))->yes()) {
                // presenter looks for layout also in directories of parent modules
                $dir = $template->getPath();
                do {
                    $previousDir = $dir;
                    $dir = dirname($dir);
                    $queue[] = $dir . DIRECTORY_SEPARATOR . '@layout.latte';
                    $queue[] = $dir . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR . '@layout.latte';
                } while ($dir !== $previousDir);
            }
        }

        while ($queue !== []) {
            $layoutPath = realpath(array_pop($queue));
            if ($layoutPath === false || isset($layoutPaths[$layoutPath])) {
                continue;
            }
            $layoutPaths[$layoutPath] = true;
            $parentLayoutPath = $this->layoutPathResolver->find($layoutPath, false);
            if ($parentLayoutPath !== null) {
                $queue[] = $parentLayoutPath;
            }
        }
        return $layoutPaths;
    }

    /**
     * @param Template[] $templates
     * @param array<?IdentifierRuleError> $errors
     * @param array<string, true> $visitedPaths paths of all templates and included templates, even if their compilation failed
     * @param array<string, int>|null $alreadyAnalysedInParents
     * @return array<string, Template> path of compiled template => Template
     * @throws ShouldNotHappenException
     */
    private function compileTemplates(array $templates, array &$errors, array &$visitedPaths, ?array &$alreadyAnalysedInParents = null): array
    {
        $compiledTemplates = [];
        foreach ($templates as $template) {
            $templatePath = $template->getPath();

            if ($this->analysedTemplatesRegistry->isExcludedFromAnalysing($templatePath)) {
                continue;
            }

            $alreadyAnalysed = $alreadyAnalysedInParents ?? [];

            if (!array_key_exists($templatePath, $alreadyAnalysed)) {
                $alreadyAnalysed[$templatePath] = 1;
            } elseif ($alreadyAnalysed[$templatePath] <= 3) {
                $alreadyAnalysed[$templatePath]++;
            } else {
                continue; // stop recursion when template is analysed more than 4 times in include chain
            }

            $visitedPaths[realpath($templatePath) ?: $templatePath] = true;
            $context = $this->templateContextHelper->getContext($template);

            try {
                $compileFilePath = $this->latteToPhpCompiler->compileFile($template, $context);
                $compiledTemplates[$compileFilePath] = $template;
            } catch (CompileException $e) {
                $errors[] = $this->errorBuilder->buildCompileError($e, $templatePath, $context);
                continue;
            } catch (ParseException $e) {
                $errors = array_merge($errors, $this->errorBuilder->buildErrors([new Error($e->getMessage(), $template->getPath(), $e->getSourceLine())], $templatePath, $e->getCompileFilePath(), $context));
                continue;
            } catch (Throwable $e) {
                $errors = array_merge($errors, $this->errorBuilder->buildErrors([new Error($e->getMessage() ?: get_class($e), $template->getPath())], $templatePath, null, $context));
                continue;
            }
            $this->analysedTemplatesRegistry->templateAnalysed($templatePath);

            $dir = dirname($templatePath);
            $includeTemplates = [];
            $collectedTemplateRenders = $this->latteIncludeAnalyser->analyseFile($compileFilePath)->getCollectedData(CollectedTemplateRender::class);
            foreach ($collectedTemplateRenders as $collectedTemplateRender) {
                $includedTemplatePath = $collectedTemplateRender->getTemplatePath();
                if (is_string($includedTemplatePath) && $includedTemplatePath !== '') {
                    if ($includedTemplatePath[0] !== DIRECTORY_SEPARATOR) {
                        $includedTemplatePath = $dir . DIRECTORY_SEPARATOR . $includedTemplatePath;
                    }
                    if (!is_file($includedTemplatePath)) {
                        $errors[] = $this->errorBuilder->buildError(
                            new Error('Included latte template ' . $includedTemplatePath . ' does not exist.', $collectedTemplateRender->getFile(), $collectedTemplateRender->getLine()),
                            $templatePath,
                            $compileFilePath
                        );
                    } else {
                        $includedTemplatePath = realpath($includedTemplatePath) ?: $includedTemplatePath;
                        $includeTemplate = new Template(
                            $includedTemplatePath,
                            $template->getActualClass(),
                            $template->getActualAction(),
                            $template->getTemplateContext()->mergeVariables($collectedTemplateRender->getVariables()),
                            array_merge([$template->getPath()], $template->getParentTemplatePaths())
                        );
                        $includeTemplates[$includeTemplate->getSignatureHash()] = $includeTemplate;
                    }
                } elseif ($includedTemplatePath === '') {
                    $errors[] = $this->errorBuilder->buildError(
                        new Error('Empty path to included latte template.', $collectedTemplateRender->getFile(), $collectedTemplateRender->getLine()),
                        $templatePath,
                        $compileFilePath
                    );
                } elseif ($includedTemplatePath === null) {
                    $errors[] = $this->errorBuilder->buildError(
                        new Error('Cannot resolve included latte template.', $collectedTemplateRender->getFile(), $collectedTemplateRender->getLine()),
                        $templatePath,
                        $compileFilePath
                    );
                }
            }

            if ($includeTemplates !== []) {
                $compiledTemplates = array_merge($compiledTemplates, $this->compileTemplates(array_values($includeTemplates), $errors, $visitedPaths, $alreadyAnalysed));
            }
        }
        return $compiledTemplates;
    }

    /**
     * @param array<string, Template> $templates
     * @return IdentifierRuleError[]
     */
    private function analyseTemplates(array $templates): array
    {
        $errors = [];
        if ($this->phpstanCommand) {
            $compiledTemplatesDir = $this->tempDirResolver->resolveCompileDir();
            if (!is_dir($compiledTemplatesDir)) {
                return [];
            }
            $analysedTemplatesDir = $this->tempDirResolver->resolveAnalyseDir();
            if (is_dir($analysedTemplatesDir)) {
                // delete old analysed templates
                FileSystem::delete($analysedTemplatesDir);
            }
            $analysedToCompiledMap = [];
            FileSystem::createDir($analysedTemplatesDir);
            $analysedTemplatesDir = realpath($analysedTemplatesDir) ?: $analysedTemplatesDir;
            foreach ($templates as $compileFilePath => $template) {
                $compileFilePath = realpath($compileFilePath) ?: $compileFilePath;
                if (!is_file($compileFilePath)) {
                    continue;
                }
                if (strpos($compileFilePath, $compiledTemplatesDir) === 0) {
                    $compileFileRelativePath = substr($compileFilePath, strlen($compiledTemplatesDir) + 1);
                } else {
                    $compileFileRelativePath = pathinfo($compileFilePath, PATHINFO_BASENAME);
                }
                $destFile = $analysedTemplatesDir . DIRECTORY_SEPARATOR . $compileFileRelativePath;
                FileSystem::copy($compileFilePath, $destFile);
                $analysedToCompiledMap[$destFile] = $compileFilePath;
            }

            $phpstanCommand = str_replace('{dir}', $analysedTemplatesDir, $this->phpstanCommand) . ' --error-format json';
            $phpstanOutput = shell_exec($phpstanCommand) ?: '{}';

            /** @var array{files?: array<string, array{messages: array<array{message: string, line: int, ignorable: bool, tip?: string}>}>} $originalErrors */
            $originalErrors = json_decode($phpstanOutput, true);
            foreach ($originalErrors['files'] ?? [] as $analysedFilePath => $originalFileErrors) {
                $compileFilePath = $analysedToCompiledMap[$analysedFilePath] ?? $analysedFilePath;
                $template = $templates[$compileFilePath] ?? null;
                if ($template === null) {
                    continue;
                }
                $fileErrors = [];
                foreach ($originalFileErrors['messages'] as $originalError) {
                    $fileErrors[] = new Error($originalError['message'], $compileFilePath, $originalError['line'], $originalError['ignorable'], null, null, $originalError['tip'] ?? null);
                }
                $errors = array_merge($errors, $this->errorBuilder->buildErrors($fileErrors, $template->getPath(), $compileFilePath, $this->templateContextHelper->getContext($template)));
            }

            return $errors;
        }

        foreach ($templates as $compileFilePath => $template) {
            $fileAnalyserResult = $this->fileAnalyserFactory->create()->analyseFile(
                $compileFilePath,
                [],
                $this->rulesRegistry,
                new CollectorsRegistry([]),
                null
            );

            $errors = array_merge($errors, $this->errorBuilder->buildErrors($fileAnalyserResult->getErrors(), $template->getPath(), $compileFilePath, $this->templateContextHelper->getContext($template)));

            if (count($errors) > 1000) {
                return $errors;
            }
        }
        return $errors;
    }
}
