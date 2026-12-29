# Features
This document describes features which are available for phpstan latte, but they are not turn on by default. It may change in the future.

## transformDynamicFormControlNamesToString

- type: boolean
- default: false

This feature flag transforms dynamic names of form controls to string values.

For example if control name is `$item->name`, it is stored as string `"$item->name"`. The same dynamic name have to be used in latte template e.g. `{input $item->name}`

To turn this feature on, use:
```neon
parameters:
    latte:
        features:
            transformDynamicFormControlNamesToString: true    
```

## phpstanCommand

- type: nullable string
- default: null

Experimental feature which should speed up latte templates analysis. It executes defined command via shell exec and collect errors from this separated run.
As there is not possible to know the name of the directory where compiled templates are stored, you can use `{dir}` placeholder. We also add `--error-format json` to the end of command so you can't use your error formatter. But you can use any other phpstan command options like `configuration`, `level` etc.

Examples usage:
```neon
parameters:
    latte:
        features:
            phpstanCommand: "vendor/bin/phpstan analyse {dir}"
```

```neon
parameters:
    latte:
        features:
            phpstanCommand: "/some/cusetom/global/path/to/phpstan analyse {dir} --no-progress --configuration /some/cusetom/global/path/to/phpstan/config.max.neon"
```

## analyseLayoutFiles

- type: boolean
- default: false

This feature flag turns on testing layout files for each presenter's action

To turn this feature on, use:
```neon
parameters:
    latte:
        features:
            analyseLayoutFiles: true    
```

## analyseTemplatesWithTemplateType

- type: boolean
- default: false

This feature flag turns on analysis of templates in analysed paths which contain `{templateType}` and were neither found by any [template resolver](extension.md#template-resolvers) nor included in another analysed template. Public properties of the given class are used as template variables.

It is useful for templates rendered outside of presenters and controls, for example e-mails or reports rendered by services using `Nette\Bridges\ApplicationLatte\TemplateFactory`:

```latte
{templateType App\Mail\PasswordRecoveryParameters}
<a href="{$url}">{$url}</a>
```

```php
final class PasswordRecoveryParameters
{
    public function __construct(public readonly string $url)
    {
    }
}
```

Parameters passed to the template by the PHP code are not compared with the class.

Templates of presenters and controls are not affected, they are still analysed only in the context of their presenter or control. If the path of such a template cannot be resolved, it is analysed as a template without presenter or control, so components and forms used in it are reported as not existing.

Layouts used by templates of presenters and controls are skipped by this feature. Layouts of presenters can be analysed by [`analyseLayoutFiles`](#analyselayoutfiles).

PHPStan runs this analysis only if at least one collector (of this or any other extension) collected some data in analysed PHP files. It is not run in a project without presenters and controls if no other collector is active.

To turn this feature on, use:
```neon
parameters:
    latte:
        features:
            analyseTemplatesWithTemplateType: true
```

Combine it with [`reportUnanalysedTemplates`](configuration.md#reportunanalysedtemplates) to find templates where `{templateType}` is missing.

If the templates use translations (`{_'message'}`) and you do not use `engineBootstrap`, register the translator extension:
```neon
parameters:
    latte:
        extensions:
            - Latte\Essential\TranslatorExtension(null)
```
