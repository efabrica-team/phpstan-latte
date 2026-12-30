<?php

declare(strict_types=1);

namespace Efabrica\PHPStanLatte\Tests\Rule\LatteTemplatesRule\TemplateType\Fixtures;

use Countable;
use Efabrica\PHPStanLatte\Tests\Rule\LatteTemplatesRule\TemplateType\Source\AllTypesParameters;
use Efabrica\PHPStanLatte\Tests\Rule\LatteTemplatesRule\TemplateType\Source\IntParameters;
use Latte\Engine;
use Nette\Application\UI\Control;

/**
 * Other templates in the templates directory are not rendered by any presenter or control
 */
final class TemplateTypeControl extends Control
{
    public function render(): void
    {
        $this->template->variableFromControl = 1;
        $this->template->setFile(__DIR__ . '/templates/renderedByControl.latte');
        $this->template->render();
    }

    /**
     * @param (AllTypesParameters&Countable)|IntParameters|null $parameters
     */
    public function renderObjectParameters(Engine $latte, $parameters): void
    {
        $latte->render(__DIR__ . '/templates/objectParameters.latte', $parameters);
    }
}
