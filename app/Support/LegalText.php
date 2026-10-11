<?php

namespace App\Support;

use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/** Renders the Aviso de privacidad / Términos Markdown from the admin, with {placeholders} filled in. */
class LegalText
{
    public const PLACEHOLDERS = [
        '{empresa}'   => 'legal_name',
        '{correo}'    => 'legal_email',
        '{domicilio}' => 'address',
        '{nombre}'    => 'name',
    ];

    public static function render(string $markdown, array $cafe): HtmlString
    {
        $replacements = ['{sitio}' => url('/')];
        foreach (self::PLACEHOLDERS as $token => $key) {
            $replacements[$token] = (string) ($cafe[$key] ?? '');
        }

        // HTML typed in the admin is escaped; javascript: and similar links are dropped
        return new HtmlString(Str::markdown(strtr($markdown, $replacements), [
            'html_input'         => 'escape',
            'allow_unsafe_links' => false,
        ]));
    }
}
