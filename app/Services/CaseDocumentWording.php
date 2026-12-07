<?php

namespace App\Services;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;
use UnexpectedValueException;

class CaseDocumentWording
{
    public function languages(): array
    {
        return config('case_document_templates.languages', []);
    }

    public function fields(string $type, string $language): array
    {
        $wording = $this->resolve($type, $language);

        return [
            'common' => $this->fieldsWithValues(
                config('case_document_templates.common_fields', []),
                $wording['common'],
            ),
            'wording' => $this->fieldsWithValues(
                config("case_document_templates.templates.{$type}.fields", []),
                $wording['template'],
            ),
        ];
    }

    /**
     * @param  array{common?: array<string, string>, template?: array<string, string>}|null  $overrides
     * @return array{common: array<string, string>, template: array<string, string>}
     *
     * @throws InvalidArgumentException
     * @throws JsonException
     */
    public function resolve(string $type, string $language, ?array $overrides = null): array
    {
        $template = config("case_document_templates.templates.{$type}");
        $commonDefaults = config("case_document_templates.common_defaults.{$language}");
        $templateDefaults = $template['defaults'][$language] ?? null;

        if (! is_array($template) || ! is_array($commonDefaults) || ! is_array($templateDefaults)) {
            throw new InvalidArgumentException('Unsupported document template or language.');
        }

        $common = array_replace(
            $commonDefaults,
            $this->storedWording($this->commonSettingKey($language), array_keys($commonDefaults)),
        );
        $templateWording = array_replace(
            $templateDefaults,
            $this->storedWording($this->templateSettingKey($type, $language), array_keys($templateDefaults)),
        );

        if ($overrides !== null) {
            $common = array_replace($common, array_intersect_key($overrides['common'] ?? [], $commonDefaults));
            $templateWording = array_replace($templateWording, array_intersect_key($overrides['template'] ?? [], $templateDefaults));
        }

        return ['common' => $common, 'template' => $templateWording];
    }

    /**
     * @param  array<string, string>  $common
     * @param  array<string, string>  $template
     *
     * @throws JsonException
     */
    public function save(string $type, string $language, array $common, array $template): void
    {
        $defaults = $this->resolve($type, $language);
        $common = array_intersect_key($common, $defaults['common']);
        $template = array_intersect_key($template, $defaults['template']);

        DB::transaction(function () use ($type, $language, $common, $template): void {
            SystemSetting::query()->updateOrCreate(
                ['key' => $this->commonSettingKey($language)],
                [
                    'group' => 'documents',
                    'value' => json_encode($common, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                ],
            );
            SystemSetting::query()->updateOrCreate(
                ['key' => $this->templateSettingKey($type, $language)],
                [
                    'group' => 'documents',
                    'value' => json_encode($template, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                ],
            );
        });
    }

    private function fieldsWithValues(array $labels, array $values): array
    {
        $fields = [];

        foreach ($labels as $key => $label) {
            if (! array_key_exists($key, $values)) {
                throw new UnexpectedValueException('A document template wording field has no default value.');
            }

            $fields[$key] = [
                'label' => $label,
                'value' => $values[$key],
            ];
        }

        return $fields;
    }

    /**
     * @param  list<string>  $allowedKeys
     * @return array<string, string>
     *
     * @throws JsonException
     */
    private function storedWording(string $key, array $allowedKeys): array
    {
        $stored = SystemSetting::value($key);

        if (! is_string($stored) || $stored === '') {
            return [];
        }

        $decoded = json_decode($stored, true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($decoded)) {
            throw new UnexpectedValueException('Stored document template wording must be an object.');
        }

        $wording = [];
        foreach ($allowedKeys as $allowedKey) {
            if (array_key_exists($allowedKey, $decoded)) {
                if (! is_string($decoded[$allowedKey])) {
                    throw new UnexpectedValueException('Stored document template wording values must be text.');
                }

                $wording[$allowedKey] = $decoded[$allowedKey];
            }
        }

        return $wording;
    }

    private function commonSettingKey(string $language): string
    {
        return 'document_wording_common_'.$language;
    }

    private function templateSettingKey(string $type, string $language): string
    {
        return 'document_wording_template_'.$type.'_'.$language;
    }
}
