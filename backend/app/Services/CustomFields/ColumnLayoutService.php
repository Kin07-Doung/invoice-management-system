<?php

namespace App\Services\CustomFields;

use App\Enums\CustomColumnTable;
use App\Services\Settings\SettingsRepository;

/**
 * How an admin arranged the columns of a list: their order, which are hidden, and new names for built-in ones.
 * It only changes what is shown; Excel headers and API fields keep their original names.
 */
class ColumnLayoutService
{
    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly CustomFieldService $customFields,
    ) {}

    /** @return array{order: list<string>, hidden: list<string>, labels: array<string, string>} */
    public function get(CustomColumnTable $table): array
    {
        $layout = (array) $this->settings->get($this->settingKey($table), []);

        return [
            'order' => array_values($layout['order'] ?? []),
            'hidden' => array_values($layout['hidden'] ?? []),
            'labels' => $layout['labels'] ?? [],
        ];
    }

    /** @param array{order: list<string>, hidden: list<string>, labels: array<string, string>} $layout */
    public function save(CustomColumnTable $table, array $layout, ?int $userId): void
    {
        $this->settings->set($this->settingKey($table), $layout, $userId);
    }

    /**
     * Every column of the list with the name users see.
     *
     * @param  array<string, string>|null  $labels  new names to use instead of the saved ones
     * @return array<string, string> column key => name
     */
    public function shownLabels(CustomColumnTable $table, ?array $labels = null): array
    {
        $builtIn = $table->builtInColumns();

        return [
            ...$builtIn,
            ...array_intersect_key($labels ?? $this->get($table)['labels'], $builtIn),
            ...$this->customFields->columns($table)->pluck('label', 'key')->all(),
        ];
    }

    private function settingKey(CustomColumnTable $table): string
    {
        return 'column_layout.'.$table->value;
    }
}
