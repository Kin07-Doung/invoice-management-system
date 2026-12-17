<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateSettingsRequest;
use App\Services\Settings\SettingsRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class SettingController extends Controller
{
    public function index(SettingsRepository $settings): JsonResponse
    {
        return response()->json(['data' => [
            'values' => $settings->publicValues(),
            'descriptions' => SettingsRepository::DESCRIPTIONS,
        ]]);
    }

    /** Update whitelisted settings (secrets are masked: empty/******** keeps the stored value). */
    public function update(UpdateSettingsRequest $request, SettingsRepository $settings): JsonResponse
    {
        $values = $request->validated()['values'];
        $unknown = array_diff(array_keys($values), array_keys(SettingsRepository::DEFAULTS));
        if ($unknown !== []) {
            throw ValidationException::withMessages([
                'values' => ['Unknown setting(s): '.implode(', ', $unknown)],
            ]);
        }

        foreach ($values as $key => $value) {
            if (is_string($key) && str_starts_with($key, 'cutoff_time')) {
                if (! is_string($value) || ! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $value)) {
                    throw ValidationException::withMessages([
                        'values' => ["{$key} must be HH:MM."],
                    ]);
                }
            }
            if ($key === 'invoice_return_alert_time' && is_string($value)
                && ! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value)) {
                throw ValidationException::withMessages([
                    'values' => ['invoice_return_alert_time must be HH:MM.'],
                ]);
            }
            if (isset(SettingsRepository::INTEGER_RANGES[$key])) {
                [$min, $max] = SettingsRepository::INTEGER_RANGES[$key];
                $value = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
                if ($value === false) {
                    throw ValidationException::withMessages([
                        'values' => ["{$key} must be a whole number between {$min} and {$max}."],
                    ]);
                }
            }
            if ($key === 'working_days') {
                $value = array_values(array_map('intval', (array) $value));
            }
            if (in_array($key, ['allow_normal_on_chill', 'telegram_enabled', 'plan_auto_run'], true)) {
                $value = filter_var($value, FILTER_VALIDATE_BOOLEAN);
            }
            if (in_array($key, SettingsRepository::SECRET_KEYS, true)
                && ($value === null || $value === '' || $value === '********')) {
                continue;
            }

            $settings->set($key, $value, $request->user()->id);
        }

        return response()->json(['data' => [
            'values' => $settings->publicValues(),
            'descriptions' => SettingsRepository::DESCRIPTIONS,
        ]]);
    }
}
