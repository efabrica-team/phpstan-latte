<?php

declare(strict_types=1);

namespace Efabrica\PHPStanLatte\Compiler\NodeVisitor;

use Efabrica\PHPStanLatte\Resolver\NameResolver\NameResolver;
use PhpParser\Node;
use PhpParser\Node\Expr\Cast\String_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\NodeVisitorAbstract;
use function in_array;

/**
 * adds cast to ob_get_flush() and ob_get_clean() because they can return false and rtrim, \Latte\Runtime\Html and filters don't accept false, only string
 *
 * change output from:
 * <code>
 * rtrim(ob_get_flush()) === '';
 * </code>
 *
 * to:
 * <code>
 * rtrim((string)ob_get_flush()) === '';
 * </code>
 */
final class CastObGetFlushToStringNodeVisitor extends NodeVisitorAbstract
{
    private NameResolver $nameResolver;

    public function __construct(NameResolver $nameResolver)
    {
        $this->nameResolver = $nameResolver;
    }

    public function leaveNode(Node $node): ?Node
    {
        if (!$node instanceof FuncCall) {
            return null;
        }

        if (!in_array($this->nameResolver->resolve($node), ['ob_get_flush', 'ob_get_clean'], true)) {
            return null;
        }

        return new String_($node, $node->getAttributes());
    }
}
