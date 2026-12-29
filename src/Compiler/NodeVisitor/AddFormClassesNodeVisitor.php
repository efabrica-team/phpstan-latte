<?php

declare(strict_types=1);

namespace Efabrica\PHPStanLatte\Compiler\NodeVisitor;

use Efabrica\PHPStanLatte\Compiler\Helper\FormHelper;
use Efabrica\PHPStanLatte\Compiler\NodeVisitor\Behavior\FormsNodeVisitorBehavior;
use Efabrica\PHPStanLatte\Compiler\NodeVisitor\Behavior\FormsNodeVisitorInterface;
use Efabrica\PHPStanLatte\Error\Error;
use Efabrica\PHPStanLatte\Resolver\NameResolver\NameResolver;
use Efabrica\PHPStanLatte\Template\Form\Container;
use Efabrica\PHPStanLatte\Template\Form\ControlHolderInterface;
use Efabrica\PHPStanLatte\Template\Form\ControlInterface;
use Efabrica\PHPStanLatte\Template\Form\Form;
use Efabrica\PHPStanLatte\Template\Form\Group;
use PhpParser\Builder\Class_;
use PhpParser\Builder\Method;
use PhpParser\Builder\Param;
use PhpParser\Comment\Doc;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrayItem;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\LNumber;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Class_ as StmtClass_;
use PhpParser\Node\Stmt\Echo_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Property;
use PhpParser\Node\Stmt\PropertyProperty;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeVisitorAbstract;
use PHPStan\PhpDocParser\Ast\ConstExpr\ConstExprStringNode;
use PHPStan\PhpDocParser\Ast\Type\ArrayShapeItemNode;
use PHPStan\PhpDocParser\Ast\Type\ArrayShapeNode;
use PHPStan\ShouldNotHappenException;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\VerbosityLevel;
use function array_pop;
use function array_reverse;
use function count;
use function end;
use function explode;
use function is_string;
use function spl_object_hash;
use function str_replace;

final class AddFormClassesNodeVisitor extends NodeVisitorAbstract implements FormsNodeVisitorInterface
{
    use FormsNodeVisitorBehavior;

    private const COMPONENT_TYPE = '\Nette\Forms\Controls\BaseControl';

    private const COMPONENT_TYPE_PLACEHOLDER = '%%COMPONENT_TYPE%%';

    private const GROUP_TYPE_PLACEHOLDER = '%%GROUP_TYPE%%';

    private const GROUP_TYPE = '\Nette\Forms\ControlGroup';

    private const OUTER_FORM_VARIABLE_ATTRIBUTE = 'outerFormVariable';

    private NameResolver $nameResolver;

    /** @var array<array{node: string, control: string}> */
    private array $errorControlNodes = [];

    /**
     * Forms opened by nette/forms 3.3 and newer, state of the outer form is restored when the form is closed
     *
     * @var array<array{outerForm: ?Form, outerFormVariable: ?string}>
     */
    private array $openedForms = [];

    public function __construct(NameResolver $nameResolver)
    {
        $this->nameResolver = $nameResolver;
    }

    public function enterNode(Node $node): ?Node
    {
        if ($node instanceof Assign) {
            // nette/forms < 3.3 assigns form also to $this->global->formsStack[]
            $dimFetch = $node->expr instanceof Assign ? $node->expr->expr : $node->expr;
            if (!$dimFetch instanceof ArrayDimFetch) {
                return null;
            }

            if (!$this->isUiControl($dimFetch->var)) {
                return null;
            }

            if (!$dimFetch->dim instanceof String_) {
                return null;
            }

            $formNameString = $dimFetch->dim;
            $formName = $formNameString->value;

            $formClassName = $this->formClassNames[$formName] ?? null;
            if ($formClassName === null) {
                $this->actualForm = new Form($formName, new ObjectType('Nette\Forms\Form'));
                $error = new Error('Form with name "' . $formName . '" probably does not exist.');
                return new Assign(
                    new Variable('form'),
                    new ArrayDimFetch(
                        new Array_([
                            new ArrayItem(new New_(new Name('Nette\Forms\Form'))),
                            new ArrayItem($error->toNode()->expr),
                        ]),
                        new LNumber(0)
                    )
                );
            }

            $this->actualForm = $this->forms[$formName] ?? null;
            return new Assign(new Variable('form'), new StaticCall(new Name(FormHelper::class), 'getForm', [
                new Arg(new ClassConstFetch(new Name($formClassName), 'class')),
            ]));
        }

        return $this->replaceForms32Code($node) ?? $this->replaceForms33Code($node);
    }

    /**
     * @return Node|Node[]|null
     */
    public function leaveNode(Node $node)
    {
        /**
         * Saves the outer form before nested form is opened:
         * <code>
         * $ʟ_form2 = $form;
         * $form = $this->global->uiControl['foobar'];
         * </code>
         */
        if ($node instanceof Expression) {
            $outerFormVariable = $node->expr->getAttribute(self::OUTER_FORM_VARIABLE_ATTRIBUTE);
            if (is_string($outerFormVariable)) {
                return [new Expression(new Assign(new Variable($outerFormVariable), new Variable('form'))), $node];
            }
        }

        foreach ($this->errorControlNodes as $errorControlNode) {
            if ($errorControlNode['node'] === spl_object_hash($node)) {
                $error = new Error('Form control with name "' . $errorControlNode['control'] . '" probably does not exist.');
                $errorNode = $error->toNode();
                $errorNode->setAttributes($node->getAttributes());
                return $errorNode;
            }
        }

        /**
         * Replace:
         * <code>
         * echo \Nette\Bridges\FormsLatte\Runtime::item($name, $this->global)->getControl();
         * </code>
         *
         * With:
         * <code>
         * /** @var Nette\Forms\Controls\BaseControl $ʟ_input
         * $ʟ_input = \Nette\Bridges\FormsLatte\Runtime::item($name, $this->global);
         * echo $ʟ_input->getControl();
         * </code>
         */
        if ($node instanceof Echo_ && ($node->exprs[0] ?? null) instanceof MethodCall) {
            $varName = 'ʟ_input';
            /** @var MethodCall $methodCallExpr */
            $methodCallExpr = $node->exprs[0];
            $methodCallVar = $methodCallExpr->var;
            $methodCalls = [$methodCallExpr];
            while ($methodCallVar instanceof MethodCall && !$this->isFormControlCall($methodCallVar)) {
                $methodCalls[] = $methodCallVar;
                $methodCallVar = $methodCallVar->var;
            }

            if ($this->isFormControlCall($methodCallVar)) {
                $newMethodCallVar = new Variable($varName);
                $newMethodCall = null;
                foreach (array_reverse($methodCalls) as $methodCall) {
                    $newMethodCall = $newMethodCallVar = new MethodCall($newMethodCallVar, $methodCall->name, $methodCall->args);
                }

                return [
                    new Expression(new Assign(new Variable($varName), $methodCallVar), ['comments' => [new Doc('/** @var Nette\Forms\Controls\BaseControl $' . $varName . ' */')]]),
                    new Echo_([$newMethodCall]),
                ];
            }
        }

        /**
         * Replace:
         * <code>
         * echo $ʟ_label = \Nette\Bridges\FormsLatte\Runtime::item($name, $this->global)->getLabel();
         * </code>
         *
         * With:
         * <code>
         * /** @var Nette\Forms\Controls\BaseControl $ʟ_label
         * $ʟ_label = \Nette\Bridges\FormsLatte\Runtime::item($name, $this->global);
         * echo $ʟ_label->getLabel();
         * </code>
         */
        if ($node instanceof Echo_ &&
            ($node->exprs[0] ?? null) instanceof Assign &&
            $node->exprs[0]->expr instanceof MethodCall &&
            $node->exprs[0]->var instanceof Variable
        ) {
            $varName = $this->nameResolver->resolve($node->exprs[0]->var->name) ?? '$ʟ_tmp';
            /** @var MethodCall $methodCallExpr */
            $methodCallExpr = $node->exprs[0]->expr;
            $methodCallVar = $methodCallExpr->var;
            $methodCalls[] = $methodCallExpr;
            while ($methodCallVar instanceof MethodCall && !$this->isFormControlCall($methodCallVar)) {
                $methodCalls[] = $methodCallVar;
                $methodCallVar = $methodCallVar->var;
            }

            if ($this->isFormControlCall($methodCallVar)) {
                $newMethodCallVar = new Variable($varName);
                $newMethodCall = null;
                foreach (array_reverse($methodCalls) as $methodCall) {
                    $newMethodCall = $newMethodCallVar = new MethodCall($newMethodCallVar, $methodCall->name, $methodCall->args);
                }

                return [
                    new Expression(new Assign(new Variable($varName), $methodCallVar), ['comments' => [new Doc('/** @var Nette\Forms\Controls\BaseControl $' . $varName . ' */')]]),
                    new Echo_([$newMethodCall]),
                ];
            }
        }

        return null;
    }

    /**
     * Only for nette/forms 3.2 and older, can be removed when these versions are not supported
     *
     * Replace:
     * <code>
     * \Nette\Bridges\FormsLatte\Runtime::item('foobar', $this->global)
     * end($this->global->formsStack)
     * </code>
     *
     * With:
     * <code>
     * $form['foobar']
     * $form
     * </code>
     */
    private function replaceForms32Code(Node $node): ?Node
    {
        if ($node instanceof StaticCall && $this->nameResolver->resolve($node->class) === 'Nette\Bridges\FormsLatte\Runtime') {
            if ($this->nameResolver->resolve($node->name) === 'renderFormEnd') {
                $node->args[0] = new Arg(new Variable('form'));
                $this->actualForm = null;
                return $node;
            }
            if ($this->nameResolver->resolve($node->name) === 'item') {
                return $this->createFormControlFetch($node);
            }
        }

        if ($node instanceof FuncCall && $this->nameResolver->resolve($node) === 'end') {
            $arg = $node->getArgs()[0] ?? null;
            if ($arg instanceof Arg && $this->isFormsStack($arg->value)) {
                return new Variable('form');
            }
        }

        return null;
    }

    /**
     * For nette/forms 3.3 and newer
     *
     * Replace:
     * <code>
     * $this->global->forms->begin($form = $this->global->uiControl['foobar'], global: $this->global)
     * $this->global->forms->get('foobar')
     * $this->global->forms->getControlElement('foobar')
     * $this->global->forms->end() ?? $form
     * </code>
     *
     * With:
     * <code>
     * $form = $this->global->uiControl['foobar']
     * $form['foobar']
     * $this->global->forms->get('foobar')->getControl()
     * $form
     * </code>
     */
    private function replaceForms33Code(Node $node): ?Node
    {
        if ($node instanceof Coalesce && $node->left instanceof MethodCall && $this->isFormsRuntime($node->left->var) && $this->nameResolver->resolve($node->left) === 'end') {
            return $this->closeForm();
        }

        if (!$node instanceof MethodCall || !$this->isFormsRuntime($node->var)) {
            return null;
        }

        switch ($this->nameResolver->resolve($node)) {
            case 'begin':
                $formAssign = $node->getArgs()[0]->value;
                if (!$formAssign instanceof Assign || $this->nameResolver->resolve($formAssign->var) !== 'form') {
                    return $formAssign;
                }
                $this->openedForms[] = ['outerForm' => $this->actualForm, 'outerFormVariable' => null];
                // {form scope foobar} is container of opened form, or form when no form is opened
                $scope = $formAssign->expr instanceof Ternary ? $formAssign->expr->else : null;
                if ($scope instanceof Ternary && $scope->if instanceof MethodCall && $scope->else instanceof ArrayDimFetch) {
                    $nameAssign = $formAssign->expr->cond instanceof FuncCall ? $formAssign->expr->cond->getArgs()[0]->value : null;
                    if (!$nameAssign instanceof Assign) {
                        return $formAssign;
                    }
                    $name = $nameAssign->expr;
                    if (count($this->openedForms) > 1 && !$name instanceof String_ && !$this->isFormFetch($name)) {
                        // controls of unknown container cannot be checked
                        $this->actualForm = null;
                        $scope->if->args[0] = new Arg($name);
                        return new Assign(new Variable('formContainer'), $scope->if);
                    }
                    if (count($this->openedForms) > 1 || !$name instanceof String_ || !isset($this->formClassNames[$name->value])) {
                        $scope->if->args[0] = new Arg($name);
                        return new Assign(new Variable(count($this->openedForms) > 1 ? 'formContainer' : 'form'), $scope->if);
                    }
                    $scope->else->dim = $name;
                    $formAssign->expr = $scope->else;
                }
                $this->actualForm = null;
                $newFormAssign = $this->enterNode($formAssign) ?? $formAssign;
                $depth = count($this->openedForms);
                if ($depth > 1) {
                    // see leaveNode, where the outer form is saved
                    $this->openedForms[$depth - 1]['outerFormVariable'] = 'ʟ_form' . $depth;
                    $newFormAssign->setAttribute(self::OUTER_FORM_VARIABLE_ATTRIBUTE, 'ʟ_form' . $depth);
                }
                return $newFormAssign;
            case 'get':
                return $this->createFormControlFetch($node);
            case 'getControlElement':
                return new MethodCall(new MethodCall($node->var, 'get', $node->args, $node->getAttributes()), 'getControl', [], $node->getAttributes());
            case 'getLabelElement':
                return new MethodCall(new MethodCall($node->var, 'get', $node->args, $node->getAttributes()), 'getLabel', [], $node->getAttributes());
            default:
                return null;
        }
    }

    /**
     * Creates `$form['foobar']` if foobar exists in actual form
     *
     * @param StaticCall|MethodCall $node
     */
    private function createFormControlFetch(CallLike $node): ?ArrayDimFetch
    {
        if ($this->actualForm === null) {
            return null;
        }
        $itemArgument = $node->getArgs()[0] ?? null;
        $itemArgumentValue = $itemArgument ? $itemArgument->value : null;

        if ($itemArgumentValue !== null && $this->isFormFetch($itemArgumentValue)) {
            // {input $form['foobar']} uses the control directly
            return $itemArgumentValue;
        }

        $formControl = null;
        if ($itemArgumentValue instanceof String_ || $itemArgumentValue instanceof LNumber) {
            $controlName = (string)$itemArgumentValue->value;
            // TODO remove when container are supported
            $controlNameParts = explode('-', $controlName);
            $controlName = end($controlNameParts);
            $formControl = $this->actualForm->getControl($controlName);
            if ($formControl === null) {
                $this->errorControlNodes[] = [
                    'node' => $this->findParentStmt($node),
                    'control' => $controlName,
                ];
                return null;
            }
        } elseif ($itemArgumentValue instanceof Variable) {
            return null;
        }
        $attributes = $node->getAttributes();
        if ($formControl !== null) {
            $attributes['formControl'] = $formControl;
        }
        return new ArrayDimFetch(
            new Variable('form'),
            $itemArgumentValue,
            $attributes
        );
    }

    /**
     * Restores the form in which the closed form was opened
     */
    private function closeForm(): Expr
    {
        $closedForm = array_pop($this->openedForms);
        $this->actualForm = $closedForm['outerForm'] ?? null;
        return new Variable($closedForm['outerFormVariable'] ?? 'form');
    }

    /**
     * Looks for `$form['foobar']` and `$form['foo']['bar']`
     *
     * @phpstan-assert-if-true ArrayDimFetch $expr
     */
    private function isFormFetch(Expr $expr): bool
    {
        if (!$expr instanceof ArrayDimFetch) {
            return false;
        }
        while ($expr instanceof ArrayDimFetch) {
            $expr = $expr->var;
        }
        return $expr instanceof Variable && $this->nameResolver->resolve($expr) === 'form';
    }

    private function isFormControlCall(Expr $expr): bool
    {
        // nette/forms < 3.3
        if ($expr instanceof StaticCall) {
            return $this->nameResolver->resolve($expr->class) === 'Nette\Bridges\FormsLatte\Runtime' && $this->nameResolver->resolve($expr->name) === 'item';
        }
        return $expr instanceof MethodCall && $this->isFormsRuntime($expr->var) && $this->nameResolver->resolve($expr) === 'get';
    }

    /**
     * Looks for `$this->global->forms`
     */
    private function isFormsRuntime(Expr $expr): bool
    {
        return $expr instanceof PropertyFetch
            && $this->nameResolver->resolve($expr) === 'forms'
            && $expr->var instanceof PropertyFetch
            && $this->nameResolver->resolve($expr->var) === 'global';
    }

    private function findParentStmt(Node $node): string
    {
        $rootParentNode = $node;
        while (true) {
            /** @var ?Node $parentNode */
            $parentNode = $rootParentNode->getAttribute('parent');
            if ($parentNode === null) {
                throw new ShouldNotHappenException('Could not find parent statement.');
            }
            $rootParentNode = $parentNode;
            if ($parentNode instanceof Stmt) {
                break;
            }
        }
        return spl_object_hash($rootParentNode);
    }

    /**
     * @param Node[] $nodes
     * @return Node[]
     */
    public function afterTraverse(array $nodes): array
    {
        $templateClass = false;
        foreach ($nodes as $node) {
            if ($node instanceof StmtClass_) {
                if ($templateClass === false) {
                    // skip Template class
                    $templateClass = true;
                    continue;
                }
                // use Template->global class

                $arrayShapeItems = [];
                foreach ($this->formClassNames as $formName => $form) {
                    $arrayShapeItems[] = new ArrayShapeItemNode(new ConstExprStringNode($formName, ConstExprStringNode::SINGLE_QUOTED), false, (new ConstantStringType($form))->toPhpDocNode());
                }
                $arrayShape = ArrayShapeNode::createSealed($arrayShapeItems);
                $node->stmts[] = new Property(StmtClass_::MODIFIER_PUBLIC, [
                    new PropertyProperty('formNamesToFormClasses'),
                ], [
                    'comments' => [new Doc('/** @var ' . $arrayShape->__toString() . ' */')],
                ], new Name('array'));
                break;
            }
        }

        $controlAssign = new Expression(new Assign(new Variable('control'), new StaticCall(
            new Name('parent'),
            new Identifier('offsetGet'),
            [
                new Arg(new Variable('name')),
            ]
        )));
        $controlAssign->setDocComment(new Doc('/** @var \Nette\Forms\Controls\BaseControl $control */'));

        $baseOffsetGetMethod = (new Method('offsetGet'))
            ->addParam(new Param('name'))
            ->addStmts([
                $controlAssign,
                new Return_(new Variable('control')),
            ])
            ->makePublic()
            ->setReturnType('Nette\ComponentModel\IComponent');

        // create Container classes
        foreach ($this->forms as $formName => $form) {
            $formClassName = $this->formClassNames[$formName] ?? null;
            if ($formClassName === null) {
                continue;
            }
            foreach ($form->getControls() as $formControl) {
                if (!$formControl instanceof Container) {
                    continue;
                }
                $nodes[] = $this->createClassNode($formClassName, $formControl, $baseOffsetGetMethod);
            }
        }

        // create Form classes
        foreach ($this->forms as $formName => $form) {
            $className = $this->formClassNames[$formName] ?? null;
            if ($className === null) {
                continue;
            }
            $nodes[] = $this->createClassNode($className, $form, $baseOffsetGetMethod);
        }

        return $nodes;
    }

    /**
     * @param Form|Container $controlHolder
     */
    private function createClassNode(string $parentClassName, ControlHolderInterface $controlHolder, Method $baseOffsetGetMethod): Node
    {
        $offsetGetComment = $this->createOffsetGetConditionalReturnTypeComment($parentClassName, $controlHolder->getControls());

        $offsetGetMethod = clone $baseOffsetGetMethod;
        $offsetGetMethod->setDocComment('/** @param string $name' . "\n" . $offsetGetComment . ' */');

        $methods = [
            $offsetGetMethod,
        ];

        $className = $parentClassName;
        if ($controlHolder instanceof Container) {
            $className .= '_' . $controlHolder->getName();
        }

        if ($controlHolder instanceof Form) {
            $getGroupMethod = (new Method('getGroup'))
                ->addParam(new Param('name'))
                ->addStmts([
                    new Return_(new StaticCall(
                        new Name('parent'),
                        new Identifier('getGroup'),
                        [
                            new Arg(new Variable('name')),
                        ]
                    )),
                ])
                ->makePublic()
                ->setReturnType('?Nette\Forms\ControlGroup');

            $getGroupComment = $this->createGetGroupConditionalReturnTypeComment($controlHolder->getGroups());
            $getGroupMethod->setDocComment('/** @param int|string $name' . "\n" . $getGroupComment . ' */');
            $methods[] = $getGroupMethod;
        }

        $builderClass = (new Class_($this->fixClassName($className)))->extend($controlHolder->getType()->describe(VerbosityLevel::typeOnly()))
            ->addStmts($methods);
        return $builderClass->getNode();
    }

    /**
     * @param ControlInterface[] $controls
     */
    private function createOffsetGetConditionalReturnTypeComment(string $parentName, array $controls): string
    {
        $comment = '@return ' . self::COMPONENT_TYPE_PLACEHOLDER;
        foreach ($controls as $control) {
            if ($control instanceof Container) {
                $controlType = $parentName . '_' . $control->getName();
            } else {
                $controlType = $control->getTypeAsString();
            }

            $comment = str_replace(self::COMPONENT_TYPE_PLACEHOLDER, '($name is \'' . $control->getName() . '\' ? ' . $this->fixClassName($controlType) . ' : ' . self::COMPONENT_TYPE_PLACEHOLDER . ')', $comment);
        }
        return str_replace(self::COMPONENT_TYPE_PLACEHOLDER, self::COMPONENT_TYPE, $comment);
    }

    /**
     * @param Group[] $groups
     */
    private function createGetGroupConditionalReturnTypeComment(array $groups): string
    {
        $comment = '@return ' . self::GROUP_TYPE_PLACEHOLDER;
        foreach ($groups as $group) {
            $comment = str_replace(self::GROUP_TYPE_PLACEHOLDER, '($name is \'' . $group->getName() . '\' ? ' . self::GROUP_TYPE . ' : ' . self::GROUP_TYPE_PLACEHOLDER . ')', $comment);
        }
        return str_replace(self::GROUP_TYPE_PLACEHOLDER, 'null', $comment);
    }

    private function isUiControl(Expr $expr): bool
    {
        if (!$expr instanceof PropertyFetch) {
            return false;
        }

        if (!$expr->name instanceof Identifier) {
            return false;
        }

        if ($this->nameResolver->resolve($expr->name) !== 'uiControl') {
            return false;
        }

        if (!$expr->var instanceof PropertyFetch) {
            return false;
        }

        if (!$expr->var->name instanceof Identifier) {
            return false;
        }

        if ($this->nameResolver->resolve($expr->var->name) !== 'global') {
            return false;
        }

        return true;
    }

    private function isFormsStack(Expr $expr): bool
    {
        if (!$expr instanceof PropertyFetch) {
            return false;
        }

        if (!$expr->name instanceof Identifier) {
            return false;
        }

        if ($this->nameResolver->resolve($expr->name) !== 'formsStack') {
            return false;
        }

        if (!$expr->var instanceof PropertyFetch) {
            return false;
        }

        if (!$expr->var->name instanceof Identifier) {
            return false;
        }

        if ($this->nameResolver->resolve($expr->var->name) !== 'global') {
            return false;
        }

        return true;
    }

    private function fixClassName(string $className): string
    {
        return str_replace(['$', '->'], ['_dollar_', '_arrow_'], $className);
    }
}
