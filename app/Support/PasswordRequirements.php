<?php

namespace App\Support;

use Illuminate\Validation\Rules\Password;

/**
 * Cerințele parolei (din Password::defaults()) în forma folosită de validarea live din browser.
 * Expresiile sunt aceleași ca în regula Password din Laravel, ca verificarea din pagină
 * să coincidă cu cea de pe server (verificarea „uncompromised” rămâne doar pe server).
 */
class PasswordRequirements
{
    /**
     * @return list<array{key: string, label: string, min?: int, pattern?: string}>
     */
    public static function all(): array
    {
        $rules = Password::defaults()->toPasswordRulesString();
        $requirements = [];

        if (preg_match('/minlength: (\d+)/', $rules, $match)) {
            $min = (int) $match[1];
            $requirements[] = ['key' => 'min', 'label' => __('At least :count characters', ['count' => $min]), 'min' => $min];
        }

        if (str_contains($rules, 'required: upper')) {
            $requirements[] = ['key' => 'lower', 'label' => __('A lowercase letter'), 'pattern' => '\p{Ll}'];
            $requirements[] = ['key' => 'upper', 'label' => __('An uppercase letter'), 'pattern' => '\p{Lu}'];
        } elseif (str_contains($rules, 'required: lower')) {
            $requirements[] = ['key' => 'letter', 'label' => __('A letter'), 'pattern' => '\p{L}'];
        }

        if (str_contains($rules, 'required: digit')) {
            $requirements[] = ['key' => 'number', 'label' => __('A number'), 'pattern' => '\p{N}'];
        }

        if (str_contains($rules, 'required: special')) {
            $requirements[] = ['key' => 'symbol', 'label' => __('A symbol (e.g. ! @ # ?)'), 'pattern' => '\p{Z}|\p{S}|\p{P}'];
        }

        return $requirements;
    }
}
