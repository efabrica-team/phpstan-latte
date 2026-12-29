<?php

declare(strict_types=1);

namespace Efabrica\PHPStanLatte\Error\Transformer;

use Efabrica\PHPStanLatte\Error\Error;
use Nette\Utils\Strings;
use function preg_match;

final class EscapeErrorTransformer implements ErrorTransformerInterface
{
    private const HTML_OUTPUT_REGEX = '/Parameter #1 \$s of static method Latte\\\\(Runtime|Essentials)\\\\(Filters|HtmlHelpers|Helpers)::escape(?<escape>.*)\(\) expects [^ ]+, (?<type>.*) given\./';

    private const HTML_ATTRIBUTE_REGEX = '/Parameter #2 \$value of static method Latte\\\\Runtime\\\\HtmlHelpers::format.*Attribute\(\) expects .+?, (?<type>.*) given\./';

    public function transform(Error $error): Error
    {
        if (preg_match(self::HTML_OUTPUT_REGEX, $error->getMessage(), $match) === 1) {
            $escape = Strings::upper($match['escape']);
            if ($escape === 'HTMLTEXT' || $escape === 'TEXT' || $escape === 'RCDATA') {
                $escape = 'HTML';
            } elseif ($escape === 'COMMENT') {
                $escape = 'HTMLCOMMENT';
            }
            $message = "Cannot convert {$match['type']} to {$escape} string.";
            $error->setMessage($message);
        }
        if (preg_match(self::HTML_ATTRIBUTE_REGEX, $error->getMessage(), $match) === 1) {
            $error->setMessage("Cannot convert {$match['type']} to value of HTML attribute.");
        }
        return $error;
    }
}
