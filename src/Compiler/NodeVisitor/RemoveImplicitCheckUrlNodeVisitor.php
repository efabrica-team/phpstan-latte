<?php

declare(strict_types=1);

namespace Efabrica\PHPStanLatte\Compiler\NodeVisitor;

use Efabrica\PHPStanLatte\Resolver\NameResolver\NameResolver;
use PhpParser\Node;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Variable;
use PhpParser\NodeVisitorAbstract;

/**
 * Removes checkUrl filter which Latte 3.1 implicitly adds to URL attributes together with null check.
 * PHPStan would report the check as always false for non-nullable values and the filter returns mixed,
 * so the type of printed value would be lost.
 *
 * changed output from:
 * <code>
 * ($ʟ_tmp = $url) === null ? null : ($this->filters->checkUrl)($ʟ_tmp)
 * </code>
 *
 * to:
 * <code>
 * $url
 * </code>
 */
final class RemoveImplicitCheckUrlNodeVisitor extends NodeVisitorAbstract
{
    private NameResolver $nameResolver;

    public function __construct(NameResolver $nameResolver)
    {
        $this->nameResolver = $nameResolver;
    }

    public function leaveNode(Node $node): ?Node
    {
        if (!$node instanceof Ternary || !$node->cond instanceof Identical || !$node->cond->left instanceof Assign) {
            return null;
        }

        if (!$this->isNull($node->cond->right) || !$this->isNull($node->if)) {
            return null;
        }

        $assign = $node->cond->left;
        $filterCall = $node->else;
        if (!$assign->var instanceof Variable || $assign->var->name !== 'ʟ_tmp') {
            return null;
        }

        if (!$filterCall instanceof FuncCall ||
            !$filterCall->name instanceof PropertyFetch ||
            $this->nameResolver->resolve($filterCall->name->name) !== 'checkUrl'
        ) {
            return null;
        }

        $argument = $filterCall->getArgs()[0]->value ?? null;
        if (!$argument instanceof Variable || $argument->name !== 'ʟ_tmp') {
            return null;
        }

        return $assign->expr;
    }

    private function isNull(?Node $node): bool
    {
        return $node instanceof ConstFetch && $node->name->toLowerString() === 'null';
    }
}
