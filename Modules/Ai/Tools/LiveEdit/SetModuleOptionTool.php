<?php

declare(strict_types=1);

namespace Modules\Ai\Tools\LiveEdit;

use MicroweberPackages\AiTools\Base\BaseTool;
use NeuronAI\Tools\PropertyType;
use NeuronAI\Tools\ToolProperty;

/**
 * Live-Edit frontend tool: set a configuration option on a module.
 *
 * Configures a module the agent inserted — e.g. a contact form's recipient
 * email, a gallery's column count. Frontend tool: the browser persists the
 * option via mw.options.saveOption(...) (see mw-ai.js frontendTools.
 * set_module_option). If module_id is omitted it targets the most recently
 * inserted module. Backend is a thin side-effect-free declaration.
 */
class SetModuleOptionTool extends BaseTool
{
    protected string $domain = 'liveedit';

    public function __construct(protected array $dependencies = [])
    {
        parent::__construct(
            'set_module_option',
            'Set a configuration option on a module (e.g. a contact form\'s recipient '
            . 'email or success message, a map\'s address, a testimonials title). '
            . 'To change a module ALREADY on the page, you MUST pass its real '
            . 'module_id — read it from get_dom first, where every module is listed '
            . 'with its id (e.g. "module-contact-form-90045", "module-testimonials-90045"). '
            . 'Do NOT insert a new module to change an existing one, and do NOT invent '
            . 'an id: an option saved under the wrong id is ignored by the page. Only '
            . 'omit module_id to configure a module you JUST inserted this turn. The '
            . 'change is saved through the module options; the user still saves the '
            . 'page with the Live-Edit Save button.'
        );
    }

    protected function properties(): array
    {
        return [
            new ToolProperty(
                name: 'key',
                type: PropertyType::STRING,
                description: 'The option key to set, e.g. "email" for a contact '
                    . 'form\'s recipient address, or "data-..." option keys.',
                required: true,
            ),
            new ToolProperty(
                name: 'value',
                type: PropertyType::STRING,
                description: 'The value to set for the option.',
                required: true,
            ),
            new ToolProperty(
                name: 'module_id',
                type: PropertyType::STRING,
                description: 'The REAL id of the module to configure, copied from '
                    . 'get_dom (e.g. "module-contact-form-90045"). Required to edit a '
                    . 'module already on the page. Omit ONLY to target a module you '
                    . 'just inserted this turn.',
                required: false,
            ),
            new ToolProperty(
                name: 'module_type',
                type: PropertyType::STRING,
                description: 'Optional module type (e.g. "contact_form", "testimonials", '
                    . '"map") — a safety net: if module_id is not found on the page, the '
                    . 'option is applied to the on-page module of this type instead.',
                required: false,
            ),
        ];
    }

    public function __invoke(...$args): string
    {
        $key = trim((string) ($args['key'] ?? ''));
        if ($key === '') {
            return $this->handleError('No option key was provided.');
        }

        return "OK — setting \"{$key}\" on the module (live). The user saves the page "
            . "with the Live-Edit Save button.";
    }
}
