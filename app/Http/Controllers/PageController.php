<?php

namespace App\Http\Controllers;

use App\Support\CafeSettings;
use App\Support\LegalText;
use Illuminate\Contracts\View\View;

class PageController extends Controller
{
    public function privacy(CafeSettings $settings): View
    {
        return $this->legal($settings, 'Aviso de privacidad', 'privacy_text');
    }

    public function terms(CafeSettings $settings): View
    {
        return $this->legal($settings, 'Términos y condiciones', 'terms_text');
    }

    private function legal(CafeSettings $settings, string $title, string $key): View
    {
        $cafe = $settings->all();

        return view('legal', [
            'cafe'    => $cafe,
            'title'   => $title,
            'content' => LegalText::render($cafe[$key], $cafe),
        ]);
    }
}
