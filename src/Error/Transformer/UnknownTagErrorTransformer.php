<?php

declare(strict_types=1);

namespace Efabrica\PHPStanLatte\Error\Transformer;

use Efabrica\PHPStanLatte\Error\Error;
use function preg_match;

final class UnknownTagErrorTransformer implements ErrorTransformerInterface
{
    private const UNKNOWN_TAG_REGEX = '/Unexpected tag {(?<unknown_tag>.*)}/';

    public function transform(Error $error): Error
    {
        preg_match(self::UNKNOWN_TAG_REGEX, $error->getMessage(), $match);
        if (isset($match['unknown_tag'])) {
            $tip = 'If this is a custom tag, configure your Latte engine in phpstan.neon: parameters > latte. See https://github.com/efabrica-team/phpstan-latte/blob/main/docs/configuration.md#latte-engine-configuration';
            $error->setTip($tip);
        }
        return $error;
    }
}
