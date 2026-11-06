<?php

namespace App\Domain\Participants;

final class RegistrationName
{
    public static function display(string $name): string
    {
        return trim(preg_replace('/[\s\p{Z}]+/u', ' ', $name) ?? '');
    }

    public static function key(string $name): string
    {
        $compact = str_replace(' ', '', self::display($name));
        $normalized = \Normalizer::normalize($compact, \Normalizer::FORM_C);

        return hash('sha256', mb_convert_case($normalized === false ? $compact : $normalized, MB_CASE_FOLD, 'UTF-8'));
    }
}
