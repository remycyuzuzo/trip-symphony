<?php

declare(strict_types=1);

namespace App\Content;

/**
 * @phpstan-type Field array{id: string, type: string, label: string, required: bool, choices: list<string>, help: string, unit: string}
 * @phpstan-type Definition array{submit: string, fields: list<Field>}
 */
final class FundraiserFormDefinition
{
    private const string BLOCK = '~<div data-fundraiser-form="([^"]*)">\s*</div>~';
    private const array TYPES = ['text', 'textarea', 'email', 'tel', 'number', 'date', 'radio', 'checkbox', 'select', 'heading', 'note'];
    public const array CHOICES = ['radio', 'checkbox', 'select'];
    public const array DISPLAY_ONLY = ['heading', 'note'];

    /** @return Definition|null */
    public function read(string $html): ?array
    {
        $count = preg_match_all(self::BLOCK, $html, $blocks);
        if (0 === $count) {
            return null;
        }
        if (1 !== $count) {
            throw new \InvalidArgumentException('A fundraiser can contain one form. Remove the extra blocks in the editor.');
        }

        try {
            $data = json_decode(html_entity_decode($blocks[1][0], \ENT_QUOTES | \ENT_HTML5, 'UTF-8'), true, 32, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            throw new \InvalidArgumentException('Open the form builder and insert a valid form.', previous: $error);
        }

        if (!\is_array($data) || !\is_array($data['fields'] ?? null) || !array_is_list($data['fields']) || \count($data['fields']) > 50) {
            throw new \InvalidArgumentException('Add up to 50 items in the form builder.');
        }

        $submit = $this->text($data['submit'] ?? null, 80, false);
        $fields = [];
        $hasInput = false;
        foreach ($data['fields'] as $field) {
            $id = $field['id'] ?? null;
            $type = $field['type'] ?? null;
            if (!\is_array($field) || !\is_string($id) || !preg_match('/\A[a-z][a-z0-9_]{0,39}\z/', $id)
                || isset($fields[$id]) || \in_array($id, ['website', '_token'], true) || !\in_array($type, self::TYPES, true)) {
                throw new \InvalidArgumentException('A field is invalid. Open the form builder and check the fields.');
            }

            $choices = [];
            if (\in_array($type, self::CHOICES, true)) {
                $options = $field['choices'] ?? null;
                if (!\is_array($options) || !array_is_list($options) || \count($options) < 2 || \count($options) > 30) {
                    throw new \InvalidArgumentException('Give each choice field between 2 and 30 options.');
                }
                foreach ($options as $option) {
                    $choices[] = $this->text($option, 250, false);
                }
                if (\count($choices) !== \count(array_unique($choices))) {
                    throw new \InvalidArgumentException('Choice options must be different from one another.');
                }
            }

            $isInput = !\in_array($type, self::DISPLAY_ONLY, true);
            $hasInput = $hasInput || $isInput;
            $fields[$id] = [
                'id' => $id,
                'type' => $type,
                'label' => $this->text($field['label'] ?? null, 'note' === $type ? 3000 : 300, false),
                'required' => $isInput && true === ($field['required'] ?? false),
                'choices' => $choices,
                'help' => $isInput ? $this->text($field['help'] ?? '', 800) : '',
                'unit' => 'number' === $type ? $this->text($field['unit'] ?? '', 16) : '',
            ];
        }

        if (!$hasInput) {
            throw new \InvalidArgumentException('Add at least one field that a donor can fill in.');
        }

        return ['submit' => $submit, 'fields' => array_values($fields)];
    }

    public function embed(string $html, string $form): string
    {
        return preg_replace_callback(self::BLOCK, static fn (): string => $form, $html) ?? $html;
    }

    private function text(mixed $value, int $max, bool $optional = true): string
    {
        if (!\is_string($value) || !mb_check_encoding($value, 'UTF-8') || str_contains($value, "\0")) {
            throw new \InvalidArgumentException('Check the form labels and options.');
        }
        $value = trim($value);
        if ((!$optional && '' === $value) || mb_strlen($value) > $max) {
            throw new \InvalidArgumentException('Check the form labels and options for missing or unusually long text.');
        }

        return $value;
    }
}
