<?php

declare(strict_types=1);

namespace Efabrica\PHPStanLatte\Tests\Rule\LatteTemplatesRule\TemplateType\Fixtures\Presenter;

use Nette\Application\UI\Presenter;

final class TemplateTypePresenter extends Presenter
{
    public function renderDefault(): void
    {
        $this->template->variableFromPresenter = 1;
    }
}
