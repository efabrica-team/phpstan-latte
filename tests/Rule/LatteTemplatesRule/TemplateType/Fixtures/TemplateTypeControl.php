<?php

declare(strict_types=1);

namespace Efabrica\PHPStanLatte\Tests\Rule\LatteTemplatesRule\TemplateType\Fixtures;

use Countable;
use Efabrica\PHPStanLatte\Tests\Rule\LatteTemplatesRule\TemplateType\Source\IntParameters;
use Efabrica\PHPStanLatte\Tests\Rule\LatteTemplatesRule\TemplateType\Source\LayoutParameters;
use Nette\Application\UI\Control;

/**
 * Templates with {templateType} which are not used here are not rendered by any presenter or control.
 */
final class TemplateTypeControl extends Control
{
    public function render(): void
    {
        $this->template->fromControl = 1;
        $this->template->setFile(__DIR__ . '/templates/control.latte');
        $this->template->render();
    }

    public function renderObjectParameters(LayoutParameters $parameters): void
    {
        $this->template->getLatte()->render(__DIR__ . '/templates/objectParameters.latte', $parameters);
    }

    /**
     * @param LayoutParameters&Countable $parameters
     */
    public function renderIntersectionParameters($parameters): void
    {
        $this->template->getLatte()->render(__DIR__ . '/templates/intersectionParameters.latte', $parameters);
    }

    /**
     * @param LayoutParameters|IntParameters|null $parameters
     */
    public function renderUnionParameters($parameters): void
    {
        $this->template->getLatte()->render(__DIR__ . '/templates/unionParameters.latte', $parameters);
    }
}
