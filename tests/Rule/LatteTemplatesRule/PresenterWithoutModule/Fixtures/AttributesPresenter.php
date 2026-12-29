<?php

declare(strict_types=1);

namespace Efabrica\PHPStanLatte\Tests\Rule\LatteTemplatesRule\PresenterWithoutModule\Fixtures;

use DateTimeImmutable;
use Nette\Application\UI\Presenter;
use Nette\Utils\Html;
use stdClass;
use function json_decode;

final class AttributesPresenter extends Presenter
{
    public function actionDefault(): void
    {
        $this->template->string = (string)$this->getName();
        $this->template->nullableString = $this->getName();
        $this->template->int = 1;
        $this->template->bool = $this->getName() === 'test';
        $this->template->array = ['first', 'second' => $this->getName() === 'test'];
        $this->template->object = new stdClass();
        $this->template->html = Html::el('b');
        $this->template->date = new DateTimeImmutable();
        $this->template->mixed = json_decode('1');
    }
}
