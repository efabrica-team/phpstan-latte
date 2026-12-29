<?php

declare(strict_types=1);

namespace Efabrica\PHPStanLatte\Tests\Rule\LatteTemplatesRule\PresenterWithoutModule\Fixtures;

use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;

final class NestedFormsPresenter extends Presenter
{
    protected function createComponentOuterForm(): Form
    {
        $form = new Form();
        $form->addText('outer', 'Outer');
        $form->addText('common', 'Common');
        $container = $form->addContainer('container');
        $container->addText('inside', 'Inside');
        return $form;
    }

    protected function createComponentInnerForm(): Form
    {
        $form = new Form();
        $form->addText('inner', 'Inner');
        $form->addTextArea('common', 'Common');
        return $form;
    }
}
